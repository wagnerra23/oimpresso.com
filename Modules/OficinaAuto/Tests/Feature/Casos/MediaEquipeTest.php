<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\WithSeededTenant;
use Tests\Support\OficinaFixture;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped("Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).");
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

/** Casos da oficina média: equipe, agenda, tempo e comissão (função `equipe`). */
function mecanico($f, string $nome = 'Mecânico'): \App\User
{
    $u = $f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']);
    DB::table('users')->where('id', $u->id)->update(['first_name' => $nome, 'last_name' => null]);

    return $u->fresh();
}

function agendar($t, $f, string $inicio, ?int $veiculo = null): int
{
    $t->post('/oficina-auto/agenda', ['vehicle_id' => $veiculo ?? $f->veiculo(), 'inicio' => $inicio, 'motivo' => 'Revisão'])->assertSessionHasNoErrors();

    return (int) DB::table('oficina_agendamentos')->where('business_id', $f->biz)->max('id');
}

it('M01 · dois carros não ficam no mesmo box nem com o mesmo mecânico na mesma hora', function () {
    $this->f->ligar('equipe');
    $this->f->ajustar(['boxes' => ['Box 1', 'Box 2']]);
    $m = mecanico($this->f);
    $dia = now()->addDays(2)->format('Y-m-d');
    $a = agendar($this, $this->f, "{$dia}T09:00");
    $b = agendar($this, $this->f, "{$dia}T10:00");
    $rota = fn (int $id) => "/oficina-auto/agenda/{$id}/reservar";
    $this->postJson($rota($a), ['box_label' => 'Box 1', 'mecanico_id' => $m->id, 'duracao_min' => 90])->assertOk();
    $this->postJson($rota($b), ['box_label' => 'Box 1', 'duracao_min' => 30])->assertStatus(422);
    $this->postJson($rota($b), ['box_label' => 'Box 2', 'mecanico_id' => $m->id, 'duracao_min' => 30])->assertStatus(422);
    $this->postJson($rota($b), ['box_label' => 'Box 9', 'duracao_min' => 30])->assertStatus(422);
    $this->postJson($rota($b), ['box_label' => 'Box 2', 'duracao_min' => 30])->assertOk();
    $this->postJson($rota($a), ['box_label' => 'Box 1', 'mecanico_id' => $m->id, 'duracao_min' => 60])->assertOk();
    $this->postJson($rota($b), ['box_label' => 'Box 1', 'mecanico_id' => $m->id, 'duracao_min' => 30])->assertOk(); // 10h encosta, não choca
});

it('M02 · remarcar leva para o dia novo com a mesma checagem, e a falta fica registrada', function () {
    $this->f->ligar('equipe');
    $dia = now()->addDays(2)->format('Y-m-d');
    $a = agendar($this, $this->f, "{$dia}T09:00");
    $b = agendar($this, $this->f, "{$dia}T14:00");
    $this->postJson("/oficina-auto/agenda/{$a}/reservar", ['box_label' => 'Box 1'])->assertOk();
    $this->postJson("/oficina-auto/agenda/{$b}/reservar", ['box_label' => 'Box 1'])->assertOk();
    $this->postJson("/oficina-auto/agenda/{$a}/remarcar", ['inicio' => "{$dia}T14:30"])->assertStatus(422);
    $this->postJson("/oficina-auto/agenda/{$a}/remarcar", ['inicio' => "{$dia}T16:00"])->assertOk();
    expect((string) DB::table('oficina_agendamentos')->where('id', $a)->value('inicio'))->toBe("{$dia} 16:00:00")
        ->and(DB::table('oficina_os_eventos')->where('tipo', 'remarcado')->where('business_id', $this->f->biz)->count())->toBe(1);
    $this->postJson("/oficina-auto/agenda/{$b}/falta")->assertStatus(422);
    $this->travel(3)->days();
    $this->postJson("/oficina-auto/agenda/{$b}/falta")->assertOk();
    expect(DB::table('oficina_agendamentos')->where('id', $b)->value('motivo_cancelamento'))->toBe('Cliente não compareceu')
        ->and(DB::table('oficina_os_eventos')->where('tipo', 'falta')->where('business_id', $this->f->biz)->count())->toBe(1);
});

it('M05 e G30 · lotação do dia por box e por mecânico, dentro da escala', function () {
    $this->f->ligar('equipe');
    $this->f->ajustar(['boxes' => ['Box 1']]);
    $m = mecanico($this->f);
    $dia = now()->addDays(3);
    $turno = ['dias' => [['dia_semana' => $dia->dayOfWeek, 'inicio' => '08:00', 'fim' => '12:00']]];
    $this->putJson("/oficina-auto/escala/{$m->id}", ['dias' => [['dia_semana' => 1, 'inicio' => '12:00', 'fim' => '08:00']]])->assertStatus(422);
    $this->putJson("/oficina-auto/escala/{$m->id}", $turno)->assertOk();
    $a = agendar($this, $this->f, $dia->format('Y-m-d').'T09:00');
    $this->postJson("/oficina-auto/agenda/{$a}/reservar", ['box_label' => 'Box 1', 'mecanico_id' => $m->id, 'duracao_min' => 60])->assertOk();
    $r = $this->getJson('/oficina-auto/lotacao?dia='.$dia->format('Y-m-d'))->assertOk()->json();
    expect($r['boxes'][0])->toMatchArray(['nome' => 'Box 1', 'ocupado' => 60, 'livre' => 180, 'pct' => 25])->and($r['mecanicos'][0])->toMatchArray(['ocupado' => 60, 'livre' => 180]);
    $fora = agendar($this, $this->f, $dia->format('Y-m-d').'T11:30');
    $this->postJson("/oficina-auto/agenda/{$fora}/reservar", ['mecanico_id' => $m->id, 'duracao_min' => 60])->assertStatus(422);
});

it('M06, M07, M08 e G15 · dois mecânicos em serviços da mesma OS, cada um com seu relógio', function () {
    $this->f->ligar('equipe');
    $ana = mecanico($this->f, 'Ana');
    $rui = mecanico($this->f, 'Rui');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $outro = $this->f->fazer('post', $os, 'items', ['tipo' => 'mao_obra', 'descricao' => 'Alinhamento', 'quantidade' => 1, 'valor_unitario' => 90])->json('id');
    $this->f->fazer('patch', $os, "items/{$itens['mao_obra']}/ficha", ['mecanico_id' => $ana->id, 'minutos_previstos' => 60])->assertOk();
    $this->f->fazer('patch', $os, "items/{$outro}/ficha", ['mecanico_id' => $rui->id, 'minutos_previstos' => 30])->assertOk();

    $this->f->como($ana);
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/iniciar")->assertOk();
    $this->f->fazer('post', $os, "items/{$outro}/iniciar")->assertStatus(422); // um serviço por vez
    $this->f->como($rui);
    $this->f->fazer('post', $os, "items/{$outro}/iniciar")->assertOk(); // em paralelo, na mesma OS
    $this->travel(20)->minutes();
    $this->f->fazer('post', $os, "items/{$outro}/parar")->assertOk();
    $this->f->como($ana);
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/parar", ['motivo' => 'Falta peça'])->assertOk();
    $this->travel(60)->minutes();
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/iniciar")->assertOk();
    $this->travel(30)->minutes();
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/parar")->assertOk();
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/parar")->assertStatus(422);

    $tempos = collect($this->f->fazer('get', $os, 'recursos')->json('tempos'))->keyBy('item');
    expect($tempos[$itens['mao_obra']])->toMatchArray(['previsto' => 60, 'feito' => 50, 'estourou' => false])->and($tempos[$outro])->toMatchArray(['previsto' => 30, 'feito' => 20]);
});

it('M41 · avisa enquanto o serviço ainda está rodando que ele estourou o tempo', function () {
    $this->f->ligar('equipe');
    $this->f->ajustar(['tolerancia_tempo_pct' => 10]);
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('patch', $os, "items/{$itens['mao_obra']}/ficha", ['minutos_previstos' => 60])->assertOk();
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/iniciar")->assertOk();
    $this->travel(65)->minutes();
    expect($this->getJson('/oficina-auto/tempos')->json('tempos.0'))->toMatchArray(['estourou' => false, 'rodando' => true]);
    $this->travel(5)->minutes();
    expect($this->getJson('/oficina-auto/tempos')->json('tempos.0'))->toMatchArray(['estourou' => true, 'rodando' => true, 'os' => $os]);
});

it('M09 e M10 · produtividade e comissão saem da OS, com o percentual de cada um', function () {
    $this->f->ligar('equipe', 'venda');
    $this->f->ajustar(['comissao_pct' => 10]);
    $ana = mecanico($this->f, 'Ana');
    $rui = mecanico($this->f, 'Rui');
    DB::table('users')->where('id', $rui->id)->update(['cmmsn_percent' => 20]);
    $this->putJson("/oficina-auto/escala/{$ana->id}", ['dias' => array_map(fn ($d) => ['dia_semana' => $d, 'inicio' => '08:00', 'fim' => '18:00'], range(0, 6))])->assertOk();
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('patch', $os, "items/{$itens['mao_obra']}/ficha", ['minutos_previstos' => 90])->assertOk();
    // Ana 60 min e Rui 30 min
    foreach ([[$ana, 60], [$rui, 30]] as [$quem, $min]) {
        $this->f->como($quem);
        $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/iniciar")->assertOk();
        $this->travel($min)->minutes();
        $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/parar")->assertOk();
    }
    $this->f->como($this->f->gerente);
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $r = $this->getJson('/oficina-auto/produtividade?de='.now()->subDay()->toDateString().'&ate='.now()->toDateString())->assertOk()->json();
    $c = collect($r['comissoes'])->keyBy('nome');
    expect((float) $c['Ana']['valor'])->toBe(12.0)->and((float) $c['Rui']['valor'])->toBe(12.0)->and((float) $c['Ana']['base'])->toBe(120.0);
    $p = collect($r['mecanicos'])->keyBy('nome');
    expect((float) $p['Ana']['horas'])->toBe(1.0)->and((float) $p['Ana']['horas_escala'])->toBe(20.0)->and((float) $p['Ana']['ocupacao'])->toBe(5.0);
});

it('M42 · cancelamento e retorno em garantia estornam a comissão', function () {
    $this->f->ligar('equipe', 'venda', 'controle', 'garantia');
    $this->f->ajustar(['comissao_pct' => 10]);
    $ana = mecanico($this->f, 'Ana');
    $fazer = function () use ($ana) {
        $os = $this->f->os();
        $itens = $this->f->orcar($os);
        $this->f->fazer('patch', $os, "items/{$itens['mao_obra']}/ficha", ['mecanico_id' => $ana->id])->assertOk();
        $this->f->ate($os, 'entregue');

        return [$os, $itens];
    };
    $vivas = fn () => round((float) DB::table('oficina_comissoes')->where('business_id', $this->f->biz)->whereNull('estornada_em')->sum('valor'), 2);
    [$a] = $fazer();
    [$b, $itensB] = $fazer();
    expect($vivas())->toBe(36.0);
    $this->f->fazer('post', $a, 'reabrir', ['motivo' => 'Refazer'])->assertOk();
    expect($vivas())->toBe(18.0);
    $retorno = $this->f->fazer('post', $b, 'retorno', ['itens' => [$itensB['mao_obra']], 'tipo' => 'garantia', 'motivo' => 'Voltou'])->json('os');
    expect($vivas())->toBe(18.0);
    $this->f->ate($retorno, 'pronto_retirada');
    expect($vivas())->toBe(0.0)->and(DB::table('oficina_comissoes')->where('service_order_id', $b)->value('estorno_motivo'))->toContain("OS {$retorno}");
});

it('M28 · índice de retorno por mecânico', function () {
    $this->f->ligar('equipe', 'garantia');
    $ana = mecanico($this->f, 'Ana');
    $ultimo = [];
    foreach ([1, 2] as $n) {
        $os = $this->f->os();
        $itens = $this->f->orcar($os);
        $this->f->fazer('patch', $os, "items/{$itens['mao_obra']}/ficha", ['mecanico_id' => $ana->id])->assertOk();
        $this->f->ate($os, 'entregue');
        $ultimo = [$os, $itens['mao_obra']];
    }
    $this->f->fazer('post', $ultimo[0], 'retorno', ['itens' => [$ultimo[1]], 'tipo' => 'garantia', 'motivo' => 'Voltou'])->assertOk();
    expect($this->getJson('/oficina-auto/retornos')->json('retornos.0'))->toMatchArray(['nome' => 'Ana', 'concluidos' => 2, 'voltaram' => 1, 'indice' => 50]);
});

it('M29 · mecânico não recebe preço nem custo em nenhuma resposta', function () {
    $this->f->ligar('equipe', 'pecas', 'orcamento');
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->como(mecanico($this->f));
    // Procura os preços da OS em qualquer campo, menos nos identificadores: o id da OS, do item ou da
    // etapa cresce com a suíte e um dia vale 150. A lista traz o caminho do campo que vazou.
    $dinheiroEm = function (array $dados, string $onde = '') use (&$dinheiroEm): array {
        $achados = [];
        foreach ($dados as $chave => $valor) {
            if (is_array($valor)) {
                $achados = [...$achados, ...$dinheiroEm($valor, "{$onde}{$chave}.")];
            } elseif (is_numeric($valor) && in_array((float) $valor, [480.0, 150.0, 120.0, 300.0, 180.0], true)
                && ! (in_array($chave, ['id', 'os', 'eu'], true) || str_ends_with((string) $chave, '_id'))) {
                $achados[] = "{$onde}{$chave}={$valor}";
            }
        }

        return $achados;
    };
    expect($dinheiroEm(['id' => 150, 'itens' => [['item_id' => 480, 'preco' => '150.00', 'novo' => 120]]]))->toBe(['itens.0.preco=150.00', 'itens.0.novo=120']);
    $semDinheiro = fn (string $json) => expect($dinheiroEm(json_decode($json, true, 512, JSON_THROW_ON_ERROR)))->toBe([]);
    $ficha = $this->getJson("/oficina-auto/service-orders/{$os}")->assertOk();
    expect($ficha->json('items.0.descricao'))->toBe('Pastilha de freio')->and($ficha->json('items.0.valor_total'))->toBeNull()->and($ficha->json('items_total'))->toBeNull();
    $semDinheiro($ficha->getContent());
    $semDinheiro($this->f->fazer('get', $os, 'recursos')->assertOk()->getContent());
    $quadro = $this->get('/oficina-auto/ordens-servico/board')->assertOk()->viewData('page')['props'];
    expect(collect($quadro['columns'])->flatMap(fn ($c) => $c['cards'])->pluck('valor')->filter()->all())->toBe([])->and($quadro['kpis']['valor_em_curso'])->toBeNull();
    $this->get("/oficina-auto/ordens-servico/{$os}/print", ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    foreach (['cascos', 'preco-sugerido?custo=10', 'produtividade', 'indicadores'] as $rota) {
        $this->getJson("/oficina-auto/{$rota}")->assertForbidden();
    }
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.valores.view']));
    expect((float) $this->getJson("/oficina-auto/service-orders/{$os}")->json('items_total'))->toBe(480.0);
});

it('M29 · a ficha do veículo mostra as OS ao mecânico sem o valor delas', function () {
    $this->f->ligar('equipe');
    [$os] = $this->f->osOrcada('em_execucao');
    $carro = DB::table('service_orders')->where('id', $os)->value('vehicle_id');
    $doHistorico = fn () => $this->get("/oficina-auto/veiculos/{$carro}")->assertOk()->viewData('page')['props']['veiculo']['historico'][0];
    $ve = ['oficinaauto.vehicle.view', 'oficinaauto.service_order.view'];
    $this->f->como($this->f->usuario($ve));
    expect($doHistorico())->toMatchArray(['id' => $os, 'total' => null]);
    $this->f->como($this->f->usuario([...$ve, 'oficinaauto.valores.view']));
    expect($doHistorico())->toMatchArray(['id' => $os, 'total' => 480.0]);
});

it('G21 · fila da recepção por consultor, na ordem de chegada', function () {
    $this->f->ligar('equipe');
    $ana = mecanico($this->f, 'Ana');
    $um = $this->f->os(null, ['entered_at' => now()->subHours(2)->format('Y-m-d H:i:s')]);
    $dois = $this->f->os(null, ['entered_at' => now()->subHours(3)->format('Y-m-d H:i:s')]);
    $solta = $this->f->os();
    foreach ([$um, $dois] as $os) {
        $this->f->fazer('patch', $os, 'ficha', ['consultor_id' => $ana->id])->assertOk();
    }
    $fila = $this->getJson('/oficina-auto/fila')->assertOk()->json('fila');
    expect(array_column($fila['Ana'], 'os'))->toBe([$dois, $um])->and(array_column($fila['Sem consultor'], 'os'))->toBe([$solta])->and($fila['Ana'][0]['espera_min'])->toBe(180);
    $this->f->acao($dois, 'iniciar_diagnostico')->assertOk();
    expect(array_column($this->getJson('/oficina-auto/fila')->json('fila.Ana'), 'os'))->toBe([$um]);
});

<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\PainelDoDono;
use App\Services\Gestao\Pessoas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Painel do dono e do gestor: cada cartão com a permissão dele, e os números que batem com os relatórios. */
beforeEach(function () {
    G::relogio('2026-11-10 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    G::ligar($this->biz, 'painel', 'pessoas', 'metas', 'comissao');
    $this->setor = G::categoria($this->biz, 'Suporte');
    $this->gestor = G::pessoa($this->biz, 'Gil', $this->setor, 0, '2021-01-10');
    $this->ana = G::pessoa($this->biz, 'Ana', $this->setor, 0, '2024-02-01');
    $this->beto = G::pessoa($this->biz, 'Beto', null, 0, '2024-02-01');
    G::responsavel($this->biz, $this->setor, $this->gestor->id);
    $this->dono = $this->usuarioComPermissoes(['dashboard.data', 'profit_loss_report.view', 'user.view', 'user.update', 'essentials.approve_leave', 'ponto.aprovacoes.manage', 'commission_agent.manage', 'essentials.access_sales_target', 'access_all_locations'], $this->t);
    $this->actingAs($this->dono);
    $this->p = app(PainelDoDono::class);
    $this->hoje = CarbonImmutable::parse('2026-11-10 09:00:00');
});
afterEach(fn () => G::relogio(null));

function painelMarca(int $biz, int $user, string $quando): void
{
    $c = DB::table('ponto_colaborador_config')->where('user_id', $user)->value('id');
    DB::table('ponto_marcacoes')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'business_id' => $biz, 'colaborador_config_id' => $c, 'momento' => $quando, 'origem' => 'REP_P', 'tipo' => 'ENTRADA', 'nsr' => random_int(1, 999999999), 'hash' => hash('sha256', uniqid()), 'usuario_criador_id' => $user, 'created_at' => now()]);
}

it('UC-PDON-01: vendas do mês, os mesmos dias do mês anterior e a previsão pelo ritmo', function () {
    $antes = $this->p->vendas($this->biz, $this->hoje, null);
    G::venda($this->biz, 1000, '2026-11-05');
    G::venda($this->biz, 800, '2026-10-05');
    G::venda($this->biz, 400, '2026-10-25');
    $v = $this->p->vendas($this->biz, $this->hoje, null);
    expect(round($v['vendido'] - $antes['vendido'], 2))->toEqual(1000.0)->and(round($v['mesmos_dias_antes'] - $antes['mesmos_dias_antes'], 2))->toEqual(800.0)
        ->and(round($v['mes_anterior'] - $antes['mes_anterior'], 2))->toEqual(1200.0)->and($v['previsao'])->toEqual(round($v['vendido'] / 10 * 30, 2));
});

it('UC-PDON-02: a receber, a pagar e atrasado contam só o que falta pagar', function () {
    $a = $this->p->dinheiro($this->biz, $this->hoje, null);
    $v = G::venda($this->biz, 100, '2026-10-01', null, ['payment_status' => 'partial', 'pay_term_number' => 30, 'pay_term_type' => 'days']);
    DB::table('transaction_payments')->where('transaction_id', $v)->delete();
    DB::table('transaction_payments')->insert(['transaction_id' => $v, 'business_id' => $this->biz, 'amount' => 30, 'method' => 'cash', 'paid_on' => '2026-10-02', 'is_return' => 0, 'created_by' => $this->dono->id]);
    $w = G::venda($this->biz, 50, '2026-11-01', null, ['payment_status' => 'due', 'pay_term_number' => 30, 'pay_term_type' => 'days']);
    DB::table('transaction_payments')->where('transaction_id', $w)->delete();
    $d = $this->p->dinheiro($this->biz, $this->hoje, null);
    expect(round($d['receber'] - $a['receber'], 2))->toEqual(120.0)->and(round($d['receber_atrasado'] - $a['receber_atrasado'], 2))->toEqual(70.0)->and($d['pagar'])->toEqual($a['pagar']);
});

it('UC-PDON-03: cada um só recebe os cartões que pode ver, e guarda a própria escolha', function () {
    expect($this->p->permitidos($this->ana))->toBe(['espera', 'metas'])->and($this->p->permitidos($this->gestor))->toBe(['espera', 'metas', 'equipe']);
    $this->actingAs($this->gestor)->post('/gestao/painel/cartoes', ['cartoes' => ['equipe', 'dinheiro']])->assertSessionHasNoErrors();
    $r = $this->get('/gestao/painel')->assertOk();
    expect($r->viewData('page')['props']['ordem'])->toBe(['equipe'])->and((array) $r->viewData('page')['props']['cartoes'])->toHaveKeys(['equipe'])->not->toHaveKey('dinheiro')
        ->and($r->viewData('page')['props']['resumos'])->toBe([])->and($this->p->escolhidos($this->dono))->toContain('dinheiro');
});

it('UC-PDON-04: o que espera a pessoa vem numa lista só, e o gestor recebe só o da equipe', function () {
    G::licenca($this->biz, $this->ana->id, '2026-12-01', '2026-12-02', false, 'pending');
    G::licenca($this->biz, $this->beto->id, '2026-12-01', '2026-12-02', false, 'pending');
    app(Pessoas::class)->registrar($this->dono, $this->ana->id, 'documento', 'CNH', [], ['vence_em' => '2026-11-20']);
    DB::table('gestao_comissao_ajustes')->insert(['business_id' => $this->biz, 'user_id' => $this->ana->id, 'mes' => '2026-10-01', 'motivo' => 'x', 'situacao' => 'pedido', 'criado_por' => $this->ana->id, 'created_at' => now()]);
    $dono = collect($this->p->espera($this->dono, $this->hoje))->keyBy('o_que');
    $gil = collect($this->p->espera($this->gestor, $this->hoje))->keyBy('o_que');
    expect($dono['Pedidos de férias e licença']['quantos'])->toBeGreaterThanOrEqual(2)->and($dono)->toHaveKeys(['Contestações de comissão', 'Documentos e treinamentos vencendo'])
        ->and($gil['Pedidos de férias e licença']['quantos'])->toBe(1)->and($gil)->not->toHaveKey('Contestações de comissão');
});

it('UC-PDON-05: equipe hoje mostra quem está fora agora e nos próximos dias, sem o motivo da licença', function () {
    G::licenca($this->biz, $this->ana->id, '2026-11-09', '2026-11-11', true);
    G::licenca($this->biz, $this->gestor->id, '2026-11-15', '2026-11-16');
    $e = $this->p->equipeHoje($this->gestor, $this->hoje);
    expect($e['pessoas'])->toBe(2)->and($e['fora_hoje'])->toBe(1)->and(array_column($e['fora'], 'tipo'))->toBe(['férias', 'licença'])->and($e['fora'][1]['hoje'])->toBeFalse();
});

it('UC-PDON-06: marcação esquecida vem com qual falta e a justificativa pronta, e nada é aprovado', function () {
    foreach (['2026-11-03', '2026-11-04', '2026-11-05'] as $d) {
        foreach (['08:00', '12:00', '13:00', '17:30'] as $h) {
            painelMarca($this->biz, $this->ana->id, "{$d} {$h}:00");
        }
    }
    foreach (['08:02', '12:01', '17:31'] as $h) {
        painelMarca($this->biz, $this->ana->id, "2026-11-09 {$h}:00");
    }
    $m = $this->p->marcacaoFaltando($this->biz, [$this->ana->id], $this->hoje);
    expect($m)->toHaveCount(1)->and($m[0]['dia'])->toBe('2026-11-09')->and($m[0]['falta'])->toBe('a volta do intervalo')->and($m[0]['hora'])->toBe('13:00')
        ->and(DB::table('ponto_intercorrencias')->where('business_id', $this->biz)->where('data', '2026-11-09')->count())->toBe(0);
});

it('UC-PDON-07: o que mudou no mês aponta a categoria e os lançamentos que a formam', function () {
    $cat = DB::table('expense_categories')->insertGetId(['name' => 'Frete T', 'business_id' => $this->biz, 'created_at' => now()]);
    foreach (['2026-11-04' => 90000, '2026-10-04' => 10000] as $d => $v) {
        DB::table('transactions')->insert(['business_id' => $this->biz, 'location_id' => EstoqueFixture::locationId($this->biz), 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => "{$d} 10:00:00", 'ref_no' => "FR-{$d}", 'expense_category_id' => $cat, 'final_total' => $v, 'total_before_tax' => $v, 'created_by' => $this->dono->id, 'created_at' => now()]);
    }
    $m = collect($this->p->oQueMudou($this->biz, $this->hoje, null))->firstWhere('nome', 'Frete T');
    expect($m['diferenca'])->toEqual(80000.0)->and($m['lancamentos'][0]['numero'])->toBe('FR-2026-11-04');
});

it('UC-PDON-08: resumo da semana e do mês saem sozinhos, uma vez, com os números do sistema', function () {
    G::venda($this->biz, 700, '2026-11-04'); // semana de 2 a 8
    G::venda($this->biz, 300, '2026-10-15');
    $this->artisan('gestao:diario', ['--business-id' => $this->biz])->assertSuccessful();
    $this->artisan('gestao:diario', ['--business-id' => $this->biz])->assertSuccessful();
    $r = $this->p->resumos($this->biz)->keyBy('tipo');
    expect(DB::table('gestao_resumos')->where('business_id', $this->biz)->count())->toBe(2)
        ->and($r['semana']['de'])->toBe('2026-11-02')->and($r['semana']['numeros']['vendido'])->toEqual($this->p->gerarResumo($this->biz, 'semana', CarbonImmutable::parse('2026-11-02'))['numeros']['vendido'])
        ->and($r['mes']['de'])->toBe('2026-10-01')->and($r['semana']['texto'][0])->toStartWith('Vendas: R$ ');
});

it('UC-PDON-21: férias que já passaram do prazo saem separadas das que ainda vão vencer', function () {
    $conta = fn () => collect($this->p->espera($this->dono, $this->hoje))->pluck('quantos', 'o_que');
    $antes = $conta();
    G::pessoa($this->biz, 'Rui', null, 0, '2024-12-05'); // prazo em 04/12/2026
    $perto = $conta();
    G::pessoa($this->biz, 'Eva', null, 0, '2024-11-05'); // prazo em 04/11/2026, seis dias atrás
    $depois = $conta();
    [$p, $v] = ['Férias perto de vencer em dobro', 'Férias já vencidas, devidas em dobro'];
    expect($perto[$p] - ($antes[$p] ?? 0))->toBe(1)->and($perto[$v] ?? 0)->toBe($antes[$v] ?? 0)
        ->and($depois[$v] - ($antes[$v] ?? 0))->toBe(1)->and($depois[$p])->toBe($perto[$p]);
});

it('UC-PDON-20: semana igual à anterior sai como igual no resumo, e não como 0,0% acima', function () {
    G::venda($this->biz, 700, '2026-03-04');
    G::venda($this->biz, 700, '2026-03-11');
    $texto = fn (string $segunda) => $this->p->gerarResumo($this->biz, 'semana', CarbonImmutable::parse($segunda))['texto'][0];
    expect($texto('2026-03-09'))->toBe('Vendas: R$ 700,00, igual à semana anterior.');
    G::venda($this->biz, 70, '2026-03-12');
    expect($texto('2026-03-09'))->toBe('Vendas: R$ 770,00, 10,0% acima da semana anterior.');
});

it('UC-PDON-09: escolher a loja filtra, e loja que a pessoa não vê fica vazia', function () {
    $loja = EstoqueFixture::locationId($this->biz);
    G::venda($this->biz, 500, '2026-11-05');
    $v = $this->p->montar($this->dono, $loja)['vendas'];
    expect($v['vendido'])->toBeGreaterThanOrEqual(500.0);
    $limitado = $this->usuarioComPermissoes(['dashboard.data'], $this->t);
    expect($this->p->montar($limitado, $loja)['vendas']['vendido'])->toEqual(0.0);
});

it('UC-PDON-10: venda da empresa vizinha não entra em cartão nenhum', function () {
    $outra = (int) \App\Business::where('id', '!=', $this->biz)->orderByDesc('id')->value('id');
    $antes = $this->p->montar($this->dono);
    DB::table('transactions')->insert(['business_id' => $outra, 'location_id' => DB::table('business_locations')->where('business_id', $outra)->value('id'), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => '2026-11-05 10:00:00', 'final_total' => 77777, 'total_before_tax' => 77777, 'created_by' => 1, 'created_at' => now()]);
    $depois = $this->p->montar($this->dono);
    expect($depois['vendas'])->toEqual($antes['vendas'])->and($depois['dinheiro'])->toEqual($antes['dinheiro'])->and($depois['mudou'])->toEqual($antes['mudou']);
});

it('UC-PDON-11: na conversa, a Jana responde com os mesmos números das telas e só o que a pessoa pode ver', function () {
    G::ligar($this->biz, 'lucro_cliente');
    $cliente = G::cliente($this->biz, 'Cliente Conversa');
    G::venda($this->biz, 1000, '2026-11-05', null, ['contact_id' => $cliente]);
    $tool = new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool($this->biz, $this->dono->id);
    $tela = app(App\Services\Gestao\LucroPorCliente::class)->noPeriodo($this->biz, $this->hoje->startOfMonth(), $this->hoje);

    expect($tool->ver('lucro', null))->toMatchArray(['ok' => true, 'receita' => $tela['receita'], 'lucro' => $tela['lucro']])
        ->and($tool->ver('vendas', null)['vendido'])->toEqual($this->p->vendas($this->biz, $this->hoje, null)['vendido'])
        ->and($tool->ver('o_que_mudou', '2026-11')['mudou'])->toEqual($this->p->oQueMudou($this->biz, $this->hoje, null))
        ->and($tool->ver('inventado', null)['ok'])->toBeFalse();

    // Quem não vê o lucro na tela não vê na conversa; a pessoa de outra empresa não vê nada.
    $ana = new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool($this->biz, $this->ana->id);
    $vizinha = G::pessoa(99, 'Vizinha');
    expect($ana->ver('lucro', null)['ok'])->toBeFalse()->and($ana->ver('o_que_mudou', null)['ok'])->toBeFalse()
        ->and((new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool($this->biz, $vizinha->id))->ver('lucro', null)['ok'])->toBeFalse();

    app(App\Services\Gestao\FuncoesDaGestao::class)->mudar($this->biz, ['lucro_cliente' => false, 'painel' => false, 'metas' => false]);
    expect($tool->ver('lucro', null)['ok'])->toBeFalse()->and(Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool::disponivel($this->biz))->toBeFalse();
});

it('UC-PDON-12: a Jana mostra quem esqueceu de bater o ponto, com a justificativa pronta para a pessoa mandar', function () {
    DB::table('users')->where('id', $this->dono->id)->update(['essentials_department_id' => null]);
    painelMarca($this->biz, $this->ana->id, '2026-11-09 08:00:00');
    $dias = (new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool($this->biz, $this->gestor->id))->ver('ponto_esquecido', null);
    expect($dias['ok'])->toBeTrue()->and(json_encode($dias['dias'], JSON_UNESCAPED_UNICODE))->toContain('Ana');
});

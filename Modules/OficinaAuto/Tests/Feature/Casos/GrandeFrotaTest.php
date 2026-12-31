<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\WithSeededTenant;
use Tests\Support\OficinaFixture;
use Tests\Support\PessoaLimitada;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped("Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).");
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

/** Casos da oficina grande: frota com contrato (função `frota`). */
function contrato($t, $f, array $dados = []): void
{
    $t->putJson("/oficina-auto/frotas/{$f->cliente}", $dados)->assertOk();
}

it('G06 · preço do contrato entra no item, uma vez só, e não mexe em cliente sem contrato', function () {
    $this->f->ligar('frota', 'orcamento', 'venda');
    contrato($this, $this->f, ['desconto_peca_pct' => 10, 'desconto_mao_obra_pct' => 5]);
    [$os, $itens] = $this->f->osOrcada('aguardando_aprovacao');
    // 2 × 135 + 1,5 × 114 = 441
    expect((float) DB::table('oficina_service_order_items')->where('service_order_id', $os)->sum('valor_total'))->toBe(441.0);
    $v = (int) $this->f->linha($os)->vehicle_id;
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Gestor', 'meio' => 'telefone', 'itens' => [$itens['mao_obra']]])->assertOk();
    $nova = $this->f->os($v);
    $this->f->fazer('post', $nova, 'recusados/'.DB::table('oficina_servicos_recusados')->where('vehicle_id', $v)->value('id'))->assertOk();
    expect((float) DB::table('oficina_service_order_items')->where('service_order_id', $nova)->sum('valor_total'))->toBe(270.0);
    $avulso = $this->f->contato('Sem contrato');
    $os2 = $this->f->os($this->f->veiculo($avulso), ['contact_id' => $avulso]);
    $this->f->orcar($os2);
    expect((float) DB::table('oficina_service_order_items')->where('service_order_id', $os2)->sum('valor_total'))->toBe(480.0);
});

it('G07 e G08 · até o limite segue sem pedir; acima, só com o sim do gestor da frota', function () {
    $this->f->ligar('frota', 'orcamento');
    $gestor = $this->f->contato('Gestor da Frota');
    $motorista = $this->f->contato('Motorista');
    contrato($this, $this->f, ['limite_aprovacao' => 480, 'gestor_id' => $gestor]);
    [$livre] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->acao($livre, 'aprovar_executar')->assertOk();
    expect(DB::table('oficina_os_eventos')->where('service_order_id', $livre)->where('tipo', 'aprovacao_dispensada')->count())->toBe(1);

    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'items', ['tipo' => 'mao_obra', 'descricao' => 'A mais', 'quantidade' => 1, 'valor_unitario' => 0.01])->assertCreated();
    $this->f->ate($os, 'aguardando_aprovacao');
    $this->f->acao($os, 'aprovar_executar')->assertStatus(422);
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Motorista', 'meio' => 'balcao', 'contact_id' => $motorista])->assertStatus(422);
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Gestor da Frota', 'meio' => 'telefone', 'contact_id' => $gestor])->assertOk();
    $this->f->acao($os, 'aprovar_executar')->assertOk();
});

it('G10 · número do pedido é exigido e sai na cobrança, com o prazo do contrato', function () {
    $this->f->ligar('frota', 'venda');
    contrato($this, $this->f, ['exige_pedido' => true, 'prazo_dias' => 30, 'limite_aprovacao' => 1000]);
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'concluir_servico')->assertStatus(422);
    $this->f->fazer('patch', $os, 'ficha', ['pedido_cliente' => 'PC-7788'])->assertOk();
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $v = $this->f->venda($os);
    expect($v->additional_notes)->toContain('PC-7788')->and((int) $v->pay_term_number)->toBe(30)
        ->and((string) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->value('vencimento'))->toBe(now()->addDays(30)->toDateString());
});

it('G11, G12 e G19 · plano por km, dias e horímetro, com a lista dos vencidos', function () {
    $this->f->ligar('frota');
    $v = $this->f->veiculo();
    $plano = fn (array $d) => $this->postJson("/oficina-auto/veiculos/{$v}/planos", $d);
    $plano(['descricao' => 'Sem intervalo'])->assertStatus(422);
    $oleo = $plano(['descricao' => 'Óleo', 'a_cada_km' => 10000, 'ultimo_km' => 50000])->assertOk()->json('id');
    $plano(['descricao' => 'Freio', 'a_cada_dias' => 180])->assertOk();
    $plano(['descricao' => 'Hidráulico', 'a_cada_horas' => 250, 'ultimas_horas' => 1000])->assertOk();
    $vencidos = fn () => collect($this->getJson('/oficina-auto/planos-vencidos')->assertOk()->json('vencidos'))->pluck('descricao')->sort()->values()->all();
    $os = $this->f->os($v, ['mileage_at_service' => 59999]);
    expect($vencidos())->toBe([]);
    DB::table('service_orders')->where('id', $os)->update(['mileage_at_service' => 60000]);
    $this->f->fazer('patch', $os, 'ficha', ['horimetro' => 1250])->assertOk();
    expect($vencidos())->toBe(['Hidráulico', 'Óleo']);
    $this->travel(181)->days();
    expect($vencidos())->toBe(['Freio', 'Hidráulico', 'Óleo']);
    $this->f->fazer('post', $os, "planos/{$oleo}")->assertOk();
    expect($vencidos())->toBe(['Freio', 'Hidráulico'])
        ->and(array_unique(array_column($this->getJson("/oficina-auto/avisos-da-abertura?vehicle_id={$v}")->json('avisos'), 'tipo')))->toBe(['plano']);
});

it('G28 · km e horas chegam da planilha ou do sistema da frota e refazem a manutenção, só nos carros daquele cliente', function () {
    $this->f->ligar('frota');
    contrato($this, $this->f);
    $v = $this->f->veiculo(null, ['plate' => 'TST-1A23']);
    $deOutro = $this->f->veiculo($this->f->contato('Outro Exemplo'), ['plate' => 'TST4B56']);
    $this->postJson("/oficina-auto/veiculos/{$v}/planos", ['descricao' => 'Óleo', 'a_cada_km' => 10000, 'ultimo_km' => 50000])->assertOk();
    $this->postJson("/oficina-auto/veiculos/{$v}/planos", ['descricao' => 'Hidráulico', 'a_cada_horas' => 250, 'ultimas_horas' => 1000])->assertOk();
    $vencidos = fn () => collect($this->getJson('/oficina-auto/planos-vencidos')->assertOk()->json('vencidos'))->pluck('descricao')->sort()->values()->all();
    $planilha = implode("\n", ['Placa;Data;Km;Horas', 'tst1a23;'.now()->subDays(20)->format('d/m/Y').';58.000;1.100', "TST-1A23\t".now()->toDateString()."\t60000\t1.249,5",
        'TST4B56;;90000;', 'TST1A23;31/02/2026;1;', 'TST1A23;;muito;', 'TST1A23;'.now()->subDays(5)->format('d/m/Y').';57.000;']);
    $r = $this->postJson("/oficina-auto/frotas/{$this->f->cliente}/leituras", ['planilha' => $planilha])->assertOk()->assertJson(['lidas' => 2]);
    expect($r->json('recusadas'))->toBe(['Linha 3: a placa não é deste cliente', 'Linha 4: data que não existe ou ainda não chegou', 'Linha 5: km ou horas não é número', 'Linha 6: não combina com uma leitura já registrada'])
        ->and($vencidos())->toBe(['Óleo'])
        ->and(app(\Modules\OficinaAuto\Services\LembreteDeRevisao::class)->kmEstimado($this->f->biz, $v, now()->addDays(10)))->toBe(61000); // 2.000 km em 20 dias
    $this->postJson("/oficina-auto/frotas/{$this->f->cliente}/leituras", ['planilha' => $planilha])->assertOk();
    $leituras = fn () => DB::table('oficina_os_eventos')->where('business_id', $this->f->biz)->where('tipo', 'leitura');
    expect($leituras()->count())->toBe(2)->and($leituras()->where('vehicle_id', $deOutro)->count())->toBe(0);

    $url = parse_url($this->postJson("/oficina-auto/frotas/{$this->f->cliente}/link-de-leituras")->assertOk()->json('url'), PHP_URL_PATH);
    $daFrota = parse_url($this->getJson("/oficina-auto/frotas/{$this->f->cliente}/link")->json('url'), PHP_URL_PATH);
    $this->f->como(null);
    $this->postJson($url, ['leituras' => [['placa' => 'TST1A23', 'km' => 60010, 'horas' => 1251], ['placa' => 'TST4B56', 'km' => 1]]])->assertOk()->assertJson(['lidas' => 1, 'recusadas' => ['Linha 2: a placa não é deste cliente']]);
    $this->postJson($url.'x', ['leituras' => [['placa' => 'TST1A23', 'km' => 1]]])->assertNotFound();
    $this->postJson(str_replace('/frota/', '/frota-leituras/', $daFrota), ['leituras' => [['placa' => 'TST1A23', 'km' => 99999]]])->assertNotFound(); // o link da página não grava
    $this->f->como($this->f->gerente);
    expect($vencidos())->toBe(['Hidráulico', 'Óleo']);
});

it('G13 · custo por carro e por km rodado', function () {
    $this->f->ligar('frota');
    $v = $this->f->veiculo();
    foreach ([10000, 11200] as $km) {
        $this->f->osOrcada('pronto_retirada', $v, ['mileage_at_service' => $km]);
    }
    expect($this->getJson("/oficina-auto/frotas/{$this->f->cliente}/custos")->assertOk()->json('carros.0'))->toMatchArray(['vehicle_id' => $v, 'os' => 2, 'gasto' => 960, 'km' => 1200, 'por_km' => 0.8]);
});

it('G14, G32 e G34 · página da frota mostra só o que é dela, e por ela o gestor contesta e o motorista relata', function () {
    $this->f->ligar('frota');
    contrato($this, $this->f, ['prazo_dias' => 30]);
    $v = $this->f->veiculo();
    [$os] = $this->f->osOrcada('pronto_retirada', $v);
    $alheio = $this->f->contato('Outro Cliente');
    $vAlheio = $this->f->veiculo($alheio);
    $osAlheia = $this->f->os($vAlheio, ['contact_id' => $alheio]);
    $caminho = parse_url($this->getJson("/oficina-auto/frotas/{$this->f->cliente}/link")->assertOk()->json('url'), PHP_URL_PATH);
    $this->f->como(null);
    $p = $this->getJson($caminho)->assertOk()->json();
    expect(array_column($p['ordens'], 'os'))->toBe([$os])->and((float) $p['ordens'][0]['valor'])->toBe(480.0)->and(array_column($p['carros'], 'id'))->toBe([$v]);
    $this->postJson($caminho, ['acao' => 'contestar', 'id' => $osAlheia, 'texto' => 'x', 'quem' => 'y'])->assertNotFound();
    $this->postJson($caminho, ['acao' => 'relatar', 'id' => $vAlheio, 'texto' => 'x', 'quem' => 'y'])->assertNotFound();
    $this->postJson($caminho, ['acao' => 'contestar', 'id' => $os, 'texto' => 'Valor diferente', 'quem' => 'Gestor'])->assertOk();
    $this->postJson($caminho, ['acao' => 'relatar', 'id' => $v, 'texto' => 'Luz do óleo acesa', 'quem' => 'Motorista'])->assertOk();
    expect($this->getJson($caminho)->json('ordens.0.contestada'))->toBeTrue();

    $this->f->como($this->f->gerente);
    $relato = $this->getJson('/oficina-auto/relatos')->json('relatos.0.id');
    $nova = $this->postJson("/oficina-auto/relatos/{$relato}/os")->assertOk()->json('os');
    expect($this->f->linha($nova)->notes)->toContain('Luz do óleo acesa')->and($this->f->etapa($nova))->toBe('recepcao');
    $this->postJson("/oficina-auto/relatos/{$relato}/os")->assertStatus(422);
});

it('M50 e G32 · uma fatura no mês juntando as OS; a contestada fica de fora até ter resposta', function () {
    $this->f->ligar('frota');
    contrato($this, $this->f, ['prazo_dias' => 30]);
    $oss = array_map(fn () => $this->f->osOrcada('pronto_retirada')[0], [1, 2, 3]);
    $this->f->fazer('post', $oss[2], 'contestacao', ['motivo' => 'Serviço não pedido', 'quem' => 'Gestor'])->assertOk();
    $pedido = ['mes' => now()->format('Y-m'), 'vencimento' => now()->addDays(10)->toDateString()];
    $r = $this->postJson("/oficina-auto/frotas/{$this->f->cliente}/fatura", $pedido)->assertOk()->json();
    expect($r['titulos'])->toBe(2);
    $f = DB::table('fin_titulos')->where('id', $r['fatura'])->sole();
    expect((float) $f->valor_aberto)->toBe(960.0)->and((string) $f->vencimento)->toBe($pedido['vencimento']);
    $this->postJson("/oficina-auto/frotas/{$this->f->cliente}/fatura", $pedido)->assertStatus(422); // nada em dobro
    $this->f->fazer('post', $oss[2], 'contestacao/resolver', ['resposta' => 'Autorizado por telefone'])->assertOk();
    $this->f->fazer('post', $oss[2], 'contestacao/resolver', ['resposta' => 'x'])->assertStatus(422);
});

it('US-FIN-102 · conserto do filtro por loja · fatura do mês', function (string $tipo) {
    $this->f->ligar('frota');
    contrato($this, $this->f);
    $vendas = array_map(fn () => (int) $this->f->venda($this->f->osOrcada('pronto_retirada')[0])->id, [1, 2, 3]);
    $pedido = ['mes' => now()->format('Y-m'), 'vencimento' => now()->addDays(10)->toDateString()];
    $u = PessoaLimitada::limitar($this->f->usuario(['financeiro.contas_receber.create', 'financeiro.contas_receber.view', 'vehicle.view', 'service_order.view']), $tipo);
    // Duas são dela, pela loja ou por ter lançado a conta. A terceira, não.
    foreach ([$vendas[0], $vendas[1]] as $v) {
        $tipo === 'loja' ? DB::table('transactions')->where('id', $v)->update(['location_id' => (int) $u->permitted_locations($this->f->biz)[0]])
            : DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v)->update(['created_by' => $u->id]);
    }
    $this->f->como($u);
    expect($this->postJson("/oficina-auto/frotas/{$this->f->cliente}/fatura", $pedido)->assertOk()->json('titulos'))->toBe(2)
        ->and(DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $vendas[2])->value('status'))->toBe('aberto');
})->with(PessoaLimitada::TIPOS);

it('G17 e G18 · posição e série do pneu, e socorro com local, km e horário', function () {
    $this->f->ligar('frota');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['posicao' => 'Eixo 2, lado direito', 'numero_serie' => 'DOT-2231'])->assertOk();
    $this->f->fazer('patch', $os, 'ficha', ['socorro_local' => 'BR-101 km 330', 'socorro_km' => 42, 'socorro_saida' => '2026-12-20 08:00', 'socorro_chegada' => '2026-12-20 07:00'])->assertStatus(422);
    $this->f->fazer('patch', $os, 'ficha', ['socorro_local' => 'BR-101 km 330', 'socorro_km' => 42, 'socorro_saida' => '2026-12-20 08:00', 'socorro_chegada' => '2026-12-20 08:50'])->assertOk();
    $r = $this->f->fazer('get', $os, 'recursos')->json();
    expect($r['ficha']['socorro_local'])->toBe('BR-101 km 330')->and((float) $r['ficha']['socorro_km'])->toBe(42.0)
        ->and(collect($r['itens'])->firstWhere('id', $itens['peca'])['ficha'])->toMatchArray(['posicao' => 'Eixo 2, lado direito', 'numero_serie' => 'DOT-2231']);
});

it('G35 · tempo parado por causa: box, aprovação e peça', function () {
    $this->f->ligar('frota');
    $os = $this->f->os();
    $this->f->orcar($os);
    $passo = function (string $acao, int $horas) use ($os) {
        $this->travel($horas)->hours();
        $this->f->acao($os, $acao)->assertOk();
    };
    $passo('iniciar_diagnostico', 1);
    $passo('enviar_orcamento', 2);
    $passo('aprovar_pedir_pecas', 5);
    $passo('pecas_chegaram', 24);
    expect(array_map(floatval(...), $this->f->fazer('get', $os, 'recursos')->json('parada')))->toBe(['aprovacao' => 5.0, 'peca' => 24.0, 'box' => 1.0]);
});

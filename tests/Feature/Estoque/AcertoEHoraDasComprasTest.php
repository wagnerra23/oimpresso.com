<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * A hora dos documentos de compra e o acerto da devolução ao fornecedor, pelas rotas das telas.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-016 e §US-ESTOQUE-017, casos UC-SUPRI-61 a UC-SUPRI-66.
 *
 * CONTA À MÃO (peça a 10,00)
 *   compra de 30 peças = 300,00 a pagar; devolve 2 = 20,00 → fica a pagar 280,00
 *   devolve mais 3 = 30,00 → 250,00; cancela a segunda → 280,00; cancela a primeira → 300,00
 *   em 3 × 100,00, devolver 12 = 120,00 usa as duas primeiras: 200,00 − 120,00 = 80,00, e a terceira segue 100,00
 *
 * @covers-us US-ESTOQUE-016
 * @covers-us US-ESTOQUE-017
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('devolucao_ocorrencias') || ! Schema::hasTable('fin_titulo_agrupamentos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->withoutVite();
    config(['feature-flags.forced_on' => 'useV2ComprasDevolucoes', 'compras.devolucao_expedicao' => false, 'fiscal.devolucao_compra' => false]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loc = EstoqueFixture::locationId($this->biz, '-SUPRI-61');
    $this->quem = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'purchase.delete', 'purchase_order.create', 'purchase_order.view_all',
        'purchase_order.update', 'view_purchase_price', 'manufacturing.access_production', 'financeiro.dashboard.view', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar'], $empresa);
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->quem->id, 'supplier');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    Lojas::entrar($this, $this->quem);
    session(['business_timezone' => 'America/Sao_Paulo']);
    $this->regra = fn (string $regra, bool $liga = true) => app(RegrasDeSuprimentos::class)->definir($this->biz, $regra, $liga ?: null);

    $this->documento = function (string $tipo, string $quando, array $extra = []): int {
        return (int) DB::table('transactions')->insertGetId($extra + [
            'business_id' => $this->biz, 'location_id' => $this->loc, 'type' => $tipo, 'status' => 'ordered', 'payment_status' => 'due', 'contact_id' => $this->fornecedor,
            'ref_no' => 'S61-'.uniqid(), 'transaction_date' => $quando, 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $this->comprar = function (float $qtd, array $extra = []): int {
        $antes = (int) DB::table('transactions')->max('id');
        $this->post('/purchases', Lojas::compra($this->peca, 0, $this->loc, $this->fornecedor, $qtd, $extra))->assertSessionHasNoErrors();

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->where('id', '>', $antes)->value('id');
    };
    $this->json = fn (string $rota, array $dados) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post($rota, $dados);
    $this->devolver = function (int $compra, float $qtd, ?array $acerto = ['opcao' => 'abater']): int {
        $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra)->value('id');
        $r = ($this->json)("/purchase-return/compra/{$compra}/concluir", ['itens' => [['purchase_line_id' => $linha, 'quantidade' => $qtd]], 'locais' => [(string) $linha => $this->loc]] + ($acerto === null ? [] : ['financeiro' => $acerto]))->assertOk();
        $this->flushHeaders();

        return (int) $r->json('ocorrencia.id');
    };
    $this->props = fn (string $rota): array => $this->flushHeaders()->get($rota)->assertOk()->viewData('page')['props'];
    /** A linha da compra na lista: [a pagar, devolução a acertar, situação]. */
    $this->naLista = function (int $compra): array {
        $r = collect(($this->props)('/purchases')['rows'])->firstWhere('id', $compra);

        return [round((float) $r['payment_due'], 2), round((float) $r['return_due'], 2), $r['payment_status']];
    };
    $this->aPagar = fn (): float => round((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'pagar')
        ->whereNull('deleted_at')->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'), 2);
    $this->gaveta = fn (int $id): array => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'PurchaseReturn/Index', 'X-Inertia-Partial-Data' => 'detalhe'])->get("/purchase-return?detalhe={$id}")->assertOk()->json('props.detalhe');
    $this->diferencas = fn () => array_intersect_key(app(ConferenciaDoDinheiro::class)->divergencias($this->biz, null, 0),
        array_flip(['titulo_diferente_da_venda', 'aberto_do_titulo', 'baixa_acima_do_titulo', 'recebido_duas_vezes']));
    $this->antes = ($this->diferencas)();
});

afterEach(fn () => \Carbon\Carbon::setTestNow());

it('UC-SUPRI-61 · a data que nasce no formulário é a de agora, não 3 horas depois', function () {
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-28 21:33:00', 'America/Sao_Paulo'));
    $campo = function (string $html): string {
        expect(preg_match('/<input[^>]*name="transaction_date"[^>]*>/', $html, $m))->toBe(1);
        preg_match('/value="([^"]*)"/', $m[0], $v);

        return $v[1] ?? '';
    };
    foreach (['/purchase-order/create', '/purchase-return/create'] as $rota) {
        expect($campo((string) $this->get($rota)->assertOk()->getContent()))->toBe('28/12/2026 21:33', $rota);
    }
    // As outras portas usam a mesma linha: nenhuma pode voltar a preencher com a data deslocada.
    foreach (['resources/views/purchase/create.blade.php', 'resources/views/purchase_order/create.blade.php', 'resources/views/purchase_return/create.blade.php',
        'resources/views/stock_transfer/create.blade.php', 'Modules/Manufacturing/Resources/views/production/create.blade.php'] as $tela) {
        expect((string) file_get_contents(base_path($tela)))->not->toContain("@format_datetime('now')")->toContain('format_now_local(true)');
    }
});

it('UC-SUPRI-62 · abrir e salvar o pedido não empurra a data nem a entrega', function () {
    $pedido = ($this->documento)('purchase_order', '2026-12-25 19:33:00', ['delivery_date' => '2027-01-04 22:15:00']);
    $html = (string) $this->get("/purchase-order/{$pedido}/edit")->assertOk()->getContent();
    foreach (['transaction_date' => '25/12/2026 19:33', 'delivery_date' => '04/01/2027 22:15'] as $nome => $esperado) {
        expect(preg_match('/<input[^>]*name="'.$nome.'"[^>]*>/', $html, $m))->toBe(1);
        expect($m[0])->toContain('value="'.$esperado.'"');
    }
    foreach (['resources/views/purchase/edit.blade.php', 'resources/views/purchase_return/edit.blade.php', 'resources/views/stock_transfer/edit.blade.php',
        'Modules/Manufacturing/Resources/views/production/edit.blade.php'] as $tela) {
        expect((string) file_get_contents(base_path($tela)))->not->toMatch('/@format_datetime\(\$[a-z_]+->transaction_date\)/');
    }
});

it('UC-SUPRI-63 · a lista mostra a hora do lançamento só na empresa que liga a regra; sem ela, a de sempre', function () {
    $pedido = ($this->documento)('purchase_order', '2026-12-25 19:33:00');
    $ajuste = ($this->documento)('stock_adjustment', '2026-12-25 22:10:00', ['adjustment_type' => 'abnormal', 'status' => 'received', 'contact_id' => null]);
    $ler = function () use ($pedido, $ajuste): array {
        $lista = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
        $a = collect($lista->get('/stock-adjustments')->assertOk()->json('data'))->first(fn ($l) => str_contains((string) $l['action'], "/{$ajuste}"));
        $p = collect($this->get('/purchase-order')->assertOk()->json('data'))->first(fn ($l) => str_contains((string) $l['action'], "/{$pedido}"));

        return [$p['transaction_date'], $a['transaction_date']];
    };
    expect($ler())->toBe(['25/12/2026 22:33', '26/12/2026 01:10']); // ADR 0066: 3 horas a mais, de propósito
    ($this->regra)('hora_certa_nas_listas');
    app()->forgetInstance(\App\Services\Suprimentos\DataDoDocumento::class);
    expect($ler())->toBe(['25/12/2026 19:33', '25/12/2026 22:10']);
    expect(DB::table('transactions')->where('id', $pedido)->value('transaction_date'))->toBe('2026-12-25 19:33:00'); // nada gravado muda
    expect([__('stock_adjustment.normal', [], 'pt'), __('stock_adjustment.abnormal', [], 'pt')])->toBe(['Normal', 'Anormal']);
});

it('UC-SUPRI-64 · devolução nova nasce "Em aberto"; "Vencido" é só o que passou do prazo', function () {
    app()->setLocale('pt');
    expect(__('lang_v1.due'))->toBe('Em aberto')->and(__('lang_v1.overdue'))->toBe('Vencido');
    $id = ($this->devolver)(($this->comprar)(30), 2, null);
    app()->setLocale('pt');
    $d = app(\App\Domain\Devolucao\Services\ConsultaDevolucoesCompra::class)->detalhe($this->biz, $id, ['cancelar' => true, 'editar' => true]);
    expect($d['devolucao_compra']['pagamento_rotulo'])->toBe('Em aberto')->and($d['devolucao_compra']['devido_texto'])->toContain('20,00')->and($d['devolucao_compra']['acertado_texto'])->toBeNull();
});

it('UC-SUPRI-65 · sem a regra nada muda de valor, e a lista avisa a devolução a acertar; com ela, abater desconta na hora e cancelar desfaz', function () {
    $solta = ($this->comprar)(30);
    ($this->devolver)($solta, 2, null);
    expect(($this->naLista)($solta))->toBe([300.0, 20.0, 'due'])->and(($this->aPagar)())->toBe(300.0);

    ($this->regra)('acerto_da_devolucao');
    $compra = ($this->comprar)(30);
    expect(($this->aPagar)())->toBe(600.0);
    $primeira = ($this->devolver)($compra, 2);
    expect(($this->naLista)($compra))->toBe([280.0, 0.0, 'partial'])->and(($this->aPagar)())->toBe(580.0);
    $segunda = ($this->devolver)($compra, 3); // abate da conta que ficou, não da que já foi compensada
    expect(($this->naLista)($compra))->toBe([250.0, 0.0, 'partial'])->and(($this->aPagar)())->toBe(550.0)->and(($this->diferencas)())->toBe($this->antes);

    $detalhe = fn (int $id) => app(\App\Domain\Devolucao\Services\ConsultaDevolucoesCompra::class)->detalhe($this->biz, $id, ['cancelar' => true, 'editar' => true]);
    $d = $detalhe($segunda);
    expect($d['devolucao_compra']['pagamento_rotulo'])->toBe('Acertada')->and($d['devolucao_compra']['devido_texto'])->toContain('0,00')
        ->and($d['devolucao_compra']['acertado_texto'])->toContain('50,00')->and($d['financeiro']['pendente'])->toBeNull();

    // A primeira está por baixo da segunda: fora de ordem é recusado, com o motivo. Na ordem, volta tudo.
    ($this->json)("/purchase-return/ocorrencia/{$primeira}/cancelar", ['motivo' => 'engano'])->assertStatus(422);
    ($this->json)("/purchase-return/ocorrencia/{$segunda}/cancelar", ['motivo' => 'engano'])->assertOk();
    expect(($this->naLista)($compra))->toBe([280.0, 0.0, 'partial']);
    ($this->json)("/purchase-return/ocorrencia/{$primeira}/cancelar", ['motivo' => 'engano'])->assertOk();
    expect(($this->naLista)($compra))->toBe([300.0, 0.0, 'due'])->and(($this->aPagar)())->toBe(600.0)->and(($this->diferencas)())->toBe($this->antes);
    expect(($this->naLista)($solta))->toBe([300.0, 20.0, 'due']); // a devolução de antes da regra segue como estava

    // Pago o que sobrou (280,00), a compra está paga por inteiro e a devolução não se cancela mais.
    $terceira = ($this->devolver)($compra, 2);
    $sobrou = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'pagar')->where('status', 'aberto')->where('valor_aberto', 280)->sole();
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta S65', 'account_number' => '1', 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '1', 'carteira' => '1',
        'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Loja Fictícia', 'created_at' => now(), 'updated_at' => now()]);
    $this->flushHeaders()->post("/financeiro/unificado/{$sobrou->id}/baixar", ['valor_baixa' => 280, 'conta_bancaria_id' => $banco])->assertSessionHasNoErrors();
    expect(($this->naLista)($compra))->toBe([0.0, 0.0, 'paid'])->and(($this->aPagar)())->toBe(300.0);
    expect(($this->json)("/purchase-return/ocorrencia/{$terceira}/cancelar", ['motivo' => 'engano'])->assertStatus(422)->json('mensagem'))->toContain('já foi paga');
});

it('UC-SUPRI-66 · compra em parcelas: abate da que vence primeiro, só até cobrir o valor; outra empresa não muda', function () {
    app(\App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'parcelas_na_compra', true);
    ($this->regra)('acerto_da_devolucao');
    $plano = array_map(fn (int $dias) => ['vencimento' => now()->addDays($dias)->toDateString(), 'valor' => '100.00', 'forma_pagamento' => 'boleto'], [30, 60, 90]);
    $compra = ($this->comprar)(30, ['parcelas_compra' => $plano]);
    ($this->devolver)($compra, 12);
    $abertas = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->fornecedor)->where('tipo', 'pagar')->whereIn('status', ['aberto', 'parcial'])->orderBy('vencimento')
        ->get()->map(fn ($t) => [substr((string) $t->vencimento, 0, 10), (float) $t->valor_aberto])->all();
    expect($abertas)->toBe([[now()->addDays(30)->toDateString(), 80.0], [now()->addDays(90)->toDateString(), 100.0]])->and(($this->naLista)($compra)[0])->toBe(180.0);
    expect(app(RegrasDeSuprimentos::class)->ligada((int) $this->seededSupportClientTenant()->id, 'acerto_da_devolucao'))->toBeFalse()
        ->and(\App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::acertado((int) $this->seededSupportClientTenant()->id, [$compra]))->toBe([]); // [T0]
});

it('UC-SUPRI-67 · abatimento em duas parcelas: a lista fecha no centavo com o que sobrou a pagar', function () {
    app(\App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'parcelas_na_compra', true);
    ($this->regra)('acerto_da_devolucao');
    // 100,00 em 3,33 + 8,34 + 88,33; devolve 10,00, que pega as duas primeiras: 2,85 + 7,14 dava 9,99 e a lista, 90,01.
    $plano = array_map(fn (int $dias, string $valor) => ['vencimento' => now()->addDays($dias)->toDateString(), 'valor' => $valor, 'forma_pagamento' => 'boleto'], [30, 60, 90], ['3.33', '8.34', '88.33']);
    $compra = ($this->comprar)(10, ['parcelas_compra' => $plano]);
    ($this->devolver)($compra, 1);
    expect(($this->naLista)($compra))->toBe([90.0, 0.0, 'partial'])->and(($this->aPagar)())->toBe(90.0);
});

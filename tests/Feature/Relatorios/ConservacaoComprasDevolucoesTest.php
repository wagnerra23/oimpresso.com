<?php

declare(strict_types=1);

use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Testes de CONSERVAÇÃO (ADR 0482 D-G4) — vendas, compras e devoluções no Lucro e Prejuízo e nos
 * relatórios de /reports. Onda 1: cada teste afirma a REGRA da ADR (D12, D13, D15, D-G4), não o que o
 * código faz hoje. Os marcados "FALHA HOJE" no docblock do test() são a prova de onde o valor se perde;
 * nenhum código de produção muda nesta onda.
 *
 * Números redondos, conta à mão em cada caso. Janela em 2099 (junho e julho), local próprio de cada
 * teste. Tenant 98 (dono) × 99 (vítima), ADR 0358 — nunca biz=4.
 *
 * Prefixo `cvc` nas funções (o escopo global do Pest é compartilhado).
 *
 * @see memory/decisions/0482-regras-contabeis-dos-relatorios-nenhum-valor-se-perde.md
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest'];
    $this->entrarCom = function (array $permissoes, array $sessao = []) {
        $user = $this->usuarioComPermissoes($permissoes, $this->business);
        $this->actingAs($user);
        session(['user.business_id' => $this->business->id, 'user.id' => $user->id, 'business.id' => $this->business->id] + $sessao);

        return $user;
    };
});

afterEach(function () {
    Carbon::setTestNow();
});

function cvcFornecedor(int $businessId, int $criador): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'supplier', 'name' => 'CVC Fornecedor '.uniqid(), 'mobile' => '0',
        'contact_id' => 'CVC-'.uniqid(), 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cvcCliente(int $businessId, int $criador): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'customer', 'name' => 'CVC Cliente '.uniqid(), 'mobile' => '0',
        'contact_id' => 'CVC-'.uniqid(), 'contact_status' => 'active', 'created_by' => $criador,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * Compra de N unidades a 10,00, sem imposto, com o status pedido. Fixture de cenário (o que está sob
 * teste é a LEITURA do relatório). @return array{0:int,1:int} [compra, linha]
 */
function cvcCompra(int $businessId, int $local, int $criador, $produto, float $qtd, string $status, string $data = '2099-06-10 10:00:00', string $pagamento = 'paid'): array
{
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => $local, 'created_by' => $criador,
        'contact_id' => cvcFornecedor($businessId, $criador), 'type' => 'purchase', 'status' => $status,
        'payment_status' => $pagamento, 'ref_no' => 'CVC-'.uniqid(), 'transaction_date' => $data,
        'total_before_tax' => $qtd * 10, 'final_total' => $qtd * 10, 'tax_amount' => 0, 'discount_amount' => 0,
        'shipping_charges' => 0, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => $qtd,
        'pp_without_discount' => '10.0000', 'purchase_price' => '10.0000', 'purchase_price_inc_tax' => '10.0000',
        'item_tax' => 0, 'quantity_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$compra, $linha];
}

/** Props da tela nova do Lucro e Prejuízo. */
function cvcLucro($teste, array $filtros): array
{
    $r = $teste->withHeaders($teste->inertia)->get('/reports/profit-loss?'.http_build_query(['tela' => 'nova'] + $filtros));
    $r->assertOk();
    $teste->assertSame('Relatorios/LucroPrejuizo/Index', $r->json('component'), 'A rota do Lucro e Prejuízo não abriu a Page esperada.');

    return $r->json('props');
}

/** Valor de uma linha da coluna `esquerda`/`direita` do Lucro e Prejuízo, pelo rótulo. */
function cvcLinha(array $props, string $lado, string $rotulo): float
{
    $item = collect($props[$lado])->firstWhere('rotulo', $rotulo);
    test()->assertNotNull($item, "Rótulo '{$rotulo}' ausente da coluna '{$lado}' do Lucro e Prejuízo.");

    return (float) $item['valor'];
}

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// D12 — compra só entra no estoque e no custo quando RECEBIDA
// ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Conta à mão: compra recebida 10 un × 10,00 = 100,00 · pedido ("ordered") 5 un × 10,00 = 50,00 ·
 * pendente ("pending") 3 un × 10,00 = 30,00. Pela D12: total de compras 100,00 e estoque final 100,00.
 *
 * FALHA HOJE: TransactionUtil::getPurchaseTotals (app/Utils/TransactionUtil.php:2482) filtra só
 * `type = purchase`, sem `status`; getOpeningClosingStock (:3889) exclui só `type = purchase_order`.
 * O relatório mostra 180,00 nas duas linhas.
 */
test('UC-CONS-VC-01 D12 — compra pedida ou pendente não entra no total de compras nem no estoque final', function () {
    ($this->entrarCom)(['profit_loss_report.view', 'access_all_locations']);
    $local = EstoqueFixture::locationId($this->business->id, '-CVC1-'.uniqid());
    $user = (int) auth()->id();

    cvcCompra($this->business->id, $local, $user, EstoqueFixture::singleProduct($this->business->id), 10, 'received');
    cvcCompra($this->business->id, $local, $user, EstoqueFixture::singleProduct($this->business->id), 5, 'ordered');
    cvcCompra($this->business->id, $local, $user, EstoqueFixture::singleProduct($this->business->id), 3, 'pending');

    // Caminho 1: o que a regra manda, direto no banco — só a compra recebida.
    $recebidas = (float) DB::table('transactions')->where('business_id', $this->business->id)
        ->where('location_id', $local)->where('type', 'purchase')->where('status', 'received')->sum('total_before_tax');
    $this->assertEqualsWithDelta(100.0, $recebidas, 0.001, 'Fixture: a compra recebida deveria somar 100,00.');

    // Caminho 2: o relatório.
    $props = cvcLucro($this, ['location_id' => $local, 'start_date' => '2099-06-01', 'end_date' => '2099-06-30']);
    $this->assertEqualsWithDelta($recebidas, cvcLinha($props, 'esquerda', 'Total de compras (sem imposto e desconto)'), 0.001,
        'D12: compra "ordered"/"pending" entrou no Total de compras do Lucro e Prejuízo (getPurchaseTotals não filtra status).');
    $this->assertEqualsWithDelta(100.0, cvcLinha($props, 'direita', 'Estoque final (preço de compra)'), 0.001,
        'D12: compra "ordered"/"pending" entrou no Estoque final (getOpeningClosingStock só exclui purchase_order).');
})->skip('PROVA DE PERDA ADR 0482 — D12: compra pedido/pendente no total e no estoque — sai na onda de custo e estoque (run 47383108298 do main)');

/**
 * Isolamento 98 × 99. O 99 tem uma compra recebida de 70 un × 10,00 = 700,00 no local dele. Pedir o
 * local do 99 pela tela do 98 devolve 0 nas compras e no estoque; sem filtro de local, a janela do 98
 * mostra só os 100,00 dele. PASSA HOJE (controle Tier 0).
 */
test('UC-CONS-VC-02 Tier 0 — compra do negócio 99 não aparece no Lucro e Prejuízo do 98', function () {
    ($this->entrarCom)(['profit_loss_report.view', 'access_all_locations']);
    $user = (int) auth()->id();
    $local = EstoqueFixture::locationId($this->business->id, '-CVC2-'.uniqid());
    cvcCompra($this->business->id, $local, $user, EstoqueFixture::singleProduct($this->business->id), 10, 'received', '2099-06-12 10:00:00');

    $alheio = $this->seededSupportClientTenant();
    $this->assertNotSame($this->business->id, $alheio->id, 'Pré-condição: o tenant vítima tem de ser outro negócio.');
    $donoAlheio = \App\User::factory()->create(['business_id' => $alheio->id])->id;
    $localAlheio = EstoqueFixture::locationId($alheio->id, '-CVC2-'.uniqid());
    cvcCompra($alheio->id, $localAlheio, $donoAlheio, EstoqueFixture::singleProduct($alheio->id), 70, 'received', '2099-06-12 10:00:00');

    $periodo = ['start_date' => '2099-06-01', 'end_date' => '2099-06-30'];
    $doAlheio = cvcLucro($this, ['location_id' => $localAlheio] + $periodo);
    $this->assertEqualsWithDelta(0.0, cvcLinha($doAlheio, 'esquerda', 'Total de compras (sem imposto e desconto)'), 0.001,
        'Tier 0: a compra do negócio 99 apareceu no Lucro e Prejuízo do 98.');
    $this->assertEqualsWithDelta(0.0, cvcLinha($doAlheio, 'direita', 'Estoque final (preço de compra)'), 0.001,
        'Tier 0: o estoque do negócio 99 apareceu no Lucro e Prejuízo do 98.');

    $doDono = cvcLucro($this, $periodo);
    $this->assertEqualsWithDelta(100.0, cvcLinha($doDono, 'esquerda', 'Total de compras (sem imposto e desconto)'), 0.001,
        'Sem filtro de local, a janela do 98 deveria ter só a compra de 100,00 dele (nunca os 700,00 do 99).');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// D13 — devolução de compra abate o título a pagar
// ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Conta à mão: compra recebida 10 un × 10,00 = 100,00, a prazo → título a pagar 100,00 em aberto.
 * Devolução de 3 un pelo caminho real (POST /purchase-return) = 30,00. Pela D13 o título fica em
 * aberto 100,00 − 30,00 = 70,00.
 *
 * FALHA HOJE: Modules/Financeiro não trata `purchase_return` (só DevolucaoVendaTituloService, para
 * sell_return) — o título segue em 100,00.
 */
test('UC-CONS-VC-03 D13 — devolução de compra abate o título a pagar no Financeiro', function () {
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Tabela fin_titulos ausente — rode com as migrations do Financeiro.');
    }
    ($this->entrarCom)(['purchase.update', 'purchase.view', 'access_all_locations'], [
        'business' => [
            'id' => $this->business->id, 'quantity_precision' => 2, 'date_format' => 'd/m/Y', 'time_format' => 24,
            'ref_no_prefixes' => ['purchase_return' => 'CVC'],
        ],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    $local = EstoqueFixture::locationId($this->business->id, '-CVC3-'.uniqid());
    $produto = EstoqueFixture::singleProduct($this->business->id);
    EstoqueFixture::setStock($produto, 0, $local, 10);
    [$compra, $linha] = cvcCompra($this->business->id, $local, (int) auth()->id(), $produto, 10, 'received', '2099-06-10 10:00:00', 'due');

    // Fixture: o título a pagar da compra, aberto pelo mesmo serviço que o TransactionObserver usa.
    app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao(\App\Transaction::findOrFail($compra));
    $aberto = fn () => (float) DB::table('fin_titulos')->where('business_id', $this->business->id)
        ->where('origem', 'compra')->where('origem_id', $compra)->whereNull('parcela_numero')->value('valor_aberto');
    $this->assertEqualsWithDelta(100.0, $aberto(), 0.001, 'Pré-condição: o título a pagar da compra deveria nascer com 100,00 em aberto.');

    // Caminho real: a devolução pela tela.
    $this->post('/purchase-return', ['transaction_id' => $compra, 'returns' => [$linha => '3'], 'tax_amount' => '0'])
        ->assertRedirect('purchase-return');
    $devolucao = DB::table('transactions')->where('type', 'purchase_return')->where('return_parent_id', $compra)->first();
    $this->assertNotNull($devolucao, 'Âncora: a devolução de compra não foi gravada — o teste não chegou ao Financeiro.');
    $this->assertEqualsWithDelta(30.0, (float) $devolucao->final_total, 0.001, 'Âncora: a devolução de 3 × 10,00 deveria valer 30,00.');

    $this->assertEqualsWithDelta(70.0, $aberto(), 0.001,
        'D13: a devolução de compra (30,00) não abateu o título a pagar — Modules/Financeiro não trata purchase_return.');
})->skip('PROVA DE PERDA ADR 0482 — D13: devolução de compra não abate o título — sai na onda de custo e estoque (run 47383108298 do main)');

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// D13 — devolução de venda cai no mês da devolução
// ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Conta à mão: venda em 05/06/2099 de 5 un × 10,00 = 50,00. Devolve 2 un (20,00) em 15/06/2099 e
 * 3 un (30,00) em 15/07/2099, pelo serviço real (OcorrenciaDevolucaoVenda::registrar com data).
 * Pela D13: "Devoluções de venda" = 20,00 em junho e 30,00 em julho; o mês de junho não muda depois.
 *
 * FALHA HOJE: OcorrenciaDevolucaoVenda::sincronizarAcumulador
 * (app/Domain/Devolucao/Services/OcorrenciaDevolucaoVenda.php:634-700) mantém UM sell_return por venda,
 * com o total acumulado; `receber()` não passa a data no cabeçalho, então o acumulador nasce com
 * `now()` (:685) e a 2ª parte só reescreve o total. As duas partes caem num mês só.
 */
test('UC-CONS-VC-04 D13 — devolução de venda em duas vezes: cada parte cai no seu mês', function () {
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — rode com as migrations.");
        }
    }
    $user = ($this->entrarCom)(['profit_loss_report.view', 'access_all_locations']);
    $local = EstoqueFixture::locationId($this->business->id, '-CVC4-'.uniqid());
    $produto = EstoqueFixture::singleProduct($this->business->id);
    EstoqueFixture::setStock($produto, 0, $local, 5);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $local, 5, 10.00);
    DB::table('transactions')->where('id', $venda['transaction_id'])->update(['transaction_date' => '2099-06-05 10:00:00']);

    // O serviço gera o número de referência pelo Util, que lê request()->session(). Chamado fora de uma
    // requisição HTTP, o request não tem sessão (RuntimeException "Session store not set on request" no
    // run 47347479077). Mesmo idioma de tests/Feature/Calculo/CalculoValorClienteTest.php.
    request()->setLaravelSession(app('session.store'));

    $servico = app(OcorrenciaDevolucaoVenda::class);
    $devolver = fn (float $qtd, string $data) => $servico->registrar(
        $this->business->id, $venda['transaction_id'],
        [['sell_line_id' => $venda['sell_line_id'], 'quantidade' => $qtd]],
        ['created_by' => $user->id], $data
    );
    $devolver(2, '2099-06-15 10:00:00');
    $devolver(3, '2099-07-15 10:00:00');

    // Âncora: as duas partes foram efetivadas (5 un devolvidas na linha).
    $this->assertEqualsWithDelta(5.0, (float) DB::table('transaction_sell_lines')->where('id', $venda['sell_line_id'])->value('quantity_returned'), 0.0001,
        'Âncora: as duas devoluções (2 + 3) não chegaram à linha da venda.');

    // Caminho 1: direto no banco, devolução de venda por mês.
    $doMes = fn (string $ini, string $fim) => (float) DB::table('transactions')->where('business_id', $this->business->id)
        ->where('type', 'sell_return')->where('return_parent_id', $venda['transaction_id'])
        ->whereDate('transaction_date', '>=', $ini)->whereDate('transaction_date', '<=', $fim)->sum('total_before_tax');
    $this->assertEqualsWithDelta(20.0, $doMes('2099-06-01', '2099-06-30'), 0.001, 'D13: a devolução de junho (20,00) não está em junho no banco.');
    $this->assertEqualsWithDelta(30.0, $doMes('2099-07-01', '2099-07-31'), 0.001, 'D13: a devolução de julho (30,00) não está em julho no banco.');

    // Caminho 2: o Lucro e Prejuízo de cada mês.
    $junho = cvcLucro($this, ['location_id' => $local, 'start_date' => '2099-06-01', 'end_date' => '2099-06-30']);
    $julho = cvcLucro($this, ['location_id' => $local, 'start_date' => '2099-07-01', 'end_date' => '2099-07-31']);
    $this->assertEqualsWithDelta(20.0, cvcLinha($junho, 'esquerda', 'Devoluções de venda'), 0.001,
        'D13: o Lucro e Prejuízo de junho não mostra a devolução de 20,00 feita em junho.');
    $this->assertEqualsWithDelta(30.0, cvcLinha($julho, 'esquerda', 'Devoluções de venda'), 0.001,
        'D13: o Lucro e Prejuízo de julho não mostra a devolução de 30,00 feita em julho.');
})->skip('PROVA DE PERDA ADR 0482 — D13: devolução em dois meses cai num mês só — sai na correção do acumulador (venda, [W]) (run 47383108298 do main)');

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// D15 / D-G4 — venda gerada por OS entra no lucro bruto
// ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Conta à mão: OS do Repair com valor 500,00, sem peças, concluída em 10/06/2099 → o
 * JobSheetObserver gera a venda de 500,00. Sem custo de material lançado, a D15/D-G4 exigem que o
 * lucro bruto do período conte essa receita: lucro bruto = 500,00 (e a venda tem itens, D15).
 *
 * FALHA HOJE: o JobSheetObserver (Modules/Repair/Observers/JobSheetObserver.php:111) cria a venda sem
 * transaction_sell_lines; TransactionUtil::getGrossProfit (:4696) soma só a partir das linhas, então o
 * "Total de vendas" mostra 500,00 e o lucro bruto 0,00. O ServiceOrderObserver do OficinaAuto (:114)
 * tem o mesmo desenho (e ainda grava location_id null) — não coberto aqui, ver relatório.
 */
test('UC-CONS-VC-05 D15 — venda gerada por OS sem itens não some do lucro bruto do Lucro e Prejuízo', function () {
    foreach (['repair_job_sheets', 'repair_statuses'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — rode com as migrations do Repair.");
        }
    }
    if (! Schema::hasColumn('transactions', 'os_ref') || ! Schema::hasColumn('transactions', 'cancelled_at')) {
        $this->markTestSkipped('Colunas os_ref/cancelled_at ausentes — rode as migrations do Repair.');
    }
    $user = ($this->entrarCom)(['profit_loss_report.view', 'access_all_locations']);
    $local = EstoqueFixture::locationId($this->business->id, '-CVC5-'.uniqid());

    $aberto = \Modules\Repair\Entities\RepairStatus::create([
        'business_id' => $this->business->id, 'name' => 'CVC Aberto '.uniqid(), 'is_completed_status' => false, 'sort_order' => 1, 'status_color' => '#ccc',
    ]);
    $entregue = \Modules\Repair\Entities\RepairStatus::create([
        'business_id' => $this->business->id, 'name' => 'CVC Entregue '.uniqid(), 'is_completed_status' => true, 'sort_order' => 99, 'status_color' => '#10b981',
    ]);
    $os = \Modules\Repair\Entities\JobSheet::create([
        'business_id' => $this->business->id, 'location_id' => $local, 'contact_id' => cvcCliente($this->business->id, $user->id),
        'job_sheet_no' => 'CVC-OS-'.uniqid(), 'service_type' => 'carry_in', 'serial_no' => 'SN-'.uniqid(),
        'status_id' => $aberto->id, 'estimated_cost' => 500.00, 'created_by' => $user->id, 'service_staff' => $user->id,
    ]);

    // Caminho real: concluir a OS dispara o observer, que fatura com Carbon::now().
    Carbon::setTestNow('2099-06-10 10:00:00');
    $os->update(['status_id' => $entregue->id]);
    Carbon::setTestNow();

    $venda = DB::table('transactions')->where('business_id', $this->business->id)
        ->where('repair_job_sheet_id', $os->id)->whereNull('cancelled_at')->first();
    $this->assertNotNull($venda, 'Âncora: concluir a OS não gerou a venda derivada — o observer não rodou.');
    $this->assertEqualsWithDelta(500.0, (float) $venda->final_total, 0.001, 'Âncora: a venda da OS deveria valer 500,00.');

    $this->assertGreaterThan(0, DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->count(),
        'D15: a venda gerada pela OS não tem itens — o lucro bruto (calculado por linha) não a enxerga.');

    $props = cvcLucro($this, ['location_id' => $local, 'start_date' => '2099-06-01', 'end_date' => '2099-06-30']);
    $this->assertEqualsWithDelta(500.0, cvcLinha($props, 'direita', 'Total de vendas (sem imposto e desconto)'), 0.001,
        'Âncora: a venda da OS deveria estar no Total de vendas do mês.');
    $this->assertEqualsWithDelta(500.0, (float) $props['resultado']['lucro_bruto'], 0.001,
        'D15/D-G4: o lucro bruto ignorou a receita de 500,00 da venda gerada pela OS (getGrossProfit só soma linhas).');
})->skip('PROVA DE PERDA ADR 0482 — D15: venda de OS sem itens fora do lucro bruto — sai na onda das OS (run 47383108298 do main)');

// ─────────────────────────────────────────────────────────────────────────────────────────────────
// D-G4 — o último dia do período inteiro
// ─────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Conta à mão: venda de 4 un × 25,00 = 100,00 às 23:59:30 de 30/06/2099 (último dia da janela).
 * Pela D1/D-G4 ela pertence a junho: aparece em Vendas por produto (1 linha, subtotal 100,00) e em
 * Clientes e fornecedores (vendas 100,00 do cliente). Controle: a mesma venda em 15/06/2099 10:00
 * aparece nos dois (prova que o filtro do cliente está certo e só o corte do último dia falha).
 *
 * FALHA HOJE: telaVendasPorProduto (app/Http/Controllers/ReportController.php:2889) fecha o período em
 * "YYYY-MM-DD 23:59" (corta 23:59:01–23:59:59); consultaContatos (:412, filtro em ~:461) compara
 * `transaction_date <= 'YYYY-MM-DD'`, que exclui o último dia inteiro depois de 00:00:00 (o fim vem
 * de telaContatos, ~:498).
 */
test('UC-CONS-VC-06 D-G4 — venda às 23:59:30 do último dia aparece em Vendas por produto e em Clientes e fornecedores', function () {
    $user = ($this->entrarCom)(['purchase_n_sell_report.view', 'contacts_report.view', 'access_all_locations'], [
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24,
        'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    $local = EstoqueFixture::locationId($this->business->id, '-CVC6-'.uniqid());

    $vender = function (string $data) use ($user, $local): array {
        $cliente = cvcCliente($this->business->id, $user->id);
        $produto = EstoqueFixture::singleProduct($this->business->id);
        $venda = DB::table('transactions')->insertGetId([
            'business_id' => $this->business->id, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'due', 'contact_id' => $cliente, 'transaction_date' => $data,
            'total_before_tax' => 100, 'final_total' => 100, 'created_by' => $user->id, 'essentials_duration' => 0,
            'invoice_no' => 'CVC-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('transaction_sell_lines')->insert([
            'transaction_id' => $venda, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
            'quantity' => 4, 'quantity_returned' => 0, 'unit_price' => 25, 'unit_price_inc_tax' => 25,
            'unit_price_before_discount' => 25, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$cliente, $venda];
    };
    $periodo = ['tela' => 'nova', 'start_date' => '2099-06-01', 'end_date' => '2099-06-30'];
    $vendasPorProduto = function (int $cliente) use ($periodo): array {
        $r = $this->withHeaders($this->inertia)->get('/reports/product-sell-report?'.http_build_query($periodo + ['customer_id' => $cliente]));
        $r->assertOk();

        return $r->json('props.linhas');
    };
    $clientes = function (int $cliente) use ($periodo): array {
        $r = $this->withHeaders($this->inertia)->get('/reports/customer-supplier?'.http_build_query($periodo + ['contact_id' => $cliente]));
        $r->assertOk();

        return $r->json('props.linhas');
    };

    // Controle: no meio do período a venda aparece nos dois.
    [$clienteManha] = $vender('2099-06-15 10:00:00');
    $this->assertCount(1, $vendasPorProduto($clienteManha), 'Controle: a venda de 15/06 deveria aparecer em Vendas por produto.');
    $this->assertEqualsWithDelta(100.0, (float) (collect($clientes($clienteManha))->first()['vendas'] ?? 0), 0.001,
        'Controle: a venda de 15/06 deveria aparecer em Clientes e fornecedores.');

    // A regra: às 23:59:30 do último dia também.
    [$clienteNoite] = $vender('2099-06-30 23:59:30');
    $linhas = $vendasPorProduto($clienteNoite);
    $this->assertCount(1, $linhas, 'D-G4: a venda das 23:59:30 do último dia sumiu de Vendas por produto (fim do período em "23:59").');
    $this->assertEqualsWithDelta(100.0, (float) ($linhas[0]['subtotal'] ?? 0), 0.001, 'D-G4: subtotal da venda das 23:59:30 em Vendas por produto.');
    $this->assertEqualsWithDelta(100.0, (float) (collect($clientes($clienteNoite))->first()['vendas'] ?? 0), 0.001,
        'D-G4: a venda das 23:59:30 do último dia sumiu de Clientes e fornecedores (fim do período sem horário).');
})->skip('PROVA DE PERDA ADR 0482 — último dia do período cortado em Vendas por produto — sai nos consertos de relatório (run 47383108298 do main)');

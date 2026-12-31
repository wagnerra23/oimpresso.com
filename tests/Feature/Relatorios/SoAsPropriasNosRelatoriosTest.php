<?php

declare(strict_types=1);
// Cobre UC-RVP-09, UC-RPV-10 e UC-COM-10 (casos.md de VendasProduto, PagamentosVenda e Report/SalesRepresentative).

use App\Services\Acesso\Alcance;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;

/**
 * Regra `relatorios_so_as_proprias`: desligada, os relatórios de venda continuam mostrando tudo a quem os abre; ligada,
 * quem só vê as próprias na lista de Vendas vê só as próprias também aqui. Tenant 98 × 99 (ADR 0358).
 */
uses(DatabaseTransactions::class);

const SPR_ABAS = ['product-sell-report', 'product-sell-grouped-report', 'product-sell-grouped-by?group_by=category', 'product-sell-grouped-by?group_by=brand'];
const SPR_PERIODO = ['start_date' => '2032-03-01', 'end_date' => '2032-03-31'];
const SPR_BASE = ['purchase_n_sell_report.view', 'sales_representative.view', 'access_all_locations'];

beforeEach(function () {
    if (! Schema::hasTable('acesso_alcances') || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
    $this->biz = (int) $this->business->id;
    $this->eu = $this->usuarioComPermissoes([...SPR_BASE, 'view_own_sell_only'], $this->business);
    $this->colega = $this->usuarioComPermissoes(['view_own_sell_only'], $this->business);
    $this->daEquipe = $this->usuarioComPermissoes(['view_own_sell_only'], $this->business);
    DB::table('users')->whereIn('id', [$this->eu->id, $this->colega->id])->update(['cmmsn_percent' => 10]);

    $this->loja = EstoqueFixture::locationId($this->biz, '-SPR-'.uniqid());
    $p = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($p, 0, $this->loja, 50);
    $this->produto = [$p->productId, $p->variations[0]['variation_id']];
    $this->cliente = CenarioDeLojas::contato($this->biz, $this->eu->id, 'customer');

    $this->minha = sprVenda($this, $this->eu, 100);
    $this->doColega = sprVenda($this, $this->colega, 200);
    $this->comMinhaComissao = sprVenda($this, $this->colega, 40, ['commission_agent' => $this->eu->id]);
    $this->vendaDaEquipe = sprVenda($this, $this->daEquipe, 50);
    sprEntrar($this, $this->eu);
});

function sprVenda($teste, User $quem, float $total, array $mais = []): int
{
    $id = DB::table('transactions')->insertGetId($mais + ['business_id' => $teste->biz, 'location_id' => $teste->loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $teste->cliente, 'transaction_date' => '2032-03-10 10:00:00', 'final_total' => $total, 'total_before_tax' => $total, 'created_by' => $quem->id,
        'essentials_duration' => 0, 'invoice_no' => 'SPR-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $teste->produto[0], 'variation_id' => $teste->produto[1], 'quantity' => 1, 'quantity_returned' => 0,
        'unit_price' => $total, 'unit_price_inc_tax' => $total, 'unit_price_before_discount' => $total, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    sprPagamento($teste, $id, $total);

    return $id;
}

function sprPagamento($teste, ?int $venda, float $valor, ?int $pai = null): int
{
    return DB::table('transaction_payments')->insertGetId(['transaction_id' => $venda, 'parent_id' => $pai, 'business_id' => $teste->biz, 'amount' => $valor, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => '2032-03-11 10:00:00', 'payment_ref_no' => 'SPR-P-'.uniqid(), 'created_by' => $teste->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function sprEntrar($teste, User $quem): void
{
    $teste->actingAs(User::findOrFail($quem->id));
    session(['user.business_id' => $quem->business_id, 'user.id' => $quem->id, 'business.id' => $quem->business_id, 'business.date_format' => 'd/m/Y', 'business.time_format' => 24,
        'business.currency_precision' => 2, 'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

function sprLigar($teste, ?int $empresa = null): void
{
    app(RegrasDaEmpresa::class)->salvar($empresa ?? $teste->biz, ['relatorios_so_as_proprias' => true]);
}

function sprPermite(User $quem, string ...$permissoes): void
{
    foreach ($permissoes as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
    }
    User::findOrFail($quem->id)->givePermissionTo($permissoes);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

function sprUrl(string $rota, array $q = []): string
{
    return '/reports/'.$rota.(str_contains($rota, '?') ? '&' : '?').http_build_query($q + SPR_PERIODO);
}

function sprNova($teste, string $rota, array $q = []): array
{
    return $teste->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get(sprUrl($rota, $q))->assertOk()->json('props');
}

function sprJson($teste, string $rota, array $q = []): \Illuminate\Testing\TestResponse
{
    return $teste->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get(sprUrl($rota, $q));
}

/** Soma da coluna no JSON que a clássica lê. */
function sprClassica($teste, string $rota, string $coluna, array $q = []): float
{
    $linhas = sprJson($teste, $rota, $q + ['draw' => 1, 'start' => 0, 'length' => -1])->assertOk()->json('data');

    return round(array_sum(array_map(fn ($l) => (float) (preg_match('/data-orig-value="([^"]*)"/', (string) $l[$coluna], $m) ? $m[1] : 0), $linhas)), 2);
}

/** As quatro abas com subtotal, na nova e na clássica, e as vendas da aba com a compra. */
function sprConfere($teste, float $total, bool $avisa): void
{
    foreach (SPR_ABAS as $aba) {
        $nova = sprNova($teste, $aba);
        expect((float) $nova['rodape']['subtotal'])->toBe($total, $aba)->and($nova['so_as_proprias'])->toBe($avisa)
            ->and(sprClassica($teste, $aba, 'subtotal'))->toBe($total, 'clássica '.$aba);
    }
}

it('UC-RVP-09 desligada, Vendas por produto mostra tudo como sempre; ligada, só as próprias, na nova e na clássica', function () {
    sprConfere($this, 390.0, false);
    sprLigar($this);
    sprConfere($this, 100.0, true);

    $csv = $this->flushHeaders()->get(sprUrl('product-sell-report', ['formato' => 'csv']))->assertOk()->streamedContent();
    expect($csv)->toContain(DB::table('transactions')->where('id', $this->minha)->value('invoice_no'))
        ->not->toContain(DB::table('transactions')->where('id', $this->doColega)->value('invoice_no'));
});

it('UC-RVP-09 a aba com a compra de origem também só traz as próprias', function () {
    $compra = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loja, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
        'contact_id' => $this->cliente, 'transaction_date' => '2032-03-01 08:00:00', 'final_total' => 1, 'total_before_tax' => 1, 'created_by' => $this->colega->id, 'essentials_duration' => 0,
        'ref_no' => 'SPR-C', 'created_at' => now(), 'updated_at' => now()]);
    $linha = DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'product_id' => $this->produto[0], 'variation_id' => $this->produto[1], 'quantity' => 9, 'pp_without_discount' => 1,
        'purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    foreach (DB::table('transaction_sell_lines')->whereIn('transaction_id', [$this->minha, $this->doColega])->pluck('id') as $item) {
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $item, 'purchase_line_id' => $linha, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    $vendas = fn () => collect(sprNova($this, 'product-sell-report-with-purchase')['linhas'])->pluck('venda_id')->sort()->values()->all();
    expect($vendas())->toBe([$this->minha, $this->doColega]);
    sprLigar($this);
    expect($vendas())->toBe([$this->minha]);
});

it('UC-RVP-09 a comissão e a equipe entram conforme a permissão da lista; quem vê todas não muda', function () {
    sprLigar($this);
    sprPermite($this->eu, 'view_commission_agent_sell');
    sprEntrar($this, $this->eu);
    sprConfere($this, 140.0, true);

    app(Alcance::class)->salvar(User::findOrFail($this->eu->id), [$this->daEquipe->id], []);
    sprConfere($this, 190.0, true);

    sprPermite($this->eu, 'direct_sell.view');
    sprEntrar($this, $this->eu);
    sprConfere($this, 390.0, false);
});

it('UC-RVP-09 a regra de uma empresa não muda a outra', function () {
    sprLigar($this, $this->biz === 98 ? 99 : 98);
    sprConfere($this, 390.0, false);
});

it('UC-RPV-10 Pagamentos de venda segue a regra, com a parte da venda no recebimento de várias', function () {
    // Um recebimento de 60 que paga 30 da minha e 30 da do colega.
    $pai = sprPagamento($this, null, 60);
    sprPagamento($this, $this->minha, 30, $pai);
    sprPagamento($this, $this->doColega, 30, $pai);
    $nova = fn (array $q = []) => round((float) sprNova($this, 'sell-payment-report', $q)['total_pagina'], 2);

    expect($nova())->toBe(450.0)->and(sprClassica($this, 'sell-payment-report', 'amount'))->toBe(450.0);
    sprLigar($this);
    expect($nova())->toBe(130.0)->and(sprClassica($this, 'sell-payment-report', 'amount'))->toBe(130.0);
    // A própria comissão aparece inteira, mesmo na venda que outra pessoa lançou; a do colega, não.
    expect(sprClassica($this, 'sell-payment-report', 'amount', ['commission_agent' => $this->eu->id]))->toBe(40.0);
    DB::table('transactions')->where('id', $this->doColega)->update(['commission_agent' => $this->colega->id]);
    expect(sprClassica($this, 'sell-payment-report', 'amount', ['commission_agent' => $this->colega->id]))->toBe(0.0);
});

it('UC-COM-10 os totais do vendedor seguem a regra: vendas, devoluções, despesas e comissão', function () {
    foreach ([[$this->minha, 15], [$this->doColega, 25]] as [$venda, $valor]) {
        DB::table('transactions')->insert(['business_id' => $this->biz, 'location_id' => $this->loja, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'paid', 'contact_id' => $this->cliente,
            'return_parent_id' => $venda, 'transaction_date' => '2032-03-12 10:00:00', 'final_total' => $valor, 'total_before_tax' => $valor, 'created_by' => $this->colega->id,
            'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach ([[$this->eu, 7], [$this->colega, 9]] as [$quem, $valor]) {
        DB::table('transactions')->insert(['business_id' => $this->biz, 'location_id' => $this->loja, 'type' => 'expense', 'status' => 'final', 'payment_status' => 'paid', 'expense_for' => $quem->id,
            'transaction_date' => '2032-03-12 10:00:00', 'final_total' => $valor, 'total_before_tax' => $valor, 'created_by' => $this->colega->id,
            'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
    $vendas = fn (array $q = []) => array_map('floatval', sprJson($this, 'sales-representative-total-sell', $q)->assertOk()->json());
    $despesa = fn () => (float) sprJson($this, 'sales-representative-total-expense')->assertOk()->json('total_expense');
    $comissao = fn (User $quem) => sprJson($this, 'sales-representative-total-commission', ['commission_agent' => $quem->id]);

    expect($vendas())->toBe(['total_sell_exc_tax' => 390.0, 'total_sell_return_exc_tax' => 40.0, 'total_sell' => 350.0])->and($despesa())->toBe(16.0);
    $comissao($this->colega)->assertOk();

    sprLigar($this);
    expect($vendas())->toBe(['total_sell_exc_tax' => 100.0, 'total_sell_return_exc_tax' => 15.0, 'total_sell' => 85.0])->and($despesa())->toBe(7.0)
        ->and($vendas(['created_by' => $this->colega->id])['total_sell_exc_tax'])->toBe(0.0);
    $comissao($this->colega)->assertForbidden();
    expect((float) $comissao($this->eu)->assertOk()->json('total_commission'))->toBe(4.0);

    $props = sprNova($this, 'sales-representative-report');
    expect($props['so_as_proprias'])->toBeTrue()->and(collect($props['vendedores'])->pluck('id')->filter()->values()->all())->toBe([$this->eu->id]);

    sprPermite($this->eu, 'all_expense.access');
    sprEntrar($this, $this->eu);
    expect($despesa())->toBe(16.0);
});

<?php

declare(strict_types=1);
// Cobre UC-RPC-01, UC-RPC-02, UC-RPC-03 (resources/js/Pages/Relatorios/PagamentosCompra/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

// Valor por três caminhos: JSON do DataTable da Blade × props da Page × soma direta em
// transaction_payments. Fornecedor e janela (2099) próprios do teste. Tenant 98 × 99 (ADR 0358).

uses(DatabaseTransactions::class);

const RPC_INICIO = '2099-09-01';
const RPC_FIM = '2099-09-30';

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->business);
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest'];

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
    // A coluna de valor do DataTable da Blade formata com Util::num_f, que lê a moeda da sessão
    // (o SetSessionData põe isso no login de verdade).
    session(['currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
});

/** Uma compra do fornecedor com N pagamentos em minutos distintos (valores 10, 11, ...). @return int id do fornecedor */
function rpcCenario(int $businessId, int $criador, int $n): int
{
    $fornecedor = DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'supplier', 'name' => 'RPC '.uniqid(), 'mobile' => '0',
        'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => EstoqueFixture::locationId($businessId), 'type' => 'purchase',
        'status' => 'received', 'payment_status' => 'paid', 'contact_id' => $fornecedor, 'transaction_date' => '2099-09-01 09:00:00',
        'final_total' => 1000, 'total_before_tax' => 1000, 'created_by' => $criador, 'essentials_duration' => 0,
        'ref_no' => 'RPC-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    for ($i = 0; $i < $n; $i++) {
        DB::table('transaction_payments')->insert([
            'transaction_id' => $compra, 'business_id' => $businessId, 'amount' => 10 + $i, 'method' => 'cash',
            'is_return' => 0, 'paid_on' => sprintf('2099-09-02 10:%02d:00', $i),
            'payment_ref_no' => 'RPC-'.$i, 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $fornecedor;
}

function rpcPage($teste, int $fornecedor, int $pagina = 1): array
{
    $r = $teste->withHeaders($teste->inertia)->get('/reports/purchase-payment-report?'.http_build_query([
        'tela' => 'nova', 'supplier_id' => $fornecedor, 'start_date' => RPC_INICIO, 'end_date' => RPC_FIM, 'page' => $pagina,
    ]));
    $r->assertOk();
    expect($r->json('component'))->toBe('Relatorios/PagamentosCompra/Index');

    return $r->json('props');
}

test('UC-RPC-01 valor — valores por pagamento = JSON do DataTable da Blade = soma direta', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 3); // 10, 11, 12

    // Caminho 1: o JSON que o DataTable da Blade pede, com as colunas e a ordem do report.js.
    $colunas = [];
    foreach (['', 'payment_ref_no', 'paid_on', 'amount', 'supplier', 'method', 'ref_no', 'action'] as $i => $c) {
        $colunas[$i] = ['data' => $c, 'name' => $c, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']];
    }
    $dt = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/purchase-payment-report?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => -1,
            'columns' => $colunas, 'order' => [['column' => 2, 'dir' => 'desc']], 'search' => ['value' => '', 'regex' => 'false'],
            'supplier_id' => $fornecedor, 'start_date' => RPC_INICIO, 'end_date' => RPC_FIM]));
    $dt->assertOk();
    expect($dt->json('error'))->toBeNull();
    $blade = collect($dt->json('data'))->mapWithKeys(function ($l) {
        preg_match('/data-orig-value="([^"]+)"/', (string) $l['amount'], $m);

        return [(int) $l['DT_RowId'] => (float) ($m[1] ?? 'NaN')];
    })->sortKeys()->all();

    // Caminho 2: a Page.
    $props = rpcPage($this, $fornecedor);
    $page = collect($props['linhas'])->mapWithKeys(fn ($l) => [(int) $l['id'] => (float) $l['valor']])->sortKeys()->all();
    expect($page)->toEqual($blade);

    // Caminho 3: soma direta, sem a consulta do controller.
    $direto = DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
        ->where('tp.business_id', $this->business->id)->where('t.contact_id', $fornecedor)
        ->pluck('tp.amount', 'tp.id')->map(fn ($v) => (float) $v)->sortKeys()->all();
    expect($page)->toEqual($direto);

    // Conta à mão: 10 + 11 + 12 = 33 no total da página.
    expect(array_values($page))->toEqualCanonicalizing([10.0, 11.0, 12.0]);
    expect((float) $props['total_pagina'])->toEqual(33.0);
});

test('UC-RPC-02 — 25 por página, mais recente primeiro; total só da página', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 26); // valores 10..35, o 35 é o mais recente

    $p1 = rpcPage($this, $fornecedor, 1);
    expect($p1['linhas'])->toHaveCount(25);
    expect($p1['paginacao'])->toMatchArray(['atual' => 1, 'ultima' => 2, 'total' => 26]);
    expect((float) $p1['linhas'][0]['valor'])->toEqual(35.0);
    expect((float) $p1['total_pagina'])->toEqual((float) array_sum(range(11, 35))); // sem o 10, que cai na página 2

    $p2 = rpcPage($this, $fornecedor, 2);
    expect($p2['linhas'])->toHaveCount(1);
    expect((float) $p2['linhas'][0]['valor'])->toEqual(10.0);
});

test('UC-RPC-03 Tier 0 — pagamento do negócio 99 não aparece; permissão da Blade', function () {
    $alheio = $this->seededSupportClientTenant();
    expect($alheio->id)->not->toBe($this->business->id);
    $donoAlheio = \App\User::factory()->create(['business_id' => $alheio->id])->id;
    $fornecedorAlheio = rpcCenario($alheio->id, $donoAlheio, 3);

    // O 98 pedindo o fornecedor do 99: nada.
    $props = rpcPage($this, $fornecedorAlheio);
    expect($props['linhas'])->toBe([]);
    expect(collect($props['fornecedores'])->pluck('id'))->not->toContain($fornecedorAlheio);
    expect(collect($props['locais'])->pluck('id'))->not->toContain(EstoqueFixture::locationId($alheio->id));

    // Sem a permissão: 403 na tela nova e na Blade.
    $this->actingAs($this->usuarioComPermissoes([], $this->business));
    $this->withHeaders($this->inertia)->get('/reports/purchase-payment-report?tela=nova')->assertForbidden();
    $this->withHeaders([])->get('/reports/purchase-payment-report')->assertForbidden();
});

// ── Onda F-backend (2026-12-14): total do período, compra como link, ordem por coluna, CSV ─────────────

test('UC-RPC-04 valor — total do período = soma de todas as linhas de todas as páginas; o rodapé da página não muda', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 26); // 10..35
    $filtro = ['tela' => 'nova', 'supplier_id' => $fornecedor, 'start_date' => RPC_INICIO, 'end_date' => RPC_FIM];

    $r = $this->withHeaders($this->inertia)->get('/reports/purchase-payment-report?'.http_build_query($filtro));
    $r->assertOk();
    expect($r->json('props'))->not->toHaveKey('total_periodo');
    expect(collect($r->json('deferredProps'))->flatten()->all())->toContain('total_periodo');

    $p1 = rpcPage($this, $fornecedor, 1);
    $p2 = rpcPage($this, $fornecedor, 2);
    $total = (float) $this->withHeaders($this->inertia + [
        'X-Inertia-Partial-Data' => 'total_periodo', 'X-Inertia-Partial-Component' => 'Relatorios/PagamentosCompra/Index',
    ])->get('/reports/purchase-payment-report?'.http_build_query($filtro))->json('props.total_periodo');

    // Soma das linhas das duas páginas = conta à mão (10+…+35 = 585) = soma direta no banco.
    expect($total)->toEqual((float) (collect($p1['linhas'])->sum('valor') + collect($p2['linhas'])->sum('valor')));
    expect($total)->toEqual(585.0);
    expect($total)->toEqual((float) DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
        ->where('tp.business_id', $this->business->id)->where('t.contact_id', $fornecedor)->sum('tp.amount'));
    // Rodapé da página igual a antes: só a página.
    expect((float) $p1['total_pagina'])->toEqual((float) array_sum(range(11, 35)));
    expect((float) $p2['total_pagina'])->toEqual(10.0);
});

test('UC-RPC-05 — a linha traz o id da compra para a referência abrir a compra', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 2);
    $compra = (int) DB::table('transactions')->where('business_id', $this->business->id)->where('contact_id', $fornecedor)->value('id');

    expect(collect(rpcPage($this, $fornecedor)['linhas'])->pluck('compra_id')->unique()->values()->all())->toBe([$compra]);
});

test('UC-RPC-06 — ordem por coluna no servidor (whitelist), valendo em todas as páginas', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 26);
    $pagina = fn (array $q) => $this->withHeaders($this->inertia)->get('/reports/purchase-payment-report?'.http_build_query(
        ['tela' => 'nova', 'supplier_id' => $fornecedor, 'start_date' => RPC_INICIO, 'end_date' => RPC_FIM] + $q))->json('props');

    expect((float) $pagina(['ordem' => 'valor', 'direcao' => 'asc'])['linhas'][0]['valor'])->toEqual(10.0);
    expect((float) $pagina(['ordem' => 'valor', 'direcao' => 'asc', 'page' => 2])['linhas'][0]['valor'])->toEqual(35.0);
    $fora = $pagina(['ordem' => 'amount desc, (select 1)', 'direcao' => 'asc']);
    expect($fora['filtros'])->toMatchArray(['ordem' => 'pago_em', 'direcao' => 'desc']);
    expect((float) $fora['linhas'][0]['valor'])->toEqual(35.0);
});

test('UC-RPC-07 Tier 0 — CSV com os mesmos filtros: todas as linhas, só do meu negócio, com permissão', function () {
    $fornecedor = rpcCenario($this->business->id, $this->user->id, 26);
    $alheio = $this->seededSupportClientTenant();
    $fornecedorAlheio = rpcCenario($alheio->id, \App\User::factory()->create(['business_id' => $alheio->id])->id, 3);
    session(['business.currency_symbol' => 'R$', 'business.currency_precision' => 2]);

    $csv = $this->get('/reports/purchase-payment-report?'.http_build_query([
        'tela' => 'nova', 'formato' => 'csv', 'supplier_id' => $fornecedor, 'start_date' => RPC_INICIO, 'end_date' => RPC_FIM,
    ]));
    $csv->assertOk();
    $linhas = array_values(array_filter(explode("\n", substr($csv->streamedContent(), 3))));
    expect($linhas[0])->toBe('Ref.;"Pago em";Valor;Fornecedor;Forma;Compra');
    expect($linhas)->toHaveCount(27);
    expect($linhas[1])->toContain('"R$ 35,00"');

    $deOutro = $this->get('/reports/purchase-payment-report?'.http_build_query(['tela' => 'nova', 'formato' => 'csv', 'supplier_id' => $fornecedorAlheio]));
    expect(array_values(array_filter(explode("\n", substr($deOutro->streamedContent(), 3)))))->toHaveCount(1);

    $this->actingAs($this->usuarioComPermissoes([], $this->business));
    $this->get('/reports/purchase-payment-report?tela=nova&formato=csv')->assertForbidden();
});

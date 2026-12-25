<?php
// @covers-us US-SELL-071

declare(strict_types=1);

use App\System;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Facades\Module;
use Tests\Support\WithSeededTenant;

/**
 * O que o ensaio de demonstração achou na tela da venda (UC-VSHOW-29 e 30 de `Sells/Show.casos.md`) e no custo do menu.
 *
 * Tenant 98 (ADR 0358). Lane: sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('transactions')) {
        $this->markTestSkipped('Requer MySQL com o schema do núcleo.');
    }
    $this->biz = $this->seededTenant();
});

it('UC-VSHOW-29 · a venda e a compra abertas direto pelo endereço montam o menu lateral', function (string $uri) {
    $rota = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array('GET', $r->methods(), true));

    expect($rota)->not->toBeNull()->and($rota->gatherMiddleware())->toContain('AdminSidebarMenu');
})->with(['sells/{id}', 'purchases/{id}']);

it('UC-VSHOW-30 · o histórico da venda fala português: Pix pelo nome e nada de nome interno', function () {
    $user = $this->usuarioComPermissoes(['sale.history.view', 'direct_sell.view', 'sell.view'], $this->biz);
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'partial', 'invoice_no' => 'VS30-'.uniqid(),
        'transaction_date' => now(), 'final_total' => 100, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        'location_id' => DB::table('business_locations')->where('business_id', $this->biz->id)->value('id'),
        'contact_id' => DB::table('contacts')->where('business_id', $this->biz->id)->value('id'),
    ]);
    DB::table('business')->where('id', $this->biz->id)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_2' => 'Vale']])]);
    foreach (['custom_pay_1' => 40, 'custom_pay_2' => 10] as $forma => $valor) {
        DB::table('transaction_payments')->insert(['business_id' => $this->biz->id, 'transaction_id' => $venda, 'amount' => $valor, 'method' => $forma, 'paid_on' => now(), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('activity_log')->insert(['log_name' => 'sales.transaction', 'description' => 'created', 'subject_id' => $venda, 'subject_type' => \App\Transaction::class, 'causer_id' => $user->id, 'causer_type' => \App\User::class, 'business_id' => $this->biz->id, 'properties' => '[]', 'created_at' => now(), 'updated_at' => now()]);

    $eventos = $this->actingAs($user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $user->id])
        ->getJson("/api/sells/{$venda}/timeline-unified")->assertOk()->json('events');
    $de = fn (string $tipo) => array_values(array_filter($eventos, fn ($e) => $e['type'] === $tipo));

    expect(array_column($de('payment'), 'description'))->toEqualCanonicalizing(['Pix', 'Vale'])
        ->and($de('activity')[0]['title'])->toBe('Venda criada')
        ->and($de('activity')[0]['description'])->toBeNull();
});

it('UC-VSHOW-31 · a venda manda a nota da linha, que diz as peças da OS', function () {
    $user = $this->usuarioComPermissoes(['direct_sell.view', 'sell.view'], $this->biz);
    $p = \Tests\Support\EstoqueFixture::singleProduct($this->biz->id);
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'VS31-'.uniqid(), 'is_direct_sale' => 1,
        'transaction_date' => now(), 'final_total' => 10, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        'location_id' => DB::table('business_locations')->where('business_id', $this->biz->id)->value('id'),
        'contact_id' => DB::table('contacts')->where('business_id', $this->biz->id)->value('id'),
    ]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 1, 'unit_price' => 10,
        'unit_price_inc_tax' => 10, 'unit_price_before_discount' => 10, 'item_tax' => 0, 'sell_line_note' => "Banner = 8,00\nAdesivo = 2,00", 'created_at' => now(), 'updated_at' => now()]);
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $detalhe = $this->actingAs($user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $user->id])
        ->get("/sells/{$venda}", ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail'])->assertOk()->json('props.detail');
    expect($detalhe['lines'][0]['note'])->toBe("Banner = 8,00\nAdesivo = 2,00");
    // Código que só serve para faturar a OS não aparece para quem lê a venda.
    $sku = new ReflectionMethod(\App\Http\Controllers\SellController::class, 'skuParaMostrar');
    expect($sku->invoke(app(\App\Http\Controllers\SellController::class), 'CV-MATERIAL'))->toBe('')
        ->and($sku->invoke(app(\App\Http\Controllers\SellController::class), 'PAST-01'))->toBe('PAST-01');
});

it('o menu lê os módulos instalados de uma vez só, com a mesma resposta de perguntar um a um', function () {
    System::addProperty('financeiro_version', '1.0');
    System::removeProperty('kb_version');
    $util = new ModuleUtil;
    $umAUm = collect(Module::toCollection()->toArray())->pluck('name')->filter(fn ($n) => $util->isModuleInstalled($n))->values()->all();

    $leituras = 0;
    DB::listen(function ($q) use (&$leituras) {
        $leituras += (int) str_contains($q->sql, '`system`');
    });
    $deUmaVez = (new ReflectionMethod($util, 'instalados'))->invoke($util, Module::toCollection()->toArray());

    expect(array_column($deUmaVez, 'name'))->toBe($umAUm)->toContain('Financeiro')->not->toContain('KB')
        ->and($leituras)->toBe(1);
});

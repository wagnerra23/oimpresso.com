<?php

declare(strict_types=1);

use App\Contracts\Producao\OrdensDoMaterial;
use App\Http\Middleware\HandleInertiaRequests;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Services\ProcessoDaOrdem;
use Tests\Support\EstoqueFixture;

/**
 * UC-CMP-15 · da compra recebida à OS que usa o material (passagem Compras → Produção).
 *
 * Arranjo, tenant fictício 98 contra 99 (ADR 0358): lona (insumo) · banner com receita de lona · OS do
 * banner em Aguardando material · compra da lona no mesmo local. Só leitura: nada baixa nem reserva.
 * ⚠️ SKIP em SQLite ou sem Fabricação: leia assertions, não "0 failed" (LC-13).
 *
 * @see resources/js/Pages/Compras/Index.casos.md — UC-CMP-15
 * @covers-uc UC-CMP-15
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mfg_recipes') || ! Schema::hasTable('pcp_ordens') || ! Schema::hasTable('pcp_consumos')) {
        $this->markTestSkipped('Exige o schema MySQL com Fabricação e Produção migradas (lane compras-pest).');
    }
    $this->pacote = true;
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm !== 'producao_module' || $this->pacote));

    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->comprador = $this->usuarioComPermissoes(['compras.view', 'access_all_locations', 'producao.access'], $this->B98);
    $this->semProducao = $this->usuarioComPermissoes(['compras.view', 'access_all_locations'], $this->B98);

    $this->cenario = function (int $biz): array {
        app(ProcessoDaOrdem::class)->garantir($biz);
        $local = EstoqueFixture::locationId($biz);
        $dono = EstoqueFixture::userId($biz);
        $lona = EstoqueFixture::singleProduct($biz);
        $banner = EstoqueFixture::singleProduct($biz, false);
        $vLona = (int) $lona->variations[0]['variation_id'];
        $vBanner = (int) $banner->variations[0]['variation_id'];
        $receita = DB::table('mfg_recipes')->insertGetId(['product_id' => $banner->productId, 'variation_id' => $vBanner,
            'total_quantity' => 1, 'final_price' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mfg_recipe_ingredients')->insert(['mfg_recipe_id' => $receita, 'variation_id' => $vLona, 'quantity' => 6,
            'created_at' => now(), 'updated_at' => now()]);

        $tx = fn (string $tipo, string $status, string $ref) => DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $local,
            'type' => $tipo, 'status' => $status, 'ref_no' => $ref, 'payment_status' => 'due', 'transaction_date' => '2026-12-10 09:00:00',
            'final_total' => 100, 'total_before_tax' => 100, 'essentials_duration' => 0, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
        $compra = $tx('purchase', 'received', 'C15-'.uniqid());
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $lona->productId, 'variation_id' => $vLona, 'quantity' => 20,
            'quantity_returned' => 0, 'pp_without_discount' => 5, 'purchase_price' => 5, 'purchase_price_inc_tax' => 5, 'item_tax' => 0,
            'created_at' => now(), 'updated_at' => now()]);

        $os = function (string $etapa) use ($biz, $tx, $banner, $vBanner): Ordem {
            $stage = DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')
                ->where('p.business_id', $biz)->where('p.id', app(ProcessoDaOrdem::class)->garantir($biz)->id)->where('s.key', $etapa)->value('s.id');

            // SUPERADMIN: fixture das duas empresas; o escopo é provado nos asserts.
            return Ordem::withoutGlobalScopes()->create(['business_id' => $biz, 'transaction_id' => $tx('sell', 'final', 'V15-'.uniqid()),
                'transaction_sell_line_id' => random_int(1000000, 9999999), 'product_id' => $banner->productId, 'variation_id' => $vBanner,
                'quantidade' => '2.0000', 'current_stage_id' => $stage]);
        };

        return ['local' => $local, 'compra' => $compra, 'lona' => $lona->productId, 'vLona' => $vLona, 'os' => $os];
    };

    /** `compra_detalhe` como a gaveta recebe (recarga parcial da prop deferida). */
    $this->detalhe = function ($user, int $compra) {
        $r = $this->actingAs($user)->withSession(['user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]])
            ->get('/compras?compra_id='.$compra, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
                'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
                'X-Inertia-Partial-Data' => 'compra_detalhe', 'X-Inertia-Partial-Component' => 'Compras/Index'])->assertOk();

        return $r->json('props.compra_detalhe');
    };
});

it('UC-CMP-15 · a compra mostra a OS que espera o material, some quando a OS baixa, e a data da compra aparece', function () {
    $c = ($this->cenario)($this->b98);
    $espera = ($c['os'])('aguardando_material');
    $naFila = ($c['os'])('na_fila');
    ($c['os'])('concluida'); // já acabou: não usa mais o material

    $d = ($this->detalhe)($this->comprador, $c['compra']);
    expect(array_column($d['ordens'], 'id'))->toBe([$espera->id, $naFila->id])
        ->and($d['ordens'][0]['numero'])->toBe('OP '.$espera->id)
        ->and($d['ordens'][0]['situacao'])->toBe('aguardando_material')
        ->and(substr((string) $d['transaction_date'], 0, 10))->toBe('2026-12-10');

    // Baixou a lona: a OS sai da lista; a outra continua.
    Schema::disableForeignKeyConstraints();
    try {
        DB::table('pcp_consumos')->insert(['business_id' => $this->b98, 'ordem_id' => $naFila->id, 'programacao_id' => 1, 'user_id' => $this->comprador->id,
            'product_id' => $c['lona'], 'variation_id' => $c['vLona'], 'quantidade' => '12.0000', 'custo' => '60.0000', 'chave' => 'c15-'.uniqid(),
            'transaction_id' => $naFila->transaction_id, 'transaction_sell_line_id' => $naFila->transaction_sell_line_id, 'momento' => now(), 'created_at' => now(), 'updated_at' => now()]);
    } finally {
        Schema::enableForeignKeyConstraints();
    }
    expect(array_column(($this->detalhe)($this->comprador, $c['compra'])['ordens'], 'id'))->toBe([$espera->id]);
});

it('UC-CMP-15 · sem producao.access ou sem o pacote de Produção a compra abre e a lista vem vazia', function () {
    $c = ($this->cenario)($this->b98);
    ($c['os'])('aguardando_material');

    expect(($this->detalhe)($this->comprador, $c['compra'])['ordens'])->toHaveCount(1); // controle positivo
    $sem = ($this->detalhe)($this->semProducao, $c['compra']);
    expect($sem['id'])->toBe($c['compra'])->and($sem['ordens'])->toBe([]);

    $this->pacote = false;
    expect(($this->detalhe)($this->comprador, $c['compra'])['ordens'])->toBe([]);
});

it('UC-CMP-15 · [T0] a OS da 99 não aparece para a 98, nem com o material e o local da 99 na mão', function () {
    $la = ($this->cenario)($this->b99);
    $os99 = ($la['os'])('aguardando_material');
    $svc = app(OrdensDoMaterial::class);

    expect(array_column($svc->abertas($this->b99, $la['local'], [$la['vLona']]), 'id'))->toBe([$os99->id]); // controle: a dona vê
    expect($svc->abertas($this->b98, $la['local'], [$la['vLona']]))->toBe([]);
    expect(($this->detalhe)($this->comprador, $la['compra']))->toBeNull();
});

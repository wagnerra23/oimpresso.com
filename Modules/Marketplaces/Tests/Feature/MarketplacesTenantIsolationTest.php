<?php

declare(strict_types=1);
// @covers-us US-MKT-001

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Entities\WebhookRecebido;
use Modules\Marketplaces\Services\MarketplacesAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant Tier 0 do Marketplaces (ADR 0093 · ADR 0358): as 4 tabelas de negócio
 * (mkt_account_credentials, mkt_listings, mkt_orders, mkt_webhook_log), empresas fictícias 98 × 99.
 * Cada caso prova pelos DOIS lados — trocar a sessão troca o que se vê, em vez de esvaziar — e
 * fecha com o controle sem escopo (as duas linhas existem; o filtro é real).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (FK para business/products). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS (ADR 0358).');
    }
    foreach (['mkt_marketplaces', 'mkt_account_credentials', 'mkt_listings', 'mkt_orders', 'mkt_webhook_log'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Marketplaces não rodaram.");
        }
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([MarketplacesAcesso::PERMISSAO, MarketplacesAcesso::PERMISSAO_CONECTAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([MarketplacesAcesso::PERMISSAO, MarketplacesAcesso::PERMISSAO_CONECTAR], $this->seededSupportClientTenant());
    // Catálogo é somente leitura pelo Model: a fixture entra por DB::table, como o seed.
    DB::table('mkt_marketplaces')->insertOrIgnore(['slug' => 'mercado_livre_iso', 'nome' => 'Mercado Livre (isolamento)', 'created_at' => now(), 'updated_at' => now()]);
    $this->mkt = (int) Marketplace::query()->where('slug', 'mercado_livre_iso')->value('id');

    $this->r98 = mktIsoSemear($this->b98, (int) $this->u98->id, $this->mkt);
    $this->r99 = mktIsoSemear($this->b99, (int) $this->u99->id, $this->mkt);
});

const MKT_ISO_MODELS = [
    'conta' => ContaVendedor::class,
    'anuncio' => Anuncio::class,
    'pedido' => PedidoMarketplace::class,
    'webhook' => WebhookRecebido::class,
];

function mktIsoComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Uma linha em cada tabela de negócio para a empresa dada. @return array<string, int> ids por chave de MKT_ISO_MODELS */
function mktIsoSemear(int $biz, int $userId, int $mkt): array
{
    $agora = now();
    $sku = 'MKTISO-'.$biz.'-'.uniqid();
    $unidade = (int) (DB::table('units')->where('business_id', $biz)->value('id')
        ?? DB::table('units')->insertGetId([
            'business_id' => $biz, 'actual_name' => 'Unidade '.$sku, 'short_name' => 'un',
            'allow_decimal' => 0, 'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
        ]));
    $produto = (int) DB::table('products')->insertGetId([
        'business_id' => $biz, 'name' => 'Produto '.$sku, 'type' => 'single', 'unit_id' => $unidade,
        'sku' => $sku, 'enable_stock' => 0, 'alert_quantity' => 0, 'tax_type' => 'exclusive',
        'barcode_type' => 'C128', 'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    // SUPERADMIN: fixture grava nas duas empresas; o escopo é provado nos asserts.
    $conta = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $biz, 'marketplace_id' => $mkt, 'seller_id_external' => 'iso-'.$sku,
    ]);
    $anuncio = Anuncio::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta->id, 'marketplace_id' => $mkt, 'product_id' => $produto,
        'item_id_external' => 'item-'.$sku, 'status' => 'active',
    ]);
    $pedido = PedidoMarketplace::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta->id, 'marketplace_id' => $mkt,
        'order_id_external' => 'ord-'.$sku, 'status_external' => 'paid',
    ]);
    $webhook = WebhookRecebido::withoutGlobalScopes()->create([
        'business_id' => $biz, 'marketplace_id' => $mkt, 'topic' => 'orders_v2',
        'resource_external' => '/orders/ord-'.$sku, 'received_at' => $agora,
    ]);

    return ['conta' => (int) $conta->id, 'anuncio' => (int) $anuncio->id, 'pedido' => (int) $pedido->id, 'webhook' => (int) $webhook->id];
}

it('Marketplaces · listagem: cada empresa vê só o seu nas 4 tabelas, pelos dois lados', function () {
    foreach ([[$this->u98, $this->r98, $this->r99, $this->b98], [$this->u99, $this->r99, $this->r98, $this->b99]] as [$user, $meu, $outro, $biz]) {
        mktIsoComo($this, $user);
        foreach (MKT_ISO_MODELS as $chave => $model) {
            $ids = $model::query()->pluck('id')->map('intval')->all();
            expect($ids)->toContain($meu[$chave])->not->toContain($outro[$chave])
                ->and($model::query()->pluck('business_id')->map('intval')->unique()->values()->all())->toBe([$biz]);
        }
    }

    // Controle sem escopo: as duas linhas de cada tabela existem — o filtro acima é real.
    foreach (MKT_ISO_MODELS as $chave => $model) {
        // SUPERADMIN: controle negativo do teste de isolamento.
        expect($model::withoutGlobalScopes()->whereIn('id', [$this->r98[$chave], $this->r99[$chave]])->count())->toBe(2);
    }
});

it('Marketplaces · busca por id da outra empresa devolve vazio, e o próprio id volta (dois lados)', function () {
    foreach ([[$this->u98, $this->r98, $this->r99], [$this->u99, $this->r99, $this->r98]] as [$user, $meu, $outro]) {
        mktIsoComo($this, $user);
        foreach (MKT_ISO_MODELS as $chave => $model) {
            expect($model::query()->find($outro[$chave]))->toBeNull()
                ->and($model::query()->whereKey($outro[$chave])->exists())->toBeFalse()
                ->and($model::query()->find($meu[$chave]))->not->toBeNull();
        }
    }
});

it('Marketplaces · escrita com id da outra empresa na rota dá 404 e não altera nada (com controle positivo)', function () {
    if (! Schema::hasColumn('mkt_account_credentials', 'location_id')) {
        $this->markTestSkipped('Coluna mkt_account_credentials.location_id ausente (US-MKT-008 não migrou).');
    }
    $GLOBALS['mkt_iso_pacote'] = [$this->b98, $this->b99];
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === MarketplacesAcesso::PACOTE ? in_array((int) $biz, $GLOBALS['mkt_iso_pacote'], true) : true);
    app()->instance(ModuleUtil::class, $fake);

    $local = fn (int $biz) => (int) (DB::table('business_locations')->where('business_id', $biz)->value('id') ?: DB::table('business_locations')->insertGetId([
        'business_id' => $biz, 'name' => 'Local iso '.$biz, 'country' => 'Brasil', 'state' => 'SP', 'city' => 'Teste', 'zip_code' => '0',
        'invoice_scheme_id' => DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Esq iso '.uniqid(), 'scheme_type' => 'blank']),
        'invoice_layout_id' => DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'Lay iso '.uniqid()]),
        'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));
    $loc98 = $local($this->b98);
    $loc99 = $local($this->b99);

    foreach ([[$this->u98, $this->r98, $this->r99, $loc98], [$this->u99, $this->r99, $this->r98, $loc99]] as [$user, $meu, $outro, $loc]) {
        $como = fn () => $this->actingAs($user)->withSession(['user.business_id' => (int) $user->business_id]);

        // SUPERADMIN: retrato da conta da outra empresa antes da tentativa (a volta anterior pode ter gravado nela).
        $antes = ContaVendedor::withoutGlobalScopes()->find($outro['conta'])->location_id;
        $como()->patch('/marketplaces/contas/'.$outro['conta'].'/local', ['location_id' => $loc])->assertNotFound();
        // SUPERADMIN: releitura direta — a conta da outra empresa segue como estava, sem o local desta.
        $depois = ContaVendedor::withoutGlobalScopes()->find($outro['conta'])->location_id;
        expect($depois)->toBe($antes)->and((int) $depois)->not->toBe($loc);

        // Controle positivo: a mesma sessão grava na própria conta.
        $como()->patch('/marketplaces/contas/'.$meu['conta'].'/local', ['location_id' => $loc])->assertRedirect();
        // SUPERADMIN: releitura direta.
        expect((int) ContaVendedor::withoutGlobalScopes()->find($meu['conta'])->location_id)->toBe($loc);
    }
});

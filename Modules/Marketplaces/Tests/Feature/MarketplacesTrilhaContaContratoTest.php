<?php

declare(strict_types=1);
// @covers-us US-MKT-003
// @covers-us US-MKT-008

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Services\ContasVendedor;
use Modules\Marketplaces\Services\MarketplacesAcesso;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Trilha da conta de marketplace (auditoria 2026-12-22, L2 PR4): quem conectou a conta e quem
 * mudou o local de venda — o local decide onde a venda entra e de onde sai o estoque — ficam em
 * `activity_log` (`marketplaces.conta`), com antes→depois, data e a empresa do registro, que é o
 * que o Modules/Auditoria lista. Token nunca entra na trilha; renovação não é conexão.
 * HTTP do ML é falso. Tenant 98 contra 99 (ADR 0358). SKIP em SQLite.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasColumn('mkt_account_credentials', 'location_id') || ! Schema::hasTable('activity_log')) {
        $this->markTestSkipped('Precisa do schema MySQL com mkt_* e activity_log (ADR 0358).');
    }
    config([
        'marketplaces.mercado_livre.client_id' => 'app-teste',
        'marketplaces.mercado_livre.client_secret' => 'segredo-app-teste',
        'marketplaces.mercado_livre.redirect_uri' => 'https://erp.example/cb',
        'marketplaces.mercado_livre.token_url' => 'https://ml-falso.example/oauth/token',
    ]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([MarketplacesAcesso::PERMISSAO, MarketplacesAcesso::PERMISSAO_CONECTAR], $this->seededTenant());
    $this->ml = (int) Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->value('id');

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === MarketplacesAcesso::PACOTE ? in_array((int) $biz, [$this->b98, $this->b99], true) : true);
    app()->instance(ModuleUtil::class, $fake);
});

function mktTrilha(int $contaId, ?string $evento = null)
{
    return DB::table('activity_log')->where('log_name', 'marketplaces.conta')
        ->where('subject_type', ContaVendedor::class)->where('subject_id', $contaId)
        ->when($evento !== null, fn ($q) => $q->where('event', $evento))
        ->orderBy('id')->get();
}

it('conectar registra quem conectou, quando e a empresa da conta, sem o token', function () {
    $this->actingAs($this->u98);
    $conta = app(ContasVendedor::class)->gravarTokens($this->b98, $this->ml, [
        'access_token' => 'acesso-secreto', 'refresh_token' => 'refresh-secreto', 'expires_in' => 21600, 'user_id' => 'trilha-1', 'scope' => null,
    ]);

    $log = mktTrilha((int) $conta->id, 'conectada');
    expect($log)->toHaveCount(1)
        ->and((int) $log[0]->causer_id)->toBe((int) $this->u98->id)
        ->and((int) $log[0]->business_id)->toBe($this->b98)
        ->and($log[0]->created_at)->not->toBeNull()
        ->and($log[0]->description)->toBe('conta de marketplace conectada')
        ->and((string) $log[0]->properties)->not->toContain('acesso-secreto')
        ->and((string) $log[0]->properties)->not->toContain('refresh-secreto');
});

it('reconectar registra a situação antes→depois', function () {
    // SUPERADMIN: fixture da conta da 98 que precisava reconectar.
    $conta = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'marketplace_id' => $this->ml, 'seller_id_external' => 'trilha-2',
        'status' => ContaVendedor::STATUS_TOKEN_EXPIRADO,
    ]);

    $this->actingAs($this->u98);
    app(ContasVendedor::class)->gravarTokens($this->b98, $this->ml, [
        'access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 21600, 'user_id' => 'trilha-2', 'scope' => null,
    ]);

    $props = json_decode((string) mktTrilha((int) $conta->id, 'conectada')[0]->properties, true);
    expect($props['old']['status'])->toBe(ContaVendedor::STATUS_TOKEN_EXPIRADO)
        ->and($props['attributes']['status'])->toBe(ContaVendedor::STATUS_ATIVA);
});

it('renovação do token não vira registro de conexão nem de alteração', function () {
    Http::fake(['ml-falso.example/*' => Http::response([
        'access_token' => 'acesso-novo', 'refresh_token' => 'refresh-novo', 'expires_in' => 21600, 'user_id' => 111,
    ])]);
    // SUPERADMIN: fixture da conta da 98 com token vencendo.
    $conta = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'marketplace_id' => $this->ml, 'seller_id_external' => 'trilha-3',
        'access_token' => 'velho', 'refresh_token' => 'refresh-velho', 'access_token_expires_at' => now()->addMinute(),
    ]);

    expect(app(ContasVendedor::class)->tokenValido($conta))->toBe('acesso-novo')
        ->and(mktTrilha((int) $conta->id))->toHaveCount(0);
});

it('mudar o local de venda registra quem mudou e o local antes→depois; recusa de outra empresa não registra', function () {
    $locA = EstoqueFixture::locationId($this->b98, '-TRA');
    $locB = EstoqueFixture::locationId($this->b98, '-TRB');
    // SUPERADMIN: fixture das contas nas duas empresas.
    $conta = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'marketplace_id' => $this->ml, 'seller_id_external' => 'trilha-4', 'location_id' => $locA,
    ]);
    $conta99 = ContaVendedor::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'marketplace_id' => $this->ml, 'seller_id_external' => 'trilha-99',
    ]);
    $como = fn () => $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98]);

    $como()->patch('/marketplaces/contas/'.$conta->id.'/local', ['location_id' => $locB])->assertRedirect();
    $como()->patch('/marketplaces/contas/'.$conta99->id.'/local', ['location_id' => $locB])->assertNotFound();

    $log = mktTrilha((int) $conta->id, 'updated');
    $props = json_decode((string) $log[0]->properties, true);
    expect($log)->toHaveCount(1)
        ->and((int) $log[0]->causer_id)->toBe((int) $this->u98->id)
        ->and((int) $log[0]->business_id)->toBe($this->b98)
        ->and((int) $props['old']['location_id'])->toBe($locA)
        ->and((int) $props['attributes']['location_id'])->toBe($locB)
        ->and(mktTrilha((int) $conta99->id))->toHaveCount(0);
});

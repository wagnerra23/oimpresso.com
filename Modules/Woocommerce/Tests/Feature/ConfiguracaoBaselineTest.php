<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Thread woocommerce/playbook/02, F2 — o que a Blade da configuração (/woocommerce/api-settings) e o salvar
 * (POST /woocommerce/update-api-settings) fazem HOJE, antes da tela React.
 * Tenant 98 × 99 (ADR 0358).
 *
 * @see memory/requisitos/Woocommerce/RUNBOOK-configuracao.md
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('business', 'woocommerce_api_settings')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['superadmin'], $this->business);
    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2WoocommercePainel' ? false : parent::isOn($flag, $attrs);
        }
    });
});

function woocfgBaseGrupo(int $businessId): int
{
    return DB::table('selling_price_groups')->insertGetId([
        'name' => 'WOOCFG '.uniqid(), 'business_id' => $businessId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * O formulário inteiro, como a Blade posta (os 4 segredos de webhook sempre vão, mesmo vazios). Desde o lote 1.3 a Blade
 * manda `manter_segredos`: segredo em branco mantém o salvo.
 */
function woocfgBasePayload(array $sobrescreve = []): array
{
    return $sobrescreve + [
        'manter_segredos' => '1',
        'woocommerce_app_url' => 'https://loja.exemplo.test', 'woocommerce_consumer_key' => 'ck_novo',
        'woocommerce_consumer_secret' => 'cs_novo', 'location_id' => '', 'default_tax_class' => '',
        'product_tax_type' => 'inc', 'default_selling_price_group' => '', 'sync_description_as' => 'long',
        'product_fields_for_create' => ['category'], 'product_fields_for_update' => ['name', 'price'],
        'woocommerce_wh_oc_secret' => 'wh_oc', 'woocommerce_wh_ou_secret' => 'wh_ou',
        'woocommerce_wh_od_secret' => 'wh_od', 'woocommerce_wh_or_secret' => 'wh_or',
    ];
}

test('a Blade da configuração lista só os grupos de preço do negócio da sessão', function () {
    $outro = $this->seededSupportClientTenant();
    $meu = woocfgBaseGrupo($this->business->id);
    $alheio = woocfgBaseGrupo($outro->id);

    $r = $this->get('/woocommerce/api-settings');

    $r->assertOk()->assertViewIs('woocommerce::woocommerce.api_settings');
    $grupos = collect($r->viewData('price_groups'));
    expect($grupos->has($meu))->toBeTrue();
    expect($grupos->has($alheio))->toBeFalse();
});

test('o salvar grava no negócio da sessão, não toca o outro, e segredo em branco mantém o salvo', function () {
    $outro = $this->seededSupportClientTenant();
    $antesDoOutro = DB::table('business')->where('id', $outro->id)->value('woocommerce_api_settings');
    DB::table('business')->where('id', $this->business->id)->update([
        'woocommerce_api_settings' => json_encode(['woocommerce_consumer_key' => 'ck_antigo', 'woocommerce_consumer_secret' => 'cs_antigo']),
        'woocommerce_wh_oc_secret' => 'wh_antigo',
    ]);

    $this->post('/woocommerce/update-api-settings', woocfgBasePayload([
        'woocommerce_consumer_secret' => '', 'woocommerce_wh_oc_secret' => '',
    ]))->assertRedirect();

    $meu = DB::table('business')->where('id', $this->business->id)->first();
    $json = json_decode($meu->woocommerce_api_settings, true);
    expect($json['woocommerce_app_url'])->toBe('https://loja.exemplo.test');
    expect($json['woocommerce_consumer_key'])->toBe('ck_novo');
    // Lote 1.3: antes o campo em branco apagava; a Blade não mostra mais o segredo, então em branco = manter.
    expect($json['woocommerce_consumer_secret'])->toBe('cs_antigo');
    expect($meu->woocommerce_wh_oc_secret)->toBe('wh_antigo');
    expect($meu->woocommerce_wh_ou_secret)->toBe('wh_ou');
    expect(DB::table('business')->where('id', $outro->id)->value('woocommerce_api_settings'))->toBe($antesDoOutro);
});

function woocfgBaseLocal(int $businessId): int
{
    $esq = DB::table('invoice_schemes')->insertGetId(['business_id' => $businessId, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
    $lay = DB::table('invoice_layouts')->insertGetId(['business_id' => $businessId, 'name' => 'Lay '.uniqid()]);

    return DB::table('business_locations')->insertGetId([
        'business_id' => $businessId, 'name' => 'WOOCFG '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Teste',
        'zip_code' => '00000000', 'invoice_scheme_id' => $esq, 'invoice_layout_id' => $lay, 'is_active' => 1,
    ]);
}

// Lote 1.1 (auditoria Woocommerce 2026-12-22, S6) — o salvar passa pelo UpdateApiSettingsRequest.

test('Tier 0 — local de outra empresa é recusado no salvar e nada é gravado', function () {
    $outro = $this->seededSupportClientTenant();
    $alheio = woocfgBaseLocal($outro->id);
    $antes = DB::table('business')->where('id', $this->business->id)->value('woocommerce_api_settings');

    $this->post('/woocommerce/update-api-settings', woocfgBasePayload(['location_id' => (string) $alheio]))
        ->assertRedirect()->assertSessionHasErrors('location_id');

    expect(DB::table('business')->where('id', $this->business->id)->value('woocommerce_api_settings'))->toBe($antes);
});

test('Tier 0 — grupo de preço de outra empresa é recusado no salvar', function () {
    $outro = $this->seededSupportClientTenant();
    $alheio = woocfgBaseGrupo($outro->id);

    $this->post('/woocommerce/update-api-settings', woocfgBasePayload(['default_selling_price_group' => (string) $alheio]))
        ->assertRedirect()->assertSessionHasErrors('default_selling_price_group');
});

test('local e grupo de preço da própria empresa são aceitos; chave desconhecida não entra no JSON', function () {
    $local = woocfgBaseLocal($this->business->id);
    $grupo = woocfgBaseGrupo($this->business->id);

    $this->post('/woocommerce/update-api-settings', woocfgBasePayload([
        'location_id' => (string) $local, 'default_selling_price_group' => (string) $grupo, 'chave_inventada' => 'x',
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $meu = DB::table('business')->where('id', $this->business->id)->first();
    $json = json_decode($meu->woocommerce_api_settings, true);
    expect((int) $json['location_id'])->toBe($local);
    expect((int) $json['default_selling_price_group'])->toBe($grupo);
    expect(array_key_exists('chave_inventada', $json))->toBeFalse();
    // Segredo de webhook fica só na coluna própria.
    expect(array_key_exists('woocommerce_wh_oc_secret', $json))->toBeFalse();
    expect($meu->woocommerce_wh_oc_secret)->toBe('wh_oc');
});

test('URL da loja inválida é recusada', function () {
    $this->post('/woocommerce/update-api-settings', woocfgBasePayload(['woocommerce_app_url' => 'não é url']))
        ->assertRedirect()->assertSessionHasErrors('woocommerce_app_url');
});

test('sem a permissão de configurar, o salvar responde 403 antes de validar', function () {
    $semPermissao = $this->usuarioComPermissoes([], $this->business);
    $this->actingAs($semPermissao);

    $this->post('/woocommerce/update-api-settings', woocfgBasePayload(['location_id' => 'lixo']))->assertForbidden();
});

// Lote 1.3 (auditoria Woocommerce 2026-12-22, S7) — segredos mascarados na Blade e fora do toArray() de Business.

test('Tier 0 — a Blade da configuração não entrega nenhum dos 6 segredos, só avisa que estão preenchidos', function () {
    $segredos = [];
    foreach (['ck_', 'cs_', 'oc_', 'ou_', 'od_', 'or_'] as $p) {
        $segredos[$p] = $p.bin2hex(random_bytes(8));
    }
    DB::table('business')->where('id', $this->business->id)->update([
        'woocommerce_api_settings' => json_encode([
            'woocommerce_app_url' => 'https://loja.exemplo.test',
            'woocommerce_consumer_key' => $segredos['ck_'], 'woocommerce_consumer_secret' => $segredos['cs_'],
        ]),
        'woocommerce_wh_oc_secret' => $segredos['oc_'], 'woocommerce_wh_ou_secret' => $segredos['ou_'],
        'woocommerce_wh_od_secret' => $segredos['od_'], 'woocommerce_wh_or_secret' => $segredos['or_'],
    ]);

    $r = $this->get('/woocommerce/api-settings');

    $r->assertOk()->assertViewIs('woocommerce::woocommerce.api_settings');
    foreach ($segredos as $valor) {
        expect($r->getContent())->not->toContain($valor);
    }
    expect(array_values($r->viewData('segredos_preenchidos')))->each->toBeTrue();
    expect($r->getContent())->toContain('name="manter_segredos"');
    expect($r->getContent())->toContain('https://loja.exemplo.test');
});

test('Tier 0 — Business::toArray() não leva os 4 segredos de webhook nem o JSON da API', function () {
    DB::table('business')->where('id', $this->business->id)->update(['woocommerce_wh_oc_secret' => 'oc_'.uniqid()]);

    $array = \App\Business::findOrFail($this->business->id)->toArray();

    foreach (['woocommerce_api_settings', 'woocommerce_wh_oc_secret', 'woocommerce_wh_ou_secret', 'woocommerce_wh_od_secret', 'woocommerce_wh_or_secret'] as $campo) {
        expect(array_key_exists($campo, $array))->toBeFalse();
    }
    // O atributo continua legível pelo código que precisa dele (o webhook confere a assinatura assim).
    expect(\App\Business::findOrFail($this->business->id)->woocommerce_wh_oc_secret)->toStartWith('oc_');
});

<?php
// @covers-us US-USER-005

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Com mais dado, a tela não faz mais consultas nem devolve tudo de uma vez. Empresa de teste 98 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $empresa = $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
    $u->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    $this->dona = User::findOrFail($u->id);
    $this->actingAs($this->dona);
    $moeda = (array) DB::table('currencies')->find($empresa->currency_id ?? 1) ?: ['code' => 'BRL', 'symbol' => '$', 'thousand_separator' => '.', 'decimal_separator' => ','];
    session(['user' => ['id' => $u->id, 'business_id' => 98, 'first_name' => 'Dona', 'language' => 'pt'], 'business' => \App\Business::find(98), 'business.id' => 98, 'currency' => $moeda,
        'financial_year' => ['start' => now()->startOfYear()->toDateString(), 'end' => now()->endOfYear()->toDateString()]]);
    $this->loja = (int) (DB::table('business_locations')->where('business_id', 98)->value('id') ?? 0) ?: (int) DB::table('business_locations')->insertGetId(['business_id' => 98, 'name' => 'Loja', 'country' => 'Brasil',
        'state' => 'SC', 'city' => 'Tubarão', 'zip_code' => '88700000', 'invoice_scheme_id' => DB::table('invoice_schemes')->insertGetId(['business_id' => 98, 'name' => 'E', 'scheme_type' => 'blank']),
        'invoice_layout_id' => DB::table('invoice_layouts')->insertGetId(['business_id' => 98, 'name' => 'L'])]);
    $this->withoutVite();
});

function desPopular($teste, int $n): void
{
    $agora = now()->toDateTimeString();
    $contatos = $vendas = $produtos = [];
    for ($i = 0; $i < $n; $i++) {
        $contatos[] = ['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente '.uniqid(), 'mobile' => '1', 'created_by' => $teste->dona->id, 'created_at' => $agora, 'updated_at' => $agora];
        $produtos[] = ['business_id' => 98, 'name' => 'Produto '.uniqid(), 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => uniqid('S'), 'created_by' => $teste->dona->id, 'created_at' => $agora, 'updated_at' => $agora];
    }
    DB::table('contacts')->insert($contatos);
    DB::table('products')->insert($produtos);
    $ids = DB::table('contacts')->where('business_id', 98)->orderByDesc('id')->limit($n)->pluck('id');
    foreach ($ids as $k => $c) {
        foreach (['sell', 'purchase', 'expense'] as $tipo) {
            $vendas[] = ['business_id' => 98, 'location_id' => $teste->loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'due', 'contact_id' => $c,
                'invoice_no' => uniqid('N'), 'ref_no' => uniqid('R'), 'transaction_date' => now()->subMinutes($k)->toDateTimeString(), 'final_total' => 10, 'created_by' => $teste->dona->id, 'created_at' => $agora, 'updated_at' => $agora];
        }
    }
    foreach (array_chunk($vendas, 200) as $p) {
        DB::table('transactions')->insert($p);
    }
}

/** @return array{0: int, 1: int, 2: int} consultas, linhas devolvidas, código */
function desMedir($teste, string $url): array
{
    Cache::flush();
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $r = $teste->get($url, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();
    $j = json_decode((string) $r->getContent(), true);

    return [$n, count((array) ($j['data'] ?? [])), $r->getStatusCode()];
}

it('UC-DASH-20 início e listas não fazem mais consultas quando a empresa cresce, e devolvem uma página', function () {
    $telas = ['/home', '/sells-list-json?per_page=25', '/purchases?draw=1&start=0&length=25', '/contacts?type=customer&draw=1&start=0&length=25', '/users?draw=1&start=0&length=25'];
    desPopular($this, 10);
    $antes = array_map(fn ($u) => desMedir($this, $u), $telas);
    desPopular($this, 150);
    foreach ($telas as $i => $u) {
        [$consultas, $linhas, $codigo] = desMedir($this, $u);
        expect($codigo)->toBe(200, $u)
            ->and($consultas)->toBeLessThanOrEqual($antes[$i][0] + 3, "{$u}: {$antes[$i][0]} consultas viraram {$consultas}")
            ->and($linhas)->toBeLessThanOrEqual(25, $u);
    }
    expect($antes[0][0])->toBeLessThan(70, 'A tela inicial voltou a perguntar módulo por módulo');
});

it('UC-DASH-21 a versão do módulo é lida uma vez, e instalar ou remover vale na hora', function () {
    $modulos = app(\App\Utils\ModuleUtil::class);
    DB::table('system')->where('key', 'crm_version')->delete();
    expect($modulos->isModuleInstalled('Crm'))->toBeFalse();
    \App\System::addProperty('crm_version', '1.0');
    expect($modulos->isModuleInstalled('Crm'))->toBeTrue();
    DB::enableQueryLog();
    $modulos->isModuleInstalled('Crm');
    $modulos->isModuleInstalled('Repair');
    expect(DB::getQueryLog())->toHaveCount(0);
    \App\System::removeProperty('crm_version');
    expect($modulos->isModuleInstalled('Crm'))->toBeFalse();
    DB::table('system')->insert(['key' => 'CRM_version', 'value' => '2']);
    expect($modulos->isModuleInstalled('Crm'))->toBeTrue();
});

it('UC-DASH-22 a medida de muita gente ao mesmo tempo só roda em teste e na própria máquina', function () {
    $pessoas = DB::table('users')->count();
    $this->artisan('desempenho:medir', ['url' => 'https://exemplo.com.br'])->assertFailed();
    $this->app['env'] = 'production';
    $this->artisan('desempenho:medir', ['url' => 'http://127.0.0.1:8123'])->assertFailed();
    $this->app['env'] = 'testing';
    expect(DB::table('users')->count())->toBe($pessoas);
});

it('UC-DASH-23 o ano de vendas da medida entra no relatório e sai inteiro', function () {
    $antes = array_map(fn ($t) => DB::table($t)->count(), $tabelas = ['transactions', 'transaction_sell_lines', 'transaction_payments', 'contacts', 'products', 'variations', 'product_variations']);
    $dado = new \App\Support\AnoDeVendas(98, (int) User::factory()->create(['business_id' => 98])->id);
    $dado->criar(300, 2025, medir: false);
    $r = $this->get('/reports/purchase-sell?start_date=2025-01-01&end_date=2025-12-31', ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();
    expect((float) $r->json('sell.total_sell_inc_tax'))->toBe(6000.0)->and((float) $r->json('purchase.total_purchase_inc_tax'))->toBe(600.0);
    $dado->apagar();
    expect(array_map(fn ($t) => DB::table($t)->count(), $tabelas))->toBe($antes);
});

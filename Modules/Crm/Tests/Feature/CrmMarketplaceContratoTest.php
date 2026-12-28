<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * Contrato da tela `/crm/b2b-marketplace` (Marketplace B2B) — Onda 1 do RUNBOOK-marketplace: integração ligada
 * e Inertia atrás da flag `useV2CrmMarketplace`, ligada aqui pelo override `feature-flags.forced_on`.
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Crm/Resources/js/Pages/Crm/Marketplace/Index.casos.md
 *
 * Tenant 98 (fictício, ADR 0358) e 99 como o "outro negócio". NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Http/Controllers/CrmMarketplaceController.php
 */
const MKT_TAG = '[crmmkt]';
const MKT_BIZ = 98;
const MKT_OUTRO = 99;
const MKT_ROTA = '/crm/b2b-marketplace';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_marketplaces requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'roles', 'crm_marketplaces', 'categories'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    config(['feature-flags.forced_on' => 'useV2CrmMarketplace', 'constants.enable_b2b_marketplace' => true]);
    mktLimpa();
});

afterEach(fn () => mktLimpa());

function mktLimpa(): void
{
    DB::table('crm_marketplaces')->where('site_key', 'like', '%'.MKT_TAG.'%')->delete();
    DB::table('categories')->where('name', 'like', '%'.MKT_TAG.'%')->delete();
}

function mktNegocio(int $biz): void
{
    if (Business::whereKey($biz)->exists()) {
        return;
    }
    $dono = (int) DB::table('users')->min('id');
    (new Business)->forceFill(['id' => $biz, 'name' => 'Tenant fictício crm '.$biz, 'currency_id' => 1, 'owner_id' => $dono])->save();
}

function mktUsuario(string $username, bool $admin, int $biz = MKT_BIZ): User
{
    mktNegocio($biz);
    $user = User::firstOrCreate(['username' => $username], [
        'email' => $username.'@test.local', 'password' => bcrypt('secret'),
        'business_id' => $biz, 'first_name' => 'Mkt', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
    if ($admin) {
        $role = Role::firstOrCreate(['name' => 'Admin#'.$biz, 'guard_name' => 'web'], ['business_id' => $biz]);
        $user->syncRoles([$role]);
    } else {
        $user->syncRoles([]);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function mktFonte(int $biz, string $nome, User $quem): int
{
    return (int) DB::table('categories')->insertGetId([
        'business_id' => $biz, 'category_type' => 'source', 'name' => $nome.' '.MKT_TAG, 'parent_id' => 0,
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function mktConfig(int $biz, string $chave, int $usuario): void
{
    if (DB::table('crm_marketplaces')->where('business_id', $biz)->where('site_key', 'not like', '%'.MKT_TAG.'%')->exists()) {
        test()->markTestSkipped("A empresa {$biz} já tem configuração de marketplace que não é do teste; não é apagada.");
    }
    DB::table('crm_marketplaces')->insert([
        'business_id' => $biz, 'marketplace' => 'exportersindia', 'site_key' => $chave.' '.MKT_TAG,
        'site_id' => 'conta@test.local', 'assigned_users' => json_encode([(string) $usuario]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-CRMMKT-01 · Admin abre a tela React; ?classico=1 redireciona para ela (F5)', function () {
    $admin = mktUsuario('crmmkt_admin_test', true);

    $this->actingAs($admin)->get(MKT_ROTA)->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Crm/Marketplace/Index', false)
            ->has('config')->has('usuarios')->has('fontes'));

    $this->actingAs($admin)->get(MKT_ROTA.'?classico=1')->assertRedirect(url(MKT_ROTA));
});

it('UC-CRMMKT-02 · quem não é Admin recebe 403', function () {
    $this->actingAs(mktUsuario('crmmkt_comum_test', false))->get(MKT_ROTA)->assertForbidden();
});

it('UC-CRMMKT-03 · a configuração exibida é a da minha empresa', function () {
    $admin = mktUsuario('crmmkt_admin_test', true);
    $vizinho = mktUsuario('crmmkt_vizinho_test', true, MKT_OUTRO);
    mktConfig(MKT_OUTRO, 'chave-vizinha', $vizinho->id);
    mktConfig(MKT_BIZ, 'chave-minha', $admin->id);

    $this->actingAs($admin)->get(MKT_ROTA)->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('config.chave', 'chave-minha '.MKT_TAG));
});

it('UC-CRMMKT-04 · salvar recusa usuário ou fonte de outra empresa, e não grava', function () {
    $admin = mktUsuario('crmmkt_admin_test', true);
    $vizinho = mktUsuario('crmmkt_vizinho_test', true, MKT_OUTRO);
    $fonteVizinha = mktFonte(MKT_OUTRO, 'Fonte vizinha', $vizinho);

    $this->actingAs($admin)->post('/crm/save-marketplace', [
        'marketplace' => 'exportersindia', 'site_key' => 'nao-grava '.MKT_TAG, 'site_id' => 'conta@test.local',
        'assigned_users' => [(string) $vizinho->id], 'crm_source_id' => (string) $fonteVizinha,
    ])->assertSessionHasErrors(['assigned_users.0', 'crm_source_id']);

    expect(DB::table('crm_marketplaces')->where('site_key', 'nao-grava '.MKT_TAG)->exists())->toBeFalse();
});

it('UC-CRMMKT-05 · salvar com usuário e fonte da minha empresa grava no meu negócio e avisa', function () {
    $admin = mktUsuario('crmmkt_admin_test', true);
    if (DB::table('crm_marketplaces')->where('business_id', MKT_BIZ)->where('site_key', 'not like', '%'.MKT_TAG.'%')->exists()) {
        $this->markTestSkipped('A empresa 98 já tem configuração de marketplace que não é do teste; não é sobrescrita.');
    }
    $fonte = mktFonte(MKT_BIZ, 'Fonte minha', $admin);

    $this->actingAs($admin)->from(MKT_ROTA)->post('/crm/save-marketplace', [
        'marketplace' => 'exportersindia', 'site_key' => 'grava '.MKT_TAG, 'site_id' => 'conta@test.local',
        'assigned_users' => [(string) $admin->id], 'crm_source_id' => (string) $fonte,
    ])->assertSessionHasNoErrors()->assertSessionHas('status.success', 1);

    $linha = DB::table('crm_marketplaces')->where('site_key', 'grava '.MKT_TAG)->first();
    expect($linha)->not->toBeNull();
    expect((int) $linha->business_id)->toBe(MKT_BIZ);
    expect((int) $linha->crm_source_id)->toBe($fonte);
});

/**
 * Controller com a fonte do marketplace trocada por uma lista fixa: nada sai para o Exporters India
 * em teste. O resto da importação (lead, acompanhamento, contagem) é o código de produção.
 */
function mktImportadorFalso(array $consultas): void
{
    app()->bind(\Modules\Crm\Http\Controllers\CrmMarketplaceController::class, fn ($app) => new class($app->make(\App\Utils\Util::class), $app->make(\Modules\Crm\Utils\CrmUtil::class), $consultas) extends \Modules\Crm\Http\Controllers\CrmMarketplaceController
    {
        public function __construct($util, $crmUtil, private array $consultas)
        {
            parent::__construct($util, $crmUtil);
        }

        protected function buscarConsultas(\Modules\Crm\Entities\CrmMarketplace $marketplace): array
        {
            return $this->consultas;
        }
    });
}

function mktLimpaImportacao(): void
{
    $ids = DB::table('crm_schedules')->where('title', 'like', '%'.MKT_TAG.'%')->pluck('id');
    DB::table('crm_schedule_users')->whereIn('schedule_id', $ids)->delete();
    DB::table('crm_schedules')->whereIn('id', $ids)->delete();
    $contatos = DB::table('contacts')->where('name', 'like', '%'.MKT_TAG.'%')->pluck('id');
    if (Schema::hasTable('crm_lead_users')) {
        DB::table('crm_lead_users')->whereIn('contact_id', $contatos)->delete();
    }
    DB::table('contacts')->whereIn('id', $contatos)->delete();
}

it('UC-CRMMKT-07 · importar devolve o resumo por resultado (só contagens) e cria lead só na minha empresa [T0]', function () {
    $admin = mktUsuario('crmmkt_admin_test', true);
    $vizinho = mktUsuario('crmmkt_vizinho_test', true, MKT_OUTRO);
    mktConfig(MKT_BIZ, 'chave-importa', $admin->id);
    mktLimpaImportacao();

    $existente = 'existente-'.uniqid().'@test.local';
    $soNoVizinho = 'vizinho-'.uniqid().'@test.local';
    DB::table('contacts')->insert([
        ['business_id' => MKT_BIZ, 'type' => 'lead', 'name' => 'Lead antigo '.MKT_TAG, 'email' => $existente, 'mobile' => '0', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
        ['business_id' => MKT_OUTRO, 'type' => 'lead', 'name' => 'Lead do vizinho '.MKT_TAG, 'email' => $soNoVizinho, 'mobile' => '0', 'created_by' => $vizinho->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    mktImportadorFalso([
        ['email' => 'novo-'.uniqid().'@test.local', 'name' => 'Lead novo '.MKT_TAG, 'inq_id' => 'A1', 'subject' => 'Banner'],
        ['email' => $existente, 'name' => 'Lead antigo '.MKT_TAG, 'inq_id' => 'B2', 'subject' => 'Fachada'],
        ['email' => $existente, 'name' => 'Lead antigo '.MKT_TAG, 'inq_id' => 'B2', 'subject' => 'Fachada'],
        ['email' => '', 'name' => 'Sem email '.MKT_TAG, 'inq_id' => 'C3'],
        ['email' => $soNoVizinho, 'name' => 'Lead do vizinho '.MKT_TAG, 'inq_id' => 'D4', 'subject' => 'Adesivo'],
    ]);

    try {
        $this->actingAs($admin)->from(MKT_ROTA)->post('/crm/import-leads')
            ->assertRedirect(MKT_ROTA)
            ->assertSessionHas('status.success', true)
            ->assertSessionHas('crm_importacao', [
                'recebidas' => 5, 'leads_novos' => 2, 'leads_existentes' => 2,
                'acompanhamentos' => 3, 'ja_importadas' => 1, 'sem_email' => 1,
            ]);

        // O e-mail que só existe no vizinho virou lead NOVO aqui; o lead do vizinho não ganhou acompanhamento.
        expect(DB::table('contacts')->where('business_id', MKT_BIZ)->where('email', $soNoVizinho)->exists())->toBeTrue();
        $leadVizinho = DB::table('contacts')->where('business_id', MKT_OUTRO)->where('email', $soNoVizinho)->value('id');
        expect(DB::table('crm_schedules')->where('contact_id', $leadVizinho)->exists())->toBeFalse();
    } finally {
        mktLimpaImportacao();
    }
});

it('UC-CRMMKT-07 · importar exige Admin (403) e não pode ir por fora da tela', function () {
    mktImportadorFalso([['email' => 'x@test.local', 'name' => 'X '.MKT_TAG, 'inq_id' => 'Z9']]);
    $this->actingAs(mktUsuario('crmmkt_comum_test', false))->post('/crm/import-leads')->assertForbidden();
    expect(DB::table('contacts')->where('name', 'X '.MKT_TAG)->exists())->toBeFalse();
});

/** Chama o buscarConsultas() real (protegido) — o fake é do Http, não do método. */
function mktBuscarDeVerdade(string $chave, string $email): array
{
    $marketplace = new \Modules\Crm\Entities\CrmMarketplace;
    $marketplace->site_key = $chave;
    $marketplace->site_id = $email;
    $controller = app()->make(\Modules\Crm\Http\Controllers\CrmMarketplaceController::class);

    return (fn () => $this->buscarConsultas($marketplace))->call($controller);
}

it('auditoria I-07 · a consulta ao Exporters India codifica chave e e-mail na query', function () {
    \Illuminate\Support\Facades\Http::fake([
        'my.exportersindia.com/*' => \Illuminate\Support\Facades\Http::response([['email' => 'a@test.local', 'inq_id' => 'Q1']], 200),
    ]);

    $consultas = mktBuscarDeVerdade('ch&ve+1', 'conta+loja@test.local');

    expect($consultas)->toHaveCount(1);
    \Illuminate\Support\Facades\Http::assertSent(function (\Illuminate\Http\Client\Request $r) {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return str_starts_with($r->url(), 'https://my.exportersindia.com/api-inquiry-detail.php?')
            && $q === ['k' => 'ch&ve+1', 'email' => 'conta+loja@test.local'];
    });
});

it('auditoria I-07 · resposta de erro do marketplace vira lista vazia', function () {
    \Illuminate\Support\Facades\Http::fake([
        'my.exportersindia.com/*' => \Illuminate\Support\Facades\Http::response('erro', 500),
    ]);

    expect(mktBuscarDeVerdade('chave', 'conta@test.local'))->toBe([]);
});

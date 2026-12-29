<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * Contrato da lista `/crm/proposals` (Propostas) — thread Crm/14, F3: Inertia atrás da flag
 * `useV2CrmPropostas`, ligada aqui pelo override `feature-flags.forced_on` (inerte em produção).
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Crm/Resources/js/Pages/Crm/Propostas/Index.casos.md
 * O lado Blade segue travado pelo CrmPropostasBaselineTest (F2).
 *
 * Tenant 98 (fictício, ADR 0358) e 99 como o "outro negócio". NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Http/Controllers/ProposalController::index()
 */
const PRC_TAG = '[prc14]';
const PRC_BIZ = 98;
const PRC_OUTRO = 99;
const PRC_ROTA = '/crm/proposals';
const PRC_FLAG = 'useV2CrmPropostas';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_proposals requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'contacts', 'roles', 'crm_proposals', 'crm_proposal_templates', 'media'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    config(['feature-flags.forced_on' => PRC_FLAG]);
    prcLimpa();
});

afterEach(fn () => prcLimpa());

function prcLimpa(): void
{
    DB::table('crm_proposals')->where('subject', 'like', '%'.PRC_TAG.'%')->delete();
    DB::table('crm_proposal_templates')->where('subject', 'like', '%'.PRC_TAG.'%')->delete();
    DB::table('contacts')->where('name', 'like', '%'.PRC_TAG.'%')->delete();
}

/** Mesmo conserto do CrmPainelContratoTest::paiNegocio (`id` é guarded; owner_id obrigatório). */
function prcNegocio(int $biz): void
{
    if (Business::whereKey($biz)->exists()) {
        return;
    }
    $dono = (int) DB::table('users')->min('id');
    (new Business)->forceFill(['id' => $biz, 'name' => 'Tenant fictício crm '.$biz, 'currency_id' => 1, 'owner_id' => $dono])->save();
}

function prcUsuario(string $username, array $permissoes = [], bool $admin = false, int $biz = PRC_BIZ): User
{
    prcNegocio($biz);
    $user = User::firstOrCreate(['username' => $username], [
        'email' => $username.'@test.local', 'password' => bcrypt('secret'),
        'business_id' => $biz, 'first_name' => 'Prc', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
    $user->syncPermissions(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissoes));
    if ($admin) {
        $role = Role::firstOrCreate(['name' => 'Admin#'.$biz, 'guard_name' => 'web'], ['business_id' => $biz]);
        $user->syncRoles([$role]);
    } else {
        $user->syncRoles([]);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function prcProposta(int $biz, string $assunto, User $quem, string $corpo = '<p>corpo</p>'): int
{
    prcNegocio($biz);
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Contato '.PRC_TAG, 'mobile' => '0',
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('crm_proposals')->insertGetId([
        'business_id' => $biz, 'contact_id' => $contato, 'sent_by' => $quem->id,
        'subject' => $assunto.' '.PRC_TAG, 'body' => $corpo, 'cc' => 'cc@test.local', 'bcc' => null,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Props pedidas como o browser pede (X-Inertia + X-Requested-With), parcial em `$parcial`. */
function prcProps(User $user, string $parcial, string $query = ''): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resposta = test()->actingAs($user)->get(PRC_ROTA.$query, [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $parcial,
        'X-Inertia-Partial-Component' => 'Crm/Propostas/Index',
    ]);
    $resposta->assertOk();

    return (array) $resposta->json('props');
}

function prcAssuntos(User $user): array
{
    return collect((array) (prcProps($user, 'propostas')['propostas']['data'] ?? []))
        ->pluck('assunto')
        ->filter(fn ($s) => str_contains((string) $s, PRC_TAG))
        ->values()->all();
}

function prcDetalhe(User $user, int $id): ?array
{
    return prcProps($user, 'proposta', '?proposta='.$id)['proposta'] ?? null;
}

it('UC-CRMPRO-01 · com a flag ligada, a lista responde Inertia com Crm/Propostas/Index', function () {
    $this->actingAs(prcUsuario('prc_admin_test', [], true))
        ->get(PRC_ROTA)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Crm/Propostas/Index', false)->has('filtros')->has('pode_enviar'));
});

it('UC-CRMPRO-02 · visita Inertia não cai no DataTables, e o ajax da tela clássica segue recebendo JSON', function () {
    $admin = prcUsuario('prc_admin_test', [], true);
    prcProposta(PRC_BIZ, 'Lista inertia', $admin);

    expect(prcAssuntos($admin))->toContain('Lista inertia '.PRC_TAG);

    $json = $this->actingAs($admin)->get(PRC_ROTA, ['X-Requested-With' => 'XMLHttpRequest']);
    $json->assertOk();
    $this->assertArrayHasKey('data', (array) $json->json(), 'o DataTables da tela clássica deve continuar recebendo JSON');
    $this->assertNull($json->headers->get('X-Inertia'), 'ajax sem X-Inertia não pode virar resposta Inertia');
});

it('UC-CRMPRO-03 · proposta de outro negócio não aparece na lista nem abre no drawer [T0]', function () {
    $admin = prcUsuario('prc_admin_test', [], true);
    $vizinho = prcUsuario('prc_vizinho_test', [], true, PRC_OUTRO);
    $minha = prcProposta(PRC_BIZ, 'Minha proposta', $admin);
    $dele = prcProposta(PRC_OUTRO, 'Proposta vizinha', $vizinho);

    $assuntos = prcAssuntos($admin);
    expect($assuntos)->toContain('Minha proposta '.PRC_TAG);
    $this->assertNotContains('Proposta vizinha '.PRC_TAG, $assuntos, 'vazou proposta de outro business');

    expect(prcDetalhe($admin, $minha)['assunto'] ?? null)->toBe('Minha proposta '.PRC_TAG);
    $this->assertNull(prcDetalhe($admin, $dele), 'o drawer abriu proposta de outro business');
});

it('UC-CRMPRO-04 · quem não é Admin# vê só as que enviou, na lista e no drawer', function () {
    $comum = prcUsuario('prc_comum_test');
    $colega = prcUsuario('prc_colega_test');
    $admin = prcUsuario('prc_admin_test', [], true);
    prcProposta(PRC_BIZ, 'Enviada por mim', $comum);
    $doColega = prcProposta(PRC_BIZ, 'Enviada pelo colega', $colega);

    $meus = prcAssuntos($comum);
    expect($meus)->toContain('Enviada por mim '.PRC_TAG);
    $this->assertNotContains('Enviada pelo colega '.PRC_TAG, $meus, 'quem não é Admin# viu proposta do colega');
    $this->assertNull(prcDetalhe($comum, $doColega), 'o drawer abriu a proposta do colega para quem não é Admin#');

    expect(prcAssuntos($admin))->toContain('Enviada pelo colega '.PRC_TAG);
    expect(prcDetalhe($admin, $doColega)['assunto'] ?? null)->toBe('Enviada pelo colega '.PRC_TAG);
});

it('UC-CRMPRO-05 · Mandar só com modelo cadastrado e crm.access_proposal', function () {
    // Nenhum dos dois é Admin#: o Gate::before dá toda permissão de negócio ao papel Admin#.
    $comPermissao = prcUsuario('prc_envia_test', ['crm.access_proposal']);
    $semPermissao = prcUsuario('prc_comum_test');

    expect(prcProps($comPermissao, 'pode_enviar')['pode_enviar'])->toBeFalse();

    DB::table('crm_proposal_templates')->insert([
        'business_id' => PRC_BIZ, 'subject' => 'Modelo '.PRC_TAG, 'body' => '<p>m</p>',
        'created_by' => $comPermissao->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(prcProps($comPermissao, 'pode_enviar')['pode_enviar'])->toBeTrue();
    expect(prcProps($semPermissao, 'pode_enviar')['pode_enviar'])->toBeFalse();
});

it('UC-CRMPRO-06 · o drawer recebe o corpo como texto, sem nenhuma tag', function () {
    $admin = prcUsuario('prc_admin_test', [], true);
    $id = prcProposta(PRC_BIZ, 'Corpo html', $admin, '<p>Primeiro &amp; segundo</p><script>alert(1)</script><p>Fim</p>');

    $corpo = (string) (prcDetalhe($admin, $id)['corpo'] ?? '');
    $this->assertStringContainsString('Primeiro & segundo', $corpo, 'o texto do parágrafo sumiu');
    $this->assertStringContainsString('Fim', $corpo, 'o segundo parágrafo sumiu');
    $this->assertStringNotContainsString('<', $corpo, 'o corpo chegou com marcação HTML');
});

it('UC-CRMPRO-07 · flag desligada, ou ?classico=1 com ela ligada, seguem na Blade', function () {
    $sessao = ['currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']];
    $admin = prcUsuario('prc_admin_test', [], true);

    $this->actingAs($admin)->withSession($sessao)->get(PRC_ROTA.'?classico=1')
        ->assertOk()->assertViewIs('crm::proposal.index');

    config(['feature-flags.forced_on' => '']);
    $this->actingAs($admin)->withSession($sessao)->get(PRC_ROTA)
        ->assertOk()->assertViewIs('crm::proposal.index');
});

it('UC-CRMPRO-09 · reenviar notifica de novo o contato da proposta, pelo mesmo canal, só no meu negócio [T0]', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $quem = prcUsuario('prc_envia_test', ['crm.access_proposal']);
    $vizinho = prcUsuario('prc_vizinho_test', ['crm.access_proposal'], false, PRC_OUTRO);
    $minha = prcProposta(PRC_BIZ, 'Para reenviar', $quem);
    $daVizinha = prcProposta(PRC_OUTRO, 'Da vizinha', $vizinho);
    $contato = \Modules\Crm\Entities\CrmContact::find(DB::table('crm_proposals')->where('id', $minha)->value('contact_id'));
    $contatoVizinho = \Modules\Crm\Entities\CrmContact::find(DB::table('crm_proposals')->where('id', $daVizinha)->value('contact_id'));

    // A notificação configura o e-mail da empresa no construtor: o 98 ganha um e-mail de teste
    // (driver array, nada sai) antes da 1ª visita, porque a sessão guarda a empresa; volta ao que era no fim.
    $emailAntes = DB::table('business')->where('id', PRC_BIZ)->value('email_settings');
    DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => json_encode([
        'mail_driver' => 'array', 'mail_host' => 'smtp.empresa98.test', 'mail_port' => '587', 'mail_username' => 'teste98',
        'mail_password' => 'x', 'mail_encryption' => 'tls', 'mail_from_address' => 'proposta@empresa98.test', 'mail_from_name' => 'Empresa 98',
    ])]);
    try {
        expect(prcProps($quem, 'pode_reenviar')['pode_reenviar'])->toBeTrue();
        $this->actingAs($quem)->postJson(PRC_ROTA.'/'.$minha.'/reenviar')->assertOk()->assertJson(['success' => true]);
        \Illuminate\Support\Facades\Notification::assertSentTo($contato, \Modules\Crm\Notifications\SendProposalNotification::class);

        $this->actingAs($quem)->postJson(PRC_ROTA.'/'.$daVizinha.'/reenviar')->assertNotFound();
        \Illuminate\Support\Facades\Notification::assertNotSentTo($contatoVizinho, \Modules\Crm\Notifications\SendProposalNotification::class);
    } finally {
        DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => $emailAntes]);
    }
});

it('UC-CRMPRO-09 · sem e-mail da empresa configurado, reenviar avisa onde configurar (422) e não envia', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $quem = prcUsuario('prc_envia_test', ['crm.access_proposal']);
    $minha = prcProposta(PRC_BIZ, 'Sem e-mail', $quem);

    $emailAntes = DB::table('business')->where('id', PRC_BIZ)->value('email_settings');
    DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => null]);
    try {
        $this->actingAs($quem)->postJson(PRC_ROTA.'/'.$minha.'/reenviar')
            ->assertStatus(422)->assertJson(['success' => false])
            ->assertJsonPath('msg', fn ($m) => str_contains((string) $m, 'Configurações'));
        \Illuminate\Support\Facades\Notification::assertNothingSent();
    } finally {
        DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => $emailAntes]);
    }
});

it('UC-CRMPRO-09 · reenviar exige crm.access_proposal (403) e quem não é Admin# não reenvia a do colega (404)', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $colega = prcUsuario('prc_colega_test', ['crm.access_proposal']);
    $doColega = prcProposta(PRC_BIZ, 'Do colega', $colega);

    $this->actingAs(prcUsuario('prc_comum_test'))->postJson(PRC_ROTA.'/'.$doColega.'/reenviar')->assertForbidden();
    $this->actingAs(prcUsuario('prc_envia_test', ['crm.access_proposal']))->postJson(PRC_ROTA.'/'.$doColega.'/reenviar')->assertNotFound();
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

/**
 * S-01 (auditoria Crm 2026-12-22) — proposta com contato de outra empresa. Antes, o
 * `StoreProposalRequest` aceitava qualquer `contact_id` inteiro: a proposta era gravada com o
 * contato do 99 e a lista/detalhe juntavam `contacts` sem filtrar o negócio, mostrando o nome dele.
 */
function prcEmailDeTeste(callable $faz): void
{
    // A SendProposalNotification configura o e-mail da empresa no construtor: o 98 ganha um e-mail
    // de teste (driver array, nada sai) antes da 1ª visita; volta ao que era no fim.
    $emailAntes = DB::table('business')->where('id', PRC_BIZ)->value('email_settings');
    DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => json_encode([
        'mail_driver' => 'array', 'mail_host' => 'smtp.empresa98.test', 'mail_port' => '587', 'mail_username' => 'teste98',
        'mail_password' => 'x', 'mail_encryption' => 'tls', 'mail_from_address' => 'proposta@empresa98.test', 'mail_from_name' => 'Empresa 98',
    ])]);
    try {
        $faz();
    } finally {
        DB::table('business')->where('id', PRC_BIZ)->update(['email_settings' => $emailAntes]);
    }
}

function prcContato(int $biz, string $nome, User $quem): int
{
    prcNegocio($biz);

    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome.' '.PRC_TAG, 'mobile' => '0',
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function prcModelo(User $quem): void
{
    DB::table('crm_proposal_templates')->insert([
        'business_id' => PRC_BIZ, 'subject' => 'Modelo '.PRC_TAG, 'body' => '<p>m</p>',
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('S-01 · criar proposta com contato de outra empresa é recusado e nada é gravado [T0]', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = prcUsuario('prc_admin_test', [], true);
    $vizinho = prcUsuario('prc_vizinho_test', [], true, PRC_OUTRO);
    $alheio = prcContato(PRC_OUTRO, 'Cliente vizinho', $vizinho);
    prcModelo($admin);

    prcEmailDeTeste(fn () => $this->actingAs($admin)->post(PRC_ROTA, [
        'contact_id' => $alheio, 'subject' => 'Alheia '.PRC_TAG, 'body' => '<p>x</p>',
    ])->assertSessionHasErrors('contact_id'));

    $this->assertFalse(
        DB::table('crm_proposals')->where('subject', 'Alheia '.PRC_TAG)->exists(),
        'a proposta foi gravada com o contato de outra empresa'
    );
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('L3 · contato que pediu para não receber e-mail não recebe proposta nova nem reenvio', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = prcUsuario('prc_admin_test', [], true);
    $recusou = prcContato(PRC_BIZ, 'Recusou', $admin);
    DB::table('contacts')->where('id', $recusou)->update(['email_consent' => 0]);
    prcModelo($admin);
    $antiga = DB::table('crm_proposals')->insertGetId([
        'business_id' => PRC_BIZ, 'contact_id' => $recusou, 'sent_by' => $admin->id,
        'subject' => 'Antiga '.PRC_TAG, 'body' => '<p>c</p>', 'created_at' => now(), 'updated_at' => now(),
    ]);

    prcEmailDeTeste(function () use ($admin, $recusou, $antiga) {
        $this->actingAs($admin)->post(PRC_ROTA, [
            'contact_id' => $recusou, 'subject' => 'Recusada '.PRC_TAG, 'body' => '<p>x</p>',
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => (int) $s['success'] === 0 && str_contains($s['msg'], 'não receber e-mail'));
        $this->actingAs($admin)->postJson(PRC_ROTA.'/'.$antiga.'/reenviar')->assertStatus(422);
    });

    expect(DB::table('crm_proposals')->where('subject', 'Recusada '.PRC_TAG)->exists())->toBeFalse();
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('S-01 · com contato do próprio negócio a proposta é gravada e o contato é notificado', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $admin = prcUsuario('prc_admin_test', [], true);
    $meu = prcContato(PRC_BIZ, 'Cliente meu', $admin);
    prcModelo($admin);

    prcEmailDeTeste(fn () => $this->actingAs($admin)->post(PRC_ROTA, [
        'contact_id' => $meu, 'subject' => 'Minha '.PRC_TAG, 'body' => '<p>x</p>',
    ])->assertSessionHasNoErrors()->assertRedirect());

    expect((int) DB::table('crm_proposals')->where('subject', 'Minha '.PRC_TAG)->value('contact_id'))->toBe($meu);
    \Illuminate\Support\Facades\Notification::assertSentTo(
        \Modules\Crm\Entities\CrmContact::find($meu),
        \Modules\Crm\Notifications\SendProposalNotification::class
    );
});

it('S-01 · proposta antiga com contato de outra empresa não expõe o nome dele na lista nem no detalhe [T0]', function () {
    $admin = prcUsuario('prc_admin_test', [], true);
    $vizinho = prcUsuario('prc_vizinho_test', [], true, PRC_OUTRO);
    $meu = prcContato(PRC_BIZ, 'Cliente meu', $admin);
    $alheio = prcContato(PRC_OUTRO, 'Cliente vizinho', $vizinho);
    $linha = fn (int $contato, string $assunto) => DB::table('crm_proposals')->insertGetId([
        'business_id' => PRC_BIZ, 'contact_id' => $contato, 'sent_by' => $admin->id,
        'subject' => $assunto.' '.PRC_TAG, 'body' => '<p>c</p>', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha($meu, 'Legitima');
    $suja = $linha($alheio, 'Suja');

    $nomes = collect((array) (prcProps($admin, 'propostas')['propostas']['data'] ?? []))->pluck('contato')->all();
    expect($nomes)->toContain('Cliente meu '.PRC_TAG);
    $this->assertNotContains('Cliente vizinho '.PRC_TAG, $nomes, 'a lista mostrou o nome do contato de outra empresa');
    $this->assertNull(prcDetalhe($admin, $suja), 'o drawer abriu a proposta com contato de outra empresa');

    $blade = $this->actingAs($admin)->get(PRC_ROTA.'/'.$suja, ['X-Requested-With' => 'XMLHttpRequest']);
    $this->assertStringNotContainsString('Cliente vizinho', (string) $blade->getContent(), 'o detalhe da Blade mostrou o nome do contato de outra empresa');
});

it('S-06 · abrir a proposta de um colega pelo endereço dá 404; quem enviou e o Admin abrem', function () {
    $eu = prcUsuario('prc_eu_s06_test');
    $id = prcProposta(PRC_BIZ, 'Minha', $eu);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    $this->actingAs(prcUsuario('prc_colega_s06_test'))->get(PRC_ROTA.'/'.$id, $ajax)->assertNotFound();
    $this->actingAs($eu)->get(PRC_ROTA.'/'.$id, $ajax)->assertOk();
    $this->actingAs(prcUsuario('prc_admin_s06_test', [], true))->get(PRC_ROTA.'/'.$id, $ajax)->assertOk();
});

<?php

declare(strict_types=1);
// Cobre UC-CRMCAM-01 a UC-CRMCAM-07, UC-CRMCAM-09, UC-CRMCAM-10, UC-CRMCAM-11 (Crm/Campanhas/Index.casos.md).

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * Contrato da lista `/crm/campaigns` em React, atrás da flag `useV2CrmCampanhas` — thread Crm/11, F3.
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Crm/Resources/js/Pages/Crm/Campanhas/Index.casos.md
 *   memory/requisitos/Crm/RUNBOOK-campanhas.md §2-5 + campanhas-parity.md
 *
 * A flag é forçada por stub do FeatureFlagService (mesmo desenho do ComputadoresEmpresasIndexContratoTest).
 * Nunca envia: a tela nova não chama `send-campaign-notification`, e o `Notification::fake()` segura e-mail.
 *
 * Tenant 98 (fictício, ADR 0358) e 99 como o "outro negócio". NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Http/Controllers/CampaignController::index()
 */
const CRMCAM_TAG = '[crmcam11]';
const CRMCAM_BIZ = 98;
const CRMCAM_OUTRO = 99;
const CRMCAM_ROTA = '/crm/campaigns';
const CRMCAM_COMPONENTE = 'Crm/Campanhas/Index';
const CRMCAM_MOEDA = ['currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_campaigns requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'crm_campaigns'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    Notification::fake();
    crmcamFlag(true);
    crmcamLimpa();
});

afterEach(function () {
    crmcamLimpa();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function crmcamFlag(bool $ligada): void
{
    app()->instance(\App\Services\FeatureFlagService::class, new class($ligada) extends \App\Services\FeatureFlagService
    {
        public function __construct(private bool $ligada) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2CrmCampanhas' && $this->ligada;
        }
    });
}

function crmcamLimpa(): void
{
    if (Schema::hasTable('crm_campaigns')) {
        DB::table('crm_campaigns')->where('name', 'like', '%'.CRMCAM_TAG.'%')->delete();
    }
    // Contatos semeados pelo envio (UC-CRMCAM-10).
    DB::table('contacts')->where('name', 'like', '%'.CRMCAM_TAG.'%')->delete();
}

/** Mesmo conserto do CrmAcompanhamentosContratoTest::acoNegocio — `id` é guarded. */
function crmcamNegocio(int $biz): void
{
    if (Business::whereKey($biz)->exists()) {
        return;
    }
    $dono = (int) DB::table('users')->min('id');
    (new Business)->forceFill(['id' => $biz, 'name' => 'Tenant fictício crm '.$biz, 'currency_id' => 1, 'owner_id' => $dono])->save();
}

function crmcamUsuario(string $username, array $permissoes, int $biz = CRMCAM_BIZ): User
{
    crmcamNegocio($biz);
    $user = User::firstOrCreate(['username' => $username], [
        'email' => $username.'@test.local', 'password' => bcrypt('secret'),
        'business_id' => $biz, 'first_name' => 'Crmcam', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
    $user->syncPermissions(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissoes));

    return $user;
}

function crmcamCampanha(int $biz, string $nome, User $criador, string $tipo = 'email', array $extra = []): int
{
    crmcamNegocio($biz);

    return DB::table('crm_campaigns')->insertGetId(array_merge([
        'business_id' => $biz, 'name' => $nome.' '.CRMCAM_TAG, 'campaign_type' => $tipo,
        'subject' => 'Assunto', 'email_body' => 'Corpo', 'sms_body' => 'Corpo sms',
        'contact_ids' => '[]', 'additional_info' => '{}',
        'created_by' => $criador->id, 'created_at' => now(), 'updated_at' => now(),
    ], $extra));
}

/** Pede uma prop da tela como o browser pede (X-Inertia + X-Requested-With, partial reload). */
function crmcamProp(User $user, string $prop, string $query = ''): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resposta = test()->actingAs($user)->get(CRMCAM_ROTA.$query, [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $prop,
        'X-Inertia-Partial-Component' => CRMCAM_COMPONENTE,
    ]);
    $resposta->assertOk();

    return $resposta->json('props.'.$prop);
}

function crmcamNomes(User $user, string $query = ''): array
{
    return collect((array) (crmcamProp($user, 'campanhas', $query)['data'] ?? []))
        ->pluck('nome')
        ->filter(fn ($n) => str_contains((string) $n, CRMCAM_TAG))
        ->values()->all();
}

it('UC-CRMCAM-01 · flag desligada serve a Blade; ligada serve a tela React', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);

    crmcamFlag(false);
    $this->actingAs($user)->withSession(CRMCAM_MOEDA)->get(CRMCAM_ROTA)->assertOk()->assertViewIs('crm::campaign.index');

    crmcamFlag(true);
    $this->actingAs($user)->get(CRMCAM_ROTA)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component(CRMCAM_COMPONENTE, false)->has('filtros'));
});

it('UC-CRMCAM-02 · visita Inertia não cai no DataTables, e o ajax da tela clássica segue recebendo JSON', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    crmcamCampanha(CRMCAM_BIZ, 'Aniversariantes', $user);

    expect(crmcamNomes($user))->toContain('Aniversariantes '.CRMCAM_TAG);

    $json = $this->actingAs($user)->get(CRMCAM_ROTA, ['X-Requested-With' => 'XMLHttpRequest']);
    $json->assertOk();
    $this->assertArrayHasKey('data', (array) $json->json(), 'o DataTables da tela clássica deve continuar recebendo JSON');
    $this->assertNull($json->headers->get('X-Inertia'), 'ajax sem X-Inertia não pode virar resposta Inertia');
});

it('UC-CRMCAM-03 · campanha de outro negócio não aparece [T0]', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $vizinho = crmcamUsuario('crmcam_vizinho_test', ['crm.access_all_campaigns'], CRMCAM_OUTRO);
    crmcamCampanha(CRMCAM_BIZ, 'Meu negocio', $user);
    crmcamCampanha(CRMCAM_OUTRO, 'Negocio vizinho', $vizinho);

    $nomes = crmcamNomes($user);
    expect($nomes)->toContain('Meu negocio '.CRMCAM_TAG);
    $this->assertNotContains('Negocio vizinho '.CRMCAM_TAG, $nomes, 'vazou campanha de outro business');
});

it('UC-CRMCAM-04 · quem só pode ver as próprias vê só as criadas por ele', function () {
    $propria = crmcamUsuario('crmcam_propria_test', ['crm.access_own_campaigns']);
    $colega = crmcamUsuario('crmcam_colega_test', ['crm.access_all_campaigns']);
    crmcamCampanha(CRMCAM_BIZ, 'Criada por mim', $propria);
    crmcamCampanha(CRMCAM_BIZ, 'Criada pelo colega', $colega);

    $nomes = crmcamNomes($propria);
    expect($nomes)->toContain('Criada por mim '.CRMCAM_TAG);
    $this->assertNotContains('Criada pelo colega '.CRMCAM_TAG, $nomes, 'quem só vê as próprias viu a do colega');
});

it('UC-CRMCAM-05 · o filtro de tipo e a busca por nome recortam a lista', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    crmcamCampanha(CRMCAM_BIZ, 'Promo sms', $user, 'sms');
    crmcamCampanha(CRMCAM_BIZ, 'Promo email', $user, 'email');

    $sms = crmcamNomes($user, '?campaign_type=sms');
    expect($sms)->toContain('Promo sms '.CRMCAM_TAG);
    $this->assertNotContains('Promo email '.CRMCAM_TAG, $sms, 'o filtro sms trouxe campanha de e-mail');

    $busca = crmcamNomes($user, '?q='.urlencode('Promo email'));
    expect($busca)->toContain('Promo email '.CRMCAM_TAG);
    $this->assertNotContains('Promo sms '.CRMCAM_TAG, $busca, 'a busca por nome trouxe outra campanha');
});

it('UC-CRMCAM-06 · o drawer abre a própria campanha com o corpo em texto e não abre a de outro negócio [T0]', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $vizinho = crmcamUsuario('crmcam_vizinho_test', ['crm.access_all_campaigns'], CRMCAM_OUTRO);
    $minha = crmcamCampanha(CRMCAM_BIZ, 'Com html', $user, 'email', [
        'email_body' => '<p>Olá <script>alert(1)</script><b>cliente</b></p>', 'contact_ids' => '[1,2,3]',
    ]);
    $deFora = crmcamCampanha(CRMCAM_OUTRO, 'Do vizinho', $vizinho);

    $campanha = crmcamProp($user, 'campanha', '?campanha='.$minha);
    expect($campanha['nome'])->toBe('Com html '.CRMCAM_TAG);
    expect($campanha['contatos'])->toBe(3);
    expect($campanha['corpo'])->not->toContain('<');

    $this->assertNull(crmcamProp($user, 'campanha', '?campanha='.$deFora), 'o drawer abriu campanha de outro business');
});

it('UC-CRMCAM-07 · com a flag ligada, ?classico=1 devolve a Blade, que hospeda criar, editar, excluir e enviar', function () {
    $this->actingAs(crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']))
        ->withSession(CRMCAM_MOEDA)
        ->get(CRMCAM_ROTA.'?classico=1')
        ->assertOk()
        ->assertViewIs('crm::campaign.index');
});

function crmcamContato(int $biz, string $nome): int
{
    crmcamNegocio($biz);

    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome.' '.CRMCAM_TAG, 'mobile' => '0',
        'email' => 'crmcam-'.uniqid().'@test.local',
        'created_by' => (int) DB::table('users')->min('id'), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-CRMCAM-09 · excluir pela tela apaga a campanha do meu negócio e não alcança a do vizinho [T0]', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $vizinho = crmcamUsuario('crmcam_vizinho_test', ['crm.access_all_campaigns'], CRMCAM_OUTRO);
    $minha = crmcamCampanha(CRMCAM_BIZ, 'Para excluir', $user);
    $deFora = crmcamCampanha(CRMCAM_OUTRO, 'Do vizinho', $vizinho);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    $this->actingAs($user)->delete(CRMCAM_ROTA.'/'.$minha, [], $ajax)->assertOk()->assertJson(['success' => true]);
    expect(DB::table('crm_campaigns')->where('id', $minha)->exists())->toBeFalse();

    $this->actingAs($user)->delete(CRMCAM_ROTA.'/'.$deFora, [], $ajax)->assertOk();
    expect(DB::table('crm_campaigns')->where('id', $deFora)->exists())->toBeTrue('a exclusão alcançou campanha de outro negócio');

    $this->actingAs(crmcamUsuario('crmcam_sem_test', []))->delete(CRMCAM_ROTA.'/'.$deFora, [], $ajax)->assertForbidden();
});

it('UC-CRMCAM-10 · enviar por POST manda só aos contatos do meu negócio, marca enviada e não reenvia [T0]', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $vizinho = crmcamUsuario('crmcam_vizinho_test', ['crm.access_all_campaigns'], CRMCAM_OUTRO);
    $meuContato = crmcamContato(CRMCAM_BIZ, 'Cliente meu');
    $contatoVizinho = crmcamContato(CRMCAM_OUTRO, 'Cliente vizinho');
    $minha = crmcamCampanha(CRMCAM_BIZ, 'Para enviar', $user, 'email', [
        'contact_ids' => json_encode([$meuContato, $contatoVizinho]), 'additional_info' => json_encode(['to' => 'contact']),
    ]);
    $deFora = crmcamCampanha(CRMCAM_OUTRO, 'Do vizinho', $vizinho, 'email', [
        'contact_ids' => json_encode([$contatoVizinho]), 'additional_info' => json_encode(['to' => 'contact']),
    ]);

    $this->actingAs($user)->postJson(CRMCAM_ROTA.'/'.$minha.'/enviar')->assertOk()->assertJson(['success' => true]);

    Notification::assertSentTo(\Modules\Crm\Entities\CrmContact::find($meuContato), \Modules\Crm\Notifications\SendCampaignNotification::class);
    Notification::assertNotSentTo(\Modules\Crm\Entities\CrmContact::find($contatoVizinho), \Modules\Crm\Notifications\SendCampaignNotification::class);
    expect(DB::table('crm_campaigns')->where('id', $minha)->value('sent_on'))->not->toBeNull();

    // Já enviada: não sai de novo.
    $this->actingAs($user)->postJson(CRMCAM_ROTA.'/'.$minha.'/enviar')->assertStatus(422);

    // A do vizinho não é alcançada (404) e segue sem envio.
    $this->actingAs($user)->postJson(CRMCAM_ROTA.'/'.$deFora.'/enviar')->assertNotFound();
    expect(DB::table('crm_campaigns')->where('id', $deFora)->value('sent_on'))->toBeNull();
});

it('UC-CRMCAM-10 · enviar exige permissão de campanha, e quem só vê as próprias não envia a do colega', function () {
    $colega = crmcamUsuario('crmcam_colega_test', ['crm.access_all_campaigns']);
    $doColega = crmcamCampanha(CRMCAM_BIZ, 'Do colega', $colega);

    $this->actingAs(crmcamUsuario('crmcam_sem_test', []))->postJson(CRMCAM_ROTA.'/'.$doColega.'/enviar')->assertForbidden();
    $this->actingAs(crmcamUsuario('crmcam_propria_test', ['crm.access_own_campaigns']))->postJson(CRMCAM_ROTA.'/'.$doColega.'/enviar')->assertNotFound();
    expect(DB::table('crm_campaigns')->where('id', $doColega)->value('sent_on'))->toBeNull();
    Notification::assertNothingSent();
});

it('L3 · dois envios da mesma campanha: só o primeiro sai, mesmo que o segundo já tenha passado pela checagem', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $contato = crmcamContato(CRMCAM_BIZ, 'Cliente meu');
    $id = crmcamCampanha(CRMCAM_BIZ, 'Clique duplo', $user, 'email', ['contact_ids' => json_encode([(string) $contato]), 'additional_info' => json_encode(['to' => 'customer'])]);
    $this->actingAs($user)->withSession(['user.business_id' => CRMCAM_BIZ]);
    $envia = fn () => app(\Modules\Crm\Http\Controllers\CampaignController::class)->__sendCampaignNotification($id, CRMCAM_BIZ);

    expect($envia()['success'])->toBeTrue();
    $segundo = $envia();

    expect($segundo['success'])->toBeFalse()->and($segundo['msg'])->toBe('Esta campanha já foi enviada.');
    Notification::assertSentToTimes(\Modules\Crm\Entities\CrmContact::find($contato), \Modules\Crm\Notifications\SendCampaignNotification::class, 1);
});

it('L3 · envio que falha devolve a campanha a rascunho', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    // `transaction_activity` sem os dias: a montagem dos destinatários estoura antes de enviar.
    $id = crmcamCampanha(CRMCAM_BIZ, 'Vai falhar', $user, 'email', ['additional_info' => json_encode(['to' => 'transaction_activity'])]);

    $this->actingAs($user)->postJson(CRMCAM_ROTA.'/'.$id.'/enviar')->assertStatus(500);

    expect(DB::table('crm_campaigns')->where('id', $id)->value('sent_on'))->toBeNull();
    Notification::assertNothingSent();
});

/** Envia uma campanha com a conta de e-mail `$conta` na empresa e devolve por onde o e-mail sairia. */
function crmcamEnviaCom(?array $conta): string
{
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $contato = crmcamContato(CRMCAM_BIZ, 'Cliente conta');
    $id = crmcamCampanha(CRMCAM_BIZ, 'Pela conta', $user, 'email', ['contact_ids' => json_encode([(string) $contato]), 'additional_info' => json_encode(['to' => 'customer'])]);
    $antes = DB::table('business')->where('id', CRMCAM_BIZ)->value('email_settings');
    DB::table('business')->where('id', CRMCAM_BIZ)->update(['email_settings' => $conta === null ? null : json_encode($conta)]);
    try {
        test()->actingAs($user)->postJson(CRMCAM_ROTA.'/'.$id.'/enviar')->assertOk();
    } finally {
        DB::table('business')->where('id', CRMCAM_BIZ)->update(['email_settings' => $antes]);
    }
    Notification::assertSentTo(\Modules\Crm\Entities\CrmContact::find($contato), \Modules\Crm\Notifications\SendCampaignNotification::class);

    return (string) (new \Illuminate\Mail\MailManager(app()))->mailer()->getSymfonyTransport();
}

it('UC-CRMCAM-14 · a campanha sai pela conta de e-mail da empresa', function () {
    $saida = crmcamEnviaCom(['mail_host' => 'smtp.empresa98.test', 'mail_port' => '465', 'mail_username' => 'u', 'mail_password' => 'p', 'mail_encryption' => 'ssl', 'mail_from_address' => 'contato@empresa98.test', 'mail_from_name' => 'Empresa 98']);

    expect($saida)->toContain('smtp.empresa98.test');
    expect(config('mail.from.address'))->toBe('contato@empresa98.test');
});

it('UC-CRMCAM-14 · empresa sem conta de e-mail continua enviando pela do sistema', function () {
    $doSistema = (string) (new \Illuminate\Mail\MailManager(app()))->mailer()->getSymfonyTransport();
    $remetente = config('mail.from.address');

    expect(crmcamEnviaCom(null))->toBe($doSistema);
    expect(config('mail.from.address'))->toBe($remetente);
});

it('UC-CRMCAM-11 · ordenar por situação põe rascunhos antes (asc) ou enviadas antes (desc), em todas as páginas', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    crmcamCampanha(CRMCAM_BIZ, 'Rascunho', $user, 'email', ['created_at' => now()->subDay()]);
    crmcamCampanha(CRMCAM_BIZ, 'Enviada', $user, 'email', ['sent_on' => now(), 'created_at' => now()]);

    expect(crmcamNomes($user, '?ordem=situacao&direcao=asc'))->toBe(['Rascunho '.CRMCAM_TAG, 'Enviada '.CRMCAM_TAG]);
    expect(crmcamNomes($user, '?ordem=situacao&direcao=desc'))->toBe(['Enviada '.CRMCAM_TAG, 'Rascunho '.CRMCAM_TAG]);
    // Coluna fora da whitelist é ignorada: volta à mais recente primeiro.
    expect(crmcamNomes($user, '?ordem=name; drop'))->toBe(['Enviada '.CRMCAM_TAG, 'Rascunho '.CRMCAM_TAG]);
});

/*
 * S-04 (auditoria Crm 2026-12-22) — o GET `crm/{id}/send-campaign-notification` (Blade) só conferia
 * o módulo: quem tinha o CRM disparava de novo o SMS/e-mail de qualquer campanha da empresa. Agora
 * ele passa pelo mesmo portão do `enviar()` — permissão, "só as minhas" e "já enviada".
 */
function crmcamEnviarBlade(User $user, int $id)
{
    return test()->actingAs($user)->getJson('/crm/'.$id.'/send-campaign-notification', ['X-Requested-With' => 'XMLHttpRequest']);
}

it('S-04 · o envio da Blade exige permissão de campanha, e quem só vê as próprias não envia a do colega [T0]', function () {
    $colega = crmcamUsuario('crmcam_colega_test', ['crm.access_all_campaigns']);
    $contato = crmcamContato(CRMCAM_BIZ, 'Cliente envio blade');
    $doColega = crmcamCampanha(CRMCAM_BIZ, 'Do colega blade', $colega, 'email', [
        'contact_ids' => json_encode([$contato]), 'additional_info' => json_encode(['to' => 'contact']),
    ]);

    crmcamEnviarBlade(crmcamUsuario('crmcam_sem_test', []), $doColega)->assertForbidden();
    crmcamEnviarBlade(crmcamUsuario('crmcam_propria_test', ['crm.access_own_campaigns']), $doColega)->assertNotFound();

    expect(DB::table('crm_campaigns')->where('id', $doColega)->value('sent_on'))->toBeNull();
    Notification::assertNothingSent();
});

it('S-04 · o envio da Blade não reenvia campanha já enviada, e envia a do meu negócio uma vez [T0]', function () {
    $user = crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']);
    $contato = crmcamContato(CRMCAM_BIZ, 'Cliente reenvio blade');
    $extra = ['contact_ids' => json_encode([$contato]), 'additional_info' => json_encode(['to' => 'contact'])];
    $jaEnviada = crmcamCampanha(CRMCAM_BIZ, 'Ja enviada blade', $user, 'email', $extra + ['sent_on' => now()->subDay()]);
    $nova = crmcamCampanha(CRMCAM_BIZ, 'Nova blade', $user, 'email', $extra);

    crmcamEnviarBlade($user, $jaEnviada)->assertOk()->assertJson(['success' => false]);
    Notification::assertNothingSent();

    crmcamEnviarBlade($user, $nova)->assertOk();
    Notification::assertSentTo(\Modules\Crm\Entities\CrmContact::find($contato), \Modules\Crm\Notifications\SendCampaignNotification::class);
    expect(DB::table('crm_campaigns')->where('id', $nova)->value('sent_on'))->not->toBeNull();
});

// ── Lote L2 (auditoria Crm 2026-12-22) ──

it('S-12 · criar campanha exige a permissão de campanhas, e sem ela nada é gravado nem enviado', function () {
    $corpo = ['name' => 'Sem permissao '.CRMCAM_TAG, 'campaign_type' => 'email', 'subject' => 'a', 'email_body' => 'b', 'send_notification' => 1];

    $this->actingAs(crmcamUsuario('crmcam_sem_test', []))->postJson(CRMCAM_ROTA, $corpo)->assertForbidden();

    expect(DB::table('crm_campaigns')->where('name', $corpo['name'])->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('S-08 · excluir a campanha de um colega exige a permissão de excluir campanha', function () {
    $colega = crmcamUsuario('crmcam_colega_test', ['crm.access_all_campaigns']);
    $dele = crmcamCampanha(CRMCAM_BIZ, 'Do colega', $colega);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    $this->actingAs(crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns']))->delete(CRMCAM_ROTA.'/'.$dele, [], $ajax)->assertForbidden();
    expect(DB::table('crm_campaigns')->where('id', $dele)->exists())->toBeTrue();

    $this->actingAs(crmcamUsuario('crmcam_todos_test', ['crm.access_all_campaigns', 'crm.delete_campaign']))->delete(CRMCAM_ROTA.'/'.$dele, [], $ajax)->assertOk();
    expect(DB::table('crm_campaigns')->where('id', $dele)->exists())->toBeFalse();
});

<?php
// @covers-us US-CRM-094

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * Contrato da lista `/crm/follow-ups` (Acompanhamentos) — thread Crm/03, Blade → Inertia.
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Crm/Resources/js/Pages/Crm/Acompanhamentos/Index.casos.md
 *
 * Tenant 98 (fictício, ADR 0358) e 99 como o "outro negócio". NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Http/Controllers/ScheduleController::index()
 */
const ACO_TAG = '[aco03]';
const ACO_BIZ = 98;
const ACO_OUTRO = 99;
const ACO_ROTA = '/crm/follow-ups';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_schedules requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'contacts', 'crm_schedules', 'crm_schedule_users', 'crm_schedule_logs'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    acoLimpa();
});

afterEach(fn () => acoLimpa());

function acoLimpa(): void
{
    if (Schema::hasTable('crm_schedules')) {
        DB::table('crm_schedules')->where('title', 'like', '%'.ACO_TAG.'%')->delete();
    }
    if (Schema::hasTable('transactions')) {
        DB::table('transactions')->where('invoice_no', 'like', 'ACOG-%')->delete();
    }
    if (Schema::hasTable('contacts')) {
        DB::table('contacts')->where('name', 'like', '%'.ACO_TAG.'%')->delete();
    }
}

/**
 * Garante o business `$biz`. `id` é guarded no model: `firstOrCreate(['id' => 99])` não cria
 * o 99 — insere outro id SEM `owner_id` e cai no FK `business_owner_id_foreign` (medido na lane
 * verticais-pest, run 36867242229 do #8421: passava só quando outro arquivo já tinha criado o 99
 * antes). Mesmo conserto do CrmPainelContratoTest::paiNegocio e do CrmLeadsContratoTest::leadNegocio.
 */
function acoNegocio(int $biz): void
{
    if (Business::whereKey($biz)->exists()) {
        return;
    }
    $dono = (int) DB::table('users')->min('id');
    (new Business)->forceFill(['id' => $biz, 'name' => 'Tenant fictício crm '.$biz, 'currency_id' => 1, 'owner_id' => $dono])->save();
}

function acoUsuario(string $username, array $permissoes, int $biz = ACO_BIZ): User
{
    acoNegocio($biz);
    // `user_type` e `allow_login` explícitos: o `CheckUserLogin` da rota barra quem não tem os
    // dois, e o model recém-criado NÃO traz os defaults da coluna — medido no CI: 403 só no
    // teste em que o usuário nascia, e 200 nos seguintes, que o liam do banco.
    $user = User::firstOrCreate(['username' => $username], [
        'email' => $username.'@test.local', 'password' => bcrypt('secret'),
        'business_id' => $biz, 'first_name' => 'Aco', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
    $user->syncPermissions(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissoes));

    return $user;
}

/** Acompanhamento cru, atribuído a `$atribuido`. */
function acoAcompanhamento(int $biz, string $titulo, User $atribuido, int $recorrente = 0): int
{
    acoNegocio($biz);
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Contato '.ACO_TAG, 'mobile' => '0',
        'created_by' => $atribuido->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $id = DB::table('crm_schedules')->insertGetId([
        'business_id' => $biz, 'contact_id' => $contato, 'title' => $titulo.' '.ACO_TAG,
        'status' => 'scheduled', 'schedule_type' => 'call', 'is_recursive' => $recorrente,
        'start_datetime' => now(), 'end_datetime' => now()->addMinutes(30),
        'created_by' => $atribuido->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('crm_schedule_users')->insert(['schedule_id' => $id, 'user_id' => $atribuido->id, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

/** A prop deferida `acompanhamentos`, pedida como o browser pede (X-Inertia + X-Requested-With). */
function acoLista(User $user, string $query = ''): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resposta = test()->actingAs($user)->get(ACO_ROTA.$query, [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'acompanhamentos',
        'X-Inertia-Partial-Component' => 'Crm/Acompanhamentos/Index',
    ]);
    $resposta->assertOk();

    return collect((array) $resposta->json('props.acompanhamentos.data'))
        ->filter(fn ($r) => str_contains((string) ($r['titulo'] ?? ''), ACO_TAG))
        ->pluck('titulo')->all();
}

it('UC-CRMACO-01 · a lista responde Inertia com o componente Crm/Acompanhamentos/Index', function () {
    $this->actingAs(acoUsuario('aco_todos_test', ['crm.access_all_schedule']))
        ->get(ACO_ROTA)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Crm/Acompanhamentos/Index', false)->has('filtros'));
});

it('UC-CRMACO-02 · visita Inertia não cai no DataTables, e o ajax da tela clássica segue recebendo JSON', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    acoAcompanhamento(ACO_BIZ, 'Ligar fachada', $user);

    expect(acoLista($user))->toContain('Ligar fachada '.ACO_TAG);

    $json = $this->actingAs($user)->get(ACO_ROTA, ['X-Requested-With' => 'XMLHttpRequest']);
    $json->assertOk();
    $this->assertArrayHasKey('data', (array) $json->json(), 'o DataTables da tela clássica deve continuar recebendo JSON');
    $this->assertNull($json->headers->get('X-Inertia'), 'ajax sem X-Inertia não pode virar resposta Inertia');
});

it('UC-CRMACO-03 · acompanhamento de outro negócio não aparece [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    acoAcompanhamento(ACO_BIZ, 'Meu negocio', $user);
    acoAcompanhamento(ACO_OUTRO, 'Negocio vizinho', $vizinho);

    $titulos = acoLista($user);
    expect($titulos)->toContain('Meu negocio '.ACO_TAG);
    $this->assertNotContains('Negocio vizinho '.ACO_TAG, $titulos, 'vazou acompanhamento de outro business');
});

it('UC-CRMACO-04 · quem só pode ver os próprios vê só os atribuídos a ele', function () {
    $proprio = acoUsuario('aco_proprio_test', ['crm.access_own_schedule']);
    $outro = acoUsuario('aco_outro_test', ['crm.access_all_schedule']);
    acoAcompanhamento(ACO_BIZ, 'Atribuido a mim', $proprio);
    acoAcompanhamento(ACO_BIZ, 'Atribuido ao colega', $outro);

    $titulos = acoLista($proprio);
    expect($titulos)->toContain('Atribuido a mim '.ACO_TAG);
    $this->assertNotContains('Atribuido ao colega '.ACO_TAG, $titulos, 'quem só vê os próprios viu o do colega');

    expect(acoLista($outro))->toContain('Atribuido ao colega '.ACO_TAG);
});

it('UC-CRMACO-05 · sem permissão de acompanhamento é barrado', function () {
    $this->actingAs(acoUsuario('aco_sem_test', []))->get(ACO_ROTA)->assertForbidden();
    $this->actingAs(acoUsuario('aco_todos_test', ['crm.access_all_schedule']))->get(ACO_ROTA)->assertOk();
});

it('UC-CRMACO-06 · a aba recorrente lista só os recorrentes', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    acoAcompanhamento(ACO_BIZ, 'Avulso', $user);
    acoAcompanhamento(ACO_BIZ, 'Recorrente', $user, 1);

    $recorrentes = acoLista($user, '?is_recursive=1');
    expect($recorrentes)->toContain('Recorrente '.ACO_TAG);
    $this->assertNotContains('Avulso '.ACO_TAG, $recorrentes, 'a aba recorrente trouxe avulso');

    $this->assertNotContains('Recorrente '.ACO_TAG, acoLista($user), 'a aba principal trouxe recorrente');
});

it('UC-CRMACO-07 · ?classico=1 devolve a tela Blade, que hospeda os modais de escrita', function () {
    $resposta = $this->actingAs(acoUsuario('aco_todos_test', ['crm.access_all_schedule']))
        ->withSession(['currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']])
        ->get(ACO_ROTA.'?classico=1');

    $resposta->assertOk();
    $resposta->assertViewIs('crm::schedule.index');
});

// ── Escrita (thread Crm/07, PR-a): o modal da tela grava pelas MESMAS rotas da Blade ──────────

const ACO_AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

/** Contato cru no negócio `$biz` (marcado pela tag, limpo no afterEach). */
function acoContato(int $biz, User $criador): int
{
    acoNegocio($biz);

    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Contato '.ACO_TAG, 'mobile' => '0',
        'created_by' => $criador->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O corpo que o modal manda: datas ISO do `<input type="datetime-local">`. */
function acoCorpo(string $titulo, int $contato, User $atribuido, array $extra = []): array
{
    return array_merge([
        'title' => $titulo.' '.ACO_TAG, 'contact_id' => $contato, 'status' => 'scheduled',
        'start_datetime' => '2026-10-10T09:00', 'end_datetime' => '2026-10-10T09:30',
        'description' => 'medir fachada', 'schedule_type' => 'call', 'followup_category_id' => null,
        'user_id' => [$atribuido->id], 'allow_notification' => 0,
        'notify_via' => ['sms' => 0, 'mail' => 1], 'notify_before' => 30, 'notify_type' => 'minute',
    ], $extra);
}

it('UC-CRMACO-08 · adicionar grava no meu negócio, com as datas ISO do modal', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $contato = acoContato(ACO_BIZ, $user);

    $this->actingAs($user)->post(ACO_ROTA, acoCorpo('Novo pelo modal', $contato, $user), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('title', 'Novo pelo modal '.ACO_TAG)->first();
    $this->assertNotNull($linha, 'o store não gravou o acompanhamento');
    expect((int) $linha->business_id)->toBe(ACO_BIZ);
    expect((string) $linha->start_datetime)->toBe('2026-10-10 09:00:00');
    expect(DB::table('crm_schedule_users')->where('schedule_id', $linha->id)->pluck('user_id')->map(fn ($i) => (int) $i)->all())->toBe([$user->id]);
});

it('UC-CRMACO-09 · editar altera o acompanhamento e não aceita trocar o negócio', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Antes', $user);
    $contato = (int) DB::table('crm_schedules')->where('id', $id)->value('contact_id');

    $this->actingAs($user)->put(ACO_ROTA.'/'.$id, acoCorpo('Depois', $contato, $user, ['business_id' => ACO_OUTRO]), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('id', $id)->first();
    expect($linha->title)->toBe('Depois '.ACO_TAG);
    expect((int) $linha->business_id)->toBe(ACO_BIZ);
});

it('UC-CRMACO-10 · editar ou excluir acompanhamento de outro negócio dá 404 e nada muda [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $alheio = acoAcompanhamento(ACO_OUTRO, 'Do vizinho', $vizinho);
    $meuContato = acoContato(ACO_BIZ, $user);

    $this->actingAs($user)->put(ACO_ROTA.'/'.$alheio, acoCorpo('Sequestrado', $meuContato, $user), ACO_AJAX)->assertNotFound();
    $this->actingAs($user)->delete(ACO_ROTA.'/'.$alheio, [], ACO_AJAX)->assertNotFound();

    $linha = DB::table('crm_schedules')->where('id', $alheio)->first();
    $this->assertNotNull($linha, 'o acompanhamento de outro negócio foi excluído');
    expect($linha->title)->toBe('Do vizinho '.ACO_TAG);
});

it('UC-CRMACO-11 · excluir remove o acompanhamento do meu negócio', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Para excluir', $user);

    $this->actingAs($user)->delete(ACO_ROTA.'/'.$id, [], ACO_AJAX)->assertOk()->assertJson(['success' => true]);

    expect(DB::table('crm_schedules')->where('id', $id)->exists())->toBeFalse();
});

it('UC-CRMACO-12 · adicionar com contato de outro negócio é recusado e nada é gravado [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $contatoAlheio = acoContato(ACO_OUTRO, $vizinho);

    $this->actingAs($user)->post(ACO_ROTA, acoCorpo('Contato alheio', $contatoAlheio, $user), ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors('contact_id');

    // Mesmo vale para atribuir a um usuário de outro negócio (o `sync` aceitaria o id cru).
    $meuContato = acoContato(ACO_BIZ, $user);
    $this->actingAs($user)->post(ACO_ROTA, acoCorpo('Usuario alheio', $meuContato, $vizinho), ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors('user_id.0');

    expect(DB::table('crm_schedules')->where('title', 'Contato alheio '.ACO_TAG)->exists())->toBeFalse();
    expect(DB::table('crm_schedules')->where('title', 'Usuario alheio '.ACO_TAG)->exists())->toBeFalse();
});

it('UC-CRMACO-13 · a linha da lista traz os valores do modal de edição', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    acoAcompanhamento(ACO_BIZ, 'Com edicao', $user);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $linhas = $this->actingAs($user)->get(ACO_ROTA, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'acompanhamentos', 'X-Inertia-Partial-Component' => 'Crm/Acompanhamentos/Index',
    ])->assertOk()->json('props.acompanhamentos.data');

    $linha = collect($linhas)->firstWhere('titulo', 'Com edicao '.ACO_TAG);
    $this->assertNotNull($linha, 'a linha criada não veio na lista');
    expect($linha['editar']['user_id'])->toBe([(string) $user->id]);
    expect($linha['editar']['start_datetime'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/');
    expect($linha['editar']['schedule_type'])->toBe('call');
});

it('UC-CRMACO-24 · a linha traz a informação adicional como a Blade a lista', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Com extra', $user);
    DB::table('crm_schedules')->where('id', $id)->update(['followup_additional_info' => json_encode(['Origem' => 'Indicação', 'Prazo' => '2 dias'])]);
    acoAcompanhamento(ACO_BIZ, 'Sem extra', $user);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $linhas = collect($this->actingAs($user)->get(ACO_ROTA, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'acompanhamentos', 'X-Inertia-Partial-Component' => 'Crm/Acompanhamentos/Index',
    ])->assertOk()->json('props.acompanhamentos.data'));

    $com = $linhas->firstWhere('titulo', 'Com extra '.ACO_TAG);
    $sem = $linhas->firstWhere('titulo', 'Sem extra '.ACO_TAG);
    $this->assertNotNull($com, 'a linha com informação adicional não veio na lista');
    $this->assertNotNull($sem, 'a linha sem informação adicional não veio na lista');
    expect($com['informacao_adicional'])->toBe('Origem: Indicação · Prazo: 2 dias');
    expect($sem['informacao_adicional'])->toBeNull();
});

// ── Escrita (thread Crm/07, PR-b): recorrente e registro, pelas mesmas rotas da Blade ─────────

/** O corpo do modal de recorrente: sem contato e sem datas, como a Blade create_recursive_follow_up. */
function acoCorpoRecorrente(string $titulo, User $atribuido, array $extra = []): array
{
    return array_merge([
        'title' => $titulo.' '.ACO_TAG, 'status' => 'scheduled', 'description' => '', 'schedule_type' => 'call',
        'followup_category_id' => null, 'user_id' => [$atribuido->id], 'follow_up_by' => 'payment_status',
        'follow_up_by_value' => 'overdue', 'recursion_days' => 7, 'allow_notification' => 0,
        'notify_via' => ['sms' => 0, 'mail' => 1], 'notify_before' => 1, 'notify_type' => 'hour',
    ], $extra);
}

it('UC-CRMACO-14 · adicionar recorrente grava no meu negócio, marcado como recorrente e sem datas', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);

    $this->actingAs($user)->post(ACO_ROTA, acoCorpoRecorrente('Cobrar vencidos', $user, ['is_recursive' => 1]), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('title', 'Cobrar vencidos '.ACO_TAG)->first();
    $this->assertNotNull($linha, 'o store não gravou o recorrente');
    expect((int) $linha->business_id)->toBe(ACO_BIZ);
    expect((int) $linha->is_recursive)->toBe(1);
    expect((int) $linha->recursion_days)->toBe(7);
    expect($linha->follow_up_by_value)->toBe('overdue');
    expect($linha->start_datetime)->toBeNull();
});

it('UC-CRMACO-15 · editar recorrente altera os dias, segue recorrente e não troca o negócio [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Recorrente antes', $user, 1);
    DB::table('crm_schedules')->where('id', $id)->update(['start_datetime' => null, 'end_datetime' => null]);

    $this->actingAs($user)->put(ACO_ROTA.'/'.$id, acoCorpoRecorrente('Recorrente depois', $user, ['recursion_days' => 15, 'business_id' => ACO_OUTRO]), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('id', $id)->first();
    expect($linha->title)->toBe('Recorrente depois '.ACO_TAG);
    expect((int) $linha->recursion_days)->toBe(15);
    expect((int) $linha->is_recursive)->toBe(1);
    expect((int) $linha->business_id)->toBe(ACO_BIZ);
});

it('UC-CRMACO-16 · adicionar registro grava o log com as datas ISO e troca o status do acompanhamento', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Com registro', $user);

    $this->actingAs($user)->post('/crm/follow-up-log', [
        'schedule_id' => $id, 'subject' => 'Cliente atendeu', 'log_type' => 'call',
        'start_datetime' => '2026-10-10T09:00', 'end_datetime' => '2026-10-10T09:10', 'description' => '', 'status' => 'completed',
    ], ACO_AJAX)->assertOk()->assertJson(['success' => true]);

    $log = DB::table('crm_schedule_logs')->where('schedule_id', $id)->first();
    $this->assertNotNull($log, 'o store do registro não gravou o log');
    expect((string) $log->start_datetime)->toBe('2026-10-10 09:00:00');
    expect(DB::table('crm_schedules')->where('id', $id)->value('status'))->toBe('completed');
});

it('UC-CRMACO-17 · registro em acompanhamento de outro negócio não grava nem muda o status [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $alheio = acoAcompanhamento(ACO_OUTRO, 'Do vizinho', $vizinho);

    // A rota recusa pelo findOrFail no negócio da sessão: 404, como editar/excluir (UC-10).
    // Medido na lane verticais-pest (run 37319306701): o catch não engole o ModelNotFound.
    $this->actingAs($user)->post('/crm/follow-up-log', [
        'schedule_id' => $alheio, 'subject' => 'Intruso', 'log_type' => 'call',
        'start_datetime' => '2026-10-10T09:00', 'end_datetime' => '2026-10-10T09:10', 'status' => 'completed',
    ], ACO_AJAX)->assertNotFound();

    expect(DB::table('crm_schedule_logs')->where('schedule_id', $alheio)->exists())->toBeFalse();
    expect(DB::table('crm_schedules')->where('id', $alheio)->value('status'))->toBe('scheduled');
});

// ── UC-CRMACO-18 · acompanhamento antecipado só aceita contato, usuário e fatura do negócio [T0] ──

/** O corpo do antecipado: cada chave de `follow_ups` é um contato, com atribuídos e faturas. */
function acoCorpoAntecipado(string $titulo, array $followUps): array
{
    $corpo = acoCorpo($titulo, 0, acoUsuario('aco_todos_test', ['crm.access_all_schedule']), ['follow_ups' => $followUps]);
    unset($corpo['contact_id'], $corpo['user_id']);

    return $corpo;
}

it('UC-CRMACO-18 · antecipado recusa contato, usuário e fatura de outro negócio e grava o meu com o nome no título [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $meu = acoContato(ACO_BIZ, $user);
    $alheio = acoContato(ACO_OUTRO, $vizinho);
    $semFatura = (int) DB::table('transactions')->max('id') + 100000; // não existe neste negócio

    // Contato alheio como chave: o {customer_name} puxaria o nome dele para o meu acompanhamento.
    $this->actingAs($user)->post(ACO_ROTA, acoCorpoAntecipado('Antecipado alheio', [$alheio => ['user_id' => [$user->id]]]), ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors('follow_ups');
    // Usuário de outro negócio como atribuído.
    $this->actingAs($user)->post(ACO_ROTA, acoCorpoAntecipado('Antecipado usuario', [$meu => ['user_id' => [$vizinho->id]]]), ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors("follow_ups.$meu.user_id.0");
    // Fatura que não é deste negócio.
    $this->actingAs($user)->post(ACO_ROTA, acoCorpoAntecipado('Antecipado fatura', [$meu => ['user_id' => [$user->id], 'invoices' => [$semFatura]]]), ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors("follow_ups.$meu.invoices.0");

    expect(DB::table('crm_schedules')->where('title', 'like', 'Antecipado%')->where('title', 'like', '%'.ACO_TAG.'%')->exists())->toBeFalse();

    // O caminho certo grava no meu negócio, com o nome do MEU contato no lugar da etiqueta.
    $this->actingAs($user)->post(ACO_ROTA, acoCorpoAntecipado('Ligar {customer_name}', [$meu => ['user_id' => [$user->id]]]), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('contact_id', $meu)->where('title', 'like', 'Ligar %')->first();
    $this->assertNotNull($linha, 'o antecipado do meu contato não foi gravado');
    expect($linha->title)->toBe('Ligar Contato '.ACO_TAG.' '.ACO_TAG)
        ->and((int) $linha->business_id)->toBe(ACO_BIZ);
});

// ── UC-CRMACO-19 · "Quem vai receber" do antecipado em JSON, só com contatos do negócio [T0] ──

it('UC-CRMACO-19 · os grupos do antecipado vêm em JSON só com contatos do meu negócio, e a Blade segue recebendo HTML [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $meu = acoContato(ACO_BIZ, $user);
    $alheio = acoContato(ACO_OUTRO, $vizinho);
    $json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    // Por nome: o id alheio é descartado, o meu volta com o atribuído padrão (quem cadastrou).
    $grupos = $this->actingAs($user)
        ->get('/crm/get-followup-groups?follow_up_by=contact_name&contact_ids[]='.$meu.'&contact_ids[]='.$alheio, $json)
        ->assertOk()->json('grupos');
    expect(array_column($grupos, 'contact_id'))->toBe([$meu]);
    expect($grupos[0]['atribuido'])->toBe((string) $user->id);
    expect($grupos[0]['faturas'])->toBe([]);

    // Sem compra nos últimos dias: meu cliente sem transação entra, o do vizinho não.
    $semCompra = $this->actingAs($user)
        ->get('/crm/get-followup-groups?follow_up_by=has_no_transactions&days=30', $json)
        ->assertOk()->json('grupos');
    $ids = array_column($semCompra, 'contact_id');
    expect(in_array($meu, $ids, true))->toBeTrue();
    expect(in_array($alheio, $ids, true))->toBeFalse();

    // A tela clássica pede sem Accept JSON e continua recebendo o partial Blade.
    $html = $this->actingAs($user)->get('/crm/get-followup-groups?follow_up_by=contact_name&contact_ids[]='.$meu, ['X-Requested-With' => 'XMLHttpRequest']);
    $html->assertOk();
    expect($html->headers->get('Content-Type'))->not->toContain('application/json');
});

// ── UC-CRMACO-20 · rodapé conta a consulta filtrada; o drawer lista os registros do meu negócio [T0] ──

it('UC-CRMACO-20 · o rodapé conta status e tipo sobre a consulta filtrada e o drawer lê os registros só do meu negócio [T0]', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $a = acoAcompanhamento(ACO_BIZ, 'Rodape A', $user);
    acoAcompanhamento(ACO_BIZ, 'Rodape B', $user);
    $c = acoAcompanhamento(ACO_BIZ, 'Rodape C', $user);
    DB::table('crm_schedules')->where('id', $c)->update(['status' => 'completed']);
    $alheio = acoAcompanhamento(ACO_OUTRO, 'Rodape vizinho', $vizinho);

    // Contagem pedida como o browser pede, filtrada pela etiqueta deste arquivo.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $contagem = $this->actingAs($user)->get(ACO_ROTA.'?q='.urlencode(ACO_TAG), [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'contagem', 'X-Inertia-Partial-Component' => 'Crm/Acompanhamentos/Index',
    ])->assertOk()->json('props.contagem');
    expect($contagem['total'])->toBe(3);
    expect($contagem['status'])->toEqual(['completed' => 1, 'scheduled' => 2]);
    expect($contagem['tipo'])->toEqual(['call' => 3]);

    // Registros do drawer: os do meu acompanhamento; o do vizinho não abre.
    DB::table('crm_schedule_logs')->insert([
        'schedule_id' => $a, 'subject' => 'Cliente atendeu '.ACO_TAG, 'log_type' => 'call', 'description' => 'pediu orçamento',
        'start_datetime' => '2026-10-10 09:00:00', 'end_datetime' => '2026-10-10 09:10:00',
        'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $meus = $this->actingAs($user)->get('/crm/follow-up-log?schedule_id='.$a.'&lista=1', ACO_AJAX)->assertOk();
    expect($meus->json('success'))->toBeTrue();
    expect(array_column($meus->json('registros'), 'assunto'))->toBe(['Cliente atendeu '.ACO_TAG]);
    expect($meus->json('registros.0.inicio'))->toBe('10/10/2026 09:00');

    // O acompanhamento é buscado no negócio da sessão (findOrFail) e o controller deixa o
    // ModelNotFoundException subir: o do vizinho é 404, sem corpo com registros. Os demais erros
    // viram {success:false,msg} (catch (Exception) — o `use Exception;` estava faltando).
    $dele = $this->actingAs($user)->get('/crm/follow-up-log?schedule_id='.$alheio.'&lista=1', ACO_AJAX);
    $dele->assertNotFound();
    expect($dele->json('registros'))->toBeNull();
    expect($dele->getContent())->not->toContain('Rodape vizinho');
});

// ── UC-CRMACO-21 · o antecipado envia notificação como a Blade ──

it('UC-CRMACO-21 · o antecipado grava a notificação escolhida em cada acompanhamento, e sem ela vai desligada', function () {
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $a = acoContato(ACO_BIZ, $user);
    $b = acoContato(ACO_BIZ, $user);

    // Com notificação: SMS, 2 dias antes — valores diferentes dos padrões, para o assert discriminar.
    $com = acoCorpoAntecipado('Notifica {customer_name}', [$a => ['user_id' => [$user->id]], $b => ['user_id' => [$user->id]]]);
    $com = array_merge($com, ['allow_notification' => 1, 'notify_via' => ['sms' => 1, 'mail' => 0], 'notify_before' => 2, 'notify_type' => 'day']);
    $this->actingAs($user)->post(ACO_ROTA, $com, ACO_AJAX)->assertOk()->assertJson(['success' => true]);

    $linhas = DB::table('crm_schedules')->whereIn('contact_id', [$a, $b])->where('title', 'like', 'Notifica %')->get();
    expect($linhas)->toHaveCount(2);
    foreach ($linhas as $l) {
        expect((int) $l->allow_notification)->toBe(1)
            ->and(json_decode($l->notify_via, true))->toEqual(['sms' => 1, 'mail' => 0])
            ->and((int) $l->notify_before)->toBe(2)
            ->and($l->notify_type)->toBe('day')
            ->and((int) $l->business_id)->toBe(ACO_BIZ);
    }

    // Sem notificação: o que o modal manda com a caixa desmarcada.
    $sem = acoCorpoAntecipado('Silencio {customer_name}', [$a => ['user_id' => [$user->id]]]);
    $sem['allow_notification'] = 0;
    $this->actingAs($user)->post(ACO_ROTA, $sem, ACO_AJAX)->assertOk()->assertJson(['success' => true]);

    $linha = DB::table('crm_schedules')->where('contact_id', $a)->where('title', 'like', 'Silencio %')->first();
    $this->assertNotNull($linha, 'o antecipado sem notificação não foi gravado');
    expect((int) $linha->allow_notification)->toBe(0);
});


// ── Aba Garantia (US-CRM-094, fatia 3) ──

/** Venda final do contato, com número que o teste conhece (o modal manda o número, não o id). */
function acoVenda(int $biz, int $contato, string $numero): int
{
    return (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => \Tests\Support\EstoqueFixture::locationId($biz), 'contact_id' => $contato,
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => $numero,
        'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100,
        'created_by' => DB::table('users')->where('business_id', $biz)->value('id'), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Chamado de garantia cru: acompanhamento com garantia=1 e o prazo em horas a partir de agora. */
function acoChamado(int $biz, string $relato, User $responsavel, int $venceEmHoras, string $status = 'open', ?int $venda = null): int
{
    $id = acoAcompanhamento($biz, 'Garantia: '.$relato, $responsavel);
    DB::table('crm_schedules')->where('id', $id)->update([
        'garantia' => 1, 'status' => $status, 'description' => $relato, 'fila' => 'Assistência',
        'sla_vence_em' => now()->addHours($venceEmHoras), 'end_datetime' => now()->addHours($venceEmHoras),
    ]);
    if ($venda !== null) {
        DB::table('crm_followup_invoices')->insert(['follow_up_id' => $id, 'transaction_id' => $venda]);
    }

    return $id;
}

/** A prop deferida `garantia`, pedida como o browser pede. */
function acoGarantia(User $user): ?array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return test()->actingAs($user)->get(ACO_ROTA, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'garantia', 'X-Inertia-Partial-Component' => 'Crm/Acompanhamentos/Index',
    ])->assertOk()->json('props.garantia');
}

it('UC-CRMACO-25 · a aba Garantia lista os chamados pelo vencimento, com o estado do prazo, no escopo de quem vê [T0]', function () {
    if (! Schema::hasColumn('crm_schedules', 'garantia')) {
        $this->markTestSkipped('Coluna crm_schedules.garantia ausente.');
    }
    $todos = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $meus = acoUsuario('aco_meus_test', ['crm.access_own_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);

    // Sem a chave, a prop não existe e a tela não mostra a aba.
    config(['crm.garantia_sla.enabled' => false]);
    expect(acoGarantia($todos))->toBeNull();

    config(['crm.garantia_sla.enabled' => true]);
    $contato = acoContato(ACO_BIZ, $todos);
    $venda = acoVenda(ACO_BIZ, $contato, 'ACOG-'.uniqid());
    acoChamado(ACO_BIZ, 'No prazo '.ACO_TAG, $todos, 30, 'open', $venda);
    acoChamado(ACO_BIZ, 'Vencido '.ACO_TAG, $todos, -2);
    acoChamado(ACO_BIZ, 'Vencendo '.ACO_TAG, $meus, 2);
    acoChamado(ACO_BIZ, 'Encerrado '.ACO_TAG, $todos, -50, 'completed');
    acoChamado(ACO_OUTRO, 'Vizinho '.ACO_TAG, $vizinho, 5);
    acoAcompanhamento(ACO_BIZ, 'Comum sem garantia', $todos);

    $g = acoGarantia($todos);
    $meusDoArquivo = collect($g['itens'])->filter(fn ($i) => str_contains($i['relato'], ACO_TAG))->values();
    expect($meusDoArquivo->pluck('relato')->all())->toBe(['Encerrado '.ACO_TAG, 'Vencido '.ACO_TAG, 'Vencendo '.ACO_TAG, 'No prazo '.ACO_TAG]);
    expect($meusDoArquivo->pluck('prazo')->all())->toBe(['encerrado', 'vencido', 'vencendo', 'ok']);
    expect($meusDoArquivo[3]['origem'])->toStartWith('Venda ACOG-');
    expect($meusDoArquivo[3]['fila'])->toBe('Assistência');
    expect(json_encode($g))->not->toContain('Vizinho '.ACO_TAG)->not->toContain('Comum sem garantia');

    // Quem só vê os próprios vê só o chamado em que é responsável.
    $dele = collect(acoGarantia($meus)['itens'])->filter(fn ($i) => str_contains($i['relato'], ACO_TAG));
    expect($dele->pluck('relato')->values()->all())->toBe(['Vencendo '.ACO_TAG]);
});

it('UC-CRMACO-26 · abrir chamado acha a venda pelo número só entre as do cliente nesta empresa, e sem a chave dá 404 [T0]', function () {
    if (! Schema::hasColumn('crm_schedules', 'garantia')) {
        $this->markTestSkipped('Coluna crm_schedules.garantia ausente.');
    }
    $user = acoUsuario('aco_todos_test', ['crm.access_all_schedule']);
    $vizinho = acoUsuario('aco_vizinho_test', ['crm.access_all_schedule'], ACO_OUTRO);
    $contato = acoContato(ACO_BIZ, $user);
    $numero = 'ACOG-'.uniqid();
    $venda = acoVenda(ACO_BIZ, $contato, $numero);
    $alheio = acoContato(ACO_OUTRO, $vizinho);
    $numeroAlheio = 'ACOG-'.uniqid();
    acoVenda(ACO_OUTRO, $alheio, $numeroAlheio);
    $corpo = ['contact_id' => $contato, 'origem' => $numero, 'relato' => 'Lona desbotou '.ACO_TAG];

    config(['crm.garantia_sla.enabled' => false]);
    $this->actingAs($user)->post(ACO_ROTA.'/garantia', $corpo, ACO_AJAX)->assertNotFound();
    expect(DB::table('crm_schedules')->where('description', 'Lona desbotou '.ACO_TAG)->exists())->toBeFalse();

    config(['crm.garantia_sla.enabled' => true]);
    // Venda de outra empresa, digitada pelo número: não é achada.
    $this->actingAs($user)->post(ACO_ROTA.'/garantia', ['origem' => $numeroAlheio] + $corpo, ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors('origem');
    // Cliente de outra empresa com a venda dele: recusado.
    $this->actingAs($user)->post(ACO_ROTA.'/garantia', ['contact_id' => $alheio, 'origem' => $numeroAlheio] + $corpo, ACO_AJAX)
        ->assertStatus(422);
    // Defeito curto demais.
    $this->actingAs($user)->post(ACO_ROTA.'/garantia', ['relato' => 'ok'] + $corpo, ACO_AJAX)
        ->assertStatus(422)->assertJsonValidationErrors('relato');
    expect(DB::table('crm_schedules')->where('description', 'like', '%'.ACO_TAG.'%')->where('garantia', 1)->count())->toBe(0);

    $id = $this->actingAs($user)->post(ACO_ROTA.'/garantia', $corpo, ACO_AJAX)->assertOk()->assertJson(['success' => true])->json('id');
    $chamado = DB::table('crm_schedules')->find($id);
    expect((int) $chamado->business_id)->toBe(ACO_BIZ)
        ->and((int) $chamado->garantia)->toBe(1)
        ->and((int) $chamado->contact_id)->toBe($contato)
        ->and($chamado->sla_vence_em)->not->toBeNull();
    expect(DB::table('crm_followup_invoices')->where('follow_up_id', $id)->value('transaction_id'))->toBe($venda);
});

// ── Lote L2 (auditoria Crm 2026-12-22): criar e consultar pedem a permissão da lista ──

it('S-12 · adicionar acompanhamento exige a permissão de acompanhamento', function () {
    $sem = acoUsuario('aco_sem_test', []);
    $contato = acoContato(ACO_BIZ, $sem);

    $this->actingAs($sem)->post(ACO_ROTA, acoCorpo('Sem permissao', $contato, $sem), ACO_AJAX)->assertForbidden();
    expect(DB::table('crm_schedules')->where('title', 'Sem permissao '.ACO_TAG)->exists())->toBeFalse();

    $proprio = acoUsuario('aco_proprio_test', ['crm.access_own_schedule']);
    $this->actingAs($proprio)->post(ACO_ROTA, acoCorpo('Com permissao', $contato, $proprio), ACO_AJAX)
        ->assertOk()->assertJson(['success' => true]);
});

it('S-09 · faturas e grupos do antecipado exigem a permissão, e sem ver vendas a pessoa só recebe as próprias', function () {
    $sem = acoUsuario('aco_sem_test', []);
    $this->actingAs($sem)->get('/crm/get-invoices', ACO_AJAX)->assertForbidden();
    $this->actingAs($sem)->get('/crm/get-followup-groups?follow_up_by=contact_name', ACO_AJAX)->assertForbidden();

    $local = \Tests\Support\EstoqueFixture::locationId(ACO_BIZ, '-ACOG-'.uniqid());
    $eu = acoUsuario('aco_todos_test', ['crm.access_all_schedule', 'access_all_locations']);
    $colega = acoUsuario('aco_colega_test', ['crm.access_all_schedule']);
    $contato = acoContato(ACO_BIZ, $eu);
    $venda = fn (string $n, User $de) => DB::table('transactions')->insertGetId([
        'business_id' => ACO_BIZ, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $contato, 'invoice_no' => $n, 'transaction_date' => now(), 'created_by' => $de->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $minha = $venda('ACOG-MINHA', $eu);
    $dele = $venda('ACOG-DELE', $colega);
    $ids = fn (User $u) => collect($this->actingAs($u)->get('/crm/get-invoices', ACO_AJAX)->assertOk()->json())->pluck('id')->intersect([$minha, $dele])->values()->all();

    expect($ids($eu))->toBe([$minha]);
    expect($ids(acoUsuario('aco_todos_test', ['crm.access_all_schedule', 'access_all_locations', 'sell.view'])))->toEqualCanonicalizing([$minha, $dele]);
});

it('S-10 · os acompanhamentos do lead seguem a permissão e o "só os meus"', function () {
    $proprio = acoUsuario('aco_proprio_test', ['crm.access_own_schedule']);
    $colega = acoUsuario('aco_colega_test', ['crm.access_all_schedule']);
    $id = acoAcompanhamento(ACO_BIZ, 'Do colega', $colega);
    $rota = '/crm/lead-follow-ups?lead_id='.DB::table('crm_schedules')->where('id', $id)->value('contact_id');

    $this->actingAs(acoUsuario('aco_sem_test', []))->get($rota, ACO_AJAX)->assertForbidden();
    expect($this->actingAs($proprio)->get($rota, ACO_AJAX)->assertOk()->json('recordsTotal'))->toBe(0);
    expect($this->actingAs($colega)->get($rota, ACO_AJAX)->assertOk()->json('recordsTotal'))->toBe(1);
});

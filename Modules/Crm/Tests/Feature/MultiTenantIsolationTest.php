<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Services\ChamadoGarantiaService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento entre empresas do Crm, medido pelo caminho que a aplicação usa (ADR 0093).
 *
 * Cada caso grava no tenant 98 e lê como usuário do 99 pela rota (ou pelo serviço que a
 * rota chama). O teste não filtra por `business_id`: quem filtra é o controller ou o
 * serviço. Para que só o filtro de empresa possa barrar, o dado do 98 é ligado ao usuário
 * do 99 onde a tabela permite (atribuição no pivô, autoria da campanha). Sem o filtro de
 * empresa, o recorte "só os meus" deixaria passar.
 *
 * Mordida medida no CT 100 (2026-12-22, mutação revertida): sem o `where` de empresa do
 * CrmUtil (leads), do ContactLoginController (comissões), da aba Garantia ou do
 * ChamadoGarantiaService (SLA), o caso correspondente fica vermelho. Schedule e Campaign têm
 * duas camadas (`where` do controller + HasBusinessScope): cada uma sozinha segura, e o caso
 * só fica vermelho sem as duas.
 *
 * Tabelas: crm_schedules + crm_schedule_users · crm_campaigns · crm_lead_users ·
 * crm_contact_person_commissions · crm_sla_politicas (leitura).
 *
 * Tenant 98 × 99 (ADR 0358). NUNCA biz=4. Tudo roda numa transação revertida.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
const MTI_TAG = '[crmmti]';
const MTI_BIZ = 98;
const MTI_OUTRO = 99;
const MTI_MOEDA = ['currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o Crm requer o schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'contacts', 'transactions', 'crm_schedules', 'crm_schedule_users', 'crm_campaigns',
        'crm_lead_users', 'crm_contact_person_commissions', 'crm_sla_politicas'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    mtiNegocio(MTI_BIZ);
    mtiNegocio(MTI_OUTRO);
});

// As permissões criadas aqui somem no rollback; o cache do Spatie não pode guardá-las.
afterEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

function mtiNegocio(int $biz): void
{
    if (Business::whereKey($biz)->exists()) {
        return;
    }
    $dono = (int) DB::table('users')->min('id');
    (new Business)->forceFill(['id' => $biz, 'name' => 'Tenant fictício crm '.$biz, 'currency_id' => 1, 'owner_id' => $dono])->save();
}

function mtiUsuario(string $username, array $permissoes, int $biz, array $extra = []): User
{
    $user = User::create([
        'username' => $username, 'email' => $username.'@test.local', 'password' => bcrypt('secret'),
        'business_id' => $biz, 'first_name' => 'Mti', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ] + $extra);
    $user->syncPermissions(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissoes));

    return $user;
}

function mtiContato(int $biz, string $nome, string $tipo = 'customer'): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => $tipo, 'name' => $nome.' '.MTI_TAG, 'mobile' => '0',
        'contact_id' => 'M'.random_int(100000, 999999),
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * Prop deferida pedida como o browser pede (X-Inertia + X-Requested-With).
 *
 * `flushSession()`: o SetSessionData só monta `user.business_id` quando a sessão está vazia, e
 * no teste ela sobrevive ao `actingAs` do usuário seguinte (no login real ela é regenerada).
 * Sem isto o usuário do 99 herdaria a empresa 98 da requisição anterior — falso vazamento.
 */
function mtiProp(User $user, string $rota, string $componente, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return test()->flushSession()->actingAs($user)->get($rota, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $prop, 'X-Inertia-Partial-Component' => $componente,
    ])->assertOk()->json('props.'.$prop);
}

/** Corpo cru do DataTables da tela clássica (ajax sem X-Inertia). */
function mtiAjax(User $user, string $rota): string
{
    return (string) test()->flushSession()->actingAs($user)->withSession(MTI_MOEDA)
        ->get($rota, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->assertOk()->getContent();
}

it('crm_schedules + crm_schedule_users · acompanhamento do 98 atribuído a usuário do 99 não aparece na lista do 99 [T0]', function () {
    $dono98 = mtiUsuario('mti_aco_98', ['crm.access_all_schedule'], MTI_BIZ);
    $todos99 = mtiUsuario('mti_aco_99_todos', ['crm.access_all_schedule'], MTI_OUTRO);
    $meus99 = mtiUsuario('mti_aco_99_meus', ['crm.access_own_schedule'], MTI_OUTRO);

    $id = DB::table('crm_schedules')->insertGetId([
        'business_id' => MTI_BIZ, 'contact_id' => mtiContato(MTI_BIZ, 'Contato aco'), 'title' => 'Acompanhamento 98 '.MTI_TAG,
        'status' => 'scheduled', 'schedule_type' => 'call', 'is_recursive' => 0,
        'start_datetime' => now(), 'end_datetime' => now()->addMinutes(30),
        'created_by' => $dono98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // Atribuição cruzada no pivô: só o filtro de empresa impede o 99 de ver.
    foreach ([$dono98, $meus99] as $u) {
        DB::table('crm_schedule_users')->insert(['schedule_id' => $id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    $titulos = fn (User $u) => collect((array) (mtiProp($u, '/crm/follow-ups', 'Crm/Acompanhamentos/Index', 'acompanhamentos')['data'] ?? []))
        ->pluck('titulo')->filter(fn ($t) => str_contains((string) $t, MTI_TAG))->values()->all();

    expect($titulos($dono98))->toBe(['Acompanhamento 98 '.MTI_TAG]);
    expect($titulos($todos99))->toBe([]);
    expect($titulos($meus99))->toBe([]);
});

it('crm_campaigns · campanha do 98 criada por usuário do 99 não aparece para o 99 [T0]', function () {
    $dono98 = mtiUsuario('mti_cam_98', ['crm.access_all_campaigns'], MTI_BIZ);
    $todos99 = mtiUsuario('mti_cam_99_todos', ['crm.access_all_campaigns'], MTI_OUTRO);
    $meus99 = mtiUsuario('mti_cam_99_meus', ['crm.access_own_campaigns'], MTI_OUTRO);
    DB::table('crm_campaigns')->insert([
        'business_id' => MTI_BIZ, 'name' => 'Campanha 98 '.MTI_TAG, 'campaign_type' => 'sms', 'sms_body' => 'Oi',
        'contact_ids' => '[]', 'created_by' => $meus99->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(mtiAjax($dono98, '/crm/campaigns'))->toContain('Campanha 98');
    expect(mtiAjax($todos99, '/crm/campaigns'))->not->toContain('Campanha 98');
    expect(mtiAjax($meus99, '/crm/campaigns'))->not->toContain('Campanha 98');
});

it('crm_lead_users · lead do 98 atribuído a usuário do 99 não aparece na lista de leads do 99 [T0]', function () {
    $dono98 = mtiUsuario('mti_lead_98', ['crm.access_all_leads'], MTI_BIZ);
    $meus99 = mtiUsuario('mti_lead_99_meus', ['crm.access_own_leads'], MTI_OUTRO);
    $lead = mtiContato(MTI_BIZ, 'Lead 98', 'lead');
    foreach ([$dono98, $meus99] as $u) {
        DB::table('crm_lead_users')->insert(['contact_id' => $lead, 'user_id' => $u->id]);
    }

    $nomes = fn (User $u) => collect((array) (mtiProp($u, '/crm/leads', 'Crm/Leads/Index', 'leads')['data'] ?? []))
        ->pluck('nome')->filter(fn ($n) => str_contains((string) $n, MTI_TAG))->values()->all();

    expect($nomes($dono98))->toBe(['Lead 98 '.MTI_TAG]);
    expect($nomes($meus99))->toBe([]);
});

it('crm_contact_person_commissions · comissão de contato do 98 não aparece no relatório do 99 [T0]', function () {
    $contato = mtiContato(MTI_BIZ, 'Revenda 98');
    mtiUsuario('mti_comissao_pessoa', [], MTI_BIZ, ['crm_contact_id' => $contato]);
    $pessoa = (int) DB::table('users')->where('username', 'mti_comissao_pessoa')->value('id');
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => MTI_BIZ, 'location_id' => EstoqueFixture::locationId(MTI_BIZ), 'contact_id' => $contato,
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'MTI-COM-98',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10,
        'created_by' => EstoqueFixture::userId(MTI_BIZ), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('crm_contact_person_commissions')->insert([
        'contact_person_id' => $pessoa, 'transaction_id' => $venda, 'commission_amount' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $gestor98 = mtiUsuario('mti_com_98', ['crm.access_contact_login'], MTI_BIZ);
    $gestor99 = mtiUsuario('mti_com_99', ['crm.access_contact_login'], MTI_OUTRO);

    expect(mtiAjax($gestor98, '/crm/commissions'))->toContain('MTI-COM-98');
    expect(mtiAjax($gestor99, '/crm/commissions'))->not->toContain('MTI-COM-98');
});

it('crm_sla_politicas · a aba Garantia do 99 não lista a política do 98, e o chamado do 99 não usa o prazo dela [T0]', function () {
    if (! Schema::hasColumn('crm_schedules', 'garantia')) {
        $this->markTestSkipped('Coluna crm_schedules.garantia ausente.');
    }
    config(['crm.garantia_sla.enabled' => true, 'crm.garantia_sla.prazo_padrao_horas' => 48]);
    DB::table('crm_sla_politicas')->insert([
        'business_id' => MTI_BIZ, 'followup_category_id' => null, 'prazo_horas' => 5, 'fila' => 'Fila 98 '.MTI_TAG,
        'responsavel_user_id' => null, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $user98 = mtiUsuario('mti_sla_98', ['crm.access_all_schedule'], MTI_BIZ);
    $user99 = mtiUsuario('mti_sla_99', ['crm.access_all_schedule'], MTI_OUTRO);

    $filas = fn (User $u) => collect((array) (mtiProp($u, '/crm/follow-ups', 'Crm/Acompanhamentos/Index', 'garantia')['politicas'] ?? []))
        ->pluck('fila')->filter(fn ($f) => str_contains((string) $f, MTI_TAG))->values()->all();
    expect($filas($user98))->toBe(['Fila 98 '.MTI_TAG]);
    expect($filas($user99))->toBe([]);

    // O 99 não tem política: o prazo tem de ser o do config (48h), não as 5h do 98.
    $contato99 = mtiContato(MTI_OUTRO, 'Cliente garantia');
    $venda99 = (int) DB::table('transactions')->insertGetId([
        'business_id' => MTI_OUTRO, 'location_id' => EstoqueFixture::locationId(MTI_OUTRO), 'contact_id' => $contato99,
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'MTI-GAR-99',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10,
        'created_by' => $user99->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $agora = CarbonImmutable::parse('2026-10-27 09:00:00');
    $chamado = app(ChamadoGarantiaService::class)->abrir(MTI_OUTRO, $user99->id, [
        'contact_id' => $contato99, 'transaction_id' => $venda99, 'relato' => 'Defeito no produto',
    ], $agora);

    expect((string) DB::table('crm_schedules')->where('id', $chamado->id)->value('sla_vence_em'))->toBe('2026-10-29 09:00:00');
    expect(DB::table('crm_schedules')->where('id', $chamado->id)->value('fila'))->toBeNull();
});

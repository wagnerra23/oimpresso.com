<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Os dois crons do acompanhamento varrem TODAS as empresas — auditoria Crm 2026-12-22, I-04.
 *
 * Com o escopo de empresa fechado (ADR 0453, `tenancy.escopo_sem_contexto = fechado`), a consulta
 * a `crm_schedules` sem empresa no contexto lança `ContextoEmpresaAusente`. Os comandos são de
 * plataforma de propósito: a varredura roda em `comoPlataforma()` e cada regra recorrente é
 * processada com a empresa dela no contexto.
 *
 * DatabaseTransactions: `pos:createRecursiveFollowup` grava acompanhamentos — no CT 100 a base é
 * clone de produção, então tudo volta no fim de cada caso. Relógio num ano distante para que as
 * regras reais do banco de teste não casem. Tenant 98 (fictício, ADR 0358). NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Console/SendScheduleNotification.php
 * @see Modules/Crm/Console/CreateRecursiveFollowup.php
 */
const CRON_TAG = '[cron-i04]';
const CRON_BIZ = 98;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_schedules requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'contacts', 'crm_schedules', 'crm_schedule_users', 'transactions'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2031-03-10 08:00:05'));
    config(['tenancy.escopo_sem_contexto' => 'fechado']);
});

afterEach(fn () => Carbon::setTestNow());

function cronUsuario(): User
{
    if (! Business::whereKey(CRON_BIZ)->exists()) {
        $dono = (int) DB::table('users')->min('id');
        (new Business)->forceFill(['id' => CRON_BIZ, 'name' => 'Tenant fictício crm '.CRON_BIZ, 'currency_id' => 1, 'owner_id' => $dono])->save();
    }

    return User::firstOrCreate(['username' => 'cron_i04_98'], [
        'email' => 'cron_i04_98@test.local', 'password' => bcrypt('secret'),
        'business_id' => CRON_BIZ, 'first_name' => 'Cron', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
}

it('o lembrete roda com o escopo de empresa fechado', function () {
    cronUsuario();

    test()->artisan('pos:sendScheduleNotification')->assertExitCode(0);
});

it('a regra recorrente por pedidos cria o acompanhamento na empresa dela, com o escopo fechado', function () {
    $user = cronUsuario();
    // Cliente sem venda, cadastrado há exatamente 7 dias: é o que a regra "7 dias sem pedido" pega.
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => CRON_BIZ, 'type' => 'customer', 'name' => 'Contato '.CRON_TAG, 'mobile' => '0',
        'created_by' => $user->id, 'created_at' => '2031-03-03 09:00:00', 'updated_at' => now(),
    ]);
    $regra = DB::table('crm_schedules')->insertGetId([
        'business_id' => CRON_BIZ, 'title' => 'Regra '.CRON_TAG, 'status' => 'scheduled',
        'schedule_type' => 'call', 'is_recursive' => 1, 'follow_up_by' => 'orders', 'recursion_days' => 7,
        'allow_notification' => 0, 'notify_via' => json_encode(['sms' => 0, 'mail' => 1]),
        'notify_before' => 1, 'notify_type' => 'hour',
        'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('crm_schedule_users')->insert(['schedule_id' => $regra, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

    test()->artisan('pos:createRecursiveFollowup')->assertExitCode(0);

    $criados = DB::table('crm_schedules')->where('contact_id', $contato)->where('id', '!=', $regra)->get();
    expect($criados)->toHaveCount(1)
        ->and((int) $criados->first()->business_id)->toBe(CRON_BIZ);
});

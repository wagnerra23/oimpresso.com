<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Notifications\ScheduleNotification;

uses(Tests\TestCase::class);

/**
 * Lembrete do acompanhamento (`pos:sendScheduleNotification`, cron everyMinute) — auditoria
 * Crm 2026-12-22, I-01.
 *
 * Com Carbon 3 (`composer.lock`), `diffInMinutes/Hours/Days` devolvem float com sinal. O comando
 * comparava esse float com o inteiro `notify_before`: o cron nunca roda no segundo 00 exato, então
 * a igualdade quase nunca batia, e no ramo `day` a ordem invertida dava número negativo.
 *
 * O relógio fica num ano distante para que acompanhamentos reais do banco de teste não entrem
 * na janela. Tenant 98 (fictício, ADR 0358). NUNCA biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 *
 * @see Modules/Crm/Console/SendScheduleNotification.php
 */
const LEMB_TAG = '[lemb-i01]';
const LEMB_BIZ = 98;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: crm_schedules requer schema MySQL UltimatePOS.');
    }
    foreach (['business', 'users', 'contacts', 'crm_schedules', 'crm_schedule_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    lembLimpa();
    Notification::fake();
});

afterEach(function () {
    Carbon::setTestNow();
    lembLimpa();
});

function lembLimpa(): void
{
    if (Schema::hasTable('crm_schedules')) {
        $ids = DB::table('crm_schedules')->where('title', 'like', '%'.LEMB_TAG.'%')->pluck('id');
        DB::table('crm_schedule_users')->whereIn('schedule_id', $ids)->delete();
        DB::table('crm_schedules')->whereIn('id', $ids)->delete();
    }
    if (Schema::hasTable('contacts')) {
        DB::table('contacts')->where('name', 'like', '%'.LEMB_TAG.'%')->delete();
    }
}

function lembUsuario(): User
{
    if (! Business::whereKey(LEMB_BIZ)->exists()) {
        $dono = (int) DB::table('users')->min('id');
        (new Business)->forceFill(['id' => LEMB_BIZ, 'name' => 'Tenant fictício crm '.LEMB_BIZ, 'currency_id' => 1, 'owner_id' => $dono])->save();
    }

    return User::firstOrCreate(['username' => 'lemb_i01_98'], [
        'email' => 'lemb_i01_98@test.local', 'password' => bcrypt('secret'),
        'business_id' => LEMB_BIZ, 'first_name' => 'Lemb', 'last_name' => 'Teste',
        'user_type' => 'user', 'allow_login' => 1,
    ]);
}

/** Acompanhamento com lembrete por e-mail, atribuído a `$user`. */
function lembAcompanhamento(User $user, Carbon $inicio, int $antes, string $tipo): int
{
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => LEMB_BIZ, 'type' => 'customer', 'name' => 'Contato '.LEMB_TAG, 'mobile' => '0',
        'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $id = DB::table('crm_schedules')->insertGetId([
        'business_id' => LEMB_BIZ, 'contact_id' => $contato, 'title' => 'Lembrete '.LEMB_TAG,
        'status' => 'scheduled', 'schedule_type' => 'call', 'is_recursive' => 0,
        'start_datetime' => $inicio->format('Y-m-d H:i:s'), 'end_datetime' => $inicio->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
        'allow_notification' => 1, 'notify_via' => json_encode(['sms' => 0, 'mail' => 1]),
        'notify_before' => $antes, 'notify_type' => $tipo,
        'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('crm_schedule_users')->insert(['schedule_id' => $id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

/** Um tick do cron: o relógio vai para `$agora` e o comando roda. */
function lembTick(Carbon $agora): void
{
    Carbon::setTestNow($agora);
    test()->artisan('pos:sendScheduleNotification')->assertExitCode(0);
}

dataset('lembretes', [
    '30 minutos antes' => [30, 'minute', '2031-03-10 10:30:00'],
    '2 horas antes' => [2, 'hour', '2031-03-10 12:00:00'],
    '1 dia antes' => [1, 'day', '2031-03-11 10:00:00'],
]);

it('sai uma vez no tick do minuto certo, com o cron alguns segundos depois do :00', function (int $antes, string $tipo, string $inicio) {
    $user = lembUsuario();
    lembAcompanhamento($user, Carbon::parse($inicio), $antes, $tipo);

    // O cron dispara em 10:00 e o comando começa alguns segundos depois.
    lembTick(Carbon::parse('2031-03-10 10:00:02'));

    Notification::assertSentToTimes($user, ScheduleNotification::class, 1);
})->with('lembretes');

it('não sai antes da hora nem repete nos ticks seguintes', function (int $antes, string $tipo, string $inicio) {
    $user = lembUsuario();
    lembAcompanhamento($user, Carbon::parse($inicio), $antes, $tipo);

    lembTick(Carbon::parse('2031-03-10 09:59:02'));
    Notification::assertNotSentTo($user, ScheduleNotification::class);

    foreach (['10:00:02', '10:01:02', '10:02:02', '10:15:02'] as $hora) {
        lembTick(Carbon::parse('2031-03-10 '.$hora));
    }
    Notification::assertSentToTimes($user, ScheduleNotification::class, 1);
})->with('lembretes');

it('o lembrete vai só pelo banco e e-mail: SMS não é canal de entrega', function () {
    $user = lembUsuario();
    $id = lembAcompanhamento($user, Carbon::parse('2031-03-10 10:30:00'), 30, 'minute');
    DB::table('crm_schedules')->where('id', $id)->update(['notify_via' => json_encode(['sms' => 1, 'mail' => 1])]);

    lembTick(Carbon::parse('2031-03-10 10:00:02'));

    Notification::assertSentTo($user, ScheduleNotification::class, function (ScheduleNotification $n) use ($user) {
        return $n->channels === ['database', 'mail'];
    });
});

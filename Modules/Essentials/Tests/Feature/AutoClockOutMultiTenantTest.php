<?php

declare(strict_types=1);

use App\Business;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsAttendance;
use Modules\Essentials\Entities\Shift;
use App\Scopes\ScopeByBusiness;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant + fuso per-business do command `pos:autoClockOutUser`.
 *
 * BUG ORIGINAL (censo artisan 2026-06-24): o command fazia um UPDATE de massa em
 * `essentials_attendances` SEM filtro `business_id`, batendo a saída automática de
 * funcionários de TODOS os businesses de uma vez (vazamento cross-tenant). E comparava
 * o `auto_clockout_time` (hora LOCAL de parede) contra `Carbon::now()` no fuso default
 * do CLI — errado pra qualquer business fora desse fuso. Em CLI o global scope
 * `ScopeByBusiness` é no-op (sem auth), então a proteção tinha que ser explícita.
 *
 * ADR 0093: multi-tenant Tier 0 IRREVOGÁVEL.
 * ADR 0358: tenant 98 (fictício) × adversário 99, dentro de transação (DatabaseTransactions —
 * o command varre TODOS os businesses; no CT 100, clone de prod, só o rollback impede que
 * ele bata saída de verdade). NUNCA biz=4 nem biz=1.
 *
 * @see Modules\Essentials\Console\AutoClockOutUser
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */

const ACO_BIZ = 98; // tenant canônico de teste (ADR 0358)
const ACO_BIZ_FICTICIO = 99;
const ACO_MARKER = 'TEST-AUTOCLOCKOUT';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema essentials requer MySQL UltimatePOS (ADR 0101).');
    }
    foreach (['essentials_attendances', 'essentials_shifts', 'business'] as $table) {
        if (! Schema::hasTable($table)) {
            $this->markTestSkipped("Tabela {$table} ausente — rode migrate do UltimatePOS/Essentials primeiro.");
        }
    }
});

afterEach(function () {
    Carbon::setTestNow();
    EssentialsAttendance::withoutGlobalScope(ScopeByBusiness::class)
        ->where('clock_in_note', ACO_MARKER)->delete();
    Shift::withoutGlobalScope(ScopeByBusiness::class)
        ->where('name', 'like', ACO_MARKER . '%')->delete();
});

/** Cria um shift de teste (per-business) com janela de auto clock-out configurável. */
function acoMakeShift(int $bizId, ?string $autoClockoutTime, bool $allowed = true): Shift
{
    return Shift::create([
        'business_id' => $bizId,
        'name' => ACO_MARKER . '-' . $bizId . '-' . uniqid(),
        'type' => 'fixed_shift',
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'is_allowed_auto_clockout' => $allowed ? 1 : 0,
        'auto_clockout_time' => $autoClockoutTime,
    ]);
}

/** Cria uma marcação de ponto aberta (ou já fechada se $clockOutTime). */
function acoMakeAttendance(int $bizId, int $shiftId, ?string $clockOutTime = null): EssentialsAttendance
{
    // Colaborador do PRÓPRIO tenant (antes era o user 1, da empresa 1 real).
    $userId = (int) (\App\User::withoutGlobalScopes()->where('business_id', $bizId)->value('id') ?? 0);

    return EssentialsAttendance::create([
        'business_id' => $bizId,
        'user_id' => $userId,
        'essentials_shift_id' => $shiftId,
        'clock_in_time' => '2026-06-24 08:00:00',
        'clock_out_time' => $clockOutTime,
        'clock_in_note' => ACO_MARKER,
    ]);
}

function acoFresh(int $id): ?EssentialsAttendance
{
    return EssentialsAttendance::withoutGlobalScope(ScopeByBusiness::class)->find($id);
}

// ------------------------------------------------------------------
// 1. HAPPY PATH — saída aberta na janela é batida (biz=98, fuso do business)
// ------------------------------------------------------------------

it('bate a saída automática de marcação aberta cujo shift está na janela', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe — o seed canônico não rodou.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', $tz)); // 12:00 local → janela [12:00, 12:30]

    $shift = acoMakeShift(ACO_BIZ, '12:15:00');
    $att = acoMakeAttendance(ACO_BIZ, $shift->id);

    Artisan::call('pos:autoClockOutUser');

    $fresh = acoFresh($att->id);
    expect($fresh->clock_out_time)->not->toBeNull();
    expect(Carbon::parse($fresh->clock_out_time)->toDateTimeString())->toBe('2026-06-24 12:00:00');
    expect($fresh->clock_out_note)->toContain('automática');
});

// ------------------------------------------------------------------
// 2. FORA DA JANELA — não bate
// ------------------------------------------------------------------

it('NÃO bate saída de marcação cujo shift está fora da janela', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', $tz));

    $shift = acoMakeShift(ACO_BIZ, '09:00:00'); // fora de [12:00, 12:30]
    $att = acoMakeAttendance(ACO_BIZ, $shift->id);

    Artisan::call('pos:autoClockOutUser');

    expect(acoFresh($att->id)->clock_out_time)->toBeNull();
});

// ------------------------------------------------------------------
// 3. ISOLAMENTO TIER 0 — marcação de OUTRO business não é tocada (o bug original)
// ------------------------------------------------------------------

it('NÃO bate saída de marcação de OUTRO business pendurada em shift do tenant', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    if (! Business::find(ACO_BIZ_FICTICIO)) {
        $this->markTestSkipped('biz=99 não existe — o seed canônico não rodou.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', $tz));

    // Shift do 98 na janela. A marcação do 99 aponta para ESSE shift (cross-tenant):
    // o código legado (UPDATE sem business_id, join só pelo shift) batia as duas. O
    // 99 não tem shift próprio com auto clock-out, então nem entra no loop por si.
    $shift98 = acoMakeShift(ACO_BIZ, '12:15:00');
    $att98 = acoMakeAttendance(ACO_BIZ, $shift98->id);
    $att99 = acoMakeAttendance(ACO_BIZ_FICTICIO, $shift98->id);

    Artisan::call('pos:autoClockOutUser');

    expect(acoFresh($att98->id)->clock_out_time)->not->toBeNull(); // controle positivo: o command rodou
    expect(acoFresh($att99->id)->clock_out_time)->toBeNull();      // intacto — sem vazamento
});

// ------------------------------------------------------------------
// 4. IDEMPOTÊNCIA — não sobrescreve marcação já fechada
// ------------------------------------------------------------------

it('NÃO sobrescreve clock_out_time de marcação já fechada', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', $tz));

    $shift = acoMakeShift(ACO_BIZ, '12:15:00');
    $att = acoMakeAttendance(ACO_BIZ, $shift->id, '2026-06-24 11:00:00'); // já fechada

    Artisan::call('pos:autoClockOutUser');

    expect(Carbon::parse(acoFresh($att->id)->clock_out_time)->toDateTimeString())
        ->toBe('2026-06-24 11:00:00'); // preservada
});

// ------------------------------------------------------------------
// 5. FUSO DO BUSINESS — usa o time_zone do próprio business, não o default do CLI
// ------------------------------------------------------------------

it('calcula a janela no fuso do próprio business (não no fuso default do CLI)', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }

    $tzOriginalBiz = $biz->time_zone;
    try {
        // Fuso bem distinto (UTC+5:30) — independe do default do servidor de teste.
        $biz->time_zone = 'Asia/Kolkata';
        $biz->save();

        // Instante em que Kolkata = 12:00 → janela local [12:00, 12:30].
        Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', 'Asia/Kolkata'));

        $shift = acoMakeShift(ACO_BIZ, '12:15:00'); // só entra na janela se usar fuso Kolkata
        $att = acoMakeAttendance(ACO_BIZ, $shift->id);

        Artisan::call('pos:autoClockOutUser');

        $fresh = acoFresh($att->id);
        expect($fresh->clock_out_time)->not->toBeNull();
        expect(Carbon::parse($fresh->clock_out_time)->format('H:i'))->toBe('12:00');
    } finally {
        $biz->time_zone = $tzOriginalBiz;
        $biz->save();
    }
});

// ------------------------------------------------------------------
// 6. AUDITORIA CLT — a batida automática gera trilha de activity_log (não bulk update)
// ------------------------------------------------------------------

it('grava trilha de auditoria (LogsActivity) ao bater a saída — não é bulk update', function () {
    if (! Schema::hasTable('activity_log')) {
        $this->markTestSkipped('activity_log ausente — Spatie ActivityLog não migrado.');
    }
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    Carbon::setTestNow(Carbon::parse('2026-06-24 12:00:00', $tz));

    $shift = acoMakeShift(ACO_BIZ, '12:15:00');
    $att = acoMakeAttendance(ACO_BIZ, $shift->id);

    $antes = DB::table('activity_log')->where('subject_id', $att->id)
        ->where('subject_type', 'like', '%EssentialsAttendance')->count();

    Artisan::call('pos:autoClockOutUser');

    $depois = DB::table('activity_log')->where('subject_id', $att->id)
        ->where('subject_type', 'like', '%EssentialsAttendance')->count();

    expect($depois)->toBeGreaterThan($antes); // a saída automática deixou rastro CLT Art. 74 §3
});

// ------------------------------------------------------------------
// 7. WRAP DE MEIA-NOITE — janela [23:30, 00:00] não pode virar BETWEEN vazio
// ------------------------------------------------------------------

it('bate a saída de shift na janela que cruza a meia-noite (agora 23:30 → 00:00)', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    // 23:30 local → janela [23:30:00, 00:00:00] (cruza a meia-noite). No MySQL,
    // BETWEEN '23:30:00' AND '00:00:00' (low > high) retorna vazio: sem o split
    // em duas faixas o shift abaixo NUNCA seria batido.
    Carbon::setTestNow(Carbon::parse('2026-06-24 23:30:00', $tz));

    $shift = acoMakeShift(ACO_BIZ, '23:45:00'); // dentro de (23:30, 00:00)
    $att = acoMakeAttendance(ACO_BIZ, $shift->id);

    Artisan::call('pos:autoClockOutUser');

    $fresh = acoFresh($att->id);
    expect($fresh->clock_out_time)->not->toBeNull();
    expect(Carbon::parse($fresh->clock_out_time)->toDateTimeString())->toBe('2026-06-24 23:30:00');
    expect($fresh->clock_out_note)->toContain('automática');
});

// ------------------------------------------------------------------
// 8. WRAP — limite superior continua valendo (o split não vira "pega tudo")
// ------------------------------------------------------------------

it('NÃO bate shift fora da janela que cruza a meia-noite (00:15 > fim 00:00)', function () {
    $biz = Business::find(ACO_BIZ);
    if (! $biz) {
        $this->markTestSkipped('biz=98 não existe.');
    }
    $tz = $biz->time_zone ?: 'America/Sao_Paulo';
    // Mesma janela wrap [23:30:00, 00:00:00]: um shift às 00:15 está DEPOIS do fim
    // (00:00) e não pode ser batido — garante que a faixa ['00:00:00', fim] não
    // virou um catch-all do início da madrugada.
    Carbon::setTestNow(Carbon::parse('2026-06-24 23:30:00', $tz));

    $shift = acoMakeShift(ACO_BIZ, '00:15:00'); // fora de (23:30, 00:00)
    $att = acoMakeAttendance(ACO_BIZ, $shift->id);

    Artisan::call('pos:autoClockOutUser');

    expect(acoFresh($att->id)->clock_out_time)->toBeNull(); // intacto
});

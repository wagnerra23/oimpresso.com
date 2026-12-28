<?php

declare(strict_types=1);

use App\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Notifications\RepairStatusUpdated;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Modules\Repair\Utils\RepairUtil;
use Tests\Support\WithSeededTenant;

/**
 * SMS e e-mail do Repair respeitam o opt-in LGPD do cliente.
 *
 * Achado da auditoria do Repair (2026-12-22, eixo 4): `RepairUtil` mandava SMS e e-mail sem
 * olhar o consentimento, e gravava o celular e o texto inteiro do SMS no `activity_log`.
 *
 * Regra (a mesma do resto do sistema): NULL ou TRUE permitem, só FALSE bloqueia, e o
 * bloqueio é logado sem PII. SMS segue `whatsapp_consent` (o consentimento do celular —
 * o `Contact` não tem um de SMS); e-mail segue `email_consent`.
 *
 * TENANTS 98 × 99 fictícios (ADR 0358): o cliente da 98 recusou, o da 99 nunca respondeu.
 * As duas empresas recebem `sms_settings` durante o teste e voltam ao valor anterior no
 * fim — sem isso o "não mandou" da 98 seria verde por falta de configuração, não pelo opt-in.
 *
 * O provedor de SMS (`Util::sendSms`) é dublado: nenhum HTTP sai do teste.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    if (! Schema::hasColumn('contacts', 'whatsapp_consent') || ! Schema::hasColumn('contacts', 'email_consent')) {
        $this->markTestSkipped('Colunas de consentimento LGPD ausentes em contacts.');
    }
    if (! Schema::hasTable('activity_log')) {
        $this->markTestSkipped('Tabela activity_log ausente.');
    }
});

/** OS com cliente de celular e e-mail, no consentimento dado. Devolve [JobSheet, contato]. */
function optinOs(int $businessId, ?bool $consentimento): array
{
    $user = Fx::usuario($businessId, false);
    $contatoId = Fx::cliente($businessId, (int) $user->id, 'Cliente Optin '.uniqid());
    DB::table('contacts')->where('id', $contatoId)->update([
        'mobile' => '48999991234',
        'email' => 'optin.'.uniqid().'@exemplo.test',
        'whatsapp_consent' => $consentimento,
        'email_consent' => $consentimento,
    ]);
    $osId = Fx::os($businessId, $contatoId, Fx::status($businessId), (int) $user->id);

    return [JobSheet::with('customer')->findOrFail($osId), Contact::findOrFail($contatoId)];
}

/** Roda $fn com `sms_settings` preenchido nas empresas dadas e devolve o valor anterior no fim. */
function optinComSms(array $businessIds, Closure $fn): void
{
    $antes = DB::table('business')->whereIn('id', $businessIds)->pluck('sms_settings', 'id');
    DB::table('business')->whereIn('id', $businessIds)
        ->update(['sms_settings' => json_encode(['sms_service' => 'other', 'url' => 'https://sms.exemplo.test'])]);

    try {
        $fn();
    } finally {
        foreach ($antes as $id => $valor) {
            DB::table('business')->where('id', $id)->update(['sms_settings' => $valor]);
        }
    }
}

it('não manda SMS nem e-mail ao cliente que recusou, e manda ao que nunca respondeu', function () {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();

    [$osRecusou, $recusou] = optinOs((int) $biz->id, false);
    [$osSemResposta, $semResposta] = optinOs((int) $vizinho->id, null);

    $enviados = [];
    $util = Mockery::mock(RepairUtil::class)->makePartial();
    $util->shouldReceive('sendSms')->andReturnUsing(function (array $data) use (&$enviados) {
        $enviados[] = $data['mobile_number'];

        return null;
    });

    Notification::fake();
    Log::spy();

    optinComSms([(int) $biz->id, (int) $vizinho->id], function () use ($util, $osRecusou, $osSemResposta) {
        foreach ([$osRecusou, $osSemResposta] as $os) {
            $util->sendJobSheetUpdateSmsNotification('OS {job_sheet_no} de {customer_name}', $os);
            $util->sendJobSheetUpdateEmailNotification(['subject' => 'OS', 'email_body' => 'OS {job_sheet_no}'], $os);
        }
    });

    // O SMS saiu uma vez só — para o cliente que nunca respondeu (NULL permite).
    expect($enviados)->toHaveCount(1);

    Notification::assertNotSentTo($recusou, RepairStatusUpdated::class);
    Notification::assertSentTo($semResposta, RepairStatusUpdated::class);

    // O bloqueio é registrado com ids, sem celular nem e-mail.
    Log::shouldHaveReceived('info')
        ->withArgs(fn ($msg, $ctx) => $msg === 'repair.notificacao.opt_out'
            && $ctx['canal'] === 'sms' && $ctx['contact_id'] === (int) $recusou->id
            && ! str_contains(json_encode($ctx), '48999991234'))
        ->once();
    Log::shouldHaveReceived('info')
        ->withArgs(fn ($msg, $ctx) => $msg === 'repair.notificacao.opt_out'
            && $ctx['canal'] === 'email' && $ctx['contact_id'] === (int) $recusou->id
            && ! str_contains(json_encode($ctx), '@exemplo.test'))
        ->once();
});

it('o registro do SMS enviado guarda o celular mascarado e não guarda o texto', function () {
    $vizinho = $this->seededSupportClientTenant();
    [$os] = optinOs((int) $vizinho->id, true);

    $util = Mockery::mock(RepairUtil::class)->makePartial();
    $util->shouldReceive('sendSms')->once()->andReturn(null);

    optinComSms([(int) $vizinho->id], function () use ($util, $os) {
        $util->sendJobSheetUpdateSmsNotification('Sua OS {job_sheet_no} mudou de status', $os);
    });

    $registro = DB::table('activity_log')
        ->where('subject_type', JobSheet::class)
        ->where('subject_id', $os->id)
        ->where('description', 'is_sent_notification')
        ->latest('id')
        ->first();

    expect($registro)->not->toBeNull();
    $props = json_decode((string) $registro->properties, true);

    expect($props['mobile_number'])->toBe('****1234');
    expect($props)->not->toHaveKey('sms_body');
    expect((string) $registro->properties)->not->toContain('48999991234');
    expect((string) $registro->properties)->not->toContain('mudou de status');
    expect($props['sms_chars'])->toBeGreaterThan(0);
});

it('mascara o celular deixando só os 4 últimos dígitos', function () {
    expect(RepairUtil::mascararCelular('(48) 99999-1234'))->toBe('****1234');
    expect(RepairUtil::mascararCelular('123'))->toBe('***');
    expect(RepairUtil::mascararCelular(''))->toBe('');
});

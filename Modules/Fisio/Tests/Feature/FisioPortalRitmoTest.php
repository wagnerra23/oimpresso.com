<?php

declare(strict_types=1);
// @covers-us US-FISIO-074
// Cobre UC-FPP-68, UC-FPP-69 (Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Ritmo de constância do portal (US-FISIO-074, protótipos PacienteHoje e PacienteProgresso):
 * a semana corrente dia a dia e os dias cumpridos nas últimas 7 semanas, com a meta de sessões
 * por semana. Âncora: ADR 0437 §5 e UC-FPP-20 (o portal nunca recebe série de dor) e Tier 0
 * (só o paciente do link). Hoje = quarta 14/10/2026 → semana de segunda 12 a domingo 18.
 * Tenant 98 contra 99. ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_portal_devices'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-10-14 19:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::pacote([$this->b98]);
    $this->p = F::paciente($this->b98, $this->u98->id, ['sessions_per_week' => 3]);
    $this->prog = F::programa($this->p, [F::exercicio(null, 'Ponte')], $this->u98->id, ['starts_at' => '2026-08-01']);
    $this->item = F::itens($this->prog)[0];
});

afterEach(fn () => Carbon::setTestNow());

it('UC-FPP-68 · ritmo: semana dia a dia e dias cumpridos por semana, só do paciente do link e sem dor', function () {
    F::checkin($this->p, $this->prog, '2026-10-12', [$this->item], 3);   // segunda desta semana: cumprido
    F::checkin($this->p, $this->prog, '2026-10-13', [], 4);              // terça: registrou sem fazer → não conta
    F::checkin($this->p, $this->prog, '2026-10-06', [$this->item], 2);   // semana passada: 2 dias
    F::checkin($this->p, $this->prog, '2026-10-08', [$this->item], 2);
    F::checkin($this->p, $this->prog, '2026-08-25', [$this->item], 2);   // fora da janela de 7 semanas

    // Outro paciente da mesma clínica e paciente da 99 no mesmo dia: não entram no ritmo.
    $outro = F::paciente($this->b98, $this->u98->id);
    F::checkin($outro, F::programa($outro, [F::exercicio(null)], $this->u98->id), '2026-10-14', [1], 2);
    $b99 = (int) $this->seededSupportClientTenant()->id;
    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    F::trocarPacote($b99, true);
    $p99 = F::paciente($b99, $u99->id);
    F::checkin($p99, F::programa($p99, [F::exercicio(null)], $u99->id), '2026-10-14', [1], 2);

    $token = F::portalPronto($this, $this->p);
    $ritmo = F::portalProps($this, $token)['ritmo'];

    expect(array_keys($ritmo))->toEqualCanonicalizing(['meta', 'semana', 'semanas'])
        ->and($ritmo['meta'])->toBe(3)
        ->and(array_column($ritmo['semana'], 'dia'))->toBe(['2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-17', '2026-10-18'])
        ->and(array_column($ritmo['semana'], 'estado'))->toBe(['feito', 'vazio', 'hoje', 'futuro', 'futuro', 'futuro', 'futuro'])
        ->and($ritmo['semanas'])->toHaveCount(7)
        ->and(end($ritmo['semanas']))->toBe(['inicio' => '2026-10-12', 'dias' => 1])
        ->and($ritmo['semanas'][5])->toBe(['inicio' => '2026-10-05', 'dias' => 2])
        ->and(array_sum(array_column($ritmo['semanas'], 'dias')))->toBe(3);

    // Nenhuma dor nem série clínica no ritmo (UC-FPP-20).
    $json = json_encode($ritmo);
    expect($json)->not->toContain('pain')->not->toContain('dor')->not->toContain('red_flags');
});

it('UC-FPP-69 · dia de pausa: o portal não manda o ritmo, só a palavra do profissional', function () {
    $token = F::portalPronto($this, $this->p);
    $this->postJson("/fisio/p/{$token}/checkin", ['done_item_ids' => [], 'pain' => 9, 'effort' => 'adequado'])->assertCreated();

    $props = F::portalProps($this, $token);
    expect($props['modo'])->toBe('pausa')
        ->and($props)->not->toHaveKey('ritmo')
        ->and($props)->not->toHaveKey('hoje');
});

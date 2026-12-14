<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Console\AcessoRevisorCommand;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Acesso do revisor das lojas (Google Play, "Detalhes do login"): `nucleopaciente:acesso-revisor`.
 *
 * Contrato: o link emitido abre o app e vale pelo prazo pedido, não pelos 30 dias padrão; rodar de novo
 * reaproveita o mesmo paciente fictício e derruba o link anterior; empresa sem o pacote do app não recebe
 * acesso; e o link resolve só na empresa pedida (Tier 0 · ADR 0093). Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes', 'fisio_portal_tokens'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->acesso = app(AcessoDoPortal::class);
});

/** @return array{token: string, pin: string} link e PIN impressos pelo comando */
function emitirAcessoRevisor(int $biz, array $opcoes = []): array
{
    $codigo = Artisan::call('nucleopaciente:acesso-revisor', ['business' => $biz] + $opcoes);
    $saida = Artisan::output();
    expect($codigo)->toBe(0, $saida);
    preg_match('#/paciente/([A-Za-z0-9_\-\.]+)#', $saida, $link);
    preg_match('/PIN:\s+(\d{4})/', $saida, $pin);

    return ['token' => $link[1] ?? '', 'pin' => $pin[1] ?? ''];
}

it('o link do revisor abre o app e vale pelo prazo pedido, não pelos 30 dias', function () {
    F::pacote([$this->b98]);

    $r = emitirAcessoRevisor($this->b98, ['--dias' => 1825]);
    $linha = $this->acesso->resolver($r['token']);

    expect($linha)->not->toBeNull()
        ->and((int) $linha->business_id)->toBe($this->b98)
        ->and($linha->expires_at->greaterThan(now()->addDays(1820)))->toBeTrue()
        ->and($this->acesso->conferirPin($linha, $r['pin'])['resultado'])->toBe(AcessoDoPortal::PIN_OK);
});

it('rodar de novo reaproveita o paciente fictício e derruba o link anterior', function () {
    F::pacote([$this->b98]);

    $primeiro = emitirAcessoRevisor($this->b98);
    $segundo = emitirAcessoRevisor($this->b98);

    $pacientes = Paciente::withoutGlobalScopes() // SUPERADMIN: conta na empresa do teste.
        ->where('business_id', $this->b98)
        ->whereHas('contact', fn ($q) => $q->where('name', AcessoRevisorCommand::NOME))
        ->count();

    expect($pacientes)->toBe(1)
        ->and($this->acesso->resolver($primeiro['token']))->toBeNull()
        ->and($this->acesso->resolver($segundo['token']))->not->toBeNull();
});

it('empresa sem o pacote do app não recebe acesso', function () {
    F::pacote([$this->b99]);

    $codigo = Artisan::call('nucleopaciente:acesso-revisor', ['business' => $this->b98]);

    expect($codigo)->toBe(1)
        ->and(Artisan::output())->toContain('não tem o pacote do app');
});

it('Tier 0 — o link do revisor da empresa 98 não abre paciente na 99', function () {
    F::pacote([$this->b98, $this->b99]);

    $r = emitirAcessoRevisor($this->b98);
    $paciente = $this->acesso->paciente($r['token']);

    expect((int) $paciente->business_id)->toBe($this->b98)
        ->and(Paciente::withoutGlobalScopes() // SUPERADMIN: confere que nada nasceu na 99.
            ->where('business_id', $this->b99)
            ->whereHas('contact', fn ($q) => $q->where('name', AcessoRevisorCommand::NOME))
            ->exists())->toBeFalse();
});

it('validade fora de 1 a 3650 dias é recusada', function () {
    F::pacote([$this->b98]);

    expect(Artisan::call('nucleopaciente:acesso-revisor', ['business' => $this->b98, '--dias' => 0]))->toBe(1)
        ->and(Artisan::call('nucleopaciente:acesso-revisor', ['business' => $this->b98, '--dias' => 4000]))->toBe(1);
});

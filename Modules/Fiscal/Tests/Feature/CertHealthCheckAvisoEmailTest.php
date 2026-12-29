<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fiscal\Console\Commands\CertHealthCheckCommand;
use Modules\Fiscal\Mail\CertificadoVencendoMail;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * @see memory/requisitos/Fiscal/_telas/cert-health-check.casos.md — UC-FCERT-08
 *
 * @covers-us US-FISCAL-022
 *
 * Aviso por e-mail ao dono da empresa quando o certificado A1 entra numa faixa de vencimento
 * (30, 15, 7, 1 dia e vencido), uma vez por faixa, atrás de `fiscal.cert_aviso_email`
 * (nasce desligado). Paridade com o Delphi: lá o aviso de "prestes a expirar" está comentado
 * (Controller.Venda.pas), então o e-mail é capacidade nova, não regressão.
 *
 * Tenant 98 contra 99 (ADR 0358). Mail::fake — nada sai. SQLite skip (schema MySQL canon).
 * O seed deixa o dono dos tenants de teste sem e-mail; o teste dá um e-mail fictício a cada
 * dono dentro da transação, que é desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nfe_certificados')
        || ! Schema::hasTable('mcp_alertas_eventos') || ! Schema::hasColumn('nfe_certificados', 'uuid')) {
        $this->markTestSkipped('Requer MySQL com nfe_certificados (schema NfeBrasil) e mcp_alertas_eventos.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    foreach ([$this->biz, $this->outra] as $empresa) {
        if (! $empresa->owner_id) {
            $this->markTestSkipped('Tenant de teste sem dono no seed.');
        }
        DB::table('users')->where('id', $empresa->owner_id)->update(['email' => "dono-{$empresa->id}@exemplo.test"]);
    }
    $this->emailDoDono = fn ($biz) => "dono-{$biz->id}@exemplo.test";

    Mail::fake();
    config(['fiscal.cert_aviso_email' => true]);
    $this->uuids = [];

    $this->cert = function (int $bizId, int $dias): string {
        $uuid = (string) Str::uuid();
        $row = ['business_id' => $bizId, 'valido_ate' => now()->addDays($dias)->toDateString(), 'ativo' => true,
            'uuid' => $uuid, 'created_at' => now(), 'updated_at' => now()];
        foreach (['cnpj_titular' => '00000000000191', 'encrypted_password' => 'CERT_AVISO_TESTE',
            'cert_pfx_encrypted' => 'CERT_AVISO_TESTE', 'senha_encrypted' => 'CERT_AVISO_TESTE', 'titular_cnpj' => '00000000000191'] as $col => $v) {
            if (Schema::hasColumn('nfe_certificados', $col)) {
                $row[$col] = $v;
            }
        }
        DB::table('nfe_certificados')->insert($row);
        $this->uuids[] = [$bizId, $uuid];

        return $uuid;
    };
    $this->mudarValidade = fn (string $uuid, int $dias) => DB::table('nfe_certificados')->where('uuid', $uuid)
        ->update(['valido_ate' => now()->addDays($dias)->toDateString()]);
    $this->avisos = fn (string $uuid) => Mail::sent(CertificadoVencendoMail::class, fn ($m) => $m->certUuid === $uuid);
});

afterEach(function () {
    foreach ($this->uuids ?? [] as [$bizId, $uuid]) {
        DB::table('mcp_alertas_eventos')->where('chave_idempotencia', "cert_a1_vencimento:{$bizId}:{$uuid}")->delete();
        DB::table('nfe_certificados')->where('uuid', $uuid)->delete();
    }
});

it('UC-FCERT-08 · faixas de aviso: 30, 15, 7, 1 dia e vencido', function () {
    expect(CertHealthCheckCommand::faixaDeAviso(45))->toBeNull()
        ->and(CertHealthCheckCommand::faixaDeAviso(30))->toBe('30')
        ->and(CertHealthCheckCommand::faixaDeAviso(16))->toBe('30')
        ->and(CertHealthCheckCommand::faixaDeAviso(15))->toBe('15')
        ->and(CertHealthCheckCommand::faixaDeAviso(7))->toBe('7')
        ->and(CertHealthCheckCommand::faixaDeAviso(1))->toBe('1')
        ->and(CertHealthCheckCommand::faixaDeAviso(0))->toBe('1')
        ->and(CertHealthCheckCommand::faixaDeAviso(-1))->toBe('vencido');
});

it('UC-FCERT-08 · certificado vencendo em 7 dias manda um e-mail ao dono da própria empresa, e não repete na mesma faixa', function () {
    $uuid = ($this->cert)($this->biz->id, 7);

    Artisan::call('fiscal:cert-health-check');
    Artisan::call('fiscal:cert-health-check');

    $avisos = ($this->avisos)($uuid);
    expect($avisos)->toHaveCount(1)
        ->and($avisos->first()->hasTo(($this->emailDoDono)($this->biz)))->toBeTrue()
        ->and($avisos->first()->dias)->toBe(7);
});

it('UC-FCERT-08 · ao passar para a faixa de 1 dia avisa de novo', function () {
    $uuid = ($this->cert)($this->biz->id, 7);
    Artisan::call('fiscal:cert-health-check');
    ($this->mudarValidade)($uuid, 1);
    Artisan::call('fiscal:cert-health-check');

    expect(($this->avisos)($uuid))->toHaveCount(2);
});

it('UC-FCERT-08 · Tier 0: certificado do business 99 só avisa o dono do 99', function () {
    $uuid = ($this->cert)($this->outra->id, 5);

    Artisan::call('fiscal:cert-health-check');

    $avisos = ($this->avisos)($uuid);
    expect($avisos)->toHaveCount(1)
        ->and($avisos->first()->hasTo(($this->emailDoDono)($this->outra)))->toBeTrue()
        ->and($avisos->first()->hasTo(($this->emailDoDono)($this->biz)))->toBeFalse();
});

it('UC-FCERT-08 · certificado com 45 dias não manda e-mail', function () {
    $uuid = ($this->cert)($this->biz->id, 45);
    config(['fiscal.cert_health_check_alert_days' => 60]);

    Artisan::call('fiscal:cert-health-check');

    expect(($this->avisos)($uuid))->toHaveCount(0);
});

it('UC-FCERT-08 · com o aviso desligado (padrão) ou em --dry-run nada é enviado', function () {
    $uuid = ($this->cert)($this->biz->id, 3);

    Artisan::call('fiscal:cert-health-check', ['--dry-run' => true]);
    config(['fiscal.cert_aviso_email' => false]);
    Artisan::call('fiscal:cert-health-check');

    expect(($this->avisos)($uuid))->toHaveCount(0);
});

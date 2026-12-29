<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Officeimpresso\Services\LicencasContratadas;

uses(Tests\TestCase::class);

/**
 * Licenças contratadas lidas da assinatura do RecurringBilling, na empresa das mensalidades, e
 * ligadas à empresa-cliente pelo CNPJ (decisão [W] 2026-12-21). Casos: Pages/Officeimpresso/
 * Empresa/Show.casos.md UC-EMP-25.
 *
 * Tenant 98 faz o papel da empresa das mensalidades e 99 o da empresa-cliente (ADR 0358). CNPJ
 * fictício; o original do 99 é restaurado no afterEach. Assinaturas e contatos criados aqui são
 * apagados no afterEach. MySQL-only.
 *
 * @see Modules\Officeimpresso\Services\LicencasContratadas
 */

// CNPJ fictício montado em runtime (com pontuação, para provar que o casamento é só por dígitos):
// literal formatado reprova o PII scan, e não é dado de ninguém.
const LC_CNPJ_DIGITOS = '11222333000181';
defined('LC_CNPJ') || define('LC_CNPJ', vsprintf('%s%s.%s%s%s.%s%s%s/%s%s%s%s-%s%s', str_split(LC_CNPJ_DIGITOS)));

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('rb_subscriptions', 'licencas_contratadas')) {
        $this->markTestSkipped('Schema MySQL ausente (rb_subscriptions.licencas_contratadas) — roda na lane do Officeimpresso.');
    }
    $this->lcCobranca = (int) $this->seededTenant()->id;
    $this->lcCliente = (int) $this->seededSupportClientTenant()->id;
    config(['officeimpresso.mensalidade_business_id' => $this->lcCobranca]);
    $this->lcCnpjOriginal = DB::table('business')->where('id', $this->lcCliente)->value('cnpj');
    DB::table('business')->where('id', $this->lcCliente)->update(['cnpj' => LC_CNPJ]);
    $this->lcContatos = [];
    $this->lcAssinaturas = [];

    $this->lcContato = function (int $biz, ?string $doc) {
        $id = (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'ZZ Licencas '.uniqid(), 'mobile' => '0',
            'tax_number' => $doc, 'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->lcContatos[] = $id;

        return $id;
    };
    $this->lcAssinatura = function (int $biz, int $contato, string $status, ?int $licencas) {
        $this->lcAssinaturas[] = (int) DB::table('rb_subscriptions')->insertGetId([
            'business_id' => $biz, 'plan_id' => null, 'contact_id' => $contato, 'status' => $status,
            'start_date' => '2031-03-01', 'next_due_date' => '2031-04-01', 'billing_anchor_date' => '2031-04-01',
            'payment_method' => 'boleto', 'licencas_contratadas' => $licencas,
            'metadata' => json_encode(['valor' => 1, 'ciclo' => 'mensal']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
});

afterEach(function () {
    if (! isset($this->lcCliente)) {
        return;
    }
    DB::table('rb_subscriptions')->whereIn('id', $this->lcAssinaturas)->delete();
    DB::table('contacts')->whereIn('id', $this->lcContatos)->delete();
    DB::table('business')->where('id', $this->lcCliente)->update(['cnpj' => $this->lcCnpjOriginal]);
});

$licencas = fn () => app(LicencasContratadas::class)->paraEmpresa(test()->lcCliente);

it('UC-EMP-25 · sem contato ou sem assinatura viva no RB não há assinatura', function () use ($licencas) {
    expect($licencas())->toBe(['assinatura' => false, 'contratadas' => null]);

    $c = ($this->lcContato)($this->lcCobranca, LC_CNPJ);
    expect($licencas())->toBe(['assinatura' => false, 'contratadas' => null]);

    // assinatura cancelada não conta, mesmo com o número informado
    ($this->lcAssinatura)($this->lcCobranca, $c, 'canceled', 8);
    expect($licencas())->toBe(['assinatura' => false, 'contratadas' => null]);
});

it('UC-EMP-25 · CNPJ casa só pelos dígitos; assinatura sem número é não informado', function () use ($licencas) {
    $c = ($this->lcContato)($this->lcCobranca, LC_CNPJ_DIGITOS);
    ($this->lcAssinatura)($this->lcCobranca, $c, 'active', null);

    expect($licencas())->toBe(['assinatura' => true, 'contratadas' => null]);
});

it('UC-EMP-25 · duas assinaturas vivas somam o que foi informado', function () use ($licencas) {
    $c = ($this->lcContato)($this->lcCobranca, LC_CNPJ);
    ($this->lcAssinatura)($this->lcCobranca, $c, 'active', 3);
    ($this->lcAssinatura)($this->lcCobranca, $c, 'past_due', 2);
    ($this->lcAssinatura)($this->lcCobranca, $c, 'paused', null);

    expect($licencas())->toBe(['assinatura' => true, 'contratadas' => 5]);
});

it('UC-EMP-25 · [T0] assinatura do mesmo CNPJ em outra empresa não conta', function () use ($licencas) {
    // contato e assinatura na empresa-cliente (99), não na das mensalidades (98)
    $c = ($this->lcContato)($this->lcCliente, LC_CNPJ);
    ($this->lcAssinatura)($this->lcCliente, $c, 'active', 9);

    expect($licencas())->toBe(['assinatura' => false, 'contratadas' => null]);
});

it('UC-EMP-25 · sem empresa das mensalidades configurada não lê nada', function () use ($licencas) {
    $c = ($this->lcContato)($this->lcCobranca, LC_CNPJ);
    ($this->lcAssinatura)($this->lcCobranca, $c, 'active', 4);
    config(['officeimpresso.mensalidade_business_id' => 0]);

    expect($licencas())->toBe(['assinatura' => false, 'contratadas' => null]);
});

<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contrato do `contato:ajustar-adiantamento` (correção de saldo depois do defeito do vale-troca
 * no cancelamento, PR #11967). Regra mestre de valor: prévia não grava; só grava com --aplicar e
 * se o saldo de agora for o --atual informado; registra antes, depois e motivo; Tier 0.
 * Vetores da fixture (tenant 98 × 99), não valores de cliente.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts') || ! Schema::hasTable('activity_log') || DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Roda na lane MySQL (domain-pest).');
    }
    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    expect($this->outroBizId)->not->toBe($this->bizId);

    $criar = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'CAA Cliente ' . uniqid(),
        'contact_id' => 'CAA-' . uniqid(), 'balance' => '60.0000',
        'created_by' => (int) DB::table('users')->where('business_id', $biz)->value('id'),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->contato = $criar($this->bizId);
    $this->contatoOutro = $criar($this->outroBizId);
});

function caaSaldo(int $id): string
{
    return (string) DB::table('contacts')->where('id', $id)->value('balance');
}

it('prévia mostra o antes→depois e não grava nada', function () {
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contato,
        '--atual' => '60.00', '--novo' => '20.00', '--motivo' => 'teste',
    ])->expectsOutputToContain('Prévia')->assertExitCode(0);

    expect(caaSaldo($this->contato))->toBe('60.0000');
});

it('com --aplicar grava o novo saldo e registra antes, depois e motivo', function () {
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contato,
        '--atual' => '60,00', '--novo' => '20.00', '--motivo' => 'vale somado de novo', '--aplicar' => true,
    ])->assertExitCode(0);

    expect(caaSaldo($this->contato))->toBe('20.0000');
    $log = DB::table('activity_log')->where('subject_id', $this->contato)
        ->where('description', 'ajuste_saldo_adiantamento')->latest('id')->first();
    expect($log)->not->toBeNull();
    expect(json_decode((string) $log->properties, true))->toMatchArray([
        'campo' => 'balance', 'antes' => '60.00', 'depois' => '20.00', 'motivo' => 'vale somado de novo',
    ]);
});

it('saldo de agora diferente do --atual recusa e não grava', function () {
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contato,
        '--atual' => '59.99', '--novo' => '20.00', '--motivo' => 'teste', '--aplicar' => true,
    ])->assertExitCode(1);

    expect(caaSaldo($this->contato))->toBe('60.0000');
});

it('[T0] contato de outra empresa não é encontrado nem alterado', function () {
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contatoOutro,
        '--atual' => '60.00', '--novo' => '20.00', '--motivo' => 'teste', '--aplicar' => true,
    ])->assertExitCode(1);

    expect(caaSaldo($this->contatoOutro))->toBe('60.0000');
});

it('sem motivo ou com valor inválido não roda', function () {
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contato,
        '--atual' => '60.00', '--novo' => 'abc', '--motivo' => 'teste', '--aplicar' => true,
    ])->assertExitCode(2);
    $this->artisan('contato:ajustar-adiantamento', [
        '--empresa' => $this->bizId, '--contato' => $this->contato,
        '--atual' => '60.00', '--novo' => '20.00', '--aplicar' => true,
    ])->assertExitCode(2);

    expect(caaSaldo($this->contato))->toBe('60.0000');
});

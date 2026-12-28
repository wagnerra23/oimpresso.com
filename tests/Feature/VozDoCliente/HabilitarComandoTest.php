<?php

declare(strict_types=1);
// @covers-us US-VOZDOCLIENTE-004

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comando `vozdocliente:habilitar` — grava o mesmo dado que a UI do superadmin grava (chave
 * `vozdocliente_module` no `package_details` da assinatura ativa + propriedade de versão em
 * `system`). Cobre: grava, idempotência (2ª execução não muda nada), `--dry-run` não grava,
 * `--desabilitar` remove só a chave, e sem assinatura ativa falha sem gravar.
 *
 * Tenant de teste 98 (ADR 0358); a assinatura do teste é criada e desfeita na transação.
 * Achado 1.4 da auditoria do VozDoCliente (2026-12-22): o comando não tinha teste.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    expect(Schema::hasTable('subscriptions'))->toBeTrue()->and(Schema::hasTable('system'))->toBeTrue();

    $this->business = $this->seededTenant();
    $bizId = (int) $this->business->id;

    // `package_id` não tem FK; o que o comando lê é o `package_details`.
    $pacote = DB::table('packages')->value('id') ?? 1;

    // Só a assinatura do teste vale para o tenant 98, dentro da transação.
    DB::table('subscriptions')->where('business_id', $bizId)->delete();
    DB::table('system')->where('key', 'vozdocliente_version')->delete();

    $this->assinatura = DB::table('subscriptions')->insertGetId([
        'business_id'     => $bizId,
        'package_id'      => $pacote,
        'start_date'      => now()->subDay()->toDateString(),
        'end_date'        => now()->addYear()->toDateString(),
        'package_price'   => 0,
        'package_details' => json_encode(['name' => 'Pacote do teste', 'outro_module' => 1]),
        'created_id'      => DB::table('users')->where('business_id', $bizId)->value('id'),
        'status'          => 'approved',
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
});

function habilitarDetalhes(int $assinatura): array
{
    return json_decode((string) DB::table('subscriptions')->where('id', $assinatura)->value('package_details'), true) ?: [];
}

test('habilita: grava a chave no pacote e a versão em system; 2ª execução não muda nada', function () {
    $bizId = (int) $this->business->id;

    $this->artisan('vozdocliente:habilitar', ['business' => $bizId])->assertSuccessful();

    $detalhes = habilitarDetalhes($this->assinatura);
    expect($detalhes['vozdocliente_module'] ?? null)->toBe(1)
        ->and($detalhes['outro_module'] ?? null)->toBe(1) // o resto do pacote fica intacto
        ->and(DB::table('system')->where('key', 'vozdocliente_version')->value('value'))->toBe('0.1.0');

    // Idempotente: a 2ª execução reconhece o estado e não grava de novo.
    $antes = DB::table('subscriptions')->where('id', $this->assinatura)->value('updated_at');
    $this->artisan('vozdocliente:habilitar', ['business' => $bizId])
        ->expectsOutputToContain('Nada a fazer')
        ->assertSuccessful();
    expect(habilitarDetalhes($this->assinatura))->toBe($detalhes)
        ->and(DB::table('subscriptions')->where('id', $this->assinatura)->value('updated_at'))->toBe($antes)
        ->and(DB::table('system')->where('key', 'vozdocliente_version')->count())->toBe(1);
});

test('--dry-run mostra o antes→depois e não grava nada', function () {
    $this->artisan('vozdocliente:habilitar', ['business' => (int) $this->business->id, '--dry-run' => true])
        ->expectsOutputToContain('NADA foi gravado')
        ->assertSuccessful();

    expect(habilitarDetalhes($this->assinatura))->not->toHaveKey('vozdocliente_module')
        ->and(DB::table('system')->where('key', 'vozdocliente_version')->exists())->toBeFalse();
});

test('--desabilitar remove só a chave do pacote e mantém a versão do sistema', function () {
    $bizId = (int) $this->business->id;
    $this->artisan('vozdocliente:habilitar', ['business' => $bizId])->assertSuccessful();
    expect(habilitarDetalhes($this->assinatura))->toHaveKey('vozdocliente_module');

    $this->artisan('vozdocliente:habilitar', ['business' => $bizId, '--desabilitar' => true])->assertSuccessful();

    $detalhes = habilitarDetalhes($this->assinatura);
    expect($detalhes)->not->toHaveKey('vozdocliente_module')
        ->and($detalhes['outro_module'] ?? null)->toBe(1)
        ->and(DB::table('system')->where('key', 'vozdocliente_version')->value('value'))->toBe('0.1.0');

    // Desabilitar de novo é idempotente.
    $this->artisan('vozdocliente:habilitar', ['business' => $bizId, '--desabilitar' => true])
        ->expectsOutputToContain('Nada a fazer')
        ->assertSuccessful();
});

test('sem assinatura ativa ou com business inválido falha e não grava', function () {
    DB::table('subscriptions')->where('id', $this->assinatura)->update(['status' => 'waiting']);

    $this->artisan('vozdocliente:habilitar', ['business' => (int) $this->business->id])->assertFailed();
    expect(habilitarDetalhes($this->assinatura))->not->toHaveKey('vozdocliente_module')
        ->and(DB::table('system')->where('key', 'vozdocliente_version')->exists())->toBeFalse();

    $this->artisan('vozdocliente:habilitar', ['business' => 0])->assertFailed();
});

<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Services\BancoHorasService;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Agendamento do vencimento do banco de horas — `ponto:banco-horas-vencer`
 * (CLT Art. 59 §2º/§5º; decisão [W] 2026-12-22: "Agendar, após dry-run").
 *
 * A regra do vencimento (FIFO, prazo por empresa, autor) já é provada em
 * BancoHorasVencimentoContratoTest. Aqui o que o comando acrescenta: uma empresa por vez
 * (o 99 não é tocado quando se pede o 98), o --dry-run não grava, rodar de novo não expira
 * duas vezes, e o cron só roda com a chave ligada.
 *
 * Tier 0: tenant fictício 98 contra o 99 (ADR 0358), dentro de uma transação revertida.
 */

const BHVA_BIZ = 98;

function bhvaColaboradorComCreditoVencido(int $bizId): int
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'BHVA teste', 'username' => 'bhva_' . uniqid(), 'password' => 'x',
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $colab = (int) DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => $bizId, 'user_id' => $userId, 'matricula' => 'BHVA-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // 120 min de 8 meses atrás (fora do prazo padrão de 6) e 60 de um mês atrás.
    app(BancoHorasService::class)->movimentar($colab, $bizId, 120, BancoHorasMovimento::TIPO_CREDITO, $userId, now()->subMonths(8));
    app(BancoHorasService::class)->movimentar($colab, $bizId, 60, BancoHorasMovimento::TIPO_CREDITO, $userId, now()->subMonth());

    return $colab;
}

function bhvaExpiracoes(int $colab): int
{
    return (int) DB::table('ponto_banco_horas_movimentos')
        ->where('colaborador_config_id', $colab)
        ->where('tipo', BancoHorasMovimento::TIPO_EXPIRACAO)
        ->count();
}

function bhvaSaldo(int $colab): int
{
    return (int) DB::table('ponto_banco_horas_saldo')->where('colaborador_config_id', $colab)->value('saldo_minutos');
}

function bhvaEvento(): ?\Illuminate\Console\Scheduling\Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'ponto:banco-horas-vencer'));
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_banco_horas_movimentos') || ! DB::table('business')->where('id', BHVA_BIZ)->exists()) {
        $this->markTestSkipped('Schema do Ponto ou tenant fictício 98 ausente nesta lane.');
    }
    DB::beginTransaction();
    // O caso mede o prazo padrão: apaga os ajustes do 98 só dentro desta transação.
    DB::table('ponto_configuracoes')->where('business_id', BHVA_BIZ)->delete();
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('UC-BHVA-01 · --dry-run mostra o que venceria e não grava nada', function () {
    $colab = bhvaColaboradorComCreditoVencido(BHVA_BIZ);

    $this->artisan('ponto:banco-horas-vencer', ['--business' => BHVA_BIZ, '--dry-run' => true])
        ->expectsOutputToContain('DRY-RUN')
        ->assertSuccessful();

    expect(bhvaExpiracoes($colab))->toBe(0);
    expect(bhvaSaldo($colab))->toBe(180);
    // A transação do teste segue aberta: o comando desfaz só a dele.
    expect(DB::transactionLevel())->toBeGreaterThan(0);
});

it('UC-BHVA-02 · roda só a empresa pedida: o 98 vence, o 99 não é tocado [T0]', function () {
    $bizAlheio = $this->garantirBizAlheio();
    DB::table('ponto_configuracoes')->where('business_id', $bizAlheio)->delete();
    $nosso = bhvaColaboradorComCreditoVencido(BHVA_BIZ);
    $alheio = bhvaColaboradorComCreditoVencido($bizAlheio);

    $this->artisan('ponto:banco-horas-vencer', ['--business' => BHVA_BIZ])->assertSuccessful();

    expect(bhvaExpiracoes($nosso))->toBe(1);
    expect(bhvaSaldo($nosso))->toBe(60);
    expect(bhvaExpiracoes($alheio))->toBe(0);
    expect(bhvaSaldo($alheio))->toBe(180);
});

it('UC-BHVA-03 · rodar duas vezes não expira duas vezes', function () {
    $colab = bhvaColaboradorComCreditoVencido(BHVA_BIZ);

    $this->artisan('ponto:banco-horas-vencer', ['--business' => BHVA_BIZ])->assertSuccessful();
    $this->artisan('ponto:banco-horas-vencer', ['--business' => BHVA_BIZ])->assertSuccessful();

    expect(bhvaExpiracoes($colab))->toBe(1);
    expect(bhvaSaldo($colab))->toBe(60);
});

it('UC-BHVA-04 · o cron roda 03:15 BRT só em produção e só com a chave ligada', function () {
    $evento = bhvaEvento();
    expect($evento)->not->toBeNull('ponto:banco-horas-vencer tem de estar agendado no Kernel.');
    expect($evento->expression)->toBe('15 3 * * *');
    expect($evento->timezone)->toBe('America/Sao_Paulo');
    expect($evento->environments)->toBe(['live']);

    config(['pontowr2.banco_horas.expiracao_automatica' => false]);
    expect($evento->filtersPass(app()))->toBeFalse();

    config(['pontowr2.banco_horas.expiracao_automatica' => true]);
    expect($evento->filtersPass(app()))->toBeTrue();
});

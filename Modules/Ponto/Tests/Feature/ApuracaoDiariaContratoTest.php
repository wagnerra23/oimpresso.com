<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Jobs\ReapurarDiaJob;
use Modules\Ponto\Services\ApuracaoAutomaticaService;
use Modules\Ponto\Services\MarcacaoService;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Apuração diária automática (auditoria Ponto 2026-12-22, eixo 4, P1-A).
 *
 * Contrato, da auditoria e da regra de valor do proibicoes.md, não do código:
 *   - todo dia de colaborador que controla ponto ganha apuração, sem depender de
 *     intercorrência aprovada; rodar de novo dá o mesmo resultado (idempotente);
 *   - --dry-run mostra o impacto e NÃO grava;
 *   - competência fechada (ADR 0413) e dia FECHADO/AJUSTADO/CONSOLIDADO não são tocados;
 *   - marcação e importação AFD reapuram o dia, só com a chave ligada, com o business
 *     explícito no Job (ADR 0093), e a importação reapura uma vez por (colaborador, dia).
 *
 * @covers-us US-PONTO-003
 *
 * Tier 0 (ADR 0358): tenant fictício 98 contra o 99. NUNCA biz=4, nunca biz=1.
 * Transação revertida por caso (`ponto_marcacoes` é append-only). Datas em 2099.
 */

const APD_BIZ = 98;
const APD_BIZ_ALHEIO = 99; // = PontoTestCase::BIZ_ALHEIO_FICTICIO

/** @return array{0:int,1:int} [user_id, colaborador_id] */
function apdColaborador(int $biz): array
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'APD teste', 'username' => 'apd_' . uniqid(), 'password' => 'x',
        'business_id' => $biz, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $colab = DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => $biz, 'user_id' => $userId, 'matricula' => 'APD-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [(int) $userId, (int) $colab];
}

function apdMarcar(int $biz, int $colab, int $userId, string $momento, string $origem = Marcacao::ORIGEM_MANUAL, array $extra = []): Marcacao
{
    return app(MarcacaoService::class)->registrar(array_merge([
        'business_id' => $biz, 'colaborador_config_id' => $colab, 'rep_id' => null,
        'momento' => $momento, 'origem' => $origem, 'tipo' => Marcacao::TIPO_ENTRADA,
        'usuario_criador_id' => $userId,
    ], $extra));
}

function apdLinhas(int $colab, string $data)
{
    return DB::table('ponto_apuracao_dia')->where('colaborador_config_id', $colab)->whereDate('data', $data)->get();
}

function apdRodar(string $data, array $extra = []): array
{
    $code = Artisan::call('ponto:apurar-dia', array_merge(['--data' => $data, '--business' => APD_BIZ], $extra));

    return [$code, Artisan::output()];
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Triggers + FK exigem MySQL (ADR 0358).');
    }
    foreach (['ponto_apuracao_dia', 'ponto_marcacoes', 'ponto_competencias', 'ponto_colaborador_config'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente.");
        }
    }
    if (! DB::table('business')->where('id', APD_BIZ)->exists()) {
        $this->markTestSkipped('Tenant fictício 98 não semeado.');
    }
    DB::beginTransaction();
    config()->set('pontowr2.apuracao.automatica', false);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('UC-APD-01 · --dry-run mostra o dia que seria apurado e não grava nada', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    apdMarcar(APD_BIZ, $c, $u, '2099-01-05 08:00:00');

    [$code, $saida] = apdRodar('2099-01-05', ['--dry-run' => true]);

    expect($code)->toBe(0)
        ->and($saida)->toContain('DRY-RUN')
        ->and($saida)->toContain('Antes → depois')
        ->and(apdLinhas($c, '2099-01-05'))->toHaveCount(0);
});

it('UC-APD-02 · apura o dia sem intercorrência, e rodar de novo dá o mesmo resultado', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    apdMarcar(APD_BIZ, $c, $u, '2099-01-05 08:00:00');
    apdMarcar(APD_BIZ, $c, $u, '2099-01-05 17:00:00', Marcacao::ORIGEM_MANUAL, ['tipo' => Marcacao::TIPO_SAIDA]);

    [$code] = apdRodar('2099-01-05');
    $primeira = apdLinhas($c, '2099-01-05');
    [$code2] = apdRodar('2099-01-05');
    $segunda = apdLinhas($c, '2099-01-05');

    expect($code)->toBe(0)->and($code2)->toBe(0)
        ->and($primeira)->toHaveCount(1)
        ->and($segunda)->toHaveCount(1)
        ->and((int) $primeira[0]->business_id)->toBe(APD_BIZ)
        ->and($primeira[0]->estado)->not->toBe('PENDENTE');

    foreach (['realizada_trabalhada_minutos', 'he_diurna_minutos', 'falta_minutos', 'banco_horas_credito_minutos', 'banco_horas_debito_minutos', 'estado'] as $campo) {
        expect($segunda[0]->{$campo})->toBe($primeira[0]->{$campo});
    }
});

it('UC-APD-03 · competência fechada não é reapurada', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    DB::table('ponto_competencias')->insert([
        'business_id' => APD_BIZ, 'competencia' => '2099-02-01', 'fechada_por' => $u,
        'fechada_em' => now(), 'bloqueios_aceitos' => json_encode([]), 'created_at' => now(),
    ]);

    [$code, $saida] = apdRodar('2099-02-03');

    expect($code)->toBe(0)
        ->and($saida)->toContain('competencia_fechada=1')
        ->and(apdLinhas($c, '2099-02-03'))->toHaveCount(0);
});

it('UC-APD-04 · dia FECHADO não é sobrescrito pela máquina', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    apdRodar('2099-01-06');
    DB::table('ponto_apuracao_dia')->where('colaborador_config_id', $c)->whereDate('data', '2099-01-06')
        ->update(['estado' => 'FECHADO', 'falta_minutos' => 77]);

    [, $saida] = apdRodar('2099-01-06');
    $linha = apdLinhas($c, '2099-01-06')->first();

    expect($saida)->toContain('dia_fechado=1')
        ->and($linha->estado)->toBe('FECHADO')
        ->and((int) $linha->falta_minutos)->toBe(77);
});

it('UC-APD-05 · Tier 0: apurar a empresa 98 não cria apuração para colaborador da 99', function () {
    $this->garantirBizAlheio();
    [, $c98] = apdColaborador(APD_BIZ);
    [, $c99] = apdColaborador(APD_BIZ_ALHEIO);

    apdRodar('2099-01-07');

    expect(apdLinhas($c98, '2099-01-07'))->toHaveCount(1)
        ->and(apdLinhas($c99, '2099-01-07'))->toHaveCount(0);
});

it('UC-APD-06 · com a chave desligada a marcação não dispara reapuração', function () {
    Bus::fake([ReapurarDiaJob::class]);
    [$u, $c] = apdColaborador(APD_BIZ);

    apdMarcar(APD_BIZ, $c, $u, '2099-01-08 08:00:00');

    Bus::assertNotDispatched(ReapurarDiaJob::class);
});

it('UC-APD-07 · com a chave ligada a marcação reapura o dia dela, com o business no Job', function () {
    Bus::fake([ReapurarDiaJob::class]);
    config()->set('pontowr2.apuracao.automatica', true);
    [$u, $c] = apdColaborador(APD_BIZ);

    apdMarcar(APD_BIZ, $c, $u, '2099-01-08 08:00:00');

    Bus::assertDispatched(ReapurarDiaJob::class, fn ($j) => $j->businessId === APD_BIZ
        && $j->colaboradorId === $c && $j->data === '2099-01-08');
});

it('UC-APD-08 · a anulação reapura o dia da marcação ANULADA, não o de hoje', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    $original = apdMarcar(APD_BIZ, $c, $u, '2099-01-09 08:00:00');

    Bus::fake([ReapurarDiaJob::class]);
    config()->set('pontowr2.apuracao.automatica', true);
    app(MarcacaoService::class)->anular($original, $u, 'APD teste de anulação');

    Bus::assertDispatched(ReapurarDiaJob::class, fn ($j) => $j->colaboradorId === $c && $j->data === '2099-01-09');
});

it('UC-APD-09 · importação AFD reapura uma vez por (colaborador, dia), não uma por marcação', function () {
    [$u, $c] = apdColaborador(APD_BIZ);
    Bus::fake([ReapurarDiaJob::class]);
    config()->set('pontowr2.apuracao.automatica', true);

    $imp = 990000 + random_int(1, 9999);
    foreach (['2099-01-10 08:00:00', '2099-01-10 12:00:00', '2099-01-11 08:00:00'] as $m) {
        apdMarcar(APD_BIZ, $c, $u, $m, Marcacao::ORIGEM_AFD, ['dispositivo_id' => 'afd:' . $imp]);
    }
    Bus::assertNotDispatched(ReapurarDiaJob::class); // AFD não dispara marcação a marcação

    $n = app(ApuracaoAutomaticaService::class)->depoisDaImportacao(APD_BIZ, $imp);

    expect($n)->toBe(2);
    Bus::assertDispatchedTimes(ReapurarDiaJob::class, 2);
});

it('UC-APD-10 · o cron diário existe, só em live e só com a chave ligada', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command ?? '', 'ponto:apurar-dia'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('30 2 * * *')
        ->and($evento->timezone)->toBe('America/Sao_Paulo')
        ->and($evento->environments)->toBe(['live']);

    config()->set('pontowr2.apuracao.automatica', false);
    expect($evento->filtersPass(app()))->toBeFalse();
    config()->set('pontowr2.apuracao.automatica', true);
    expect($evento->filtersPass(app()))->toBeTrue();
});

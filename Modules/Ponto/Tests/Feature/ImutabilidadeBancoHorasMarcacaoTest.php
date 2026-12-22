<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\MarcacaoService;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Imutabilidade do ledger do banco de horas e da marcação — defesa dupla (model + trigger).
 *
 * A regra vem da lei, não do código:
 *  - banco de horas: o extrato é prova em reclamatória (CLT Art. 59 §5º, US-PONTO-011);
 *    corrigir é acrescentar movimento AJUSTE, nunca editar nem apagar;
 *  - marcação: append-only (Portaria MTP 671/2021); corrigir é Marcacao::anular().
 *
 * Cada defesa é provada SOZINHA: o caso do model exige RuntimeException que NÃO seja
 * QueryException (senão o trigger mascara a falta do guard — medido no
 * CompetenciaAppendOnlyTest em 2026-09-25); o caso do trigger usa DB::table, que não passa
 * pelo model.
 *
 * @covers-us US-PONTO-011
 *
 * Tier 0 (ADR 0358): tenant fictício 98. NUNCA biz=4, nunca biz=1. Cada caso roda numa
 * transação REVERTIDA: as tabelas recusam DELETE por construção.
 */

const IMU_BIZ = 98;

function imuPrecondicoes(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('Triggers + FK exigem MySQL (ADR 0358).');
    }
    foreach (['ponto_banco_horas_movimentos', 'ponto_marcacoes', 'ponto_colaborador_config'] as $t) {
        if (! Schema::hasTable($t)) {
            test()->markTestSkipped("Tabela {$t} ausente — migrations do Ponto não rodaram.");
        }
    }
    if (! DB::table('business')->where('id', IMU_BIZ)->exists()) {
        test()->markTestSkipped('Tenant fictício 98 ausente — seed do pest-mysql-setup não rodou.');
    }
}

/** @return array{0:int,1:int} [user_id, colaborador_config_id] */
function imuColaborador(): array
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'IMU teste', 'username' => 'imu_' . uniqid(), 'password' => 'x',
        'business_id' => IMU_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $colab = DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => IMU_BIZ, 'user_id' => $userId, 'matricula' => 'IMU-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [(int) $userId, (int) $colab];
}

function imuMovimento(): string
{
    [$userId, $colab] = imuColaborador();
    $id = (string) Str::uuid();
    DB::table('ponto_banco_horas_movimentos')->insert([
        'id' => $id, 'business_id' => IMU_BIZ, 'colaborador_config_id' => $colab,
        'data_referencia' => '2099-01-02', 'tipo' => BancoHorasMovimento::TIPO_CREDITO,
        'minutos' => 30, 'multiplicador' => 1.00, 'saldo_posterior_minutos' => 30,
        'observacao' => 'IMU', 'usuario_id' => $userId, 'created_at' => now(),
    ]);

    return $id;
}

function imuModelBarra(callable $acao): void
{
    try {
        $acao();
    } catch (QueryException $e) {
        test()->fail('Quem barrou foi o banco (trigger), não o model: ' . $e->getMessage());
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain('append-only');

        return;
    }
    test()->fail('Nenhuma exceção: o registro append-only foi alterado.');
}

function imuTriggerBarra(callable $acao): void
{
    try {
        $acao();
    } catch (QueryException $e) {
        expect($e->getMessage())->toContain('append-only');

        return;
    }
    test()->fail('O banco aceitou a escrita: falta o trigger de imutabilidade.');
}

beforeEach(function () {
    imuPrecondicoes();
    DB::beginTransaction();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('trigger recusa UPDATE direto no movimento de banco de horas', function () {
    $id = imuMovimento();

    imuTriggerBarra(fn () => DB::table('ponto_banco_horas_movimentos')
        ->where('id', $id)->update(['minutos' => 999]));

    expect((int) DB::table('ponto_banco_horas_movimentos')->where('id', $id)->value('minutos'))->toBe(30);
});

it('trigger recusa DELETE direto no movimento de banco de horas', function () {
    $id = imuMovimento();

    imuTriggerBarra(fn () => DB::table('ponto_banco_horas_movimentos')->where('id', $id)->delete());

    expect(DB::table('ponto_banco_horas_movimentos')->where('id', $id)->exists())->toBeTrue();
});

it('model recusa save() de movimento existente sem chegar ao banco', function () {
    $id = imuMovimento();
    $mov = BancoHorasMovimento::withoutGlobalScopes()->findOrFail($id); // teste: tenant fixo 98

    imuModelBarra(function () use ($mov) {
        $mov->minutos = 999;
        $mov->save();
    });
});

it('model recusa save() de marcação existente sem chegar ao banco', function () {
    [$userId, $colab] = imuColaborador();
    $m = app(MarcacaoService::class)->registrar([
        'business_id' => IMU_BIZ, 'colaborador_config_id' => $colab, 'rep_id' => null,
        'origem' => Marcacao::ORIGEM_MANUAL, 'tipo' => Marcacao::TIPO_ENTRADA,
        'usuario_criador_id' => $userId,
    ]);
    $existente = Marcacao::withoutGlobalScopes()->findOrFail($m->id); // teste: tenant fixo 98

    imuModelBarra(function () use ($existente) {
        $existente->tipo = Marcacao::TIPO_SAIDA;
        $existente->save();
    });

    expect(DB::table('ponto_marcacoes')->where('id', $m->id)->value('tipo'))->toBe(Marcacao::TIPO_ENTRADA);
});

it('marcação nova continua gravando (o guard só pega registro existente)', function () {
    [$userId, $colab] = imuColaborador();
    $m = app(MarcacaoService::class)->registrar([
        'business_id' => IMU_BIZ, 'colaborador_config_id' => $colab, 'rep_id' => null,
        'origem' => Marcacao::ORIGEM_MANUAL, 'tipo' => Marcacao::TIPO_ENTRADA,
        'usuario_criador_id' => $userId,
    ]);

    expect(DB::table('ponto_marcacoes')->where('id', $m->id)->exists())->toBeTrue();
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Services\BancoHorasService;
use Modules\Ponto\Services\ParametrosDaEmpresa;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Vencimento do banco de horas — CLT Art. 59 §2º e §5º: crédito não compensado no prazo sai do
 * saldo e vai para a folha, nas empresas que ligaram `banco_horas.vence_no_prazo`.
 *
 * O caminho principal já é provado pelo UC-APUR-33 (`ApuracaoJornadaContratoTest`): desligado não
 * vence, o vencido é o crédito antigo menos o que foi usado, e rodar de novo não vence em dobro.
 * Aqui ficam os 2 casos que ele não cobre: o crédito dentro do prazo não vence, e o prazo é o de
 * cada empresa (98 com 12 meses contra o 99 no padrão de 6).
 *
 * O serviço varre os saldos de TODAS as empresas. Por isso cada caso confere só os movimentos dos
 * colaboradores que ele criou e roda dentro de uma transação revertida: nada do que a varredura
 * grava (aqui ou no banco persistente do CT 100) fica.
 *
 * Tier 0: tenant fictício 98 contra o 99 (ADR 0358). Nunca biz=1 nem biz=4.
 *
 * @see \Modules\Ponto\Services\BancoHorasService::expirarSaldosAntigos
 */

const BHV_BIZ = 98;

function bhvColaborador(int $bizId = BHV_BIZ): int
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'BHV teste', 'username' => 'bhv_' . uniqid(), 'password' => 'x',
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => $bizId, 'user_id' => $userId, 'matricula' => 'BHV-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function bhvMovimentar(int $colab, int $minutos, string $tipo, string $dataRef, int $bizId = BHV_BIZ): void
{
    $usuario = (int) DB::table('ponto_colaborador_config')->where('id', $colab)->value('user_id');
    app(BancoHorasService::class)->movimentar(
        $colab, $bizId, $minutos, $tipo, $usuario, \Carbon\Carbon::parse($dataRef)
    );
}

/** Movimentos de expiração do colaborador, na ordem em que foram gravados. */
function bhvExpiracoes(int $colab): \Illuminate\Support\Collection
{
    return DB::table('ponto_banco_horas_movimentos')
        ->where('colaborador_config_id', $colab)
        ->where('tipo', BancoHorasMovimento::TIPO_EXPIRACAO)
        ->orderBy('id')
        ->get();
}

function bhvSaldo(int $colab): int
{
    return (int) DB::table('ponto_banco_horas_saldo')->where('colaborador_config_id', $colab)->value('saldo_minutos');
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_banco_horas_movimentos') || ! DB::table('business')->where('id', BHV_BIZ)->exists()) {
        $this->markTestSkipped('Schema do Ponto ou tenant fictício 98 ausente nesta lane.');
    }
    DB::beginTransaction();
    // Os ajustes do 98 são apagados e a regra é ligada só dentro desta transação.
    DB::table('ponto_configuracoes')->where('business_id', BHV_BIZ)->delete();
    app(ParametrosDaEmpresa::class)->salvar(BHV_BIZ, ['banco_horas.vence_no_prazo' => true], null);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('crédito dentro do prazo não vence; o de fora do prazo, na mesma rodada, vence', function () {
    $dentro = bhvColaborador();
    $fora = bhvColaborador();
    bhvMovimentar($dentro, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(5)->toDateString());
    bhvMovimentar($fora, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();

    // 5 meses: dentro dos 6 do padrão.
    expect(bhvExpiracoes($dentro))->toHaveCount(0);
    expect(bhvSaldo($dentro))->toBe(120);
    // Controle: a rodada aconteceu e venceu quem passou do prazo.
    $exp = bhvExpiracoes($fora);
    expect($exp)->toHaveCount(1);
    expect((int) $exp[0]->minutos)->toBe(-120);
    expect(bhvSaldo($fora))->toBe(0);
});

it('Art. 59 §5º: o prazo ajustado pela empresa vale só para ela (98 com 12 meses, 99 no padrão)', function () {
    $bizAlheio = $this->garantirBizAlheio();
    DB::table('ponto_configuracoes')->where('business_id', $bizAlheio)->delete();
    $parametros = app(ParametrosDaEmpresa::class);
    $parametros->salvar(BHV_BIZ, ['banco_horas.prazo_compensacao_meses' => 12], null);
    $parametros->salvar($bizAlheio, ['banco_horas.vence_no_prazo' => true], null);

    $nosso = bhvColaborador();
    $alheio = bhvColaborador($bizAlheio);
    bhvMovimentar($nosso, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());
    bhvMovimentar($alheio, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString(), $bizAlheio);

    app(BancoHorasService::class)->expirarSaldosAntigos();

    // 8 meses: dentro dos 12 da empresa 98, fora dos 6 do padrão que vale para o 99.
    expect(bhvExpiracoes($nosso))->toHaveCount(0);
    expect(bhvSaldo($nosso))->toBe(120);

    $expAlheio = bhvExpiracoes($alheio);
    expect($expAlheio)->toHaveCount(1);
    expect((int) $expAlheio[0]->business_id)->toBe($bizAlheio);
    expect((int) $expAlheio[0]->minutos)->toBe(-120);
    expect(bhvSaldo($alheio))->toBe(0);
});

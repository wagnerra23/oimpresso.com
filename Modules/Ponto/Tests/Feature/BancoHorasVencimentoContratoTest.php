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
 * Vencimento do banco de horas — CLT Art. 59 §2º e §5º: o crédito não compensado dentro do prazo
 * (6 meses no acordo individual, padrão do sistema; a empresa pode ajustar em Configurações) vence.
 *
 * Até este PR a função falhava sempre no MySQL: gravava `usuario_id = 0` (a FK para `users`
 * recusa) e a closure não importava `$colaboradoresAfetados`. Hoje ela não tem chamador
 * (nenhum comando nem agendamento), então o conserto não muda dado nenhum.
 *
 * `BancoHorasService::expirarSaldosAntigos()` só tinha teste de presença no fonte
 * (`ObservabilityTest`, `toContain` do span OTel). Aqui o comportamento: o crédito vencido vira
 * movimento EXPIRACAO pelo que sobrou dele, débitos consomem primeiro o crédito mais antigo (FIFO)
 * e rodar duas vezes não expira de novo.
 *
 * O serviço varre os saldos de TODAS as empresas. Por isso cada caso confere só os movimentos dos
 * colaboradores que ele criou, nunca o total devolvido, e roda dentro de uma transação revertida:
 * nada do que a varredura grava (aqui ou no banco persistente do CT 100) fica.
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
    // O caso mede o prazo padrão: apaga os ajustes do 98 só dentro desta transação.
    DB::table('ponto_configuracoes')->where('business_id', BHV_BIZ)->delete();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('Art. 59 §2º: crédito mais velho que o prazo vira movimento EXPIRACAO e sai do saldo; o recente fica', function () {
    $colab = bhvColaborador();
    bhvMovimentar($colab, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());
    bhvMovimentar($colab, 60, BancoHorasMovimento::TIPO_CREDITO, now()->subMonth()->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();

    $exp = bhvExpiracoes($colab);
    $corte = now()->subMonths(6)->startOfDay();
    expect($exp)->toHaveCount(1);
    expect((int) $exp[0]->minutos)->toBe(-120);
    expect((int) $exp[0]->business_id)->toBe(BHV_BIZ);
    expect(substr((string) $exp[0]->data_referencia, 0, 10))->toBe($corte->toDateString());
    expect((string) $exp[0]->observacao)->toContain('FIFO-' . $corte->format('Ymd'));
    // O ato é do sistema: a observação diz isso, e o autor gravado é o dono da empresa (FK users).
    expect((string) $exp[0]->observacao)->toContain('Expiração automática do sistema');
    expect((int) $exp[0]->usuario_id)->toBe((int) DB::table('business')->where('id', BHV_BIZ)->value('owner_id'));
    expect(bhvSaldo($colab))->toBe(60);
});

it('Art. 59 §2º: o débito consome primeiro o crédito mais antigo (FIFO) e só o resto dele vence', function () {
    // 120 antigo + 60 recente − 90 de débito: o débito come 90 do antigo, vencem os 30 que sobraram.
    $colab = bhvColaborador();
    bhvMovimentar($colab, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());
    bhvMovimentar($colab, 60, BancoHorasMovimento::TIPO_CREDITO, now()->subMonth()->toDateString());
    bhvMovimentar($colab, -90, BancoHorasMovimento::TIPO_DEBITO, now()->subDays(10)->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();

    $exp = bhvExpiracoes($colab);
    expect($exp)->toHaveCount(1);
    expect((int) $exp[0]->minutos)->toBe(-30);
    expect(bhvSaldo($colab))->toBe(60);
});

it('Art. 59 §2º: crédito antigo já todo compensado não gera expiração', function () {
    $colab = bhvColaborador();
    bhvMovimentar($colab, 60, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());
    bhvMovimentar($colab, 30, BancoHorasMovimento::TIPO_CREDITO, now()->subMonth()->toDateString());
    bhvMovimentar($colab, -60, BancoHorasMovimento::TIPO_DEBITO, now()->subMonths(7)->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();

    expect(bhvExpiracoes($colab))->toHaveCount(0);
    expect(bhvSaldo($colab))->toBe(30);
});

it('rodar o vencimento duas vezes no mesmo dia não expira de novo', function () {
    $colab = bhvColaborador();
    bhvMovimentar($colab, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(8)->toDateString());
    bhvMovimentar($colab, 60, BancoHorasMovimento::TIPO_CREDITO, now()->subMonth()->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();
    app(BancoHorasService::class)->expirarSaldosAntigos();

    expect(bhvExpiracoes($colab))->toHaveCount(1);
    expect(bhvSaldo($colab))->toBe(60);
});

it('crédito dentro do prazo não vence', function () {
    $colab = bhvColaborador();
    bhvMovimentar($colab, 120, BancoHorasMovimento::TIPO_CREDITO, now()->subMonths(5)->toDateString());

    app(BancoHorasService::class)->expirarSaldosAntigos();

    expect(bhvExpiracoes($colab))->toHaveCount(0);
    expect(bhvSaldo($colab))->toBe(120);
});

it('Art. 59 §5º: o prazo ajustado pela empresa vale só para ela (98 com 12 meses, 99 no padrão)', function () {
    $bizAlheio = $this->garantirBizAlheio();
    DB::table('ponto_configuracoes')->where('business_id', $bizAlheio)->delete();
    app(ParametrosDaEmpresa::class)->salvar(BHV_BIZ, ['banco_horas.prazo_compensacao_meses' => 12], null);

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
    expect(bhvSaldo($alheio))->toBe(0);
});

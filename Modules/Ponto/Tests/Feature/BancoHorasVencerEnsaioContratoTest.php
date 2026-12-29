<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Services\BancoHorasService;
use Modules\Ponto\Services\ParametrosDaEmpresa;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * `ponto:vencer-banco-horas --dry-run` e `--business-id` — a prévia que o [W] pediu antes de
 * ligar o vencimento ("Agendar, após dry-run", auditoria do Ponto 2026-12-22).
 *
 * O ensaio desfaz só a própria transação: a do teste segue aberta e é desfeita no afterEach,
 * então nada fica no banco persistente do CT 100.
 *
 * Tier 0: tenant fictício 98 contra o 99 (ADR 0358). Nunca biz=1 nem biz=4.
 *
 * @see \Modules\Ponto\Console\Commands\VencerBancoHorasCommand
 */

const BHVE_BIZ = 98;

function bhveColaborador(int $bizId = BHVE_BIZ): int
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'BHVE teste', 'username' => 'bhve_' . uniqid(), 'password' => 'x',
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => $bizId, 'user_id' => $userId, 'matricula' => 'BHVE-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Colaborador com 120 min de crédito de 8 meses atrás: fora dos 6 meses do padrão. */
function bhveComCreditoVencido(int $bizId = BHVE_BIZ): int
{
    $colab = bhveColaborador($bizId);
    $usuario = (int) DB::table('ponto_colaborador_config')->where('id', $colab)->value('user_id');
    app(BancoHorasService::class)->movimentar(
        $colab, $bizId, 120, BancoHorasMovimento::TIPO_CREDITO, $usuario, now()->subMonths(8)
    );

    return $colab;
}

function bhveExpiracoes(int $colab): int
{
    return DB::table('ponto_banco_horas_movimentos')->where('colaborador_config_id', $colab)
        ->where('tipo', BancoHorasMovimento::TIPO_EXPIRACAO)->count();
}

function bhveSaldo(int $colab): int
{
    return (int) DB::table('ponto_banco_horas_saldo')->where('colaborador_config_id', $colab)->value('saldo_minutos');
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_banco_horas_movimentos') || ! DB::table('business')->where('id', BHVE_BIZ)->exists()) {
        $this->markTestSkipped('Schema do Ponto ou tenant fictício 98 ausente nesta lane.');
    }
    DB::beginTransaction();
    DB::table('ponto_configuracoes')->where('business_id', BHVE_BIZ)->delete();
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('UC-BHVE-01: o ensaio mostra o que venceria e não grava nada', function () {
    app(ParametrosDaEmpresa::class)->salvar(BHVE_BIZ, ['banco_horas.vence_no_prazo' => true], null);
    $colab = bhveComCreditoVencido();

    $saida = Artisan::call('ponto:vencer-banco-horas', ['--dry-run' => true, '--business-id' => BHVE_BIZ]);
    $texto = Artisan::output();

    expect($saida)->toBe(0);
    expect($texto)->toContain('nada foi gravado');
    // Antes → depois da empresa 98, que só tem este colaborador com saldo neste teste.
    expect($texto)->toMatch('/\b98\b.*\bsim\b.*\b120\b/u');
    expect(bhveExpiracoes($colab))->toBe(0);
    expect(bhveSaldo($colab))->toBe(120);
    // A transação do teste continua aberta: o ensaio desfez só a dele.
    expect(DB::transactionLevel())->toBe(1);
});

it('UC-BHVE-02: o ensaio vale para empresa com a regra desligada, e o vencimento real não', function () {
    $colab = bhveComCreditoVencido();

    Artisan::call('ponto:vencer-banco-horas', ['--dry-run' => true, '--business-id' => BHVE_BIZ]);
    expect(Artisan::output())->toMatch('/\b98\b.*\bnão\b.*\b120\b/u');
    expect(bhveSaldo($colab))->toBe(120);

    // Controle: sem --dry-run a regra desligada é respeitada, mesmo com --business-id.
    Artisan::call('ponto:vencer-banco-horas', ['--business-id' => BHVE_BIZ]);
    expect(bhveExpiracoes($colab))->toBe(0);
    expect(bhveSaldo($colab))->toBe(120);
});

it('UC-BHVE-03: --business-id vence só a empresa pedida (98 vence, 99 intocado)', function () {
    $bizAlheio = $this->garantirBizAlheio();
    DB::table('ponto_configuracoes')->where('business_id', $bizAlheio)->delete();
    $parametros = app(ParametrosDaEmpresa::class);
    $parametros->salvar(BHVE_BIZ, ['banco_horas.vence_no_prazo' => true], null);
    $parametros->salvar($bizAlheio, ['banco_horas.vence_no_prazo' => true], null);
    $nosso = bhveComCreditoVencido();
    $alheio = bhveComCreditoVencido($bizAlheio);

    Artisan::call('ponto:vencer-banco-horas', ['--business-id' => BHVE_BIZ]);

    expect(bhveExpiracoes($nosso))->toBe(1);
    expect(bhveSaldo($nosso))->toBe(0);
    expect(bhveExpiracoes($alheio))->toBe(0);
    expect(bhveSaldo($alheio))->toBe(120);
});

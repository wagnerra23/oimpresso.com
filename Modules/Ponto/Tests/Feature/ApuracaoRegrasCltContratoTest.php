<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ApuracaoService;
use Modules\Ponto\Services\MarcacaoService;
use Modules\Ponto\Services\ParametrosDaEmpresa;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Regras CLT da apuração que não tinham teste de comportamento (auditoria do Ponto 2026-12-22,
 * lote 3.2):
 *
 *   - Art. 66 — interjornada mínima de 11h (`aplicarRegraInterjornada`): lê a última SAÍDA de
 *     ontem gravada em `ponto_marcacoes`, então roda pelo `apurar()` com marcação de verdade.
 *   - Art. 73 — adicional noturno, janela 22h-5h (`aplicarRegraAdicionalNoturno`).
 *   - Art. 59 — aviso `he_acima_limite` quando a HE do dia passa de 2h (`aplicarRegraHoraExtra`).
 *
 * Os limites são parâmetro da empresa (ParametrosDaEmpresa, decisão [W] 2026-12-15): o caso mede
 * o padrão com os ajustes do tenant 98 apagados, e mede também que o ajuste de uma empresa não
 * vale para outra.
 *
 * Tier 0: tenant fictício 98 contra o 99 (ADR 0358). Nunca biz=1 nem biz=4. Transação revertida
 * por caso: `ponto_marcacoes` é append-only (triggers barram DELETE), então nada se apaga — o
 * rollback desfaz o INSERT.
 *
 * @see \Modules\Ponto\Services\ApuracaoService
 */

const ARC_BIZ = 98;

function arcColaborador(): Colaborador
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'ARC teste', 'username' => 'arc_' . uniqid(), 'password' => 'x',
        'business_id' => ARC_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return Colaborador::forceCreate([
        'business_id'    => ARC_BIZ,
        'user_id'        => $userId,
        'matricula'      => 'ARC-' . uniqid(),
        'controla_ponto' => true,
        'admissao'       => '2020-01-01',
    ]);
}

function arcMarcar(Colaborador $c, string $momento, string $tipo): Marcacao
{
    return app(MarcacaoService::class)->registrar([
        'business_id'           => ARC_BIZ,
        'colaborador_config_id' => $c->id,
        'rep_id'                => null,
        'origem'                => Marcacao::ORIGEM_MANUAL,
        'tipo'                  => $tipo,
        'momento'               => Carbon::parse($momento),
        'usuario_criador_id'    => $c->user_id,
    ]);
}

/** Dia apurado sem escala: só a interjornada pesa (não há carga prevista, nem HE, nem falta). */
function arcApurarInterjornada(string $saidaOntem, string $entradaHoje, string $saidaHoje): ApuracaoDia
{
    $c = arcColaborador();
    arcMarcar($c, $saidaOntem, Marcacao::TIPO_SAIDA);
    arcMarcar($c, $entradaHoje, Marcacao::TIPO_ENTRADA);
    arcMarcar($c, $saidaHoje, Marcacao::TIPO_SAIDA);

    return app(ApuracaoService::class)->apurar($c, Carbon::parse(substr($entradaHoje, 0, 10)));
}

/** ApuracaoDia em memória do tenant 98, com os campos calculáveis zerados. */
function arcDia(string $entrada, string $saida, int $carga = 480, int $trabalhado = 0, int $intra = 0): ApuracaoDia
{
    $a = new ApuracaoDia(['business_id' => ARC_BIZ, 'colaborador_config_id' => 1]);
    $a->data = Carbon::parse('2026-03-11');
    $a->divergencias = [];
    foreach (['he_diurna_minutos', 'he_noturna_minutos', 'adicional_noturno_minutos'] as $campo) {
        $a->{$campo} = 0;
    }
    $a->realizada_entrada              = $entrada;
    $a->realizada_saida                = $saida;
    $a->prevista_carga_minutos         = $carga;
    $a->realizada_trabalhada_minutos   = $trabalhado;
    $a->realizada_intrajornada_minutos = $intra;

    return $a;
}

function arcChaves(ApuracaoDia $a): array
{
    return array_map(
        static fn ($d) => is_array($d) ? ($d['chave'] ?? '') : '',
        is_array($a->divergencias) ? $a->divergencias : []
    );
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK + triggers exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_marcacoes') || ! DB::table('business')->where('id', ARC_BIZ)->exists()) {
        $this->markTestSkipped('Schema do Ponto ou tenant fictício 98 ausente nesta lane.');
    }
    DB::beginTransaction();
    // O caso mede o padrão do sistema: apaga os ajustes do 98 só dentro desta transação.
    DB::table('ponto_configuracoes')->where('business_id', ARC_BIZ)->delete();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

// ============================================================================
// Art. 66 — interjornada de 11h
// ============================================================================

it('Art. 66: descanso de exatamente 11h entre a saída de ontem e a entrada de hoje não é violação', function () {
    $a = arcApurarInterjornada('2026-03-10 22:00:00', '2026-03-11 09:00:00', '2026-03-11 18:00:00');

    expect((int) $a->interjornada_violacao_minutos)->toBe(0);
    expect(arcChaves($a))->not->toContain('interjornada_insuficiente');
});

it('Art. 66: um minuto a menos que 11h registra 1 min de violação e a divergência', function () {
    $a = arcApurarInterjornada('2026-03-10 22:00:00', '2026-03-11 08:59:00', '2026-03-11 18:00:00');

    expect((int) $a->interjornada_violacao_minutos)->toBe(1);
    expect(arcChaves($a))->toContain('interjornada_insuficiente');
    expect($a->estado)->toBe(ApuracaoDia::ESTADO_DIVERGENCIA);
});

it('Art. 66: saída perto da meia-noite e entrada cedo conta o descanso pela virada do dia', function () {
    // 23:30 → 07:00 do dia seguinte = 7h30 de descanso, faltam 3h30 (210 min).
    $a = arcApurarInterjornada('2026-03-10 23:30:00', '2026-03-11 07:00:00', '2026-03-11 16:00:00');

    expect((int) $a->interjornada_violacao_minutos)->toBe(210);
    expect(arcChaves($a))->toContain('interjornada_insuficiente');
});

it('Art. 66: sem saída gravada ontem não há interjornada a medir', function () {
    $c = arcColaborador();
    arcMarcar($c, '2026-03-11 06:00:00', Marcacao::TIPO_ENTRADA);
    arcMarcar($c, '2026-03-11 15:00:00', Marcacao::TIPO_SAIDA);

    $a = app(ApuracaoService::class)->apurar($c, Carbon::parse('2026-03-11'));

    expect((int) $a->interjornada_violacao_minutos)->toBe(0);
    expect(arcChaves($a))->not->toContain('interjornada_insuficiente');
});

it('Art. 66: o mínimo ajustado pela empresa vale só para ela (98 com 12h, 99 com 13h)', function () {
    $this->garantirBizAlheio();
    $params = app(ParametrosDaEmpresa::class);
    $params->salvar(ARC_BIZ, ['clt.interjornada_minima_horas' => 12], null);
    $params->salvar(PontoTestCase::BIZ_ALHEIO_FICTICIO, ['clt.interjornada_minima_horas' => 13], null);

    // 11h exatas: no padrão passaria; com 12h na empresa 98 faltam 60 min (não 120, que seria o 13h do 99).
    $a = arcApurarInterjornada('2026-03-10 22:00:00', '2026-03-11 09:00:00', '2026-03-11 18:00:00');

    expect((int) $a->interjornada_violacao_minutos)->toBe(60);
});

// ============================================================================
// Art. 73 — adicional noturno (22h-5h)
// ============================================================================

it('Art. 73: jornada das 22h às 5h, virando a meia-noite, é toda noturna (420 min)', function () {
    $a = arcDia('22:00:00', '05:00:00');

    app(ApuracaoService::class)->aplicarRegraAdicionalNoturno($a, new Colaborador(), $a->data);

    expect((int) $a->adicional_noturno_minutos)->toBe(420);
});

it('Art. 73: a borda das 22h — das 21h às 23h só a última hora é noturna', function () {
    $a = arcDia('21:00:00', '23:00:00');

    app(ApuracaoService::class)->aplicarRegraAdicionalNoturno($a, new Colaborador(), $a->data);

    expect((int) $a->adicional_noturno_minutos)->toBe(60);
});

it('Art. 73: a borda das 5h — das 4h às 6h só a primeira hora é noturna', function () {
    $a = arcDia('04:00:00', '06:00:00');

    app(ApuracaoService::class)->aplicarRegraAdicionalNoturno($a, new Colaborador(), $a->data);

    expect((int) $a->adicional_noturno_minutos)->toBe(60);
});

it('Art. 73: jornada inteira de dia não gera adicional noturno', function () {
    $a = arcDia('08:00:00', '17:00:00');

    app(ApuracaoService::class)->aplicarRegraAdicionalNoturno($a, new Colaborador(), $a->data);

    expect((int) $a->adicional_noturno_minutos)->toBe(0);
});

// ============================================================================
// Art. 59 — aviso de HE acima de 2h
// ============================================================================

it('Art. 59: HE de exatamente 2h não gera o aviso he_acima_limite', function () {
    $a = arcDia('08:00:00', '18:00:00', 480, 600);

    app(ApuracaoService::class)->aplicarRegraHoraExtra($a, new Colaborador(), $a->data);

    expect($a->he_diurna_minutos + $a->he_noturna_minutos)->toBe(120);
    expect(arcChaves($a))->not->toContain('he_acima_limite');
});

it('Art. 59: um minuto acima de 2h gera o aviso he_acima_limite', function () {
    $a = arcDia('08:00:00', '18:01:00', 480, 601);

    app(ApuracaoService::class)->aplicarRegraHoraExtra($a, new Colaborador(), $a->data);

    expect($a->he_diurna_minutos + $a->he_noturna_minutos)->toBe(121);
    expect(arcChaves($a))->toContain('he_acima_limite');
});

it('Art. 59: HE que passa das 22h vai para a HE noturna', function () {
    // 14h → 23h com carga de 8h: a HE é a última hora, das 22h às 23h.
    $a = arcDia('14:00:00', '23:00:00', 480, 540);

    app(ApuracaoService::class)->aplicarRegraHoraExtra($a, new Colaborador(), $a->data);

    expect((int) $a->he_noturna_minutos)->toBe(60);
    expect((int) $a->he_diurna_minutos)->toBe(0);
});

it('Art. 59: o limite ajustado pela empresa vale só para ela (98 com 1h, 99 com 2h)', function () {
    $this->garantirBizAlheio();
    $params = app(ParametrosDaEmpresa::class);
    $params->salvar(ARC_BIZ, ['clt.limite_he_diaria_horas' => 1], null);
    $params->salvar(PontoTestCase::BIZ_ALHEIO_FICTICIO, ['clt.limite_he_diaria_horas' => 2], null);

    // 61 min de HE: abaixo do padrão (2h), acima do 1h que a empresa 98 escolheu.
    $a = arcDia('08:00:00', '17:01:00', 480, 541);

    app(ApuracaoService::class)->aplicarRegraHoraExtra($a, new Colaborador(), $a->data);

    expect(arcChaves($a))->toContain('he_acima_limite');
});

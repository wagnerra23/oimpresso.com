<?php

declare(strict_types=1);

use App\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Escala;
use Modules\Ponto\Entities\EscalaTurno;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ApuracaoService;
use Modules\Ponto\Services\FechamentoService;
use Modules\Ponto\Services\MarcacaoService;
use Modules\Ponto\Services\MobileMarcacaoService;
use Modules\Ponto\Services\ParametrosDaEmpresa;
use Modules\Ponto\Services\PresencaDoDiaService;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

// A conta nova nasce desligada por empresa (UC-APUR-30); os outros casos são dela.
beforeEach(fn () => config(['pontowr2.apuracao.conta_nova' => true]));

/**
 * Contrato da conta do dia no ponto: da batida gravada até horas, atraso, falta, extra e saldo.
 * Regras da CLT: arts. 58, 59, 59-A, 66, 67, 71 e 73; Súmulas 146 e 366 do TST.
 *
 * Diferente do `ApuracaoServiceTest` (regra isolada em memória), aqui tudo passa pelo banco e pelo
 * `apurar()` inteiro. Empresa fictícia 98 e vizinha 99 (ADR 0093/0358).
 */

const APUR_COMERCIAL = [
    1 => ['08:00', '17:00', '12:00', '13:00'], 2 => ['08:00', '17:00', '12:00', '13:00'],
    3 => ['08:00', '17:00', '12:00', '13:00'], 4 => ['08:00', '17:00', '12:00', '13:00'],
    5 => ['08:00', '17:00', '12:00', '13:00'],
];
const APUR_NOITE = [1 => ['22:00', '06:00'], 2 => ['22:00', '06:00'], 3 => ['22:00', '06:00']];
// 02/11/2026 é segunda-feira; os dias dos testes são todos passados.

/** @param array<int, array{0:string,1:string,2?:string,3?:string}> $turnos dia da semana => [entrada, saída, almoço, volta] */
function apurPessoa(array $turnos, array $escala = [], array $pessoa = []): Colaborador
{
    $biz = (int) test()->seededTenant()->id;
    $e = Escala::forceCreate($escala + [
        'business_id' => $biz, 'nome' => 'Escala ' . uniqid(), 'tipo' => 'FIXA',
        'carga_diaria_minutos' => 480, 'carga_semanal_minutos' => 2640, 'permite_banco_horas' => true, 'ativo' => true,
    ]);
    foreach ($turnos as $dia => $h) {
        EscalaTurno::forceCreate([
            'escala_id' => $e->id, 'dia_semana' => $dia, 'hora_entrada' => $h[0], 'hora_saida' => $h[1],
            'hora_almoco_inicio' => $h[2] ?? null, 'hora_almoco_fim' => $h[3] ?? null,
        ]);
    }

    return Colaborador::forceCreate($pessoa + [
        'business_id' => $biz, 'user_id' => User::factory()->create(['business_id' => $biz])->id,
        'matricula' => 'AP' . uniqid(), 'controla_ponto' => true, 'usa_banco_horas' => false,
        'escala_atual_id' => $e->id, 'admissao' => '2025-01-02',
    ]);
}

/** Batidas do dia: 'HH:MM' => tipo; hora com '+' na frente é do dia seguinte. */
function apurBate(Colaborador $c, string $dia, array $batidas): void
{
    foreach ($batidas as $hora => $tipo) {
        $quando = str_starts_with((string) $hora, '+')
            ? Carbon::parse("{$dia} " . substr((string) $hora, 1))->addDay()
            : Carbon::parse("{$dia} {$hora}");
        app(MarcacaoService::class)->registrar([
            'business_id' => $c->business_id, 'colaborador_config_id' => $c->id, 'momento' => $quando,
            'origem' => Marcacao::ORIGEM_REP_P, 'tipo' => $tipo, 'usuario_criador_id' => $c->user_id,
        ]);
    }
}

function apurDia(Colaborador $c, string $dia): ApuracaoDia
{
    return app(ApuracaoService::class)->apurar($c->fresh(), Carbon::parse($dia));
}

function apurChaves(ApuracaoDia $a): array
{
    return array_column((array) $a->divergencias, 'chave');
}

function apurIntercorrencia(Colaborador $c, string $dia, string $tipo, array $extra = []): string
{
    $id = (string) Str::uuid();
    DB::table('ponto_intercorrencias')->insert($extra + [
        'id' => $id, 'business_id' => $c->business_id, 'colaborador_config_id' => $c->id, 'codigo' => 'AP-' . uniqid(),
        'tipo' => $tipo, 'data' => $dia, 'dia_todo' => 0, 'estado' => 'APROVADA', 'impacta_apuracao' => 1,
        'justificativa' => 'teste', 'solicitante_id' => $c->user_id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

const APUR_DIA_CHEIO = ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA'];

function apurParametros(Colaborador $c, array $valores): void
{
    app(ParametrosDaEmpresa::class)->salvar((int) $c->business_id, $valores, (int) $c->user_id);
}

function apurSaldo(Colaborador $c): int
{
    return (int) DB::table('ponto_banco_horas_saldo')->where('colaborador_config_id', $c->id)->value('saldo_minutos');
}

// ---- falta -------------------------------------------------------------------------------------

it('UC-APUR-01: dia de trabalho sem batida é falta, com a carga do dia', function () {
    $a = apurDia(apurPessoa(APUR_COMERCIAL), '2026-11-03');
    expect($a->falta_minutos)->toBe(480)->and(apurChaves($a))->toContain('falta');
});

it('UC-APUR-02: não é falta antes da admissão, depois do desligamento, em folga nem no turno que ainda não acabou', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['admissao' => '2026-11-03', 'desligamento' => '2026-11-05']);
    foreach (['2026-11-02', '2026-11-06', '2026-11-07', '2026-11-08'] as $dia) {
        expect(apurDia($c, $dia)->falta_minutos)->toBe(0, $dia);
    }

    Carbon::setTestNow('2026-11-04 10:00');
    expect(apurDia($c, '2026-11-04')->falta_minutos)->toBe(0);
    Carbon::setTestNow('2026-11-04 17:30');
    expect(apurDia($c, '2026-11-04')->falta_minutos)->toBe(480);
    Carbon::setTestNow();
});

// ---- turno da noite ----------------------------------------------------------------------------

it('UC-APUR-03: turno que passa da meia-noite conta inteiro no dia em que começou', function () {
    $c = apurPessoa(APUR_NOITE);
    foreach (['2026-11-02', '2026-11-03'] as $dia) {
        apurBate($c, $dia, ['22:00' => 'ENTRADA', '+02:00' => 'ALMOCO_INICIO', '+03:00' => 'ALMOCO_FIM', '+07:00' => 'SAIDA']);
    }
    foreach (['2026-11-02', '2026-11-03'] as $dia) {
        $a = apurDia($c, $dia);
        expect($a->realizada_trabalhada_minutos)->toBe(480, $dia)
            ->and($a->realizada_entrada)->toBe('22:00:00')->and($a->realizada_saida)->toBe('07:00:00')
            // 22h às 7h, menos 1 h de intervalo: a noite foi inteira, então as 2 h depois das 5h também (art. 73 §5º)
            ->and($a->adicional_noturno_minutos)->toBe(480, $dia)
            ->and($a->interjornada_violacao_minutos)->toBe(0)
            ->and(apurChaves($a))->not->toContain('marcacoes_impares');
    }
    expect(apurDia($c, '2026-11-05')->qtd_marcacoes)->toBe(0);
});

it('UC-APUR-04: entrada pouco antes da meia-noite é do turno que começa 00:00', function () {
    $c = apurPessoa([2 => ['00:00', '06:00'], 3 => ['00:00', '06:00']]);
    apurBate($c, '2026-11-02', ['23:55' => 'ENTRADA', '+06:00' => 'SAIDA']);
    $a = apurDia($c, '2026-11-03');
    expect($a->realizada_trabalhada_minutos)->toBe(365)->and($a->falta_minutos)->toBe(0)
        ->and($a->he_diurna_minutos + $a->he_noturna_minutos)->toBe(0)
        ->and(apurDia($c, '2026-11-02')->qtd_marcacoes)->toBe(0);
});

it('UC-APUR-05: quem esqueceu a saída não leva as batidas do dia seguinte', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-02', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM']);
    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    $a = apurDia($c, '2026-11-02');
    expect($a->qtd_marcacoes)->toBe(3)->and($a->realizada_trabalhada_minutos)->toBe(240)
        ->and(apurChaves($a))->toContain('marcacoes_impares')
        ->and(apurDia($c, '2026-11-03')->realizada_trabalhada_minutos)->toBe(480);
});

// ---- intervalos --------------------------------------------------------------------------------

it('UC-APUR-06: dois intervalos no dia descontam os dois, e o noturno não conta o intervalo da noite', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '10:00' => 'SAIDA', '10:30' => 'ENTRADA', '12:00' => 'SAIDA', '13:00' => 'ENTRADA', '17:00' => 'SAIDA']);
    $a = apurDia($c, '2026-11-03');
    expect($a->realizada_trabalhada_minutos)->toBe(450)->and($a->realizada_intrajornada_minutos)->toBe(90);

    $n = apurPessoa([1 => ['18:00', '23:59']], ['carga_diaria_minutos' => 300]);
    apurBate($n, '2026-11-02', ['18:00' => 'ENTRADA', '22:00' => 'ALMOCO_INICIO', '23:00' => 'ALMOCO_FIM', '23:59' => 'SAIDA']);
    expect(apurDia($n, '2026-11-02')->adicional_noturno_minutos)->toBe(59);
});

it('UC-APUR-07: intervalo mínimo é de 1 h acima de 6 h e de 15 min entre 4 h e 6 h; dois curtos não somam um', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA', '12:30' => 'ENTRADA', '15:00' => 'SAIDA', '15:30' => 'ENTRADA', '17:00' => 'SAIDA']);
    expect(apurDia($c, '2026-11-03')->intrajornada_violacao_minutos)->toBe(30);

    $s = apurPessoa([6 => ['08:00', '13:00']]);
    apurBate($s, '2026-11-07', ['08:00' => 'ENTRADA', '13:00' => 'SAIDA']);
    expect(apurDia($s, '2026-11-07')->intrajornada_violacao_minutos)->toBe(15);
});

// ---- carga, folga e tolerância ------------------------------------------------------------------

it('UC-APUR-08: sábado de meio período tem a carga do turno dele', function () {
    $c = apurPessoa(APUR_COMERCIAL + [6 => ['08:00', '12:00']]);
    apurBate($c, '2026-11-07', ['08:00' => 'ENTRADA', '14:00' => 'SAIDA']);
    $a = apurDia($c, '2026-11-07');
    expect($a->prevista_carga_minutos)->toBe(240)->and($a->he_diurna_minutos)->toBe(120);
});

it('UC-APUR-09: trabalho no sábado de folga é extra, e no domingo de descanso é em dobro', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-07', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA']);
    apurBate($c, '2026-11-08', ['08:00' => 'ENTRADA', '11:00' => 'SAIDA']);
    $sab = apurDia($c, '2026-11-07');
    $dom = apurDia($c, '2026-11-08');
    expect([$sab->he_diurna_minutos, $sab->he_feriado_minutos])->toBe([240, 0])
        ->and([$dom->he_diurna_minutos, $dom->he_feriado_minutos])->toBe([0, 180])
        ->and(apurChaves($dom))->toContain('trabalho_no_descanso');
});

it('UC-APUR-10: até 5 min por marcação e 10 no dia não descontam nem viram extra', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-02', ['07:57' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:04' => 'SAIDA']);
    apurBate($c, '2026-11-03', ['08:04' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '16:56' => 'SAIDA']);
    $mais = apurDia($c, '2026-11-02');
    $menos = apurDia($c, '2026-11-03');
    expect($mais->he_diurna_minutos)->toBe(0)->and($mais->banco_horas_credito_minutos)->toBe(0)
        ->and([$menos->atraso_minutos, $menos->saida_antecipada_minutos, $menos->banco_horas_debito_minutos])->toBe([0, 0, 0]);
});

it('UC-APUR-11: passou da tolerância, conta o tempo todo (Súmula 366)', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-02', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:06' => 'SAIDA']);
    apurBate($c, '2026-11-03', ['08:20' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:20' => 'SAIDA']);
    expect(apurDia($c, '2026-11-02')->he_diurna_minutos)->toBe(6);
    $compensou = apurDia($c, '2026-11-03');
    // Chegou 20 min atrasado e saiu 20 depois: cumpriu as 8 h, então nada vai para a folha descontar.
    expect([$compensou->atraso_minutos, $compensou->he_diurna_minutos, $compensou->banco_horas_debito_minutos])->toBe([0, 0, 0])
        ->and(apurChaves($compensou))->toBe(['atraso_compensado'])->and($compensou->estado)->toBe(ApuracaoDia::ESTADO_CALCULADO);

    // Ficou 50 min além: extra de 30, sem atraso junto. Ficou só 10: sobra atraso de 10.
    apurBate($c, '2026-11-04', ['08:20' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:50' => 'SAIDA']);
    apurBate($c, '2026-11-05', ['08:20' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:10' => 'SAIDA']);
    $mais = apurDia($c, '2026-11-04');
    $menos = apurDia($c, '2026-11-05');
    expect([$mais->atraso_minutos, $mais->he_diurna_minutos])->toBe([0, 30])
        ->and([$menos->atraso_minutos, $menos->he_diurna_minutos, $menos->banco_horas_debito_minutos])->toBe([10, 0, 10]);
});

it('UC-APUR-12: escala flexível olha só a carga do dia, sem atraso', function () {
    $c = apurPessoa(APUR_COMERCIAL, ['tipo' => 'FLEXIVEL'], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-02', ['10:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '19:00' => 'SAIDA']);
    apurBate($c, '2026-11-03', ['10:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA']);
    $certo = apurDia($c, '2026-11-02');
    $curto = apurDia($c, '2026-11-03');
    expect([$certo->atraso_minutos, $certo->he_diurna_minutos, $certo->banco_horas_debito_minutos])->toBe([0, 0, 0])
        ->and([$curto->atraso_minutos, $curto->banco_horas_debito_minutos])->toBe([0, 120]);
});

it('UC-APUR-13: 12x36 alterna trabalho e folga a partir do primeiro dia, e o feriado já está compensado', function () {
    $c = apurPessoa([1 => ['07:00', '19:00', '12:00', '13:00']], ['tipo' => 'ESCALA_12X36', 'carga_diaria_minutos' => 660], ['escala_inicio' => '2026-11-01']);
    DB::table('essentials_holidays')->insert(['name' => 'Feriado', 'business_id' => $c->business_id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'created_at' => now(), 'updated_at' => now()]);
    apurBate($c, '2026-11-03', ['07:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '19:00' => 'SAIDA']);
    expect(apurDia($c, '2026-11-01')->falta_minutos)->toBe(660)
        ->and(apurDia($c, '2026-11-02')->falta_minutos)->toBe(0)
        ->and(apurDia($c, '2026-11-02')->prevista_carga_minutos)->toBe(0);
    $feriado = apurDia($c, '2026-11-03');
    expect([$feriado->prevista_carga_minutos, $feriado->he_diurna_minutos, $feriado->he_feriado_minutos])->toBe([660, 0, 0]);

    $c->update(['escala_inicio' => null]);
    $semData = apurDia($c, '2026-11-01');
    expect($semData->falta_minutos)->toBe(0)->and(apurChaves($semData))->toContain('escala_sem_inicio');
});

// ---- intercorrências ----------------------------------------------------------------------------

it('UC-APUR-14: atestado abona o que faltou, sem virar hora extra; consulta abona só o horário dela', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurIntercorrencia($c, '2026-11-02', 'ATESTADO_MEDICO', ['dia_todo' => 1]);
    $dia = apurDia($c, '2026-11-02');
    expect([$dia->falta_minutos, $dia->he_diurna_minutos, $dia->banco_horas_debito_minutos])->toBe([0, 0, 0])
        ->and(apurChaves($dia))->not->toContain('falta');

    // Trabalhou de manhã e entregou atestado do dia todo: não há extra.
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA']);
    apurIntercorrencia($c, '2026-11-03', 'ATESTADO_MEDICO', ['dia_todo' => 1]);
    $meio = apurDia($c, '2026-11-03');
    expect([$meio->he_diurna_minutos, $meio->saida_antecipada_minutos, $meio->banco_horas_debito_minutos])->toBe([0, 0, 0]);

    // Chegou às 10h com consulta das 8h às 9h: sobra 1 h de atraso.
    apurBate($c, '2026-11-04', ['10:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA']);
    apurIntercorrencia($c, '2026-11-04', 'CONSULTA_MEDICA', ['intervalo_inicio' => '08:00', 'intervalo_fim' => '09:00']);
    $consulta = apurDia($c, '2026-11-04');
    expect([$consulta->atraso_minutos, $consulta->banco_horas_debito_minutos])->toBe([60, 60]);
});

it('UC-APUR-15: marcação esquecida e aprovada completa o dia sem contar o mesmo minuto duas vezes', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-02', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM']);
    apurIntercorrencia($c, '2026-11-02', 'ESQUECIMENTO_MARCACAO', ['intervalo_inicio' => '13:00', 'intervalo_fim' => '17:00']);
    $a = apurDia($c, '2026-11-02');
    expect($a->realizada_trabalhada_minutos)->toBe(480)->and($a->estado)->toBe(ApuracaoDia::ESTADO_CALCULADO);

    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    apurIntercorrencia($c, '2026-11-03', 'VISITA_CLIENTE', ['intervalo_inicio' => '14:00', 'intervalo_fim' => '16:00']);
    expect(apurDia($c, '2026-11-03')->realizada_trabalhada_minutos)->toBe(480);
});

// ---- licença, feriado, mês fechado ---------------------------------------------------------------

it('UC-APUR-16: férias aprovadas não deixam o dia pendente de decisão, e aprovar depois refaz a conta', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    expect(apurDia($c, '2026-11-03')->falta_minutos)->toBe(480);
    $l = \Modules\Essentials\Entities\EssentialsLeave::forceCreate([
        'business_id' => $c->business_id, 'user_id' => $c->user_id, 'status' => 'pending',
        'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'ref_no' => 'AP' . uniqid(),
    ]);
    $gravado = fn () => ApuracaoDia::where('colaborador_config_id', $c->id)->whereDate('data', '2026-11-03')->first();
    expect($gravado()->falta_minutos)->toBe(480);

    $l->status = 'approved';
    $l->save();
    expect($gravado()->falta_minutos)->toBe(0)->and($gravado()->estado)->toBe(ApuracaoDia::ESTADO_CALCULADO);

    $l->status = 'cancelled';
    $l->save();
    expect($gravado()->falta_minutos)->toBe(480);
});

it('UC-APUR-17: feriado cadastrado depois refaz a conta do dia, só na empresa dele', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurDia($c, '2026-11-03');
    $falta = fn () => (int) ApuracaoDia::where('colaborador_config_id', $c->id)->whereDate('data', '2026-11-03')->value('falta_minutos');
    $feriado = fn (int $biz) => \Modules\Essentials\Entities\EssentialsHoliday::forceCreate(['name' => 'F', 'business_id' => $biz, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03']);

    $feriado((int) $this->seededSupportClientTenant()->id);
    expect($falta())->toBe(480);
    $feriado((int) $c->business_id);
    expect($falta())->toBe(0);
});

it('UC-APUR-38: sem a conta nova, licença ou feriado depois não muda o dia gravado; com ela, o mês fechado também não muda', function (bool $contaNova) {
    config(['pontowr2.apuracao.conta_nova' => $contaNova]);
    $c = apurPessoa(APUR_COMERCIAL);
    foreach (['2026-11-03', '2026-11-04'] as $dia) {
        apurBate($c, $dia, ['10:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA']);
        apurDia($c, $dia);
    }
    if ($contaNova) {
        app(FechamentoService::class)->fechar((int) $c->business_id, CarbonImmutable::parse('2026-11-01'), (int) $c->user_id, true);
    }
    $gravado = fn () => DB::table('ponto_apuracao_dia')->where('colaborador_config_id', $c->id)->orderBy('data')->get()->toJson();
    $antes = $gravado();
    expect((int) json_decode($antes, true)[0]['atraso_minutos'])->toBe(120);

    \Modules\Essentials\Entities\EssentialsLeave::forceCreate(['business_id' => $c->business_id, 'user_id' => $c->user_id, 'status' => 'approved', 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'ref_no' => 'AP' . uniqid()]);
    \Modules\Essentials\Entities\EssentialsHoliday::forceCreate(['name' => 'F', 'business_id' => $c->business_id, 'start_date' => '2026-11-04', 'end_date' => '2026-11-04']);
    expect($gravado())->toBe($antes);
})->with(['conta de antes, mês aberto' => false, 'conta nova, mês fechado' => true]);

it('UC-APUR-18: mês fechado não muda: nova batida fica gravada, a conta não, e aprovar pedido é recusado', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    apurDia($c, '2026-11-03');
    app(FechamentoService::class)->fechar((int) $c->business_id, CarbonImmutable::parse('2026-11-01'), (int) $c->user_id, true);

    apurBate($c, '2026-11-03', ['19:00' => 'SAIDA']);
    expect(apurDia($c, '2026-11-03')->fresh()->realizada_trabalhada_minutos)->toBe(480)
        ->and(Marcacao::where('colaborador_config_id', $c->id)->count())->toBe(5);
    expect(apurDia($c, '2026-11-04')->exists)->toBeFalse();

    $id = apurIntercorrencia($c, '2026-11-04', 'ATESTADO_MEDICO', ['dia_todo' => 1, 'estado' => 'PENDENTE']);
    $aprovar = fn () => app(\Modules\Ponto\Services\IntercorrenciaService::class)
        ->aprovar(\Modules\Ponto\Entities\Intercorrencia::findOrFail($id), (int) $c->user_id);
    expect($aprovar)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(DB::table('ponto_intercorrencias')->where('id', $id)->value('estado'))->toBe('PENDENTE');
});

it('UC-APUR-39: o comando à mão não muda dia de mês fechado, na conta nova nem na de antes', function (bool $contaNova) {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    apurDia($c, '2026-11-03');
    app(FechamentoService::class)->fechar((int) $c->business_id, CarbonImmutable::parse('2026-11-01'), (int) $c->user_id, true);
    config(['pontowr2.apuracao.conta_nova' => $contaNova]);
    apurBate($c, '2026-11-03', ['19:00' => 'SAIDA']);
    $gravado = fn () => DB::table('ponto_apuracao_dia')->where('colaborador_config_id', $c->id)->get()->toJson();
    $antes = $gravado();
    $this->artisan('ponto:apurar-dias', ['--business-id' => $c->business_id, '--inicio' => '2026-11-03', '--fim' => '2026-11-03'])
        ->expectsOutputToContain('de mês fechado')->assertSuccessful();
    expect($gravado())->toBe($antes);
})->with(['conta de antes' => false, 'conta nova' => true]);

it('UC-APUR-39: fechar o mês no meio de um cálculo espera o cálculo terminar', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('A trava é do MySQL.');
    }
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    apurDia($c, '2026-11-03'); // a transação do teste segue aberta, como a de um cálculo em curso
    config(['database.connections.outra' => config('database.connections.' . config('database.default'))]);
    $outra = DB::connection('outra');
    try {
        $outra->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $outra->beginTransaction();
        expect(fn () => $outra->table('ponto_competencias')->insert(['business_id' => $c->business_id, 'competencia' => '2026-11-01', 'fechada_por' => 1, 'fechada_em' => now()]))
            ->toThrow(\Illuminate\Database\QueryException::class, 'Lock wait timeout');
    } finally {
        $outra->rollBack();
        DB::purge('outra');
    }
});

it('UC-APUR-39: no lote, o pedido de mês fechado fica na fila e os outros são aprovados', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    app(FechamentoService::class)->fechar((int) $c->business_id, CarbonImmutable::parse('2026-10-01'), (int) $c->user_id, true);
    $fechado = apurIntercorrencia($c, '2026-10-06', 'ATESTADO_MEDICO', ['dia_todo' => 1, 'estado' => 'PENDENTE']);
    $aberto = apurIntercorrencia($c, '2026-11-04', 'ATESTADO_MEDICO', ['dia_todo' => 1, 'estado' => 'PENDENTE']);
    $n = app(\Modules\Ponto\Services\IntercorrenciaService::class)->aprovarEmLote([$fechado, $aberto], (int) $c->user_id);
    $estado = fn ($id) => DB::table('ponto_intercorrencias')->where('id', $id)->value('estado');
    expect($n)->toBe(1)->and($estado($fechado))->toBe('PENDENTE')->and($estado($aberto))->toBe('APROVADA');
});

it('UC-APUR-19: refazer o dia depois de anular as batidas não guarda horário velho', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '23:00' => 'SAIDA']);
    apurDia($c, '2026-11-03');
    Marcacao::where('colaborador_config_id', $c->id)->get()
        ->each(fn ($m) => app(MarcacaoService::class)->anular($m, $c->user_id, 'teste'));
    $a = apurDia($c, '2026-11-03')->fresh();
    expect($a->realizada_entrada)->toBeNull()->and($a->realizada_saida)->toBeNull()
        ->and($a->adicional_noturno_minutos)->toBe(0)->and($a->falta_minutos)->toBe(480);
});

// ---- cálculo sozinho e banco de horas -----------------------------------------------------------

it('UC-APUR-20: desligada, a batida não calcula nada; ligada, calcula na hora e a madrugada marca a falta', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    $dias = fn () => ApuracaoDia::where('colaborador_config_id', $c->id)->count();
    apurBate($c, '2026-11-02', APUR_DIA_CHEIO);
    $this->artisan('ponto:apurar-dias', ['--inicio' => '2026-11-02', '--fim' => '2026-11-03'])->assertSuccessful();
    expect($dias())->toBe(0);

    apurParametros($c, ['apuracao.automatica' => '1']);
    apurBate($c, '2026-11-04', APUR_DIA_CHEIO);
    expect((int) ApuracaoDia::where('colaborador_config_id', $c->id)->whereDate('data', '2026-11-04')->value('realizada_trabalhada_minutos'))->toBe(480);

    $this->artisan('ponto:apurar-dias', ['--inicio' => '2026-11-02', '--fim' => '2026-11-03'])->assertSuccessful();
    expect((int) ApuracaoDia::where('colaborador_config_id', $c->id)->whereDate('data', '2026-11-03')->value('falta_minutos'))->toBe(480);
});

it('UC-APUR-21: comparar mostra o que mudaria e não grava', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    $this->artisan('ponto:apurar-dias', ['--business-id' => $c->business_id, '--inicio' => '2026-11-03', '--fim' => '2026-11-03', '--comparar' => true])
        ->expectsOutputToContain('falta_minutos: 0 → 480')->assertSuccessful();
    expect(ApuracaoDia::where('colaborador_config_id', $c->id)->count())->toBe(0);
});

it('UC-APUR-22: hora extra e débito entram no saldo uma vez só, e a correção lança a diferença', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '18:00' => 'SAIDA']);
    apurDia($c, '2026-11-03');
    expect(apurSaldo($c))->toBe(0); // desligado, nada muda no saldo

    apurParametros($c, ['banco_horas.lancar_do_ponto' => '1']);
    apurDia($c, '2026-11-03');
    apurDia($c, '2026-11-03');
    expect(apurSaldo($c))->toBe(60);

    apurDia($c, '2026-11-04'); // falta
    expect(apurSaldo($c))->toBe(60 - 480);

    apurBate($c, '2026-11-03', ['19:00' => 'SAIDA']);
    apurDia($c, '2026-11-03');
    expect(apurSaldo($c))->toBe(120 - 480)
        ->and((int) DB::table('ponto_banco_horas_movimentos')->where('colaborador_config_id', $c->id)->sum('minutos'))->toBe(120 - 480)
        ->and(DB::table('ponto_banco_horas_movimentos')->where('colaborador_config_id', $c->id)->count())->toBe(3);
});

it('UC-APUR-23: feriado trabalhado é pago em dobro, ou vira folga quando a empresa escolhe', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-08', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA']);
    expect(apurDia($c, '2026-11-08')->banco_horas_credito_minutos)->toBe(0);
    apurParametros($c, ['banco_horas.feriado_vira_folga' => '1']);
    expect(apurDia($c, '2026-11-08')->banco_horas_credito_minutos)->toBe(240);
});

// ---- batida e presença --------------------------------------------------------------------------

it('UC-APUR-24: dois toques seguidos no celular são uma marcação só; outro tipo ou outra hora entra', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    $bate = fn (string $tipo) => app(MobileMarcacaoService::class)->registrarMarcacaoMobile((int) $c->business_id, (int) $c->id, [
        'tipo' => $tipo, 'lat' => -28.4, 'lng' => -49.0, 'accuracy' => 10, 'device_uuid' => 'abc',
        'timestamp_device' => now()->toIso8601String(), 'usuario_criador_id' => $c->user_id,
    ]);
    $total = fn () => Marcacao::where('colaborador_config_id', $c->id)->count();
    expect($bate('ENTRADA')->id)->toBe($bate('ENTRADA')->id)->and($total())->toBe(1);
    $bate('ALMOCO_INICIO');
    expect($total())->toBe(2);
    $this->travel(5)->minutes();
    $bate('ALMOCO_INICIO');
    expect($total())->toBe(3);
});

it('UC-APUR-25: a presença lida pelos outros módulos conta o mesmo dia que a apuração', function () {
    $c = apurPessoa(APUR_NOITE);
    apurBate($c, '2026-11-02', ['22:00' => 'ENTRADA', '+02:00' => 'ALMOCO_INICIO', '+03:00' => 'ALMOCO_FIM', '+06:00' => 'SAIDA']);
    $p = app(PresencaDoDiaService::class)->doUsuario((int) $c->business_id, (int) $c->user_id, CarbonImmutable::parse('2026-11-02'));
    expect($p['presenca_minutos'])->toBe(420)->and($p['almoco_minutos'])->toBe(60)
        ->and($p['presenca_minutos'])->toBe(apurDia($c, '2026-11-02')->realizada_trabalhada_minutos);
});

it('UC-APUR-26: batida de outra empresa não entra na conta', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', APUR_DIA_CHEIO);
    DB::table('ponto_marcacoes')->where('colaborador_config_id', $c->id)->exists();
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $jornada = app(\Modules\Ponto\Services\JornadaDoDia::class);
    expect($jornada->marcacoes($vizinha, (int) $c->id, CarbonImmutable::parse('2026-11-03')))->toHaveCount(0)
        ->and($jornada->marcacoes((int) $c->business_id, (int) $c->id, CarbonImmutable::parse('2026-11-03')))->toHaveCount(4);
});

it('UC-APUR-27: o relógio que só traz a hora ganha o tipo certo no turno da noite e no quinto toque', function () {
    $c = apurPessoa(APUR_NOITE);
    $jornada = app(\Modules\Ponto\Services\JornadaDoDia::class);
    $pos = fn (string $q) => $jornada->posicaoDaProxima((int) $c->business_id, (int) $c->id, Carbon::parse($q));
    expect($pos('2026-11-02 22:00'))->toBe(0);
    apurBate($c, '2026-11-02', ['22:00' => 'ENTRADA']);
    expect($pos('2026-11-03 02:00'))->toBe(1);
    apurBate($c, '2026-11-02', ['+02:00' => 'ALMOCO_INICIO', '+03:00' => 'ALMOCO_FIM']);
    expect($pos('2026-11-03 06:00'))->toBe(3);
    apurBate($c, '2026-11-02', ['+06:00' => 'SAIDA']);
    expect($pos('2026-11-03 22:00'))->toBe(0);
});

it('UC-APUR-28: a planilha da folha traz a hora noturna reduzida e o que o banco de horas já levou', function () {
    $c = apurPessoa(APUR_NOITE, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-02', ['22:00' => 'ENTRADA', '+07:00' => 'SAIDA']); // 7 h de noite e 1 h extra
    apurDia($c, '2026-11-02');
    apurDia($c, '2026-11-03'); // falta
    $linha = function (string $tipo) use ($c) {
        $l = app(\Modules\Ponto\Services\ExportacaoFolhaService::class)->linhas($tipo, (int) $c->business_id, Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'));

        return array_combine($l[0], collect($l)->firstWhere(0, $c->matricula));
    };
    // Noite inteira e mais 2 h: as 9 h têm adicional (art. 73 §5º). 540 min = 617 de hora reduzida (§1º).
    expect($linha('he')['Adicional noturno'])->toBe('09:00')->and($linha('he')['Noturno em hora reduzida'])->toBe('10:17')
        ->and($linha('he')['HE noturna'])->toBe('01:00')->and($linha('he')['Extra no banco de horas (não pagar)'])->toBe('01:00')
        ->and($linha('atrasos')['Faltas (dias)'])->toBe('1')->and($linha('atrasos')['Já debitado no banco de horas'])->toBe('08:00');
});

it('UC-APUR-29: a loja com acordo próprio usa a regra dela; o que ela não mudou segue a empresa', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    $biz = (int) $c->business_id;
    $modelo = (array) DB::table('business_locations')->where('business_id', $biz)->first();
    unset($modelo['id']);
    DB::statement('SET FOREIGN_KEY_CHECKS=0'); // a loja-modelo do banco de teste aponta para numeração que não existe
    $loja = (int) DB::table('business_locations')->insertGetId(['name' => 'Loja do acordo'] + ['location_id' => 'LJ' . random_int(1000, 9999)] + $modelo);
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    $outra = apurPessoa(APUR_COMERCIAL);
    DB::table('users')->where('id', $c->user_id)->update(['location_id' => $loja]);
    foreach ([$c, $outra] as $p) {
        apurBate($p, '2026-11-03', ['08:04' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA']);
    }
    $regras = app(ParametrosDaEmpresa::class);
    $regras->naLoja($loja, fn () => $regras->salvar($biz, ['clt.tolerancia_minutos_por_marcacao' => 0, 'clt.tolerancia_maxima_diaria_minutos' => 0], (int) $c->user_id));

    expect(apurDia($c, '2026-11-03')->atraso_minutos)->toBe(4)
        ->and(apurDia($outra, '2026-11-03')->atraso_minutos)->toBe(0)
        ->and((int) $regras->valor($biz, 'clt.tolerancia_minutos_por_marcacao'))->toBe(5)
        ->and($regras->ajustadas($biz))->not->toContain('clt.tolerancia_minutos_por_marcacao');
    // Mudou a da empresa: a loja continua com a dela, e o que ela não mudou acompanha.
    $regras->salvar($biz, ['clt.interjornada_minima_horas' => 12], (int) $c->user_id);
    expect((int) $regras->naLoja($loja, fn () => $regras->valor($biz, 'clt.interjornada_minima_horas')))->toBe(12)
        ->and((int) $regras->naLoja($loja, fn () => $regras->valor($biz, 'clt.tolerancia_minutos_por_marcacao')))->toBe(0);
});

// ---- conferência do avaliador (24/12/2026) ------------------------------------------------------

it('UC-APUR-30: sem ligar a conta nova, o dia sai igual ao de antes de publicar', function () {
    config(['pontowr2.apuracao.conta_nova' => false]);
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurBate($c, '2026-11-02', ['08:20' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '17:20' => 'SAIDA']);
    apurBate($c, '2026-11-07', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA']); // sábado de folga
    $antes = apurDia($c, '2026-11-02');
    expect((int) $antes->atraso_minutos)->toBe(20)->and(apurChaves($antes))->toBe(['atraso_acima_tolerancia'])
        ->and(apurDia($c, '2026-11-07')->he_diurna_minutos)->toBe(0);

    // Ligada pela empresa, na tela de sempre, a mesma batida muda de conta.
    apurParametros($c, ['apuracao.conta_nova' => '1']);
    expect(apurDia($c, '2026-11-02')->atraso_minutos)->toBe(0)
        ->and(apurDia($c, '2026-11-07')->he_diurna_minutos)->toBe(240);
});

it('UC-APUR-31: voltar tarde do almoço é atraso, e consulta no horário do atraso abona', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    $batidas = ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '14:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA'];
    foreach (['2026-11-02', '2026-11-03'] as $dia) {
        apurBate($c, $dia, $batidas);
    }
    $a = apurDia($c, '2026-11-02');
    expect([$a->atraso_minutos, $a->saida_antecipada_minutos, $a->banco_horas_debito_minutos])->toBe([60, 0, 60])
        ->and(apurChaves($a))->toContain('atraso_acima_tolerancia');

    apurIntercorrencia($c, '2026-11-03', 'CONSULTA_MEDICA', ['intervalo_inicio' => '13:00', 'intervalo_fim' => '13:40']);
    $b = apurDia($c, '2026-11-03');
    expect([$b->atraso_minutos, $b->banco_horas_debito_minutos])->toBe([20, 20]);

    // Almoçou mais tarde, com a mesma hora de intervalo: não é atraso.
    apurBate($c, '2026-11-04', ['08:00' => 'ENTRADA', '13:00' => 'ALMOCO_INICIO', '14:00' => 'ALMOCO_FIM', '17:00' => 'SAIDA']);
    expect(apurDia($c, '2026-11-04')->atraso_minutos)->toBe(0);
});

it('UC-APUR-32: folga descontada do banco de horas debita as horas do dia uma vez só e não é falta', function () {
    $c = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    apurParametros($c, ['banco_horas.lancar_do_ponto' => '1']);
    apurIntercorrencia($c, '2026-11-03', 'HORA_EXTRA_AUTORIZADA', ['dia_todo' => 1, 'descontar_banco_horas' => 1]);
    $folga = apurDia($c, '2026-11-03');
    expect([$folga->banco_horas_debito_minutos, $folga->falta_minutos])->toBe([480, 0])->and(apurSaldo($c))->toBe(-480)
        ->and(apurChaves($folga))->not->toContain('falta');

    // Saiu às 15h com 2 h combinadas para o banco: 120, e não 240.
    apurBate($c, '2026-11-04', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '15:00' => 'SAIDA']);
    apurIntercorrencia($c, '2026-11-04', 'HORA_EXTRA_AUTORIZADA', ['intervalo_inicio' => '15:00', 'intervalo_fim' => '17:00', 'descontar_banco_horas' => 1]);
    $saiu = apurDia($c, '2026-11-04');
    expect([$saiu->banco_horas_debito_minutos, $saiu->saida_antecipada_minutos])->toBe([120, 0]);

    // Combinou 1 h e faltaram 2: a outra continua saída antecipada e também sai do banco.
    apurBate($c, '2026-11-05', ['08:00' => 'ENTRADA', '12:00' => 'ALMOCO_INICIO', '13:00' => 'ALMOCO_FIM', '15:00' => 'SAIDA']);
    apurIntercorrencia($c, '2026-11-05', 'HORA_EXTRA_AUTORIZADA', ['intervalo_inicio' => '16:00', 'intervalo_fim' => '17:00', 'descontar_banco_horas' => 1]);
    $parte = apurDia($c, '2026-11-05');
    expect([$parte->banco_horas_debito_minutos, $parte->saida_antecipada_minutos])->toBe([120, 60]);
});

it('UC-APUR-33: crédito do banco que passa do prazo sai do saldo e vai para a folha, em todas as pessoas', function () {
    $a = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    $b = apurPessoa(APUR_COMERCIAL, [], ['usa_banco_horas' => true]);
    $banco = app(\Modules\Ponto\Services\BancoHorasService::class);
    $lanca = fn (Colaborador $c, int $min, string $dia) => $banco->movimentar((int) $c->id, (int) $c->business_id, $min, $min > 0 ? 'CREDITO' : 'DEBITO', (int) $c->user_id, Carbon::parse($dia));
    foreach ([$a, $b] as $c) {
        $lanca($c, 300, now()->subMonths(8)->toDateString());
        $lanca($c, 100, now()->subMonth()->toDateString());
        $lanca($c, -120, now()->subDays(10)->toDateString());
    }

    $this->artisan('ponto:vencer-banco-horas')->assertSuccessful();
    expect([apurSaldo($a), apurSaldo($b)])->toBe([280, 280]); // desligado, nada vence

    apurParametros($a, ['banco_horas.vence_no_prazo' => '1']);
    $this->artisan('ponto:vencer-banco-horas')->assertSuccessful();
    $this->artisan('ponto:vencer-banco-horas')->assertSuccessful();
    expect([apurSaldo($a), apurSaldo($b)])->toBe([100, 100]); // 300 antigos menos 120 usados = 180 vencidos, uma vez só

    $folha = collect(app(\App\Services\Gestao\FolhaDoContador::class)->resumo((int) $a->business_id, CarbonImmutable::now()->startOfMonth())['pessoas'])->keyBy('user_id');
    expect($folha[$a->user_id]['banco_vencido'])->toBe(180)->and($folha[$b->user_id]['saldo_banco'])->toBe(100);
});

it('UC-APUR-34: quem trabalhou a noite toda e continuou de manhã recebe o adicional até sair, menos na 12x36', function () {
    $noite = apurPessoa([1 => ['22:00', '09:00', '02:00', '03:00']], ['carga_diaria_minutos' => 600]);
    $batidas = ['22:00' => 'ENTRADA', '+02:00' => 'ALMOCO_INICIO', '+03:00' => 'ALMOCO_FIM', '+09:00' => 'SAIDA'];
    apurBate($noite, '2026-11-02', $batidas);
    expect(apurDia($noite, '2026-11-02')->adicional_noturno_minutos)->toBe(600); // 6 h na noite + 4 h depois das 5h

    // Entrou à 1h: não cumpriu a noite inteira, o adicional para às 5h.
    $madrugada = apurPessoa([1 => ['01:00', '09:00', '05:00', '06:00']]);
    apurBate($madrugada, '2026-11-02', ['01:00' => 'ENTRADA', '05:00' => 'ALMOCO_INICIO', '06:00' => 'ALMOCO_FIM', '09:00' => 'SAIDA']);
    expect(apurDia($madrugada, '2026-11-02')->adicional_noturno_minutos)->toBe(240);

    // 12x36: a prorrogação já está na remuneração (CLT art. 59-A, parágrafo único).
    $doze = apurPessoa([1 => ['19:00', '07:00', '00:00', '01:00']], ['tipo' => 'ESCALA_12X36', 'carga_diaria_minutos' => 660], ['escala_inicio' => '2026-11-02']);
    apurBate($doze, '2026-11-02', ['19:00' => 'ENTRADA', '+00:00' => 'ALMOCO_INICIO', '+01:00' => 'ALMOCO_FIM', '+07:00' => 'SAIDA']);
    expect(apurDia($doze, '2026-11-02')->adicional_noturno_minutos)->toBe(360);
});

it('UC-APUR-35: ninguém decide o próprio ajuste quando a empresa liga a regra', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    $dono = User::findOrFail($c->user_id);
    $servico = app(\Modules\Ponto\Services\IntercorrenciaService::class);
    $pedido = fn () => \Modules\Ponto\Entities\Intercorrencia::findOrFail(apurIntercorrencia($c, '2026-11-03', 'CONSULTA_MEDICA', ['estado' => 'PENDENTE', 'intervalo_inicio' => '08:00', 'intervalo_fim' => '09:00']));
    $servico->aprovar($antes = $pedido(), (int) $dono->id); // desligada: como era
    expect($antes->fresh()->estado)->toBe('APROVADA');

    apurParametros($c, ['aprovacao.por_outra_pessoa' => '1']);
    \Spatie\Permission\Models\Permission::findOrCreate('ponto.aprovacoes.manage', 'web');
    $gestor = User::factory()->create(['business_id' => $c->business_id]);
    $i = $pedido();
    expect(fn () => $servico->aprovar($i, (int) $gestor->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'permissão');
    $gestor->givePermissionTo('ponto.aprovacoes.manage');
    $dono->givePermissionTo('ponto.aprovacoes.manage');
    expect(fn () => $servico->aprovar($i, (int) $dono->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'seu')
        ->and($servico->aprovarEmLote([$i->id], (int) $dono->id))->toBe(0)
        ->and($servico->aprovarEmLote([$i->id], (int) $gestor->id))->toBe(1)
        ->and($i->fresh()->estado)->toBe('APROVADA');

    // A própria marcação do celular também.
    apurBate($c, '2026-11-04', ['08:00' => 'ENTRADA']);
    $m = Marcacao::where('colaborador_config_id', $c->id)->latest('momento')->firstOrFail();
    expect(fn () => app(\Modules\Ponto\Services\FilaGestorRepPService::class)->recusar($dono->fresh(), $m))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'seu');
});

it('UC-APUR-36: calcular sozinho e lançar no saldo só ligam junto com a conta nova', function () {
    config(['pontowr2.apuracao.conta_nova' => false]);
    $c = apurPessoa(APUR_COMERCIAL);
    apurParametros($c, ['apuracao.automatica' => '1']);
    expect(app(\Modules\Ponto\Services\ApuracaoAutomatica::class)->ligada((int) $c->business_id))->toBeFalse();
    apurParametros($c, ['apuracao.conta_nova' => '1']);
    expect(app(\Modules\Ponto\Services\ApuracaoAutomatica::class)->ligada((int) $c->business_id))->toBeTrue();
});

it('UC-APUR-37: quem trabalha direto pelo almoço e sai no horário recebe a hora a mais', function () {
    $c = apurPessoa(APUR_COMERCIAL);
    apurBate($c, '2026-11-03', ['08:00' => 'ENTRADA', '17:00' => 'SAIDA']);
    apurBate($c, '2026-11-04', ['08:04' => 'ENTRADA', '17:00' => 'SAIDA']);
    apurBate($c, '2026-11-05', ['08:00' => 'ENTRADA', '12:30' => 'SAIDA', '13:00' => 'ENTRADA', '17:00' => 'SAIDA']);
    apurBate($c, '2026-11-06', ['08:00' => 'ENTRADA', '12:00' => 'SAIDA']); // só a manhã: sem extra
    $dia = fn (string $d) => ($a = apurDia($c, $d)) ? [$a->realizada_trabalhada_minutos, $a->he_diurna_minutos, $a->atraso_minutos] : null;
    expect($dia('2026-11-03'))->toBe([540, 60, 0])->and($dia('2026-11-04'))->toBe([536, 56, 0])->and($dia('2026-11-05'))->toBe([510, 30, 0])
        ->and($dia('2026-11-06'))->toBe([240, 0, 0])->and(apurDia($c, '2026-11-03')->intrajornada_violacao_minutos)->toBe(60);
});

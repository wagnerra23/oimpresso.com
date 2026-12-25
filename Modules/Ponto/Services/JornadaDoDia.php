<?php

namespace Modules\Ponto\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\Marcacao;

/**
 * Quais batidas são da jornada de um dia, e quais períodos elas formam. SÓ LEITURA.
 *
 * Dono único da regra: a apuração (`ApuracaoService`) e a presença lida por outros módulos
 * (`PresencaDoDiaService`) usam esta classe, então as duas contam o mesmo dia.
 *
 * - A jornada pertence ao dia em que COMEÇA. O turno das 22:00 às 06:00 é inteiro do dia da
 *   entrada; a saída das 06:00 não fica no dia seguinte.
 * - A batida depois da meia-noite continua a jornada anterior quando ela está aberta há no
 *   máximo 16 h, ou quando é a volta de um intervalo de até 2 h (CLT art. 71: o intervalo não
 *   passa de 2 h). Quem esqueceu a saída não puxa as batidas do dia seguinte.
 * - Com escala, a entrada um pouco antes da meia-noite de um turno que começa 00:00, ou a
 *   entrada atrasada depois da meia-noite de um turno noturno, vai para o dia do turno.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta; funciona sem sessão.
 */
class JornadaDoDia
{
    private const ABERTA_MAX_MIN = 960;   // 16 h
    private const INTERVALO_MAX_MIN = 120; // CLT art. 71
    private const ANTECEDENCIA_MAX_MIN = 120;

    /**
     * Batidas válidas da jornada do dia, em ordem (sem a anulação nem a batida anulada).
     *
     * @return Collection<int, object{id:string, tipo:string, momento:CarbonImmutable}>
     */
    public function marcacoes(int $businessId, int $colaboradorId, CarbonInterface $dia, ?int $escalaId = null): Collection
    {
        return $this->porPessoaEDia($businessId, [$colaboradorId => $escalaId], $dia, $dia)[$colaboradorId][$dia->toDateString()] ?? collect();
    }

    /**
     * As mesmas batidas de várias pessoas e dias, numa consulta só: por pessoa e por dia da jornada
     * (só os dias que têm batida).
     *
     * @param array<int, int|null> $escalas colaborador => escala
     * @return array<int, array<string, Collection<int, object{id:string, tipo:string, momento:CarbonImmutable}>>>
     */
    public function porPessoaEDia(int $businessId, array $escalas, CarbonInterface $inicio, CarbonInterface $fim): array
    {
        $de = CarbonImmutable::parse($inicio->toDateString());
        $ate = CarbonImmutable::parse($fim->toDateString());

        $anuladas = DB::table('ponto_marcacoes')
            ->where('business_id', $businessId)
            ->where('origem', Marcacao::ORIGEM_ANULACAO)
            ->whereNotNull('marcacao_anulada_id')
            ->select('marcacao_anulada_id');

        $linhas = DB::table('ponto_marcacoes')
            ->where('business_id', $businessId)
            ->whereIn('colaborador_config_id', array_keys($escalas))
            ->where('momento', '>=', $de->subDays(2)->toDateTimeString())
            ->where('momento', '<', $ate->addDays(2)->toDateTimeString())
            ->where('origem', '!=', Marcacao::ORIGEM_ANULACAO)
            ->whereNotIn('id', $anuladas)
            ->orderBy('momento')
            ->orderBy('nsr')
            ->get(['id', 'colaborador_config_id', 'tipo', 'momento'])
            ->groupBy('colaborador_config_id');

        $turnos = [];
        foreach (array_unique(array_filter($escalas)) as $escalaId) {
            $turnos[$escalaId] = $this->turnos($businessId, (int) $escalaId);
        }

        return $linhas->map(fn ($dela, $colaborador) => $this->separarPorDia($dela, $turnos[$escalas[$colaborador] ?? 0] ?? [], $de->toDateString(), $ate->toDateString()))->all();
    }

    /** @return array<string, Collection<int, object{id:string, tipo:string, momento:CarbonImmutable}>> */
    private function separarPorDia(Collection $linhas, array $turnos, string $de, string $ate): array
    {
        $dias = [];
        $jornada = null; // ['dia' => 'Y-m-d', 'ultima' => CarbonImmutable, 'aberta' => bool]
        foreach ($linhas as $l) {
            $m = (object) ['id' => $l->id, 'tipo' => $l->tipo, 'momento' => CarbonImmutable::parse($l->momento)];
            $cal = $m->momento->toDateString();
            $entrada = self::eh($m, Marcacao::TIPO_ENTRADA);

            $continua = false;
            if ($jornada !== null) {
                $passou = (int) $jornada['ultima']->diffInMinutes($m->momento);
                $continua = $entrada
                    ? ($cal === $jornada['dia'] || $passou <= self::INTERVALO_MAX_MIN)
                    : ($jornada['aberta'] ? $passou <= self::ABERTA_MAX_MIN : $passou <= self::INTERVALO_MAX_MIN);
            }

            if ($continua) {
                $pertence = $jornada['dia'];
            } else {
                $pertence = $entrada ? $this->diaDaEntrada($m->momento, $turnos) : $cal;
                $jornada = $entrada ? ['dia' => $pertence] : null;
            }
            if ($jornada !== null) {
                $jornada['ultima'] = $m->momento;
                $jornada['aberta'] = ! self::eh($m, Marcacao::TIPO_SAIDA);
            }

            if ($pertence >= $de && $pertence <= $ate) {
                $dias[$pertence] = ($dias[$pertence] ?? collect())->push($m);
            }
        }

        return $dias;
    }

    /**
     * Quantas batidas a jornada em curso já tem quando chega uma nova neste momento; zero = a nova
     * começa outra jornada. Usado para dar tipo à batida do relógio, que só traz a hora.
     */
    public function posicaoDaProxima(int $businessId, int $colaboradorId, CarbonInterface $momento): int
    {
        $momento = CarbonImmutable::parse($momento);
        foreach ([$momento->startOfDay(), $momento->startOfDay()->subDay()] as $dia) {
            $feitas = $this->marcacoes($businessId, $colaboradorId, $dia)->filter(fn ($m) => $m->momento->lt($momento));
            if ($feitas->isEmpty()) {
                continue;
            }
            $passou  = (int) $feitas->last()->momento->diffInMinutes($momento);
            $aberta  = $feitas->count() % 2 !== 0;
            $mesmoDia = $dia->isSameDay($momento);

            return ($aberta ? ($mesmoDia || $passou <= self::ABERTA_MAX_MIN) : ($mesmoDia || $passou <= self::INTERVALO_MAX_MIN))
                ? $feitas->count() : 0;
        }

        return 0;
    }

    /**
     * Períodos trabalhados [início, fim], em ordem, a partir das batidas da jornada. Vale tanto
     * ENTRADA/SAIDA repetidas (relógio que só tem dois tipos) quanto os tipos de almoço.
     *
     * Saída sem o par de volta do intervalo estende o último período: a volta esquecida é
     * sinalizada como marcação ímpar, e não some com as horas de quem trabalhou.
     *
     * @return array<int, array{0:CarbonImmutable, 1:CarbonImmutable}>
     */
    public static function periodos(Collection $marcacoes): array
    {
        $periodos = [];
        $aberto = null;
        foreach ($marcacoes as $m) {
            $quando = CarbonImmutable::parse($m->momento)->startOfMinute();
            if (in_array($m->tipo, [Marcacao::TIPO_ENTRADA, Marcacao::TIPO_ALMOCO_FIM], true)) {
                $aberto ??= $quando;
                continue;
            }
            if (! in_array($m->tipo, [Marcacao::TIPO_SAIDA, Marcacao::TIPO_ALMOCO_INICIO], true)) {
                continue;
            }
            if ($aberto !== null) {
                $periodos[] = [$aberto, $quando];
                $aberto = null;
            } elseif ($periodos !== [] && $m->tipo === Marcacao::TIPO_SAIDA) {
                $periodos[count($periodos) - 1][1] = $quando;
            }
        }

        return $periodos;
    }

    /** Une períodos que se tocam ou se cruzam, para nenhum minuto contar duas vezes. */
    public static function unir(array $periodos): array
    {
        usort($periodos, fn ($a, $b) => $a[0] <=> $b[0]);
        $unidos = [];
        foreach ($periodos as $p) {
            $n = count($unidos);
            if ($n > 0 && $p[0]->lte($unidos[$n - 1][1])) {
                if ($p[1]->gt($unidos[$n - 1][1])) {
                    $unidos[$n - 1][1] = $p[1];
                }
                continue;
            }
            $unidos[] = $p;
        }

        return $unidos;
    }

    public static function minutos(array $periodos): int
    {
        return array_sum(array_map(fn ($p) => (int) $p[0]->diffInMinutes($p[1]), $periodos));
    }

    /** Intervalos entre os períodos, em minutos, na ordem. @return array<int, int> */
    public static function intervalos(array $periodos): array
    {
        $r = [];
        for ($i = 1; $i < count($periodos); $i++) {
            $r[] = (int) $periodos[$i - 1][1]->diffInMinutes($periodos[$i][0]);
        }

        return $r;
    }

    /** Dia da jornada que começa nesta entrada, conferindo o turno da véspera e o do dia seguinte. */
    private function diaDaEntrada(CarbonImmutable $m, array $turnos): string
    {
        $hoje = $m->startOfDay();
        if ($turnos === []) {
            return $hoje->toDateString();
        }

        $janela = function (CarbonImmutable $d) use ($turnos): ?array {
            $t = $turnos[$d->dayOfWeek] ?? null;

            return $t ? self::janelaDoTurno($d, $t->hora_entrada, $t->hora_saida) : null;
        };

        $deHoje = $janela($hoje);
        $longeDoTurnoDeHoje = $deHoje === null || abs($m->diffInMinutes($deHoje[0], false)) > self::ANTECEDENCIA_MAX_MIN;

        $amanha = $janela($hoje->addDay());
        if ($longeDoTurnoDeHoje && $amanha && $m->diffInMinutes($amanha[0], false) <= self::ANTECEDENCIA_MAX_MIN) {
            return $hoje->addDay()->toDateString();
        }
        $ontem = $janela($hoje->subDay());
        if ($longeDoTurnoDeHoje && $ontem && $m->lt($ontem[1])) {
            return $hoje->subDay()->toDateString();
        }

        return $hoje->toDateString();
    }

    /** Início e fim do turno num dia; a saída menor ou igual à entrada é do dia seguinte. */
    public static function janelaDoTurno(CarbonInterface $dia, string $entrada, string $saida): array
    {
        $d = $dia->toDateString();
        $ini = CarbonImmutable::parse("{$d} {$entrada}");
        $fim = CarbonImmutable::parse("{$d} {$saida}");

        return [$ini, $fim->lte($ini) ? $fim->addDay() : $fim];
    }

    /** @return array<int, object> turno por dia da semana (0 = domingo) */
    private function turnos(int $businessId, int $escalaId): array
    {
        $linhas = DB::table('ponto_escala_turnos as t')
            ->join('ponto_escalas as e', 'e.id', '=', 't.escala_id')
            ->where('e.business_id', $businessId)
            ->where('t.escala_id', $escalaId)
            ->orderByDesc('t.id')
            ->get(['t.dia_semana', 't.hora_entrada', 't.hora_saida', 'e.tipo']);

        // 12x36 tem um horário só, que vale em qualquer dia da semana.
        return $linhas->isNotEmpty() && $linhas->last()->tipo === 'ESCALA_12X36'
            ? array_fill(0, 7, $linhas->last())
            : $linhas->keyBy('dia_semana')->all();
    }

    private static function eh(object $m, string $tipo): bool
    {
        return $m->tipo === $tipo;
    }
}

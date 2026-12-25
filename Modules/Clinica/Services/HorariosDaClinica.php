<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Membro;

/**
 * Horário de trabalho, feriado, férias e intervalo. Com a função `horarios` ligada, a agenda recusa o
 * que cai fora. Profissional sem horário cadastrado não é travado: a regra vale para quem a preencheu.
 */
final class HorariosDaClinica
{
    /** Feriados nacionais de data fixa (Leis 662/1949, 6.802/1980 e 14.759/2023), mês-dia. */
    private const NACIONAIS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    /** Por que este horário não pode ser marcado, ou null se pode. */
    public function impedimento(int $businessId, ?int $userId, Carbon $inicio, int $duracao, ?int $unidadeId = null): ?string
    {
        if (! $this->funcoes->ligada($businessId, 'clinica', 'horarios')) {
            return null;
        }
        $fim = $inicio->copy()->addMinutes($duracao);
        if ($this->funcoes->ajuste($businessId, 'clinica', 'horarios', 'feriados_nacionais') && self::feriadoNacional($inicio)) {
            return 'Neste dia é feriado nacional.';
        }
        $bloqueio = DB::table('clinica_bloqueios')->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereNull('user_id')->when($userId !== null, fn ($w) => $w->orWhere('user_id', $userId)))
            ->where('inicio', '<', $fim)->where('fim', '>', $inicio)->orderBy('inicio')->first(['tipo', 'motivo', 'user_id']);
        if ($bloqueio !== null) {
            $nome = ['feriado' => 'feriado', 'ferias' => 'férias', 'intervalo' => 'intervalo', 'outro' => 'bloqueio'][$bloqueio->tipo];

            return ($bloqueio->user_id === null ? 'A clínica não atende neste horário' : 'Essa pessoa não atende neste horário').": {$nome}".($bloqueio->motivo ? " ({$bloqueio->motivo})" : '').'.';
        }
        if ($userId === null) {
            return null;
        }
        $semana = DB::table('clinica_horarios')->where('business_id', $businessId)->where('user_id', $userId)->get(['dia_semana', 'inicio', 'fim', 'unidade_id']);
        if ($semana->isEmpty()) {
            return null;
        }
        $de = $inicio->format('H:i:s');
        $ate = $fim->isSameDay($inicio) ? $fim->format('H:i:s') : '24:00:00';
        $cabe = $semana->contains(fn ($h) => (int) $h->dia_semana === $inicio->dayOfWeek && $h->inicio <= $de && $h->fim >= $ate
            && ($unidadeId === null || $h->unidade_id === null || (int) $h->unidade_id === $unidadeId));

        return $cabe ? null : 'Este horário está fora do expediente dessa pessoa.';
    }

    /** @param  list<array{dia_semana: int, inicio: string, fim: string, unidade_id?: int|null}>  $faixas */
    public function definirSemana(int $businessId, int $userId, array $faixas): void
    {
        if (! Membro::query()->where('business_id', $businessId)->where('user_id', $userId)->exists()) {
            throw new DomainException('Escolha uma pessoa da equipe.');
        }
        usort($faixas, fn ($a, $b) => [$a['dia_semana'], $a['inicio']] <=> [$b['dia_semana'], $b['inicio']]);
        $anterior = null;
        foreach ($faixas as $f) {
            if ($f['dia_semana'] < 0 || $f['dia_semana'] > 6 || $f['inicio'] >= $f['fim']) {
                throw new DomainException('Confira os horários: o fim precisa ser depois do começo.');
            }
            if ($anterior !== null && $anterior['dia_semana'] === $f['dia_semana'] && $f['inicio'] < $anterior['fim']) {
                throw new DomainException('Há duas faixas de horário que se cruzam no mesmo dia.');
            }
            $anterior = $f;
        }
        DB::transaction(function () use ($businessId, $userId, $faixas) {
            DB::table('clinica_horarios')->where('business_id', $businessId)->where('user_id', $userId)->delete();
            foreach ($faixas as $f) {
                DB::table('clinica_horarios')->insert(['business_id' => $businessId, 'user_id' => $userId, 'dia_semana' => $f['dia_semana'],
                    'inicio' => $f['inicio'], 'fim' => $f['fim'], 'unidade_id' => $f['unidade_id'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /**
     * Troca só os dias marcados e mantém os outros.
     *
     * @param  list<int>  $dias
     * @param  list<array{inicio: string, fim: string}>  $turnos
     */
    public function definirDias(int $businessId, int $userId, array $dias, array $turnos): void
    {
        if ($dias === []) {
            throw new DomainException('Marque pelo menos um dia da semana.');
        }
        $faixas = DB::table('clinica_horarios')->where('business_id', $businessId)->where('user_id', $userId)->whereNotIn('dia_semana', $dias)->get()
            ->map(fn ($h) => ['dia_semana' => (int) $h->dia_semana, 'inicio' => substr($h->inicio, 0, 5), 'fim' => substr($h->fim, 0, 5), 'unidade_id' => $h->unidade_id])->all();
        foreach ($dias as $d) {
            foreach ($turnos as $t) {
                $faixas[] = ['dia_semana' => $d] + $t;
            }
        }
        $this->definirSemana($businessId, $userId, $faixas);
    }

    /**
     * Fecha um período para a clínica (sem pessoa) ou para alguém da equipe. Consulta já marcada no
     * período não some: a lista volta para a recepção remarcar.
     *
     * @return array{id: int, marcadas: list<int>}
     */
    public function bloquear(int $businessId, int $autorId, ?int $userId, Carbon $inicio, Carbon $fim, string $tipo, ?string $motivo): array
    {
        if ($fim->lte($inicio)) {
            throw new DomainException('O fim precisa ser depois do começo.');
        }
        if (! in_array($tipo, ['feriado', 'ferias', 'intervalo', 'outro'], true)) {
            throw new DomainException('Escolha o tipo do bloqueio.');
        }
        if ($userId !== null && ! Membro::query()->where('business_id', $businessId)->where('user_id', $userId)->exists()) {
            throw new DomainException('Escolha uma pessoa da equipe.');
        }
        $id = (int) DB::table('clinica_bloqueios')->insertGetId(['business_id' => $businessId, 'user_id' => $userId, 'inicio' => $inicio, 'fim' => $fim,
            'tipo' => $tipo, 'motivo' => $motivo, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        $marcadas = DB::table('clinica_consultas')->where('business_id', $businessId)->where('situacao', 'marcada')
            ->when($userId !== null, fn ($q) => $q->where('profissional_user_id', $userId))
            ->where('inicio', '<', $fim)->where('inicio', '>', $inicio->copy()->subHours(8))->get(['id', 'inicio', 'duracao_min'])
            ->filter(fn ($c) => Carbon::parse($c->inicio)->addMinutes((int) $c->duracao_min)->gt($inicio))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

        return ['id' => $id, 'marcadas' => $marcadas];
    }

    public function desbloquear(int $businessId, int $id): void
    {
        DB::table('clinica_bloqueios')->where('business_id', $businessId)->where('id', $id)->delete();
    }

    /** Minutos de expediente de cada pessoa no período, já sem feriado e bloqueio. @return array<int, int> */
    public function minutosDisponiveis(int $businessId, Carbon $de, Carbon $ate, ?int $unidadeId = null): array
    {
        $semana = DB::table('clinica_horarios')->where('business_id', $businessId)
            ->when($unidadeId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unidade_id')->orWhere('unidade_id', $unidadeId)))->get();
        $bloqueios = DB::table('clinica_bloqueios')->where('business_id', $businessId)->where('inicio', '<', $ate->copy()->endOfDay())->where('fim', '>', $de->copy()->startOfDay())->get();
        $feriados = (bool) $this->funcoes->ajuste($businessId, 'clinica', 'horarios', 'feriados_nacionais');
        $out = [];
        for ($dia = $de->copy()->startOfDay(); $dia->lte($ate); $dia->addDay()) {
            if ($feriados && self::feriadoNacional($dia)) {
                continue;
            }
            foreach ($semana->where('dia_semana', $dia->dayOfWeek) as $h) {
                $ini = $dia->copy()->setTimeFromTimeString($h->inicio);
                $fim = $dia->copy()->setTimeFromTimeString($h->fim);
                $fora = [];
                foreach ($bloqueios as $b) {
                    if ($b->user_id === null || (int) $b->user_id === (int) $h->user_id) {
                        $x = max($ini->timestamp, Carbon::parse($b->inicio)->timestamp);
                        $y = min($fim->timestamp, Carbon::parse($b->fim)->timestamp);
                        if ($y > $x) {
                            $fora[] = [$x, $y];
                        }
                    }
                }
                // Bloqueios que se cruzam contam uma vez só.
                sort($fora);
                $tirar = 0;
                $limite = 0;
                foreach ($fora as [$x, $y]) {
                    $x = max($x, $limite);
                    if ($y > $x) {
                        $tirar += $y - $x;
                        $limite = $y;
                    }
                }
                $out[(int) $h->user_id] = ($out[(int) $h->user_id] ?? 0) + intdiv($fim->timestamp - $ini->timestamp - $tirar, 60);
            }
        }

        return $out;
    }

    public static function feriadoNacional(Carbon $dia): bool
    {
        if (in_array($dia->format('m-d'), self::NACIONAIS, true)) {
            return true;
        }
        $a = $dia->year;
        $g = $a % 19;
        $c = intdiv($a, 100);
        $h = (19 * $g + $c - intdiv($c, 4) - intdiv($c - intdiv($c + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($c % 4) + 2 * intdiv($a % 100, 4) - $h - ($a % 100) % 4) % 7;
        $m = intdiv($g + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return $dia->isSameDay(Carbon::create($a, intdiv($n, 31), $n % 31 + 1)->subDays(2)); // Sexta-feira Santa
    }
}

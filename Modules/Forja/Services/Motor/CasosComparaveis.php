<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Os casos que podem ser comparados com o grupo de controle (ADR 0496 item 5).
 *
 * Tratado = TODO caso que o sorteio deu ao motor, aprovado ou não. Contar só os aprovados escolhe os
 * melhores casos e inventa ganho: o controle não passa por essa escolha.
 *
 * O ciclo marca a tarefa que entrou no sorteio com `explicacao.comparavel` = dias até o mesmo caso
 * poder contar de novo. Tarefa sem a marca (criada antes da regra, pedida pelo dono, ou de ação sem
 * grupo de controle) fica fora. Proposta que expirou volta à lista em 7 dias e o controle só em 14:
 * sem {@see self::umaPorCaso()} o mesmo pagamento contaria duas vezes do lado do motor.
 */
final class CasosComparaveis
{
    public const MARCA = 'comparavel';

    /** Quanto olhar para trás para saber se o caso já contou numa proposta anterior. */
    private const DIAS_ATRAS = 90;

    /**
     * Casos medidos de `$de` a `$ate` (inclusive), um por caso.
     *
     * @return list<array{acao: string, chave: string, ciclo: string, intervalo: int, grupo: string, sucesso: bool, rs: float, medido_em: string}>
     */
    public static function ler(int $businessId, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $resultados = Resultado::query()
            ->where('business_id', $businessId)
            ->whereDate('medido_em', '>=', $de->subDays(self::DIAS_ATRAS)->toDateString())
            ->whereDate('medido_em', '<=', $ate->toDateString())
            ->orderBy('id')
            ->get(['id', 'tarefa_id', 'sucesso', 'rs_recuperado', 'medido_em', 'dados']);

        $casos = [];
        foreach ($resultados->chunk(500) as $lote) {
            $tarefas = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereIn('id', $lote->pluck('tarefa_id')->all())
                ->get(['id', 'acao_tipo', 'chave', 'ciclo_data', 'grupo', 'explicacao'])
                ->keyBy('id');
            foreach ($lote as $r) {
                $t = $tarefas->get($r->tarefa_id);
                $intervalo = (int) ($t?->explicacao[self::MARCA] ?? 0);
                if ($t === null || $intervalo <= 0) {
                    continue;
                }
                $casos[] = [
                    'acao' => (string) $t->acao_tipo, 'chave' => (string) $t->chave,
                    'ciclo' => $t->ciclo_data->toDateString(), 'intervalo' => $intervalo,
                    'grupo' => (string) $t->grupo, 'sucesso' => (bool) $r->sucesso,
                    'rs' => (float) $r->rs_recuperado, 'medido_em' => $r->medido_em->toDateString(),
                    'baixas' => self::baixasDe($r->dados),
                ];
            }
        }

        $inicio = $de->toDateString();

        return array_values(array_filter(self::semBaixaRepetida(self::umaPorCaso($casos)), static fn (array $c): bool => $c['medido_em'] >= $inicio));
    }

    /**
     * Fica a primeira proposta de cada caso; as seguintes só contam depois do intervalo.
     *
     * @template T of array{acao: string, chave: string, ciclo: string, intervalo: int}
     *
     * @param  list<T>  $casos
     * @return list<T>
     */
    public static function umaPorCaso(array $casos): array
    {
        usort($casos, static fn (array $a, array $b): int => $a['ciclo'] <=> $b['ciclo']);
        $ultimo = [];
        $ficam = [];
        foreach ($casos as $c) {
            $k = $c['acao'].'|'.$c['chave'];
            $dia = new \DateTimeImmutable($c['ciclo']);
            if (isset($ultimo[$k]) && $ultimo[$k]->diff($dia)->days < $c['intervalo']) {
                continue;
            }
            $ultimo[$k] = $dia;
            $ficam[] = $c;
        }

        return $ficam;
    }

    /**
     * As baixas guardadas com o resultado: id da baixa => quanto dela contou.
     *
     * @param  array<string, mixed>|null  $dados
     * @return array<int|string, float>
     */
    public static function baixasDe(?array $dados): array
    {
        $baixas = $dados['baixas'] ?? [];

        return is_array($baixas) ? array_map(static fn (mixed $v): float => is_numeric($v) ? (float) $v : 0.0, $baixas) : [];
    }

    /**
     * O mesmo pagamento conta uma vez só, no primeiro caso medido: o cliente lembrado antes do vencimento e cobrado
     * depois pagou uma vez, não duas. O que as ações somam nunca passa do que entrou no caixa.
     *
     * Só nos casos do motor. Tirar do controle faria o controle parecer pior e o ganho parecer maior.
     * Resultado medido antes de guardar as baixas fica como estava.
     *
     * @template T of array{grupo: string, rs: float, medido_em: string, ciclo: string, baixas?: array<int|string, float|int>}
     *
     * @param  list<T>  $casos
     * @return list<T>
     */
    public static function semBaixaRepetida(array $casos): array
    {
        usort($casos, static fn (array $a, array $b): int => [$a['medido_em'], $a['ciclo']] <=> [$b['medido_em'], $b['ciclo']]);
        $contado = [];
        foreach ($casos as $i => $c) {
            if ($c['grupo'] === Tarefa::GRUPO_CONTROLE) {
                continue;
            }
            foreach ($c['baixas'] ?? [] as $id => $valor) {
                $repetido = min((float) $valor, $contado[$id] ?? 0.0);
                $casos[$i]['rs'] = round(max(0.0, $casos[$i]['rs'] - $repetido), 2);
                $contado[$id] = max((float) $valor, $contado[$id] ?? 0.0);
            }
        }

        return $casos;
    }

    /**
     * Soma por ação e grupo.
     *
     * @param  list<array{acao: string, grupo: string, sucesso: bool, rs: float}>  $casos
     * @return array<string, array{tratado: array{n: int, ok: int, rs: float}, controle: array{n: int, ok: int, rs: float}}>
     */
    public static function porAcao(array $casos): array
    {
        $soma = [];
        foreach ($casos as $c) {
            $g = $c['grupo'] === Tarefa::GRUPO_CONTROLE ? 'controle' : 'tratado';
            $soma[$c['acao']] ??= ['tratado' => ['n' => 0, 'ok' => 0, 'rs' => 0.0], 'controle' => ['n' => 0, 'ok' => 0, 'rs' => 0.0]];
            $soma[$c['acao']][$g]['n']++;
            $soma[$c['acao']][$g]['ok'] += $c['sucesso'] ? 1 : 0;
            $soma[$c['acao']][$g]['rs'] += $c['rs'];
        }
        ksort($soma);

        return $soma;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fibromialgia;

use Carbon\CarbonImmutable;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\Questionnaire;
use Modules\Fisio\Services\Questionarios\CatalogoQuestionarios;

/**
 * Kit de avaliação de fibromialgia (US-FISIO-080; ADR 0461): FIQR, TSK, PSFS, END (EVA), TC6,
 * sentar e levantar em 30 s e TUG, cada um com o escore calculado no servidor
 * (PontuacaoQuestionario) e posto nos marcos T0, T4 e T12 semanas para o gráfico da ficha.
 *
 * Marcos, por instrumento: T0 = primeira resposta; T4 = a resposta mais perto de T0 + 28 dias,
 * entre 21 e 35 dias; T12 = a mais perto de T0 + 84 dias, entre 70 e 98 dias. Sem resposta na
 * janela, o marco fica vazio — o kit não inventa ponto.
 *
 * Só números: sem "melhorou", sem faixa de gravidade (ADR 0437 §5). O FIQR vem da resposta que o
 * Fisio já guarda até o LinhaCuidado publicar o instrumento comum (US-LC-003).
 */
class KitAvaliacao
{
    /** @var array<string, array{alvo: int, de: int, ate: int}> dias desde o T0 */
    public const MARCOS = [
        't0' => ['alvo' => 0, 'de' => 0, 'ate' => 0],
        't4' => ['alvo' => 28, 'de' => 21, 'ate' => 35],
        't12' => ['alvo' => 84, 'de' => 70, 'ate' => 98],
    ];

    /**
     * @return list<array{codigo: string, nome: string, direcao: ?string, faixa: ?array, unidade: ?string, liberado: bool, marcos: array<string, array{data: string, escore: float, dias: int}|null>}>
     */
    public function doPaciente(Patient $paciente): array
    {
        $respostas = Questionnaire::query()
            ->where('patient_id', $paciente->id)
            ->whereIn('instrument', CatalogoQuestionarios::KIT_FIBROMIALGIA)
            ->whereNotNull('score')
            ->orderBy('answered_at')->orderBy('id')
            ->get(['instrument', 'score', 'answered_at'])
            ->groupBy('instrument');

        $saida = [];
        foreach (CatalogoQuestionarios::KIT_FIBROMIALGIA as $codigo) {
            $def = CatalogoQuestionarios::definicao($codigo) ?? [];
            $lista = ($respostas[$codigo] ?? collect())
                ->map(fn (Questionnaire $q) => ['data' => $q->answered_at->toDateString(), 'escore' => (float) $q->score])
                ->values()->all();
            $saida[] = [
                'codigo' => $codigo,
                'nome' => (string) ($def['nome'] ?? $codigo),
                'direcao' => $def['direcao'] ?? null,
                'faixa' => $def['faixa_escore'] ?? null,
                'unidade' => $def['unidade'] ?? null,
                'liberado' => CatalogoQuestionarios::disponivel($codigo),
                'marcos' => self::marcos($lista),
            ];
        }

        return $saida;
    }

    /**
     * @param  list<array{data: string, escore: float}>  $respostas  em ordem de data
     * @return array<string, array{data: string, escore: float, dias: int}|null>
     */
    public static function marcos(array $respostas): array
    {
        $vazio = array_fill_keys(array_keys(self::MARCOS), null);
        if ($respostas === []) {
            return $vazio;
        }
        usort($respostas, fn (array $a, array $b) => strcmp($a['data'], $b['data']));
        $t0 = CarbonImmutable::parse($respostas[0]['data'])->startOfDay();

        $saida = $vazio;
        foreach (self::MARCOS as $marco => $j) {
            $melhor = null;
            foreach ($respostas as $r) {
                $dias = (int) $t0->diffInDays(CarbonImmutable::parse($r['data'])->startOfDay());
                if ($dias < $j['de'] || $dias > $j['ate']) {
                    continue;
                }
                // Mais perto do alvo; empate fica com a mais recente (a última medida do dia/janela).
                if ($melhor === null || abs($dias - $j['alvo']) <= abs($melhor['dias'] - $j['alvo'])) {
                    $melhor = ['data' => $r['data'], 'escore' => (float) $r['escore'], 'dias' => $dias];
                }
                if ($marco === 't0') {
                    break;
                }
            }
            $saida[$marco] = $melhor;
        }

        return $saida;
    }
}
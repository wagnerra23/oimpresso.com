<?php

declare(strict_types=1);

namespace Modules\Nutricao\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Nutricao\Entities\PlanoAlimentar;

/**
 * Soma os nutrientes do plano com a tabela de alimentos que a clínica importou. O que não está na
 * tabela, ou não tem a porção em gramas, aparece como "sem cálculo": o total nunca finge estar completo.
 */
final class CalculoDoPlano
{
    public const NUTRIENTES = ['kcal' => 'Energia (kcal)', 'carboidrato' => 'Carboidrato (g)', 'proteina' => 'Proteína (g)', 'gordura' => 'Gordura (g)', 'fibra' => 'Fibra (g)'];

    private const COLUNAS = ['nome' => ['nome', 'alimento', 'descricao', 'descrição'], 'kcal' => ['kcal', 'energia', 'energia (kcal)', 'energia_kcal'], 'carboidrato' => ['carboidrato', 'carboidrato (g)', 'carboidrato_g'],
        'proteina' => ['proteina', 'proteína', 'proteína (g)', 'proteina (g)', 'proteina_g'], 'gordura' => ['gordura', 'lipideos', 'lipídeos', 'lipídeos (g)', 'lipideos_g'], 'fibra' => ['fibra', 'fibra alimentar', 'fibra (g)', 'fibra_g']];

    /** @return array{linhas: list<array<string, mixed>>, total: array<string, float>, sem_calculo: list<string>} */
    public function doPlano(PlanoAlimentar $plano, string $fonte): array
    {
        $tabela = [];
        foreach (DB::table('nut_alimentos')->where('business_id', (int) $plano->business_id)->where('fonte', $fonte)->get() as $a) {
            $tabela[self::chave((string) $a->nome)] = $a;
        }
        $linhas = [];
        $sem = [];
        $total = array_fill_keys(array_keys(self::NUTRIENTES), 0.0);
        foreach ((array) $plano->refeicoes as $r) {
            foreach ((array) data_get($r, 'itens', []) as $i) {
                $a = $tabela[self::chave((string) $i['alimento'])] ?? null;
                $g = self::gramas((string) $i['porcao']);
                if ($a === null || $g === null) {
                    $sem[] = $i['alimento'].' ('.$i['porcao'].')'.($a === null ? ': fora da tabela' : ': porção sem gramas');

                    continue;
                }
                $l = ['refeicao' => (string) $r['refeicao'], 'alimento' => (string) $a->nome, 'gramas' => $g];
                foreach ($total as $n => $_) {
                    if ($a->{$n} === null) {
                        $l[$n] = null;
                        $sem[] = $a->nome.': a tabela não informa '.mb_strtolower(self::NUTRIENTES[$n]);

                        continue;
                    }
                    $l[$n] = round((float) $a->{$n} * $g / 100, 1);
                    $total[$n] += (float) $a->{$n} * $g / 100;
                }
                $linhas[] = $l;
            }
        }

        return ['linhas' => $linhas, 'total' => array_map(fn ($v) => round($v, 1), $total), 'sem_calculo' => array_values(array_unique($sem))];
    }

    /** "120 g", "120g", "0,5 kg" ou "2 colheres (30 g)". Medida caseira sem gramas não se adivinha. */
    public static function gramas(string $porcao): ?float
    {
        if (! preg_match('/(\d+(?:[.,]\d+)?)\s*(kg|g|gramas?)\b/iu', $porcao, $m)) {
            return null;
        }

        return (float) str_replace(',', '.', $m[1]) * (mb_strtolower($m[2]) === 'kg' ? 1000 : 1);
    }

    /** Importa a tabela da clínica (CSV, valores por 100 g). Repetir atualiza, não duplica. */
    public function importar(int $businessId, string $fonte, string $csv): int
    {
        $fonte = trim($fonte);
        if ($fonte === '') {
            throw new DomainException('Informe de onde é a tabela, para sair junto do cálculo.');
        }
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $linhas = array_values(array_filter(preg_split('/\R/', ltrim($csv, "\xEF\xBB\xBF")) ?: [], fn ($l) => trim($l) !== ''));
        $sep = substr_count($linhas[0] ?? '', ';') >= substr_count($linhas[0] ?? '', ',') ? ';' : ',';
        $cab = array_map(fn ($c) => mb_strtolower(trim((string) $c)), str_getcsv($linhas[0] ?? '', $sep, '"', ''));
        $pos = [];
        foreach (self::COLUNAS as $campo => $nomes) {
            foreach ($cab as $i => $c) {
                in_array($c, $nomes, true) && $pos[$campo] ??= $i;
            }
        }
        if (! isset($pos['nome'], $pos['kcal'])) {
            throw new DomainException('A primeira linha precisa ter as colunas nome e kcal.');
        }
        $dados = [];
        foreach (array_slice($linhas, 1) as $l) {
            $v = str_getcsv($l, $sep, '"', '');
            $nome = mb_substr(trim((string) ($v[$pos['nome']] ?? '')), 0, 191);
            if ($nome === '') {
                continue;
            }
            $x = ['business_id' => $businessId, 'nome' => $nome, 'fonte' => mb_substr($fonte, 0, 60), 'created_at' => now(), 'updated_at' => now()];
            foreach (array_keys(self::NUTRIENTES) as $n) {
                $t = str_replace(',', '.', trim((string) ($v[$pos[$n] ?? -1] ?? '')));
                $x[$n] = is_numeric($t) && (float) $t >= 0 ? round((float) $t, 3) : (mb_strtolower($t) === 'tr' ? 0 : null); // "Tr" = traço
            }
            $dados[mb_strtolower($nome)] = $x;
        }
        DB::transaction(function () use ($dados) {
            foreach (array_chunk(array_values($dados), 500) as $lote) {
                DB::table('nut_alimentos')->upsert($lote, ['business_id', 'nome', 'fonte'], [...array_keys(self::NUTRIENTES), 'updated_at']);
            }
        });

        return count($dados);
    }

    private static function chave(string $s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($s))));
    }
}

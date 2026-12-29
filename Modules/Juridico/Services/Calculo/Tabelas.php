<?php

namespace Modules\Juridico\Services\Calculo;

/**
 * Lê as tabelas oficiais versionadas em Modules/Juridico/Database/Data/calculo/ (teto, salário mínimo, índices de
 * correção, tábuas do IBGE, parâmetros da EC 103). Puro: só require de arquivos PHP que devolvem array.
 * Competência = 'AAAA-MM'. Dado que falta → DadoOficialAusente.
 */
final class Tabelas
{
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly ?string $pasta = null) {}

    /** @return array<string, mixed> */
    public function arquivo(string $nome): array
    {
        return $this->cache[$nome] ??= $this->carregar($nome);
    }

    /** @return array<string, mixed> Arquivo ausente falha alto (DadoOficialAusente), nunca devolve vazio. */
    private function carregar(string $nome): array
    {
        $caminho = ($this->pasta ?? dirname(__DIR__, 2).'/Database/Data/calculo').'/'.$nome.'.php';
        if (! is_file($caminho)) {
            throw DadoOficialAusente::de("arquivo de dados {$nome}.php");
        }

        return (array) require $caminho;
    }

    /** @return array<string, mixed> */
    public function regras(): array
    {
        return $this->arquivo('regras_ec103');
    }

    public function teto(string $competencia): float
    {
        return $this->vigente((array) $this->arquivo('teto_e_minimo')['teto'], $competencia, 'teto do RGPS');
    }

    public function salarioMinimo(string $competencia): float
    {
        return $this->vigente((array) $this->arquivo('teto_e_minimo')['salario_minimo'], $competencia, 'salário mínimo');
    }

    /** Variação % do índice de correção do mês e o nome do índice. @return array{0: float, 1: string} */
    public function indiceMensal(string $competencia): array
    {
        $mensal = (array) $this->arquivo('indices_correcao')['mensal'];
        if (! isset($mensal[$competencia])) {
            throw DadoOficialAusente::de("índice de correção dos salários de contribuição de {$competencia}");
        }

        return [(float) $mensal[$competencia][0], (string) $mensal[$competencia][1]];
    }

    /**
     * Fator acumulado de correção do salário da competência para um benefício com DIB no mês $mesDib
     * (Decreto 3.048 art. 33): Π(1 + i) de $competencia até o mês anterior à DIB; abaixo de 1 fica 1; 6 casas.
     * Usa as tabelas oficiais do MPS (correcao_oficial.php): a da própria DIB quando existe; senão a razão entre
     * fatores da tabela oficial mais recente (o mesmo encadeamento oficial); só depois dela entra o INPC publicado.
     *
     * @return array{fator: float, fonte: string}
     */
    public function fatorCorrecao(string $competencia, string $mesDib): array
    {
        if ($competencia >= $mesDib) {
            return ['fator' => 1.0, 'fonte' => 'competência da DIB ou posterior: sem correção'];
        }
        $oficial = (array) ($this->arquivo('correcao_oficial')['tabelas'] ?? []);
        if (isset($oficial[$mesDib])) {
            $fatores = (array) $oficial[$mesDib]['fatores'];
            if (! isset($fatores[$competencia])) {
                throw DadoOficialAusente::de("fator da competência {$competencia} na tabela oficial da DIB {$mesDib}");
            }

            return ['fator' => (float) $fatores[$competencia], 'fonte' => (string) $oficial[$mesDib]['fonte']];
        }
        ksort($oficial);
        $ref = array_key_last($oficial);
        if ($ref !== null && $mesDib < $ref) {
            // DIB anterior: encadeia pela PRIMEIRA tabela posterior à DIB, não pela mais recente. Cada tabela
            // é a anterior × INPC arredondada a 6 casas; encadear por uma tabela mais distante acumula esse
            // arredondamento (medido em 2026-12-18: pela de 12/2026 a DIB 10/2026 erra 114 competências na
            // 6ª casa contra a Portaria 1.458; pela de 11/2026, nenhuma).
            foreach (array_keys($oficial) as $k) {
                if ($k > $mesDib) {
                    $ref = $k;
                    break;
                }
            }
        }
        if ($ref !== null) {
            $fatores = (array) $oficial[$ref]['fatores'];
            $fonte = (string) $oficial[$ref]['fonte'];
            if ($mesDib < $ref && isset($fatores[$competencia], $fatores[$mesDib])) {
                $p = (float) $fatores[$competencia] / (float) $fatores[$mesDib];

                return ['fator' => round(max(1.0, $p), 6), 'fonte' => "encadeamento da tabela oficial ({$fonte})"];
            }
            if ($mesDib > $ref && isset($fatores[$competencia])) {
                $p = (float) $fatores[$competencia] * $this->produtoIndices($ref, $mesDib);

                return ['fator' => round(max(1.0, $p), 6), 'fonte' => "tabela oficial ({$fonte}) × INPC publicado até a DIB"];
            }
        }

        return ['fator' => round(max(1.0, $this->produtoIndices($competencia, $mesDib)), 6), 'fonte' => 'série derivada (indices_correcao.php)'];
    }

    /** Π(1 + i) dos índices mensais de $de até o mês anterior a $ate. */
    private function produtoIndices(string $de, string $ate): float
    {
        $p = 1.0;
        for ($c = $de; $c < $ate; $c = Tempo::proximaCompetencia($c)) {
            [$pct] = $this->indiceMensal($c);
            $p *= 1 + $pct / 100;
        }

        return $p;
    }

    /**
     * Expectativa de sobrevida (Es) na idade inteira, pela tábua vigente na data da DIB: tábua do ano A vale de
     * 01/12/(A+1) a 30/11/(A+2).
     *
     * @return array{es: float, tabua: int}
     */
    public function expectativaSobrevida(string $dib, int $idade): array
    {
        [$a, $m] = array_map('intval', explode('-', substr($dib, 0, 7)));
        $ano = $m === 12 ? $a - 1 : $a - 2;
        $tabuas = (array) $this->arquivo('tabuas_mortalidade')['tabuas'];
        $idadeTabela = min($idade, 80);
        if (! isset($tabuas[$ano][$idadeTabela])) {
            throw DadoOficialAusente::de("expectativa de sobrevida aos {$idade} anos na Tábua Completa de Mortalidade IBGE {$ano} (vigente na DIB {$dib})");
        }

        return ['es' => (float) $tabuas[$ano][$idadeTabela], 'tabua' => $ano];
    }

    /** @param array<string, float|int> $serie */
    private function vigente(array $serie, string $competencia, string $nome): float
    {
        ksort($serie);
        $valor = null;
        foreach ($serie as $desde => $v) {
            if ($desde <= $competencia) {
                $valor = (float) $v;
            }
        }
        if ($valor === null) {
            throw DadoOficialAusente::de("{$nome} da competência {$competencia}");
        }

        return $valor;
    }
}

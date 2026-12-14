<?php

namespace Modules\Juridico\Services\Calculo;

/**
 * Coeficientes, limites e RMI (US-JURIDICO-009). Cada método devolve o valor e a memória (passos).
 *
 *  - EC 103 art. 26 §2º/§5º: 60% + 2 pontos por ano completo acima de 20 (H) / 15 (M);
 *  - art. 26 §3º: 100% no art. 20 e na incapacidade permanente acidentária (§3º II);
 *  - art. 26 §6º: descarte dos salários que reduzem o valor, mantido o tempo mínimo — o tempo descartado não conta
 *    para nada (1 competência = 30 dias de tempo);
 *  - Lei 8.213 arts. 29 §2º e 33: SB e RMI nunca abaixo do salário mínimo nem acima do teto do mês da DIB;
 *  - Lei 8.213 art. 61 e art. 29 §10: incapacidade temporária = 91% do SB, limitada à média dos 12 últimos SC;
 *  - LC 142 art. 8º: 100% por tempo; 70% + 1% por grupo de 12 contribuições (até 100%) por idade;
 *  - Lei 8.213 art. 50 (idade, antes da EC): 70% + 1% por grupo de 12 contribuições, até 100%.
 */
final class RendaMensalInicial
{
    public function __construct(private readonly Tabelas $tabelas) {}

    /** @return array{coeficiente: float, passos: list<string>} */
    public function coeficienteEc103(string $sexo, int $diasDeContribuicao): array
    {
        $p = $this->tabelas->regras()['coeficiente'];
        $isentos = (int) $p['anos_isentos'][strtoupper($sexo)];
        $anos = intdiv($diasDeContribuicao, 365);
        $extra = max(0, $anos - $isentos);
        $c = round((float) $p['base'] + $extra * (float) $p['por_ano'], 4);

        return ['coeficiente' => $c, 'passos' => [sprintf('Coeficiente: 60%% + 2%% × %d ano(s) acima de %d = %s%%', $extra, $isentos, self::pct($c))]];
    }

    /** @return array{coeficiente: float, passos: list<string>} */
    public function coeficientePorGrupos(int $contribuicoes, float $base, float $porGrupo, float $max, string $rotulo): array
    {
        $grupos = intdiv($contribuicoes, 12);
        $c = round(min($max, $base + $grupos * $porGrupo), 4);

        return ['coeficiente' => $c, 'passos' => [sprintf('%s: %s%% + 1%% × %d grupo(s) de 12 contribuições = %s%%', $rotulo, self::pct($base), $grupos, self::pct($c))]];
    }

    /** SB limitado ao piso e ao teto do mês da DIB (art. 29 §2º). @return array{sb: float, passos: list<string>} */
    public function limitarSb(float $media, string $dib): array
    {
        $mes = substr($dib, 0, 7);
        $min = $this->tabelas->salarioMinimo($mes);
        $teto = $this->tabelas->teto($mes);
        $sb = min(max($media, $min), $teto);
        $passos = [sprintf('Média %s; SB entre o mínimo %s e o teto %s de %s = %s', self::r($media), self::r($min), self::r($teto), $mes, self::r($sb))];

        return ['sb' => $sb, 'passos' => $passos];
    }

    /** RMI = SB × coeficiente × fator, com piso e teto do mês da DIB (art. 33). @return array{rmi: float, bruta: float, piso: float, teto: float, passos: list<string>} */
    public function rmi(float $sb, float $coeficiente, string $dib, float $fator = 1.0): array
    {
        $mes = substr($dib, 0, 7);
        $min = $this->tabelas->salarioMinimo($mes);
        $teto = $this->tabelas->teto($mes);
        $bruta = SalarioDeBeneficio::centavos($sb * $coeficiente * $fator);
        $rmi = min(max($bruta, $min), $teto);
        $passos = [sprintf('RMI = %s × %s%%%s = %s', self::r($sb), self::pct($coeficiente), $fator !== 1.0 ? sprintf(' × fator %.4f', $fator) : '', self::r($bruta))];
        if ($rmi !== $bruta) {
            $passos[] = $rmi > $bruta ? sprintf('Abaixo do salário mínimo de %s: RMI = %s (art. 201 §2º CF; Lei 8.213 art. 33)', $mes, self::r($min)) : sprintf('Acima do teto de %s: RMI = %s (Lei 8.213 art. 33)', $mes, self::r($teto));
        }

        return ['rmi' => $rmi, 'bruta' => $bruta, 'piso' => $min, 'teto' => $teto, 'passos' => $passos];
    }

    /**
     * Regra de coeficiente 60%+2% com o descarte do art. 26 §6º: testa tirar os k menores salários corrigidos,
     * mantendo o tempo mínimo da regra, e fica com a maior RMI.
     *
     * @param  list<array{competencia: string, corrigido: float}>  $linhas
     * @return array<string, mixed>
     */
    public function comDescarte(array $linhas, string $sexo, int $diasDeContribuicao, int $diasMinimos, string $dib): array
    {
        $valores = array_column($linhas, 'corrigido');
        sort($valores);
        $melhor = null;
        $n = count($valores);
        for ($k = 0; $k < $n; $k++) {
            $dias = $diasDeContribuicao - 30 * $k;
            if ($k > 0 && $dias < $diasMinimos) {
                break;
            }
            $media = SalarioDeBeneficio::media100(array_slice($valores, $k));
            $sb = $this->limitarSb($media, $dib);
            $coef = $this->coeficienteEc103($sexo, $dias);
            $r = $this->rmi($sb['sb'], $coef['coeficiente'], $dib);
            if ($melhor === null || $r['rmi'] > $melhor['rmi'] + 0.004) {
                $melhor = ['descartados' => $k, 'dias_considerados' => $dias, 'media' => $media, 'sb' => $sb['sb'], 'coeficiente' => $coef['coeficiente'], 'rmi' => $r['rmi'],
                    'passos' => array_merge(
                        [$k > 0 ? sprintf('Descarte (EC 103 art. 26 §6º): %d menor(es) salário(s) fora da média e do tempo (−%d dias)', $k, 30 * $k) : 'Sem descarte: todos os salários desde 07/1994'],
                        $sb['passos'], $coef['passos'], $r['passos'])];
            }
        }

        return $melhor ?? ['descartados' => 0, 'dias_considerados' => $diasDeContribuicao, 'media' => 0.0, 'sb' => 0.0, 'coeficiente' => 0.0, 'rmi' => 0.0, 'passos' => ['Sem salários de contribuição desde 07/1994.']];
    }

    /**
     * Auxílio por incapacidade temporária: 91% do SB, limitado à média dos 12 últimos SC; piso e teto.
     *
     * @return array{rmi: float, noventa_e_um: float, limite_12: float, passos: list<string>}
     */
    public function incapacidadeTemporaria(float $sb, float $mediaUltimos12, string $dib): array
    {
        $p = $this->tabelas->regras()['incapacidade_temporaria'];
        $noventaEUm = SalarioDeBeneficio::centavos($sb * (float) $p['coeficiente']);
        $valor = min($noventaEUm, $mediaUltimos12);
        $r = $this->rmi($valor, 1.0, $dib);
        $passos = [sprintf('91%% do SB %s = %s; média dos 12 últimos SC = %s; vale o menor = %s', self::r($sb), self::r($noventaEUm), self::r($mediaUltimos12), self::r($valor))];

        return ['rmi' => $r['rmi'], 'noventa_e_um' => $noventaEUm, 'limite_12' => $mediaUltimos12, 'passos' => array_merge($passos, array_slice($r['passos'], 1))];
    }

    /** Incapacidade permanente: 60%+2% (comum) ou 100% (acidentária, art. 26 §3º II). @return array<string, mixed> */
    public function incapacidadePermanente(float $sb, string $sexo, int $diasDeContribuicao, bool $acidentaria, string $dib): array
    {
        $coef = $acidentaria
            ? ['coeficiente' => 1.0, 'passos' => ['Coeficiente 100%: acidente do trabalho, doença profissional ou do trabalho (EC 103 art. 26 §3º II)']]
            : $this->coeficienteEc103($sexo, $diasDeContribuicao);
        $r = $this->rmi($sb, $coef['coeficiente'], $dib);

        return ['rmi' => $r['rmi'], 'coeficiente' => $coef['coeficiente'], 'passos' => array_merge($coef['passos'], $r['passos'])];
    }

    /**
     * BPC/LOAS (Lei 8.742/93 art. 20): 65 anos ou deficiência; renda familiar per capita ≤ 1/4 do salário mínimo;
     * valor = 1 salário mínimo. Não é benefício contributivo: não usa SB.
     *
     * @return array{cumpre: bool, valor: float, limite_per_capita: float, renda_per_capita: float, passos: list<string>}
     */
    public function bpc(int $idade, bool $deficiencia, float $rendaFamiliar, int $pessoas, string $data): array
    {
        $p = $this->tabelas->regras()['bpc'];
        $sm = $this->tabelas->salarioMinimo(substr($data, 0, 7));
        $limite = SalarioDeBeneficio::centavos($sm * (float) $p['renda_per_capita_fracao_sm']);
        $perCapita = SalarioDeBeneficio::centavos($rendaFamiliar / max(1, $pessoas));
        $publico = $deficiencia || $idade >= (int) $p['idade'];
        $cumpre = $publico && $perCapita <= $limite;

        return ['cumpre' => $cumpre, 'valor' => $sm, 'limite_per_capita' => $limite, 'renda_per_capita' => $perCapita, 'passos' => [
            sprintf('Público: %s', $deficiencia ? 'pessoa com deficiência' : ($idade >= (int) $p['idade'] ? "idade {$idade} ≥ 65" : "idade {$idade} < 65 e sem deficiência")),
            sprintf('Renda per capita %s ÷ %d = %s; limite 1/4 do mínimo %s = %s', self::r($rendaFamiliar), $pessoas, self::r($perCapita), self::r($sm), self::r($limite)),
            sprintf('Valor: 1 salário mínimo = %s (o critério de miserabilidade pode ser flexibilizado — Lei 8.742 art. 20 §11-A; o advogado confere)', self::r($sm)),
        ]];
    }

    public static function pct(float $c): string
    {
        return rtrim(rtrim(number_format($c * 100, 2, ',', ''), '0'), ',');
    }

    public static function r(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}

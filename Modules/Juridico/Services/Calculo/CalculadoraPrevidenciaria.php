<?php

namespace Modules\Juridico\Services\Calculo;

use InvalidArgumentException;

/**
 * Cálculo previdenciário próprio do Jurídico (US-JURIDICO-009 · decisão [W] de 2026-12-04): tempo, carência,
 * aptidão por regra, salário de benefício, RMI estimada e memória de cálculo. Núcleo puro: sem banco, sem
 * framework; as tabelas oficiais vêm de Tabelas. É estimativa para o advogado conferir e assinar — não é parecer
 * e não promete resultado.
 *
 * Entrada:
 *  sexo 'M'|'F'; nascimento 'AAAA-MM-DD'; referencia (DER/DIB) 'AAAA-MM-DD';
 *  periodos: [['inicio' => 'AAAA-MM-DD', 'fim' => 'AAAA-MM-DD'|null], …] (benefício fora);
 *  salarios (opcional): ['AAAA-MM' => valor nominal]; acidentaria (opcional, incapacidade permanente);
 *  lc142 (opcional): ['meses_com' => int, 'meses_sem' => int] — requisitos pelo SimuladorLc142 do Direitos.
 */
final class CalculadoraPrevidenciaria
{
    public const VERSAO = '2026-12-04';

    private readonly RegrasDeAposentadoria $regras;

    private readonly SalarioDeBeneficio $sb;

    private readonly RendaMensalInicial $renda;

    /** @param object|null $simuladorLc142 Modules\Direitos\Services\SimuladorLc142 (reutilizado, não duplicado) */
    public function __construct(private readonly Tabelas $tabelas, private readonly ?object $simuladorLc142 = null)
    {
        $this->regras = new RegrasDeAposentadoria($tabelas);
        $this->sb = new SalarioDeBeneficio($tabelas);
        $this->renda = new RendaMensalInicial($tabelas);
    }

    /** @param array<string, mixed> $entrada @return array<string, mixed> */
    public function calcular(array $entrada): array
    {
        $sexo = strtoupper(trim((string) ($entrada['sexo'] ?? '')));
        if (! in_array($sexo, ['M', 'F'], true)) {
            throw new InvalidArgumentException('Informe o sexo (M ou F): as regras têm requisitos diferentes.');
        }
        if (empty($entrada['nascimento'])) {
            throw new InvalidArgumentException('Informe a data de nascimento.');
        }
        $nasc = Tempo::data((string) $entrada['nascimento']);
        $ref = Tempo::data((string) ($entrada['referencia'] ?? date('Y-m-d')));
        $ec = Tempo::data((string) $this->tabelas->regras()['data_ec103']);
        $periodos = array_values((array) ($entrada['periodos'] ?? []));

        $s = [
            'sexo' => $sexo, 'nascimento' => $nasc, 'referencia' => $ref,
            'dias_ref' => Tempo::diasDeContribuicao($periodos, $ref),
            'dias_ec' => Tempo::diasDeContribuicao($periodos, min($ec, $ref)),
            'carencia_ref' => Tempo::carenciaMeses($periodos, $ref),
            'carencia_ec' => Tempo::carenciaMeses($periodos, min($ec, $ref)),
        ];
        $regras = $this->regras->avaliar($s);

        $resultado = [
            'versao' => self::VERSAO,
            'referencia' => $ref->format('Y-m-d'),
            'tempo' => [
                'dias' => $s['dias_ref'], 'amd' => Tempo::amd($s['dias_ref']), 'anos' => round(Tempo::anos($s['dias_ref']), 4),
                'dias_em_13_11_2019' => $s['dias_ec'], 'amd_em_13_11_2019' => Tempo::amd($s['dias_ec']),
                'carencia_meses' => $s['carencia_ref'],
                'convencao' => 'dias corridos da união dos períodos (sem concomitância); 365 dias = 1 ano, 30 = 1 mês',
            ],
            'idade' => ['anos' => Tempo::idadeCompleta($nasc, $ref), 'decimal' => round(Tempo::idadeDecimal($nasc, $ref), 4)],
            'regras' => $regras,
            'aviso' => 'Estimativa para conferência do advogado, que confere e assina. Não é parecer e não garante concessão nem valor.',
        ];

        if (isset($entrada['lc142']) && $this->simuladorLc142 !== null) {
            $resultado['lc142'] = $this->lc142($sexo, (array) $entrada['lc142'], Tempo::idadeCompleta($nasc, $ref));
        }

        $salarios = (array) ($entrada['salarios'] ?? []);
        if ($salarios !== []) {
            $resultado['valores'] = $this->valores($s, $regras, $salarios, (bool) ($entrada['acidentaria'] ?? false), $resultado['lc142'] ?? null);
        }

        return $resultado;
    }

    /** @return array<string, mixed> */
    private function lc142(string $sexo, array $lc, int $idade): array
    {
        $periodos = [
            ['meses' => (int) ($lc['meses_com'] ?? 0), 'deficiencia' => true],
            ['meses' => (int) ($lc['meses_sem'] ?? 0), 'deficiencia' => false],
        ];

        return $this->simuladorLc142->simular($sexo, $periodos, $idade);
    }

    /**
     * @param  array<string, array<string, mixed>>  $regras
     * @param  array<string, mixed>|null  $lc142
     * @return array<string, mixed>
     */
    private function valores(array $s, array $regras, array $salarios, bool $acidentaria, ?array $lc142): array
    {
        $ref = $s['referencia']->format('Y-m-d');
        $p = $this->tabelas->regras();
        $out = [];

        // Pós-EC: SB de 100% na DIB = referência.
        $linhas = $this->sb->corrigidos($salarios, $ref);
        $media100 = SalarioDeBeneficio::media100(array_column($linhas, 'corrigido'));
        $sb100 = $this->renda->limitarSb($media100, $ref);
        $memoriaSb = ['competencias' => count($linhas), 'fonte_correcao' => $linhas === [] ? null : $this->tabelas->fatorCorrecao($linhas[0]['competencia'], substr($ref, 0, 7))['fonte'], 'linhas' => $linhas];

        foreach (['art15', 'art16', 'art18', 'art19'] as $k) {
            if (! $regras[$k]['cumpre']) {
                continue;
            }
            $min = (int) $p[$k]['tempo_anos'][$s['sexo']] * 365;
            $out[$k] = $this->renda->comDescarte($linhas, $s['sexo'], $s['dias_ref'], $min, $ref);
        }
        if ($regras['art20']['cumpre']) {
            $r = $this->renda->rmi($sb100['sb'], 1.0, $ref);
            $out['art20'] = ['sb' => $sb100['sb'], 'coeficiente' => 1.0, 'rmi' => $r['rmi'], 'passos' => array_merge($sb100['passos'], ['Coeficiente 100% (EC 103 art. 26 §3º I)'], $r['passos'])];
        }
        if ($regras['art17']['cumpre']) {
            $f = $this->fator($s['nascimento'], $s['referencia'], $s['dias_ref'], $s['sexo']);
            $r = $this->renda->rmi($sb100['sb'], 1.0, $ref, $f['fator']);
            $out['art17'] = ['sb' => $sb100['sb'], 'fator' => $f['fator'], 'rmi' => $r['rmi'], 'passos' => array_merge($sb100['passos'], $f['passos'], $r['passos'])];
        }

        // Direito adquirido: SB dos 80% maiores com DIB em 13/11/2019 (valor naquela data; reajustes até a DER à parte).
        $dibEc = (string) $p['data_ec103'];
        if ($regras['da_tempo']['cumpre'] || $regras['da_idade']['cumpre']) {
            $linhasEc = $this->sb->corrigidos($salarios, $dibEc);
            $m80 = SalarioDeBeneficio::media80(array_column($linhasEc, 'corrigido'), $dibEc, true);
            $sbEc = $this->renda->limitarSb($m80['media'], $dibEc);
            $passosSb = array_merge([sprintf('80%% maiores: %d de %d salários; divisor %d (Lei 9.876 art. 3º §2º)', $m80['usados'], count($linhasEc), $m80['divisor'])], $sbEc['passos']);
            $ec = Tempo::data($dibEc);
            if ($regras['da_tempo']['cumpre']) {
                $f = $this->fator($s['nascimento'], $ec, $s['dias_ec'], $s['sexo']);
                $sem = $regras['da_8696']['cumpre'] && $f['fator'] < 1;
                $r = $this->renda->rmi($sbEc['sb'], 1.0, $dibEc, $sem ? 1.0 : $f['fator']);
                $out['da_tempo'] = ['dib' => $dibEc, 'sb' => $sbEc['sb'], 'fator' => $sem ? 1.0 : $f['fator'], 'rmi' => $r['rmi'],
                    'passos' => array_merge($passosSb, $f['passos'], $sem ? ['Regra 86/96 cumprida: fator afastado (art. 29-C)'] : [], $r['passos'])];
            }
            if ($regras['da_idade']['cumpre']) {
                $coef = $this->renda->coeficientePorGrupos($s['carencia_ec'], (float) $p['idade_antiga']['base'], (float) $p['idade_antiga']['por_grupo'], (float) $p['idade_antiga']['max'], 'Idade (Lei 8.213 art. 50)');
                $f = $this->fator($s['nascimento'], $ec, $s['dias_ec'], $s['sexo']);
                $usa = $f['fator'] > 1;
                $r = $this->renda->rmi($sbEc['sb'], $coef['coeficiente'], $dibEc, $usa ? $f['fator'] : 1.0);
                $out['da_idade'] = ['dib' => $dibEc, 'sb' => $sbEc['sb'], 'coeficiente' => $coef['coeficiente'], 'rmi' => $r['rmi'],
                    'passos' => array_merge($passosSb, $coef['passos'], [$usa ? 'Fator > 1 aplicado (Lei 9.876 art. 7º)' : 'Fator só entra se for maior que 1 (Lei 9.876 art. 7º): não aplicado'], $r['passos'])];
            }
        }

        // Incapacidade (se ocorrer na data de referência).
        $limite12 = SalarioDeBeneficio::mediaUltimos($linhas, (int) $p['incapacidade_temporaria']['ultimos']);
        $out['incapacidade_temporaria'] = $this->renda->incapacidadeTemporaria($sb100['sb'], $limite12, $ref);
        $out['incapacidade_permanente'] = $this->renda->incapacidadePermanente($sb100['sb'], $s['sexo'], $s['dias_ref'], $acidentaria, $ref);

        // LC 142: requisitos do SimuladorLc142 (Direitos); o valor é calculado aqui.
        if ($lc142 !== null) {
            $porTempo = array_values(array_filter((array) $lc142['graus'], static fn ($g) => $g['atingido']));
            if ($porTempo !== []) {
                $r = $this->renda->rmi($sb100['sb'], (float) $p['lc142']['tempo'], $ref);
                $out['lc142_tempo'] = ['grau' => $porTempo[0]['grau'], 'coeficiente' => 1.0, 'rmi' => $r['rmi'], 'passos' => array_merge($sb100['passos'], ['LC 142 art. 8º I–III: 100% do SB'], $r['passos'])];
            }
            if (! empty($lc142['idade']['atingido'])) {
                $contrib = (int) $lc142['meses_com_deficiencia'] + (int) $lc142['meses_sem_deficiencia'];
                $coef = $this->renda->coeficientePorGrupos($contrib, (float) $p['lc142']['idade_base'], (float) $p['lc142']['idade_por_grupo'], (float) $p['lc142']['idade_base'] + (float) $p['lc142']['idade_max_extra'], 'LC 142 art. 8º IV');
                $r = $this->renda->rmi($sb100['sb'], $coef['coeficiente'], $ref);
                $out['lc142_idade'] = ['coeficiente' => $coef['coeficiente'], 'rmi' => $r['rmi'], 'passos' => array_merge($sb100['passos'], $coef['passos'], $r['passos'])];
            }
        }

        return ['salario_de_beneficio' => ['media_100' => $media100, 'sb' => $sb100['sb'], 'memoria' => $memoriaSb], 'por_regra' => $out];
    }

    /** @return array{fator: float, passos: list<string>} */
    private function fator(\DateTimeImmutable $nasc, \DateTimeImmutable $dib, int $dias, string $sexo): array
    {
        $idade = Tempo::idadeDecimal($nasc, $dib);
        $es = $this->tabelas->expectativaSobrevida($dib->format('Y-m-d'), (int) floor($idade));
        $f = FatorPrevidenciario::calcular($idade, Tempo::anos($dias), $es['es'], $sexo);

        return ['fator' => $f['fator'], 'passos' => array_merge(["Tábua IBGE {$es['tabua']} (vigente na DIB)"], $f['passos'])];
    }
}

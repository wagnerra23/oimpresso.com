<?php

namespace Modules\Direitos\Services;

use InvalidArgumentException;

/**
 * Simulador da aposentadoria da pessoa com deficiência (LC 142/2013 · US-DIREITOS-005).
 *
 * Conta SÓ TEMPO de contribuição — nunca valor de benefício. Mostra os três graus (grave, moderada, leve)
 * porque quem define o grau é a avaliação médica e social do INSS, não o sistema.
 *
 *  - Tempo de contribuição (art. 3º, I a III): grave 25 anos (H) / 20 (M); moderada 29 / 24; leve 33 / 28.
 *  - Por idade (art. 3º, IV): 60 anos (H) / 55 (M), com 15 anos de contribuição na condição de pessoa com
 *    deficiência. Período sem deficiência NÃO entra nesta conta (Decreto 3.048/1999, art. 70-E, §1º).
 *  - Período SEM deficiência entra no tempo de contribuição convertido pelos fatores do Decreto 3.048/1999,
 *    art. 70-E (tabela "sem deficiência → grau"). Arredonda para baixo (conservador).
 *  - Período COM deficiência é tratado como do grau de cada cenário. Quem teve graus diferentes em períodos
 *    diferentes precisa da conversão entre graus, que fica com o advogado [fora do simulador].
 *
 * Entrada em MESES inteiros, como o extrato do CNIS se lê. Nada é guardado.
 * Requisitos e fatores conferidos com o texto do Planalto em 2026-12-03 (LC 142, art. 3º; Decreto 3.048, art. 70-E);
 * a EC 103/2019, art. 22, mantém a LC 142 até lei nova (ADR 0486).
 */
class SimuladorLc142
{
    public const VERSAO = '2026-12-01';

    /** Anos de contribuição exigidos: sexo => grau => anos. */
    public const REQUISITO_ANOS = [
        'M' => ['grave' => 25, 'moderada' => 29, 'leve' => 33],
        'F' => ['grave' => 20, 'moderada' => 24, 'leve' => 28],
    ];

    /** Fator que converte período SEM deficiência em período do grau (Decreto 3.048/1999, art. 70-E). */
    public const FATOR_SEM_DEFICIENCIA = [
        'M' => ['grave' => 0.71, 'moderada' => 0.83, 'leve' => 0.94],
        'F' => ['grave' => 0.67, 'moderada' => 0.80, 'leve' => 0.93],
    ];

    public const IDADE_MINIMA = ['M' => 60, 'F' => 55];

    public const MESES_COM_DEFICIENCIA_POR_IDADE = 180;

    /** Teto de sanidade por período: 50 anos. */
    public const MAX_MESES_POR_PERIODO = 600;

    public const GRAUS = ['grave', 'moderada', 'leve'];

    /**
     * @param  'M'|'F'|string  $sexo
     * @param  array<int|string, mixed>  $periodos  cada um: [meses (int), deficiencia (bool)]; validado aqui
     * @return array{
     *   versao: string,
     *   meses_com_deficiencia: int,
     *   meses_sem_deficiencia: int,
     *   graus: list<array{grau: string, requisito_meses: int, apurado_meses: int, convertido_meses: int, falta_meses: int, atingido: bool}>,
     *   idade: array{idade_minima: int, idade_informada: int|null, requisito_meses: int, meses_com_deficiencia: int, falta_meses: int, falta_anos_idade: int|null, atingido: bool|null},
     *   aviso: string
     * }
     */
    public function simular(string $sexo, array $periodos, ?int $idade = null): array
    {
        $sexo = strtoupper(trim($sexo));
        if (! isset(self::REQUISITO_ANOS[$sexo])) {
            throw new InvalidArgumentException('Sexo deve ser M ou F: a LC 142 tem tempos diferentes para homem e mulher.');
        }
        if ($idade !== null && ($idade < 0 || $idade > 120)) {
            throw new InvalidArgumentException('Idade fora do intervalo de 0 a 120 anos.');
        }

        $com = 0;
        $sem = 0;
        foreach (array_values($periodos) as $i => $p) {
            if (! is_array($p) || ! array_key_exists('meses', $p) || ! array_key_exists('deficiencia', $p)) {
                throw new InvalidArgumentException("Período {$i}: informe meses e se havia deficiência.");
            }
            $meses = $p['meses'];
            if (! is_int($meses) && ! (is_string($meses) && ctype_digit($meses))) {
                throw new InvalidArgumentException("Período {$i}: meses deve ser número inteiro.");
            }
            $meses = (int) $meses;
            if ($meses < 0 || $meses > self::MAX_MESES_POR_PERIODO) {
                throw new InvalidArgumentException("Período {$i}: meses entre 0 e ".self::MAX_MESES_POR_PERIODO.'.');
            }
            $def = filter_var($p['deficiencia'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($def === null) {
                throw new InvalidArgumentException("Período {$i}: diga se havia deficiência (sim ou não).");
            }
            $def ? $com += $meses : $sem += $meses;
        }

        $graus = [];
        foreach (self::GRAUS as $grau) {
            $requisito = self::REQUISITO_ANOS[$sexo][$grau] * 12;
            $convertido = (int) floor($sem * self::FATOR_SEM_DEFICIENCIA[$sexo][$grau] + 1e-9);
            $apurado = $com + $convertido;
            $graus[] = [
                'grau' => $grau,
                'requisito_meses' => $requisito,
                'apurado_meses' => $apurado,
                'convertido_meses' => $convertido,
                'falta_meses' => max(0, $requisito - $apurado),
                'atingido' => $apurado >= $requisito,
            ];
        }

        $idadeMinima = self::IDADE_MINIMA[$sexo];
        $faltaContrib = max(0, self::MESES_COM_DEFICIENCIA_POR_IDADE - $com);

        return [
            'versao' => self::VERSAO,
            'meses_com_deficiencia' => $com,
            'meses_sem_deficiencia' => $sem,
            'graus' => $graus,
            'idade' => [
                'idade_minima' => $idadeMinima,
                'idade_informada' => $idade,
                'requisito_meses' => self::MESES_COM_DEFICIENCIA_POR_IDADE,
                'meses_com_deficiencia' => $com,
                'falta_meses' => $faltaContrib,
                'falta_anos_idade' => $idade === null ? null : max(0, $idadeMinima - $idade),
                'atingido' => $idade === null ? null : ($idade >= $idadeMinima && $faltaContrib === 0),
            ],
            'aviso' => 'Conta de tempo, não parecer: o grau é definido pela avaliação do INSS e o valor do benefício não é calculado aqui. '
                .(string) config('direitos.aviso_educativo'),
        ];
    }
}

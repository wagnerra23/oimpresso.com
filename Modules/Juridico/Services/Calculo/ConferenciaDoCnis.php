<?php

namespace Modules\Juridico\Services\Calculo;

/**
 * Pontos do CNIS que mais fazem o cálculo do escritório divergir do INSS (US-JURIDICO-009). Não muda nenhum valor:
 * o cálculo conta tudo o que o CNIS traz, e estes alertas dizem onde o INSS provavelmente vai contar diferente.
 *
 *  1. Vínculo com indicador de pendência (começa com P: PEXT, PREM-EXT, PREC-MENOR-MIN…): o INSS não computa sem
 *     acerto no CNIS (Decreto 3.048 art. 19, §§ 3º e 5º).
 *  2. Competência a partir de 11/2019 com remuneração abaixo do salário mínimo: não conta para tempo, carência nem
 *     média sem complementação, utilização do excedente ou agrupamento (EC 103 art. 29; CF art. 195, § 14).
 *  3. Vínculo sem data de fim: o cálculo conta até a data de referência; o INSS pode exigir prova do término.
 */
final class ConferenciaDoCnis
{
    public const INICIO_EC103_MINIMO = '2019-11';

    public function __construct(private readonly Tabelas $tabelas) {}

    /**
     * @param  list<array<string, mixed>>  $vinculos  vínculos do LeitorCnis
     * @param  array<string, float|int|string>  $remuneracoes  'AAAA-MM' => soma do mês
     * @return list<array{tipo: string, texto: string, onde: list<string>}>
     */
    public function alertas(array $vinculos, array $remuneracoes, string $referencia): array
    {
        $alertas = [];

        $pendentes = [];
        $semFim = [];
        foreach ($vinculos as $v) {
            if (! empty($v['beneficio'])) {
                continue;
            }
            if (! empty($v['pendente'])) {
                $pendentes[] = "seq {$v['seq']} (".implode(' ', array_filter((array) ($v['indicadores'] ?? []), static fn ($i) => str_starts_with((string) $i, 'P'))).')';
            }
            if (($v['fim'] ?? null) === null) {
                $semFim[] = "seq {$v['seq']} (desde {$v['inicio']})";
            }
        }
        if ($pendentes !== []) {
            $alertas[] = ['tipo' => 'pendencia_cnis', 'onde' => $pendentes,
                'texto' => 'Vínculo com pendência no CNIS: o INSS não conta esse período sem acerto (Atualização de vínculos e remunerações). O cálculo abaixo conta.'];
        }

        $abaixo = [];
        $mesRef = substr($referencia, 0, 7);
        ksort($remuneracoes);
        foreach ($remuneracoes as $comp => $valor) {
            $comp = (string) $comp;
            if ($comp < self::INICIO_EC103_MINIMO || $comp >= $mesRef || (float) $valor <= 0) {
                continue;
            }
            try {
                $minimo = $this->tabelas->salarioMinimo($comp);
            } catch (DadoOficialAusente) {
                continue;
            }
            if ((float) $valor + 0.005 < $minimo) {
                $abaixo[] = $comp;
            }
        }
        if ($abaixo !== []) {
            $alertas[] = ['tipo' => 'abaixo_do_minimo', 'onde' => $abaixo,
                'texto' => 'Remuneração abaixo do salário mínimo depois de 11/2019: sem complementação ou agrupamento (EC 103 art. 29) o INSS não conta o mês para tempo, carência nem média.'];
        }

        if ($semFim !== []) {
            $alertas[] = ['tipo' => 'sem_data_fim', 'onde' => $semFim,
                'texto' => 'Vínculo sem data de fim: o cálculo conta até a data de referência. Confira na carteira se o vínculo continua.'];
        }

        return $alertas;
    }
}

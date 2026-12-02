<?php

declare(strict_types=1);

namespace Modules\EducacaoFisica\Services;

/**
 * Motor de dose por REGRA EXPLÍCITA (US-EF-003 · ADR 0461; sem IA) — serviço PURO: sem DB, sem sessão.
 * Só SUGERE; quem decide é o profissional, e a decisão fica gravada em `ef_ajustes_dose`.
 *
 * A regra, nesta ordem:
 *  1. voltar_nivel — a dor das 24 h depois do treino passou de base + 2: volta um nível
 *     (nível − 1, nunca abaixo de 1) e o volume volta os 10% (volume ÷ 1,10).
 *  2. subir_volume — dor das 24 h até base + 2 E Borg dentro do alvo: sobe um nível e +10% de volume.
 *  3. manter — dor aceitável, mas Borg fora do alvo (abaixo ou acima): a dose fica como está.
 *
 * O volume é em minutos por sessão, arredondado ao minuto e preso às faixas da config.
 */
final class MotorDose
{
    public const VERSAO = 'dose-ef-v1';

    public const TOLERANCIA_DOR = 2;

    public const PASSO = 0.10;

    /**
     * @param  array{0: int, 1: int}  $faixaVolume  [mínimo, máximo] em minutos
     * @return array{regra: string, versao: string, texto: string, volume_de: int, volume_para: int, nivel_de: int, nivel_para: int}
     */
    public function sugerir(int $dorBase, int $dor24h, int $borg, int $borgMin, int $borgMax, int $volume, int $nivel, array $faixaVolume = [5, 180]): array
    {
        $limite = $dorBase + self::TOLERANCIA_DOR;
        [$vMin, $vMax] = $faixaVolume;

        if ($dor24h > $limite) {
            $para = max($vMin, (int) round($volume / (1 + self::PASSO)));

            return $this->saida('voltar_nivel', sprintf(
                'A dor das 24 h (%d) passou do limite de base + %d (%d). Sugestão: voltar um nível, de %d para %d min por sessão.',
                $dor24h, self::TOLERANCIA_DOR, $limite, $volume, $para,
            ), $volume, $para, $nivel, max(1, $nivel - 1));
        }

        if ($borg >= $borgMin && $borg <= $borgMax) {
            $para = min($vMax, max($volume + 1, (int) round($volume * (1 + self::PASSO))));

            return $this->saida('subir_volume', sprintf(
                'Dor das 24 h (%d) dentro de base + %d e Borg %d no alvo (%d a %d). Sugestão: +%d%% de volume, de %d para %d min por sessão.',
                $dor24h, self::TOLERANCIA_DOR, $borg, $borgMin, $borgMax, (int) round(self::PASSO * 100), $volume, $para,
            ), $volume, $para, $nivel, $nivel + 1);
        }

        return $this->saida('manter', sprintf(
            'Dor das 24 h (%d) dentro de base + %d, mas Borg %d fora do alvo (%d a %d). Sugestão: manter a dose e conferir a execução.',
            $dor24h, self::TOLERANCIA_DOR, $borg, $borgMin, $borgMax,
        ), $volume, $volume, $nivel, $nivel);
    }

    /** @return array{regra: string, versao: string, texto: string, volume_de: int, volume_para: int, nivel_de: int, nivel_para: int} */
    private function saida(string $regra, string $texto, int $volDe, int $volPara, int $nivDe, int $nivPara): array
    {
        return [
            'regra' => $regra,
            'versao' => self::VERSAO,
            'texto' => $texto,
            'volume_de' => $volDe,
            'volume_para' => $volPara,
            'nivel_de' => $nivDe,
            'nivel_para' => $nivPara,
        ];
    }
}

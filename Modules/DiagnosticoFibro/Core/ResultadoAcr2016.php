<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Core;

/**
 * Saída do contrato do núcleo (US-DFIB-006). Mostra a conta, não decide: a decisão é do médico (D2).
 */
final class ResultadoAcr2016
{
    /** @param  list<string>  $regioes  regiões com dor que contam na dor generalizada */
    public function __construct(
        public readonly int $wpi,
        public readonly int $sss,
        public readonly array $regioes,
        public readonly bool $criterioWpiSss,
        public readonly bool $dorGeneralizada,
        public readonly bool $sintomas3Meses,
        public readonly bool $criteriosAtendidos,
        public readonly string $versao = VersaoNucleo::VERSAO,
    ) {}

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'versao' => $this->versao,
            'wpi' => $this->wpi,
            'sss' => $this->sss,
            'regioes_com_dor' => count($this->regioes),
            'regioes' => $this->regioes,
            'criterio_wpi_sss' => $this->criterioWpiSss,
            'dor_generalizada' => $this->dorGeneralizada,
            'sintomas_3_meses' => $this->sintomas3Meses,
            'criterios_acr2016_atendidos' => $this->criteriosAtendidos,
        ];
    }
}

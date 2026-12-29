<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

/**
 * O que foi gasto numa OS do PCP, visto por quem não é dono de `pcp_*`
 * (US-COMVIS-005: o pós-cálculo da OS da Comunicação Visual).
 *
 * Quem implementa é `Modules\Producao\Services\CustoRealDaOsService`, ligado pelo
 * ProducaoServiceProvider. As horas usam a conta do `CustoRealService`, sem cópia: centavos ×
 * segundos dos apontamentos FECHADOS, custo-hora copiado no início, arredonda UMA vez por tipo,
 * meio para cima. Sem o módulo a interface não está ligada: quem consome confere `app()->bound(...)`.
 */
interface CustoRealDaOs
{
    /**
     * Custo das horas apontadas na OS, com 2 casas, em texto.
     *
     * @return array{maquina: string, pessoa: string}
     */
    public function horas(int $businessId, string $osTipo, int $osId): array;

    /** m² impresso informado ao concluir as etapas da OS (linhas `fim`), 3 casas, em texto. */
    public function m2Impresso(int $businessId, string $osTipo, int $osId): string;

    /**
     * Quantas OS por item ficaram prontas no período e quantas delas têm custo real maior que zero
     * (US-FIN-111: a conferência de dados da DRE). Só conta, sem valor.
     *
     * @param  string  $de  início, incluído (`Y-m-d H:i:s`)
     * @param  string  $ate  fim, não incluído
     * @return array{com_custo: int, total: int}
     */
    public function prontasNoPeriodo(int $businessId, string $de, string $ate): array;
}

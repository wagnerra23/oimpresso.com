<?php

declare(strict_types=1);

namespace App\Contracts\Grafica;

/**
 * A função da gráfica está ligada nesta empresa? (US-SELL-081)
 *
 * O núcleo pergunta antes de mostrar a ordem de entrega da venda; quem responde é o módulo Comunicação Visual.
 * Sem o módulo, `Nulo\SemFuncoesDaGrafica`: nada ligado. Tier 0 (ADR 0093): só o `$businessId` recebido.
 */
interface FuncoesDaGrafica
{
    public function ligada(int $businessId, string $funcao): bool;
}

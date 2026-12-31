<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Venda;

use App\Contracts\Grafica\FuncoesDaGrafica;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/** Responde ao núcleo se a função está ligada na empresa (US-SELL-081). */
final class FuncoesDaGraficaNaVenda implements FuncoesDaGrafica
{
    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    public function ligada(int $businessId, string $funcao): bool
    {
        return Schema::hasTable('comvis_recursos') && $this->recursos->ligado($businessId, $funcao);
    }
}

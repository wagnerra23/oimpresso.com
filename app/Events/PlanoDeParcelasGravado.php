<?php

declare(strict_types=1);

namespace App\Events;

use App\Transaction;

/**
 * O plano de parcelas A RECEBER de uma venda acabou de ser gravado em `sell_parcelas` (UC-V436).
 *
 * O núcleo não conhece o Financeiro: quem transforma o plano em títulos é o listener do módulo
 * (`Modules\Financeiro\Listeners\SincronizarTitulosDoPlanoDeParcelas`). Despachado de forma
 * síncrona, dentro da mesma transação do `store`: se o Financeiro falhar, a venda não grava pela
 * metade.
 */
final class PlanoDeParcelasGravado
{
    public function __construct(public readonly Transaction $venda)
    {
    }
}

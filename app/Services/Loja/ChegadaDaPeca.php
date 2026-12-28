<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * O dia em que a peça chegou de verdade, para as contas de giro, encalhe e previsão (UC-VLOJ-738 e 739).
 *
 * O estoque inicial é gravado com a data de começo do ano fiscal (01/01), seja qual for o dia do cadastro: a contabilidade e
 * o valor do estoque contam com isso, e a data gravada não muda. Para saber há quanto tempo a peça está na loja vale o maior
 * entre essa data e o dia em que a linha foi lançada. Nas outras entradas, a data do documento.
 */
final class ChegadaDaPeca
{
    /** Expressão SQL do dia, com `transactions as t` e `purchase_lines as l`. */
    public const DIA = "IF(t.type = 'opening_stock', GREATEST(DATE(t.transaction_date), DATE(COALESCE(l.created_at, t.created_at, t.transaction_date))), DATE(t.transaction_date))";
}

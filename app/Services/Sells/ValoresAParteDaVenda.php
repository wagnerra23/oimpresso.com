<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;

/**
 * Os quatro valores à parte da venda (despesa adicional, no nome da coluna): mão de obra, serviço de terceiro,
 * franquia, taxa. Eles somam no total, então a tela que lista os itens precisa mostrá-los para a conta fechar.
 */
final class ValoresAParteDaVenda
{
    /** @return list<array{nome:string,valor:float}> */
    public static function de(Transaction $venda): array
    {
        $lista = [];
        for ($n = 1; $n <= 4; $n++) {
            $valor = round((float) $venda->getAttribute("additional_expense_value_{$n}"), 2);
            if ($valor != 0.0) {
                $lista[] = ['nome' => trim((string) $venda->getAttribute("additional_expense_key_{$n}")) ?: 'Outro valor', 'valor' => $valor];
            }
        }

        return $lista;
    }
}

<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use App\TransactionPayment;

/**
 * Parcela de um acordo (renegociação ou agrupamento) recebida no balcão, na ficha da cliente (UC-VLOJ-631). Ela não tem venda:
 * é um título próprio do Financeiro, que implementa e registra no provider dele.
 */
interface RecebeParcelaDoAcordo
{
    /**
     * Dá a baixa do pagamento no título e acerta a situação das vendas do acordo. Apagar o pagamento desfaz a baixa, como em
     * qualquer pagamento de venda. Chamar dentro da transação do recebimento.
     *
     * @throws \App\Services\Loja\LojaException a parcela não está mais em aberto por este valor
     */
    public function receber(TransactionPayment $pagamento, int $tituloId): void;
}

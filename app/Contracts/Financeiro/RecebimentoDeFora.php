<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * O recebimento que não nasceu na venda (banco, extrato, cheque) se desfaz onde nasceu (UC-VLOJ-797). Quem sabe de onde ele
 * veio é o Financeiro, que implementa este contrato; sem o módulo, só valem as marcas abaixo.
 */
interface RecebimentoDeFora
{
    public const DO_BANCO = 'O banco já movimentou este dinheiro. Para devolver, use a devolução; aqui não dá para desfazer.';

    /** Começo do `transaction_no` de quem pagou a venda pela cobrança do banco. */
    public const MARCA_DA_COBRANCA = 'PG-COB-';

    /** O mesmo, quando a cobrança era de uma parcela da venda. */
    public const MARCA_DA_PARCELA = 'PG-TIT-';

    /**
     * @param  list<int>  $pagamentos  ids de transaction_payments
     * @return string|null a frase da recusa, ou nulo se dá para excluir pela venda ou pela compra
     */
    public function recusaDosPagamentos(int $businessId, array $pagamentos): ?string;
}

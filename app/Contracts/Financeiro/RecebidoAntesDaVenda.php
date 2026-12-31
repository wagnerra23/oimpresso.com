<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Dinheiro que o cliente adiantou e que ainda não é pagamento de venda nenhuma: o sinal da OS da gráfica (UC-CVSDO-14).
 *
 * Aparece no Financeiro no dia em que entrou. Quando vira pagamento da venda, sai daqui e fica só no título da venda: o
 * mesmo dinheiro nunca conta duas vezes. O Financeiro implementa e registra no provider dele; sem o Financeiro, vale
 * {@see Nulo\SemRecebidoAntesDaVenda}. Tier 0: `businessId` vem do chamador.
 */
interface RecebidoAntesDaVenda
{
    /**
     * Diz quanto daquele recebimento está hoje fora de venda. Repetir a chamada com o mesmo valor não muda nada.
     *
     * @param  string  $origem  nome curto do que gerou, em snake_case
     * @param  int  $centavos  zero quando foi desfeito ou já entrou inteiro na venda; negativo quando é devolução ao cliente
     * @param  string  $forma  forma de pagamento do núcleo (transaction_payments.method)
     * @param  string  $dia  AAAA-MM-DD
     * @param  bool  $virouPagamento  o que saiu daqui entrou no pagamento de uma venda: é o mesmo dinheiro, e a gaveta não muda
     */
    public function acompanhar(int $businessId, string $origem, int $origemId, int $centavos, string $forma, string $dia, ?int $contatoId, string $descricao, ?int $userId, bool $virouPagamento = false): void;

    /** Algum destes recebimentos já está no Financeiro por aqui? @param list<int> $origemIds */
    public function acompanha(int $businessId, string $origem, array $origemIds): bool;
}

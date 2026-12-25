<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Dinheiro que a empresa já recebeu e que passa a ser receita sem haver venda (o sinal retido da reserva, UC-VLOJ-543).
 * O Financeiro implementa e registra no provider dele; sem o Financeiro, vale {@see Nulo\SemReceitaAvulsa}.
 * Tier 0: `businessId` vem do chamador.
 */
interface ReceitaAvulsa
{
    /**
     * Lança a receita já recebida. A mesma origem na mesma empresa lança uma vez só.
     *
     * @param  string  $origem  nome curto do que gerou, em snake_case
     * @param  string  $meio  dinheiro, pix ou cartao
     */
    public function lancar(int $businessId, string $origem, int $origemId, ?int $contatoId, float $valor, string $meio, string $descricao, int $userId): void;
}

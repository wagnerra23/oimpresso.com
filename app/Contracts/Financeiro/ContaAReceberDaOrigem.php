<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Conta a receber que nasce fora de uma venda (os royalties do franqueado, UC-VLOJ-693): o núcleo pede, consulta e desfaz pela
 * origem, sem conhecer `fin_titulos`. O Financeiro implementa e registra no provider dele; sem ele, {@see Nulo\SemContaAReceber}.
 * Tier 0: `businessId` vem do chamador.
 */
interface ContaAReceberDaOrigem
{
    /**
     * Lança a conta em aberto. A mesma origem na mesma empresa lança uma vez só. Falso = não há Financeiro para lançar.
     *
     * @param  string  $origem  nome curto do que gerou, em snake_case
     * @param  string  $vencimento  Y-m-d
     * @param  string  $competencia  Y-m
     */
    public function lancar(int $businessId, string $origem, int $origemId, int $contatoId, float $valor, string $vencimento, string $competencia, string $descricao, int $userId): bool;

    /** @param list<int> $origemIds @return array<int, string> origem => aberto, parcial, quitado ou cancelado; sem conta, não vem */
    public function situacoes(int $businessId, string $origem, array $origemIds): array;

    /** Cancela a conta que ninguém pagou. Nulo = cancelada (ou não havia); texto = por que não dá. */
    public function cancelar(int $businessId, string $origem, int $origemId, string $motivo, int $userId): ?string;
}

<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * O que a cobrança de uma ou mais vendas mostra em outra tela (a folha da OS da oficina e do reparo, e a
 * gaveta da nota fiscal).
 * Só leitura. O Financeiro implementa e registra no provider dele; sem o Financeiro, vale
 * {@see Nulo\SemCobrancaDasVendas}. `businessId` vem do chamador e entra na consulta (Tier 0, ADR 0093).
 */
interface CobrancaDasVendas
{
    /**
     * Situação: sem_venda · sem_titulo · restrita (quem não vê contas a receber) · sem_valor · aberta · paga.
     * `vencimento` (dd/mm/aaaa) é o do título do `href`.
     *
     * @param  iterable<int|string|null>  $vendas  ids de `transactions`
     * @return array{situacao:string, titulo?:string, valor?:float, aberto?:float, vencimento?:string, href?:string}
     */
    public function das(?Authorizable $usuario, int $businessId, iterable $vendas): array;
}

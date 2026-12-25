<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use App\User;

/** Contas a receber e a pagar só da própria loja (US-FIN-102). Com a função desligada, ou com todas as lojas, não limita nada. */
interface TitulosDaPessoa
{
    /** A pessoa só enxerga parte das lojas: o que soma a empresa inteira não é dela. */
    public function limitada(int $businessId, ?User $quem): bool;

    /**
     * As lojas de que a pessoa vê e recebe a dívida de clientes e fornecedores, ou null quando não há limite.
     *
     * @return list<int>|null
     */
    public function lojasDaDivida(int $businessId, ?User $quem): ?array;

    /** Condição SQL sobre `fin_titulos` com este apelido, ou null quando a pessoa vê tudo. */
    public function restricao(int $businessId, ?User $quem, string $apelido = 'fin_titulos'): ?string;
}

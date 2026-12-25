<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use App\User;

/** Contas a receber e a pagar só da própria loja (US-FIN-102). Com a função desligada, ou com todas as lojas, não limita nada. */
interface TitulosDaPessoa
{
    /** A pessoa só enxerga parte das lojas: o que soma a empresa inteira não é dela. */
    public function limitada(int $businessId, ?User $quem): bool;

    /** Condição SQL sobre `fin_titulos` com este apelido, ou null quando a pessoa vê tudo. */
    public function restricao(int $businessId, ?User $quem, string $apelido = 'fin_titulos'): ?string;
}

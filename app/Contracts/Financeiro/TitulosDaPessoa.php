<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

use App\User;

/** Contas a receber e a pagar só da própria loja (US-FIN-102) ou só de certos centros de custo (UC-SEGU-39). Sem nenhum dos dois, não limita nada. */
interface TitulosDaPessoa
{
    /** Centros de custo em uso na empresa. @return list<array{id: int, nome: string}> */
    public function centros(int $businessId): array;

    /** A pessoa só enxerga parte das lojas ou dos centros: o que soma a empresa inteira não é dela. */
    public function limitada(int $businessId, ?User $quem): bool;

    /** As lojas a que a função `por_loja` limita a pessoa, ou null quando não limita. @return list<int>|null */
    public function lojas(int $businessId, ?User $quem): ?array;

    /** Condição SQL sobre `transactions` para quem tem centro de custo marcado: as vendas, compras e despesas cujas contas a pessoa vê, e as que ela lançou. Null = sem centro. */
    public function vendasDoCentro(int $businessId, ?User $quem, string $apelido = 'transactions'): ?string;

    /**
     * As lojas de que a pessoa vê e recebe a dívida de clientes e fornecedores, ou null quando não há limite.
     *
     * @return list<int>|null
     */
    public function lojasDaDivida(int $businessId, ?User $quem): ?array;

    /** Condição SQL sobre `fin_titulos` com este apelido, ou null quando a pessoa vê tudo. */
    public function restricao(int $businessId, ?User $quem, string $apelido = 'fin_titulos'): ?string;
}

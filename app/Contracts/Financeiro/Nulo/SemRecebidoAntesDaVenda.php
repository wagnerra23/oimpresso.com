<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\RecebidoAntesDaVenda;

/** Padrão quando o módulo Financeiro não está carregado: não há onde lançar. */
final class SemRecebidoAntesDaVenda implements RecebidoAntesDaVenda
{
    public function acompanhar(int $businessId, string $origem, int $origemId, int $centavos, string $forma, string $dia, ?int $contatoId, string $descricao, ?int $userId, bool $virouPagamento = false): void {}

    public function acompanha(int $businessId, string $origem, array $origemIds): bool
    {
        return false;
    }
}

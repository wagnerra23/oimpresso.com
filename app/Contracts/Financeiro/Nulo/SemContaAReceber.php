<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\ContaAReceberDaOrigem;

/** Padrão quando o módulo Financeiro não está carregado: quem chama recebe falso e não fecha nada pela metade. */
final class SemContaAReceber implements ContaAReceberDaOrigem
{
    public function lancar(int $businessId, string $origem, int $origemId, int $contatoId, float $valor, string $vencimento, string $competencia, string $descricao, int $userId): bool
    {
        return false;
    }

    public function situacoes(int $businessId, string $origem, array $origemIds): array
    {
        return [];
    }

    public function cancelar(int $businessId, string $origem, int $origemId, string $motivo, int $userId): ?string
    {
        return null;
    }
}

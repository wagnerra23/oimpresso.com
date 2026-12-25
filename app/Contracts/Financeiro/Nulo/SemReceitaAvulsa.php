<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\ReceitaAvulsa;

/** Padrão quando o módulo Financeiro não está carregado: não há onde lançar. */
final class SemReceitaAvulsa implements ReceitaAvulsa
{
    public function lancar(int $businessId, string $origem, int $origemId, ?int $contatoId, float $valor, string $meio, string $descricao, int $userId): void {}
}

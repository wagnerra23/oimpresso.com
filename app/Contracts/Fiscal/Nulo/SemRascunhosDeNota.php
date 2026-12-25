<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal\Nulo;

use App\Contracts\Fiscal\RascunhosDeNota;
use LogicException;

/** Padrão quando o NfeBrasil não está carregado: diz o que falta e não grava nada. */
final class SemRascunhosDeNota implements RascunhosDeNota
{
    public function falta(int $businessId): array
    {
        return ['O módulo de nota fiscal não está ligado nesta instalação.'];
    }

    public function preparar(int $businessId, array $pedido): array
    {
        throw new LogicException('Sem o módulo de nota fiscal não há rascunho: confira falta() antes.');
    }

    public function descartar(int $businessId, string $origem, int $origemId): void {}

    public function situacoes(int $businessId, string $origem, array $origemIds): array
    {
        return [];
    }

    public function itens(int $businessId, string $origem, int $origemId): array
    {
        return [];
    }
}

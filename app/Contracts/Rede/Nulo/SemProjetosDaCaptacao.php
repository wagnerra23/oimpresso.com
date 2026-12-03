<?php

declare(strict_types=1);

namespace App\Contracts\Rede\Nulo;

use App\Contracts\Rede\ProjetosDaCaptacao;
use Illuminate\Support\Collection;

/**
 * Sem o módulo da Captação: a associação não tem projeto nem emenda para mostrar (D5 · ADR 0485).
 * Ligada como padrão no AppServiceProvider (`bindIf`); o CaptacaoServiceProvider troca pela real.
 */
final class SemProjetosDaCaptacao implements ProjetosDaCaptacao
{
    public function projetos(int $businessId): Collection
    {
        return collect();
    }

    public function emendas(int $businessId): Collection
    {
        return collect();
    }

    public function emAndamento(int $businessId, int $limite): Collection
    {
        return collect();
    }

    public function contar(int $businessId): ?int
    {
        return null;
    }

    public function titulos(int $businessId): array
    {
        return [];
    }
}

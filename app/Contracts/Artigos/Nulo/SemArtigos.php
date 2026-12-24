<?php

declare(strict_types=1);

namespace App\Contracts\Artigos\Nulo;

use App\Contracts\Artigos\ArtigosDaBase;
use App\User;
use RuntimeException;

/** Sem o módulo da base, ninguém acha artigo. */
final class SemArtigos implements ArtigosDaBase
{
    public function procurar(int $businessId, string $texto, ?User $para = null, int $limite = 5, bool $soPublicos = false): array
    {
        return [];
    }

    public function paraOCliente(int $businessId, string $texto, int $limite = 3): array
    {
        return [];
    }

    public function paraRever(int $businessId, int $meses, int $limite = 100): array
    {
        return [];
    }

    public function conferir(int $businessId, int $id): bool
    {
        return false;
    }

    public function publico(int $businessId, int $id): ?array
    {
        return null;
    }

    public function rascunhar(int $businessId, string $titulo, string $texto, int $autorId): int
    {
        throw new RuntimeException('A base de conhecimento não está ligada nesta empresa.');
    }
}

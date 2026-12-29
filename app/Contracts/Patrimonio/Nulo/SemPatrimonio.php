<?php

declare(strict_types=1);

namespace App\Contracts\Patrimonio\Nulo;

use App\Contracts\Patrimonio\EmprestimoDeBens;
use DomainException;

/** Sem o módulo de Patrimônio: não há bem para emprestar. Padrão do AppServiceProvider (`bindIf`). */
final class SemPatrimonio implements EmprestimoDeBens
{
    public function disponivel(): bool
    {
        return false;
    }

    public function bens(int $businessId): array
    {
        return [];
    }

    public function abertos(int $businessId): array
    {
        return [];
    }

    public function emConserto(int $businessId): array
    {
        return [];
    }

    public function cadastrar(int $businessId, int $autorId, string $nome, int $quantidade): int
    {
        throw $this->falta();
    }

    public function emprestar(int $businessId, int $autorId, int $bemId, int $contactId, int $quantidade, string $prazo): int
    {
        throw $this->falta();
    }

    public function devolver(int $businessId, int $autorId, int $emprestimoId, int $quantidade, int $paraConserto = 0): void
    {
        throw $this->falta();
    }

    public function mandarParaConserto(int $businessId, int $autorId, int $bemId, int $quantidade): void
    {
        throw $this->falta();
    }

    public function consertoPronto(int $businessId, int $consertoId): void
    {
        throw $this->falta();
    }

    private function falta(): DomainException
    {
        return new DomainException('O Patrimônio não está instalado.');
    }
}

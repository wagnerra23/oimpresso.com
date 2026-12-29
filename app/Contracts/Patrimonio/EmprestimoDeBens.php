<?php

declare(strict_types=1);

namespace App\Contracts\Patrimonio;

/**
 * Emprestar bem do Patrimônio a um contato da empresa, com prazo e devolução (US-ASSET-013 · US-ASSOC-062).
 *
 * O cadastro de bens é um só, o do Modules/AssetManagement. Quem empresta a contato (a associação) usa este
 * contrato em vez de ler as tabelas dele. O núcleo liga {@see Nulo\SemPatrimonio} como padrão e o Patrimônio
 * troca pela implementação real.
 *
 * Tier 0 (ADR 0093): `$businessId` explícito em todo método. Quem chama confere antes a permissão e se o
 * contato pode receber. Regra recusada sai como DomainException, com texto para a pessoa.
 */
interface EmprestimoDeBens
{
    /** Há Patrimônio instalado? */
    public function disponivel(): bool;

    /** @return list<array{id: int, nome: string, codigo: string, total: float, emprestados: float, conserto: float, livres: float}> */
    public function bens(int $businessId): array;

    /** @return list<array{id: int, bem: string, contact_id: int, quantidade: float, saiu_em: string, prazo: string}> o que ainda não voltou, pelo prazo */
    public function abertos(int $businessId): array;

    /** @return list<array{id: int, bem: string, quantidade: float, desde: string}> */
    public function emConserto(int $businessId): array;

    public function cadastrar(int $businessId, int $autorId, string $nome, int $quantidade): int;

    /** @param  string  $prazo  AAAA-MM-DD */
    public function emprestar(int $businessId, int $autorId, int $bemId, int $contactId, int $quantidade, string $prazo): int;

    /** Recebe de volta `$quantidade`; dessas, `$paraConserto` ficam paradas até o conserto ficar pronto. */
    public function devolver(int $businessId, int $autorId, int $emprestimoId, int $quantidade, int $paraConserto = 0): void;

    /** Separa para conserto o que está livre. */
    public function mandarParaConserto(int $businessId, int $autorId, int $bemId, int $quantidade): void;

    public function consertoPronto(int $businessId, int $consertoId): void;
}

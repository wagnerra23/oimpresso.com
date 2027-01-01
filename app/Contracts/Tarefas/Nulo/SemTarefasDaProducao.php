<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\TarefaRecusada;
use App\Contracts\Tarefas\TarefasDaProducao;
use App\User;

/** Sem o módulo Essentials não há tarefa: a aba explica e nada é gravado. */
final class SemTarefasDaProducao implements TarefasDaProducao
{
    public function disponivel(User $user, int $businessId): bool
    {
        return false;
    }

    public function pode(User $user, int $businessId): array
    {
        return ['criar' => false, 'atribuir' => false];
    }

    public function lista(User $user, int $businessId, bool $coordena): array
    {
        return ['itens' => [], 'por_os' => [], 'teto' => null, 'teto_feitas' => null];
    }

    public function abrir(User $user, int $businessId, bool $coordena, int $id): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function pessoas(User $user, int $businessId): array
    {
        return [];
    }

    public function criar(User $user, int $businessId, bool $coordena, string $titulo, string $prazo, ?array $os, ?int $responsavelId, string $chave): array
    {
        throw TarefaRecusada::semPermissao();
    }

    public function situar(User $user, int $businessId, bool $coordena, int $id, string $situacao, ?string $motivo, bool $desfazer): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function comentar(User $user, int $businessId, bool $coordena, int $id, string $texto, string $chave): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function assumir(User $user, int $businessId, bool $coordena, int $id): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function mudarPrazo(User $user, int $businessId, bool $coordena, int $id, string $dia): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function mudarPrioridade(User $user, int $businessId, bool $coordena, int $id, string $prioridade): array
    {
        throw TarefaRecusada::naoEncontrada();
    }

    public function mudarPessoas(User $user, int $businessId, bool $coordena, int $id, array $entram, array $saem): ?array
    {
        throw TarefaRecusada::naoEncontrada();
    }
}

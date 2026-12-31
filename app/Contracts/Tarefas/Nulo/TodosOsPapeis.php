<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\PapeisDaEquipe;
use App\User;

/** Sem a Equipe instalada não há papéis: vale só a permissão da tela. */
final class TodosOsPapeis implements PapeisDaEquipe
{
    public function pode(User $quem, string $papel): bool
    {
        return true;
    }

    public function quemFaz(): array
    {
        return [];
    }
}

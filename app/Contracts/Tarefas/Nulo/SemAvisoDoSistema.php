<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas\Nulo;

use App\Contracts\Tarefas\AvisoDoSistema;
use App\User;

/** Sem o módulo da Equipe, não há aviso. */
final class SemAvisoDoSistema implements AvisoDoSistema
{
    public function noAlto(User $pessoa): ?array
    {
        return null;
    }

    public function esperandoODono(): ?array
    {
        return null;
    }

    public function publicadas(array $tarefas, User $pessoa): array
    {
        return [];
    }
}

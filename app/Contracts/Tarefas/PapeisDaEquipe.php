<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;

/** Contrato do núcleo para a gravação da tarefa cobrar o papel de quem está mudando, em qualquer tela. */
interface PapeisDaEquipe
{
    /** A pessoa pode `fazer`, `decidir` ou `publicar`? Verdadeiro para todos com os papéis desligados. */
    public function pode(User $quem, string $papel): bool;

    /** @return array<string, string>  quem pode receber uma tarefa: login => nome */
    public function quemFaz(): array;
}

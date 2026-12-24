<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;

/** Contrato do núcleo para a moldura mostrar, no alto, a manutenção marcada ou o problema em aberto. */
interface AvisoDoSistema
{
    /** @return array<string, mixed>|null */
    public function noAlto(User $pessoa): ?array;
}

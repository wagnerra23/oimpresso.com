<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use Closure;

/** Contrato do núcleo para o pedido de quem relatou (LGPD) alcançar o que a Equipe guardou da tarefa dele. */
interface EsqueceQuemPediu
{
    /** @param  Closure(?string): ?string  $limpar  tira nome, telefone, e-mail e documento do texto */
    public function daTarefa(string $tarefa, ?int $pessoa, Closure $limpar): void;
}

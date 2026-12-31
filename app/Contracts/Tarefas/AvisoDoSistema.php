<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;

/**
 * Contrato do núcleo para o que a empresa de software conta a quem usa: o aviso no alto da tela e as
 * novidades. A Forja implementa; o Voz do Cliente lê por aqui e nunca toca as tabelas dela.
 */
interface AvisoDoSistema
{
    /** @return array<string, mixed>|null */
    public function noAlto(User $pessoa): ?array;

    /**
     * O rascunho da semana que espera o sim do dono, ou nulo.
     *
     * @return array{id: int, titulo: string, texto: string, no_cliente: bool}|null
     */
    public function esperandoODono(): ?array;

    /**
     * Destas tarefas, as que estão numa novidade publicada que esta pessoa pode ler.
     *
     * @param  list<string>  $tarefas
     * @return list<string>
     */
    public function publicadas(array $tarefas, User $pessoa): array;
}

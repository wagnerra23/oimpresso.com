<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/** Contrato do núcleo para a Equipe saber em que versão está o programa instalado de cada cliente. */
interface ProgramaInstalado
{
    /** @return array<int, array{numero: string, visto_em: ?string}>  a versão mais nova de cada empresa, e quando um computador com ela abriu pela última vez */
    public function versoes(): array;
}

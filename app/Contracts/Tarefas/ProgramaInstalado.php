<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/** Contrato do núcleo sobre o programa instalado: a versão de cada cliente e se a empresa usa o programa. */
interface ProgramaInstalado
{
    /** @return array<int, array{numero: string, visto_em: ?string}>  a versão mais nova de cada empresa, e quando um computador com ela abriu pela última vez */
    public function versoes(): array;

    /** A empresa tem algum computador com o programa instalado? */
    public function usa(int $businessId): bool;
}

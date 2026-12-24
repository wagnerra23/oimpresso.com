<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/** Contrato do núcleo para a Equipe saber em que versão está o programa instalado de cada cliente. */
interface ProgramaInstalado
{
    /** @return array<int, string>  a versão mais nova que os computadores de cada empresa informaram */
    public function versoes(): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\Busca;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Uma fonte da busca global de pessoas (PR U2 · U2-02). Cada espaço tem a sua, no módulo dono
 * (associação → associados; clínica → pacientes), registrada em `config/busca.php`. A fonte devolve
 * só o que ESTE usuário pode ver, dentro da empresa dele, e só dado de cadastro: nome, o final do
 * celular ou do CPF e para onde levar. Nada clínico.
 */
interface FonteDePessoas
{
    /** @return list<array{id: int, nome: string, detalhe: string, href: string}> */
    public function buscar(Authenticatable $user, int $businessId, string $busca, int $limite): array;
}

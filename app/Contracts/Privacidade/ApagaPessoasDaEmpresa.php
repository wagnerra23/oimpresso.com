<?php

declare(strict_types=1);

namespace App\Contracts\Privacidade;

/**
 * O contrato da empresa acabou e o prazo de guarda venceu: o módulo tira o que guarda de qualquer pessoa dela, com ficha ou
 * sem. O núcleo chama quem estiver marcado com `DA_EMPRESA`, uma empresa por vez.
 */
interface ApagaPessoasDaEmpresa
{
    public const DA_EMPRESA = 'privacidade.apaga_da_empresa';

    /** @return int quantos registros */
    public function apagarDaEmpresa(int $businessId): int;
}

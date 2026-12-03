<?php

declare(strict_types=1);

namespace Modules\Clinica\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Registro do conselho conferido, visto da clínica (ADR 0474 D1 · C4-02). A clínica NÃO tem regra
 * própria de conselho: a implementação padrão ({@see \Modules\Clinica\Services\RegistroPeloConselho})
 * delega ao serviço único do C3 (`ConferenciaDoConselho`, ADR 0472). Sem o C3, ninguém escreve.
 */
interface RegistroProfissional
{
    /** Cadastra o registro do profissional na clínica e tenta conferir. Devolve a situação (`ativo`, `pendente`, ...). */
    public function cadastrar(int $businessId, Authenticatable $user, string $profissao, string $numero, string $uf): string;

    /** O usuário escreve no prontuário desta profissão, nesta clínica? */
    public function podeEscrever(Authenticatable $user, string $profissao, int $businessId): bool;

    /** Frase para a tela quando não escreve. */
    public function motivo(Authenticatable $user, string $profissao, int $businessId): string;
}
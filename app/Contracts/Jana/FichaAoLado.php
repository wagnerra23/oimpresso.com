<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * O módulo mostra um registro dele ao lado da conversa da Jana (ADR 0501, encaixe "Abrir ao lado").
 * Passo a passo: `memory/requisitos/Jana/RUNBOOK-conectar-modulo.md` §5.
 *
 * Uma classe por tipo de registro, marcada com {@see self::TAG} no ServiceProvider do módulo dono.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA: `$businessId` entra na consulta (Tier 0, ADR 0093), sem confiar em escopo
 *    de sessão, que não vale para superadmin.
 *  - A MESMA PERMISSÃO da tela do registro, nunca mais frouxa.
 *  - Só lê.
 */
interface FichaAoLado
{
    public const TAG = 'jana.ficha-ao-lado';

    /** Nome do tipo no endereço, em letras minúsculas. Ex.: `titulo`. */
    public function tipo(): string;

    /** Não existe, é de outra empresa ou a pessoa não pode ver: `null`, sem dizer qual dos três. */
    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha;
}

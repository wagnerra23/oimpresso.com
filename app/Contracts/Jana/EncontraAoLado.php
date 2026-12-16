<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * O módulo acha um registro dele pelo que a pessoa pediu na conversa da Jana, para abrir ao lado
 * ("mostra a OS 123", "abre o orçamento do João" · RUNBOOK-tela-unica §8 · UC-JUNICA-31). Par da
 * {@see FichaAoLado}: o mesmo `tipo`.
 *
 * Uma classe por tipo de registro, marcada com {@see self::TAG} no ServiceProvider do módulo dono.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA: `$businessId` entra na consulta (Tier 0, ADR 0093).
 *  - SÓ O QUE A PESSOA PODE VER: a mesma permissão da tela do registro. Quem abre confere de novo
 *    pela {@see FichaAoLado}, mas o achar não pode contar registro que a pessoa não vê.
 *  - Só lê, e nunca adivinha: devolve todos os candidatos (até o limite), e quem chama pergunta.
 */
interface EncontraAoLado
{
    public const TAG = 'jana.encontra-ao-lado';

    /** O mesmo `tipo` da {@see FichaAoLado} do registro. */
    public function tipo(): string;

    /** Para a ferramenta da Jana: como a pessoa costuma pedir este registro, em uma frase. */
    public function comoPedir(): string;

    /**
     * Os ids que casam com o pedido, os mais recentes primeiro, no máximo `$limite`. Nenhum: lista
     * vazia, sem dizer se não existe, é de outra empresa ou a pessoa não pode ver.
     *
     * @return list<int>
     */
    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array;
}

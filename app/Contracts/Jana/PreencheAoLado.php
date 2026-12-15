<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * O módulo aceita um rascunho da Jana para um registro dele, que a pessoa salva na tela ao lado
 * (RUNBOOK-tela-unica §8 etapa 2 · UC-JUNICA-34/35). Par do {@see FichaAoLado}: o mesmo `tipo`.
 *
 * Uma classe por tipo de registro, marcada com {@see self::TAG} no ServiceProvider do módulo dono.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA: `$businessId` entra na consulta (Tier 0, ADR 0093).
 *  - A MESMA PERMISSÃO e a MESMA REGRA da tela para mudar o registro: campo que a pessoa não pode
 *    mudar não entra; valor que a regra do módulo recusa volta como `erro`, com a frase da tela.
 *  - NÃO GRAVA NADA: devolve a proposta. Quem grava é a tela, pelo caminho de sempre.
 *  - Valor e estoque, se um dia entrarem, são calculados pelo módulo, nunca vindos do pedido.
 *  - DIZ ANTES O QUE NÃO TEM VOLTA (UC-JUNICA-38): campo que a tela não sabe desfazer depois de salvo
 *    leva `sem_volta` com a frase para a pessoa ler antes de tocar em Salvar. Sem a chave, o módulo
 *    está dizendo que a tela sabe voltar.
 */
interface PreencheAoLado
{
    public const TAG = 'jana.preenche-ao-lado';

    /** O mesmo `tipo` da {@see FichaAoLado} do registro. */
    public function tipo(): string;

    /** Para a ferramenta da Jana: os campos que aceita e os valores possíveis, em uma frase. */
    public function campos(): string;

    /**
     * O id do registro pelo que a pessoa falou (o número dele). Nenhum ou mais de um: `null`, e a
     * Jana pergunta qual. Só na empresa pedida.
     */
    public function achar(int $businessId, string $referencia): ?int;

    /**
     * A proposta conferida pela regra do módulo para esta pessoa.
     *
     * Registro que não existe, de outra empresa ou que a pessoa não pode mudar: `erro` sem dizer
     * qual dos três. Pedido que a regra recusa: `erro` com o motivo da tela.
     *
     * @param  array<string, mixed>  $pedido  o que a Jana pediu, campo => valor novo
     * @return array{ok: true, campos: list<array{campo: string, rotulo: string, de: string|null, para: string, de_rotulo: string, para_rotulo: string, sem_volta?: string}>}|array{ok: false, erro: string}
     */
    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array;
}

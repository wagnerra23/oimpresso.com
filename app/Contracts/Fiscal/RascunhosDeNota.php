<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

/**
 * Nota fiscal em rascunho, pedida pelo núcleo e guardada no módulo fiscal (UC-VLOJ-650 a 669).
 *
 * O que este contrato garante:
 *  - NUNCA transmite: `preparar` só grava o rascunho. Quem transmite é a pessoa, em Fiscal › Notas a transmitir;
 *  - um rascunho por origem (`origem` + `origem_id`): preparar de novo atualiza o mesmo, e a nota já transmitida não muda;
 *  - o rascunho guarda o pedido (peças, quantidades e quem), e não o documento de ninguém: CPF, NCM e endereço são lidos
 *    do cadastro na hora de ver e de transmitir;
 *  - Tier 0 (ADR 0093): a empresa é sempre explícita.
 *
 * O núcleo depende deste contrato; o NfeBrasil implementa e registra no provider dele. Sem o NfeBrasil, vale
 * {@see Nulo\SemRascunhosDeNota}: `falta` diz por quê e nada é gravado.
 *
 * @phpstan-type Pedido array{origem: string, origem_id: int, tipo: string, titulo: string, location_id: int, contact_id?: ?int, destino_location_id?: ?int,
 *     referencia?: ?array{origem: string, origem_id: int}, saiu_em?: ?string, user_id?: ?int,
 *     itens: list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}>}
 * @phpstan-type Situacao array{id: int, situacao: string, numero: ?int, status: ?string, emitida_em: ?string, valor: float, cfop: ?string, pendencias: list<string>, avisos: list<string>}
 */
interface RascunhosDeNota
{
    /** A peça sai para demonstração (o cliente leva para provar). */
    public const DEMONSTRACAO = 'demonstracao';

    /** Volta o que saiu para demonstração. */
    public const RETORNO = 'retorno_demonstracao';

    /** Volta no papel o que ficou com o cliente e foi vendido. */
    public const RETORNO_SIMBOLICO = 'retorno_simbolico';

    /** Transferência entre lojas do mesmo titular. */
    public const TRANSFERENCIA = 'transferencia';

    /** @return list<string> o que falta na empresa antes de qualquer rascunho; vazio = pode preparar */
    public function falta(int $businessId): array;

    /**
     * Grava ou atualiza o rascunho da origem. Nota já transmitida e valendo não muda.
     *
     * @param  Pedido  $pedido
     * @return Situacao
     */
    public function preparar(int $businessId, array $pedido): array;

    /** Tira o rascunho da lista. Não mexe em nota transmitida. */
    public function descartar(int $businessId, string $origem, int $origemId): void;

    /**
     * @param  list<int>  $origemIds
     * @return array<int, Situacao> origem_id => situação, só dos que têm rascunho ou nota
     */
    public function situacoes(int $businessId, string $origem, array $origemIds): array;

    /**
     * As peças que a nota desta origem leva, para quem recebe conferir.
     *
     * @return list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}>
     */
    public function itens(int $businessId, string $origem, int $origemId): array;
}

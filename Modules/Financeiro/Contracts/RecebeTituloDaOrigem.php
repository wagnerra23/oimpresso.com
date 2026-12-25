<?php

declare(strict_types=1);

namespace Modules\Financeiro\Contracts;

/**
 * Porta pública do Financeiro para outro módulo registrar o recebimento da conta que ele mesmo pediu
 * (trio com {@see CriaTituloAReceber} e {@see CancelaTituloDaOrigem}). Grava a baixa do Financeiro, a
 * mesma da Visão Unificada: quem chama não escreve em `fin_titulos` nem em `fin_titulo_baixas`.
 *
 * Garantias: um pedido por vez no título; a mesma `$chave` nunca baixa duas vezes; o valor nunca passa
 * do que está aberto. Tier 0: tudo no `business_id` pedido.
 */
interface RecebeTituloDaOrigem
{
    /**
     * @param  float|null  $valor  null = tudo o que está aberto
     * @param  string  $chave  identifica o pedido (ex.: `consulta:12`): repetir devolve o mesmo resultado
     * @return array{titulo_id: int, recebido: float, aberto: float, repetido: bool}
     *
     * @throws \DomainException sem título, já quitado, valor maior que o aberto ou empresa sem conta
     */
    public function receberDaOrigem(int $businessId, string $origemTipo, int $origemId, ?float $valor, string $meio, int $autorId, string $chave, ?int $parcelaNumero = null, ?int $contaId = null, ?string $observacao = null): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

/**
 * Por que o Emitir da gaveta da venda não deixaria a nota sair agora (UC-SH-35). Cada módulo fiscal responde pelos botões
 * dele, com o mesmo código do botão, e marca a classe com a tag {@see self::TAG} no próprio ServiceProvider. O núcleo
 * (`ProntidaoDaVendaParaFaturar`) não importa módulo: sem nenhum ligado, não há resposta.
 *
 * Só lê: não grava nota, não gasta número e não envia nada. Tier 0: só o `$businessId` recebido.
 */
interface RecusasDoEmitir
{
    public const TAG = 'venda.recusas-do-emitir';

    /**
     * Botão ('55' NF-e, '65' NFC-e, 'nfse') → as recusas dele; lista vazia = a nota sai. Só responde pelos botões pedidos que
     * são deste módulo.
     *
     * @param  list<string>  $botoes
     * @return array<int|string, list<array{error: string, message: string, acao?: array<string, mixed>|null}>>
     */
    public function daVenda(int $businessId, int $transactionId, array $botoes): array;
}

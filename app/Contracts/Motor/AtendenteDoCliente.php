<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Quem responde o cliente final no WhatsApp quando a empresa liga o assistente virtual (US-WA-333).
 *
 * O módulo Whatsapp cuida da conversa (quem pode responder, trava de envio, registro, passar para uma pessoa) e pergunta
 * aqui o que dizer. Quem responde é o módulo do ramo, com o preço e o pedido dele; a Comunicação Visual implementa, e sem
 * ela vale {@see Nulo\SemAtendenteDoCliente}. Tier 0 (ADR 0093): `businessId` vem da mensagem recebida.
 */
interface AtendenteDoCliente
{
    /** A empresa ligou o assistente neste canal de atendimento? */
    public function ativo(int $businessId, int $canalId): bool;

    /**
     * O texto pronto para o cliente. A IA só entende a pergunta; preço, prazo e situação saem do sistema.
     *
     * @param  string|null  $telefone  de quem está falando, como o canal informou
     * @param  list<array{de: 'cliente'|'robo', texto: string}>  $conversa  as últimas mensagens, a mais nova no fim
     * @return array{texto: string, desfecho: 'conversa'|'preco'|'andamento'|'pessoa'|'parar', motivo: string|null, dados: array<string, mixed>}
     *
     * @throws \App\Exceptions\LimiteDeIaAtingido
     */
    public function responder(int $businessId, ?string $telefone, array $conversa): array;

    /** Como o assistente se apresenta na primeira resposta. */
    public function apresentacao(int $businessId): string;
}

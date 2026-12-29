<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * O que a Jana monta pela conversa entra em Artefatos (UC-JUNICA-66, etapa 6): a resposta a um
 * pedido de montar (fazer, montar, preparar ou escrever um relatório, lista, documento ou texto).
 * Orçamento fica no módulo dele (decisão [W] 2026-12-17). Só o dono: quem chama confere antes.
 *
 * Tier 0 (ADR 0093): `business_id` explícito. Sem a Forja vale {@see Nulo\SemArtefatoDaConversa}.
 */
interface ArtefatoDaConversa
{
    /** Guarda a resposta da mensagem; null quando o pedido não é de montar ou não há o que guardar. */
    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?int;
}

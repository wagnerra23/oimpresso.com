<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Uma conversa do atendimento foi aberta, resolvida ou arquivada. Leva ids e situação, sem nome,
 * telefone nem texto do cliente: quem ouve pode mandar para fora (webhook do Connector).
 */
final class ConversaMudouDeSituacao
{
    /** @param array{conversa_id: int, situacao: string, atendimento_id: ?int, fila: ?string, assunto: ?string, chamado_id: ?int} $dados */
    public function __construct(public readonly int $businessId, public readonly array $dados) {}
}

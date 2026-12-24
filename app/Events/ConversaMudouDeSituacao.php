<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Uma conversa do atendimento começou, voltou, mudou de situação ou de responsável. Leva ids e situação, sem nome,
 * telefone nem texto do cliente: quem ouve pode mandar para fora (webhook do Connector).
 */
final class ConversaMudouDeSituacao
{
    /** @param array{conversa_id: int, o_que: 'nova'|'cliente_voltou'|'situacao'|'responsavel', situacao: string, responsavel_id: ?int, atendimento_id: ?int, fila: ?string, assunto: ?string, chamado_id: ?int} $dados */
    public function __construct(public readonly int $businessId, public readonly array $dados) {}
}

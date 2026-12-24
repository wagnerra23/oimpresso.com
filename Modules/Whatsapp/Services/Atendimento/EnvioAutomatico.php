<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Services\Envio\TravaDeEnvioAoCliente;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;

/**
 * Mensagem que o atendimento manda sozinho ao cliente (fora do horário, aviso de encerramento,
 * chamado concluído, pesquisa). Sempre pergunta à trava antes; bloqueado não recebe. Não conta como
 * resposta da equipe: quem mandou foi o sistema.
 */
final class EnvioAutomatico
{
    public function __construct(private readonly EnvioDeTextoNoCanal $envio) {}

    /** @return Message|null a mensagem, se saiu */
    public function enviar(Conversation $conversa, string $texto, string $origem): ?Message
    {
        $biz = (int) $conversa->business_id;
        // No WhatsMeow o id externo é o LID; a lista da trava tem telefones.
        $destino = $conversa->phone_e164 ?: (string) $conversa->customer_external_id;
        if (trim($texto) === '' || $conversa->is_blocked || ! app(TravaDeEnvioAoCliente::class)->permite($destino, $origem, $biz)) {
            return null;
        }
        // SUPERADMIN: roda na fila ou na agenda, sem sessão; empresa explícita.
        $canal = Channel::query()->withoutGlobalScopes()->where('business_id', $biz)->where('id', $conversa->channel_id)->where('status', 'active')->first();
        if ($canal === null) {
            return null;
        }
        $m = Message::query()->withoutGlobalScopes()->create([
            'business_id' => $biz, 'conversation_id' => $conversa->id, 'direction' => Message::DIRECTION_OUTBOUND, 'provider' => $canal->type,
            'type' => 'text', 'body' => $texto, 'status' => Message::STATUS_QUEUED, 'sender_kind' => 'system', 'is_internal_note' => false,
        ]);

        return $this->envio->despachar($m, $conversa, $canal, $texto)['ok'] ? $m : null;
    }
}

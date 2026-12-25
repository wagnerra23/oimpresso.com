<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Facades\Log;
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
        $m = $this->preparar($conversa, $texto, $origem);

        return $m !== null && $this->entregar($m, $conversa) ? $m : null;
    }

    /** Pode sair? Então grava na fila, sem mandar: quem precisa registrar algo antes do envio usa os dois passos. */
    public function preparar(Conversation $conversa, string $texto, string $origem): ?Message
    {
        $biz = (int) $conversa->business_id;
        // No WhatsMeow o id externo é o LID; a lista da trava tem telefones.
        $destino = $conversa->phone_e164 ?: (string) $conversa->customer_external_id;
        if (trim($texto) === '' || $conversa->is_blocked || self::demais($conversa) || ! app(TravaDeEnvioAoCliente::class)->permite($destino, $origem, $biz)) {
            return null;
        }
        $canal = $this->canal($conversa);

        // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
        return $canal === null ? null : Message::query()->withoutGlobalScopes()->create([
            'business_id' => $biz, 'conversation_id' => $conversa->id, 'direction' => Message::DIRECTION_OUTBOUND, 'provider' => $canal->type,
            'type' => 'text', 'body' => $texto, 'status' => Message::STATUS_QUEUED, 'sender_kind' => 'system', 'is_internal_note' => false,
        ]);
    }

    public function entregar(Message $m, Conversation $conversa): bool
    {
        $canal = $this->canal($conversa);

        return $canal !== null && $this->envio->despachar($m, $conversa, $canal, (string) $m->body)['ok'];
    }

    /** Do outro lado pode haver outro robô: depois de tantas mensagens automáticas na mesma hora, o sistema se cala. */
    private const POR_HORA = 10;

    public static function demais(Conversation $conversa): bool
    {
        // SUPERADMIN: roda na fila ou na agenda, sem sessão; empresa explícita.
        $n = Message::query()->withoutGlobalScopes()->where('business_id', (int) $conversa->business_id)->where('conversation_id', $conversa->id)->where('direction', Message::DIRECTION_OUTBOUND)
            ->where('is_internal_note', false)->whereIn('sender_kind', ['bot', 'system'])->where('created_at', '>=', now()->subHour())->count();
        if ($n >= self::POR_HORA) {
            Log::warning('[atendimento.automatico] muitas mensagens automáticas em uma hora', ['business_id' => $conversa->business_id, 'conversation_id' => $conversa->id]);
        }

        return $n >= self::POR_HORA;
    }

    private function canal(Conversation $conversa): ?Channel
    {
        // SUPERADMIN: roda na fila ou na agenda, sem sessão; empresa explícita.
        return Channel::query()->withoutGlobalScopes()->where('business_id', (int) $conversa->business_id)->where('id', $conversa->channel_id)->where('status', 'active')->first();
    }
}

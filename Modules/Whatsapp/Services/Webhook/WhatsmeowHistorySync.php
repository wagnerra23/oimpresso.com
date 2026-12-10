<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Webhook;

/**
 * Converte o evento `HistorySync` do WuzAPI/whatsmeow em eventos no MESMO formato do
 * evento `Message` ao vivo ({Info, Message}), para gravar pelo mesmo caminho
 * (`ProcessIncomingWebhookJob::upsertMessageWhatsmeow`) e resolver a conversa igual.
 *
 * Formato de entrada (events.HistorySync serializado pelo Go, protobuf em lowerCamel):
 *   event.Data.conversations[] = { ID, pnJID?, messages[] = { message: WebMessageInfo } }
 *   WebMessageInfo = { key: {remoteJID, fromMe, ID, participant?}, message: {...},
 *                      messageTimestamp (epoch s), pushName? }
 *
 * Origem (2026-12-10): canal de suporte biz=1 ficou deslogado 04/11→10/12; ao reparear o
 * celular reenviou ~17 mil msgs por HistorySync, que o oimpresso não assinava — ficaram só
 * no daemon. Pura (sem I/O) para o teste cobrir o formato sem daemon.
 */
final class WhatsmeowHistorySync
{
    /** Chaves de `message` que não são conteúdo (aviso de protocolo, reação, chave de grupo). */
    private const SEM_CONTEUDO = ['messageContextInfo', 'protocolMessage', 'reactionMessage', 'senderKeyDistributionMessage'];

    /**
     * @param  array<string, mixed>  $payload  payload já desembrulhado pelo controller
     * @return list<array{Info: array<string, mixed>, Message: array<string, mixed>}>
     */
    public static function paraEventos(array $payload): array
    {
        $data = $payload['event']['Data'] ?? $payload['event']['data'] ?? $payload['Data'] ?? [];
        $eventos = [];

        foreach ((array) ($data['conversations'] ?? []) as $conv) {
            $chat = (string) ($conv['ID'] ?? $conv['id'] ?? '');
            if ($chat === '' || ! self::ehConversa($chat)) {
                continue; // grupo, status, lista de transmissão e canal ficam de fora (igual ao tempo real)
            }
            $telefoneJid = (string) ($conv['pnJID'] ?? '');

            foreach ((array) ($conv['messages'] ?? []) as $item) {
                $web = $item['message'] ?? [];
                $key = $web['key'] ?? [];
                $id = (string) ($key['ID'] ?? $key['id'] ?? '');
                $conteudo = (array) ($web['message'] ?? []);
                if ($id === '' || ! self::temConteudo($conteudo)) {
                    continue;
                }
                $fromMe = ($key['fromMe'] ?? false) === true;
                $remoto = (string) ($key['remoteJID'] ?? $key['remoteJid'] ?? $chat);

                $eventos[] = [
                    'Info' => [
                        'Chat' => $chat,
                        'Sender' => $fromMe ? '' : (string) ($key['participant'] ?? $remoto),
                        // o tempo real tira o telefone do SenderAlt; no histórico ele vem no pnJID da conversa
                        'SenderAlt' => $telefoneJid !== '' ? $telefoneJid : $remoto,
                        'IsFromMe' => $fromMe,
                        'ID' => $id,
                        'Timestamp' => $web['messageTimestamp'] ?? null,
                        'PushName' => $web['pushName'] ?? null,
                        'Type' => 'text',
                    ],
                    'Message' => $conteudo,
                ];
            }
        }

        return $eventos;
    }

    /** Mensagem com algo além de aviso de protocolo, reação ou chave de grupo. */
    public static function temConteudo(array $message): bool
    {
        return array_diff(array_keys($message), self::SEM_CONTEUDO) !== [];
    }

    /** Conversa 1:1 — grupo, status, lista de transmissão e canal ficam de fora (igual ao tempo real). */
    public static function ehConversa(string $jid): bool
    {
        return ! str_starts_with($jid, 'status@')
            && ! str_contains($jid, '@g.us')
            && ! str_contains($jid, '@broadcast')
            && ! str_contains($jid, '@newsletter');
    }
}

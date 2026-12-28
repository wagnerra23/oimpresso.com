<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Webhook;

use App\Util\OtelHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use App\Scopes\ScopeByBusiness;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Contacts\LidPhoneResolver;

/**
 * MessagePersister — extrai a lógica de Message::firstOrCreate compartilhada
 * entre webhook real-time (ChannelBaileysWebhookController::handleMessage)
 * e import histórico Baileys (US-WA-080 — ImportHistoryCommand).
 *
 * Mesma idempotência (firstOrCreate keyed em business_id + provider_message_id),
 * mesma extração de body/type/media meta, mesma sanitization MIME, mesma
 * normalização customer_external_id E.164. NÃO dispara DownloadMediaJob nem
 * Centrifugo publish — caller decide (real-time dispatcha; import histórico
 * normalmente NÃO dispara pra não afogar a fila com 90d × N msgs).
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093):
 * - business_id obrigatório no construtor (caller resolve via Channel)
 * - withoutGlobalScope explícito em queries (CLI/webhook sem session user)
 * - Comentário SUPERADMIN justifica o bypass
 *
 * @see Modules/Whatsapp/Http/Controllers/Api/ChannelBaileysWebhookController.php
 * @see Modules/Whatsapp/Console/Commands/ImportHistoryCommand.php
 * @see memory/decisions/0135-omnichannel-inbox-arquitetura.md
 */
class MessagePersister
{
    public function __construct(
        protected readonly Channel $channel,
    ) {
    }

    /**
     * Persiste 1 message vinda do daemon Baileys (webhook real-time OU
     * import histórico). Idempotente por (business_id, provider_message_id).
     *
     * @param  array  $data  Payload `data` do daemon, shape:
     *   - key.remoteJid, key.id, key.fromMe
     *   - key.senderPn (opcional, Baileys 6.7.x legacy)
     *   - key.remoteJidAlt (opcional, Baileys 7.x — espelho PN/LID do remoteJid)
     *   - key.participantAlt (opcional, Baileys 7.x — espelho em grupos)
     *   - message (proto raw)
     *   - push_name (opcional)
     *   - timestamp (unix ts, opcional — usado quando histórico, p/ created_at)
     *   - media_url / mime / size_bytes / duration_s / filename (opcional)
     * @param  bool  $bumpUnread  Real-time bump unread_count + last_inbound_at.
     *                            Import histórico = false pra não poluir Inbox.
     * @return PersistResult
     */
    public function persist(array $data, bool $bumpUnread = true): PersistResult
    {
        return OtelHelper::spanBiz('whatsapp.webhook.message_persist', function () use ($data, $bumpUnread) {
            return $this->doPersist($data, $bumpUnread);
        }, [
            'channel_id' => $this->channel->id,
            'channel_type' => $this->channel->type,
            'bump_unread' => $bumpUnread,
            'is_history_sync' => (bool) ($data['is_history_sync'] ?? false),
        ]);
    }

    /**
     * @internal Implementação real do persist — wrapped por OTel span em persist().
     */
    protected function doPersist(array $data, bool $bumpUnread = true): PersistResult
    {
        $msgKey = $data['key'] ?? [];
        $remoteJid = $msgKey['remoteJid'] ?? null;
        $senderPn = $msgKey['senderPn'] ?? null;
        // Baileys 7.x — remoteJidAlt traz o JID alternativo (se remoteJid é
        // @lid, alt é @s.whatsapp.net e vice-versa). Não vem em payload 6.7.x
        // legacy — ler como opcional preserva back-compat.
        $remoteJidAlt = $msgKey['remoteJidAlt'] ?? null;
        $providerMessageId = $msgKey['id'] ?? null;
        $fromMe = (bool) ($msgKey['fromMe'] ?? false);
        $pushName = $data['push_name'] ?? null;
        $timestamp = isset($data['timestamp']) ? (int) $data['timestamp'] : null;

        if (! $remoteJid && ! $senderPn && ! $remoteJidAlt) {
            return PersistResult::skipped('no_remote_jid');
        }

        if (! $providerMessageId) {
            return PersistResult::skipped('no_provider_message_id');
        }

        // E.164 resolution — prioridade:
        //   1. senderPn (Baileys 6.7.x legacy, ainda válido em 7.x quando vier)
        //   2. remoteJidAlt se for @s.whatsapp.net (Baileys 7.x novo)
        //   3. remoteJid se for @s.whatsapp.net normal
        //   4. fallback remoteJid bruto (caso @lid → controller resolve via cache)
        if ($senderPn && str_contains((string) $senderPn, '@s.whatsapp.net')) {
            $resolvedJid = $senderPn;
        } elseif ($remoteJidAlt && str_contains((string) $remoteJidAlt, '@s.whatsapp.net')) {
            // Baileys 7.x — remoteJidAlt entrega phone real quando remoteJid é @lid.
            $resolvedJid = $remoteJidAlt;
        } else {
            $resolvedJid = $remoteJid;
        }
        $rawNumber = preg_replace('/@.+$/', '', (string) $resolvedJid);
        $customerExternalId = '+' . $rawNumber;

        // INCIDENT 2026-05-14 P0-3: history-sync path ANTES ignorava o
        // LidPhoneResolver — só o ChannelBaileysWebhookController real-time
        // consultava. Resultado: 81 msgs do Wagner (`remoteJid=<LID>@lid`
        // sem `senderPn`) caíram no contato errado pois MessagePersister
        // não trocava o LID pelo phone cacheado. Espelha o controller
        // [ChannelBaileysWebhookController:289-312] mantendo log auditoria
        // distinguindo history-sync vs real-time (signals diferentes).
        if (is_string($remoteJid) && str_contains($remoteJid, '@lid')) {
            $resolver = app(LidPhoneResolver::class);
            $senderPnHasPhone = is_string($senderPn) && str_contains($senderPn, '@s.whatsapp.net');

            if ($senderPnHasPhone) {
                $resolver->record($this->channel->business_id, $remoteJid, $senderPn);
            } else {
                $cachedPhone = $resolver->resolve($this->channel->business_id, $remoteJid);
                if ($cachedPhone !== null && $cachedPhone !== $customerExternalId) {
                    Log::info('[whatsapp.persister.lid_resolved_to_different_phone]', [
                        'business_id' => $this->channel->business_id,
                        'lid_prefix' => substr(preg_replace('/@.+$/', '', $remoteJid), 0, 6) . '...',
                        'is_history_sync' => $data['is_history_sync'] ?? false,
                    ]);
                    $customerExternalId = $cachedPhone;
                } elseif ($cachedPhone === null) {
                    $resolver->record($this->channel->business_id, $remoteJid, null);
                }
            }
        }

        // PR1 — Schema 3-identifiers (LID + phone_e164 + BSUID).
        // Extrai cada ID quando disponível no payload. Coexistem — não é
        // "ou-ou": uma msg pode chegar com LID (`remoteJid`) E phone real
        // (`senderPn`, Baileys 6.8+). BSUID só em Cloud API webhooks.
        // Roda APÓS o resolver P0-3 acima — assim phoneValue captura o
        // phone real cacheado quando customer_external_id foi atualizado.
        //
        // Estudo protocol-level: memory/sessions/2026-05-15-estudo-whatsapp-protocol-vs-oimpresso.md
        $lidValue = null;
        $phoneValue = null;
        $bsuidValue = null;

        if (is_string($remoteJid) && str_contains($remoteJid, '@lid')) {
            $lidValue = preg_replace('/@.+$/', '', $remoteJid);
        }

        if (is_string($senderPn) && str_contains($senderPn, '@s.whatsapp.net')) {
            $phoneValue = '+' . preg_replace('/@.+$/', '', $senderPn);
        } elseif (str_starts_with($customerExternalId, '+')
            && ! ($lidValue !== null && $customerExternalId === '+' . $lidValue)
        ) {
            // Resolver P0-3 (acima) já trocou customer_external_id pelo phone real,
            // OU remoteJid veio direto como `@s.whatsapp.net` (sem senderPn).
            // Guarda: se customer_external_id === '+' . $lidValue, é apenas o LID
            // mascarado de phone (não temos phone real ainda).
            $phoneValue = $customerExternalId;
        }

        if (isset($data['contact']['user_id']) && is_scalar($data['contact']['user_id'])) {
            $bsuidValue = (string) $data['contact']['user_id'];
        }

        // Body + type derivação (espelha controller:148-164 + caption fallback)
        $messageProto = $data['message'] ?? [];
        $body = $messageProto['conversation']
            ?? $messageProto['extendedTextMessage']['text']
            ?? null;

        $type = match (true) {
            isset($messageProto['imageMessage']) => 'image',
            isset($messageProto['documentMessage']) => 'document',
            isset($messageProto['audioMessage']) => 'audio',
            isset($messageProto['videoMessage']) => 'video',
            isset($messageProto['stickerMessage']) => 'image',
            isset($messageProto['locationMessage']) => 'location',
            isset($messageProto['contactMessage']) => 'contacts',
            default => 'text',
        };

        // Media meta — preferindo flat daemon, fallback proto aninhado
        $mediaProto = $messageProto['imageMessage']
            ?? $messageProto['audioMessage']
            ?? $messageProto['videoMessage']
            ?? $messageProto['documentMessage']
            ?? $messageProto['stickerMessage']
            ?? null;

        $mediaUrl = $data['media_url'] ?? null;
        $mediaMimeRaw = $data['mime']
            ?? ($mediaProto['mimetype'] ?? null);
        $mediaMime = $mediaMimeRaw
            ? trim(explode(';', (string) $mediaMimeRaw, 2)[0])
            : null;
        $mediaSize = isset($data['size_bytes'])
            ? (int) $data['size_bytes']
            : (isset($mediaProto['fileLength']) ? (int) $mediaProto['fileLength'] : null);
        $mediaDuration = isset($data['duration_s'])
            ? (int) $data['duration_s']
            : (isset($mediaProto['seconds']) ? (int) $mediaProto['seconds'] : null);
        $mediaFilename = $data['filename']
            ?? ($mediaProto['fileName'] ?? null);

        // Caption fallback (espelha controller:209-214)
        if ($body === null) {
            $body = $messageProto['imageMessage']['caption']
                ?? $messageProto['videoMessage']['caption']
                ?? $messageProto['documentMessage']['caption']
                ?? null;
        }

        // Filtro msgs protocol vazias (espelha controller:227-233)
        if ($body === null && $type === 'text') {
            return PersistResult::skipped('protocol_msg_ignored');
        }

        // SUPERADMIN: CLI sem session user — bypass global scope justificado (ADR 0093)
        $existingConv = Conversation::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->channel->business_id)
            ->where('channel_id', $this->channel->id)
            ->where('customer_external_id', $customerExternalId)
            ->first();

        // E1 · ADR 0478: eco "enviado por mim" de mensagem sigilosa (PIN) — também no history.sync.
        $payloadGravado = $data;
        if ($fromMe && ($mascarado = \Modules\Whatsapp\Services\Notify\EcoSigiloso::mascarar((int) $this->channel->business_id, is_string($body) ? $body : null)) !== null) {
            $body = $mascarado;
            $payloadGravado = ['eco_sigiloso' => true];
        }

        // Drop inbound de blocked (espelha controller:246-256)
        if ($existingConv && $existingConv->is_blocked && ! $fromMe) {
            return PersistResult::skipped('inbound_dropped_blocked', $existingConv);
        }

        $conversation = Conversation::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->firstOrCreate(
                [
                    'business_id' => $this->channel->business_id,
                    'channel_id' => $this->channel->id,
                    'customer_external_id' => $customerExternalId,
                ],
                [
                    'contact_name' => $pushName ?: $customerExternalId,
                    'status' => 'open',
                    'bot_handling' => false,
                    'last_inbound_at' => $bumpUnread ? now() : null,
                    'last_message_at' => $bumpUnread ? now() : null,
                    'unread_count' => 0,
                    // PR1 — schema 3-identifiers (defaults na criação)
                    'lid' => $lidValue,
                    'phone_e164' => $phoneValue,
                    'bsuid' => $bsuidValue,
                ]
            );

        // Atualiza contact_name se push_name veio E o atual era só E.164
        if ($pushName && $conversation->contact_name === $customerExternalId) {
            $conversation->contact_name = $pushName;
            $conversation->save();
        }

        // PR1 — Backfill 3-identifiers em conv pré-existente (sem PR1).
        // Só preenche se a coluna está NULL e a msg atual trouxe ID novo.
        // NÃO sobrescreve valor preexistente (audit trail preservado).
        $identityUpdates = [];
        if ($lidValue !== null && $conversation->lid === null) {
            $identityUpdates['lid'] = $lidValue;
        }
        if ($phoneValue !== null && $conversation->phone_e164 === null) {
            $identityUpdates['phone_e164'] = $phoneValue;
        }
        if ($bsuidValue !== null && $conversation->bsuid === null) {
            $identityUpdates['bsuid'] = $bsuidValue;
        }
        if (! empty($identityUpdates)) {
            $conversation->forceFill($identityUpdates)->save();
        }

        // provider_message_id é UNIQUE global no banco, mas a busca é por empresa: o mesmo
        // id em outra empresa chega aqui como colisão. A mensagem da primeira fica intacta
        // e este webhook não pode cair nem entrar em retry.
        try {
            // SUPERADMIN: ADR 0093 — webhook/CLI sem session user
            $message = Message::query()
                ->withoutGlobalScope(ScopeByBusiness::class)
                ->firstOrCreate(
                    [
                        'business_id' => $this->channel->business_id,
                        'provider_message_id' => $providerMessageId,
                    ],
                    [
                        'conversation_id' => $conversation->id,
                        'direction' => $fromMe ? 'outbound' : 'inbound',
                        'provider' => $this->channel->type,
                        'type' => $type,
                        'body' => $body,
                        'payload' => $payloadGravado,
                        'status' => $fromMe ? 'sent' : 'received',
                        'sender_kind' => $fromMe ? 'human' : null,
                        'media_url' => $mediaUrl,
                        'media_mime' => $mediaMime,
                        'media_size_bytes' => $mediaSize,
                        'media_duration_s' => $mediaDuration,
                        'media_filename' => $mediaFilename,
                    ]
                );
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            Log::warning('[whatsapp.persist.provider_message_id_colisao]', [
                'business_id' => $this->channel->business_id,
                'channel_id' => $this->channel->id,
            ]);

            return PersistResult::skipped('provider_message_id_colisao');
        }

        // Para import histórico: tenta backdate `created_at` pro timestamp
        // real da mensagem. Eloquent ignora created_at no $fillable do
        // Message — usa UPDATE direto sem timestamps. Só backdates em ROW
        // recém criada pra não reescrever histórico já preservado.
        if ($message->wasRecentlyCreated && $timestamp !== null && ! $bumpUnread) {
            $createdAt = \Carbon\Carbon::createFromTimestamp($timestamp);
            Message::query()
                ->withoutGlobalScope(ScopeByBusiness::class)
                ->where('id', $message->id)
                ->update([
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            $message->created_at = $createdAt;
            $message->updated_at = $createdAt;
        }

        // Real-time: bump unread + last_*_at. Import histórico: skip.
        if ($message->wasRecentlyCreated && $bumpUnread) {
            $conversation->forceFill([
                'last_message_at' => now(),
                'last_inbound_at' => $fromMe ? $conversation->last_inbound_at : now(),
                'last_outbound_at' => $fromMe ? now() : $conversation->last_outbound_at,
                'unread_count' => $fromMe ? $conversation->unread_count : $conversation->unread_count + 1,
                'status' => $fromMe ? $conversation->status : $conversation->situacaoDepoisDe($type, $message->body, (int) $message->id),
            ])->save();
        }

        return $message->wasRecentlyCreated
            ? PersistResult::created($conversation, $message)
            : PersistResult::duplicate($conversation, $message);
    }
}

/**
 * Resultado tipado da operação — caller decide o que fazer (dispatch
 * DownloadMediaJob, publish Centrifugo, log stats etc).
 */
class PersistResult
{
    public function __construct(
        public readonly string $outcome, // created | duplicate | skipped
        public readonly string $note,
        public readonly ?Conversation $conversation = null,
        public readonly ?Message $message = null,
    ) {
    }

    public static function created(Conversation $c, Message $m): self
    {
        return new self('created', 'message_persisted', $c, $m);
    }

    public static function duplicate(Conversation $c, Message $m): self
    {
        return new self('duplicate', 'message_duplicate_ignored', $c, $m);
    }

    public static function skipped(string $note, ?Model $conv = null): self
    {
        return new self('skipped', $note, $conv instanceof Conversation ? $conv : null, null);
    }

    public function wasCreated(): bool
    {
        return $this->outcome === 'created';
    }

    public function wasDuplicate(): bool
    {
        return $this->outcome === 'duplicate';
    }

    public function wasSkipped(): bool
    {
        return $this->outcome === 'skipped';
    }
}

<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Scopes\ScopeByBusiness;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Audio\Contracts\AudioTranscriber;
use Modules\Whatsapp\Services\Midia\MidiaDaConversa;

/**
 * US-WA-072 — Transcrição de áudio inbound via Whisper.
 *
 * Encadeado pelo `DownloadMediaJob` quando `type=audio`. Lê arquivo do disco
 * privado, chama `WhisperTranscriber::transcribe()` e grava em
 * `messages.media_transcription`.
 *
 * Rate limit anti-abuse: 100min/business/dia. Cache key per-business per-day
 * incrementa a duração estimada (10s/áudio default — Baileys nem sempre
 * envia duration, assumimos 10s no pior caso conservador).
 *
 * Custo metering: Log estruturado com tag `whatsapp_audio` — facilita query
 * agregada pro Daily Brief. Não cria row em `mcp_usage_costs` ainda (US
 * separada — adiar até estabilizar).
 *
 * Multi-tenant Tier 0 (ADR 0093): `$businessId` no constructor.
 *
 * @see memory/requisitos/Whatsapp/SPEC.md US-WA-072
 */
class TranscribeAudioJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Fila própria, com worker no Kernel. A `whatsapp` não serve: o Whisper leva até 60s de HTTP,
     * o worker dela corta em 60s, e a mensagem entrante esperaria atrás do áudio.
     */
    public const FILA = 'whatsapp-audio';

    public int $tries = 2;

    /** Acima do HTTP de 60s do Whisper e abaixo do retry_after=90 da conexão database. */
    public int $timeout = 75;

    public function backoff(): array
    {
        return [60, 600];
    }

    public function __construct(
        public int $businessId,
        public int $messageId,
    ) {
        $this->onQueue(self::FILA);
    }

    /**
     * Quem decide é o CANAL de atendimento da conversa (`channels.transcreve_audio`), decisão [W]
     * 2026-12-11: "preciso por canal de atendimento. Cada cliente vai pagar pelo uso". O canal nasce
     * desligado; quem liga aceita mandar o áudio ao provedor e pagar pelo uso.
     *
     * Substitui a trava por empresa de saúde (PR C1, ADR 0476), que lia o pacote inteiro e misturava
     * módulos: a WR2 tem o Fisio só para testar e treinar e perdeu a transcrição do WhatsApp
     * ([W]: "não misture os módulos"). Empresa de saúde segue protegida pelo padrão desligado.
     */
    public static function canalTranscreve(int $businessId, int $conversationId): bool
    {
        if ($businessId <= 0 || $conversationId <= 0 || ! Schema::hasColumn('channels', 'transcreve_audio')) {
            return false;
        }

        return (bool) DB::table('conversations')
            ->join('channels', 'channels.id', '=', 'conversations.channel_id')
            ->where('conversations.business_id', $businessId)
            ->where('channels.business_id', $businessId)
            ->where('conversations.id', $conversationId)
            ->value('channels.transcreve_audio');
    }

    public function handle(AudioTranscriber $transcriber): void
    {
        $message = Message::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->businessId)
            ->where('id', $this->messageId)
            ->first();

        if (! $message) {
            Log::warning('[transcribe_audio] message not found', [
                'business_id' => $this->businessId,
                'message_id' => $this->messageId,
            ]);
            return;
        }

        if ($message->type !== 'audio') {
            return;
        }

        if (! self::canalTranscreve($this->businessId, (int) $message->conversation_id)) {
            return; // canal desligado (ou desligado depois que o job entrou na fila)
        }

        if (! $message->media_url) {
            Log::warning('[transcribe_audio] media_url empty (download falhou?)', [
                'message_id' => $message->id,
            ]);
            return;
        }

        // Rate limit anti-abuse: 100min/business/dia (config-driven)
        $maxMinutesDay = (int) config('whatsapp.audio.transcription.rate_limit_minutes_per_day', 100);
        $cacheKey = sprintf('wa_audio_minutes:%d:%s', $this->businessId, now()->format('Y-m-d'));
        $estDurationS = $message->media_duration_s ?? 10;
        $estDurationMin = max(1, (int) ceil($estDurationS / 60));

        $usedMinutes = (int) Cache::get($cacheKey, 0);
        if (($usedMinutes + $estDurationMin) > $maxMinutesDay) {
            Log::warning('[transcribe_audio] rate limit hit — skipping', [
                'business_id' => $this->businessId,
                'used_minutes' => $usedMinutes,
                'limit' => $maxMinutesDay,
            ]);
            $message->forceFill([
                'media_transcription' => '[transcrição não disponível: limite diário atingido]',
            ])->save();
            return;
        }

        $absolutePath = MidiaDaConversa::caminhoLocal($message->media_url);
        if ($absolutePath === null || ! is_file($absolutePath)) {
            Log::warning('[transcribe_audio] file not found on disk', [
                'message_id' => $message->id,
                'path' => $message->media_url,
            ]);
            return;
        }

        try {
            $text = $transcriber->transcribe($absolutePath, 'pt');
        } catch (\Throwable $e) {
            Log::warning('[transcribe_audio] transcriber failed', [
                'message_id' => $message->id,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ]);
            throw $e; // permite retry com backoff
        }

        $message->forceFill([
            'media_transcription' => $text !== '' ? $text : '[áudio sem fala detectada]',
        ])->save();

        $this->registrarUso($message);

        // Incrementa rate-limit counter + TTL 24h
        Cache::put(
            $cacheKey,
            $usedMinutes + $estDurationMin,
            Carbon::tomorrow()->endOfDay(),
        );

        Log::info('[transcribe_audio] done', [
            'business_id' => $this->businessId,
            'message_id' => $message->id,
            'duration_s' => $estDurationS,
            'chars' => mb_strlen($text),
            'tag' => 'whatsapp_audio',
        ]);
    }

    /**
     * Um registro por áudio transcrito: base da cobrança por uso (empresa, canal, segundos).
     * `insertOrIgnore` na chave (empresa, mensagem): o retry do job não cobra duas vezes.
     */
    private function registrarUso(Message $message): void
    {
        if (! Schema::hasTable('whatsapp_transcricao_usos')) {
            return;
        }
        $canal = DB::table('conversations')
            ->where('business_id', $this->businessId)
            ->where('id', (int) $message->conversation_id)
            ->value('channel_id');

        DB::table('whatsapp_transcricao_usos')->insertOrIgnore([
            'business_id' => $this->businessId,
            'channel_id' => $canal !== null ? (int) $canal : null,
            'message_id' => (int) $message->id,
            'segundos' => $message->media_duration_s !== null ? (int) $message->media_duration_s : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Uso do canal no mês corrente, para a tela do canal: áudios transcritos e segundos somados
     * (só os que têm duração conhecida). Sempre filtrado pela empresa (Tier 0).
     *
     * @return array{audios: int, segundos: int, sem_duracao: int}
     */
    public static function usoDoMes(int $businessId, int $channelId): array
    {
        if (! Schema::hasTable('whatsapp_transcricao_usos')) {
            return ['audios' => 0, 'segundos' => 0, 'sem_duracao' => 0];
        }
        $linha = DB::table('whatsapp_transcricao_usos')
            ->where('business_id', $businessId)
            ->where('channel_id', $channelId)
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('count(*) as audios, coalesce(sum(segundos), 0) as segundos, sum(case when segundos is null then 1 else 0 end) as sem_duracao')
            ->first();

        return [
            'audios' => (int) ($linha->audios ?? 0),
            'segundos' => (int) ($linha->segundos ?? 0),
            'sem_duracao' => (int) ($linha->sem_duracao ?? 0),
        ];
    }
}

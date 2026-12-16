<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Grava um pedaço do `HistorySync` whatsmeow (até 200 msgs) pelo mesmo caminho do tempo
 * real, em modo histórico (sem não-lida, sem realtime, sem regredir a última mensagem).
 * Idempotente: `provider_message_id` já gravado é pulado — re-pareamento reenvia tudo.
 *
 * Mesma fila do histórico Baileys (`database` / `whatsapp-history`), que tem worker próprio.
 *
 * @see \Modules\Whatsapp\Services\Webhook\WhatsmeowHistorySync
 * @see \Modules\Whatsapp\Http\Controllers\Api\WhatsmeowWebhookController
 */
class PersistWhatsmeowHistorySyncJob implements ShouldQueue, \Illuminate\Contracts\Queue\ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const TAMANHO_DO_PEDACO = 200;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  list<array{Info: array<string, mixed>, Message: array<string, mixed>}>  $eventos
     */
    public function __construct(
        public readonly int $businessId,
        public readonly int $channelId,
        public readonly string $instanceName,
        public readonly array $eventos,
    ) {
        $this->onConnection('database');
        $this->onQueue('whatsapp-history');
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(): void
    {
        $erros = 0;
        foreach ($this->eventos as $evento) {
            try {
                (new ProcessIncomingWebhookJob(
                    $this->businessId,
                    'whatsmeow',
                    ['instanceName' => $this->instanceName, 'event' => $evento, 'provider' => 'whatsmeow'],
                    null,
                    historico: true,
                ))->handle();
            } catch (\Throwable $e) {
                $erros++;
                Log::warning('whatsapp.whatsmeow.history_sync.msg_falhou', [
                    'business_id' => $this->businessId,
                    'channel_id' => $this->channelId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::channel('single')->info('[whatsapp.whatsmeow.history-sync] pedaço processado', [
            'metric_name' => 'whatsapp_history_chunk_processed',
            'provider' => 'whatsmeow',
            'business_id' => $this->businessId,
            'channel_id' => $this->channelId,
            'messages_count' => count($this->eventos),
            'errors' => $erros,
        ]);
    }
}

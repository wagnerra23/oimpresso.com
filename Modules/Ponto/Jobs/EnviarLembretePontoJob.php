<?php

declare(strict_types=1);

namespace Modules\Ponto\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use Modules\Ponto\Entities\PushDispositivo;
use Modules\Ponto\Services\Push\FcmClient;

/**
 * Envia o lembrete de bater ponto aos aparelhos ativos de UM usuário (ADR 0423 §5).
 *
 * Tier 0 ([ADR 0093]): `$businessId` vem no constructor e filtra explicitamente — fora de
 * sessão o global scope não protege. Com a fila `sync` do Hostinger roda no mesmo tick do
 * comando, sem worker.
 *
 * Conteúdo genérico, sem dado sensível (ADR 0423 §7). O push nunca bate ponto.
 *
 * Falha (auditoria Ponto 2026-12-22): o comando grava a linha em `ponto_push_envios` ANTES
 * de despachar, para não mandar duas vezes. Se nenhum aparelho recebeu (exceção do FCM ou
 * todos com ERRO), o Job lança; com worker ele tenta de novo (`tries`/`backoff`), e no fim
 * `failed()` apaga a linha e loga, para o registro não dizer "enviado" sem ter saído.
 */
class EnviarLembretePontoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const ROTULOS = [
        'ENTRADA' => 'Entrada',
        'ALMOCO_INICIO' => 'Saída para o almoço',
        'ALMOCO_FIM' => 'Volta do almoço',
        'SAIDA' => 'Saída',
    ];

    public int $tries = 3;

    /** @var array<int, int> segundos entre tentativas (com worker; na fila sync não há espera) */
    public array $backoff = [30, 90];

    public function __construct(
        public int $businessId,
        public int $userId,
        public string $tipo,
        public string $hora,
        public ?string $data = null,
    ) {
        $this->data ??= now()->toDateString();
    }

    public function handle(FcmClient $fcm): void
    {
        // SUPERADMIN: Job sem sessão — o scope não filtraria nada; o where explícito é a defesa.
        $aparelhos = PushDispositivo::withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->where('user_id', $this->userId)
            ->where('ativo', true)
            ->get();

        $rotulo = self::ROTULOS[$this->tipo] ?? 'Marcação';
        $entregues = 0;
        $invalidos = 0;

        foreach ($aparelhos as $aparelho) {
            $resultado = $fcm->enviar(
                $aparelho->token,
                'Lembrete de ponto',
                "{$rotulo} às {$this->hora}. Toque para bater o ponto.",
                ['url' => '/ponto/mobile'],
            );

            if ($resultado === FcmClient::TOKEN_INVALIDO) {
                $aparelho->update(['ativo' => false]);
                $invalidos++;
            } elseif ($resultado === FcmClient::OK) {
                $aparelho->update(['ultimo_uso_at' => now()]);
                $entregues++;
            }

            Log::info('ponto.push.lembrete', [
                'business_id' => $this->businessId,
                'dispositivo_id' => $aparelho->id,
                'tipo' => $this->tipo,
                'resultado' => $resultado,
            ]);
        }

        // Token inválido não é falha de envio (o aparelho saiu); ERRO em todos os demais é.
        // Só lança se NINGUÉM recebeu: assim a nova tentativa não duplica o lembrete.
        $comErro = $aparelhos->count() - $entregues - $invalidos;
        if ($entregues === 0 && $comErro > 0) {
            throw new RuntimeException('Nenhum aparelho recebeu o lembrete de ponto (FCM devolveu erro).');
        }
    }

    /** Depois das tentativas: o lembrete NÃO saiu. Libera o registro e deixa rastro. */
    public function failed(Throwable $e): void
    {
        DB::table('ponto_push_envios')
            ->where('business_id', $this->businessId)
            ->where('user_id', $this->userId)
            ->where('data', $this->data)
            ->where('tipo', $this->tipo)
            ->delete();

        Log::error('ponto.push.lembrete.falhou', [
            'business_id' => $this->businessId,
            'user_id' => $this->userId,
            'tipo' => $this->tipo,
            'erro' => $e->getMessage(),
        ]);
    }
}

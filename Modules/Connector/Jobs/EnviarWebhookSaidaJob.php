<?php

declare(strict_types=1);

namespace Modules\Connector\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Services\WebhookSaida\UrlDestinoRecusada;
use Modules\Connector\Services\WebhookSaida\ValidadorUrlDestino;
use RuntimeException;
use Throwable;

/**
 * Envia UMA entrega de webhook de saída (US-CONN-021). `business_id` no construtor (fila não tem
 * sessão) e em toda consulta.
 *
 * Assinatura: `X-Oimpresso-Signature: t=<unix>,v1=<hex>`, onde v1 = HMAC-SHA256(segredo,
 * "<t>.<corpo>"). O destino recalcula e compara; o `t` deixa recusar reenvio antigo.
 * Até 5 tentativas (1, 5, 15 e 60 min); depois disso a entrega fica `falhou`.
 */
class EnviarWebhookSaidaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Conexão fixa, e não a padrão: com QUEUE_CONNECTION=sync o POST (até 10s por destino) rodaria
     * dentro da gravação da venda. Fila `default`: quem lê em produção é o worker de backlog do
     * app/Console/Kernel.php (`queue.backlog_worker_enabled`), ligado e rodando em 2026-12-22.
     */
    public const CONEXAO = 'database';

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public int $businessId, public int $entregaId)
    {
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public static function assinatura(string $segredo, int $timestamp, string $corpo): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$corpo, $segredo);
    }

    /**
     * Conecta só nos IPs que o validador acabou de conferir e não segue redirecionamento: um 302
     * para endereço interno é registrado como falha (HTTP 302), nunca visitado.
     *
     * @param  array{host: string, porta: int, ips: array<int, string>}  $alvo
     * @return array<string, mixed>
     */
    public static function opcoesSeguras(array $alvo): array
    {
        $ips = array_map(fn (string $ip) => str_contains($ip, ':') ? '['.$ip.']' : $ip, $alvo['ips']);

        return [
            'allow_redirects' => false,
            'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => [$alvo['host'].':'.$alvo['porta'].':'.implode(',', $ips)]],
        ];
    }

    public function handle(): void
    {
        $entrega = $this->entrega();
        if ($entrega === null || $entrega->status === WebhookEntrega::ENTREGUE) {
            return;
        }
        // SUPERADMIN: fila/CLI sem sessão, o escopo global não filtra — business_id vai explícito no where.
        $destino = $entrega->destino()->withoutGlobalScopes()->where('business_id', $this->businessId)->first();
        if ($destino === null || ! $destino->ativo) {
            $entrega->update(['status' => WebhookEntrega::FALHOU, 'ultimo_erro' => 'destino removido ou desativado']);

            return;
        }

        try {
            $alvo = app(ValidadorUrlDestino::class)->validar($destino->url);
        } catch (UrlDestinoRecusada $e) {
            $entrega->increment('tentativas');
            $entrega->update(['ultimo_erro' => $e->getMessage()]);
            if ($e->podeTentarDeNovo) {
                throw $e;
            }
            $entrega->update(['status' => WebhookEntrega::FALHOU]);

            return;
        }

        $corpo = (string) json_encode($entrega->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $t = time();
        $inicio = microtime(true);
        $entrega->increment('tentativas');

        try {
            $resposta = Http::withHeaders([
                'X-Oimpresso-Event' => $entrega->evento,
                'X-Oimpresso-Delivery' => $entrega->entrega_uuid,
                'X-Oimpresso-Signature' => self::assinatura((string) $destino->segredo, $t, $corpo),
                'User-Agent' => 'oimpresso-webhooks/1',
            ])->withBody($corpo, 'application/json')->withOptions(self::opcoesSeguras($alvo))->timeout(10)->post($destino->url);
        } catch (Throwable $e) {
            $this->registrarFalha($entrega, null, $inicio, 'erro de conexão: '.class_basename($e));
            throw $e;
        }

        if ($resposta->successful()) {
            $entrega->update([
                'status' => WebhookEntrega::ENTREGUE,
                'http_status' => $resposta->status(),
                'duracao_ms' => (int) round((microtime(true) - $inicio) * 1000),
                'entregue_em' => now(),
                'ultimo_erro' => null,
            ]);

            return;
        }

        // O corpo da resposta do destino não é guardado: pode trazer dado de terceiro.
        $this->registrarFalha($entrega, $resposta->status(), $inicio, 'HTTP '.$resposta->status());
        throw new RuntimeException('webhook de saída recusado pelo destino: HTTP '.$resposta->status());
    }

    public function failed(?Throwable $e): void
    {
        $this->entrega()?->update(['status' => WebhookEntrega::FALHOU]);
    }

    private function entrega(): ?WebhookEntrega
    {
        // SUPERADMIN: fila/CLI sem sessão, o escopo global não filtra — business_id vai explícito no where.
        return WebhookEntrega::withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->where('id', $this->entregaId)
            ->first();
    }

    private function registrarFalha(WebhookEntrega $entrega, ?int $http, float $inicio, string $erro): void
    {
        $entrega->update([
            'http_status' => $http,
            'duracao_ms' => (int) round((microtime(true) - $inicio) * 1000),
            'ultimo_erro' => mb_substr($erro, 0, 500),
        ]);
    }
}

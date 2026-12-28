<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use RuntimeException;

/**
 * Destinos e avisos fictícios para as fotos da aba Webhooks (e2e/connector-webhooks.spec.ts). Endereços `.example`
 * não existem e nada é enviado: as linhas entram prontas, sem passar pela fila. Nunca em produção.
 */
class VisregConnectorWebhooksSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': dados fictícios NÃO rodam em produção (APP_ENV=production).');
        }
        // SUPERADMIN: semente de teste, sem sessão; a empresa fictícia da esteira vai explícita.
        if (! Schema::hasTable('connector_webhook_destinos') || WebhookDestino::withoutGlobalScopes()->where('business_id', 1)->exists()) {
            return;
        }
        $destino = fn (string $url, bool $ativo): WebhookDestino => WebhookDestino::withoutGlobalScopes()->create([
            'business_id' => 1, 'url' => $url, 'segredo' => 'ficticio', 'eventos' => [DisparadorWebhookSaida::VENDA_FINALIZADA], 'ativo' => $ativo,
        ]);
        $destino('https://antigo.example/webhook', false);
        $contador = $destino('https://planilha.contador.example/integracoes/loja-modelo/avisos-de-venda/2026', true);
        $erp = $destino('https://erp.loja.example/avisos/venda', true);

        foreach ([
            [$contador, '1041', ['status' => WebhookEntrega::FALHOU, 'ultimo_erro' => 'erro de conexão: ConnectException', 'tentativas' => 5]],
            [$erp, '1041', ['status' => WebhookEntrega::ENTREGUE, 'http_status' => 200, 'duracao_ms' => 410, 'tentativas' => 1]],
            [$contador, '1042', ['status' => WebhookEntrega::PENDENTE, 'ultimo_erro' => 'HTTP 503', 'tentativas' => 2]],
            [$erp, '1042', ['status' => WebhookEntrega::ENTREGUE, 'http_status' => 200, 'duracao_ms' => 310, 'tentativas' => 1]],
        ] as [$d, $numero, $campos]) {
            WebhookEntrega::withoutGlobalScopes()->create($campos + [
                'business_id' => 1, 'destino_id' => $d->id, 'entrega_uuid' => (string) \Illuminate\Support\Str::uuid(),
                'evento' => DisparadorWebhookSaida::VENDA_FINALIZADA, 'recurso_id' => (int) $numero, 'payload' => ['dados' => ['numero' => $numero]],
            ]);
        }
    }
}

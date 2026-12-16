<?php

declare(strict_types=1);

namespace Modules\Jana\Listeners\IaFora;

use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\ResponseReceived;
use Modules\Jana\Services\IaFora\MonitorDaIa;

/**
 * Ouve o cliente HTTP do Laravel e passa ao {@see MonitorDaIa} só as respostas dos hosts da IA
 * (`copiloto.ia_fora.hosts`). Ponto único: o `laravel/ai` usa `Http::baseUrl(...)` em todos os
 * gateways, inclusive no streaming, e o status chega aqui antes do corpo.
 *
 * Não lê o corpo da resposta: no streaming ele é um fluxo que o SDK ainda vai consumir.
 */
class ObservaRespostaDaIa
{
    public function __construct(private readonly MonitorDaIa $monitor) {}

    public function aoReceber(ResponseReceived $evento): void
    {
        if ($this->ehDaIa($evento->request->url())) {
            $this->monitor->registrarResposta($evento->response->status());
        }
    }

    public function aoFalharConexao(ConnectionFailed $evento): void
    {
        if ($this->ehDaIa($evento->request->url())) {
            $this->monitor->registrarResposta(null);
        }
    }

    private function ehDaIa(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== '' && in_array($host, (array) config('copiloto.ia_fora.hosts', ['api.openai.com']), true);
    }
}

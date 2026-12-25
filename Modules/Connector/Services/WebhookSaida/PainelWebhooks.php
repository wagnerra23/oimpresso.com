<?php

declare(strict_types=1);

namespace Modules\Connector\Services\WebhookSaida;

use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;

/**
 * O que a aba Webhooks do painel mostra (US-CONN-021): destinos e últimos avisos de UMA empresa.
 * O segredo não é nem selecionado; o nome da empresa vem do registro do destino, não da sessão.
 */
class PainelWebhooks
{
    public const ULTIMOS = 20;

    /** @return array{destinos: array<int, array<string, mixed>>, avisos: array<int, array<string, mixed>>} */
    public function daEmpresa(int $businessId): array
    {
        $ultimos = WebhookEntrega::query()->where('business_id', $businessId)
            ->groupBy('destino_id')->selectRaw('destino_id, MAX(created_at) as ultimo')->pluck('ultimo', 'destino_id');

        $destinos = WebhookDestino::query()->with('empresa:id,name')->where('business_id', $businessId)
            ->orderByDesc('ativo')->orderByDesc('id')
            ->get(['id', 'business_id', 'url', 'ativo', 'created_at']);

        $avisos = WebhookEntrega::query()->where('business_id', $businessId)
            ->orderByDesc('id')->limit(self::ULTIMOS)->get();
        $urls = $destinos->pluck('url', 'id');

        return [
            'destinos' => $destinos->map(fn (WebhookDestino $d) => [
                'id' => $d->id,
                'empresa' => (string) $d->empresa?->name,
                'url' => $d->url,
                'ativo' => $d->ativo,
                'criado' => $d->created_at?->format('d/m/Y'),
                'ultimo_aviso' => isset($ultimos[$d->id]) ? date('d/m/Y H:i', (int) strtotime((string) $ultimos[$d->id])) : null,
            ])->all(),
            'avisos' => $avisos->map(fn (WebhookEntrega $e) => [
                'id' => $e->id,
                'quando' => $e->created_at?->format('d/m/Y H:i'),
                'aviso' => 'Venda '.($e->payload['dados']['numero'] ?? $e->recurso_id).' finalizada',
                'url' => (string) ($urls[$e->destino_id] ?? ''),
                'situacao' => $e->status,
                'detalhe' => $this->detalhe($e),
                'tentativas' => $e->tentativas,
            ])->all(),
        ];
    }

    /** Resultado em palavras. O texto técnico de `ultimo_erro` (classe da exceção, SQL) não vai à tela. */
    private function detalhe(WebhookEntrega $e): string
    {
        if ($e->status === WebhookEntrega::ENTREGUE) {
            return 'HTTP '.$e->http_status.' em '.number_format((int) $e->duracao_ms / 1000, 1, ',', '.').' s';
        }
        $erro = (string) $e->ultimo_erro;
        $texto = match (true) {
            $erro === '' => 'Na fila de envio',
            str_starts_with($erro, 'não entrou na fila') => 'O envio não entrou na fila',
            str_starts_with($erro, 'erro de conexão') => 'Sem resposta do endereço',
            str_starts_with($erro, 'destino removido') => 'Endereço desativado antes do envio',
            default => $erro, // "HTTP 503" ou a frase do ValidadorUrlDestino, escrita para o usuário
        };

        return $e->status === WebhookEntrega::PENDENTE && $erro !== '' ? $texto.' · tenta de novo sozinho' : $texto;
    }
}

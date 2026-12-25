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

    /** Quantos avisos a tela pode pedir de uma vez: os últimos, ou mais para trás. */
    public const PASSOS = [self::ULTIMOS, 100, 500];

    /** evento => o nome na tela e o que vai no aviso. Só aparece o que o disparador desta versão emite. */
    private const ROTULOS = [
        DisparadorWebhookSaida::VENDA_FINALIZADA => ['Venda finalizada', 'Número, data, total e situação do pagamento'],
        'conversa.situacao' => ['Conversa do atendimento mudou', 'O que mudou, a situação e o código da conversa'],
        'contrato.criado' => ['Contrato de mensalidade criado', 'O código do contrato e do plano'],
        'contrato.cancelado' => ['Contrato de mensalidade cancelado', 'O código do contrato e do plano'],
        'fatura.gerada' => ['Fatura da mensalidade gerada', 'Número, vencimento, total e situação'],
        'fatura.paga' => ['Fatura da mensalidade paga', 'Número, vencimento, total e situação'],
        'nota.autorizada' => ['NF-e ou NFC-e autorizada', self::VAI_DA_NOTA],
        'nota.recusada' => ['NF-e ou NFC-e recusada', self::VAI_DA_NOTA],
        'nota.cancelada' => ['NF-e ou NFC-e cancelada', self::VAI_DA_NOTA],
        'nfse.autorizada' => ['NFS-e autorizada', self::VAI_DA_NOTA],
        'nfse.recusada' => ['NFS-e recusada', self::VAI_DA_NOTA],
        'nfse.cancelada' => ['NFS-e cancelada', self::VAI_DA_NOTA],
        DisparadorWebhookSaida::AUDITORIA_LOTE => ['Registros de auditoria', 'Quem fez, o quê, sobre qual registro e quais campos mudaram'],
    ];

    private const VAI_DA_NOTA = 'Tipo, série, número, situação e o código da venda, com o aviso de nota ligado no Fiscal';

    private const NA_CONVERSA = ['nova' => 'começou', 'cliente_voltou' => 'reaberta pelo cliente', 'responsavel' => 'mudou de responsável'];

    /** O que um destino pode assinar. @return list<array{chave: string, nome: string, vai: string}> */
    public function eventos(): array
    {
        $saida = [];
        foreach (self::ROTULOS as $chave => [$nome, $vai]) {
            if (in_array($chave, DisparadorWebhookSaida::EVENTOS, true)) {
                $saida[] = ['chave' => $chave, 'nome' => $nome, 'vai' => $vai];
            }
        }

        return $saida;
    }

    /** @return array{destinos: array<int, array<string, mixed>>, avisos: array<int, array<string, mixed>>, historico: array{so_falhas: bool, ate: int, total: int, falharam: int, proximo: int|null}} */
    public function daEmpresa(int $businessId, bool $soFalhas = false, int $ate = self::ULTIMOS): array
    {
        $ate = in_array($ate, self::PASSOS, true) ? $ate : self::ULTIMOS;
        $total = WebhookEntrega::query()->where('business_id', $businessId)->count();
        $falharam = WebhookEntrega::query()->where('business_id', $businessId)->where('status', WebhookEntrega::FALHOU)->count();
        $ultimos = WebhookEntrega::query()->where('business_id', $businessId)
            ->groupBy('destino_id')->selectRaw('destino_id, MAX(created_at) as ultimo')->pluck('ultimo', 'destino_id');

        $destinos = WebhookDestino::query()->with('empresa:id,name')->where('business_id', $businessId)
            ->orderByDesc('ativo')->orderByDesc('id')
            ->get(['id', 'business_id', 'url', 'eventos', 'ativo', 'created_at']);

        $avisos = WebhookEntrega::query()->where('business_id', $businessId)
            ->when($soFalhas, fn ($q) => $q->where('status', WebhookEntrega::FALHOU))
            ->orderByDesc('id')->limit($ate)->get();
        $urls = $destinos->pluck('url', 'id');
        $ativos = $destinos->where('ativo', true)->pluck('id')->all();
        $deste = $soFalhas ? $falharam : $total;

        return [
            'destinos' => $destinos->map(fn (WebhookDestino $d) => [
                'id' => $d->id,
                'empresa' => (string) $d->empresa?->name,
                'url' => $d->url,
                'avisa' => array_map(fn (string $e) => self::ROTULOS[$e][0] ?? $e, (array) $d->eventos),
                'ativo' => $d->ativo,
                'criado' => $d->created_at?->format('d/m/Y'),
                'ultimo_aviso' => isset($ultimos[$d->id]) ? date('d/m/Y H:i', (int) strtotime((string) $ultimos[$d->id])) : null,
            ])->all(),
            'avisos' => $avisos->map(fn (WebhookEntrega $e) => [
                'id' => $e->id,
                'quando' => $e->created_at?->format('d/m/Y H:i'),
                'aviso' => $this->oQueFoi($e),
                'url' => (string) ($urls[$e->destino_id] ?? ''),
                'situacao' => $e->status,
                'detalhe' => $this->detalhe($e),
                'tentativas' => $e->tentativas,
                'pode_reenviar' => $e->status === WebhookEntrega::FALHOU && in_array($e->destino_id, $ativos, true),
            ])->all(),
            'historico' => ['so_falhas' => $soFalhas, 'ate' => $ate, 'total' => $deste, 'falharam' => $falharam,
                'proximo' => $deste > $ate ? collect(self::PASSOS)->first(fn (int $p) => $p > $ate) : null],
        ];
    }

    /** O que a tela pediu ver do histórico. @return array{0: bool, 1: int} */
    public static function pedido(\Illuminate\Http\Request $request): array
    {
        return [$request->query('avisos') === WebhookEntrega::FALHOU, $request->integer('ate', self::ULTIMOS)];
    }

    private function oQueFoi(WebhookEntrega $e): string
    {
        $dados = $e->payload['dados'] ?? [];
        $numero = $dados['numero'] ?? $e->recurso_id;

        return match ($e->evento) {
            'conversa.situacao' => 'Conversa '.$e->recurso_id.' '.(self::NA_CONVERSA[$dados['o_que'] ?? ''] ?? 'mudou de situação'),
            'contrato.criado' => 'Contrato '.$e->recurso_id.' criado',
            'contrato.cancelado' => 'Contrato '.$e->recurso_id.' cancelado',
            'fatura.gerada' => 'Fatura '.$numero.' gerada',
            'fatura.paga' => 'Fatura '.$numero.' paga',
            DisparadorWebhookSaida::AUDITORIA_LOTE => count((array) ($dados['registros'] ?? [])).' registros de auditoria',
            'nota.autorizada', 'nota.recusada', 'nota.cancelada', 'nfse.autorizada', 'nfse.recusada', 'nfse.cancelada' => (['nfe' => 'NF-e', 'nfce' => 'NFC-e', 'nfse' => 'NFS-e'][$dados['tipo'] ?? ''] ?? 'Nota').' '.$numero.' '.($dados['situacao'] ?? 'mudou de situação'),
            default => 'Venda '.$numero.' finalizada',
        };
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

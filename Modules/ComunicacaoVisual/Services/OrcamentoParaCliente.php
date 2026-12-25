<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O orçamento como o CLIENTE vê: página do aceite (US-COMVIS-023) e PDF (UC-CVPDF-01/02).
 *
 * Uma fonte só para as duas saídas, para a página e o papel nunca mostrarem números diferentes.
 * Lê os valores GRAVADOS (regra mestre de valor: nada é recalculado aqui) e leva os acabamentos de
 * cada peça e o total de acabamentos, sem os quais a soma das linhas não fechava com o total
 * (UC-CVACB-04). Nunca leva custo, margem, máquina ou observação interna.
 *
 * Tier 0 (ADR 0093): tudo pelo business_id recebido; orçamento de outra empresa → null.
 */
final class OrcamentoParaCliente
{
    public const VIEW = 'comunicacao-visual::pdf.orcamento';

    /** @return array<string, mixed>|null */
    public static function montar(int $businessId, int $orcamentoId): ?array
    {
        // Sem filtro de deleted_at de propósito: a página do aceite sempre mostrou o que o link aponta.
        // A rota interna do PDF passa pelo model (SoftDeletes) antes de chegar aqui.
        $orc = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)->first();
        if ($orc === null) {
            return null;
        }

        $itens = DB::table('comvis_orcamento_itens')->where('business_id', $businessId)->where('orcamento_id', $orc->id)
            ->orderBy('ordem')->orderBy('id')
            ->get(['descricao', 'largura_m', 'altura_m', 'quantidade', 'subtotal', 'valor_acabamentos', 'acabamentos_json', 'preco_origem', 'material_id']);
        // Serviço de manutenção não tem medida: a conta usa 1 × 1, e o cliente não pode ler metro quadrado numa troca de fonte.
        $daManutencao = DB::table('comvis_chamados')->where('business_id', $businessId)->where('orcamento_id', $orc->id)->exists() || DB::table('comvis_medicoes')->where('business_id', $businessId)->where('orcamento_id', $orc->id)->exists();
        $semMedida = fn (object $i): bool => $i->preco_origem === 'peca' || ($daManutencao && $i->material_id === null && (float) $i->largura_m === 1.0 && (float) $i->altura_m === 1.0);

        $cliente = $orc->contato_id
            ? DB::table('contacts')->where('business_id', $businessId)->where('id', $orc->contato_id)
                ->whereNull('deleted_at')->value('name')
            : null;

        return [
            'empresa'          => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'numero'           => $orc->numero,
            'cliente'          => $cliente !== null ? (string) $cliente : null,
            'data_emissao'     => self::data($orc->data_emissao),
            'data_validade'    => self::data($orc->data_validade),
            'data_prazo'       => self::data($orc->data_prazo ?? null),
            'itens'            => $itens->map(fn ($i) => [
                'descricao'         => $i->descricao.(($i->medida_estimada ?? false) ? ' (medida estimada, a conferir no local)' : ''),
                'largura_m'         => (float) $i->largura_m,
                'altura_m'          => (float) $i->altura_m,
                'quantidade'        => (int) $i->quantidade,
                'subtotal'          => (float) $i->subtotal,
                'valor_acabamentos' => (float) ($i->valor_acabamentos ?? 0),
                'acabamentos'       => self::acabamentos($i->acabamentos_json),
            ] + ($semMedida($i) ? ['por_peca' => true] : []))->all(),
            'subtotal'         => (float) $orc->subtotal,
            'desconto'         => (float) $orc->desconto,
            'acabamentos'      => (float) ($orc->acabamentos ?? 0),
            'extras'           => (float) $orc->extras,
            'custo_instalacao' => (float) $orc->custo_instalacao,
            'custo_entrega'    => (float) $orc->custo_entrega,
            'total'            => (float) $orc->total,
            'por_conta_cliente' => $orc->por_conta_cliente ?? null,
            'opcao'            => $orc->opcao_nome ?? null,
            // US-COMVIS-043: combinado do pedido, só quando preenchido.
            'entregar_a'       => $orc->entregar_a ?? null,
            'entregar_endereco' => $orc->entregar_endereco ?? null,
            'pedido_cliente'   => $orc->pedido_cliente ?? null,
            // UC-CVACEP-13: o que o cliente precisa saber antes de aceitar. A versão nova de um pedido não pede outro sinal aqui.
            'sinal_pct'        => $sinal = ($orc->os_alterada_id ?? null) !== null ? 0.0 : app(LiberacaoDaOs::class)->pctDoSinal($businessId, $orc->contato_id === null ? null : (int) $orc->contato_id),
            'sinal_valor'      => round(round((float) $orc->total * 100) * $sinal / 100, 0, PHP_ROUND_HALF_UP) / 100, // a conta de LiberacaoDaOs::sinal
            'parcelas_dias'    => array_values(array_map('intval', array_filter(explode(',', (string) ($orc->parcelas_dias ?? '')), 'is_numeric'))),
        ];
    }

    /** @throws \Illuminate\Database\Eloquent\ModelNotFoundException orçamento de outra empresa */
    public static function pdf(int $businessId, int $orcamentoId): Documento
    {
        $dados = self::montar($businessId, $orcamentoId)
            ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(\Modules\ComunicacaoVisual\Entities\Orcamento::class, [$orcamentoId]);

        return Pdf::loadView(self::VIEW, $dados + ['gerado_em' => Carbon::now()->format('d/m/Y H:i')])
            ->setPaper('a4', 'portrait');
    }

    /** Nome do arquivo baixado: "orcamento-ORC-2026-00012.pdf". */
    public static function nomeDoArquivo(string $numero): string
    {
        return 'orcamento-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $numero).'.pdf';
    }

    /** @return list<array{nome: string, valor: float}> */
    private static function acabamentos(mixed $json): array
    {
        $lista = is_string($json) ? json_decode($json, true) : $json;
        if (! is_array($lista)) {
            return [];
        }

        return array_values(array_map(fn (array $a) => [
            // Barras e sobra são a conta de compra da gráfica (UC-CVFAC-16): o cliente vê só o nome da estrutura.
            'nome'  => ($a['tipo'] ?? '') === 'regra_estrutura' ? (string) preg_replace('/: [\d.,]+ (m|barras? de [\d.,]+ m, sobra [\d.,]+ m)$/u', '', (string) $a['nome']) : (string) ($a['nome'] ?? 'Acabamento'),
            'valor' => (float) ($a['valor'] ?? 0),
        ], array_filter($lista, 'is_array')));
    }

    private static function data(mixed $valor): ?string
    {
        return $valor ? Carbon::parse($valor)->toDateString() : null;
    }
}

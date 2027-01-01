<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\PrecoPagoDaLinha;
use App\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Documento;
use Illuminate\Support\Facades\DB;

/**
 * O orçamento da venda em PDF, para o cliente (US-SELL-087 · UC-V446).
 *
 * Só lê o que está GRAVADO (regra mestre de valor: nada é recalculado). Mostra a peça como o cliente a
 * pediu: quantas, a medida, a área em 3 casas, os acabamentos pelo nome e o total da linha. Não mostra
 * custo, perda, mínimo por peça, preço por m² nem a nota interna.
 *
 * Tier 0 (ADR 0093): a venda chega já filtrada pela empresa; toda consulta daqui leva `business_id`.
 */
final class OrcamentoDaVendaEmPdf
{
    public const VIEW = 'sells.orcamento-pdf';

    /** @return array<string, mixed> */
    public static function montar(Transaction $venda): array
    {
        $biz = (int) $venda->business_id;
        $medidas = MedidasDaLinhaV3::queValem($biz, (int) $venda->id);
        $linhas = DB::table('transaction_sell_lines as l')
            ->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'l.product_id')->on('p.business_id', '=', 't.business_id'))
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('t.business_id', $biz)->where('l.transaction_id', $venda->id)->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.id', 'l.quantity', 'l.quantity_returned', 'l.unit_price_inc_tax', 'l.sell_line_note', 'p.name as produto', 'v.name as variacao', 'u.short_name as unidade']);

        // UC-V465: a venda nova grava o preço cheio e o desconto da linha ao lado; o papel mostra o que a linha custa.
        $fatores = app(PrecoPagoDaLinha::class)->daPropriaLinha($venda);

        $itens = $linhas->map(function ($l) use ($medidas, $fatores): array {
            $m = $medidas[(int) $l->id] ?? null;
            $variacao = trim((string) $l->variacao);

            return [
                'nome' => $l->produto.($variacao !== '' && $variacao !== 'DUMMY' ? ' - '.$variacao : ''),
                'nota' => trim((string) $l->sell_line_note),
                'pecas' => $m !== null && $m['largura'] !== null ? $m['pecas'] : null,
                'altura' => $m['altura'] ?? null,
                'largura' => $m['largura'] ?? null,
                'area' => $m !== null && $m['altura'] !== null ? $m['area'] : null,
                'quantidade' => (float) $l->quantity,
                'devolvida' => round((float) $l->quantity_returned, 4), // só a ordem de entrega mostra: orçamento não tem devolução
                'unidade' => (string) $l->unidade,
                'acabamentos' => array_values(array_map(
                    fn (array $a): array => ['nome' => (string) ($a['nome'] ?? ''), 'tipo' => (string) ($a['tipo'] ?? ''), 'base' => (float) ($a['base'] ?? 0)],
                    array_filter($m['composicao']['acabamentos'] ?? [], 'is_array'),
                )),
                'total' => round((float) $l->quantity * (float) $l->unit_price_inc_tax * ($fatores[(int) $l->id] ?? 1.0), 2, PHP_ROUND_HALF_UP),
            ];
        })->all();

        $bruto = fn (string $coluna): float => (float) ($venda->getRawOriginal($coluna) ?? 0);
        $subtotal = round(array_sum(array_column($itens, 'total')), 2);
        $desconto = round($venda->getRawOriginal('discount_type') === 'percentage'
            ? $subtotal * $bruto('discount_amount') / 100
            : $bruto('discount_amount'), 2, PHP_ROUND_HALF_UP);
        $frete = round($bruto('shipping_charges'), 2);
        $total = round($bruto('final_total'), 2);
        // Os valores à parte saem com o nome que têm (UC-V477).
        $aParte = ValoresAParteDaVenda::de($venda);
        // O que o total tem e as linhas acima não explicam (imposto, arredondamento) aparece junto.
        $outros = round($total - ($subtotal - $desconto + $frete + array_sum(array_column($aParte, 'valor'))), 2);

        return [
            'empresa' => (string) DB::table('business')->where('id', $biz)->value('name'),
            'numero' => (string) $venda->invoice_no,
            'cliente' => DB::table('contacts')->where('business_id', $biz)->where('id', $venda->contact_id)->value('name'),
            'data' => \Illuminate\Support\Carbon::parse($venda->getRawOriginal('transaction_date'))->format('d/m/Y'),
            'itens' => $itens,
            'subtotal' => $subtotal,
            'desconto' => $desconto,
            'frete' => $frete,
            'aParte' => $aParte,
            'outros' => $outros,
            'total' => $total,
            'observacao' => trim((string) $venda->additional_notes),
        ];
    }

    public static function pdf(Transaction $venda): Documento
    {
        return Pdf::loadView(self::VIEW, self::montar($venda))->setPaper('a4', 'portrait');
    }

    public static function nomeDoArquivo(string $numero): string
    {
        return 'orcamento-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $numero).'.pdf';
    }
}

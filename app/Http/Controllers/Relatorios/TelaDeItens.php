<?php

declare(strict_types=1);

namespace App\Http\Controllers\Relatorios;

use App\BusinessLocation;
use App\Contact;
use App\Services\Suprimentos\DataDoDocumento;
use App\TransactionSellLinesPurchaseLines;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Relatório de itens: cada saída (venda ou ajuste) ao lado da compra de onde ela saiu. */
trait TelaDeItens
{
    /** Filtros do relatório de itens, com os nomes que a Blade manda. */
    private const FILTROS_ITENS = ['purchase_start', 'purchase_end', 'sale_start', 'sale_end', 'supplier_id', 'customer_id', 'location_id', 'only_mfg_products'];

    /** O que tira do estoque sem ser venda. O preço dessas linhas é o de compra. */
    private const BAIXAS = ['sell_transfer' => 'transferência', 'production_sell' => 'fabricação'];

    /**
     * A consulta do DataTable da Blade, usada também pela tela nova. Só compras da empresa e das lojas que a pessoa pode ver.
     *
     * @param  array<string, mixed>  $filtros  FILTROS_ITENS
     * @return Builder<TransactionSellLinesPurchaseLines>
     */
    private function consultaItens(int $business_id, array $filtros): Builder
    {
        $de = fn (string $nome) => $filtros[$nome] ?? null;
        $query = TransactionSellLinesPurchaseLines::leftJoin('transaction_sell_lines as SL', 'SL.id', '=', 'transaction_sell_lines_purchase_lines.sell_line_id')
            ->leftJoin('stock_adjustment_lines as SAL', 'SAL.id', '=', 'transaction_sell_lines_purchase_lines.stock_adjustment_line_id')
            ->leftJoin('transactions as sale', 'SL.transaction_id', '=', 'sale.id')
            ->leftJoin('transactions as stock_adjustment', 'SAL.transaction_id', '=', 'stock_adjustment.id')
            ->join('purchase_lines as PL', 'PL.id', '=', 'transaction_sell_lines_purchase_lines.purchase_line_id')
            ->join('transactions as purchase', 'PL.transaction_id', '=', 'purchase.id')
            ->join('business_locations as bl', 'purchase.location_id', '=', 'bl.id')
            ->join('variations as v', 'PL.variation_id', '=', 'v.id')
            ->join('product_variations as pv', 'v.product_variation_id', '=', 'pv.id')
            ->join('products as p', 'PL.product_id', '=', 'p.id')
            ->join('units as u', 'p.unit_id', '=', 'u.id')
            ->leftJoin('contacts as suppliers', 'purchase.contact_id', '=', 'suppliers.id')
            ->leftJoin('contacts as customers', 'sale.contact_id', '=', 'customers.id')
            ->where('purchase.business_id', $business_id)
            ->select(
                'v.sub_sku as sku',
                'p.type as product_type',
                'p.name as product_name',
                'v.name as variation_name',
                'pv.name as product_variation',
                'u.short_name as unit',
                'purchase.transaction_date as purchase_date',
                'purchase.ref_no as purchase_ref_no',
                'purchase.type as purchase_type',
                'purchase.id as purchase_id',
                'suppliers.name as supplier',
                'suppliers.supplier_business_name',
                'PL.purchase_price_inc_tax as purchase_price',
                'sale.transaction_date as sell_date',
                'stock_adjustment.transaction_date as stock_adjustment_date',
                'sale.invoice_no as sale_invoice_no',
                'stock_adjustment.ref_no as stock_adjustment_ref_no',
                'customers.name as customer',
                'customers.supplier_business_name as customer_business_name',
                'transaction_sell_lines_purchase_lines.quantity as quantity',
                'SL.unit_price_inc_tax as selling_price',
                'sale.type as saida',
                'SAL.unit_price as stock_adjustment_price',
                'transaction_sell_lines_purchase_lines.stock_adjustment_line_id',
                'transaction_sell_lines_purchase_lines.sell_line_id',
                'transaction_sell_lines_purchase_lines.purchase_line_id',
                'transaction_sell_lines_purchase_lines.qty_returned',
                'bl.name as location',
                'SL.sell_line_note',
                'PL.lot_number'
            );

        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('purchase.location_id', $permitted_locations);
        }
        // Uma data só também filtra: "de" sozinho é dali em diante, "até" sozinho é até ali.
        $noPeriodo = fn (string $coluna, mixed $inicio, mixed $fim) => fn ($q) => $q
            ->when(! empty($inicio), fn ($qr) => $qr->whereDate($coluna, '>=', $inicio))
            ->when(! empty($fim), fn ($qr) => $qr->whereDate($coluna, '<=', $fim));
        if (! empty($de('purchase_start')) || ! empty($de('purchase_end'))) {
            $query->where($noPeriodo('purchase.transaction_date', $de('purchase_start'), $de('purchase_end')));
        }
        if (! empty($de('sale_start')) || ! empty($de('sale_end'))) {
            $query->where(fn ($q) => $q->where($noPeriodo('sale.transaction_date', $de('sale_start'), $de('sale_end')))
                ->orWhere($noPeriodo('stock_adjustment.transaction_date', $de('sale_start'), $de('sale_end'))));
        }
        if (! empty($de('supplier_id'))) {
            $query->where('suppliers.id', $de('supplier_id'));
        }
        if (! empty($de('customer_id'))) {
            $query->where('customers.id', $de('customer_id'));
        }
        if (! empty($de('location_id'))) {
            $query->where('purchase.location_id', $de('location_id'));
        }
        if (! empty($de('only_mfg_products'))) {
            $query->where('purchase.type', 'production_purchase');
        }

        return $query;
    }

    /**
     * Tela nova de Itens: as mesmas linhas, 25 por página na ordem do DataTable da Blade (produto). O custo (preço de compra e o
     * valor das baixas por ajuste, transferência e fabricação, que é custo) só vai para quem vê preço de compra.
     */
    private function telaItens(Request $request, int $business_id): Response|StreamedResponse
    {
        $filtros = array_filter($request->only(self::FILTROS_ITENS), fn ($v) => $v !== null && $v !== '' && $v !== '0');
        foreach (['purchase_start', 'purchase_end', 'sale_start', 'sale_end'] as $data) {
            $filtros[$data] = $this->dataIsoOu((string) $request->query($data, ''), '');
        }
        // O relatório de produção abre este com `only_mfg=true`.
        if ($request->boolean('only_mfg')) {
            $filtros['only_mfg_products'] = '1';
        }
        $filtros = $this->semProducaoSemModulo($filtros, $business_id);
        $ve_custo = $request->user()->can('view_purchase_price');

        $consulta = $this->comBusca($this->consultaItens($business_id, $filtros), $request, ['p.name', 'v.sub_sku', 'SL.sell_line_note', 'purchase.ref_no', 'PL.lot_number',
            'suppliers.name', 'suppliers.supplier_business_name', 'sale.invoice_no', 'stock_adjustment.ref_no', 'customers.name', 'customers.supplier_business_name']);
        $ordenada = $consulta->clone()->addSelect('SL.transaction_id as venda_id', 'sale.ref_no as saida_ref')
            ->orderBy('p.name')->orderBy('v.sub_sku')->orderBy('transaction_sell_lines_purchase_lines.id')->toBase();

        $linha = function (\stdClass $r) use ($ve_custo): array {
            $ajuste = empty($r->sell_line_id);
            $venda = ! $ajuste && $r->saida === 'sell';
            $preco = $venda || $ve_custo ? (float) ($ajuste ? $r->stock_adjustment_price : $r->selling_price) : null;

            return [
                'produto' => $r->product_type == 'variable' ? $r->product_name.' - '.$r->product_variation.' - '.$r->variation_name : (string) $r->product_name,
                'sku' => (string) $r->sku,
                'descricao' => (string) ($r->sell_line_note ?? ''),
                'compra' => $r->purchase_type === 'opening_stock' ? trim($r->purchase_ref_no.' ('.__('lang_v1.opening_stock').')') : (string) $r->purchase_ref_no,
                'compra_id' => $r->purchase_type === 'purchase' ? (int) $r->purchase_id : null,
                'compra_em' => (string) DataDoDocumento::mostrar($r->purchase_date),
                'lote' => (string) ($r->lot_number ?? ''),
                'fornecedor' => $this->nomeDoContato($r->supplier_business_name, $r->supplier),
                'custo' => $ve_custo ? (float) $r->purchase_price : null,
                'saida' => (string) ($ajuste ? $r->stock_adjustment_ref_no : ($r->sale_invoice_no ?: $r->saida_ref)),
                'venda_id' => $venda ? (int) $r->venda_id : null,
                'saida_em' => (string) DataDoDocumento::mostrar($ajuste ? $r->stock_adjustment_date : $r->sell_date),
                // Vazio na venda; senão, o que tirou a peça do estoque.
                'baixa' => $venda ? '' : ($ajuste ? 'ajuste de estoque' : (self::BAIXAS[$r->saida] ?? 'outra saída')),
                'cliente' => $this->nomeDoContato($r->customer_business_name, $r->customer),
                'local' => (string) $r->location,
                'quantidade' => (float) $r->quantity,
                'devolvido' => (float) $r->qty_returned,
                'unidade' => (string) ($r->unit ?? ''),
                'preco' => $preco,
                'subtotal' => $preco === null ? null : $preco * (float) $r->quantity,
            ];
        };

        if ($this->pediuCsv($request)) {
            $valor = fn (?float $v) => $v === null ? '' : $this->dinheiroComoNaTela($v, $request);

            return $this->csvDoRelatorio('itens',
                ['Produto', 'SKU', 'Descrição', 'Data da compra', 'Compra', 'Lote', 'Fornecedor', ...($ve_custo ? ['Preço de compra'] : []), 'Data da saída', 'Saída', 'Tipo', 'Cliente', 'Loja', 'Qtd.', 'Devolvido', 'Preço de venda', 'Subtotal'],
                $ordenada->get()->map($linha)->map(fn (array $l) => [
                    $l['produto'], $l['sku'], $l['descricao'], $l['compra_em'], $l['compra'], $l['lote'], $l['fornecedor'], ...($ve_custo ? [$valor($l['custo'])] : []),
                    $l['saida_em'], $l['saida'], $l['baixa'] === '' ? 'Venda' : mb_strtoupper(mb_substr($l['baixa'], 0, 1)).mb_substr($l['baixa'], 1), $l['cliente'], $l['local'], $this->quantidadeComoNaTela($l['quantidade'], $l['unidade']),
                    $l['devolvido'] > 0 ? $this->quantidadeComoNaTela($l['devolvido'], $l['unidade']) : '', $valor($l['preco']), $valor($l['subtotal']),
                ]));
        }

        $pagina = $ordenada->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();
        $opcoes = fn ($lista) => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values();

        return Inertia::render('Relatorios/Itens/Index', [
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página, quantidade por unidade.
            'rodape' => [
                'por_unidade' => $linhas->groupBy('unidade')->map(fn ($g, $u) => ['unidade' => (string) $u, 'quantidade' => (float) $g->sum('quantidade')])->values(),
                'subtotal' => (float) $linhas->sum('subtotal'),
            ],
            // A soma de todas as páginas, pela mesma consulta. Sem ver custo, só as vendas somam, como nas linhas.
            'total_periodo' => Inertia::defer(fn (): float => (float) $consulta->clone()->toBase()
                ->select(DB::raw('COALESCE(SUM(transaction_sell_lines_purchase_lines.quantity * '
                    .($ve_custo ? 'COALESCE(SL.unit_price_inc_tax, SAL.unit_price)' : "IF(sale.type = 'sell', SL.unit_price_inc_tax, 0)").'), 0) as total'))->value('total')),
            've_custo' => $ve_custo,
            'mostra_lote' => (bool) $request->session()->get('business.enable_lot_number'),
            'mostra_fabricacao' => $this->mostraFabricacao($business_id),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => array_map(fn (string $f) => (string) ($filtros[$f] ?? ''), array_combine(self::FILTROS_ITENS, self::FILTROS_ITENS)) + ['q' => $this->buscaPedida($request)],
            'fornecedores' => fn () => $opcoes(Contact::suppliersDropdown($business_id, false)),
            'clientes' => fn () => $opcoes(Contact::customersDropdown($business_id, false)),
            'locais' => fn () => $opcoes(BusinessLocation::forDropdown($business_id)),
            'moeda' => $this->moedaDaTela($request),
        ]);
    }

    /** "Empresa, Pessoa", como as colunas da Blade. */
    private function nomeDoContato(?string $empresa, ?string $nome): string
    {
        return implode(', ', array_filter([trim((string) $empresa), trim((string) $nome)], fn (string $t) => $t !== ''));
    }

    /** @return array{simbolo: string, casas: int} */
    private function moedaDaTela(Request $request): array
    {
        return [
            'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
            'casas' => (int) $request->session()->get('business.currency_precision', 2),
        ];
    }
}

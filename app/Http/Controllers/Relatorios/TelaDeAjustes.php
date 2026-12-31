<?php

declare(strict_types=1);

namespace App\Http\Controllers\Relatorios;

use App\BusinessLocation;
use App\Services\Loja\MotivoDoAjuste;
use App\Services\Suprimentos\DataDoDocumento;
use App\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Relatório de ajustes de estoque: os totais do período e a lista dos ajustes. */
trait TelaDeAjustes
{
    /**
     * Ajustes da empresa nas lojas que a pessoa pode ver, no período e na loja pedidos: os totais e a lista saem daqui.
     *
     * @param  array<string, mixed>  $filtros  location_id, start_date, end_date
     * @return Builder<Transaction>
     */
    private function consultaAjustes(int $business_id, array $filtros): Builder
    {
        $query = Transaction::where('transactions.business_id', $business_id)->where('transactions.type', 'stock_adjustment');
        $permitted_locations = auth()->user()->permitted_locations();
        if ($permitted_locations != 'all') {
            $query->whereIn('transactions.location_id', $permitted_locations);
        }
        if (! empty($filtros['start_date']) && ! empty($filtros['end_date'])) {
            $query->whereBetween(DB::raw('date(transactions.transaction_date)'), [$filtros['start_date'], $filtros['end_date']]);
        }
        if (! empty($filtros['location_id'])) {
            $query->where('transactions.location_id', $filtros['location_id']);
        }

        return $query;
    }

    /**
     * Os quatro totais, com a mesma conta para a Blade e para a tela nova.
     *
     * @param  Builder<Transaction>  $ajustes
     */
    private function totaisDosAjustes(Builder $ajustes): Transaction
    {
        return $ajustes->clone()->select(
            DB::raw('SUM(final_total) as total_amount'),
            DB::raw('SUM(total_amount_recovered) as total_recovered'),
            DB::raw("SUM(IF(adjustment_type = 'normal', final_total, 0)) as total_normal"),
            DB::raw("SUM(IF(adjustment_type = 'abnormal', final_total, 0)) as total_abnormal")
        )->firstOrFail();
    }

    /**
     * Tela nova de Ajustes: os totais e a lista da clássica, 25 por página, do mais novo para o mais antigo. A lista segue as
     * permissões da lista de ajustes (`StockAdjustmentController::index`); o valor, que é custo, só para quem vê preço de compra.
     */
    private function telaAjustes(Request $request, int $business_id): Response|StreamedResponse
    {
        $quem = $request->user();
        $ano = $this->businessUtil->getCurrentFinancialYear($business_id);
        $filtros = [
            'location_id' => (string) $request->query('location_id', ''),
            // Período padrão = ano financeiro, como o seletor da Blade.
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), (string) $ano['start']),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), (string) $ano['end']),
        ];
        $ve_custo = $quem->can('view_purchase_price');
        $ve_lista = $quem->can('purchase.view') || $quem->can('purchase.create') || $quem->can('view_own_purchase');

        $ajustes = $this->consultaAjustes($business_id, $filtros);
        $lista = $this->comBusca($ajustes->clone(), $request, ['transactions.ref_no', 'transactions.additional_notes', 'bl.name'])
            ->join('business_locations as bl', 'transactions.location_id', '=', 'bl.id')->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
            ->when(! $quem->can('purchase.view') && $quem->can('view_own_purchase'), fn ($q) => $q->where('transactions.created_by', $quem->id))
            ->when(! $ve_lista, fn ($q) => $q->whereRaw('0 = 1'))
            ->select('transactions.id', 'transactions.transaction_date', 'transactions.ref_no', 'bl.name as local', 'transactions.adjustment_type', 'transactions.final_total',
                'transactions.total_amount_recovered', 'transactions.additional_notes', 'transactions.motivo_do_ajuste',
                DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as lancado_por"))
            ->orderByDesc('transactions.transaction_date')->orderByDesc('transactions.id')->toBase();

        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->id,
            'data' => (string) DataDoDocumento::mostrar($r->transaction_date),
            'ref' => (string) $r->ref_no,
            'local' => (string) $r->local,
            'tipo' => (string) __('stock_adjustment.'.($r->adjustment_type ?: 'normal')),
            'total' => $ve_custo ? (float) $r->final_total : null,
            'recuperado' => $ve_custo ? (float) $r->total_amount_recovered : null,
            'motivo' => MotivoDoAjuste::comObservacao($r->motivo_do_ajuste, $r->additional_notes),
            'por' => trim((string) preg_replace('/\s+/', ' ', (string) $r->lancado_por)),
        ];

        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('ajustes-de-estoque',
                ['Data', 'Ref.', 'Local', 'Tipo', ...($ve_custo ? ['Total', 'Valor recuperado'] : []), 'Motivo', 'Lançado por'],
                $lista->get()->map($linha)->map(fn (array $l) => [$l['data'], $l['ref'], $l['local'], $l['tipo'],
                    ...($ve_custo ? [$this->dinheiroComoNaTela((float) $l['total'], $request), $this->dinheiroComoNaTela((float) $l['recuperado'], $request)] : []), $l['motivo'], $l['por']]));
        }

        $t = $this->totaisDosAjustes($ajustes);
        $pagina = $lista->paginate(25)->withQueryString();

        return Inertia::render('Relatorios/Ajustes/Index', [
            'totais' => $ve_custo ? [
                'normal' => (float) $t->getAttribute('total_normal'), 'anormal' => (float) $t->getAttribute('total_abnormal'),
                'total' => (float) $t->getAttribute('total_amount'), 'recuperado' => (float) $t->getAttribute('total_recovered'),
            ] : null,
            'por_motivo' => array_map(fn (array $m) => ['nome' => $m['nome'], 'ajustes' => $m['ajustes'], 'pecas' => $m['pecas'], 'total' => $ve_custo ? $m['total'] : null],
                app(MotivoDoAjuste::class)->totais($ajustes)),
            'linhas' => collect($pagina->items())->map($linha)->values(),
            've_lista' => $ve_lista,
            'abre_ajuste' => $quem->can('purchase.view'),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros + ['q' => $this->buscaPedida($request)],
            'locais' => fn () => collect(BusinessLocation::forDropdown($business_id, true))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'moeda' => $this->moedaDaTela($request),
        ]);
    }
}

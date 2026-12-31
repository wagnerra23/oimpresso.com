<?php

declare(strict_types=1);

namespace App\Http\Controllers\Relatorios;

use App\BusinessLocation;
use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Relatório de atendentes, aba "Pedidos": uma linha por venda com atendente. A aba "Itens" é `telaItensPorAtendente`. */
trait TelaDeAtendentes
{
    /**
     * As vendas que o DataTable da Blade pede a `/sells` com `list_for=service_staff_report`: finalizadas, sem subtipo, com
     * atendente, das lojas permitidas, e só as próprias para quem na lista de Vendas só vê as próprias. Ordem: a mais nova primeiro.
     */
    private function telaAtendentes(Request $request, int $business_id): Response|StreamedResponse
    {
        $filtros = [
            'service_staff_id' => (string) $request->query('service_staff_id', ''),
            'location_id' => (string) $request->query('location_id', ''),
            'start_date' => $this->dataIsoOu((string) $request->query('start_date', ''), now()->startOfMonth()->toDateString()),
            'end_date' => $this->dataIsoOu((string) $request->query('end_date', ''), now()->endOfMonth()->toDateString()),
        ];
        $quem = $request->user();
        $lojas = $quem->permitted_locations();
        // A clássica pede estas vendas à lista de Vendas, que recusa quem não tem nenhuma permissão dela.
        $ve_lista = $this->businessUtil->is_admin($quem) || $quem->hasAnyPermission(Transaction::ABRE_A_LISTA);
        abort_if(! $ve_lista && $this->pediuCsv($request), 403, 'Unauthorized action.');

        $consulta = Transaction::query()->queAListaMostraPara($quem)
            ->join('business_locations as bl', fn ($j) => $j->on('transactions.location_id', '=', 'bl.id')->where('bl.business_id', $business_id))
            ->leftJoin('users as ss', 'transactions.res_waiter_id', '=', 'ss.id')
            ->where('transactions.business_id', $business_id)->where('transactions.type', 'sell')->where('transactions.status', 'final')
            ->whereNull('transactions.sub_type')->whereNotNull('transactions.res_waiter_id')
            ->when(! $ve_lista, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($lojas !== 'all', fn ($q) => $q->whereIn('transactions.location_id', $lojas))
            ->when($filtros['service_staff_id'] !== '', fn ($q) => $q->where('transactions.res_waiter_id', $filtros['service_staff_id']))
            ->when($filtros['location_id'] !== '', fn ($q) => $q->where('transactions.location_id', $filtros['location_id']))
            ->when(! $this->businessUtil->is_admin($quem), fn ($q) => $this->soAsSituacoesQueVe($q, $quem))
            ->whereDate('transactions.transaction_date', '>=', $filtros['start_date'])->whereDate('transactions.transaction_date', '<=', $filtros['end_date'])
            ->select('transactions.id', 'transactions.transaction_date', 'transactions.invoice_no', 'bl.name as local', 'transactions.total_before_tax',
                'transactions.discount_amount', 'transactions.discount_type', 'transactions.tax_amount', 'transactions.final_total',
                DB::raw("CONCAT(COALESCE(ss.surname, ''),' ',COALESCE(ss.first_name, ''),' ',COALESCE(ss.last_name,'')) as atendente"));
        // Desconto em porcentagem = subtotal × % ÷ 100, a conta da coluna da Blade.
        $desconto = "IF(transactions.discount_type = 'percentage', transactions.total_before_tax * COALESCE(transactions.discount_amount, 0) / 100, COALESCE(transactions.discount_amount, 0))";
        $lista = $consulta->clone()->addSelect(DB::raw("$desconto as desconto"))->orderByDesc('transactions.transaction_date')->orderByDesc('transactions.id')->toBase();

        $linha = fn (\stdClass $r): array => [
            'id' => (int) $r->id,
            'data' => (string) $this->productUtil->format_date($r->transaction_date, true),
            'venda' => (string) $r->invoice_no,
            'atendente' => trim((string) preg_replace('/\s+/', ' ', (string) $r->atendente)),
            'local' => (string) $r->local,
            'subtotal' => (float) $r->total_before_tax,
            'desconto' => (float) $r->desconto,
            'imposto' => (float) $r->tax_amount,
            'total' => (float) $r->final_total,
        ];
        if ($this->pediuCsv($request)) {
            return $this->csvDoRelatorio('atendentes', ['Data', 'Venda', 'Atendente', 'Local', 'Subtotal', 'Desconto', 'Imposto', 'Total'],
                $lista->get()->map($linha)->map(fn (array $l) => [$l['data'], $l['venda'], $l['atendente'], $l['local'],
                    ...array_map(fn (string $c) => $this->dinheiroComoNaTela($l[$c], $request), ['subtotal', 'desconto', 'imposto', 'total'])]));
        }

        $pagina = $lista->paginate(25)->withQueryString();
        $linhas = collect($pagina->items())->map($linha)->values();
        $opcoes = fn ($lista) => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values();

        return Inertia::render('Relatorios/Atendentes/Index', [
            've_lista' => $ve_lista,
            'linhas' => $linhas,
            // Como o rodapé da Blade: só as linhas desta página.
            'rodape' => collect(['subtotal', 'desconto', 'imposto', 'total'])->mapWithKeys(fn (string $c) => [$c => (float) $linhas->sum($c)]),
            // Todas as páginas, por atendente: quantas vendas e quanto cada um vendeu no período.
            'por_atendente' => Inertia::defer(fn () => $consulta->clone()->toBase()->select('transactions.res_waiter_id as id')
                ->selectRaw("MAX(TRIM(CONCAT(COALESCE(ss.surname, ''),' ',COALESCE(ss.first_name, ''),' ',COALESCE(ss.last_name,'')))) as nome, COUNT(*) as vendas, SUM(transactions.final_total) as total")
                ->groupBy('transactions.res_waiter_id')->orderByDesc('total')->orderBy('id')->get()
                ->map(fn (\stdClass $r) => ['id' => (int) $r->id, 'nome' => (string) preg_replace('/\s+/', ' ', (string) $r->nome), 'vendas' => (int) $r->vendas, 'total' => (float) $r->total])->values()),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'por_pagina' => $pagina->perPage()],
            'filtros' => $filtros,
            'atendentes' => fn () => $opcoes($this->transactionUtil->serviceStaffDropdown($business_id)),
            'locais' => fn () => $opcoes(BusinessLocation::forDropdown($business_id, true)),
            'moeda' => $this->moedaDaTela($request),
        ]);
    }

    /**
     * Quem só vê vendas pagas, a receber, parciais ou vencidas na lista de Vendas (`view_paid_sells_only` e as outras) recebe o
     * mesmo recorte que ela faz.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Transaction>  $q
     */
    private function soAsSituacoesQueVe($q, \App\User $quem): void
    {
        $situacoes = array_values(array_filter(['paid', 'due', 'partial'], fn (string $s) => $quem->can("view_{$s}_sells_only")));
        $vencidas = $quem->can('view_overdue_sells_only');
        if ($situacoes === [] && ! $vencidas) {
            return;
        }
        $q->where(function ($r) use ($situacoes, $vencidas) {
            $r->whereIn('transactions.payment_status', $situacoes)->when($vencidas, fn ($v) => $v->orWhere(fn ($o) => $o->OverDue()));
        });
    }
}

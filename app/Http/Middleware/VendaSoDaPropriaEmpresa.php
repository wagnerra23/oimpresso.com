<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Sells\VendaOffline;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tier 0 (ADR 0093) na gravação da venda (POST /pos, PUT /pos/{id}): tudo o que a venda aponta por
 * id tem de ser da empresa da sessão. O `store`/`update` não conferia o dono, e uma empresa gravava
 * venda com o cliente e o produto de outra (UC-SPRE-07).
 *
 * Cliente, local, produto e variação têm de existir na empresa. Os apontamentos secundários (imposto,
 * tabela de preço, comissionado, conta…) só são recusados se forem de OUTRA empresa: venda antiga
 * pode apontar para um que já foi apagado, e editá-la não pode falhar por isso. Pelo mesmo motivo os
 * apagados com `deleted_at` contam como existentes.
 *
 * Já conferidos adiante, por isso fora daqui: `transaction_sell_lines_id`, `so_line_id`,
 * `modifier_sell_line_id`, `payment_id` e `transportadora_id` (TransactionUtil).
 */
class VendaSoDaPropriaEmpresa
{
    private const MENSAGEM = 'Cliente, produto ou outro dado da venda não foi encontrado. Atualize a página e escolha de novo.';

    /** Campo da venda → tabela. */
    private const DA_VENDA = [
        'tax_rate_id' => 'tax_rates',
        'price_group' => 'selling_price_groups',
        'default_price_group' => 'selling_price_groups',
        'types_of_service_price_group' => 'selling_price_groups',
        'types_of_service_id' => 'types_of_services',
        'commission_agent' => 'users',
        'res_waiter_id' => 'users',
        'delivery_person' => 'users',
        'res_table_id' => 'res_tables',
        'invoice_scheme_id' => 'invoice_schemes',
        'invoice_layout_id' => 'invoice_layouts',
        'vehicle_id' => 'vehicles',
        'sales_order_ids' => 'transactions',
        'repair_job_sheet_id' => 'repair_job_sheets',
        'repair_status_id' => 'repair_statuses',
        'repair_brand_id' => 'brands',
        'repair_model_id' => 'repair_device_models',
        'repair_device_id' => 'categories',
        'repair_warranty_id' => 'warranties',
    ];

    /** Campo da linha → tabela. */
    private const DA_LINHA = [
        'tax_id' => 'tax_rates',
        'sub_unit_id' => 'units',
        'discount_id' => 'discounts',
        'warranty_id' => 'warranties',
        'res_service_staff_id' => 'users',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $empresa = (int) $request->session()->get('user.business_id');

        return $empresa > 0 && $this->tudoDaEmpresa($request, $empresa) ? $next($request) : $this->recusar($request);
    }

    private function tudoDaEmpresa(Request $request, int $empresa): bool
    {
        $linhas = $this->listas($request->input('products'));
        $combos = $linhas->flatMap(fn (array $l) => $this->listas($l['combo'] ?? null));

        // Modificador: `modifier_set_id` é o produto, `modifier` é a variação.
        $produtos = [$linhas->pluck('product_id'), $linhas->pluck('modifier_set_id'), $combos->pluck('product_id')];
        $variacoes = [$linhas->pluck('variation_id'), $linhas->pluck('modifier'), $combos->pluck('variation_id')];

        if (! $this->existemNaEmpresa('contacts', $empresa, $request->input('contact_id'))
            || ! $this->existemNaEmpresa('business_locations', $empresa, $request->input('location_id'))
            || ! $this->existemNaEmpresa('products', $empresa, $produtos)
            || ! $this->variacoesNaEmpresa($empresa, $variacoes)) {
            return false;
        }

        $porTabela = ['accounts' => [$this->listas($request->input('payment'))->pluck('account_id')]];
        foreach (self::DA_VENDA as $campo => $tabela) {
            $porTabela[$tabela][] = $request->input($campo);
        }
        foreach (self::DA_LINHA as $campo => $tabela) {
            $porTabela[$tabela][] = $linhas->pluck($campo);
        }
        foreach ($porTabela as $tabela => $valores) {
            $ids = $this->ids($valores);
            if ($ids !== [] && DB::table($tabela)->whereIn('id', $ids)->where('business_id', '<>', $empresa)->exists()) {
                return false;
            }
        }

        // O lote é uma linha de compra; a empresa dele é a da compra.
        $lotes = $this->ids($linhas->pluck('lot_no_line_id'));

        return $lotes === [] || ! DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->whereIn('l.id', $lotes)->where('t.business_id', '<>', $empresa)->exists();
    }

    private function recusar(Request $request): Response
    {
        // Reenvio do caixa sem internet: o formato que a fila dele lê.
        if ($request->filled('offline_uuid')) {
            return response()->json(VendaOffline::resposta(false, null, self::MENSAGEM), 422);
        }
        // A tela Inertia volta com o carrinho e mostra o motivo; o resto recebe 422.
        if ($request->header('X-Inertia')) {
            return back()->withErrors(['venda' => self::MENSAGEM]);
        }
        if ($request->expectsJson()) {
            return response()->json(['success' => 0, 'msg' => self::MENSAGEM], 422);
        }

        abort(422, self::MENSAGEM);
    }

    private function existemNaEmpresa(string $tabela, int $empresa, mixed $valores): bool
    {
        $ids = $this->ids($valores);

        return $ids === [] || DB::table($tabela)->where('business_id', $empresa)->whereIn('id', $ids)->count() === count($ids);
    }

    private function variacoesNaEmpresa(int $empresa, mixed $valores): bool
    {
        $ids = $this->ids($valores);

        return $ids === [] || DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $empresa)->whereIn('v.id', $ids)->count() === count($ids);
    }

    /** @return Collection<int, array<array-key, mixed>> */
    private function listas(mixed $valor): Collection
    {
        return collect(is_array($valor) ? $valor : [])->filter(fn ($l) => is_array($l))->values();
    }

    /**
     * Os ids inteiros positivos de um valor solto ou de listas aninhadas (vazio, "0" e texto saem).
     *
     * @return list<int>
     */
    private function ids(mixed $valores): array
    {
        return collect([$valores])->flatten()
            ->map(fn ($id) => is_numeric($id) ? (int) $id : 0)
            ->filter(fn (int $id) => $id > 0)
            ->unique()->values()->all();
    }
}

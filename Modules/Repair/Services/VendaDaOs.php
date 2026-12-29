<?php

declare(strict_types=1);

namespace Modules\Repair\Services;

use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\ReservaDaOsNaVenda;
use App\Transaction;
use App\Unit;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Entities\JobSheet;

/**
 * A venda que a OS de reparo gera ao concluir (ADR 0192): serviço (`estimated_cost`) + peças lançadas
 * na OS, com baixa de estoque. Decisão [W] 2026-12-21; antes a venda saía só com o serviço e a peça
 * usada continuava no saldo.
 *
 * VALOR (regra mestre): a peça vale o mesmo que o operador veria em "Adicionar fatura" (UC-S07):
 * preço do grupo do cliente, senão o do grupo do local, senão o preço de venda. OS de garantia
 * (`retrabalho_tipo = garantia`) baixa a peça e não cobra por ela.
 *
 * ESTOQUE: só pelos caminhos do núcleo (`createOrUpdateSellLines`, `decreaseProductQuantity`,
 * `mapPurchaseSell`; volta por `CancelamentoDaVenda`). A peça já está no aparelho do cliente, então a
 * falta de saldo NÃO impede a cobrança: o saldo fica negativo e a linha sem lote, como na venda de
 * quem vende sem estoque.
 *
 * Tier 0 (ADR 0093): tudo pelo `business_id` da OS; peça de outra empresa não entra.
 */
final class VendaDaOs
{
    public const ROTULO_SERVICO = 'Serviço da OS';

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
        private readonly CancelamentoDaVenda $cancelamento,
    ) {}

    /**
     * O que a OS cobra. Não grava nada.
     *
     * @return array{servico:float, pecas:list<array{product_id:int,variation_id:int,nome:string,tipo:string,quantidade:float,preco:float,total:float}>, total_pecas:float, total:float, local_id:?int}
     */
    public function calcular(JobSheet $os): array
    {
        $empresa = (int) $os->business_id;
        $quantidades = $os->quantidadesDasPecas();
        $servico = (float) ($os->estimated_cost ?? 0);
        $local = $this->localDaOs($os, $quantidades !== []);
        if ($quantidades === []) {
            return ['servico' => $servico, 'pecas' => [], 'total_pecas' => 0.0, 'total' => $servico, 'local_id' => $local];
        }

        $garantia = $os->getAttribute('retrabalho_tipo') === OsDeGarantiaDaDevolucao::TIPO_GARANTIA;
        $grupo = $this->grupoDePreco($empresa, (int) $os->contact_id, $local);

        // Mesma conta do ProductUtil::filterProduct (grupo fixo ou percentual, senão preço de venda),
        // sem os filtros de vitrine: peça que saiu de linha depois de usada continua sendo cobrada.
        $linhas = DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_group_prices as g', function ($j) use ($grupo) {
                $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', $grupo ?? 0);
            })
            ->where('p.business_id', $empresa)
            ->whereIn('v.id', array_keys($quantidades))
            ->orderBy('v.id')
            ->selectRaw('v.id, v.product_id, p.name, p.type,
                COALESCE(IF(g.price_type = "fixed", g.price_inc_tax, NULLIF(g.price_inc_tax * v.sell_price_inc_tax / 100, 0)), v.sell_price_inc_tax, 0) as preco')
            ->get();

        $pecas = [];
        $totalPecas = 0.0;
        foreach ($linhas as $l) {
            $qtd = $quantidades[(int) $l->id];
            $preco = $garantia ? 0.0 : round((float) $l->preco, 4);
            $total = round($qtd * $preco, 2);
            $pecas[] = ['product_id' => (int) $l->product_id, 'variation_id' => (int) $l->id, 'nome' => (string) $l->name,
                'tipo' => (string) $l->type, 'quantidade' => $qtd, 'preco' => $preco, 'total' => $total];
            $totalPecas = round($totalPecas + $total, 2);
        }

        return ['servico' => $servico, 'pecas' => $pecas, 'total_pecas' => $totalPecas,
            'total' => $pecas === [] ? $servico : round($servico + $totalPecas, 2), 'local_id' => $local];
    }

    /** A venda que está valendo para esta OS, pelas duas chaves que o observer confere antes de criar outra. */
    public function valendo(JobSheet $os): ?Transaction
    {
        return Transaction::where('business_id', $os->business_id)->where('type', 'sell')->where('status', 'final')->whereNull('cancelled_at')
            ->where(fn ($q) => $q->where('repair_job_sheet_id', $os->id)->orWhere('os_ref', "OS-{$os->id}"))
            ->first();
    }

    /** Cria a venda da OS, com as linhas e a baixa. Tudo ou nada: falhou no meio, nada fica gravado. */
    public function criar(JobSheet $os): Transaction
    {
        return DB::transaction(function () use ($os): Transaction {
            $reserva = app(ReservaDaOsNaVenda::class);
            $reserva->travar((int) $os->business_id, $os->id); // a OS antes do saldo, como em concluir a execução
            $conta = $this->calcular($os);
            $dados = [
                'business_id' => $os->business_id,
                'location_id' => $conta['local_id'],
                'contact_id' => $os->contact_id,
                'type' => 'sell',
                'status' => 'final',
                'sub_type' => null,
                'payment_status' => 'due',
                'source' => 'oficina',
                'os_ref' => "OS-{$os->id}",
                'repair_job_sheet_id' => $os->id,
                'final_total' => $conta['total'],
                'total_before_tax' => $conta['total'],
                'transaction_date' => Carbon::now(),
                'created_by' => $os->service_staff ?? $os->created_by,
            ];
            if ($conta['pecas'] !== []) {
                // O serviço não tem produto: vai no acréscimo da venda, que a edição preserva. Somado ao
                // subtotal, reabrir a venda recalcularia pelas linhas e o serviço sumiria do total.
                $dados['total_before_tax'] = $conta['total_pecas'];
                if ($conta['servico'] > 0) {
                    $dados['additional_expense_key_1'] = self::ROTULO_SERVICO;
                    $dados['additional_expense_value_1'] = $conta['servico'];
                }
            }

            $venda = Transaction::create($dados);
            if ($conta['pecas'] !== []) {
                $this->gravarPecas($venda, $conta['pecas']);
            }
            $reserva->encerrar($venda); // UC-JSP-12: o que a execução já baixou não sai duas vezes

            return $venda;
        });
    }

    /**
     * A OS foi reaberta: cancela a venda dela, devolve as peças ao estoque e cancela o título.
     * Venda com dinheiro recebido ou nota que não cancela lança `VendaNaoCancelavelException`.
     */
    public function desfazer(Transaction $venda): void
    {
        DB::transaction(fn () => $this->cancelamento->aplicar((int) $venda->business_id, (int) $venda->id, 'OS reaberta'));
    }

    /** @param list<array{product_id:int,variation_id:int,nome:string,tipo:string,quantidade:float,preco:float,total:float}> $pecas */
    private function gravarPecas(Transaction $venda, array $pecas): void
    {
        $local = (int) $venda->location_id;
        $produtos = array_map(fn (array $p): array => [
            'product_id' => $p['product_id'], 'variation_id' => $p['variation_id'], 'quantity' => $p['quantidade'],
            'unit_price' => $p['preco'], 'unit_price_inc_tax' => $p['preco'], 'item_tax' => 0, 'tax_id' => null,
            'line_discount_type' => null, 'line_discount_amount' => 0, 'product_type' => $p['tipo'],
            'combo' => $p['tipo'] === 'combo' ? $this->componentesDoKit($p['variation_id'], $p['quantidade']) : [],
        ], $pecas);

        $venda->saidaJaFeita = true; // a peça já foi usada
        $this->transactionUtil->createOrUpdateSellLines($venda, $produtos, $local, false, null, [], false);
        foreach ($produtos as $p) {
            $this->productUtil->decreaseProductQuantity($p['product_id'], $p['variation_id'], $local, $p['quantity']);
            $this->productUtil->decreaseProductQuantityCombo($p['combo'], $local);
        }

        $metodo = DB::table('business')->where('id', $venda->business_id)->value('accounting_method');
        $this->transactionUtil->mapPurchaseSell([
            'id' => (int) $venda->business_id, 'location_id' => $local, 'accounting_method' => $metodo ?? 'fifo',
            'pos_settings' => ['allow_overselling' => 1], // ver ESTOQUE no topo: a peça já foi usada
        ], $venda->sell_lines()->get(), 'purchase', false);
    }

    /** @return list<array{product_id:int,variation_id:int,quantity:float}> */
    private function componentesDoKit(int $variacaoId, float $quantidade): array
    {
        $itens = [];
        foreach ((array) (Variation::withTrashed()->find($variacaoId)?->combo_variations ?? []) as $c) {
            $produtoId = Variation::withTrashed()->whereKey($c['variation_id'])->value('product_id');
            if ($produtoId === null) {
                continue;
            }
            $fator = empty($c['unit_id']) ? 1.0 : (float) (Unit::find($c['unit_id'])?->base_unit_multiplier ?: 1);
            $itens[] = ['product_id' => (int) $produtoId, 'variation_id' => (int) $c['variation_id'],
                'quantity' => (float) $c['quantity'] * $fator * $quantidade];
        }

        return $itens;
    }

    /** O estoque sai do local da OS; OS antiga sem local usa o primeiro local ativo da empresa. */
    private function localDaOs(JobSheet $os, bool $temPeca): ?int
    {
        if ($os->location_id !== null || ! $temPeca) {
            return $os->location_id !== null ? (int) $os->location_id : null;
        }
        $id = DB::table('business_locations')->where('business_id', $os->business_id)->whereNull('deleted_at')
            ->whereNotIn('id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais((int) $os->business_id)) // US-ESTOQUE-020
            ->orderByDesc('is_active')->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
    }

    /** Grupo do cliente, senão o do local: a mesma ordem da tela de venda. */
    private function grupoDePreco(int $empresa, int $clienteId, ?int $localId): ?int
    {
        $doCliente = DB::table('contacts as c')
            ->join('customer_groups as cg', 'cg.id', '=', 'c.customer_group_id')
            ->where('c.business_id', $empresa)->where('c.id', $clienteId)->value('cg.selling_price_group_id');
        $grupo = $doCliente ?? DB::table('business_locations')->where('business_id', $empresa)->where('id', $localId)->value('selling_price_group_id');

        // Grupo apagado ou de outra empresa não vale.
        $valido = $grupo === null ? null : DB::table('selling_price_groups')
            ->where('business_id', $empresa)->where('id', $grupo)->whereNull('deleted_at')->value('id');

        return $valido !== null ? (int) $valido : null;
    }
}

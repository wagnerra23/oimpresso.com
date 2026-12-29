<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\PurchaseLine;
use App\Services\Estoque\AcertoETiragem;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Manufacturing\Utils\ManufacturingUtil;

/**
 * O que acontece com a ordem no meio da produção (US-ESTOQUE-010): terminar uma parte e continuar o resto, e trocar um
 * insumo por outro sem mudar a receita. Só mexe em ordem em rascunho.
 *
 * Terminar parte: a ordem é dividida. A parte pronta vira uma ordem finalizada, com os insumos, as perdidas e o custo na
 * proporção dela; a original continua em rascunho com o que falta. Σ das duas = a ordem de antes, insumo por insumo.
 * Tier 0: ordem, produto e linha sempre pela empresa do argumento.
 */
final class AndamentoDaOrdem
{
    public function __construct(
        private readonly ProductUtil $productUtil,
        private readonly TransactionUtil $transactionUtil,
        private readonly ManufacturingUtil $mfgUtil,
        private readonly RegrasDeSuprimentos $regras,
        private readonly CustoPeloLoteConsumido $custoPeloLote,
        private readonly ReservaDoInsumoDaOrdem $reserva,
        private readonly AcertoETiragem $acerto,
    ) {}

    /** @param  float  $quantidade  unidades boas prontas agora, na unidade da ordem */
    public function terminarParte(int $businessId, int $ordemId, float $quantidade): Transaction
    {
        return DB::transaction(function () use ($businessId, $ordemId, $quantidade): Transaction {
            $ordem = $this->rascunho($businessId, $ordemId);
            $linha = PurchaseLine::where('transaction_id', $ordem->id)->lockForUpdate()->firstOrFail();
            $vezes = (float) DB::table('units')->where('id', $linha->sub_unit_id)->value('base_unit_multiplier') ?: 1.0;
            $pronta = round($quantidade * $vezes, 4);
            $total = (float) $linha->quantity;
            if ($pronta <= 0) {
                throw new InvalidArgumentException('Informe quantas unidades já estão prontas.');
            }
            if ($pronta > $total + 0.00005) {
                throw new InvalidArgumentException('Não dá para terminar mais do que a ordem pede. Edite a quantidade da ordem antes.');
            }
            app(LiberacaoDaOrdem::class)->exigir($businessId, (int) $ordem->id, (int) $linha->variation_id, $total - $pronta);
            $parte = $total - $pronta < 0.00005 ? $ordem : $this->dividir($businessId, $ordem, $linha, $pronta);
            // US-ESTOQUE-030: a parte sai do que a ordem inteira guardou, e só depois a reserva encolhe para o que falta.
            if ($this->reserva->ligada($businessId)) {
                $this->reserva->conferir($businessId, (int) $ordem->location_id, $this->insumos($businessId, $parte), (int) $ordem->id, (int) $linha->variation_id);
            }
            $this->finalizar($businessId, $parte);
            $this->reserva->acertar($businessId, (int) $ordem->id);

            return $parte;
        });
    }

    public function trocarInsumo(int $businessId, int $ordemId, int $linhaId, int $variationId, float $quantidade): void
    {
        DB::transaction(function () use ($businessId, $ordemId, $linhaId, $variationId, $quantidade): void {
            $ordem = $this->rascunho($businessId, $ordemId);
            $consumo = $this->consumo($businessId, $ordem);
            $linha = TransactionSellLine::where('transaction_id', $consumo->id)->lockForUpdate()->findOrFail($linhaId);
            $novo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
                ->whereNull('v.deleted_at')->where('v.id', $variationId)->first(['v.id', 'v.product_id', 'v.dpp_inc_tax']);
            if ($novo === null) {
                throw new InvalidArgumentException('Insumo não encontrado nesta empresa.');
            }
            if ($quantidade <= 0) {
                throw new InvalidArgumentException('Informe a quantidade do novo insumo.');
            }
            if (PurchaseLine::where('transaction_id', $ordem->id)->where('variation_id', $variationId)->exists()) {
                throw new InvalidArgumentException('O produto da ordem não pode ser insumo dele mesmo.');
            }
            $anterior = (int) $linha->variation_id;
            $custo = (float) $novo->dpp_inc_tax;
            $linha->forceFill([
                'product_id' => $novo->product_id, 'variation_id' => $novo->id, 'quantity' => $quantidade, 'sub_unit_id' => null,
                'unit_price' => $custo, 'unit_price_before_discount' => $custo, 'unit_price_inc_tax' => $custo,
            ])->save();
            // US-ESTOQUE-041: a perda de acerto e de tiragem segue o insumo novo.
            $anterior === $variationId ? $this->acerto->acertar($businessId, (int) $ordem->id) : $this->acerto->trocou($businessId, (int) $ordem->id, $anterior, $variationId);
            $this->recalcular($ordem, $consumo);
            $this->reserva->acertar($businessId, (int) $ordem->id);
        });
    }

    /** O que a ordem consome do que controla estoque. @return array<int, float> variação => quantidade */
    private function insumos(int $businessId, Transaction $ordem): array
    {
        return DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('p.business_id', $businessId)->where('p.enable_stock', 1)
            ->where('l.transaction_id', $this->consumo($businessId, $ordem)->id)->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity) as q')->pluck('q', 'variation_id')->map(fn ($q) => (float) $q)->all();
    }

    private function rascunho(int $businessId, int $ordemId): Transaction
    {
        $ordem = Transaction::where('business_id', $businessId)->where('type', 'production_purchase')->lockForUpdate()->findOrFail($ordemId);
        if ((int) $ordem->getAttribute('mfg_is_final') === 1) {
            throw new InvalidArgumentException('Esta ordem já foi finalizada.');
        }

        return $ordem;
    }

    private function consumo(int $businessId, Transaction $ordem): Transaction
    {
        return Transaction::where('business_id', $businessId)->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->firstOrFail();
    }

    private function dividir(int $businessId, Transaction $ordem, PurchaseLine $linha, float $pronta): Transaction
    {
        $r = $pronta / (float) $linha->quantity;
        $irmas = Transaction::where('business_id', $businessId)->where('type', 'production_purchase')->where('ref_no', 'like', addcslashes((string) $ordem->ref_no, '%_\\').'/%')->count();

        $parte = $ordem->replicate();
        $parte->ref_no = $ordem->ref_no.'/'.($irmas + 1);
        $this->repartir($ordem, $parte, ['final_total', 'total_before_tax', 'mfg_wasted_units'], $r);
        // Custo extra em porcentagem ou por unidade já acompanha a quantidade; só o valor fixo é repartido.
        if (! in_array($ordem->getAttribute('mfg_production_cost_type'), ['percentage', 'per_unit'], true)) {
            $this->repartir($ordem, $parte, ['mfg_production_cost'], $r);
        }
        $parte->save();
        $ordem->save();

        $linhaPronta = $linha->replicate();
        $linhaPronta->transaction_id = $parte->id;
        $linhaPronta->quantity = $pronta;
        $linhaPronta->save();
        $linha->quantity = (float) $linha->quantity - $pronta;
        $linha->save();

        $consumo = $this->consumo($businessId, $ordem);
        $consumoPronto = $consumo->replicate();
        $consumoPronto->forceFill(['mfg_parent_production_purchase_id' => $parte->id, 'final_total' => $parte->final_total])->save();
        $consumo->forceFill(['final_total' => $ordem->final_total])->save();
        foreach (TransactionSellLine::where('transaction_id', $consumo->id)->get() as $insumo) {
            $usado = $insumo->replicate();
            $usado->transaction_id = $consumoPronto->id;
            $usado->quantity = round((float) $insumo->quantity * $r, 4);
            $usado->save();
            $insumo->quantity = (float) $insumo->quantity - $usado->quantity;
            $insumo->save();
        }
        $this->acerto->dividiu($businessId, (int) $ordem->id, (int) $parte->id, $r);
        DB::table('mfg_ordem_receita')->where('transaction_id', $ordem->id)->get()
            ->each(fn ($o) => DB::table('mfg_ordem_receita')->insert(['transaction_id' => $parte->id] + (array) $o));

        return $parte;
    }

    /** @param  list<string>  $campos */
    private function repartir(Transaction $de, Transaction $para, array $campos, float $r): void
    {
        foreach ($campos as $campo) {
            $valor = $de->getAttribute($campo);
            if ($valor !== null) {
                $parte = round((float) $valor * $r, 4);
                $para->setAttribute($campo, $parte);
                $de->setAttribute($campo, (float) $valor - $parte);
            }
        }
    }

    /** A mesma sequência do Finalizar da tela: entra o pronto, sai cada insumo, e cada insumo se liga ao lote que consumiu. */
    private function finalizar(int $businessId, Transaction $ordem): void
    {
        $agora = now();
        $ordem->forceFill(['status' => 'received', 'mfg_is_final' => 1, 'transaction_date' => $agora])->save();
        foreach (PurchaseLine::where('transaction_id', $ordem->id)->get() as $pronto) {
            $pronto->forceFill(['mfg_date' => $agora->toDateString()])->save();
            $this->productUtil->updateProductQuantity($ordem->location_id, $pronto->product_id, $pronto->variation_id, (float) $pronto->quantity, 0, null, false);
        }
        $this->productUtil->adjustStockOverSelling($ordem);
        app(\App\Services\Estoque\ValidadeDoPreparo::class)->aplicar($businessId, (int) $ordem->id); // US-ESTOQUE-050

        $consumo = $this->consumo($businessId, $ordem);
        $consumo->forceFill(['status' => 'final', 'transaction_date' => $agora])->save();
        $linhas = TransactionSellLine::where('transaction_id', $consumo->id)->get();
        $controlados = DB::table('products')->whereIn('id', $linhas->pluck('product_id'))->where('enable_stock', 1)->pluck('id')->all();
        foreach ($linhas as $insumo) {
            if (in_array($insumo->product_id, $controlados, false)) {
                $this->productUtil->decreaseProductQuantity($insumo->product_id, $insumo->variation_id, $consumo->location_id, (float) $insumo->quantity);
            }
        }
        $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        $this->transactionUtil->mapPurchaseSell([
            'id' => $businessId, 'accounting_method' => $empresa?->accounting_method, 'location_id' => $consumo->location_id, 'pos_settings' => $empresa?->pos_settings,
        ], $linhas->all(), 'production_purchase');
        if ($this->regras->ligada($businessId, 'custo_pelo_lote_consumido')) {
            $this->custoPeloLote->aplicar($businessId, $ordem);
        }
        if (! empty($this->mfgUtil->getSettings($businessId)['enable_updating_product_price'])) {
            foreach (PurchaseLine::where('transaction_id', $ordem->id)->get() as $pronto) {
                $this->productUtil->updateProductFromPurchase([
                    'variation_id' => $pronto->variation_id, 'pp_without_discount' => $pronto->pp_without_discount, 'purchase_price' => $pronto->purchase_price,
                ]);
            }
        }
    }

    /** Total e custo unitário da ordem com o insumo novo, pela conta de sempre: insumos + custo extra. */
    public function recalcular(Transaction $ordem, Transaction $consumo): void
    {
        $insumos = 0.0;
        foreach (TransactionSellLine::where('transaction_id', $consumo->id)->get() as $l) {
            $insumos += (float) $l->quantity * (float) $l->unit_price_inc_tax;
        }
        $boas = (float) PurchaseLine::where('transaction_id', $ordem->id)->sum('quantity');
        $total = $insumos + CustoPeloLoteConsumido::extra($ordem, $insumos, $boas);
        $ordem->forceFill(['final_total' => $total])->save();
        $consumo->forceFill(['final_total' => $total])->save();
        if ($boas > 0) {
            PurchaseLine::where('transaction_id', $ordem->id)
                ->update(['pp_without_discount' => $total / $boas, 'purchase_price' => $total / $boas, 'purchase_price_inc_tax' => $total / $boas]);
        }
    }
}

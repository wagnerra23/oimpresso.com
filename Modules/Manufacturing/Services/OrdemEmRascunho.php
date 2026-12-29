<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\Services\Estoque\AcertoETiragem;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\TransactionUtil;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Utils\ManufacturingUtil;

/**
 * Cria a ordem de fabricação em rascunho pela receita, sem ninguém digitar (US-ESTOQUE-012). Não mexe no saldo: o insumo só
 * sai ao finalizar. Os insumos saem na proporção da receita e o custo é o de `AndamentoDaOrdem::recalcular`, o mesmo da tela.
 */
final class OrdemEmRascunho implements \App\Contracts\Fabricacao\OrdemDeFabricacao
{
    public function __construct(private readonly TransactionUtil $documentos, private readonly ManufacturingUtil $mfg, private readonly VersaoDaReceita $versao, private readonly AndamentoDaOrdem $andamento,
        private readonly ReservaDoInsumoDaOrdem $reserva, private readonly AcertoETiragem $acerto) {}

    public function criar(int $empresa, int $local, int $variacao, float $quantidade, string $nota, int $usuario): Transaction
    {
        $receita = DB::table('mfg_recipes as r')->join('variations as v', 'v.id', '=', 'r.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'r.sub_unit_id')
            ->where('p.business_id', $empresa)->where('r.variation_id', $variacao)->where('r.total_quantity', '>', 0)->orderBy('r.id')
            ->first(['r.*', 'v.product_id as pronto', DB::raw('r.total_quantity * COALESCE(u.base_unit_multiplier, 1) as rende')]) ?? throw new DomainException('Este produto não tem receita.');
        $insumos = DB::table('mfg_recipe_ingredients as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'i.sub_unit_id')
            ->where('i.mfg_recipe_id', $receita->id)->where('p.business_id', $empresa)->orderBy('i.sort_order')->orderBy('i.id')
            ->get(['i.variation_id', 'v.product_id', 'v.dpp_inc_tax', 'i.waste_percent', 'i.mfg_ingredient_group_id', DB::raw('i.quantity * COALESCE(u.base_unit_multiplier, 1) as q')]);
        if ($insumos->isEmpty() || $quantidade <= 0) {
            throw new DomainException('A receita não tem insumo ou a quantidade está vazia.');
        }
        $prefixo = $this->mfg->getSettings($empresa)['ref_no_prefix'] ?? null;
        $base = ['business_id' => $empresa, 'location_id' => $local, 'transaction_date' => now(), 'payment_status' => 'due', 'final_total' => 0, 'created_by' => $usuario];
        $ordem = Transaction::create($base + ['type' => 'production_purchase', 'status' => 'pending', 'mfg_is_final' => 0, 'mfg_wasted_units' => 0, 'additional_notes' => $nota,
            'mfg_production_cost' => $receita->extra_cost ?? 0, 'mfg_production_cost_type' => $receita->production_cost_type ?: 'fixed',
            'ref_no' => $this->documentos->generateReferenceNumber('production_purchase', $this->documentos->setAndGetReferenceCount('production_purchase', $empresa), $empresa, $prefixo ?: null)]);
        $ordem->purchase_lines()->create(['product_id' => $receita->pronto, 'variation_id' => $variacao, 'quantity' => $quantidade, 'pp_without_discount' => 0, 'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0]);
        $consumo = Transaction::create($base + ['type' => 'production_sell', 'status' => 'draft', 'mfg_parent_production_purchase_id' => $ordem->id]);
        $consumo->sell_lines()->createMany($insumos->map(fn ($i) => ['product_id' => $i->product_id, 'variation_id' => $i->variation_id, 'quantity' => round($i->q * $quantidade / $receita->rende, 4), 'item_tax' => 0,
            'unit_price_before_discount' => $i->dpp_inc_tax, 'unit_price' => $i->dpp_inc_tax, 'unit_price_inc_tax' => $i->dpp_inc_tax, 'mfg_waste_percent' => $i->waste_percent ?? 0, 'mfg_ingredient_group_id' => $i->mfg_ingredient_group_id])->all());
        $this->versao->daOrdem($empresa, (int) $ordem->id, (int) $receita->id);
        $this->andamento->recalcular($ordem, $consumo);
        $this->reserva->acertar($empresa, (int) $ordem->id);

        return $ordem->refresh();
    }

    public function perder(int $empresa, Transaction $ordem, float $quantidade): void
    {
        $consumo = Transaction::where('business_id', $empresa)->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->firstOrFail();
        $linha = DB::table('purchase_lines')->where('transaction_id', $ordem->id)->lockForUpdate()->first(['id', 'quantity', 'sub_unit_id']);
        $boas = round((float) ($linha->quantity ?? 0) - $quantidade, 4);
        if ($linha === null || $boas <= 0) {
            throw new DomainException('Com essa perda não sobra peça boa na ordem. Exclua a ordem e lance a baixa do material.');
        }
        // As perdidas da ordem ficam na unidade em que ela foi digitada; a quantidade boa, na do estoque.
        $vezes = (float) DB::table('units')->where('id', $linha->sub_unit_id)->value('base_unit_multiplier') ?: 1.0;
        $perdidas = round((float) $ordem->getAttribute('mfg_wasted_units') + $quantidade / $vezes, 4);
        if ($perdidas < 0) {
            throw new DomainException('A ordem não tem essa quantidade perdida para devolver.');
        }
        DB::table('purchase_lines')->where('id', $linha->id)->update(['quantity' => $boas, 'updated_at' => now()]);
        $ordem->forceFill(['mfg_wasted_units' => $perdidas])->save();
        $this->andamento->recalcular($ordem, $consumo);
    }

    public function somarNoCusto(int $empresa, Transaction $ordem, float $valor): void
    {
        $consumo = Transaction::where('business_id', $empresa)->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->firstOrFail();
        $insumos = (float) DB::table('transaction_sell_lines')->where('transaction_id', $consumo->id)->sum(DB::raw('quantity * unit_price_inc_tax'));
        $boas = (float) DB::table('purchase_lines')->where('transaction_id', $ordem->id)->sum('quantity');
        $ordem->forceFill(['mfg_production_cost' => round(CustoPeloLoteConsumido::extra($ordem, $insumos, $boas) + $valor, 4), 'mfg_production_cost_type' => 'fixed'])->save();
        $this->andamento->recalcular($ordem, $consumo);
    }

    public function usar(int $empresa, Transaction $ordem, int $variacao, float $quantidade): void
    {
        $consumo = $this->consumo($empresa, $ordem);
        $linha = $this->linha($consumo, $variacao);
        if ($quantidade <= 0) {
            throw new DomainException('A quantidade do insumo precisa ser maior que zero.');
        }
        $linha->forceFill(['quantity' => $quantidade])->save();
        $this->andamento->recalcular($ordem, $consumo);
        $this->reserva->acertar($empresa, (int) $ordem->id);
    }

    public function trocar(int $empresa, Transaction $ordem, int $de, int $para, float $sai, float $entra): void
    {
        $consumo = $this->consumo($empresa, $ordem);
        $linha = $this->linha($consumo, $de);
        $resta = round((float) $linha->quantity - $sai, 4);
        if ($sai <= 0 || $entra <= 0 || $resta < -0.00005) {
            throw new DomainException('A ordem não tem essa quantidade para trocar.');
        }
        $novo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->whereNull('v.deleted_at')->where('v.id', $para)->first(['v.product_id', 'v.dpp_inc_tax']);
        if ($novo === null || $de === $para || DB::table('purchase_lines')->where('transaction_id', $ordem->id)->where('variation_id', $para)->exists()) {
            throw new DomainException('Escolha outro produto desta empresa, que não seja o que a ordem fabrica.');
        }
        $destino = TransactionSellLine::where('transaction_id', $consumo->id)->where('variation_id', $para)->lockForUpdate()->first();
        if ($destino !== null) {
            $destino->forceFill(['quantity' => round((float) $destino->quantity + $entra, 4)])->save();
        } else {
            $custo = (float) $novo->dpp_inc_tax;
            $linha->replicate()->forceFill(['product_id' => $novo->product_id, 'variation_id' => $para, 'quantity' => $entra, 'sub_unit_id' => null,
                'unit_price' => $custo, 'unit_price_before_discount' => $custo, 'unit_price_inc_tax' => $custo])->save();
        }
        $resta > 0.00005 ? $linha->forceFill(['quantity' => $resta])->save() : $linha->delete();
        $this->acerto->trocou($empresa, (int) $ordem->id, $de, $para);
        $this->andamento->recalcular($ordem, $consumo);
        $this->reserva->acertar($empresa, (int) $ordem->id);
    }

    private function consumo(int $empresa, Transaction $ordem): Transaction
    {
        return Transaction::where('business_id', $empresa)->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->firstOrFail();
    }

    /** A linha do insumo, travada. Com o mesmo insumo em duas linhas, quem edita a ordem é quem sabe qual mudar. */
    private function linha(Transaction $consumo, int $variacao): TransactionSellLine
    {
        $linhas = TransactionSellLine::where('transaction_id', $consumo->id)->where('variation_id', $variacao)->orderBy('id')->lockForUpdate()->get();
        if ($linhas->count() > 1) {
            throw new DomainException('Esta ordem usa o mesmo insumo em mais de uma linha. Junte as linhas na ordem antes.');
        }

        return $linhas->first() ?? throw new DomainException('Esta ordem não usa esse insumo.');
    }
}

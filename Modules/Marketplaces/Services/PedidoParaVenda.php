<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services;

use App\Business;
use App\BusinessLocation;
use App\Product;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldoDoCanal;
use App\Utils\ContactUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Throwable;

/**
 * Pedido PAGO do Mercado Livre → venda no oimpresso (US-MKT-007 · ADR 0439).
 *
 * Regras de [W] (2026-10-26): o estoque baixa quando o ML confirma pago; a venda entra no local
 * escolhido na conta. Mesmo caminho do núcleo que o pedido da WooCommerce usa:
 * createSellTransaction → createOrUpdateSellLines → decreaseProductQuantity → mapPurchaseSell.
 *
 * REGRA MESTRE de valor/estoque — o que este serviço garante:
 *  - preço de cada linha = `unit_price` do item no ML, arredondado a 2 casas (sem float ambíguo);
 *  - o total das linhas tem de BATER com o `total_amount` do ML (diferença > 1 centavo = recusa,
 *    a venda não é criada). São os dois caminhos independentes do mesmo número;
 *  - sem pagamento lançado: o Mercado Pago só libera o dinheiro dias depois (D6 da ADR 0439), então a
 *    venda nasce "a receber" e a baixa entra na conciliação (US-MKT-015);
 *  - frete e taxa do ML não entram na venda; o frete fica no pedido do marketplace, e a taxa ainda
 *    não é gravada (ver `custosDoMl`);
 *  - nunca baixa "um produto qualquer": anúncio sem variação num produto com várias, ou SKU em
 *    mais de um cadastro, recusa o pedido com o motivo (o pedido fica sem venda); anúncio ligado a um tamanho
 *    baixa o tamanho do SKU vendido, e recusa quando o ML vendeu uma variação que não dá para reconhecer;
 *  - kit (`type = combo`) grava as linhas dos componentes e baixa cada um deles, como a venda do balcão;
 *    kit sem composição recusa o pedido, em vez de vender sem baixar nada;
 *  - a data da venda é a do pedido no ML, convertida para o fuso da empresa.
 *
 * Cliente: consumidor final da empresa (o ML esconde os dados do comprador). Tudo numa transação de
 * banco com o pedido travado: notificação repetida nunca cria duas vendas.
 */
class PedidoParaVenda
{
    public const OK = 'ok';

    public function __construct(
        private TransactionUtil $transactionUtil,
        private ProductUtil $productUtil,
        private ContactUtil $contactUtil,
        private IniciarPipelineMarketplace $pipeline,
        private ComposicaoDoKit $composicao,
    ) {
    }

    /**
     * Itens do pedido mapeados para variações da empresa, ou o motivo de não conseguir.
     *
     * @param  array<string, mixed>  $raw
     * @return array{linhas: array<int, array<string, mixed>>, total: float}|string
     */
    public function linhas(int $businessId, int $marketplaceId, array $raw): array|string
    {
        $linhas = [];
        $total = 0.0;
        foreach ((array) ($raw['order_items'] ?? []) as $item) {
            $itemId = (string) ($item['item']['id'] ?? '');
            $sku = (string) ($item['item']['seller_sku'] ?? '');
            $qtd = (float) ($item['quantity'] ?? 0);
            $preco = round((float) ($item['unit_price'] ?? 0), 2);
            if ($qtd <= 0) {
                return 'item com quantidade inválida';
            }

            $variacao = $this->variacao($businessId, $marketplaceId, $itemId, $sku, ! empty($item['item']['variation_id']));
            if (is_string($variacao)) {
                return $variacao;
            }
            if ($variacao === null) {
                return "item {$itemId} sem anúncio vinculado nem SKU conhecido";
            }

            // UC-PEDIDO-06: `product_type` e `combo` são as chaves que a venda do balcão manda; com elas o
            // createOrUpdateSellLines grava as linhas filhas. Quantidade de cada componente já vezes os kits.
            $kit = [];
            if (ComposicaoDoKit::ehKit($variacao->product)) {
                $componentes = $this->composicao->porUnidade($businessId, $variacao);
                if (is_string($componentes)) {
                    return $componentes;
                }
                $kit = ['product_type' => 'combo', 'combo' => array_map(fn (array $c) => [
                    'product_id' => $c['product_id'],
                    'variation_id' => $c['variation_id'],
                    'quantity' => $c['quantity'] * $qtd,
                ], $componentes)];
            }

            $linhas[] = $kit + [
                'product_id' => (int) $variacao->product_id,
                'variation_id' => (int) $variacao->id,
                'quantity' => $qtd,
                'unit_price' => $preco,
                'unit_price_inc_tax' => $preco,
                'item_tax' => 0,
                'tax_id' => null,
                'enable_stock' => (int) $variacao->product->enable_stock,
            ];
            $total += round($preco * $qtd, 2);
        }
        if ($linhas === []) {
            return 'pedido sem itens';
        }

        return ['linhas' => $linhas, 'total' => round($total, 2)];
    }

    /**
     * Frete do Mercado Livre lido do próprio pedido, para `mkt_orders` (não entra na venda).
     * `shipping_cost` = soma de `payments[].shipping_cost` (frete pago pelo comprador).
     * ⚠️ Formato ainda não conferido contra uma resposta real do ML. Campo ausente não vira zero:
     * a chave simplesmente não é devolvida e a coluna fica como estava.
     *
     * A taxa (`order_items[].sale_fee` → `total_fee`) NÃO é gravada (decisão [W] 2026-12-28): falta
     * conferir num pedido real com 2+ unidades se ela vem por unidade ou por linha. A conferência de
     * repasse usa `total_fee` como comissão certa, e um valor dobrado acusaria diferença que não existe.
     *
     * @param  array<string, mixed>  $raw
     * @return array{shipping_cost?: float}
     */
    public function custosDoMl(array $raw): array
    {
        $custos = [];

        $frete = null;
        foreach ((array) ($raw['payments'] ?? []) as $pagamento) {
            if (isset($pagamento['shipping_cost']) && is_numeric($pagamento['shipping_cost'])) {
                $frete = ($frete ?? 0.0) + round((float) $pagamento['shipping_cost'], 2);
            }
        }
        if ($frete !== null) {
            $custos['shipping_cost'] = round($frete, 2);
        }

        return $custos;
    }

    /**
     * Cupom/desconto que o ML informa fora do `unit_price` (`coupon.amount` do pedido, ou
     * `payments[].coupon_amount`). Só entra no motivo da recusa: não muda o total da venda.
     *
     * @param  array<string, mixed>  $raw
     */
    private function descontoForaDoPreco(array $raw): float
    {
        $cupom = is_numeric($raw['coupon']['amount'] ?? null) ? (float) $raw['coupon']['amount'] : 0.0;
        if ($cupom <= 0) {
            foreach ((array) ($raw['payments'] ?? []) as $pagamento) {
                if (is_numeric($pagamento['coupon_amount'] ?? null)) {
                    $cupom += (float) $pagamento['coupon_amount'];
                }
            }
        }

        return round($cupom, 2);
    }

    /** Converte o pedido. Devolve self::OK ou o motivo de não ter criado a venda. */
    public function converter(PedidoMarketplace $pedido): string
    {
        $businessId = (int) $pedido->business_id;

        try {
            return DB::transaction(function () use ($pedido, $businessId) {
                // SUPERADMIN: Trava a linha: duas notificações do mesmo pedido em paralelo não criam duas vendas.
                $travado = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)
                    ->where('id', $pedido->id)->lockForUpdate()->first();
                if ($travado === null || $travado->transaction_id !== null) {
                    return 'pedido já virou venda';
                }
                if ($travado->status_external !== 'paid') {
                    return 'pedido ainda não está pago no Mercado Livre';
                }

                // O frete do ML fica no pedido (não na venda), mesmo quando a venda é recusada abaixo.
                $custos = $this->custosDoMl((array) $travado->raw_payload);
                if ($custos !== []) {
                    $travado->forceFill($custos)->save();
                }

                // SUPERADMIN: roda dentro de job sem sessão; business_id explícito na consulta.
                $conta = ContaVendedor::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $travado->account_id)->first();
                $local = $conta?->location_id
                    ? BusinessLocation::query()->where('business_id', $businessId)->where('id', $conta->location_id)->first()
                    : null;
                if ($local === null) {
                    return 'conta sem local de venda escolhido';
                }
                $naoVende = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($businessId, (int) $local->id); // US-ESTOQUE-020
                if ($naoVende !== null) {
                    return $naoVende;
                }

                $mapa = $this->linhas($businessId, (int) $travado->marketplace_id, (array) $travado->raw_payload);
                if (is_string($mapa)) {
                    return $mapa;
                }
                $totalMl = round((float) $travado->total_amount, 2);
                if (abs($mapa['total'] - $totalMl) > 0.01) {
                    $desconto = $this->descontoForaDoPreco((array) $travado->raw_payload);

                    return "total das linhas ({$mapa['total']}) não bate com o total do Mercado Livre ({$totalMl})"
                        .($desconto > 0 ? ": o pedido tem cupom ou desconto de {$desconto} fora do preço unitário, e a regra para esse desconto ainda não foi decidida" : '');
                }

                $business = Business::query()->findOrFail($businessId);
                $userId = (int) $business->owner_id;
                $cliente = $this->contactUtil->getWalkInCustomer($businessId, false);
                if ($cliente === null) {
                    return 'empresa sem cliente consumidor final';
                }

                $entrada = [
                    'location_id' => (int) $local->id,
                    'status' => 'final',
                    'contact_id' => (int) $cliente->id,
                    'transaction_date' => $this->dataDaVenda($travado, $business)->format('Y-m-d H:i:s'),
                    'final_total' => $mapa['total'],
                    'discount_type' => 'fixed',
                    'discount_amount' => 0,
                    'shipping_charges' => 0,
                    'source' => 'mercado_livre',
                    'staff_note' => 'Pedido Mercado Livre '.$travado->order_id_external,
                    'is_direct_sale' => 1,
                ];

                $venda = $this->transactionUtil->createSellTransaction(
                    $businessId, $entrada, ['total_before_tax' => $mapa['total'], 'tax' => 0], $userId, false
                );
                $this->transactionUtil->createOrUpdateSellLines($venda, $mapa['linhas'], (int) $local->id, false, null, [], false);
                // Sem pagamento lançado: o status sai do próprio núcleo (vira 'due').
                $this->transactionUtil->updatePaymentStatus($venda->id, $venda->final_total);

                foreach ($mapa['linhas'] as $l) {
                    if ($l['enable_stock']) {
                        $this->productUtil->decreaseProductQuantity($l['product_id'], $l['variation_id'], (int) $local->id, $l['quantity']);
                    }
                    if (isset($l['combo'])) {
                        $this->productUtil->decreaseProductQuantityCombo($l['combo'], (int) $local->id);
                    }
                }
                $this->transactionUtil->mapPurchaseSell([
                    'id' => $businessId,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => (int) $local->id,
                    'pos_settings' => $business->pos_settings,
                ], $venda->sell_lines, 'purchase');

                // Estágio inicial do processo `venda_marketplace` (ADR 0143), na mesma transação.
                $this->pipeline->iniciar($venda->fresh(), $userId, 'mercado_livre:'.$travado->order_id_external);

                $travado->forceFill(['transaction_id' => (int) $venda->id])->save();

                return self::OK;
            }, 3); // UC-VNUM-03: um caixa vendeu no mesmo instante e o banco desfez esta: repete (nada saiu para fora)
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return 'falha ao criar a venda: '.mb_substr($e->getMessage(), 0, 200); // falta de saldo ou recusa da regra: o texto já é para a pessoa
        } catch (Throwable $e) {
            return 'falha ao criar a venda: '.class_basename($e);
        }
    }

    /**
     * Data da venda no fuso da empresa. O ML manda `date_created` com o deslocamento dele
     * (ex.: 2026-10-26T10:00:00.000-04:00); a coluna `date_created_external` guarda só o relógio,
     * sem o deslocamento. Por isso a fonte é o texto original do pedido, convertido para o fuso
     * da empresa (o mesmo que o middleware Timezone aplica nas telas). Sem o texto, cai na coluna
     * como está gravada e, sem ela, na hora atual no fuso da empresa.
     */
    private function dataDaVenda(PedidoMarketplace $pedido, Business $business): CarbonInterface
    {
        $fuso = (string) ($business->time_zone ?: config('app.timezone'));
        $texto = (string) (((array) $pedido->raw_payload)['date_created'] ?? '');
        if ($texto !== '') {
            try {
                return Carbon::parse($texto)->setTimezone($fuso);
            } catch (Throwable) {
                // texto fora do formato: segue para a coluna gravada
            }
        }

        return $pedido->date_created_external ?? now()->setTimezone($fuso);
    }

    /**
     * Variação a baixar, o motivo de recusa (escolha ambígua) ou null quando nada casa.
     * Nunca escolhe "a primeira": anúncio sem variação só vale quando o produto tem UMA, e SKU
     * só vale quando aponta para UM cadastro da empresa.
     *
     * @param  bool  $temVariacaoNoMl  o item vendido traz `variation_id` do ML, ou seja, o anúncio tem variações lá
     */
    private function variacao(int $businessId, int $marketplaceId, string $itemId, string $sku, bool $temVariacaoNoMl): Variation|string|null
    {
        if ($itemId !== '') {
            // SUPERADMIN: roda dentro de job sem sessão; business_id explícito na consulta.
            $anuncio = Anuncio::withoutGlobalScopes()->where('business_id', $businessId)
                ->where('marketplace_id', $marketplaceId)->where('item_id_external', $itemId)->first();
            if ($anuncio !== null) {
                $id = $anuncio->variation_id;
                if (! $id) {
                    $ids = Variation::query()->where('product_id', $anuncio->product_id)->orderBy('id')->limit(2)->pluck('id');
                    if ($ids->count() > 1 && $sku !== '' && app(RegrasDaLoja::class)->ligada($businessId, SaldoDoCanal::CHAVE_ML)) {
                        // UC-VLOJ-438: anúncio com tamanhos: o SKU do pedido diz qual, só entre os deste produto. Desligada, recusa como antes.
                        $doSku = Variation::query()->where('product_id', $anuncio->product_id)->where('sub_sku', $sku)->limit(2)->pluck('id');
                        $ids = $doSku->count() === 1 ? $doSku : $ids;
                    }
                    if ($ids->count() > 1) {
                        return "anúncio {$itemId} está ligado a um produto com mais de uma variação: escolha a variação no anúncio";
                    }
                    $id = $ids->first();
                } else {
                    // UC-PEDIDO-09: ligado a um tamanho, mas o vendido pode ser outro do mesmo produto: quem diz é o SKU.
                    $doProduto = Variation::query()->whereIn('product_id', Product::query()->select('id')
                        ->where('business_id', $businessId)->where('id', $anuncio->product_id));
                    $doSku = $sku !== '' ? (clone $doProduto)->where('sub_sku', $sku)->limit(2)->pluck('id') : collect();
                    if ($doSku->count() === 1) {
                        $id = $doSku->first();
                    } elseif ($temVariacaoNoMl && $doProduto->count() > 1) {
                        return "anúncio {$itemId} vendeu uma variação que não dá para reconhecer (SKU ".($sku !== '' ? $sku : 'vazio').'): preencha no anúncio o SKU de cada variação, igual ao do cadastro do produto';
                    }
                }
                if ($id) {
                    return Variation::query()->with('product')->whereHas('product', fn ($q) => $q->where('business_id', $businessId))->find($id);
                }
            }
        }
        if ($sku !== '') {
            $achadas = Variation::query()->with('product')->where('sub_sku', $sku)
                ->whereHas('product', fn ($q) => $q->where('business_id', $businessId))
                ->orderBy('id')->limit(2)->get();
            if ($achadas->count() > 1) {
                return "SKU {$sku} está em mais de um cadastro de produto da empresa: deixe o SKU único ou vincule o anúncio";
            }

            return $achadas->first();
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contact;
use App\Product;
use App\Services\Suprimentos\PedidoAEntregar;
use App\Support\FiliaisDoUsuario;
use App\Utils\ProductUtil;
use App\Variation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-SELL-080 — a tela de venda aberta com cliente e produto já escolhidos.
 *
 * `/sells/create?contact_id=&product_id=&variation_id=&qty=&origem=` (e o mesmo em
 * `/pos/create`). É a porta que o "Renovar pacote" do Fisio usa (US-FISIO-022): o paciente
 * e o serviço do pacote chegam na venda do núcleo, e o valor continua sendo o da venda.
 *
 * Regras:
 * - Tier 0 (ADR 0093): contato e produto são procurados SÓ no business da sessão. Id de outra
 *   empresa, inexistente ou malformado é ignorado como se não tivesse vindo; o aviso é o mesmo
 *   para "não existe" e "é de outra empresa", então a tela não revela nada de fora.
 * - Preço: o mesmo que o operador teria ao adicionar o produto à mão — `ProductUtil::filterProduct`
 *   com o local e o grupo de preço com que a venda abre e `variation_group_price ?? selling_price`
 *   (regra do `precoDaBusca.ts`, a mesma do `repairOsOrigem` da OS). Produto fora do local ou
 *   que não é vendável não entra.
 * - Sem nenhum desses parâmetros, `paraTela` devolve null e a tela fica idêntica à de antes.
 * - `nota`: texto simples que já vem nas notas da venda, até 500 letras; a pessoa pode mudar.
 * - `origem` (ex.: `fisio_pacote:12`) só passa no formato `<modulo>:<id>` e é gravada na venda
 *   (`transactions.origem`) para o módulo de origem ligar a venda depois. Não entra em valor.
 * - `pedido`: pedido de venda a entregar (US-ESTOQUE-094, regra `pedido_a_entregar`). Vem com o preço, o desconto e o imposto do
 *   pedido, não os de hoje, e vale no lugar dos outros parâmetros.
 */
final class VendaPreenchida
{
    /** `<modulo_em_snake>:<id>` — ex.: `fisio_pacote:12`. */
    public const ORIGEM_REGEX = '/^[a-z][a-z0-9_]{0,39}:[1-9][0-9]{0,11}$/';

    public const QTD_MAX = 9999.0;

    /** Parâmetros que ligam o pré-preenchimento. */
    public const PARAMETROS = ['contact_id', 'product_id', 'variation_id', 'qty', 'origem', 'nota', 'pedido'];

    public const AVISO_CLIENTE = 'O cliente indicado no link não foi encontrado. Escolha o cliente.';

    public const AVISO_PRODUTO = 'O produto indicado no link não foi encontrado ou não está disponível neste local. Adicione o produto.';

    public const AVISO_PEDIDO = 'O pedido indicado não foi encontrado, ou não tem nada a entregar.';

    public function __construct(private ProductUtil $productUtil)
    {
    }

    /** @param array<string, mixed> $query */
    public static function temParametros(array $query): bool
    {
        foreach (self::PARAMETROS as $p) {
            if (isset($query[$p]) && $query[$p] !== '') {
                return true;
            }
        }

        return false;
    }

    /** Id positivo vindo da query; qualquer outra coisa vira null. */
    public static function idPositivo(mixed $bruto): ?int
    {
        if (is_int($bruto)) {
            return $bruto > 0 ? $bruto : null;
        }
        if (! is_string($bruto) || preg_match('/^[1-9][0-9]{0,11}$/', $bruto) !== 1) {
            return null;
        }

        return (int) $bruto;
    }

    /** Quantidade da linha: vazia ou inválida = 1; aceita "2,5"; teto em QTD_MAX. */
    public static function quantidade(mixed $bruto): float
    {
        if (is_int($bruto) || is_float($bruto)) {
            $n = (float) $bruto;
        } elseif (is_string($bruto) && preg_match('/^[0-9]{1,6}([.,][0-9]{1,4})?$/', trim($bruto)) === 1) {
            $n = (float) str_replace(',', '.', trim($bruto));
        } else {
            return 1.0;
        }

        if (! is_finite($n) || $n <= 0) {
            return 1.0;
        }

        return min($n, self::QTD_MAX);
    }

    /** Origem válida (`<modulo>:<id>`) ou null. */
    public static function origem(mixed $bruto): ?string
    {
        if (! is_string($bruto)) {
            return null;
        }
        $v = trim($bruto);

        return preg_match(self::ORIGEM_REGEX, $v) === 1 ? $v : null;
    }

    /**
     * Props `prefill` do Sells/Create. Null = sem parâmetros (tela de sempre).
     *
     * @param  array<string, mixed>  $query
     * @return array{cliente: array<string, mixed>|null, itens: list<array<string, mixed>>, origem: string|null, nota: string|null, avisos: list<string>, location_id?: int, pedido?: array<string, mixed>}|null
     */
    public function paraTela(int $businessId, array $query, ?int $locationId, ?int $priceGroupId): ?array
    {
        if (! self::temParametros($query)) {
            return null;
        }

        if (isset($query['pedido']) && $query['pedido'] !== '') {
            return $this->doPedido($businessId, self::idPositivo($query['pedido']));
        }

        $avisos = [];

        $cliente = null;
        if (isset($query['contact_id']) && $query['contact_id'] !== '') {
            $contactId = self::idPositivo($query['contact_id']);
            $cliente = $contactId === null ? null : $this->cliente($businessId, $contactId);
            if ($cliente === null) {
                $avisos[] = self::AVISO_CLIENTE;
            }
        }

        $itens = [];
        if (isset($query['product_id']) && $query['product_id'] !== '') {
            $productId = self::idPositivo($query['product_id']);
            $item = $productId === null ? null : $this->item(
                $businessId,
                $productId,
                self::idPositivo($query['variation_id'] ?? null),
                self::quantidade($query['qty'] ?? null),
                $locationId,
                $priceGroupId,
                $cliente === null ? null : (int) $cliente['id'],
            );
            if ($item === null) {
                $avisos[] = self::AVISO_PRODUTO;
            } else {
                $itens[] = $item;
            }
        }

        return [
            'cliente' => $cliente,
            'itens' => $itens,
            'origem' => self::origem($query['origem'] ?? null),
            'nota' => is_string($query['nota'] ?? null) && trim($query['nota']) !== '' ? mb_substr(trim($query['nota']), 0, 500) : null,
            'avisos' => $avisos,
        ];
    }

    /** @return array<string, mixed> */
    private function doPedido(int $businessId, ?int $pedido): array
    {
        $p = $pedido === null ? null : app(PedidoAEntregar::class)->paraVenda($businessId, auth()->user(), FiliaisDoUsuario::lista($businessId), $pedido);
        if ($p === null) {
            return ['cliente' => null, 'itens' => [], 'origem' => null, 'nota' => null, 'avisos' => [self::AVISO_PEDIDO]];
        }
        $cliente = $this->cliente($businessId, $p['contato']);

        return ['cliente' => $cliente === null ? null : array_filter($p['prazo'], fn ($v) => $v !== null && $v !== '') + $cliente, 'itens' => $p['itens'], 'origem' => null, 'nota' => $p['nota'],
            'avisos' => $p['avisos'], 'location_id' => $p['location_id'], 'pedido' => $p['pedido']];
    }

    /**
     * Cliente do business (cliente ou cliente+fornecedor), no formato do `handleCustomerSelect`.
     *
     * @return array<string, mixed>|null
     */
    public function cliente(int $businessId, int $contactId): ?array
    {
        $c = Contact::where('contacts.business_id', $businessId)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->leftJoin('customer_groups as cg', 'cg.id', '=', 'contacts.customer_group_id')
            ->where('contacts.id', $contactId)
            ->first(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.pay_term_number',
                'contacts.pay_term_type', 'contacts.shipping_address', 'contacts.balance', 'cg.selling_price_group_id']);

        if ($c === null) {
            return null;
        }

        $grupo = $c->getAttribute('selling_price_group_id');

        return [
            'id' => (int) $c->getAttribute('id'),
            'text' => (string) ($c->getAttribute('supplier_business_name') ?: $c->getAttribute('name')),
            'pay_term_number' => $c->getAttribute('pay_term_number'),
            'pay_term_type' => $c->getAttribute('pay_term_type'),
            'shipping_address' => $c->getAttribute('shipping_address'),
            'selling_price_group_id' => $grupo !== null ? (int) $grupo : null,
            // Crédito do cliente (saldo de Adiantamento): a venda aberta pelo link também abate
            // o crédito sozinha (UC-SADI-02), como quando o cliente é escolhido na busca.
            'balance' => (string) $c->getAttribute('balance'),
        ];
    }

    /**
     * Linha do carrinho, no formato do `products` do Sells/Create.
     *
     * @return array<string, mixed>|null
     */
    public function item(int $businessId, int $productId, ?int $variationId, float $qtd, ?int $locationId, ?int $priceGroupId, ?int $contactId = null): ?array
    {
        $produtoId = Product::where('business_id', $businessId)->whereKey($productId)->value('id');
        if ($produtoId === null) {
            return null;
        }

        $variacoes = Variation::where('product_id', (int) $produtoId);
        $variacao = $variationId !== null
            ? $variacoes->whereKey($variationId)->first(['id', 'sub_sku'])
            : $variacoes->orderBy('id')->first(['id', 'sub_sku']);
        $subSku = $variacao === null ? '' : (string) $variacao->getAttribute('sub_sku');
        if ($variacao === null || $subSku === '') {
            return null;
        }

        /** @var \Illuminate\Support\Collection<int, mixed> $achadas */
        $achadas = $this->productUtil
            ->filterProduct($businessId, $subSku, $locationId, null, $priceGroupId, [], ['sub_sku'], false, 'exact');
        // O mesmo preço da busca do caixa, com a promoção da loja (regra `promocao_no_caixa`; desligada, nada muda).
        app(\App\Services\Loja\PromocaoNoCaixa::class)->naBusca($businessId, $achadas, $locationId, $priceGroupId, $contactId);
        $linha = $achadas->firstWhere('variation_id', (int) $variacao->getAttribute('id'));
        if ($linha === null) {
            return null;
        }

        return [
            'product_id' => (int) $linha->product_id,
            'variation_id' => (int) $linha->variation_id,
            'name' => (string) $linha->name,
            // Produto simples tem uma variação só, com o nome-placeholder 'DUMMY' do ProductUtil.
            'variation' => $linha->variation !== 'DUMMY' ? (string) $linha->variation : null,
            'sku' => (string) $linha->sub_sku,
            'quantity' => $qtd,
            // Mesma regra do precoDaBusca.ts: preço do grupo se houver, senão o base.
            'unit_price' => (float) ($linha->variation_group_price ?? $linha->selling_price),
            'discount' => 0,
            'discount_type' => 'fixed',
            'imei_number' => '',
        ];
    }

    /** Grava a origem na venda recém-criada (dentro da transação do store). */
    public static function gravarOrigem(int $businessId, int $transactionId, mixed $origem): void
    {
        $valida = self::origem($origem);
        if ($valida === null || ! Schema::hasColumn('transactions', 'origem')) {
            return;
        }

        DB::table('transactions')
            ->where('id', $transactionId)
            ->where('business_id', $businessId)
            ->update(['origem' => $valida]);
    }
}

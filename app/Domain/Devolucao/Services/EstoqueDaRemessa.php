<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Exceptions\PurchaseSellMismatch;
use App\Product;
use App\PurchaseLine;
use App\StockAdjustmentLine;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O estoque da remessa em consignação (onda 8). Decisão do Luiz (2026-12-14): na remessa o estoque da
 * loja BAIXA, e uma lista à parte diz o que está em poder de cada revendedor (sem locais novos).
 *
 * A baixa é um ajuste de estoque (`stock_adjustment`, o mesmo da tela de Ajuste) com valor 0 — não é
 * perda, a mercadoria continua sendo da empresa — e a referência da remessa (CS-0001). Assim o saldo
 * físico e os lotes andam juntos (mapPurchaseSell 'stock_adjustment') e o movimento aparece no
 * histórico do produto.
 *
 * No acerto, o que o revendedor vendeu e o que voltou SAI do ajuste (`tirar`): a linha do ajuste
 * passa a guardar só o que continua em poder dele, o saldo volta ao local da remessa e os lotes são
 * liberados. Em seguida a venda do vendido baixa de novo, pelo caminho normal da venda. Cancelar o
 * acerto põe de volta no ajuste (`repor`). Cancelar a remessa exclui o ajuste (`excluir`, como a tela).
 *
 * Produto sem saldo próprio (sem controle de estoque, kit): a linha existe, mas nada mexe em saldo
 * nem em lote.
 *
 * Sem sessão: todo acesso filtra `business_id` à mão (Tier 0, ADR 0093). Roda dentro da transação de
 * quem chama.
 *
 * @phpstan-type LinhaAjuste array{product_id:int, variation_id:int, quantidade:float}
 */
final class EstoqueDaRemessa
{
    private const EPS = 0.00001;

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
    ) {
    }

    /**
     * Tira a mercadoria da loja: cria o ajuste da remessa. Recusa quando o local não tem o saldo (e a
     * empresa não vende sem estoque). Devolve o id do ajuste e o id da linha de cada item, na ordem.
     *
     * @param  list<LinhaAjuste>  $linhas
     * @param  bool  $sempreComSaldo  a condicional confere o saldo mesmo na empresa que vende sem estoque: peça que não está na loja não sai
     * @return array{ajuste:int, linhas:list<int>}
     */
    public function criar(int $businessId, int $localId, string $referencia, string $nota, array $linhas, int $userId, bool $sempreComSaldo = false, string $documento = 'remessa'): array
    {
        $empresa = $this->empresa($businessId);
        $this->conferirSaldo($businessId, $localId, $linhas, $empresa['vende_sem_estoque'] && ! $sempreComSaldo, $documento);

        $ajuste = Transaction::create([
            'business_id' => $businessId,
            'location_id' => $localId,
            'type' => 'stock_adjustment',
            'status' => 'received',
            'adjustment_type' => 'normal',
            'ref_no' => $referencia,
            'transaction_date' => Carbon::now(),
            // Valor 0: a mercadoria em consignação continua sendo da empresa (não entra como perda).
            'final_total' => 0,
            'total_amount_recovered' => 0,
            'additional_notes' => $nota,
            'created_by' => $userId,
        ]);

        $ids = [];
        foreach ($linhas as $l) {
            $linha = StockAdjustmentLine::create([
                'transaction_id' => $ajuste->id,
                'product_id' => $l['product_id'],
                'variation_id' => $l['variation_id'],
                'quantity' => $l['quantidade'],
                'unit_price' => (float) (DB::table('variations')->where('id', $l['variation_id'])->value('default_purchase_price') ?? 0),
            ]);
            $ids[] = (int) $linha->id;
            if ($this->temSaldo($businessId, $l['product_id'])) {
                $this->productUtil->decreaseProductQuantity($l['product_id'], $l['variation_id'], $localId, $l['quantidade']);
            }
        }

        $this->mapear($businessId, $localId, $empresa, StockAdjustmentLine::where('transaction_id', $ajuste->id)->get()->all());

        return ['ajuste' => (int) $ajuste->id, 'linhas' => $ids];
    }

    /**
     * Sai do ajuste: `$quantidade` da linha volta à loja (local do ajuste) e os lotes que ela segurava
     * ficam livres. Usado no acerto, para o vendido e o que voltou.
     */
    public function tirar(int $businessId, int $linhaId, float $quantidade): void
    {
        if ($quantidade <= self::EPS) {
            return;
        }
        [$linha, $ajuste] = $this->linha($businessId, $linhaId);
        if ((float) $linha->quantity + self::EPS < $quantidade) {
            throw new ConsignacaoRecusada('O ajuste da remessa tem menos do que o acerto pede. Fale com o suporte.');
        }
        $linha->quantity = round((float) $linha->quantity - $quantidade, 4);
        $linha->save();

        if (! $this->temSaldo($businessId, (int) $linha->product_id)) {
            return;
        }
        $this->productUtil->updateProductQuantity((int) $ajuste->location_id, (int) $linha->product_id, (int) $linha->variation_id, $quantidade, 0, null, false);
        $this->liberarLotes((int) $linha->id, $quantidade);
    }

    /** Volta ao ajuste (cancelar o acerto): `$quantidade` sai de novo da loja e segura os lotes. */
    public function repor(int $businessId, int $linhaId, float $quantidade, string $documento = 'remessa'): void
    {
        if ($quantidade <= self::EPS) {
            return;
        }
        [$linha, $ajuste] = $this->linha($businessId, $linhaId);
        $localId = (int) $ajuste->location_id;
        $temSaldo = $this->temSaldo($businessId, (int) $linha->product_id);
        $empresa = $this->empresa($businessId);
        if ($temSaldo) {
            $this->conferirSaldo($businessId, $localId, [[
                'product_id' => (int) $linha->product_id, 'variation_id' => (int) $linha->variation_id, 'quantidade' => $quantidade,
            ]], $empresa['vende_sem_estoque'], $documento);
        }

        $linha->quantity = round((float) $linha->quantity + $quantidade, 4);
        $linha->save();
        if (! $temSaldo) {
            return;
        }
        $this->productUtil->decreaseProductQuantity((int) $linha->product_id, (int) $linha->variation_id, $localId, $quantidade);
        // Só a diferença é casada com os lotes: uma cópia da linha com a quantidade reposta e o mesmo id
        // (o mapeamento grava `stock_adjustment_line_id = id` e a quantidade da cópia).
        $parte = clone $linha;
        $parte->quantity = $quantidade;
        $this->mapear($businessId, $localId, $empresa, [$parte]);
    }

    /** Cancelar a remessa: o ajuste inteiro é excluído e a mercadoria volta à loja (como a tela de Ajuste). */
    public function excluir(int $businessId, int $ajusteId): void
    {
        $ajuste = Transaction::where('business_id', $businessId)->where('type', 'stock_adjustment')->lockForUpdate()->find($ajusteId);
        if ($ajuste === null) {
            return;
        }
        $linhas = StockAdjustmentLine::where('transaction_id', $ajuste->id)->get();
        $ids = [];
        foreach ($linhas as $l) {
            if ($this->temSaldo($businessId, (int) $l->product_id) && (float) $l->quantity > self::EPS) {
                $this->productUtil->updateProductQuantity((int) $ajuste->location_id, (int) $l->product_id, (int) $l->variation_id, (float) $l->quantity, 0, null, false);
            }
            $ids[] = (int) $l->id;
        }
        $this->transactionUtil->mapPurchaseQuantityForDeleteStockAdjustment($ids);
        $ajuste->delete();
    }

    /** O produto tem saldo próprio (controla estoque e não é kit)? */
    public function temSaldo(int $businessId, int $productId): bool
    {
        $produto = Product::where('business_id', $businessId)->find($productId);

        return $produto !== null && $this->productUtil->temSaldoProprio($produto);
    }

    /**
     * Recusa quando o local não tem a mercadoria (saldo físico), a não ser que a empresa venda sem estoque.
     *
     * @param  list<LinhaAjuste>  $linhas
     */
    private function conferirSaldo(int $businessId, int $localId, array $linhas, bool $vendeSemEstoque, string $documento = 'remessa'): void
    {
        if ($vendeSemEstoque) {
            return;
        }
        $pedido = [];
        foreach ($linhas as $l) {
            if (! $this->temSaldo($businessId, $l['product_id'])) {
                continue;
            }
            $pedido[$l['variation_id']] = ($pedido[$l['variation_id']] ?? 0.0) + $l['quantidade'];
        }
        foreach ($pedido as $variationId => $quantidade) {
            $fisico = (float) DB::table('variation_location_details')
                ->where('location_id', $localId)
                ->where('variation_id', $variationId)
                ->lockForUpdate()
                ->sum('qty_available');
            if ($fisico + self::EPS < $quantidade) {
                $nome = (string) (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
                    ->where('p.business_id', $businessId)->where('v.id', $variationId)->value('p.name') ?? 'produto');
                throw new ConsignacaoRecusada(sprintf(
                    'Estoque insuficiente de %s no local: tem %s, a %s pede %s.',
                    $nome,
                    self::qtd($fisico),
                    $documento,
                    self::qtd($quantidade)
                ));
            }
        }
    }

    /**
     * Casa as linhas do ajuste com os lotes do local (o mesmo da tela de Ajuste).
     *
     * @param  array{accounting_method:string, pos_settings:mixed, vende_sem_estoque:bool}  $empresa
     * @param  array<int, StockAdjustmentLine>  $linhas
     */
    private function mapear(int $businessId, int $localId, array $empresa, array $linhas): void
    {
        try {
            $this->transactionUtil->mapPurchaseSell(
                ['id' => $businessId, 'accounting_method' => $empresa['accounting_method'], 'location_id' => $localId, 'pos_settings' => $empresa['pos_settings']],
                $linhas,
                'stock_adjustment',
                false
            );
        } catch (PurchaseSellMismatch $e) {
            throw new ConsignacaoRecusada('A mercadoria não tem entrada suficiente no local: '.$e->getMessage());
        }
    }

    /** Desfaz o casamento de `$quantidade` da linha do ajuste com os lotes, do último para o primeiro. */
    private function liberarLotes(int $linhaId, float $quantidade): void
    {
        $resto = $quantidade;
        $mapas = TransactionSellLinesPurchaseLines::where('stock_adjustment_line_id', $linhaId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();
        foreach ($mapas as $m) {
            if ($resto <= self::EPS) {
                break;
            }
            $parte = round(min((float) $m->quantity, $resto), 4);
            if ($parte <= 0) {
                continue;
            }
            if (! empty($m->purchase_line_id)) {
                PurchaseLine::where('id', $m->purchase_line_id)->decrement('quantity_adjusted', $parte);
            }
            if ((float) $m->quantity - $parte <= self::EPS) {
                $m->delete();
            } else {
                $m->quantity = round((float) $m->quantity - $parte, 4);
                $m->save();
            }
            $resto = round($resto - $parte, 4);
        }
    }

    /** @return array{0: StockAdjustmentLine, 1: Transaction} */
    private function linha(int $businessId, int $linhaId): array
    {
        $linha = StockAdjustmentLine::query()->lockForUpdate()->find($linhaId);
        $ajuste = $linha === null ? null
            : Transaction::where('business_id', $businessId)->where('type', 'stock_adjustment')->find($linha->transaction_id);
        if ($linha === null || $ajuste === null) {
            throw new ConsignacaoRecusada('O ajuste de estoque da remessa não foi encontrado. Fale com o suporte.');
        }

        return [$linha, $ajuste];
    }

    /** @return array{accounting_method:string, pos_settings:mixed, vende_sem_estoque:bool} */
    private function empresa(int $businessId): array
    {
        $e = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        if ($e === null) {
            throw new ConsignacaoRecusada('Empresa não encontrada.');
        }
        $pos = is_string($e->pos_settings) ? (array) json_decode($e->pos_settings, true) : [];

        return [
            'accounting_method' => (string) ($e->accounting_method ?: 'fifo'),
            'pos_settings' => $e->pos_settings,
            'vende_sem_estoque' => ! empty($pos['allow_overselling']),
        ];
    }

    private static function qtd(float $q): string
    {
        return rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');
    }
}

<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\BusinessLocation;
use App\InvoiceScheme;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;

/**
 * A venda da OS com as peças em linha, para a nota sair com o item certo e o cancelamento devolver a peça.
 * O valor é o mesmo da OS (soma de `valor_total`): só muda onde ele aparece. Mão de obra, terceiro e peça
 * sem cadastro vão como valores à parte, no mesmo lugar em que a assistência técnica já põe o serviço.
 */
final class VendaDaOsOficina
{
    private const ROTULOS = [
        ServiceOrderItem::TIPO_MAO_OBRA => 'Mão de obra da OS',
        ServiceOrderItem::TIPO_SERVICO_TERCEIRO => 'Serviço de terceiro da OS',
        ServiceOrderItem::TIPO_PECA => 'Peças sem cadastro da OS',
    ];

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly EstoqueDaOs $estoque,
        private readonly FichaDaOs $ficha,
    ) {}

    /**
     * @param array<string,mixed> $dados campos da venda já resolvidos pelo observer (cliente, data, autor, os_ref)
     * @param list<int>|null $soItens cobrar só estes itens (cobrança por etapa); null = todos os ainda não cobrados
     */
    public function criar(ServiceOrder $os, array $dados, ?array $soItens = null): Transaction
    {
        return DB::transaction(function () use ($os, $dados, $soItens): Transaction {
            $itens = $this->ficha->itens($os)->filter(fn ($p) => $p->ficha->cobrado_em === null
                && ($soItens === null || in_array((int) $p->item->id, $soItens, true)))->values();
            $variacoes = DB::table('variations')->join('products as p', 'p.id', '=', 'variations.product_id')->whereNull('variations.deleted_at')
                ->where('p.business_id', $os->business_id)->whereIn('p.id', $itens->pluck('item.product_id')->filter()->all())
                ->orderByDesc('variations.id')->get(['variations.id', 'variations.product_id', 'p.type', 'p.enable_stock'])->keyBy('product_id');

            $linhas = [];
            $valores = [];
            $total = 0.0;
            foreach ($itens as $p) {
                $valor = (float) $p->item->valor_total;
                $total = round($total + $valor, 2);
                $variacao = $p->item->tipo === ServiceOrderItem::TIPO_PECA && $p->ficha->origem !== 'cliente' ? ($variacoes[$p->item->product_id] ?? null) : null;
                $qtd = (float) $p->item->quantidade;
                if ($variacao === null || $qtd <= 0) {
                    $valores[$p->item->tipo] = round(($valores[$p->item->tipo] ?? 0) + $valor, 2);

                    continue;
                }
                $preco = round($valor / $qtd, 4);
                $linhas[] = ['par' => $p, 'estoque' => (int) $variacao->enable_stock === 1, 'produto' => [
                    'product_id' => (int) $p->item->product_id, 'variation_id' => (int) $variacao->id, 'quantity' => $qtd,
                    'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'tax_id' => null,
                    'line_discount_type' => null, 'line_discount_amount' => 0, 'product_type' => (string) $variacao->type, 'combo' => [],
                    'sell_line_note' => (string) $p->item->descricao,
                ]];
            }

            $local = $this->estoque->localDaOs($os);
            $adicionais = [];
            $n = 0;
            foreach (array_filter($valores) as $tipo => $valor) {
                $n++;
                $adicionais["additional_expense_key_{$n}"] = self::ROTULOS[$tipo];
                $adicionais["additional_expense_value_{$n}"] = $valor;
            }
            $venda = Transaction::create($dados + $adicionais + [
                'invoice_no' => $this->numero((int) $os->business_id, $local), 'location_id' => $local, 'final_total' => $total,
                'total_before_tax' => round($total - array_sum($valores), 2),
            ]);

            if ($linhas !== [] && $local !== null) {
                $this->gravarPecas($os, $venda, $linhas, $local);
            }

            return $venda;
        });
    }

    /**
     * O número da venda sai da mesma sequência da venda do balcão (a do local ou, sem ela, a padrão da empresa).
     * Empresa sem sequência nenhuma segue sem número, como antes: concluir a OS não pode falhar por isso.
     */
    public function numero(int $businessId, ?int $local): ?string
    {
        $daEmpresa = fn () => InvoiceScheme::query()->where('business_id', $businessId);
        $serie = $local === null ? null : BusinessLocation::query()->where('business_id', $businessId)->whereKey($local)->value('invoice_scheme_id');
        if ($local === null || ! ($daEmpresa()->whereKey((int) $serie)->exists() || $daEmpresa()->where('is_default', 1)->exists())) {
            return null;
        }

        return (string) $this->transactionUtil->getInvoiceNumber($businessId, 'final', (string) $local);
    }

    private function gravarPecas(ServiceOrder $os, Transaction $venda, array $linhas, int $local): void
    {
        $venda->saidaJaFeita = true; // a peça já está no carro
        $this->transactionUtil->createOrUpdateSellLines($venda, array_column($linhas, 'produto'), $local, false, null, [], false);
        $movimentos = [];
        foreach ($linhas as $l) {
            if (! $l['estoque']) {
                continue;
            }
            $item = $l['par']->item;
            $reservado = 0.0;
            foreach (FichaDaOs::separado($l['par']->ficha) as $de) {
                $usa = min($de['qtd'], round((float) $item->quantidade - $reservado, 4));
                if ($usa > 0) {
                    $movimentos[] = ['produto' => (int) $item->product_id, 'local' => $de['local'], 'qtd' => $usa];
                    $reservado = round($reservado + $usa, 4);
                }
            }
            $falta = round((float) $item->quantidade - $reservado, 4);
            foreach ($falta > 0 ? $this->estoque->saldos((int) $os->business_id, (int) $item->product_id, $local) : [] as $saldo) {
                $tira = min($falta, max(0.0, (float) $saldo->qty_available));
                if ($tira > 0) {
                    $saldo->qty_available = (float) $saldo->qty_available - $tira;
                    $saldo->save();
                    $movimentos[] = ['produto' => (int) $item->product_id, 'local' => (int) $saldo->location_id, 'qtd' => $tira];
                    $falta = round($falta - $tira, 4);
                }
            }
            if ($falta > 0) {
                // A peça já está no carro: o saldo fica negativo no local da venda, como na venda com estoque
                // liberado, e volta a zero no cancelamento. A tela avisou antes (EstoqueDaOs::faltas).
                $this->estoque->mexer((int) $os->business_id, (int) $item->product_id, $local, -$falta);
                $movimentos[] = ['produto' => (int) $item->product_id, 'local' => $local, 'qtd' => $falta, 'sem_saldo' => true];
            }
            $this->ficha->salvarItem($item, FichaDaOs::NADA_SEPARADO);
        }
        $this->ficha->evento((int) $os->business_id, 'estoque_baixado', ['venda' => (int) $venda->id, 'movimentos' => $movimentos], (int) $os->id);

        $this->transactionUtil->mapPurchaseSell([
            'id' => (int) $venda->business_id, 'location_id' => $local,
            'accounting_method' => DB::table('business')->where('id', $venda->business_id)->value('accounting_method') ?? 'fifo',
            'pos_settings' => ['allow_overselling' => 1],
        ], $venda->sell_lines()->get(), 'purchase', false);
    }
}

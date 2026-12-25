<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\MotivoDaRecusa;
use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regra `compra_dentro_da_alcada` (US-COM-032, desligada por padrão): a alçada do pedido vale também para a compra.
 *
 * Sem ela, quem não aprova pedido de valor alto lança a compra direta, ou recebe mais do que o pedido aprovado. Com ela, a
 * compra acima do limite só entra: ligada a pedido aprovado e até o valor dele, somando o que já entrou do mesmo pedido;
 * ou lançada por quem aprova aquele valor. O pedido vale para o fornecedor dele. Confere no documento, então vale para tela, nota, importação e API. Sem pessoa
 * (rotina da noite) não confere. Tier 0: a empresa vem da compra.
 */
final class CompraDentroDaAlcada
{
    private const FOLGA = 0.05;

    public function __construct(private readonly AlcadaDoPedido $alcada, private readonly RegrasDeSuprimentos $regras) {}

    public function conferir(Transaction $compra): void
    {
        $quem = auth()->user();
        $biz = (int) $compra->getAttribute('business_id');
        if ($compra->getAttribute('type') !== 'purchase' || ! $quem instanceof User || $biz <= 0 || ! $this->mudou($compra)
            || ! $this->regras->ligada($biz, 'compra_dentro_da_alcada')) {
            return;
        }
        $total = (float) $compra->getAttribute('final_total');
        $pedidos = array_values(array_unique(array_filter(array_map(intval(...), (array) $compra->getAttribute('purchase_order_ids')))));
        if ($pedidos !== [] && $this->alcada->bloqueiaRecebimento($biz, $pedidos) !== []) {
            $this->recusar('Há pedido de compra aguardando aprovação da alçada (ou recusado).');
        }
        $doFornecedor = $pedidos === [] || ! DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase_order')->whereIn('id', $pedidos)
            ->where(fn ($q) => $q->whereNull('contact_id')->orWhere('contact_id', '!=', (int) $compra->getAttribute('contact_id')))->exists();
        if ($pedidos !== [] && $doFornecedor && $total <= $this->sobra($biz, $pedidos, (int) $compra->getKey()) + self::FOLGA) {
            return;
        }
        $nivel = $this->alcada->nivelExigido($biz, number_format($total, 4, '.', ''), $pedidos[0] ?? null);
        if ($nivel === null || $this->alcada->podeDecidir($quem, $nivel)) {
            return;
        }
        $this->recusar(match (true) {
            $pedidos === [] => 'Esta compra passa do seu limite. Faça o pedido de compra e receba depois de aprovado.',
            ! $doFornecedor => 'O pedido foi aprovado para outro fornecedor. Peça a aprovação num pedido novo.',
            default => 'Esta compra passa do valor aprovado no pedido. Peça a aprovação da diferença num pedido novo.',
        });
    }

    /** Pagamento, observação, ligar a mais um pedido ou correção que não aumenta o valor não pede aprovação de novo. */
    private function mudou(Transaction $c): bool
    {
        return ! $c->exists || (float) $c->getAttribute('final_total') > (float) $c->getRawOriginal('final_total') + 0.004
            || ($c->isDirty('status') && $c->getAttribute('status') === 'received')
            || (int) $c->getAttribute('contact_id') !== (int) $c->getRawOriginal('contact_id')
            || array_diff(array_map(intval(...), (array) $c->getOriginal('purchase_order_ids')), array_map(intval(...), (array) $c->getAttribute('purchase_order_ids'))) !== [];
    }

    /**
     * O que ainda cabe nos pedidos: o valor deles, com a tolerância de `receber_ate_o_pedido`, menos as outras compras deles.
     *
     * @param  non-empty-list<int>  $pedidos
     */
    private function sobra(int $biz, array $pedidos, int $estaCompra): float
    {
        $tolerancia = $this->regras->valor($biz, 'receber_ate_o_pedido');
        $aprovado = (float) DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase_order')->whereIn('id', $pedidos)->sum('final_total');
        $entrou = (float) DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase')->where('id', '!=', $estaCompra)
            ->where(function ($q) use ($pedidos): void {
                foreach ($pedidos as $p) {
                    // Gravado como texto pelas telas e como número pela nota do fornecedor.
                    $q->orWhereJsonContains('purchase_order_ids', (string) $p)->orWhereJsonContains('purchase_order_ids', $p);
                }
            })->sum('final_total');

        return $aprovado * (1 + (is_int($tolerancia) ? $tolerancia : 0) / 100) - $entrou;
    }

    private function recusar(string $mensagem): never
    {
        throw MotivoDaRecusa::anotar(ValidationException::withMessages(['final_total' => $mensagem]));
    }
}

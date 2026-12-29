<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Exceptions\PurchaseSellMismatch;
use App\Services\Suprimentos\Painel\Listas;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Produto que só sai em caixa fechada (US-ESTOQUE-093, regra `so_caixa_fechada`). A conta é na unidade do estoque: 3 caixas de
 * 12 e 36 unidades são a mesma coisa. Vale para orçamento, pedido e venda, de qualquer tela, importação ou API: a conferência
 * mora no ponto por onde todo item de venda é gravado (`TransactionUtil::createOrUpdateSellLines`).
 *
 * Não recusa: item antigo que não mudou de quantidade, peça de kit, e a peça que já saiu antes da venda (`saidaJaFeita`: usada
 * na OS, com o revendedor, ou vendida no balcão sem internet).
 * Exceção: a gerente libera uma quantidade para um cliente, no dia, e a liberação serve para uma venda só.
 * Tier 0 (ADR 0093): tudo pela empresa da venda.
 */
final class CaixaFechada
{
    public const REGRA = 'so_caixa_fechada';

    public const TABELA = 'estoque_caixa_fechada';

    public const LIBERACOES = 'estoque_caixa_liberacoes';

    private const FOLGA = 0.00005;

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Quanto há de cada variação na venda, na unidade do estoque. @return array<int, float> vazio com a regra desligada */
    public function quantidades(int $empresa, int $venda): array
    {
        if (! $this->regras->ligada($empresa, self::REGRA)) {
            return [];
        }

        return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $empresa)->where('l.transaction_id', $venda)->whereNull('l.parent_sell_line_id')
            ->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity) as q')->pluck('q', 'variation_id')->map(fn ($q) => (float) $q)->all();
    }

    /**
     * Recusa a venda com quantidade quebrada. Roda dentro da transação de quem grava: a recusa desfaz tudo.
     *
     * @param  array<int, float>  $antes  o que já estava gravado e pode ficar como está
     */
    public function conferir(Transaction $venda, array $antes = []): void
    {
        $empresa = (int) $venda->business_id;
        if ($venda->saidaJaFeita || ! in_array($venda->getAttribute('type'), ['sell', 'sales_order'], true) || ! $this->regras->ligada($empresa, self::REGRA)) {
            return;
        }
        $mudou = array_filter($this->quantidades($empresa, (int) $venda->id), fn (float $q, int $v) => $q > self::FOLGA && abs($q - ($antes[$v] ?? 0.0)) > self::FOLGA, ARRAY_FILTER_USE_BOTH);
        if ($mudou === []) {
            return;
        }
        $produtos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->join(self::TABELA.' as x', 'x.product_id', '=', 'p.id')
            ->where('x.business_id', $empresa)->where('p.business_id', $empresa)->whereIn('v.id', array_keys($mudou))->orderBy('v.id')
            ->selectRaw('v.id, p.id as produto, x.multiplo, '.Listas::produto().' as nome')->get();
        foreach ($produtos as $p) {
            $q = $mudou[(int) $p->id];
            if (self::fecha($q, (float) $p->multiplo) || $this->liberada($empresa, $venda, (int) $p->produto, $q)) {
                continue;
            }
            $motivo = self::motivo($q, (float) $p->multiplo);
            throw new PurchaseSellMismatch("{$p->nome}: {$motivo} Para vender quebrado, a gerente libera em Regras de venda.", (int) $p->id, mb_strtoupper(mb_substr($motivo, 0, 1)).mb_substr($motivo, 1));
        }
    }

    public static function fecha(float $quantidade, float $caixa): bool
    {
        return $caixa <= 0 || abs($quantidade - round($quantidade / $caixa) * $caixa) < self::FOLGA;
    }

    /** O que não fecha e as duas quantidades vizinhas que fecham. */
    public static function motivo(float $quantidade, float $caixa): string
    {
        $abaixo = (int) floor($quantidade / $caixa + self::FOLGA);
        $opcao = fn (int $n) => Listas::br($n * $caixa).' ('.$n.($n === 1 ? ' caixa)' : ' caixas)');

        return 'só vende caixa fechada de '.Listas::br($caixa).', e '.Listas::br($quantidade).' não fecha. Use '
            .($abaixo > 0 ? $opcao($abaixo).' ou ' : '').$opcao($abaixo + 1).'.';
    }

    /** Há liberação de hoje para este cliente e esta quantidade? A venda gasta; orçamento e pedido só conferem. */
    private function liberada(int $empresa, Transaction $venda, int $produto, float $quantidade): bool
    {
        $livre = DB::table(self::LIBERACOES)->where('business_id', $empresa)->where('product_id', $produto)->where('contact_id', $venda->contact_id)
            ->whereBetween('quantidade', [$quantidade - self::FOLGA, $quantidade + self::FOLGA])
            ->where(fn ($q) => $q->where('transaction_id', $venda->id)->orWhere(fn ($x) => $x->whereNull('transaction_id')->where('vale_ate', '>=', now()->toDateString())))
            ->orderBy('id')->lockForUpdate()->first();
        if ($livre === null) {
            return false;
        }
        if ($venda->getAttribute('type') === 'sell' && $venda->getAttribute('status') === 'final' && $livre->transaction_id === null) {
            DB::table(self::LIBERACOES)->where('id', $livre->id)->update(['transaction_id' => $venda->id, 'updated_at' => now()]);
        }

        return true;
    }
}

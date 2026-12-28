<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Validade mínima que cada cliente aceita (US-ESTOQUE-091, regra `prazo_minimo_do_cliente`). Na hora de escolher o lote, o que
 * vence antes do prazo dele fica de fora; se o que sobra não basta, a venda é recusada dizendo quanto falta, mesmo na empresa
 * que vende sem saldo. O lote curto continua livre para outro cliente.
 *
 * O prazo do produto vale no lugar do geral do cliente. Lote sem data só serve se o produto não controla validade.
 * Tier 0 (ADR 0093): tudo pela empresa recebida.
 */
final class PrazoDoCliente
{
    public const REGRA = 'prazo_minimo_do_cliente';

    public const TABELA = 'estoque_prazo_do_cliente';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /**
     * Dias exigidos em cada linha de venda. Linha sem prazo não aparece.
     *
     * @param  iterable<mixed>  $linhas
     * @return array<int, int> id da linha => dias
     */
    public function dasLinhas(int $empresa, iterable $linhas): array
    {
        if (! $this->regras->ligada($empresa, self::REGRA)) {
            return [];
        }
        $ids = collect($linhas)->pluck('id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->join(self::TABELA.' as x', fn ($j) => $j->on('x.business_id', '=', 't.business_id')->on('x.contact_id', '=', 't.contact_id'))
            ->where('t.business_id', $empresa)->where('t.type', 'sell')->whereIn('l.id', $ids)
            ->where(fn ($q) => $q->whereNull('x.product_id')->orWhereColumn('x.product_id', 'l.product_id'))
            ->orderByRaw('x.product_id IS NOT NULL') // o do produto por último, no lugar do geral
            ->get(['l.id', 'x.dias'])->pluck('dias', 'id')->map(fn ($d) => (int) $d)->filter()->all();
    }

    /**
     * Deixa em `$lotes` só o que o cliente aceita e devolve a consulta do que ficou de fora.
     *
     * @param  Builder<\App\Transaction>  $lotes
     * @return Builder<\App\Transaction>
     */
    public function separar(Builder $lotes, int $empresa, int $variacao, int $dias): Builder
    {
        $limite = self::limite($dias);
        $temData = DB::table('purchase_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')
            ->where('c.business_id', $empresa)->where('l.variation_id', $variacao)->whereNotNull('l.exp_date')->exists();
        $curtos = (clone $lotes)->where(fn ($q) => $q->where('PL.exp_date', '<', $limite)->when($temData, fn ($x) => $x->orWhereNull('PL.exp_date')));
        $lotes->where(fn ($q) => $q->where('PL.exp_date', '>=', $limite)->when(! $temData, fn ($x) => $x->orWhereNull('PL.exp_date')));

        return $curtos;
    }

    /**
     * O motivo, quando havia lote mas o cliente não aceita. Nulo = falta mercadoria mesmo, e vale o aviso de sempre.
     *
     * @param  Builder<\App\Transaction>  $curtos
     */
    public function recusa(Builder $curtos, string $usado, int $variacao, float $falta, int $dias): ?string
    {
        $fora = round((float) $curtos->selectRaw("SUM(PL.quantity - ({$usado})) as q")->value('q'), 4);
        if ($fora <= 0) {
            return null;
        }
        $nome = (string) DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variacao)->value('p.name');
        $n = fn (float $q) => rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');

        return "{$nome}: faltam {$n(abs($falta))} com a validade que este cliente aceita (mínimo de {$dias} dias, vencendo a partir de "
            .Carbon::parse(self::limite($dias))->format('d/m/Y')."). Há {$n($fora)} com validade menor ou sem data, que não foi usado.";
    }

    private static function limite(int $dias): string
    {
        return Carbon::today()->addDays($dias)->toDateString();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Contracts\Assistencia\OrdemDeAssistencia;
use App\Domain\Fsm\Models\StockReservation;
use App\Services\Loja\MovimentoEntreLojas;
use App\Services\Loja\SeparacaoDaLoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Peça reservada na hora de vender (US-SELL-088): quanto da peça já tem dono nesta filial, sem contar a reserva da
 * própria venda ou da OS que está sendo faturada. Conta só `stock_reservations` ativas; pedido e transferência ficam de
 * fora (quem soma tudo é {@see CompromissosDoEstoque}).
 *
 * A empresa escolhe em `pos_settings`: sem a chave, a tela avisa e a venda passa; com ela, o servidor recusa
 * ({@see SeparacaoDaLoja::guardadas()}). Só lê; empresa e filial sempre explícitas (ADR 0093).
 */
final class PecaReservada
{
    public const CHAVE = 'bloquear_peca_reservada';

    /** Ausência da chave = deixa vender (decisão [W] 2026-12-28). */
    public function bloqueia(int $empresa): bool
    {
        $pos = json_decode((string) DB::table('business')->where('id', $empresa)->value('pos_settings'), true);

        return is_array($pos) && ! empty($pos[self::CHAVE]);
    }

    /**
     * As reservas ativas que são de outra venda ou de outra OS.
     *
     * @param  list<int>  $variacoes
     */
    public function deOutros(int $empresa, int $filial, array $variacoes, int $venda = 0, int $os = 0): Builder
    {
        $temTipo = StockReservation::temTipoDoSujeito();

        return DB::table('stock_reservations')->where('business_id', $empresa)->where('location_id', $filial)
            ->whereIn('variation_id', $variacoes)->where('status', StockReservation::STATUS_ACTIVE)
            // O id sozinho não separa a venda 12 da OS 12: o tipo vai junto.
            ->when($venda > 0, fn ($q) => $q->where(fn ($w) => $w->where('transaction_id', '<>', $venda)->when($temTipo, fn ($t) => $t->orWhereNotNull('subject_type'))))
            ->when($os > 0 && $temTipo && app()->bound(OrdemDeAssistencia::class), fn ($q) => $q->where(fn ($w) => $w->where('transaction_id', '<>', $os)->orWhereNull('subject_type')
                ->orWhere('subject_type', '<>', (string) StockReservation::tipoDoSujeito(app(OrdemDeAssistencia::class)))));
    }

    /**
     * Só as peças que têm reserva de outro; sem reserva, vazio.
     *   disponível = saldo da filial + o que esta venda já baixou − reservado para outros
     *
     * @param  list<int>  $variacoes
     * @param  int  $separacao  reserva da loja que esta venda está levando (`origem=loja_separacao:N`)
     * @return array<int, array{disponivel: float, reservado: float, limite: float, texto: string, aviso: string}> por variação
     */
    public function naVenda(int $empresa, int $filial, array $variacoes, int $venda = 0, int $os = 0, int $separacao = 0): array
    {
        if ($empresa <= 0 || $filial <= 0 || $variacoes === []) {
            return [];
        }
        $reservado = $this->deOutros($empresa, $filial, $variacoes, $venda, $os)
            ->when($separacao > 0, fn ($q) => $q->whereNotIn('id', DB::table('loja_separacao_itens as i')->join('loja_separacoes as s', 's.id', '=', 'i.separacao_id')
                ->where('s.business_id', $empresa)->where('s.id', $separacao)->whereNotNull('i.reserva_id')->select('i.reserva_id')))
            ->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_reserved) as q')->pluck('q', 'variation_id');
        if ($reservado->isEmpty()) {
            return [];
        }

        $saldo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $filial))
            ->where('p.business_id', $empresa)->where('p.enable_stock', 1)->whereIn('v.id', $reservado->keys()->all())
            ->groupBy('v.id')->selectRaw('v.id, COALESCE(SUM(s.qty_available), 0) as q')->pluck('q', 'id');
        // Na edição, a quantidade da própria venda já saiu do saldo: volta para a conta.
        $levou = $venda <= 0 ? collect() : DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $empresa)->where('t.id', $venda)->where('t.location_id', $filial)->where('t.type', 'sell')->where('t.status', 'final')
            ->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity) as q')->pluck('q', 'variation_id');

        $recusa = app(SeparacaoDaLoja::class)->seguraReservada($empresa);
        $saida = [];
        foreach ($saldo as $variacao => $q) {
            $r = round((float) $reservado[$variacao], 4);
            $minha = (float) ($levou[$variacao] ?? 0);
            $livre = max(0.0, round((float) $q + $minha - $r, 4));
            $saida[(int) $variacao] = [
                'disponivel' => $livre,
                'reservado' => $r,
                // O que a venda já levou não volta a ser cobrado: só o aumento passa pela reserva.
                'limite' => max($livre, $minha),
                'texto' => self::conta($livre, 'disponível', 'disponíveis').', '.self::conta($r, 'reservada', 'reservadas'),
                'aviso' => 'A venda leva mais do que o disponível: parte desta peça está reservada para outra venda ou OS.'
                    .($recusa ? ' Esta empresa não vende peça reservada, e a venda não grava assim.' : ''),
            ];
        }

        return $saida;
    }

    /**
     * Põe `reserva` nas linhas que têm peça reservada, para a linha do PDV clássico (`sale_pos/product_row`).
     *
     * @param  iterable<Model>  $linhas
     */
    public function nasLinhas(int $empresa, int $filial, iterable $linhas, int $venda = 0, int $os = 0): void
    {
        $linhas = collect($linhas);
        $reservas = $this->naVenda($empresa, $filial, $linhas->map(fn (Model $l) => (int) $l->getAttribute('variation_id'))->filter()->unique()->values()->all(), $venda, $os);
        foreach ($linhas as $l) {
            $reserva = $reservas[(int) $l->getAttribute('variation_id')] ?? null;
            if ($reserva !== null) {
                $l->setAttribute('reserva', $reserva);
            }
        }
    }

    private static function conta(float $q, string $uma, string $varias): string
    {
        return MovimentoEntreLojas::qtd($q).' '.($q === 1.0 ? $uma : $varias);
    }
}

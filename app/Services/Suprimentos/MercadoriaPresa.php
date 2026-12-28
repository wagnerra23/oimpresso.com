<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Exceptions\PurchaseSellMismatch;
use Illuminate\Support\Facades\DB;

/**
 * O que está no saldo da filial mas não pode ser vendido, transferido nem usado (US-ESTOQUE-012/014):
 *
 *  - em endereço bloqueado ou de inspeção (regra `enderecos_do_estoque`);
 *  - recebido e ainda não conferido, nas compras a partir da data da regra `bloquear_ate_conferir`;
 *  - fora, com terceiro (regra `material_com_terceiro`).
 *
 * O não conferido costuma estar guardado no endereço de inspeção: dos dois vale o maior, para não prender duas vezes.
 * Tier 0 (ADR 0093): tudo pela empresa e filial recebidas.
 */
final class MercadoriaPresa
{
    public const ENDERECOS = 'enderecos_do_estoque';

    public const CONFERIR = 'bloquear_ate_conferir';

    public const FORA = 'material_com_terceiro';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Recusa a saída que levaria mercadoria presa. O saldo da filial já foi baixado por quem chama. */
    public function exigirLivre(int $empresa, int $filial, iterable $linhas): void
    {
        $presas = $this->presas($empresa, $filial, array_map('intval', collect($linhas)->pluck('variation_id')->unique()->all()));
        foreach ($presas as $variacao => $x) {
            if ($this->saldo($filial, $variacao) + 0.00005 < $x['total']) {
                $nome = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variacao)->value('p.name');
                throw new PurchaseSellMismatch("{$nome}: ".implode(' e ', $x['motivos']).' não pode sair ('.rtrim(rtrim(number_format($x['total'], 4, ',', '.'), '0'), ',').' de saldo preso).', $variacao);
            }
        }
    }

    /** Quanto desta variação pode sair da filial agora. */
    public function livre(int $empresa, int $filial, int $variacao): float
    {
        return round($this->saldo($filial, $variacao) - ($this->presas($empresa, $filial, [$variacao])[$variacao]['total'] ?? 0.0), 4);
    }

    /**
     * Quanto de cada variação está no saldo da filial sem poder sair; só as que têm algo preso.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    public function presos(int $empresa, int $filial, array $variacoes): array
    {
        return array_map(fn (array $x) => $x['total'], $this->presas($empresa, $filial, $variacoes));
    }

    /**
     * @param  list<int>  $variacoes
     * @return array<int, array{total: float, motivos: list<string>}>
     */
    private function presas(int $empresa, int $filial, array $variacoes): array
    {
        $noEndereco = ! $this->regras->ligada($empresa, self::ENDERECOS) ? collect() : DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')
            ->where('q.business_id', $empresa)->where('e.location_id', $filial)->where('e.situacao', '<>', 'disponivel')->whereIn('q.variation_id', $variacoes)->groupBy('q.variation_id')->selectRaw('q.variation_id, SUM(q.quantidade) as q')->pluck('q', 'variation_id');
        $fora = ! $this->regras->ligada($empresa, self::FORA) ? collect() : DB::table('estoque_com_terceiros')
            ->where('business_id', $empresa)->where('location_id', $filial)->whereIn('variation_id', $variacoes)->whereColumn('quantidade', '>', 'voltou')->groupBy('variation_id')->selectRaw('variation_id, SUM(quantidade - voltou) as q')->pluck('q', 'variation_id');
        $desde = $this->regras->valor($empresa, self::CONFERIR);
        $semConferir = ! is_int($desde) ? collect() : DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->leftJoin('compras_inspecoes as i', 'i.purchase_line_id', '=', 'l.id')
            ->where('t.business_id', $empresa)->where('t.location_id', $filial)->where('t.type', 'purchase')->where('t.status', 'received')->whereRaw("DATE_FORMAT(t.transaction_date, '%Y%m%d') >= ?", [$desde])
            ->whereNull('i.id')->whereIn('l.variation_id', $variacoes)->groupBy('l.variation_id')
            ->selectRaw('l.variation_id, SUM(GREATEST(l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used, 0)) as q')->pluck('q', 'variation_id');

        $presas = [];
        foreach ($variacoes as $v) {
            [$e, $s, $f] = [(float) ($noEndereco[$v] ?? 0), (float) ($semConferir[$v] ?? 0), (float) ($fora[$v] ?? 0)];
            if ($e + $s + $f > 0) {
                $presas[$v] = ['total' => max($e, $s) + $f, 'motivos' => array_keys(array_filter(['o que está bloqueado ou em inspeção' => $e > 0, 'o que ainda não foi conferido' => $s > 0, 'o que está com terceiro' => $f > 0]))];
            }
        }

        return $presas;
    }

    private function saldo(int $filial, int $variacao): float
    {
        return (float) DB::table('variation_location_details')->where('location_id', $filial)->where('variation_id', $variacao)->sum('qty_available');
    }
}

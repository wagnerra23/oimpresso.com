<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Exceptions\PurchaseSellMismatch;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O que está no saldo da filial mas não pode ser vendido, transferido nem usado (US-ESTOQUE-012/014):
 *
 *  - em endereço bloqueado ou de inspeção (regra `enderecos_do_estoque`);
 *  - recebido e ainda não conferido, nas compras a partir da data da regra `bloquear_ate_conferir`;
 *  - fora, com terceiro (regra `material_com_terceiro`) ou com o técnico externo (`peca_com_tecnico`).
 *
 * O não conferido costuma estar guardado no endereço de inspeção: dos dois vale o maior, para não prender duas vezes.
 * Nada disso sai agora. Para comprar é diferente: o que só espera (inspeção, conferência, volta do terceiro) continua nosso e fica
 * livre em breve; só o endereço bloqueado deixa de contar. Por isso `porFilial` devolve as duas quantidades.
 * Tier 0 (ADR 0093): tudo pela empresa e filial recebidas.
 */
final class MercadoriaPresa
{
    public const ENDERECOS = 'enderecos_do_estoque';

    public const CONFERIR = 'bloquear_ate_conferir';

    public const FORA = 'material_com_terceiro';

    public const COM_TECNICO = 'peca_com_tecnico';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Recusa a saída que levaria mercadoria presa. O saldo da filial já foi baixado por quem chama. */
    public function exigirLivre(int $empresa, int $filial, iterable $linhas): void
    {
        $presas = $this->presas($empresa, [$filial], array_map('intval', collect($linhas)->pluck('variation_id')->unique()->all()));
        foreach ($presas as $x) {
            $variacao = $x['variacao'];
            if ($this->saldo($filial, $variacao) + 0.00005 < $x['total']) {
                $nome = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variacao)->value('p.name');
                throw new PurchaseSellMismatch("{$nome}: ".implode(' e ', $x['motivos']).' não pode sair ('.rtrim(rtrim(number_format($x['total'], 4, ',', '.'), '0'), ',').' de saldo preso).', $variacao);
            }
        }
    }

    /** Quanto desta variação pode sair da filial agora. */
    public function livre(int $empresa, int $filial, int $variacao): float
    {
        return round($this->saldo($filial, $variacao) - ($this->presas($empresa, [$filial], [$variacao])["{$filial}-{$variacao}"]['total'] ?? 0.0), 4);
    }

    /** Quanto de cada variação não pode sair da filial. @param list<int> $variacoes @return array<int, float> */
    public function presos(int $empresa, int $filial, array $variacoes): array
    {
        return array_map(fn (array $x) => $x['total'], $this->presas($empresa, $filial, $variacoes));
    }

    /**
     * Quanto de cada variação está no saldo da filial sem poder sair; só as que têm algo preso.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    public function presos(int $empresa, int $filial, array $variacoes): array
    {
        return array_column($this->presas($empresa, [$filial], $variacoes), 'total', 'variacao');
    }

    /**
     * Quanto está preso em cada filial e produto da empresa, numa leitura só, para o plano de estoque: `total` é o que não sai
     * agora; `bloqueada`, a parte dele em endereço bloqueado.
     *
     * @param  list<int>|null  $filiais  nulo = todas
     * @return array<string, array{variacao: int, total: float, bloqueada: float, motivos: list<string>}> por "filial-variação"; vazio sem nenhuma das regras ligada
     */
    public function porFilial(int $empresa, ?array $filiais): array
    {
        return $this->presas($empresa, $filiais, null);
    }

    /**
     * O que está em endereço bloqueado, por produto e filial, para descontar do saldo ao decidir quanto comprar. Nunca passa do
     * saldo positivo: descontar não deixa o saldo negativo nem piora o que já era. Vazio sem a regra `enderecos_do_estoque`.
     *
     * @return array<int, array<int, float>> variação => [filial => quantidade], só o que tem algo a descontar
     */
    public function bloqueadas(int $empresa): array
    {
        $presas = array_filter($this->porFilial($empresa, null), fn (array $x): bool => $x['bloqueada'] > 0);
        if ($presas === []) {
            return [];
        }
        $bloqueadas = [];
        foreach (DB::table('variation_location_details as d')->join('business_locations as l', 'l.id', '=', 'd.location_id')->where('l.business_id', $empresa)
            ->whereIn('d.variation_id', array_values(array_unique(array_column($presas, 'variacao'))))
            ->groupBy('d.location_id', 'd.variation_id')->selectRaw('d.location_id, d.variation_id, SUM(d.qty_available) as saldo')->get() as $d) {
            $quantidade = min($presas["{$d->location_id}-{$d->variation_id}"]['bloqueada'] ?? 0.0, (float) $d->saldo);
            if ($quantidade > 0) {
                $bloqueadas[(int) $d->variation_id][(int) $d->location_id] = round($quantidade, 4);
            }
        }

        return $bloqueadas;
    }

    /**
     * @param  list<int>|null  $filiais  nulo = todas
     * @param  list<int>|null  $variacoes  nulo = todas
     * @return array<string, array{variacao: int, total: float, bloqueada: float, motivos: list<string>}> por "filial-variação"
     */
    private function presas(int $empresa, ?array $filiais, ?array $variacoes): array
    {
        $somar = fn (Builder $q, string $filial, string $variacao, string $conta, string $bloqueada = '0'): array => $q->when($filiais !== null, fn ($w) => $w->whereIn($filial, $filiais))->when($variacoes !== null, fn ($w) => $w->whereIn($variacao, $variacoes))
            ->groupBy($filial, $variacao)->selectRaw("{$filial} as filial, {$variacao} as variacao, SUM({$conta}) as q, SUM({$bloqueada}) as b")->get()->keyBy(fn ($x) => "{$x->filial}-{$x->variacao}")->all();
        $noEndereco = ! $this->regras->ligada($empresa, self::ENDERECOS) ? [] : $somar(DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')
            ->where('q.business_id', $empresa)->where('e.situacao', '<>', 'disponivel'), 'e.location_id', 'q.variation_id', 'q.quantidade', "CASE WHEN e.situacao = 'bloqueado' THEN q.quantidade ELSE 0 END");
        $todoFora = $this->regras->ligada($empresa, self::FORA);
        $fora = ! $todoFora && ! $this->regras->ligada($empresa, self::COM_TECNICO) ? [] : $somar(DB::table('estoque_com_terceiros')->when(! $todoFora, fn ($q) => $q->where('tecnico', 1))
            ->where('business_id', $empresa)->whereColumn('quantidade', '>', 'voltou'), 'location_id', 'variation_id', 'quantidade - voltou');
        $desde = $this->regras->valor($empresa, self::CONFERIR);
        $semConferir = ! is_int($desde) ? [] : $somar(DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->leftJoin('compras_inspecoes as i', 'i.purchase_line_id', '=', 'l.id')
            ->where('t.business_id', $empresa)->where('t.type', 'purchase')->where('t.status', 'received')->whereRaw("DATE_FORMAT(t.transaction_date, '%Y%m%d') >= ?", [$desde])
            ->whereNull('i.id'), 't.location_id', 'l.variation_id', 'GREATEST(l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used, 0)');

        $presas = [];
        foreach (array_keys($noEndereco + $semConferir + $fora) as $k) {
            [$e, $s, $f] = [(float) ($noEndereco[$k]->q ?? 0), (float) ($semConferir[$k]->q ?? 0), (float) ($fora[$k]->q ?? 0)];
            if ($e + $s + $f > 0) {
                $presas[$k] = ['variacao' => (int) explode('-', $k)[1], 'total' => max($e, $s) + $f, 'bloqueada' => (float) ($noEndereco[$k]->b ?? 0), 'motivos' => array_keys(array_filter(['o que está bloqueado ou em inspeção' => $e > 0, 'o que ainda não foi conferido' => $s > 0, 'o que está com terceiro' => $f > 0]))];
            }
        }

        return $presas;
    }

    private function saldo(int $filial, int $variacao): float
    {
        return (float) DB::table('variation_location_details')->where('location_id', $filial)->where('variation_id', $variacao)->sum('qty_available');
    }
}

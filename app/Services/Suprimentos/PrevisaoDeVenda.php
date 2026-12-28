<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quanto cada produto deve sair nas próximas semanas, só com o histórico da empresa (sem IA paga).
 *
 * Para cada produto, cinco contas simples são testadas contra as últimas 8 semanas, cada semana prevista só com o que havia
 * antes dela. Fica a que errou menos, e o acerto mostrado é o dela: 100% menos o erro sobre o que saiu de verdade. Saída é
 * venda e consumo na fabricação, sem a devolução. Produto com menos de 12 semanas de vida não tem previsão.
 */
final class PrevisaoDeVenda
{
    private const SEMANAS = 26;

    private const TESTE = 8;

    /** @var array<string, Collection<string, \stdClass>> a mesma tela pede a previsão mais de uma vez */
    private array $prontas = [];

    /**
     * @param  list<int>|null  $filiais
     * @param  list<int>|null  $variacoes  nulo = todas
     * @return Collection<string, \stdClass> "filial-variação" => location_id, variation_id, semana (por semana), dias30, acerto (0 a 100, ou nulo), conta
     */
    public function calcular(int $empresa, ?array $filiais, ?Carbon $hoje = null, ?array $variacoes = null): Collection
    {
        return $this->prontas[serialize([$empresa, $filiais, $hoje?->toDateString(), $variacoes])] ??= $this->contar($empresa, $filiais, $hoje, $variacoes);
    }

    private function contar(int $empresa, ?array $filiais, ?Carbon $hoje, ?array $variacoes): Collection
    {
        // A semana de hoje está pela metade: a história termina no domingo passado.
        $fim = ($hoje ?? Carbon::today())->copy()->startOfWeek();
        $inicio = $fim->copy()->subWeeks(self::SEMANAS);
        $saidas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $empresa)->where('p.enable_stock', 1)->whereIn('t.type', ['sell', 'production_sell'])->where('t.status', 'final')
            ->where('t.transaction_date', '>=', $inicio)->where('t.transaction_date', '<', $fim)->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))
            ->when($variacoes !== null, fn ($q) => $q->whereIn('l.variation_id', $variacoes))
            ->groupBy('t.location_id', 'l.variation_id', 'semana')
            ->orderBy('semana')
            ->selectRaw('t.location_id, l.variation_id, FLOOR(DATEDIFF(t.transaction_date, ?) / 7) as semana, SUM(l.quantity - l.quantity_returned) as q', [$inicio->toDateString()]);

        // Linha a linha, sem guardar tudo: com 50 mil produtos são centenas de milhares de semanas. Antes da primeira venda o
        // produto não existia, e a história dele começa ali: zero antes disso não é falta de procura.
        $historias = [];
        foreach ($saidas->cursor() as $x) {
            $k = "{$x->location_id}-{$x->variation_id}";
            $historias[$k] ??= array_fill(0, self::SEMANAS - (int) $x->semana, 0.0);
            $historias[$k][count($historias[$k]) - self::SEMANAS + (int) $x->semana] = max(0.0, (float) $x->q);
        }
        $previsao = collect();
        foreach ($historias as $k => $h) {
            if (count($h) >= 12) {
                [$filial, $variacao] = array_map('intval', explode('-', $k));
                $previsao[$k] = (object) (['location_id' => $filial, 'variation_id' => $variacao] + self::prever($h));
            }
        }

        return $previsao;
    }

    /**
     * @param  list<float>  $h  por semana, da mais velha para a mais nova
     * @return array{semana: float, dias30: float, acerto: ?float, conta: string}
     */
    public static function prever(array $h): array
    {
        $melhor = null;
        $real = array_sum(array_slice($h, -self::TESTE));
        foreach (self::contas() as $nome => $conta) {
            $erro = 0.0;
            for ($i = count($h) - self::TESTE; $i < count($h); $i++) {
                $erro += abs($h[$i] - $conta(array_slice($h, 0, $i)));
            }
            if ($melhor === null || $erro < $melhor[1] - 1e-9) {
                $melhor = [$nome, $erro, $conta($h)];
            }
        }

        return ['semana' => round($melhor[2], 4), 'dias30' => round($melhor[2] / 7 * 30, 4), 'acerto' => $real > 0 ? round(max(0, 1 - $melhor[1] / $real) * 100, 1) : null, 'conta' => $melhor[0]];
    }

    /** @return array<string, callable(list<float>): float> */
    private static function contas(): array
    {
        $media = fn (int $n) => fn (array $h): float => array_sum(array_slice($h, -$n)) / min($n, count($h));

        return [
            'média de 4 semanas' => $media(4), 'média de 8 semanas' => $media(8), 'média de 13 semanas' => $media(13),
            // As semanas novas pesam mais (alisamento de 0,3).
            'média que segue o ritmo' => fn (array $h): float => array_reduce(array_slice($h, 1), fn ($s, $x) => 0.3 * $x + 0.7 * $s, $h[0]),
            'tendência de 13 semanas' => function (array $h): float {
                $y = array_slice($h, -13);
                $n = count($y);
                $mx = ($n - 1) / 2;
                $my = array_sum($y) / $n;
                $cima = $baixo = 0.0;
                foreach ($y as $x => $v) {
                    $cima += ($x - $mx) * ($v - $my);
                    $baixo += ($x - $mx) ** 2;
                }

                return max(0.0, $my + ($baixo > 0 ? $cima / $baixo : 0) * ($n - $mx));
            },
        ];
    }
}

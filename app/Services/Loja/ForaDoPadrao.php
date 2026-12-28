<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Desconto, cancelamento e devolução fora do padrão, por vendedora e por loja (caso M31, chave `fora_do_padrao`,
 * UC-VLOJ-430 a 432).
 *
 * As três medidas do período escolhido:
 *  - desconto: o que a vendedora tirou do preço ÷ o preço cheio. Leve e pague, cupom e promoção são da loja, não dela: ficam fora;
 *  - cancelamento: vendas canceladas ou excluídas ÷ (vendas + canceladas + excluídas);
 *  - devolução: o que voltou no período ÷ o que ela vendeu no período.
 *
 * Alerta: a medida é pelo menos N vezes a do resto da rede no mesmo período, OU N vezes a dela no período anterior do
 * mesmo tamanho; e teve ao menos 3 casos e passa de 2%. O mínimo existe para uma venda só não virar suspeita.
 *
 * É pista para conversar, não prova. Só lê. Tier 0: empresa e lojas sempre recebidas.
 *
 * @phpstan-type Medida array{vendas: int, bruto: float, liquido: float, desconto: float, com_desconto: int, canceladas: int, devolvido: float, devolucoes: int}
 */
final class ForaDoPadrao
{
    public const CHAVE = 'fora_do_padrao';

    public const TIPOS = ['desconto' => 'Desconto', 'cancelamento' => 'Cancelamento', 'devolucao' => 'Devolução'];

    private const MINIMO_CASOS = 3;

    private const MINIMO_PCT = 2.0;

    private const VAZIO = ['vendas' => 0, 'bruto' => 0.0, 'liquido' => 0.0, 'desconto' => 0.0, 'com_desconto' => 0, 'canceladas' => 0, 'devolvido' => 0.0, 'devolucoes' => 0];

    /**
     * @param  array<int, string>  $lojas  id => nome, as da pessoa
     * @return array{vendedoras: list<array<string, mixed>>, lojas: list<array<string, mixed>>, anterior: array{de: string, ate: string}}
     */
    public function analisar(int $biz, array $lojas, Carbon $de, Carbon $ate, float $vezes): array
    {
        $dias = (int) $de->diffInDays($ate) + 1;
        $antesDe = $de->copy()->subDays($dias);
        $antesAte = $de->copy()->subDay();
        $agora = $this->medir($biz, array_keys($lojas), $de, $ate);
        $antes = $this->medir($biz, array_keys($lojas), $antesDe, $antesAte);
        $nomes = DB::table('users')->where('business_id', $biz)->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->pluck('nome', 'id')->all();

        return ['vendedoras' => $this->comparar($agora, $antes, 'quem', $nomes, $vezes), 'lojas' => $this->comparar($agora, $antes, 'loja', $lojas, $vezes),
            'anterior' => ['de' => $antesDe->toDateString(), 'ate' => $antesAte->toDateString()]];
    }

    /**
     * As vendas por trás do número.
     *
     * @param  list<int>  $lojas
     * @return list<array{id: ?int, numero: string, data: string, loja: string, valor: float, detalhe: string}>
     */
    public function vendas(int $biz, array $lojas, Carbon $de, Carbon $ate, string $tipo, ?int $quem, ?int $loja): array
    {
        $lojas = $loja === null ? $lojas : array_values(array_intersect($lojas, [$loja]));
        $periodo = [$de->copy()->startOfDay(), $ate->copy()->endOfDay()];
        $dela = fn (Builder $q, string $t = 't') => $q->when($quem !== null, fn ($w) => $w->whereRaw("COALESCE({$t}.commission_agent, {$t}.created_by) = ?", [$quem]));
        $linha = fn (object $r, float $valor, string $detalhe) => ['id' => isset($r->id) ? (int) $r->id : null, 'numero' => (string) $r->numero, 'data' => substr((string) $r->data, 0, 10),
            'loja' => (string) ($r->loja ?? ''), 'valor' => round($valor, 2), 'detalhe' => $detalhe];

        if ($tipo === 'desconto') {
            return $dela($this->comDesconto($biz, $lojas, $periodo))->join('business_locations as l', 'l.id', '=', 't.location_id')->havingRaw('desconto > 0.005')
                ->orderByDesc('desconto')->limit(200)->addSelect(['t.id', 't.invoice_no as numero', 't.transaction_date as data', 'l.name as loja', 't.final_total as total'])->get()
                ->map(fn (object $r) => $linha($r, (float) $r->desconto, sprintf('%s%% de %s', self::pct((float) $r->desconto, (float) $r->bruto), self::brl((float) $r->bruto))))->all();
        }
        if ($tipo === 'devolucao') {
            return $dela($this->devolucoes($biz, $lojas, $periodo))->join('business_locations as l', 'l.id', '=', 't.location_id')->orderByDesc('d.final_total')->limit(200)
                ->get(['t.id', 't.invoice_no as numero', 'd.transaction_date as data', 'l.name as loja', 'd.final_total as valor', 't.transaction_date as vendida'])
                ->map(fn (object $r) => $linha($r, (float) $r->valor, 'Vendida em '.Carbon::parse($r->vendida)->format('d/m/Y')))->all();
        }
        $canceladas = $dela($this->canceladas($biz, $lojas, $periodo))->join('business_locations as l', 'l.id', '=', 't.location_id')->orderByDesc('t.final_total')->limit(200)
            ->get(['t.id', 't.invoice_no as numero', 't.cancelled_at as data', 'l.name as loja', 't.final_total as valor'])->map(fn (object $r) => $linha($r, (float) $r->valor, 'Cancelada'));

        // A excluída não existe mais: resta o registro de quem excluiu, sem a loja. Só de quem vendeu nas lojas de quem olha.
        $daqui = $loja === null && $quem !== null && DB::table('transactions')->where('business_id', $biz)->where('type', 'sell')->whereIn('location_id', $lojas)
            ->whereRaw('COALESCE(commission_agent, created_by) = ?', [$quem])->whereBetween('transaction_date', $periodo)->exists();

        return $canceladas->concat(! $daqui ? [] : $this->excluidas($biz, $periodo)->where('quem', $quem)
            ->map(fn (array $x) => ['id' => null, 'numero' => $x['numero'], 'data' => $x['data'], 'loja' => '', 'valor' => 0.0, 'detalhe' => 'Excluída']))->values()->all();
    }

    /**
     * @param  list<int>  $lojas
     * @return list<non-empty-array<string, int|float>> uma linha por vendedora e loja: `quem`, `loja` e os campos de Medida
     */
    private function medir(int $biz, array $lojas, Carbon $de, Carbon $ate): array
    {
        $periodo = [$de->copy()->startOfDay(), $ate->copy()->endOfDay()];
        $m = [];
        $por = function (object|array $r, array $soma) use (&$m): void {
            $r = (object) $r;
            $chave = (int) $r->quem.':'.(int) ($r->loja ?? 0);
            $m[$chave] ??= ['quem' => (int) $r->quem, 'loja' => (int) ($r->loja ?? 0)] + self::VAZIO;
            foreach ($soma as $campo => $valor) {
                $m[$chave][$campo] += $valor;
            }
        };
        $vendas = $this->comDesconto($biz, $lojas, $periodo)->addSelect(['t.id', 't.location_id as loja', 't.final_total as total', DB::raw('COALESCE(t.commission_agent, t.created_by) as quem')]);
        foreach (DB::query()->fromSub($vendas, 'v')->groupBy('v.quem', 'v.loja')
            ->selectRaw('v.quem, v.loja, COUNT(*) as vendas, SUM(v.bruto) as bruto, SUM(v.total) as liquido, SUM(GREATEST(v.desconto, 0)) as desconto, SUM(v.desconto > 0.005) as com_desconto')->get() as $r) {
            $por($r, ['vendas' => (int) $r->vendas, 'bruto' => (float) $r->bruto, 'liquido' => (float) $r->liquido, 'desconto' => (float) $r->desconto, 'com_desconto' => (int) $r->com_desconto]);
        }
        foreach ($this->canceladas($biz, $lojas, $periodo)->groupByRaw('COALESCE(t.commission_agent, t.created_by), t.location_id')
            ->selectRaw('COALESCE(t.commission_agent, t.created_by) as quem, t.location_id as loja, COUNT(*) as n')->get() as $r) {
            $por($r, ['canceladas' => (int) $r->n]);
        }
        // Só de quem tem movimento nas lojas de quem olha: a excluída não diz de que loja era.
        $daqui = array_flip(array_column($m, 'quem'));
        foreach ($this->excluidas($biz, $periodo)->countBy('quem') as $quem => $n) {
            if (isset($daqui[$quem])) {
                $por(['quem' => $quem], ['canceladas' => $n]);
            }
        }
        foreach ($this->devolucoes($biz, $lojas, $periodo)->groupByRaw('COALESCE(t.commission_agent, t.created_by), t.location_id')
            ->selectRaw('COALESCE(t.commission_agent, t.created_by) as quem, t.location_id as loja, SUM(d.final_total) as v, COUNT(*) as n')->get() as $r) {
            $por($r, ['devolvido' => (float) $r->v, 'devolucoes' => (int) $r->n]);
        }

        return array_values($m);
    }

    /**
     * @param  list<array<string, mixed>>  $agora
     * @param  list<array<string, mixed>>  $antes
     * @param  array<int, string>  $nomes
     * @return list<array<string, mixed>> quem tem alerta primeiro
     */
    private function comparar(array $agora, array $antes, string $por, array $nomes, float $vezes): array
    {
        $juntar = function (array $linhas) use ($por): array {
            $soma = [];
            foreach ($linhas as $l) {
                $soma[$l[$por]] ??= self::VAZIO;
                foreach (self::VAZIO as $campo => $_) {
                    $soma[$l[$por]][$campo] += $l[$campo];
                }
            }

            return $soma;
        };
        $atual = $juntar($agora);
        $anterior = $juntar($antes);
        $total = self::VAZIO;
        foreach ($atual as $x) {
            foreach ($total as $campo => $_) {
                $total[$campo] += $x[$campo];
            }
        }

        $saida = [];
        foreach ($atual as $id => $x) {
            if ($id === 0) {
                continue; // venda excluída não diz a loja: entra só na conta da vendedora
            }
            $resto = array_combine(array_keys($total), array_map(fn ($t, $d) => $t - $d, $total, $x));
            $minhas = self::taxas($x);
            $outras = self::taxas($resto);
            $antesDela = self::taxas($anterior[$id] ?? self::VAZIO);
            $casos = ['desconto' => $x['com_desconto'], 'cancelamento' => $x['canceladas'], 'devolucao' => $x['devolucoes']];
            $medidas = [];
            foreach (self::TIPOS as $tipo => $_) {
                $vale = $minhas[$tipo] !== null && $casos[$tipo] >= self::MINIMO_CASOS && $minhas[$tipo] >= self::MINIMO_PCT;
                $contraRede = $vale && $outras[$tipo] !== null && $minhas[$tipo] >= $outras[$tipo] * $vezes;
                $contraAntes = $vale && $antesDela[$tipo] !== null && $minhas[$tipo] >= $antesDela[$tipo] * $vezes;
                $medidas[$tipo] = ['pct' => $minhas[$tipo], 'rede' => $outras[$tipo], 'antes' => $antesDela[$tipo], 'casos' => $casos[$tipo],
                    'alerta' => $contraRede ? 'rede' : ($contraAntes ? 'antes' : null)];
            }
            $saida[] = ['id' => $id, 'nome' => $nomes[$id] ?? 'Sem nome', 'vendas' => $x['vendas'], 'vendido' => round($x['liquido'], 2), 'medidas' => $medidas,
                'alertas' => count(array_filter(array_column($medidas, 'alerta')))];
        }
        usort($saida, fn ($a, $b) => [$b['alertas'], $b['vendido']] <=> [$a['alertas'], $a['vendido']]);

        return $saida;
    }

    /**
     * @param  Medida  $x
     * @return array<string, ?float> em %; nulo quando não há base para comparar
     */
    private static function taxas(array $x): array
    {
        $pct = fn (float $parte, float $todo) => $todo > 0.005 ? round($parte / $todo * 100, 1) : null;

        return ['desconto' => $pct($x['desconto'], $x['bruto']), 'cancelamento' => $pct((float) $x['canceladas'], (float) ($x['vendas'] + $x['canceladas'])),
            'devolucao' => $pct($x['devolvido'], $x['liquido'])];
    }

    /**
     * Vendas finais com `bruto` (preço cheio) e `desconto` (o que a vendedora tirou, sem o que é campanha da loja).
     *
     * @param  list<int>  $lojas
     * @param  array{0: Carbon, 1: Carbon}  $periodo
     */
    private function comDesconto(int $biz, array $lojas, array $periodo): Builder
    {
        // UC-VLOJ-741: a linha cujo desconto é o da promoção cadastrada (a mesma prova do PromocaoNoCaixa::descontoEhDaPromocao)
        // sai pelo preço da loja. Promoção já apagada: vale a marca que a venda guardou.
        $daPromocao = 'x.discount_id IS NOT NULL AND (d.id IS NULL OR (x.line_discount_type = d.discount_type AND ABS(x.line_discount_amount - d.discount_amount) < 0.005))';
        $linhas = DB::table('transaction_sell_lines as x')->join('transactions as xt', 'xt.id', '=', 'x.transaction_id')->leftJoin('discounts as d', 'd.id', '=', 'x.discount_id')
            ->where('xt.business_id', $biz)->whereIn('xt.location_id', $lojas)->whereBetween('xt.transaction_date', $periodo)->whereNull('x.parent_sell_line_id')->groupBy('x.transaction_id')
            ->selectRaw("x.transaction_id, SUM(x.quantity * x.unit_price_before_discount) as cheio, SUM(x.quantity * x.unit_price) as cobrado,
                SUM(IF({$daPromocao}, x.quantity * GREATEST(x.unit_price_before_discount - x.unit_price, 0), 0)) as promocao");
        $cupom = '(SELECT COALESCE(SUM(c.desconto), 0) FROM sell_coupon_usos c WHERE c.transaction_id = t.id)';
        $leve = '(SELECT COALESCE(SUM(p.desconto + COALESCE(p.promocao, 0)), 0) FROM leve_pague_vendas p WHERE p.transaction_id = t.id)';

        return DB::table('transactions as t')->joinSub($linhas, 'i', 'i.transaction_id', '=', 't.id')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereNull('t.sub_type')->whereIn('t.location_id', $lojas)->whereBetween('t.transaction_date', $periodo)
            ->selectRaw("GREATEST(i.cheio, i.cobrado) as bruto, GREATEST(i.cheio - i.cobrado, 0) + IF(t.discount_type = 'percentage', t.total_before_tax * t.discount_amount / 100, COALESCE(t.discount_amount, 0)) - i.promocao - {$cupom} - {$leve} as desconto");
    }

    /** @param  array{0: Carbon, 1: Carbon}  $periodo */
    private function canceladas(int $biz, array $lojas, array $periodo): Builder
    {
        return DB::table('transactions as t')->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'cancelled')->whereIn('t.location_id', $lojas)
            ->whereBetween('t.cancelled_at', $periodo);
    }

    /** @param  array{0: Carbon, 1: Carbon}  $periodo */
    private function devolucoes(int $biz, array $lojas, array $periodo): Builder
    {
        return DB::table('transactions as d')->join('transactions as t', 't.id', '=', 'd.return_parent_id')->where('d.business_id', $biz)->where('t.business_id', $biz)
            ->where('d.type', 'sell_return')->where('d.status', 'final')->where('d.final_total', '>', 0)->whereIn('t.location_id', $lojas)->whereBetween('d.transaction_date', $periodo);
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $periodo
     * @return Collection<int, array{quem: int, numero: string, data: string}>
     */
    private function excluidas(int $biz, array $periodo): Collection
    {
        return collect(DB::table('activity_log')->where('business_id', $biz)->where('subject_type', Transaction::class)->where('description', 'sell_deleted')->whereNotNull('causer_id')
            ->whereBetween('created_at', $periodo)->orderByDesc('id')->limit(1000)->get(['causer_id', 'properties', 'created_at'])
            ->map(fn (object $a) => ['quem' => (int) $a->causer_id, 'numero' => (string) (json_decode((string) $a->properties, true)['invoice_no'] ?? ''), 'data' => substr((string) $a->created_at, 0, 10)])->all());
    }

    private static function pct(float $parte, float $todo): string
    {
        return $todo > 0 ? number_format($parte / $todo * 100, 1, ',', '.') : '0';
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}

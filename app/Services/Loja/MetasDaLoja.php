<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Meta do mês por vendedora e por loja (casos P68, M27 e M29, chave `metas_da_loja`, UC-VLOJ-227 a 230).
 *
 * De quem é a venda: da vendedora escolhida nela (`commission_agent`), a mesma regra da comissão e da folha. Venda sem
 * vendedora aparece numa linha própria, para a soma das linhas bater com o total da loja.
 *
 * Vendido = total das vendas finalizadas do mês − devoluções lançadas no mês, na vendedora e na loja da venda. A devolução
 * pesa no mês em que voltou: comissão de mês fechado não muda. A opção "sem imposto" da empresa vale aqui também.
 *
 * Meta da vendedora: o começo da faixa de comissão mais alta dela (o ponto em que ela chega ao maior percentual).
 * Comissão: percentual da faixa em que o vendido caiu × vendido. Acima do fim da última faixa vale o percentual da última
 * (antes era zero: quem mais vendia não recebia). Com a chave ligada a folha usa esta mesma conta.
 *
 * Ticket médio e peças por atendimento são das vendas do mês, sem descontar devolução: contam o que saiu em cada venda.
 *
 * Só lê (menos a meta da loja). Tier 0: empresa sempre explícita.
 */
final class MetasDaLoja
{
    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'metas_da_loja');
    }

    /**
     * O painel do mês.
     *
     * @param  array<int, string>  $lojas  as que a pessoa pode ver
     * @param  int|null  $soDe  nulo = todas as vendedoras; senão, só a dela (e nenhuma loja)
     * @return array{mes: string, dias_restantes: int, total: array<string, mixed>, vendedoras: list<array<string, mixed>>, lojas: list<array<string, mixed>>}
     */
    public function doMes(int $businessId, string $mes, array $lojas, ?int $soDe = null, bool $semImposto = false): array
    {
        $de = Carbon::createFromFormat('!Y-m', $mes)->startOfMonth();
        $hoje = Carbon::today();
        $ate = $de->copy()->endOfMonth();
        // Hoje conta: ainda dá para vender hoje. Mês passado não tem dia restante.
        $restam = $hoje->gt($ate) ? 0 : ($hoje->lt($de) ? $de->daysInMonth : (int) $hoje->diffInDays($ate->copy()->startOfDay()) + 1);
        $linhas = $this->vendido($businessId, $de, $ate, array_keys($lojas), $soDe, $semImposto);

        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $linhas->pluck('vendedora')->filter()->push($soDe)->filter()->unique())
            ->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->pluck('nome', 'id');
        $vendedoras = [];
        foreach ($linhas->groupBy('vendedora') as $id => $dela) {
            $vendedoras[(int) $id] = $this->somar($dela);
        }
        if ($soDe !== null) {
            $vendedoras += [$soDe => $this->somar(collect())];
        } else {
            // Quem tem meta e ainda não vendeu também aparece, com zero.
            foreach ($this->comFaixa($businessId) as $id => $nome) {
                $vendedoras += [$id => $this->somar(collect())];
                $nomes[$id] ??= $nome;
            }
        }
        $faixas = $this->faixas(array_keys($vendedoras));
        $saida = [];
        foreach ($vendedoras as $id => $v) {
            $dela = $faixas[$id] ?? [];
            $saida[] = ['id' => $id ?: null, 'nome' => $id ? (string) ($nomes[$id] ?? 'Vendedora') : 'Vendas sem vendedora'] + $v
                + $this->contraMeta($v['vendido'], self::metaDasFaixas($dela), $restam) + ['comissao' => self::comissao($dela, $v['vendido']), 'proxima' => self::proxima($dela, $v['vendido'])];
        }
        usort($saida, fn (array $a, array $b) => [$a['id'] === null, -$a['vendido']] <=> [$b['id'] === null, -$b['vendido']]);

        $metas = DB::table('loja_metas')->where('business_id', $businessId)->where('mes', $mes)->pluck('valor', 'location_id');
        $porLoja = [];
        foreach ($soDe === null ? $lojas : [] as $id => $nome) {
            $v = $this->somar($linhas->where('loja', $id));
            $porLoja[] = ['id' => $id, 'nome' => $nome] + $v + $this->contraMeta($v['vendido'], isset($metas[$id]) ? round((float) $metas[$id], 2) : null, $restam);
        }
        $total = $this->somar($linhas);
        // UC-VLOJ-740: a meta é a soma das lojas que têm meta, e contra ela conta só o que essas lojas venderam.
        $comMeta = array_filter($porLoja, fn (array $l) => $l['meta'] !== null);
        $metaGeral = array_sum(array_column($comMeta, 'meta')) ?: null;

        return ['mes' => $mes, 'dias_restantes' => $restam, 'total' => $total + $this->contraMeta(round(array_sum(array_column($comMeta, 'vendido')), 2), $metaGeral, $restam), 'vendedoras' => $saida, 'lojas' => $porLoja];
    }

    /** Vendido líquido de uma vendedora no período, em todas as lojas: a base da comissão pela faixa na folha. */
    public function vendidoPor(int $businessId, int $userId, Carbon $de, Carbon $ate, bool $semImposto): float
    {
        return $this->somar($this->vendido($businessId, $de->copy()->startOfDay(), $ate->copy()->endOfDay(), null, $userId, $semImposto))['vendido'];
    }

    /** @return array{pct: float, valor: float} */
    public function comissaoPor(int $userId, float $vendido): array
    {
        return self::comissao($this->faixas([$userId])[$userId] ?? [], $vendido);
    }

    public function salvarMeta(int $businessId, int $locationId, string $mes, float $valor, int $userId): void
    {
        $chave = ['business_id' => $businessId, 'location_id' => $locationId, 'mes' => $mes];
        if ($valor <= 0) {
            DB::table('loja_metas')->where($chave)->delete();

            return;
        }
        DB::table('loja_metas')->upsert([$chave + ['valor' => round($valor, 2), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'location_id', 'mes'], ['valor', 'updated_at']);
    }

    /**
     * Uma linha por vendedora e loja: vendas e, à parte, devoluções.
     *
     * @param  list<int>|null  $lojas  nulo = todas
     * @return Collection<int, array{vendedora: int, loja: int, vendas: float, bruto: float, devolvido: float, pecas: float}>
     */
    private function vendido(int $businessId, Carbon $de, Carbon $ate, ?array $lojas, ?int $soDe, bool $semImposto): Collection
    {
        $periodo = [$de->toDateTimeString(), $ate->toDateTimeString()];
        $filtrar = fn ($q) => $q->when($lojas !== null, fn ($w) => $w->whereIn('t.location_id', $lojas));
        $valor = $semImposto
            ? 't.total_before_tax - t.shipping_charges - (SELECT COALESCE(SUM(i.item_tax * i.quantity), 0) FROM transaction_sell_lines i WHERE i.transaction_id = t.id)'
            : 't.final_total';
        // A peça do kit e o adicional vêm dentro da linha de cima: contar os dois inflaria as peças por atendimento.
        $pecas = '(SELECT COALESCE(SUM(l.quantity), 0) FROM transaction_sell_lines l WHERE l.transaction_id = t.id AND l.parent_sell_line_id IS NULL)';
        $vendas = $filtrar(DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereBetween('t.transaction_date', $periodo));
        // UC-VLOJ-425: na venda dividida, cada vendedora leva a sua parte (do valor, das peças e da própria venda).
        $d = VendaDividida::juntar($vendas, $businessId);
        $quem = "COALESCE({$d['vendedora']}, 0)";
        $vendas = $vendas->when($soDe !== null, fn ($w) => $w->whereRaw("{$quem} = ?", [$soDe]))->groupByRaw("{$quem}, t.location_id")
            ->selectRaw("{$quem} as vendedora, t.location_id as loja, SUM({$d['peso']}) as vendas, SUM(({$valor}) * {$d['peso']}) as bruto, SUM({$pecas} * {$d['peso']}) as pecas")->get();
        $devolvido = $filtrar(DB::table('transactions as d')->join('transactions as t', 't.id', '=', 'd.return_parent_id')
            ->where('d.business_id', $businessId)->where('t.business_id', $businessId)->where('d.type', 'sell_return')->where('d.status', 'final')
            ->whereBetween('d.transaction_date', $periodo));
        VendaDividida::juntar($devolvido, $businessId);
        $devolvido = $devolvido->when($soDe !== null, fn ($w) => $w->whereRaw("{$quem} = ?", [$soDe]))->groupByRaw("{$quem}, t.location_id")
            ->selectRaw("{$quem} as vendedora, t.location_id as loja, SUM(".($semImposto ? 'd.total_before_tax' : 'd.final_total')." * {$d['peso']}) as devolvido")->get();

        return collect($vendas->map(fn (object $v) => ['vendedora' => (int) $v->vendedora, 'loja' => (int) $v->loja, 'vendas' => (float) $v->vendas,
            'bruto' => (float) $v->bruto, 'devolvido' => 0.0, 'pecas' => (float) $v->pecas])->all())
            ->concat($devolvido->map(fn (object $d) => ['vendedora' => (int) $d->vendedora, 'loja' => (int) $d->loja, 'vendas' => 0.0, 'bruto' => 0.0,
                'devolvido' => (float) $d->devolvido, 'pecas' => 0.0])->all());
    }

    /**
     * @param  Collection<int, array{vendedora: int, loja: int, vendas: float, bruto: float, devolvido: float, pecas: float}>  $linhas
     * @return array{vendas: int|float, bruto: float, devolvido: float, vendido: float, ticket: ?float, pecas_por_venda: ?float}
     */
    private function somar(Collection $linhas): array
    {
        $vendas = round((float) $linhas->sum('vendas'), 2);
        // Meia venda só existe em venda dividida; sem divisão segue um número inteiro.
        $vendas = $vendas === floor($vendas) ? (int) $vendas : $vendas;
        $bruto = round((float) $linhas->sum('bruto'), 2);
        $devolvido = round((float) $linhas->sum('devolvido'), 2);

        return ['vendas' => $vendas, 'bruto' => $bruto, 'devolvido' => $devolvido, 'vendido' => round($bruto - $devolvido, 2),
            'ticket' => $vendas > 0 ? round($bruto / $vendas, 2) : null, 'pecas_por_venda' => $vendas > 0 ? round((float) $linhas->sum('pecas') / $vendas, 2) : null];
    }

    /** @return array{meta: ?float, pct: ?float, falta: ?float, por_dia: ?float} */
    private function contraMeta(float $vendido, ?float $meta, int $restam): array
    {
        if ($meta === null || $meta <= 0) {
            return ['meta' => null, 'pct' => null, 'falta' => null, 'por_dia' => null];
        }
        $falta = round(max(0.0, $meta - $vendido), 2);

        return ['meta' => $meta, 'pct' => round($vendido / $meta * 100, 1), 'falta' => $falta, 'por_dia' => $falta > 0 && $restam > 0 ? round($falta / $restam, 2) : null];
    }

    /** @return array<int, string> vendedoras ativas da empresa com faixa cadastrada */
    private function comFaixa(int $businessId): array
    {
        if (! Schema::hasTable('essentials_user_sales_targets')) {
            return [];
        }

        return DB::table('users as u')->where('u.business_id', $businessId)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('essentials_user_sales_targets as f')->whereColumn('f.user_id', 'u.id'))
            ->selectRaw("u.id, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as nome")->pluck('nome', 'id')->all();
    }

    /**
     * @param  array<array-key, int>  $usuarios  já da empresa
     * @return array<int, list<array{de: float, ate: float, pct: float}>>
     */
    private function faixas(array $usuarios): array
    {
        if (! Schema::hasTable('essentials_user_sales_targets')) {
            return [];
        }
        $saida = [];
        foreach (DB::table('essentials_user_sales_targets')->whereIn('user_id', $usuarios)->orderBy('target_start')->get() as $f) {
            $saida[(int) $f->user_id][] = ['de' => round((float) $f->target_start, 2), 'ate' => round((float) $f->target_end, 2), 'pct' => (float) $f->commission_percent];
        }

        return $saida;
    }

    /** @param list<array{de: float, ate: float, pct: float}> $faixas */
    private static function metaDasFaixas(array $faixas): ?float
    {
        $ultima = end($faixas);

        // Uma faixa só, a partir de zero: a meta é o fim dela.
        return $ultima === false ? null : ($ultima['de'] > 0 ? $ultima['de'] : ($ultima['ate'] > 0 ? $ultima['ate'] : null));
    }

    /**
     * @param  list<array{de: float, ate: float, pct: float}>  $faixas
     * @return array{pct: float, valor: float}
     */
    private static function comissao(array $faixas, float $vendido): array
    {
        $pct = 0.0;
        foreach ($faixas as $f) {
            if ($vendido >= $f['de']) {
                // Entre duas faixas (1.000,00 e 1.000,01) ou acima da última: vale a de baixo.
                $pct = $f['pct'];
            }
        }

        return ['pct' => $pct, 'valor' => $vendido > 0 ? round($vendido * $pct / 100, 2) : 0.0];
    }

    /**
     * @param  list<array{de: float, ate: float, pct: float}>  $faixas
     * @return array{pct: float, falta: float}|null o próximo percentual e quanto falta para ele
     */
    private static function proxima(array $faixas, float $vendido): ?array
    {
        foreach ($faixas as $f) {
            if ($vendido < $f['de']) {
                return ['pct' => $f['pct'], 'falta' => round($f['de'] - $vendido, 2)];
            }
        }

        return null;
    }
}

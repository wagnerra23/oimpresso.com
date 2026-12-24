<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Http\Controllers\Api\App\RelatoriosController;
use App\Services\Sells\RegrasDeComissao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lucro por cliente: receita (venda sem devolução e sem desconto, mais mensalidade) menos o custo do
 * que foi vendido, as horas de trabalho e os custos diretos do cliente.
 *
 * O lucro da venda é o mesmo de `RelatoriosController::lucroPorVenda` (que bate com o Lucro/Prejuízo),
 * menos o desconto geral da venda. A hora vale o custo da pessoa em `CustoDaPessoa`; quem não tem
 * salário cadastrado conta minutos sem valor, e a tela avisa.
 *
 * Dois limites de quem olha, sempre ditos na tela:
 * - sem ver a folha, a hora aparece em minutos e não entra no lucro: pelo custo dela se chega ao salário;
 * - quem vê só algumas lojas recebe só as vendas delas; mensalidade, horas e custo direto não têm loja.
 *
 * Mensalidade (`rb_invoices`) entra pelo vencimento, fora as canceladas e devolvidas. Não tem custo de
 * mercadoria, por isso o custo direto (servidor, mensagem, taxa) é o que mostra a margem dela.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class LucroPorCliente
{
    public function __construct(private readonly CustoDaPessoa $custo, private readonly RelatoriosController $vendas)
    {
    }

    /**
     * @param list<int>|null $lojas null = todas
     * @return array{clientes:list<array<string,mixed>>, receita:float, lucro:float, maiores:array{quantos:int, pct:float}, oitenta_pct:int, minutos_sem_custo:int, custo_das_horas:bool, so_vendas:bool}
     */
    public function noPeriodo(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?int $soCliente = null, ?array $lojas = null, bool $custoDasHoras = true): array
    {
        $vendas = $this->vendasPor($biz, $de, $ate, 't.contact_id', $soCliente, $lojas)->keyBy('chave');
        $mensal = $lojas === null ? $this->mensalidades($biz, $de, $ate, $soCliente) : collect();
        [$horas, $semCusto] = $lojas === null ? $this->horas($biz, $de, $ate, $soCliente, $custoDasHoras) : [collect(), 0];
        $diretos = $lojas === null ? $this->custosDiretos($biz, $de, $ate, $soCliente) : collect();

        $ids = $vendas->keys()->merge($mensal->keys())->merge($horas->keys())->merge($diretos->keys())->filter()->unique();
        $nomes = DB::table('contacts')->where('business_id', $biz)->whereIn('id', $ids)->get(['id', 'name', 'supplier_business_name'])->keyBy('id');

        $clientes = $ids->filter(fn ($id) => $nomes->has($id))->map(function ($id) use ($vendas, $mensal, $horas, $diretos, $nomes) {
            $v = $vendas->get($id);
            $receita = round((float) ($v->receita ?? 0) + (float) ($mensal[$id] ?? 0), 2);
            $custoVendido = round((float) ($v->receita ?? 0) - (float) ($v->lucro ?? 0), 2);
            $h = $horas->get($id, ['minutos' => 0, 'valor' => 0.0]);
            $direto = round((float) ($diretos[$id] ?? 0), 2);
            $lucro = round($receita - $custoVendido - $h['valor'] - $direto, 2);

            return [
                'id' => (int) $id, 'nome' => (string) ($nomes[$id]->supplier_business_name ?: $nomes[$id]->name),
                'receita' => $receita, 'mensalidade' => round((float) ($mensal[$id] ?? 0), 2), 'custo_vendido' => $custoVendido,
                'minutos' => $h['minutos'], 'custo_horas' => $h['valor'], 'custos_diretos' => $direto,
                'lucro' => $lucro, 'margem_pct' => $receita > 0 ? round($lucro / $receita * 100, 1) : null, 'prejuizo' => $lucro < 0,
            ];
        })->sortBy([['lucro', 'desc'], ['nome', 'asc']])->values();

        $receita = round((float) $clientes->sum('receita'), 2);
        $lucroPositivo = (float) $clientes->where('lucro', '>', 0)->sum('lucro');
        $acumulado = 0.0;
        $oitenta = 0;
        $clientes = $clientes->map(function ($c) use ($receita, $lucroPositivo, &$acumulado, &$oitenta) {
            $antes = $acumulado;
            $acumulado += max(0, $c['lucro']);
            $noGrupo = $lucroPositivo > 0 && $c['lucro'] > 0 && $antes < $lucroPositivo * 0.8;
            $oitenta += $noGrupo ? 1 : 0;

            return $c + [
                'participacao_pct' => $receita > 0 ? round($c['receita'] / $receita * 100, 1) : 0.0,
                'acumulado_pct' => $lucroPositivo > 0 ? round($acumulado / $lucroPositivo * 100, 1) : 0.0,
                'nos_80' => $noGrupo,
            ];
        });
        $maiores = min(5, $clientes->count());

        return [
            'clientes' => $clientes->all(),
            'receita' => $receita,
            'lucro' => round((float) $clientes->sum('lucro'), 2),
            'maiores' => ['quantos' => $maiores, 'pct' => $receita > 0 ? round((float) $clientes->sortByDesc('receita')->take($maiores)->sum('receita') / $receita * 100, 1) : 0.0],
            'oitenta_pct' => $oitenta,
            'minutos_sem_custo' => $custoDasHoras ? $semCusto : 0,
            'custo_das_horas' => $custoDasHoras,
            'so_vendas' => $lojas !== null,
        ];
    }

    /**
     * Lucro de um cliente mês a mês, com o reajuste da mensalidade. O reajuste compara só os contratos
     * que têm cobrança nos dois meses: contrato novo aumenta a mensalidade, mas não é reajuste.
     *
     * @param list<int>|null $lojas
     */
    public function noTempo(int $biz, int $cliente, CarbonImmutable $ate, int $meses = 12, ?array $lojas = null, bool $custoDasHoras = true): array
    {
        $contratos = $lojas === null ? collect($this->contratosNoTempo($biz, $cliente, $ate, $meses, $custoDasHoras)) : collect();
        $serie = [];
        for ($i = $meses - 1; $i >= 0; $i--) {
            $m = $ate->startOfMonth()->subMonths($i);
            $c = $this->noPeriodo($biz, $m, $m->endOfMonth(), $cliente, $lojas, $custoDasHoras)['clientes'][0] ?? null;
            $reajustados = $contratos->map(fn ($k) => collect($k['meses'])->firstWhere('mes', $m->format('Y-m')))->filter(fn ($k) => $k !== null && $k['antes'] !== null);
            $antes = (float) $reajustados->sum('antes');
            $agora = (float) $reajustados->sum('valor');
            $serie[] = [
                'mes' => $m->format('Y-m'), 'receita' => $c['receita'] ?? 0.0, 'lucro' => $c['lucro'] ?? 0.0, 'mensalidade' => (float) ($c['mensalidade'] ?? 0),
                'reajuste_pct' => $antes > 0 && $agora !== $antes ? round(($agora / $antes - 1) * 100, 1) : null,
            ];
        }

        return $serie;
    }

    /**
     * Cada contrato do cliente mês a mês: cobrado, reajuste contra a cobrança anterior do mesmo
     * contrato, e lucro. As horas e os custos diretos do cliente são divididos entre os contratos na
     * proporção do que cada um cobrou no mês.
     *
     * @return list<array{id:int, nome:string, situacao:string, lucro:float, meses:list<array{mes:string, valor:float, antes:?float, reajuste_pct:?float, lucro:float}>}>
     */
    public function contratosNoTempo(int $biz, int $cliente, CarbonImmutable $ate, int $meses = 12, bool $custoDasHoras = true): array
    {
        $desde = $ate->startOfMonth()->subMonths($meses - 1);
        // Um mês antes do primeiro, para o reajuste do primeiro ter com o que comparar.
        $cobrado = DB::table('rb_invoices')->where('business_id', $biz)->whereNull('deleted_at')->whereNotIn('status', ['canceled', 'refunded'])
            ->where('contact_id', $cliente)->whereNotNull('subscription_id')->whereBetween('vencimento', [$desde->subYear()->toDateString(), $ate->endOfMonth()->toDateString()])
            ->selectRaw("subscription_id, DATE_FORMAT(vencimento, '%Y-%m') as mes, SUM(valor) as valor")->groupByRaw("subscription_id, DATE_FORMAT(vencimento, '%Y-%m')")->orderBy('mes')->get();
        $nomes = DB::table('rb_subscriptions as s')->leftJoin('rb_plans as p', fn ($j) => $j->on('p.id', '=', 's.plan_id')->where('p.business_id', $biz))
            ->where('s.business_id', $biz)->whereIn('s.id', $cobrado->pluck('subscription_id')->unique())->get(['s.id', 'p.name', 's.status'])->keyBy('id');
        $noMes = $cobrado->groupBy('mes')->map(fn ($c) => (float) $c->sum('valor'));
        $custo = [];
        foreach ($noMes->keys()->filter(fn ($m) => $m >= $desde->format('Y-m')) as $m) {
            $de = CarbonImmutable::parse("{$m}-01");
            $c = $this->noPeriodo($biz, $de, $de->endOfMonth(), $cliente, null, $custoDasHoras)['clientes'][0] ?? null;
            $custo[$m] = (float) ($c['custo_horas'] ?? 0) + (float) ($c['custos_diretos'] ?? 0);
        }

        return $cobrado->groupBy('subscription_id')->map(function (Collection $cs, $id) use ($nomes, $noMes, $custo, $desde) {
            $antes = null;
            $linhas = [];
            foreach ($cs as $c) {
                $valor = round((float) $c->valor, 2);
                if ($c->mes >= $desde->format('Y-m')) {
                    $linhas[] = ['mes' => $c->mes, 'valor' => $valor, 'antes' => $antes, 'reajuste_pct' => $antes && $valor !== $antes ? round(($valor / $antes - 1) * 100, 1) : null,
                        'lucro' => round($valor - ($noMes[$c->mes] > 0 ? $custo[$c->mes] * $valor / $noMes[$c->mes] : 0), 2)];
                }
                $antes = $valor;
            }

            return ['id' => (int) $id, 'nome' => $nomes[$id]->name ?? "Contrato {$id}", 'situacao' => (string) ($nomes[$id]->status ?? ''), 'lucro' => round((float) array_sum(array_column($linhas, 'lucro')), 2), 'meses' => $linhas];
        })->filter(fn ($k) => $k['meses'] !== [])->values()->all();
    }

    /**
     * Minutos por pessoa e cliente no período, das horas lançadas aqui e das do atendimento.
     *
     * @param list<int>|null $pessoas null = todas
     * @return list<array{user_id:int, pessoa:string, contact_id:?int, cliente:string, minutos:int}>
     */
    public function minutosPorPessoa(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?array $pessoas = null): array
    {
        return collect($this->fontesDeHoras())->flatMap(fn ($dia, $tabela) => DB::table("{$tabela} as h")->join('users as u', 'u.id', '=', 'h.user_id')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'h.contact_id')->where('c.business_id', $biz))
            ->where('h.business_id', $biz)->where('u.business_id', $biz)->whereBetween("h.{$dia}", [$de->toDateString(), $ate->toDateString()])->when($pessoas !== null, fn ($q) => $q->whereIn('h.user_id', $pessoas))
            ->get(['h.user_id', 'u.first_name', 'u.last_name', 'h.contact_id', 'c.name', 'c.supplier_business_name', 'h.minutos']))
            ->groupBy(fn ($l) => "{$l->user_id}|{$l->contact_id}")->map(fn ($ls) => [
                'user_id' => (int) $ls[0]->user_id, 'pessoa' => trim("{$ls[0]->first_name} {$ls[0]->last_name}"), 'contact_id' => $ls[0]->contact_id ? (int) $ls[0]->contact_id : null,
                'cliente' => (string) ($ls[0]->supplier_business_name ?: $ls[0]->name ?: 'Sem cliente'), 'minutos' => (int) $ls->sum('minutos'),
            ])->sortBy([['pessoa', 'asc'], ['minutos', 'desc']])->values()->all();
    }

    /** @return array<string, string> tabela => coluna do dia. O atendimento anota as horas dele. */
    private function fontesDeHoras(): array
    {
        return ['gestao_horas' => 'data'] + (Schema::hasTable('whatsapp_apontamentos') ? ['whatsapp_apontamentos' => 'dia'] : []);
    }

    /** @param list<int>|null $lojas @return list<array{id:int, nome:string, receita:float, lucro:float}> */
    public function porVendedor(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?array $lojas = null): array
    {
        $linhas = $this->vendasPor($biz, $de, $ate, 'COALESCE(t.commission_agent, t.created_by)', null, $lojas);
        $nomes = DB::table('users')->where('business_id', $biz)->whereIn('id', $linhas->pluck('chave'))->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $linhas->filter(fn ($l) => $nomes->has($l->chave))->map(fn ($l) => [
            'id' => (int) $l->chave, 'nome' => trim($nomes[$l->chave]->first_name . ' ' . $nomes[$l->chave]->last_name),
            'receita' => round((float) $l->receita, 2), 'lucro' => round((float) $l->lucro, 2),
        ])->sortByDesc('lucro')->values()->all();
    }

    private function vendasPor(int $biz, CarbonImmutable $de, CarbonImmutable $ate, string $chave, ?int $cliente = null, ?array $lojas = null): Collection
    {
        $fator = RegrasDeComissao::fatorDoDesconto('t');

        return DB::query()->fromSub($this->vendas->lucroPorVenda($biz, $de, $ate, $lojas ?? 'all'), 'v')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'v.id')->where('t.business_id', $biz))
            ->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type')) // como no Lucro e prejuízo: presente não é receita
            ->when($cliente !== null, fn ($q) => $q->where('t.contact_id', $cliente))
            ->groupByRaw($chave)
            ->selectRaw("{$chave} as chave, SUM(v.receita * {$fator}) as receita, SUM(v.lucro - v.receita * (1 - {$fator})) as lucro")
            ->get();
    }

    private function mensalidades(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?int $cliente): Collection
    {
        return DB::table('rb_invoices')->where('business_id', $biz)->whereNull('deleted_at')->whereNotIn('status', ['canceled', 'refunded'])
            ->whereBetween('vencimento', [$de->toDateString(), $ate->toDateString()])
            ->when($cliente !== null, fn ($q) => $q->where('contact_id', $cliente))
            ->groupBy('contact_id')->selectRaw('contact_id, SUM(valor) as total')->pluck('total', 'contact_id');
    }

    /** @return array{0:Collection<int, array{minutos:int, valor:float}>, 1:int} */
    private function horas(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?int $cliente, bool $comCusto): array
    {
        $linhas = collect($this->fontesDeHoras())->flatMap(fn ($dia, $tabela) => DB::table($tabela)->where('business_id', $biz)->whereNotNull('contact_id')
            ->whereBetween($dia, [$de->toDateString(), $ate->toDateString()])
            ->when($cliente !== null, fn ($q) => $q->where('contact_id', $cliente))
            ->groupBy('contact_id', 'user_id')->selectRaw('contact_id, user_id, SUM(minutos) as minutos')->get());
        $hora = $comCusto ? $this->custo->porHora($biz, $linhas->pluck('user_id')->unique()->all()) : [];

        return [
            $linhas->groupBy('contact_id')->map(fn ($ls) => [
                'minutos' => (int) $ls->sum('minutos'),
                'valor' => round((float) $ls->sum(fn ($l) => (int) $l->minutos / 60 * ($hora[$l->user_id] ?? 0.0)), 2),
            ]),
            (int) $linhas->filter(fn ($l) => empty($hora[$l->user_id]))->sum('minutos'),
        ];
    }

    /** Custo único na data dele; custo que repete conta uma vez por mês, do mês em que começou ao fim. */
    private function custosDiretos(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?int $cliente): Collection
    {
        return DB::table('gestao_custos_cliente')->where('business_id', $biz)->where('data', '<=', $ate->toDateString())
            ->when($cliente !== null, fn ($q) => $q->where('contact_id', $cliente))
            ->where(fn ($q) => $q->where('data', '>=', $de->toDateString())->orWhere('repete', 1))->get()
            ->groupBy('contact_id')->map(fn ($cs) => $cs->sum(function ($c) use ($de, $ate) {
                if (! $c->repete) {
                    return (float) $c->valor;
                }
                $vezes = 0;
                $dia = CarbonImmutable::parse($c->data);
                $fim = $c->repete_ate ? CarbonImmutable::parse($c->repete_ate)->min($ate) : $ate;
                for ($i = 0; ($quando = $dia->addMonthsNoOverflow($i))->lte($fim); $i++) {
                    $vezes += $quando->gte($de) ? 1 : 0;
                }

                return $vezes * (float) $c->valor;
            }));
    }
}

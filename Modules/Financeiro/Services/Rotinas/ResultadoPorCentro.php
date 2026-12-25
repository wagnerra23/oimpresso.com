<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;

/** Receitas, gastos e resultado do mês por centro de custo ou por loja. O que não tem centro ou loja aparece à parte (US-FIN-101). */
final class ResultadoPorCentro extends Consulta
{
    public function chave(): string
    {
        return 'resultado_por_centro';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')],
            ['nome' => 'por', 'rotulo' => 'Separar por', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'centro', 'opcoes' => [['id' => 'centro', 'texto' => 'Centro de custo'], ['id' => 'loja', 'texto' => 'Loja']]]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $porLoja = ($d['por'] ?? 'centro') === 'loja';
        $titulos = DB::table('fin_titulos as t')->join('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')->whereIn('p.tipo', ['receita', 'despesa', 'custo'])
            ->where('t.business_id', $biz)->where('t.competencia_mes', $mes)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%'));
        if ($porLoja) {
            $linhas = $titulos->leftJoin('fin_titulos as pai', fn ($j) => $j->on('pai.id', '=', 't.titulo_pai_id')->on('pai.business_id', '=', 't.business_id'))
                ->leftJoin('transactions as v', fn ($j) => $j->on('v.id', '=', DB::raw('COALESCE(t.origem_id, pai.origem_id)'))->on('v.business_id', '=', 't.business_id')
                    ->whereRaw("COALESCE(IF(t.origem = 'manual', pai.origem, t.origem), t.origem) IN ('venda', 'compra', 'despesa')"))
                ->leftJoin('business_locations as l', 'l.id', '=', 'v.location_id')->selectRaw("COALESCE(l.name, 'Sem loja') AS nome, t.tipo, t.valor_total AS valor")->get();
        } else {
            $linhas = (clone $titulos)->join('fin_titulo_rateios as r', fn ($j) => $j->on('r.titulo_id', '=', 't.id')->on('r.business_id', '=', 't.business_id'))
                ->join('fin_centros_custo as c', 'c.id', '=', 'r.centro_custo_id')->selectRaw('c.nome, t.tipo, r.valor')->get()
                ->concat($titulos->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulo_rateios as r')->whereColumn('r.titulo_id', 't.id'))->selectRaw("'Sem centro' AS nome, t.tipo, t.valor_total AS valor")->get());
        }
        $grupos = $linhas->groupBy('nome')->sortKeys()->map(fn ($g) => [$g->where('tipo', 'receber')->sum(fn ($l) => self::centavos($l->valor)), $g->where('tipo', 'pagar')->sum(fn ($l) => self::centavos($l->valor))]);
        [$r, $p] = [$grupos->sum(fn (array $g) => $g[0]), $grupos->sum(fn (array $g) => $g[1])];

        return $this->quadro([$porLoja ? 'Loja' : 'Centro', 'Receitas', 'Gastos', 'Resultado'], $grupos->map(fn ($g, $nome) => [(string) $nome, self::reais($g[0]), self::reais($g[1]), self::reais($g[0] - $g[1])])->values()->all(),
            [['Receitas', self::reais($r)], ['Gastos', self::reais($p)], ['Resultado', self::reais($r - $p)]]);
    }
}

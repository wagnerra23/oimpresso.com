<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/**
 * Resultado somado das empresas do grupo (US-FIN-101). Só entra a empresa que aceitou E está com a função ligada; de cada uma
 * sai só o total do mês. O que uma cobra da outra, achado pelo CNPJ, é tirado dos dois lados.
 */
final class ResultadoDoGrupo extends Consulta
{
    public function chave(): string
    {
        return 'grupo';
    }

    public function nome(): string
    {
        return 'Resultado do grupo';
    }

    public function permissoes(): array
    {
        return ['business_settings.access'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $grupo = ConvidarEmpresa::grupoDe($biz) ?? throw new \DomainException('Esta empresa ainda não está em um grupo.');
        $recursos = app(RecursosDoFinanceiro::class);
        $empresas = DB::table('fin_grupo_empresas as e')->join('business as b', 'b.id', '=', 'e.business_id')->where('e.grupo_id', $grupo->id)->whereNotNull('e.aceita_por')->orderBy('b.id')->get(['b.id', 'b.name', 'b.cnpj', 'b.tax_number_1'])
            ->filter(fn ($e) => $recursos->ligado((int) $e->id, 'grupo'))->keyBy('id');
        $documentos = $empresas->map(fn ($e) => preg_replace('/\D/', '', (string) ($e->cnpj ?: $e->tax_number_1)))->filter(fn ($c) => strlen((string) $c) === 14)->unique();
        $linhas = [];
        $soma = ['receber' => 0, 'pagar' => 0, 'entre_r' => 0, 'entre_p' => 0];
        foreach ($empresas as $id => $e) {
            $outros = $documentos->except([$id])->values()->all();
            $doc = "REGEXP_REPLACE(COALESCE(NULLIF(c.cpf_cnpj, ''), c.tax_number, ''), '[^0-9]', '')";
            $entre = $outros === [] ? '0' : "{$doc} IN (".implode(',', array_fill(0, count($outros), '?')).')';
            // Tier 0: a empresa vem do aceite dela, não do pedido; sai só o total.
            $v = DB::table('fin_titulos as t')->join('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.cliente_id')->on('c.business_id', '=', 't.business_id'))
                ->where('t.business_id', $id)->whereIn('p.tipo', ['receita', 'despesa', 'custo'])->where('t.competencia_mes', $mes)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
                ->where(fn ($q) => $q->whereNull('t.origem_chave')->orWhere('t.origem_chave', 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%'))
                ->selectRaw("SUM(IF(t.tipo = 'receber', t.valor_total, 0)) AS r, SUM(IF(t.tipo = 'pagar', t.valor_total, 0)) AS p, SUM(IF(t.tipo = 'receber' AND {$entre}, t.valor_total, 0)) AS er, SUM(IF(t.tipo = 'pagar' AND {$entre}, t.valor_total, 0)) AS ep", [...$outros, ...$outros])->first();
            [$r, $p, $er, $ep] = array_map(self::centavos(...), [$v->r, $v->p, $v->er, $v->ep]);
            $soma = ['receber' => $soma['receber'] + $r, 'pagar' => $soma['pagar'] + $p, 'entre_r' => $soma['entre_r'] + $er, 'entre_p' => $soma['entre_p'] + $ep];
            $linhas[] = [(string) $e->name, self::reais($r), self::reais($p), self::reais($r - $p)];
        }
        $linhas[] = ['Tirado: o que uma cobra da outra', self::reais(-$soma['entre_r']), self::reais(-$soma['entre_p']), self::reais($soma['entre_p'] - $soma['entre_r'])];
        [$r, $p] = [$soma['receber'] - $soma['entre_r'], $soma['pagar'] - $soma['entre_p']];

        return $this->quadro(['Empresa', 'Receitas', 'Gastos', 'Resultado'], $linhas, [['Grupo', (string) $grupo->nome], ['Receitas', self::reais($r)], ['Gastos', self::reais($p)], ['Resultado', self::reais($r - $p)]],
            $soma['entre_r'] === $soma['entre_p'] ? [] : ['O que uma empresa lançou da outra não bate: uma diz '.self::reais($soma['entre_r']).' a receber e a outra '.self::reais($soma['entre_p']).' a pagar.']);
    }
}

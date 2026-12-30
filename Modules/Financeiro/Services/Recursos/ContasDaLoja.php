<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Services\Acesso\Alcance;
use App\Services\Acesso\LojasPermitidas;
use App\Transaction;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Financeiro\Models\CentroCusto;
use Modules\Financeiro\Models\Titulo;

/**
 * Contas só da própria loja (US-FIN-102). A loja da conta é a da venda, compra ou despesa que a gerou, também quando a
 * conta é um pedaço de outra. Conta lançada à mão não tem loja: quem a lançou vê, e quem tem acesso a todas as lojas também.
 * Centro de custo (UC-SEGU-39): quem tem centros marcados em Segurança vê as contas divididas para eles e as que lançou.
 */
final class ContasDaLoja implements TitulosDaPessoa
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    public function limitada(int $businessId, ?User $quem): bool
    {
        return $quem !== null && ($this->lojas($businessId, $quem) !== null || Alcance::centros($quem) !== []);
    }

    public function centros(int $businessId): array
    {
        return CentroCusto::query()->where('business_id', $businessId)->where('ativo', 1)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn (CentroCusto $c) => ['id' => (int) $c->id, 'nome' => (string) $c->nome])->values()->all();
    }

    /**
     * Turnos do caixa que a pessoa vê: os das lojas dela e, com centro marcado, só os que ela abriu. `$apelido` é o de `cash_registers`.
     *
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  T  $q
     * @return T
     */
    public function turnos(\Illuminate\Contracts\Database\Query\Builder $q, int $businessId, ?User $quem, string $apelido = 'cash_registers'): \Illuminate\Contracts\Database\Query\Builder
    {
        if ($quem !== null && Alcance::centros($quem) !== []) {
            $q->where("{$apelido}.user_id", (int) $quem->id);
        }
        if (($lojas = $this->lojas($businessId, $quem)) !== null) {
            $q->where(fn ($q) => $q->whereIn("{$apelido}.location_id", $lojas)->orWhereNull("{$apelido}.location_id"));
        }

        return $q;
    }

    /** @return list<int>|null com o crediário da loja o cliente paga em qualquer loja: aí não há limite */
    public function lojasDaDivida(int $businessId, ?User $quem): ?array
    {
        $lojas = $this->lojas($businessId, $quem);

        return $lojas === null || app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'crediario') ? null : [0, ...$lojas];
    }

    public function lojas(int $businessId, ?User $quem): ?array
    {
        return $quem === null || ! $this->recursos->ligado($businessId, 'por_loja') ? null : LojasPermitidas::daPessoa($quem, $businessId);
    }

    public function vendasDoCentro(int $businessId, ?User $quem, string $apelido = 'transactions'): ?string
    {
        $dela = $quem === null ? null : self::porCentro($quem, 'f');
        if ($dela === null) {
            return null;
        }
        $t = $apelido;
        $eu = (int) $quem->id;
        $conta = "SELECT 1 FROM fin_titulos f WHERE f.business_id = {$t}.business_id AND f.deleted_at IS NULL AND ({$dela})";
        $daVenda = fn (string $a) => "{$a}.origem IN ('venda', 'compra', 'despesa') AND {$a}.origem_id = COALESCE({$t}.return_parent_id, {$t}.id)"; // a devolução segue a venda dela

        return "{$t}.created_by = {$eu} OR EXISTS (SELECT 1 FROM transactions o WHERE o.id = {$t}.return_parent_id AND o.created_by = {$eu})"
            ." OR EXISTS ({$conta} AND {$daVenda('f')})"
            ." OR EXISTS ({$conta} AND f.titulo_pai_id IN (SELECT pai.id FROM fin_titulos pai WHERE pai.business_id = {$t}.business_id AND {$daVenda('pai')}))";
    }

    /**
     * @param  Builder<Titulo>  $q
     * @return Builder<Titulo>
     */
    public function limitar(Builder $q, int $businessId, ?User $quem): Builder
    {
        $so = $this->restricao($businessId, $quem);

        return $so === null ? $q : $q->whereRaw("({$so})");
    }

    /**
     * As contas que a pessoa pode receber: as que ela vê e as das vendas que a tela de Vendas mostra a ela (na própria loja, com
     * `por_loja`). O botão Receber da venda usa a baixa do Financeiro.
     *
     * @param  Builder<Titulo>  $q
     * @return Builder<Titulo>
     */
    public function limitarAoReceber(Builder $q, int $businessId, ?User $quem): Builder
    {
        $so = $this->restricao($businessId, $quem);
        if ($so === null || $quem === null) {
            return $q;
        }
        if (! $quem->can('direct_sell.view') && ! Transaction::soVeAsPropriasVendas($quem)) {
            return $q->whereRaw("({$so})"); // não abre venda nenhuma
        }
        $lojas = $this->lojasDaDivida($businessId, $quem); // com o crediário ligado o cliente paga em qualquer loja
        $vendas = fn () => Transaction::query()->where('transactions.business_id', $businessId)->where('transactions.type', 'sell')->queAListaMostraPara($quem)
            ->when($lojas !== null, fn ($v) => $v->whereIn('transactions.location_id', $lojas))->select('transactions.id');

        return $q->where(fn ($q) => $q->whereRaw("({$so})")->orWhere(fn ($q) => $q->where('fin_titulos.tipo', 'receber')->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('fin_titulos.origem', 'venda')->whereIn('fin_titulos.origem_id', $vendas()))
            ->orWhereIn('fin_titulos.titulo_pai_id', fn ($p) => $p->from('fin_titulos as pai')->select('pai.id')->where('pai.business_id', $businessId)->where('pai.origem', 'venda')->whereIn('pai.origem_id', $vendas())))));
    }

    public function restricao(int $businessId, ?User $quem, string $apelido = 'fin_titulos'): ?string
    {
        $partes = $quem === null ? [] : array_filter([$this->porLoja($businessId, $quem, $apelido), self::porCentro($quem, $apelido)]);

        return $partes === [] ? null : '('.implode(') AND (', $partes).')';
    }

    private static function porCentro(User $quem, string $t): ?string
    {
        $centros = implode(',', Alcance::centros($quem));

        return $centros === '' ? null : "EXISTS (SELECT 1 FROM fin_titulo_rateios r WHERE r.titulo_id = {$t}.id AND r.business_id = {$t}.business_id AND r.centro_custo_id IN ({$centros}))"
            ." OR {$t}.created_by = ".(int) $quem->id;
    }

    private function porLoja(int $businessId, User $quem, string $apelido): ?string
    {
        $lojas = $this->lojas($businessId, $quem);
        if ($lojas === null) {
            return null;
        }
        $lojas = implode(',', [0, ...$lojas]); // sem loja nenhuma, só as contas que a própria pessoa lançou
        $t = $apelido;
        $deLoja = "('venda', 'compra', 'despesa')";
        $daLoja = "SELECT 1 FROM transactions v WHERE v.business_id = {$t}.business_id AND v.location_id IN ({$lojas})";

        return "({$t}.origem IN {$deLoja} AND EXISTS ({$daLoja} AND v.id = {$t}.origem_id))"
            ." OR EXISTS (SELECT 1 FROM fin_titulos pai WHERE pai.id = {$t}.titulo_pai_id AND pai.business_id = {$t}.business_id AND pai.origem IN {$deLoja} AND EXISTS ({$daLoja} AND v.id = pai.origem_id))"
            ." OR ({$t}.titulo_pai_id IS NULL AND {$t}.origem NOT IN {$deLoja} AND {$t}.created_by = ".(int) $quem->id.')';
    }
}

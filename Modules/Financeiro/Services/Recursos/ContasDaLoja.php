<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Financeiro\Models\Titulo;

/**
 * Contas só da própria loja (US-FIN-102). A loja da conta é a da venda, compra ou despesa que a gerou, também quando a
 * conta é um pedaço de outra. Conta lançada à mão não tem loja: quem a lançou vê, e quem tem acesso a todas as lojas também.
 */
final class ContasDaLoja implements TitulosDaPessoa
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    public function limitada(int $businessId, ?User $quem): bool
    {
        return $quem !== null && $this->recursos->ligado($businessId, 'por_loja') && $quem->permitted_locations($businessId) !== 'all';
    }

    /** @return list<int>|null com o crediário da loja o cliente paga em qualquer loja: aí não há limite */
    public function lojasDaDivida(int $businessId, ?User $quem): ?array
    {
        if ($quem === null || ! $this->limitada($businessId, $quem) || app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'crediario')) {
            return null;
        }

        return [0, ...array_values(array_map('intval', (array) $quem->permitted_locations($businessId)))];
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

    public function restricao(int $businessId, ?User $quem, string $apelido = 'fin_titulos'): ?string
    {
        if ($quem === null || ! $this->recursos->ligado($businessId, 'por_loja')) {
            return null;
        }
        $lojas = $quem->permitted_locations($businessId);
        if ($lojas === 'all') {
            return null;
        }
        $lojas = implode(',', [0, ...array_map('intval', (array) $lojas)]); // sem loja nenhuma, só as contas que a própria pessoa lançou
        $t = $apelido;
        $deLoja = "('venda', 'compra', 'despesa')";
        $daLoja = "SELECT 1 FROM transactions v WHERE v.business_id = {$t}.business_id AND v.location_id IN ({$lojas})";

        return "({$t}.origem IN {$deLoja} AND EXISTS ({$daLoja} AND v.id = {$t}.origem_id))"
            ." OR EXISTS (SELECT 1 FROM fin_titulos pai WHERE pai.id = {$t}.titulo_pai_id AND pai.business_id = {$t}.business_id AND pai.origem IN {$deLoja} AND EXISTS ({$daLoja} AND v.id = pai.origem_id))"
            ." OR ({$t}.titulo_pai_id IS NULL AND {$t}.origem NOT IN {$deLoja} AND {$t}.created_by = ".(int) $quem->id.')';
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Financeiro\Models\Titulo;

/**
 * Contas só da própria loja (US-FIN-102). A loja da conta é a da venda, compra ou despesa que a gerou, também quando a
 * conta é um pedaço de outra. Conta lançada à mão não tem loja: quem a lançou vê, e quem tem acesso a todas as lojas também.
 */
final class ContasDaLoja
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /** A pessoa só enxerga parte das lojas: o que soma a empresa inteira não é dela. */
    public function limitada(int $businessId, ?User $quem): bool
    {
        return $quem !== null && $this->recursos->ligado($businessId, 'por_loja') && $quem->permitted_locations($businessId) !== 'all';
    }

    /**
     * @param  Builder<Titulo>  $q
     * @return Builder<Titulo>
     */
    public function limitar(Builder $q, int $businessId, ?User $quem): Builder
    {
        if ($quem === null || ! $this->recursos->ligado($businessId, 'por_loja')) {
            return $q;
        }
        $lojas = $quem->permitted_locations($businessId);
        if ($lojas === 'all') {
            return $q;
        }
        $lojas = [0, ...array_map('intval', (array) $lojas)]; // sem loja nenhuma, só as contas que a própria pessoa lançou
        $daLoja = "SELECT 1 FROM transactions v WHERE v.business_id = fin_titulos.business_id AND v.location_id IN (".implode(',', $lojas).')';

        return $q->where(fn (Builder $w) => $w
            ->where(fn (Builder $x) => $x->whereIn('fin_titulos.origem', ['venda', 'compra', 'despesa'])->whereRaw("EXISTS ({$daLoja} AND v.id = fin_titulos.origem_id)"))
            ->orWhereRaw("EXISTS (SELECT 1 FROM fin_titulos pai WHERE pai.id = fin_titulos.titulo_pai_id AND pai.business_id = fin_titulos.business_id AND pai.origem IN ('venda', 'compra', 'despesa') AND EXISTS ({$daLoja} AND v.id = pai.origem_id))")
            ->orWhere(fn (Builder $x) => $x->whereNull('fin_titulos.titulo_pai_id')->whereNotIn('fin_titulos.origem', ['venda', 'compra', 'despesa'])->where('fin_titulos.created_by', (int) $quem->id)));
    }
}

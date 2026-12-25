<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Contracts\Financeiro\ContasDaPessoa;
use App\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Conta bancária só para as pessoas escolhidas (US-FIN-105). Conta sem regra segue aberta a quem já tem a permissão da tela;
 * o administrador da empresa vê todas. Quem não está na lista não a encontra para receber, pagar, conciliar ou ver o extrato.
 */
final class ContasReservadas implements ContasDaPessoa
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    public function bloqueadas(int $businessId, ?User $quem): array
    {
        if ($quem === null || ! $this->recursos->ligado($businessId, 'por_conta') || $quem->hasRole('Admin#'.$businessId)) {
            return [];
        }
        $regra = (array) ($this->recursos->opcoes($businessId, 'por_conta')['contas'] ?? []);

        return array_map('intval', array_keys(array_filter($regra, fn ($pessoas) => ! in_array((int) $quem->id, array_map('intval', (array) $pessoas), true))));
    }

    /**
     * Tira da consulta o que é de conta reservada a outras pessoas. `$coluna` guarda `accounts.id`.
     *
     * @template T of Builder
     *
     * @param  T  $q
     * @return T
     */
    public function semReservadas(Builder $q, int $businessId, ?User $quem, string $coluna = 'account_id'): Builder
    {
        $fora = $this->bloqueadas($businessId, $quem);
        if ($fora !== []) {
            $q->whereNotIn($coluna, $fora);
        }

        return $q;
    }

    /**
     * O mesmo para uma tabela que guarda `fin_contas_bancarias.id` (linha de extrato). Linha sem conta continua à vista.
     *
     * @template T of Builder
     *
     * @param  T  $q
     * @return T
     */
    public function semLinhasReservadas(Builder $q, int $businessId, ?User $quem): Builder
    {
        $fora = $this->idsBloqueados($businessId, $quem);
        if ($fora !== []) {
            $q->where(fn ($w) => $w->whereNull('conta_bancaria_id')->orWhereNotIn('conta_bancaria_id', $fora));
        }

        return $q;
    }

    /** @return list<int> `fin_contas_bancarias.id` */
    public function idsBloqueados(int $businessId, ?User $quem): array
    {
        $fora = $this->bloqueadas($businessId, $quem);

        return $fora === [] ? [] : DB::table('fin_contas_bancarias')->where('business_id', $businessId)->whereIn('account_id', $fora)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}

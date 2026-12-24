<?php

declare(strict_types=1);

namespace App\Services\Sells;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Baixa feita direto no título da venda, na tela do Financeiro (UC-SH-19).
 *
 * Ela não cria linha em `transaction_payments`, então quem olha só os pagamentos da venda não a vê.
 * A baixa que veio de um pagamento da venda (`transaction_payment_id`) não conta aqui: já é pagamento.
 * Baixa estornada também não conta.
 *
 * Só lê. Tier 0 (ADR 0093): sempre pela empresa informada.
 */
final class RecebidoPeloFinanceiro
{
    public function temBaixa(int $businessId, int $transactionId): bool
    {
        $titulos = $this->titulos($businessId, $transactionId);

        return $titulos !== [] && $this->ativas($businessId, $titulos)->exists();
    }

    public function valor(int $businessId, int $transactionId): float
    {
        $titulos = $this->titulos($businessId, $transactionId);

        return $titulos === [] ? 0.0 : round((float) $this->ativas($businessId, $titulos)->sum('b.valor_baixa'), 2);
    }

    /** @return list<int> títulos a receber da venda, parcelas incluídas */
    public function titulos(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }

        return DB::table('fin_titulos')
            ->where('business_id', $businessId)->where('origem', 'venda')->where('origem_id', $transactionId)
            ->whereNull('deleted_at')
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @param list<int> $titulos */
    private function ativas(int $businessId, array $titulos): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', $titulos)
            ->whereNull('b.transaction_payment_id')
            ->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'));
    }
}

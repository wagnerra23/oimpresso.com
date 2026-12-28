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
    /** Mesmo limite de `PagamentoDaVendaPeloFinanceiro`. */
    private const NIVEIS = 12;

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

    /** Dia do último recebimento feito na tela do Financeiro; null quando não há (ou ele está na parcela de um agrupamento). */
    public function ultimoDia(int $businessId, int $transactionId): ?string
    {
        $titulos = $this->titulos($businessId, $transactionId);
        $dia = $titulos === [] ? null : $this->ativas($businessId, $titulos)->max('b.data_baixa');

        return $dia === null ? null : (string) $dia;
    }

    /** @return list<int> títulos a receber da venda, com as parcelas e o que a baixa em partes separou delas (US-FIN-096) */
    public function titulos(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }

        $todos = [];
        $fronteira = DB::table('fin_titulos')
            ->where('business_id', $businessId)->where('origem', 'venda')->where('origem_id', $transactionId)
            ->whereNull('deleted_at')
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        // A baixa em partes guarda o recebido num título novo: sem ele, a venda parecia não ter dinheiro e podia ser excluída.
        for ($nivel = 0; $nivel < self::NIVEIS && $fronteira !== []; $nivel++) {
            $todos = array_merge($todos, $fronteira);
            $fronteira = array_values(array_diff(DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('titulo_pai_id', $fronteira)
                ->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all(), $todos));
        }

        return $todos;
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

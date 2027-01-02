<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a venda ainda cobra do cliente, para os papéis e a tela da venda dizerem a mesma coisa (UC-VSHOW-49).
 *
 * "Total menos pago" cobrava a bonificação, que é entrega sem cobrança, e calava sobre o que o cliente já devolveu. `falta` é
 * a dívida do Financeiro (`PagamentoDaVendaPeloFinanceiro::divida`), em centavos: venda e Financeiro mostram o mesmo valor.
 * A devolução nova não muda a parcela da venda (decisão do Luiz, 2026-12-10): vira crédito para descontar no acerto. Por isso
 * ele sai à parte, em `a_descontar`, e nunca some do papel nem altera a dívida. Aqui nada se grava.
 *
 * Tier 0 (ADR 0093): `business_id` em toda consulta.
 */
final class CobrancaDaVenda
{
    public function __construct(private readonly PagamentoDaVendaPeloFinanceiro $financeiro) {}

    /** @return array{sem_cobranca: bool, devolvido: float, a_descontar: float, por_devolucao: float, falta: float} */
    public function de(Transaction $venda): array
    {
        $biz = (int) $venda->business_id;
        $id = (int) $venda->id;
        $semCobranca = self::semCobranca($venda);
        $falta = $semCobranca ? 0.0 : max(0, $this->financeiro->divida($biz, $id, $venda->getRawOriginal('final_total'))) / 100;
        $devolucoes = DB::table('transactions')->where('business_id', $biz)->where('type', 'sell_return')->where('return_parent_id', $id)->pluck('final_total', 'id');

        return [
            'sem_cobranca' => $semCobranca,
            'devolvido' => round((float) $devolucoes->sum(), 2),
            'a_descontar' => $falta > 0 && $devolucoes->isNotEmpty() ? min($falta, $this->credito($biz, $id, $devolucoes->keys()->map(fn ($v) => (int) $v)->all())) : 0.0,
            // O que já foi abatido conta como pago na conta, mas não entrou em dinheiro: a tela diz.
            'por_devolucao' => ! $semCobranca && $devolucoes->isNotEmpty() ? $this->financeiro->porDevolucao($biz, $id) : 0.0,
            'falta' => $falta,
        ];
    }

    public static function semCobranca(Transaction $venda): bool
    {
        return $venda->getRawOriginal('sub_type') === Transaction::SUB_TYPE_BONIFICACAO;
    }

    /**
     * O crédito das devoluções desta venda ainda por acertar: as parcelas a pagar "compensar no próximo acerto" em aberto, com
     * escolha (`devolucao_venda:{ocorrência}`) ou sem (`devolucao_venda_sr:{devolução}`). A que será paga em dinheiro ou Pix não desconta.
     *
     * @param  list<int>  $devolucoes
     */
    private function credito(int $biz, int $vendaId, array $devolucoes): float
    {
        if (! Schema::hasTable('fin_titulos')) {
            return 0.0;
        }
        $chaves = array_map(fn (int $d): string => "devolucao_venda_sr:{$d}", $devolucoes);
        if (Schema::hasTable('devolucao_ocorrencias')) {
            foreach (DB::table('devolucao_ocorrencias')->where('business_id', $biz)->where('origem_transaction_id', $vendaId)->pluck('id') as $o) {
                $chaves[] = "devolucao_venda:{$o}";
            }
        }

        return round((float) DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')
            ->where('forma_pagamento', 'compensacao')
            ->where(function ($q) use ($chaves): void {
                foreach ($chaves as $c) { // cada aumento da devolução ganha uma chave nova, com `_vN` no fim
                    $q->orWhere('origem_chave', $c)->orWhere('origem_chave', 'like', str_replace('_', '\\_', $c).'\\_v%');
                }
            })->sum('valor_aberto'), 2);
    }
}

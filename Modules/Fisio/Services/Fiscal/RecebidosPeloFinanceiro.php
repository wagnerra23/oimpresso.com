<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fiscal;

use App\Services\Acesso\ContasDaPessoa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Entities\ReciboSaudeDaBaixa;

/**
 * O que o paciente pagou de uma venda e foi recebido na tela do Financeiro (US-FISIO-023). Ali nasce uma
 * baixa do título, sem `transaction_payments`, e o recibo não aparecia na fila do dia.
 *
 * Fica de fora: baixa que é espelho de um pagamento da venda (já está na fila), estorno e baixa estornada,
 * e o que não é dinheiro (retenção, desconto, perda, compensação). Título que não é de venda também não
 * entra: mensalidade de associação ou aluguel do mesmo contato não é serviço de saúde.
 */
final class RecebidosPeloFinanceiro
{
    private const SEM_DINHEIRO = ['retencao', 'desconto', 'perda', 'compensacao'];

    /** @return list<\stdClass> id, amount, paid_on, name, cpf_cnpj, patient_id */
    public function doDia(int $businessId, string $dia): array
    {
        if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasTable('fisio_health_receipts_baixas')) {
            return [];
        }

        return $this->base($businessId)->whereDate('b.data_baixa', $dia)->orderBy('b.id')
            ->get(['b.id', 'b.valor_baixa as amount', 'b.data_baixa as paid_on', 'c.name', 'c.cpf_cnpj', 'p.id as patient_id'])->all();
    }

    public function existe(int $businessId, int $baixaId): bool
    {
        return $this->base($businessId)->where('b.id', $baixaId)->exists();
    }

    /** @param  list<int>  $ids  @return \Illuminate\Support\Collection<int, ReciboSaudeDaBaixa> pela baixa */
    public function marcas(int $businessId, array $ids): \Illuminate\Support\Collection
    {
        return $ids === [] ? collect() : ReciboSaudeDaBaixa::query()->where('business_id', $businessId)->whereIn('titulo_baixa_id', $ids)->get()->keyBy('titulo_baixa_id');
    }

    private function base(int $businessId): Builder
    {
        return ContasDaPessoa::limitar(DB::table('fin_titulo_baixas as b')
            ->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
            // Recebimento em partes: o Financeiro abre um título filho, e a origem está no pai.
            ->leftJoin('fin_titulos as pai', fn ($j) => $j->on('pai.id', '=', 't.titulo_pai_id')->where('pai.business_id', $businessId))
            ->join('transactions as v', fn ($j) => $j->on('v.id', '=', DB::raw("CASE WHEN t.origem = 'venda' THEN t.origem_id WHEN pai.origem = 'venda' THEN pai.origem_id END"))->where('v.business_id', $businessId)->where('v.type', 'sell'))
            ->join('fisio_patients as p', fn ($j) => $j->on('p.contact_id', '=', 'v.contact_id')->where('p.business_id', $businessId))
            ->join('contacts as c', 'c.id', '=', 'v.contact_id')
            ->where('b.business_id', $businessId)->where('t.business_id', $businessId)->where('t.tipo', 'receber')->whereNull('t.deleted_at')
            ->whereNull('b.transaction_payment_id')->whereNull('b.estorno_de_id')->where('b.valor_baixa', '>', 0)
            ->whereNotIn('b.meio_pagamento', self::SEM_DINHEIRO)
            ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            // Espelho antigo, sem o vínculo gravado: o mesmo valor no mesmo dia já está na venda.
            ->whereNotExists(fn ($q) => $q->from('transaction_payments as tp')->whereColumn('tp.transaction_id', 'v.id')->whereColumn('tp.amount', 'b.valor_baixa')->whereRaw('DATE(tp.paid_on) = b.data_baixa')), $businessId, 't');
    }
}

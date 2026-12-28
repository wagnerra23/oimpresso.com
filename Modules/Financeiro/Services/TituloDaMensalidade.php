<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use DomainException;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * US-RB-079 — a parte do Financeiro na fatura da mensalidade dada como perda ou devolvida ao cliente. Quem chama já está numa
 * transação e já conferiu permissão e função ligada. Tier 0: a empresa recebida filtra tudo.
 */
final class TituloDaMensalidade
{
    /** O que falta receber da fatura sai com baixa `perda`, que não é dinheiro. false = a fatura não tem conta a receber. */
    public function perder(int $businessId, int $faturaId, string $motivo, int $usuario): bool
    {
        // SUPERADMIN: também roda fora da sessão (ouvinte de fatura cancelada); a empresa recebida filtra.
        $t = Titulo::withoutGlobalScopes()->where('business_id', $businessId)->where('tipo', 'receber')->where('origem', 'recurring')->where('origem_id', $faturaId)->lockForUpdate()->first();
        if ($t === null) {
            return false;
        }
        if (in_array($t->status, ['quitado', 'cancelado'], true) || (float) $t->valor_aberto < 0.005) {
            throw new DomainException('A conta a receber desta fatura já foi fechada no financeiro.');
        }
        TituloBaixa::create(['business_id' => $businessId, 'titulo_id' => $t->id, 'conta_bancaria_id' => null, 'valor_baixa' => $t->valor_aberto, 'data_baixa' => now()->toDateString(),
            'meio_pagamento' => TituloBaixa::MEIO_PERDA, 'idempotency_key' => (string) Str::uuid(), 'observacoes' => 'Dada como perda: '.$motivo, 'created_by' => $usuario]);
        $t->fill(['valor_aberto' => 0, 'status' => 'quitado', 'updated_by' => $usuario])->save();

        return true;
    }

    /** O valor a devolver vira conta a pagar ao cliente. Ninguém é pago aqui: quem paga é o financeiro. */
    public function aDevolver(int $businessId, ?int $contato, int $centavos, string $descricao, int $faturaId, int $usuario): int
    {
        return (int) app(LancamentoDeTitulo::class)->criar(['business_id' => $businessId, 'tipo' => 'pagar', 'cliente_id' => $contato, 'cliente_descricao' => mb_substr($descricao, 0, 250),
            'valor_total' => number_format($centavos / 100, 2, '.', ''), 'vencimento' => now()->toDateString(), 'observacoes' => $descricao,
            'metadata' => ['source' => 'recurring_billing', 'devolucao_da_fatura' => $faturaId], 'created_by' => $usuario, 'updated_by' => $usuario])->getKey();
    }
}

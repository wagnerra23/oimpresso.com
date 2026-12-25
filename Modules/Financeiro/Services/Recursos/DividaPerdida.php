<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;

/**
 * Dar a dívida como perda (US-FIN-099): o que falta receber sai com uma baixa `perda`, que não é dinheiro. Fica fora do
 * recebido, do caixa e do DAS, e entra na DRE como despesa "Perdas com clientes" (decisão [W] 2026-12-18). O histórico do
 * que já tinha sido pago não muda.
 */
final class DividaPerdida
{
    public function __construct(private readonly CobrancaAbertaDoTitulo $cobrancas)
    {
    }

    /** @throws \DomainException recusa, com a frase para a tela */
    public function registrar(int $businessId, int $tituloId, string $motivo, int $userId): Titulo
    {
        return DB::transaction(function () use ($businessId, $tituloId, $motivo, $userId): Titulo {
            $titulo = Titulo::where('business_id', $businessId)->lockForUpdate()->findOrFail($tituloId);
            if ($titulo->tipo !== 'receber') {
                throw new \DomainException('Só conta a receber pode ser dada como perda.');
            }
            if (in_array($titulo->status, ['quitado', 'cancelado'], true) || (float) $titulo->valor_aberto < 0.005) {
                throw new \DomainException('Esta conta não tem valor em aberto.');
            }
            if (! $titulo->vencimento->isPast() || $titulo->vencimento->isToday()) {
                throw new \DomainException('Só conta vencida pode ser dada como perda.');
            }
            if ($this->cobrancas->abertas($businessId, $tituloId)->isNotEmpty()) {
                throw new \DomainException('Há um boleto ou Pix aberto desta conta. Cancele em Cobrança antes: se o cliente pagar, o dinheiro fica sem destino.');
            }
            TituloBaixa::create(['business_id' => $businessId, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => null, 'valor_baixa' => (float) $titulo->valor_aberto,
                'data_baixa' => now()->toDateString(), 'meio_pagamento' => TituloBaixa::MEIO_PERDA, 'idempotency_key' => (string) Str::uuid(),
                'observacoes' => 'Dada como perda: '.$motivo, 'created_by' => $userId]);
            $titulo->fill(['valor_aberto' => 0, 'status' => 'quitado', 'updated_by' => $userId])->save();

            return $titulo;
        });
    }
}

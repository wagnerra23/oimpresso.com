<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Contracts\CancelaTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/** Implementação de {@see CancelaTituloDaOrigem}: cancela com motivo, nunca apaga nem mexe em baixa. */
final class CancelamentoDaOrigem implements CancelaTituloDaOrigem
{
    public function cancelarDaOrigem(int $businessId, string $origemTipo, int $origemId, string $motivo, ?int $autorId = null, ?int $parcelaNumero = null): string
    {
        return DB::transaction(function () use ($businessId, $origemTipo, $origemId, $motivo, $autorId, $parcelaNumero): string {
            // SUPERADMIN: porta chamada por listener de outro módulo; o filtro é o where business_id explícito
            $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->where('origem_chave', NovoTituloAReceber::chave($origemTipo, $origemId, $parcelaNumero))
                ->lockForUpdate()->first();
            if ($titulo === null || $titulo->status === 'cancelado') {
                return self::SEM_TITULO;
            }
            $temBaixa = DB::table('fin_titulo_baixas')->where('business_id', $businessId)
                ->where('titulo_id', (int) $titulo->id)->exists();
            if ($temBaixa || $titulo->status !== 'aberto') {
                return self::RECEBIDO;
            }
            $titulo->forceFill([
                'status' => 'cancelado',
                'observacoes' => trim(($titulo->observacoes ?? '')."\nCancelado: {$motivo}"),
                'updated_by' => $autorId ?? $titulo->updated_by,
            ])->save();

            return self::CANCELADO;
        });
    }

    public function reabrirDaOrigem(int $businessId, string $origemTipo, int $origemId, float $valor, ?int $autorId = null, ?int $parcelaNumero = null): bool
    {
        return DB::transaction(function () use ($businessId, $origemTipo, $origemId, $valor, $autorId, $parcelaNumero): bool {
            // SUPERADMIN: porta chamada por outro módulo; o filtro é o where business_id explícito
            $titulo = Titulo::withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->where('origem_chave', NovoTituloAReceber::chave($origemTipo, $origemId, $parcelaNumero))
                ->lockForUpdate()->first();
            if ($titulo === null || $titulo->status !== 'cancelado' || $valor <= 0) {
                return false;
            }
            $titulo->forceFill([
                'status' => 'aberto', 'valor_total' => round($valor, 2), 'valor_aberto' => round($valor, 2),
                'observacoes' => trim(($titulo->observacoes ?? '')."\nReaberto."), 'updated_by' => $autorId ?? $titulo->updated_by,
            ])->save();

            return true;
        });
    }
}

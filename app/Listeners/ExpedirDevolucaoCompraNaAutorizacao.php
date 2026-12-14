<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Devolucao\Services\ExpedicaoDaDevolucaoCompra;
use Illuminate\Support\Facades\Log;

/**
 * Devolução V3.2, onda 7 · a NF-e de devolução de compra autorizada por outro caminho (consulta do
 * recibo na tela de NF-e) também tira a mercadoria do estoque — "emitiu a nota, baixou do estoque"
 * (decisão do Luiz, 2026-12-11). Só olha notas com `metadata.devolucao.area = compra`; as outras
 * passam direto. Falhar aqui não derruba a autorização: a gaveta acerta o estoque ao ser aberta
 * (ExpedicaoDaDevolucaoCompra::sincronizar é idempotente).
 *
 * Registrado no EventServiceProvider só quando o módulo NfeBrasil existe.
 */
class ExpedirDevolucaoCompraNaAutorizacao
{
    public function handle(object $event): void
    {
        $emissao = $event->emissao ?? null;
        if (! is_object($emissao)) {
            return;
        }
        $meta = (array) ($emissao->metadata ?? []);
        $devolucao = (array) ($meta['devolucao'] ?? []);
        if (($devolucao['area'] ?? null) !== 'compra' || empty($devolucao['ocorrencia_id']) || empty($emissao->business_id)) {
            return;
        }

        try {
            app(ExpedicaoDaDevolucaoCompra::class)->sincronizar((int) $emissao->business_id, (int) $devolucao['ocorrencia_id']);
        } catch (\Throwable $e) {
            Log::error('DevolucaoCompra.expedir_na_autorizacao falhou', [
                'business_id' => (int) $emissao->business_id,
                'ocorrencia_id' => (int) $devolucao['ocorrencia_id'],
                'error' => $e->getMessage(),
            ]);
            report($e);
        }
    }
}

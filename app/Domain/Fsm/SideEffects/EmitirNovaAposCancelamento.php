<?php

declare(strict_types=1);

namespace App\Domain\Fsm\SideEffects;

use App\Domain\Fsm\Contracts\SideEffectInterface;
use App\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\NfeBrasil\Services\NfeService;

/**
 * US-SELL-029 — Side-effect "Emitir nova NFe após cancelamento SEFAZ".
 *
 * Deixa a MESMA venda pronta para receber outra nota: solta dela a nota cancelada, que continua
 * registrada com o número e o status (CONFAZ SINIEF 07/2005 Art. 14 — número cancelado na SEFAZ é
 * imutável). A nota nova sai pelo botão de emitir da venda, com o próximo número da série.
 *
 * Até 2026-12 isto clonava a venda inteira para a cópia ser emitida. A original seguia `final`, então
 * a mesma venda contava duas vezes no faturamento e no contas a receber; quem cancelou só a nota não
 * vendeu de novo.
 *
 * Pré-condição validada:
 *   - Subject é App\Transaction
 *   - Existe NfeEmissao com status='cancelada' pra (business_id, transaction_id)
 *
 * Vínculo com a venda: `metadata.original_transaction_id` da nota cancelada; o `motivo` do payload
 * fica em `sale_stage_history.payload_snapshot` (ExecuteStageActionService).
 *
 * Multi-tenant Tier 0 (ADR 0093): o business_id é SEMPRE o da venda, nunca o do payload.
 *
 * Refs:
 *   - ADR 0143 §FSM Pipeline LIVE prod biz=1
 *   - SPEC.md US-SELL-029
 *   - CONFAZ Ajuste SINIEF 07/2005 Art. 14
 *   - memory/requisitos/Sells/CASOS-USO-PIPELINE-VENDAS.md §CU-01 G1
 */
class EmitirNovaAposCancelamento implements SideEffectInterface
{
    public function execute(Model $subject, array $payload = []): void
    {
        if (! $subject instanceof Transaction) {
            throw new InvalidArgumentException(
                'EmitirNovaAposCancelamento: subject deve ser App\\Transaction (recebido ' .
                $subject::class . ')'
            );
        }

        $businessId = (int) $subject->business_id;
        $transactionId = (int) $subject->getKey();

        if (! app(NfeService::class)->liberarNotaCancelada($businessId, $transactionId)) {
            throw new InvalidArgumentException(
                "EmitirNovaAposCancelamento: transaction {$transactionId} não tem NFe " .
                'cancelada via SEFAZ (status=cancelada em nfe_emissoes). ' .
                'Action só faz sentido após cancelamento fiscal aceito (CONFAZ SINIEF 07/2005 Art. 14).'
            );
        }

        Log::info('SideEffect EmitirNovaAposCancelamento: venda pronta para outra nota', [
            'business_id' => $businessId,
            'transaction_id' => $transactionId,
            'motivo' => (string) ($payload['motivo'] ?? 'Re-emissão após cancelamento SEFAZ'),
        ]);
    }
}

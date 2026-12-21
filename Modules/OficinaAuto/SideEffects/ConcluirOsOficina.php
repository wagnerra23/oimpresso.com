<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\SideEffects;

use App\Domain\Fsm\Contracts\SideEffectInterface;
use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\OficinaAuto\Entities\ServiceOrder;

/**
 * Conclui a OS da Oficina pelo fluxo de etapas (gap D1 do BRIEFING da OficinaAuto, 2026-12-07).
 *
 * A venda derivada e a baixa de estoque continuam onde sempre estiveram: no
 * `ServiceOrderObserver`, quando `service_orders.status` vira `concluida`. Este side effect não
 * recalcula nada — ele só grava `status = concluida` (e `completed_at`, se vazio) pelo Eloquent, de
 * dentro da `DB::transaction` do `ExecuteStageActionService`. O Observer dispara ali, cria a venda e
 * baixa o estoque; se a transição falhar depois, tudo volta junto.
 *
 * Uma vez só (REGRA MESTRE de valor/estoque): o Observer só age quando `status` MUDA para
 * `concluida` e pula OS com `transaction_id`; aqui, OS já concluída (ou entregue já faturada) não
 * é gravada de novo.
 *
 * Ações que usam: `oficina_mecanica_os.concluir_servico` (em_execucao → pronto_retirada) e, via
 * `EntregarOsOficina`, `entregar`; `cacamba_manutencao.concluir` via `ConcluirServicoCacamba`.
 *
 * Tier 0 (ADR 0093): só mexe no próprio `$subject`, que o Service já conferiu ser da empresa do processo.
 */
final class ConcluirOsOficina implements SideEffectInterface
{
    public const MENSAGEM_SEM_CLIENTE = 'A OS está sem cliente: informe o cliente em Editar OS para concluir e cobrar.';

    /**
     * A conclusão geraria a venda e não há de quem cobrar? Mesma ordem do ServiceOrderObserver: cliente
     * da OS ou, na falta, o dono do veículo. OS já concluída ou já com venda não é bloqueada.
     */
    public static function faltaCliente(ServiceOrder $os): bool
    {
        return $os->transaction_id === null
            && (string) $os->status !== 'concluida'
            && ($os->contact_id ?? $os->vehicle?->contact_id) === null;
    }

    public function execute(Model $subject, array $payload = []): void
    {
        if (! $subject instanceof ServiceOrder) {
            throw new InvalidArgumentException(
                'ConcluirOsOficina: subject deve ser Modules\\OficinaAuto\\Entities\\ServiceOrder (recebido '
                . $subject::class . ')'
            );
        }

        $status = (string) $subject->status;

        if ($status === 'cancelada') {
            throw new InvalidActionForCurrentStageException(
                'A OS está com status Cancelada: reabra o status antes de concluir o serviço.'
            );
        }

        // Já concluída, ou entregue com a venda já gerada: nada a gravar (idempotente).
        if ($status === 'concluida' || ($status === 'entregue' && $subject->transaction_id !== null)) {
            return;
        }

        // [W] 2026-12-21: sem cliente a venda não nasce, então a OS não conclui. Aqui vale para todo
        // caminho do fluxo, inclusive a liberação do checklist pelo gerente.
        if (self::faltaCliente($subject)) {
            throw new InvalidActionForCurrentStageException(self::MENSAGEM_SEM_CLIENTE);
        }

        $subject->status = 'concluida';
        if ($subject->completed_at === null) {
            $subject->completed_at = now();
        }
        $subject->save(); // dispara o ServiceOrderObserver: venda derivada + baixa de estoque
    }
}

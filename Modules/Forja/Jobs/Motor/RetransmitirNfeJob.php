<?php

declare(strict_types=1);

namespace Modules\Forja\Jobs\Motor;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Acoes\RetransmitirNfeAcao;

/**
 * Retransmite a nota rejeitada depois do sim do dono no cartão (etapa 5 da tela única da Jana, chave
 * `janaSimCorrigirNfe`). Fica fora da transação do executor: a SEFAZ pode demorar, e uma nota autorizada
 * nunca pode ser desfeita por rollback. Recebe a empresa (Tier 0: sem sessão na fila) e tenta uma vez:
 * repetir é decisão de um cartão novo, não da fila.
 *
 * Fila do motor (`projectmgmt.motor.trabalho_longo_fila`, padrão `forja-motor`), drenada por worker
 * próprio no Kernel. Sem isto caía na `default`, que só é lida com `queue.backlog_worker_enabled`
 * (padrão false): o "sim" do dono ficava parado na tabela `jobs` e a nota nunca era retransmitida.
 */
class RetransmitirNfeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $businessId,
        public readonly int $tarefaId,
        public readonly int $emissaoId,
    ) {
        $this->onQueue((string) config('projectmgmt.motor.trabalho_longo_fila', 'forja-motor'));
    }

    public function handle(RetransmitirNfeAcao $acao): void
    {
        if ($this->businessId <= 0 || $this->tarefaId <= 0 || $this->emissaoId <= 0) {
            return;
        }
        $status = $acao->retransmitirAgora($this->businessId, $this->tarefaId, $this->emissaoId);
        Log::info('forja.motor.retransmitir_nfe', ['business_id' => $this->businessId, 'tarefa_id' => $this->tarefaId, 'nfe_emissao_id' => $this->emissaoId, 'status' => $status]);
    }
}

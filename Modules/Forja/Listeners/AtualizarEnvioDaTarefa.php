<?php

declare(strict_types=1);

namespace Modules\Forja\Listeners;

use App\Events\MensagemDoSistemaResolvida;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;

/**
 * Traz para a tarefa o que aconteceu com a mensagem depois da fila (US-FORJA-014).
 *
 * Saiu: `entrega` passa de `na_fila` a `enviada`. Não saiu: a tarefa vira `nao_enviada` com o motivo, e
 * com isso o cartão, a conversa, o limite de uma mensagem por cliente e o ganho medido deixam de
 * contar uma mensagem que ninguém recebeu.
 */
final class AtualizarEnvioDaTarefa
{
    /** Mensagem mais velha que isto não tem mais tarefa esperando. */
    private const DIAS = 15;

    public function handle(MensagemDoSistemaResolvida $e): void
    {
        if ($e->businessId <= 0 || ! Schema::hasTable('forja_motor_tarefas') || ! Schema::hasColumn('forja_motor_tarefas', 'execucao')) {
            return;
        }
        DB::transaction(function () use ($e): void {
            $tarefa = Tarefa::query()
                ->where('business_id', $e->businessId)
                ->where('executada_em', '>=', Carbon::now()->subDays(self::DIAS))
                ->where('execucao->mensagem_id', $e->messageId)
                ->lockForUpdate()
                ->first();
            $exec = $tarefa === null ? [] : ExecutorDeAcoes::json($tarefa->getAttribute('execucao'));
            if ($tarefa === null || ($exec['entrega'] ?? null) !== ExecutorDeAcoes::NA_FILA) {
                return;
            }
            $exec['entrega'] = $e->saiu ? 'enviada' : 'falhou';
            $exec['entrega_em'] = Carbon::now()->toIso8601String();
            if (! $e->saiu) {
                $exec['status'] = 'nao_enviada';
                $exec['motivo'] = $e->motivo ?? 'falha_envio';
            }
            Tarefa::query()->where('business_id', $e->businessId)->whereKey($tarefa->getKey())
                ->update(['execucao' => json_encode($exec, JSON_UNESCAPED_UNICODE)]);
        }, 3);
    }
}

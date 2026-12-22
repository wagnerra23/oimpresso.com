<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;

/**
 * O que se faz com um chamado: virar tarefa, fechar com motivo, reabrir ([W] 2026-12-22).
 *
 * Quem chama já conferiu a permissão e achou o chamado dentro do que a pessoa pode ver; aqui o
 * chamado é relido com trava, para dois cliques não criarem duas tarefas. O texto nunca muda.
 */
final class TriarChamado
{
    /** Projeto da Forja onde nascem as tarefas de chamado. */
    public const PROJETO = 'CHAM';

    /** Motivos de fechamento oferecidos na tela. */
    public const MOTIVOS = [
        'resolvido'       => 'Resolvido',
        'duplicado'       => 'Duplicado',
        'nao_vamos_fazer' => 'Não vamos fazer',
    ];

    public function __construct(private readonly TaskCrudService $tarefas) {}

    /**
     * Cria a tarefa na Forja e liga ao chamado. O clique do superadmin já é a decisão, e a tarefa
     * entra na fila; o de outra pessoa espera na mesa de Aprovações (ADR 0368).
     */
    public function virarTarefa(int $chamadoId, string $titulo, User $quem): string
    {
        return DB::transaction(function () use ($chamadoId, $titulo, $quem): string {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE]);

            // A Forja é vista por toda a equipe: a tarefa leva o número do chamado e a tela, nunca o
            // texto, o autor ou a empresa (pessoa identificada, LGPD Art. 7º).
            $tela = $chamado->getAttribute('tela');
            $tarefa = $this->tarefas->create([
                'project'       => self::PROJETO,
                'title'         => $titulo,
                'description'   => "Nasceu do chamado {$chamado->id}" . ($tela ? ", na tela {$tela}" : '')
                    . '. Leia o relato em Chamados (/voz-do-cliente).',
                'type'          => $chamado->getAttribute('tipo') === 'sugestao' ? 'task' : 'bug',
                'status'        => $quem->can('superadmin') ? 'todo' : McpTask::AWAITING_HUMAN,
                'labels'        => ['chamado'],
                'author'        => strtolower((string) ($quem->username ?? $quem->first_name ?? 'system')),
            ])['task_id'];

            $chamado->status = Sinal::STATUS_TRIADO;
            $chamado->triado_para_us = $tarefa;
            $this->gravar($chamado, $quem, SinalMovimento::VIROU_TAREFA, null);

            return $tarefa;
        });
    }

    public function fechar(int $chamadoId, string $motivo, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $motivo, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO]);
            $chamado->status = Sinal::STATUS_FECHADO;
            $this->gravar($chamado, $quem, SinalMovimento::FECHADO, self::MOTIVOS[$motivo]);
        });
    }

    /** Com tarefa ligada volta a Triado, para não nascer uma segunda tarefa do mesmo chamado. */
    public function reabrir(int $chamadoId, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_FECHADO]);
            $chamado->status = $chamado->triado_para_us ? Sinal::STATUS_TRIADO : Sinal::STATUS_PENDENTE;
            $this->gravar($chamado, $quem, SinalMovimento::REABERTO, null);
        });
    }

    /** A tarefa foi recusada ou cancelada na Forja: o chamado se solta dela e volta para a fila. */
    public function devolver(string $tarefa, ?string $motivo, ?User $quem): void
    {
        DB::transaction(function () use ($tarefa, $motivo, $quem): void {
            // SUPERADMIN: a decisão vem da Forja, fora da sessão da empresa dona do chamado; o alvo é
            // só o chamado ligado a esta tarefa.
            $chamados = Sinal::withoutGlobalScope('business_id')
                ->where('triado_para_us', $tarefa)->lockForUpdate()->get();

            foreach ($chamados as $chamado) {
                // O fechado continua fechado, mas sem apontar para uma tarefa morta.
                if ($chamado->status === Sinal::STATUS_TRIADO) {
                    $chamado->status = Sinal::STATUS_PENDENTE;
                }
                $this->gravar($chamado, $quem, SinalMovimento::TAREFA_RECUSADA, $motivo, soltar: true);
            }
        });
    }

    /** @param  list<string>  $situacoes */
    private function travar(int $id, array $situacoes): Sinal
    {
        // SUPERADMIN: o controller já achou o chamado dentro do que a pessoa pode ver; aqui é o
        // mesmo id, relido com trava.
        $chamado = Sinal::withoutGlobalScope('business_id')->lockForUpdate()->findOrFail($id);
        if (! in_array($chamado->status, $situacoes, true)) {
            throw new DomainException('Este chamado já mudou de situação. Confira a fila e tente de novo.');
        }

        return $chamado;
    }

    private function gravar(Sinal $chamado, ?User $quem, string $acao, ?string $motivo, bool $soltar = false): void
    {
        SinalMovimento::create([
            'business_id' => $chamado->business_id,
            'sinal_id'    => $chamado->id,
            'acao'        => $acao,
            'motivo'      => $motivo === null ? null : mb_substr($motivo, 0, 500),
            'tarefa'      => $chamado->triado_para_us,
            'user_id'     => $quem?->id,
            'autor_nome'  => $quem?->first_name,
        ]);

        if ($soltar) {
            $chamado->triado_para_us = null;
        }
        $chamado->triado_por = $quem?->id;
        $chamado->setAttribute('triado_em', now());
        $chamado->save();
    }
}

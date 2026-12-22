<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\Scopes\ScopeByBusiness;
use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;

/**
 * O caminho do chamado: aceitar, fechar com motivo, reabrir e acompanhar a tarefa ([W] 2026-12-22).
 *
 * Quem chama já conferiu a permissão e achou o chamado dentro do que a pessoa pode ver; aqui o
 * chamado é relido com trava, para dois cliques não criarem duas tarefas. O texto nunca muda.
 */
final class TriarChamado
{
    /** Projeto das tarefas de chamado; o número é o do chamado. */
    public const PROJETO = 'CHAM';

    /** Motivos de fechamento oferecidos na tela. */
    public const MOTIVOS = [
        'resolvido'       => 'Resolvido',
        'duplicado'       => 'Duplicado',
        'nao_vamos_fazer' => 'Não vamos fazer',
    ];

    public function __construct(private readonly TaskCrudService $tarefas) {}

    /**
     * Põe o chamado para andar com o mesmo número: o chamado 12 é a tarefa CHAM-12 (ADR 0507).
     *
     * O clique do superadmin já é a decisão, e o chamado vai para Em andamento; o de outra pessoa
     * espera em Aprovar (ADR 0368).
     */
    public function aceitar(int $chamadoId, string $titulo, User $quem): string
    {
        return DB::transaction(function () use ($chamadoId, $titulo, $quem): string {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE]);

            // Toda a equipe vê a tarefa: ela leva o número do chamado e a tela, nunca o texto, o
            // autor ou a empresa (pessoa identificada, LGPD Art. 7º).
            $tela = $chamado->getAttribute('tela');
            $tarefa = $this->tarefas->create([
                'project'       => self::PROJETO,
                'identifier'    => $this->numero($chamado),
                'title'         => $titulo,
                'description'   => "Chamado {$chamado->id}" . ($tela ? ", na tela {$tela}" : '')
                    . '. O relato está na Entrada (/voz-do-cliente).',
                'type'          => $chamado->getAttribute('tipo') === 'sugestao' ? 'task' : 'bug',
                'status'        => $quem->can('superadmin') ? 'todo' : McpTask::AWAITING_HUMAN,
                'labels'        => ['chamado'],
                'author'        => strtolower((string) ($quem->username ?? $quem->first_name ?? 'system')),
            ])['task_id'];

            $chamado->status = Sinal::STATUS_TRIADO;
            $chamado->triado_para_us = $tarefa;
            $this->gravar($chamado, $quem, SinalMovimento::ACEITO, null);

            return $tarefa;
        });
    }

    /** Só se fecha à mão o que está na Entrada: o aceito termina quando o trabalho termina. */
    public function fechar(int $chamadoId, string $motivo, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $motivo, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_PENDENTE]);
            $chamado->status = Sinal::STATUS_FECHADO;
            $this->gravar($chamado, $quem, SinalMovimento::FECHADO, self::MOTIVOS[$motivo]);
        });
    }

    /** Volta para a Entrada, solto da tarefa que já terminou. */
    public function reabrir(int $chamadoId, User $quem): void
    {
        DB::transaction(function () use ($chamadoId, $quem): void {
            $chamado = $this->travar($chamadoId, [Sinal::STATUS_FECHADO]);
            $chamado->status = Sinal::STATUS_PENDENTE;
            $this->gravar($chamado, $quem, SinalMovimento::REABERTO, null, soltar: true);
        });
    }

    /**
     * A tarefa mudou de situação e o chamado acompanha: recusada ou cancelada, volta para a Entrada
     * com o motivo; concluída, fecha; retomada depois disso, volta a andar.
     */
    public function acompanhar(string $tarefa, string $situacao, ?string $motivo, ?User $quem): void
    {
        DB::transaction(function () use ($tarefa, $situacao, $motivo, $quem): void {
            // O vínculo vem do histórico, não do código da tarefa: uma CHAM criada por fora não
            // pode mexer no chamado de mesmo número.
            // SUPERADMIN: a mudança vem da Forja ou do MCP, fora da sessão da empresa dona do
            // chamado; o alvo é só o chamado que foi aceito com esta tarefa.
            $id = SinalMovimento::withoutGlobalScope(ScopeByBusiness::class)
                ->where('tarefa', $tarefa)->where('acao', SinalMovimento::ACEITO)->value('sinal_id');
            // SUPERADMIN: mesma razão, o mesmo chamado.
            $chamado = $id ? Sinal::withoutGlobalScope('business_id')->lockForUpdate()->find($id) : null;
            if (! $chamado || ! in_array($chamado->triado_para_us, [null, $tarefa], true)) {
                return; // reaberto e aceito de novo: quem manda é a tarefa nova
            }

            $ligado = $chamado->triado_para_us === $tarefa;
            if ($situacao === 'cancelled' && $ligado) {
                $chamado->status = Sinal::STATUS_PENDENTE;
                $this->gravar($chamado, $quem, SinalMovimento::RECUSADO, $motivo, soltar: true);
            } elseif ($situacao === 'done' && $ligado && $chamado->status === Sinal::STATUS_TRIADO) {
                $chamado->status = Sinal::STATUS_FECHADO;
                $this->gravar($chamado, $quem, SinalMovimento::CONCLUIDO, null);
            } elseif (! in_array($situacao, McpTask::CLOSED_STATUSES, true) && $chamado->status !== Sinal::STATUS_TRIADO) {
                $chamado->status = Sinal::STATUS_TRIADO;
                $chamado->triado_para_us = $tarefa;
                $this->gravar($chamado, $quem, SinalMovimento::RETOMADO, null);
            }
        });
    }

    /** CHAM-12 na primeira vez; CHAM-12-2 quando o chamado volta e é aceito de novo. */
    private function numero(Sinal $chamado): string
    {
        $base = self::PROJETO . '-' . $chamado->id;
        for ($n = 1; ; $n++) {
            $numero = $n === 1 ? $base : "{$base}-{$n}";
            if (! McpTask::where('task_id', $numero)->exists()) {
                return $numero;
            }
        }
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

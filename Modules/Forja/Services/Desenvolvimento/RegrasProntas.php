<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpInboxNotification;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;
use Modules\Jana\Services\TaskRegistry\RegrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/**
 * "Quando a tarefa muda, faça isto": avisar alguém, trocar quem faz ou a prioridade, soltar quem
 * esperava por ela. A regra não manda mensagem para fora nem muda situação de tarefa.
 */
final class RegrasProntas
{
    /** Quem assina as mudanças feitas por regra. Mudança desta autoria não dispara regra. */
    public const AUTOR = 'regra';

    public const ACOES = ['avisar' => 'Avisar', 'quem' => 'Passar para', 'prioridade' => 'Mudar a prioridade para', 'avisar_travadas' => 'Avisar quem esperava por ela'];

    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly TaskCrudService $tarefas, private readonly PessoaDaTarefa $nomes) {}

    /** @param  array{nome: string, situacao: string, tipo?: ?string, acao: string, valor?: ?string, ligada?: bool}  $d */
    public function gravar(?int $id, array $d, User $quem): int
    {
        $this->pessoas->exigir($quem, 'decidir');
        if (! in_array($d['situacao'], McpTask::STATUSES, true) || ! isset(self::ACOES[$d['acao']])) {
            throw new DomainException('Escolha quando a regra vale e o que ela faz.');
        }
        $valor = $d['valor'] ?? null;
        $certo = match ($d['acao']) {
            'avisar_travadas' => true,
            'prioridade' => in_array($valor, McpTask::PRIORITIES, true),
            default => $this->pessoas->todas()->contains('usuario', $valor),
        };
        if (! $certo) {
            throw new DomainException($d['acao'] === 'prioridade' ? 'Escolha a prioridade.' : 'Escolha uma pessoa da equipe.');
        }
        $linha = [
            'nome' => $d['nome'], 'quando' => json_encode(['situacao' => $d['situacao'], 'tipo' => ($d['tipo'] ?? null) ?: null]),
            'entao' => json_encode(['acao' => $d['acao'], 'valor' => $valor]), 'ligada' => $d['ligada'] ?? false, 'user_id' => $quem->id, 'updated_at' => now(),
        ];
        if ($id !== null) {
            DB::table('forja_dev_regras')->where('id', $id)->update($linha);

            return $id;
        }

        return (int) DB::table('forja_dev_regras')->insertGetId($linha + ['created_at' => now()]);
    }

    public function apagar(int $id, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        DB::table('forja_dev_regras')->where('id', $id)->delete();
    }

    /** @return list<array<string, mixed>> */
    public function lista(): array
    {
        return DB::table('forja_dev_regras')->orderBy('id')->get()->map(fn (object $r): array => [
            'id' => (int) $r->id, 'nome' => $r->nome, 'ligada' => (bool) $r->ligada,
        ] + json_decode($r->quando, true) + json_decode($r->entao, true))->all();
    }

    public function aplicar(McpTask $tarefa): void
    {
        $ultimo = McpTaskEvent::where('task_id', $tarefa->task_id)->orderByDesc('id')->value('author');
        if ($ultimo === self::AUTOR) {
            return;
        }
        foreach ($this->lista() as $r) {
            if (! $r['ligada'] || $r['situacao'] !== $tarefa->status || ($r['tipo'] !== null && $r['tipo'] !== $tarefa->type)) {
                continue;
            }
            match ($r['acao']) {
                'avisar' => $this->avisar($this->nomes->id($r['valor']), $tarefa, "{$tarefa->task_id}: {$r['nome']}"),
                'quem' => RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa->task_id, ['owner' => $r['valor']], self::AUTOR)),
                'prioridade' => RegrasDaTarefa::comoSistema(fn () => $this->tarefas->update($tarefa->task_id, ['priority' => $r['valor']], self::AUTOR)),
                default => $this->avisarTravadas($tarefa),
            };
        }
    }

    private function avisarTravadas(McpTask $tarefa): void
    {
        $ids = DB::table('mcp_task_dependencies')->where('depends_on_task_id', $tarefa->task_id)->where('type', 'blocks')->pluck('task_id');
        foreach (McpTask::whereIn('task_id', $ids)->whereNotIn('status', McpTask::CLOSED_STATUSES)->get() as $t) {
            $this->avisar($this->nomes->id($t->owner), $t, "{$tarefa->task_id} terminou. {$t->task_id} já pode andar.");
        }
    }

    private function avisar(?int $user, McpTask $tarefa, string $texto): void
    {
        if ($user !== null) {
            McpInboxNotification::notify(userId: $user, type: 'status_changed', taskId: $tarefa->task_id, body: $texto);
        }
    }
}

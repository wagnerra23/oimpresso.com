<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskComment;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Services\TaskRegistry\EventoDaTarefa;
use Modules\Jana\Services\TaskRegistry\EsperaDoDono;
use Modules\Jana\Services\TaskRegistry\ExtrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\HistoricoSemDados;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/**
 * A tarefa pela tela da Equipe: criar, mudar, comentar, conferir e devolver.
 *
 * Toda gravação passa pelo TaskCrudService, que cobra os caminhos permitidos, o histórico e as
 * regras ligadas; aqui ficam quem pode e o que a tela mostra.
 */
final class TarefasDaEquipe
{
    /** Projeto das tarefas internas criadas pela tela. */
    public const PROJETO = 'DEV';

    /** O que cada tipo pede já escrito, para a tarefa nascer com o que falta perguntar. */
    public const MODELOS = [
        'bug'   => "O que acontece:\n\nPasso a passo para ver:\n1. \n\nO que deveria acontecer:\n",
        'task'  => "O que a pessoa consegue fazer depois:\n\nComo saber que deu certo:\n",
        'chore' => "O que muda por dentro:\n\nO que pode quebrar:\n",
    ];

    /** Como a tela chama cada campo de `mcp_tasks`. */
    public const NOMES = [
        'title' => 'Título', 'description' => 'Detalhes', 'status' => 'Situação', 'owner' => 'Quem faz', 'priority' => 'Prioridade', 'type' => 'O que é',
        'module' => 'Módulo', 'due_date' => 'Prazo da equipe', 'estimate_h' => 'Horas previstas', 'cycle_id' => 'Ciclo', 'parent_task_id' => 'Tarefa principal',
    ];

    /** Campos de `mcp_tasks` que só quem decide muda. */
    private const DE_QUEM_DECIDE = ['priority', 'due_date', 'cycle_id'];

    private const EXTRAS_DE_QUEM_DECIDE = ['prazo_cliente', 'gravidade', 'impacto', 'sensivel', 'titulo_publico', 'resultado_esperado', 'resultado_obtido'];

    public function __construct(
        private readonly TaskCrudService $tarefas,
        private readonly ExtrasDaTarefa $extras,
        private readonly PessoasDaEquipe $pessoas,
        private readonly PedidosDoCliente $pedidos,
    ) {}

    /** @param  array{titulo: string, detalhes?: ?string, tipo?: string, modulo?: ?string, quem?: ?string, prioridade?: string, prazo?: ?string, principal?: ?string, horas?: ?float}  $d */
    public function criar(array $d, User $quem): string
    {
        $this->pessoas->exigir($quem, 'fazer');
        $autor = PessoaDaTarefa::nome($quem);

        return DB::transaction(function () use ($d, $quem, $autor): string {
            // Com o papel separado, quem não decide propõe: a tarefa espera o dono (ADR 0368).
            $espera = (Recursos::ligado('papeis') && ! $this->pessoas->pode($quem, 'decidir'))
                || (Recursos::ligado('so_dono_decide') && ! $quem->can('superadmin'));
            $id = $this->tarefas->create([
                'project'        => self::PROJETO,
                'title'          => $d['titulo'],
                'description'    => ($d['detalhes'] ?? null) ?: null,
                'type'           => $d['tipo'] ?? 'task',
                'priority'       => $d['prioridade'] ?? 'p2',
                'status'         => $espera ? McpTask::AWAITING_HUMAN : 'todo',
                'estimate_h'     => $d['horas'] ?? null,
                'due_date'       => ($d['prazo'] ?? null) ?: null,
                'parent_task_id' => isset($d['principal']) ? $this->achar($d['principal'])->id : null,
                'author'         => $autor,
            ])['task_id'];
            // Depois de criar: na criação, `module` com SPEC no git geraria uma US em vez da tarefa; e o
            // responsável entra por aqui para receber o aviso.
            $depois = array_filter(['module' => $d['modulo'] ?? null, 'owner' => $d['quem'] ?? null]);
            if ($depois !== []) {
                $this->tarefas->update($id, $depois, $autor);
            }

            return $id;
        });
    }

    /** Textos que a pessoa reescreve inteiros: gravar por cima do que outra acabou de escrever apaga o trabalho dela. */
    public const TEXTOS = ['title', 'description', 'como_testado', 'resultado_esperado', 'resultado_obtido', 'titulo_publico'];

    /**
     * @param  array<string, mixed>  $campos  de `mcp_tasks` e de ExtrasDaTarefa, juntos
     * @param  array<string, mixed>  $vistos  o valor de cada campo quando a pessoa abriu; se outra pessoa mudou de lá para cá, recusa
     */
    public function mudar(string $id, array $campos, User $quem, array $vistos = []): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $extras = array_intersect_key($campos, ExtrasDaTarefa::CAMPOS);
        $campos = array_diff_key($campos, $extras);
        if (array_intersect_key($campos, array_flip(self::DE_QUEM_DECIDE)) || array_intersect_key($extras, array_flip(self::EXTRAS_DE_QUEM_DECIDE))) {
            $this->pessoas->exigir($quem, 'decidir');
        }
        $tarefa = $this->achar($id);
        if (isset($campos['status']) && ! EsperaDoDono::podeDecidir((string) $tarefa->status, $quem)) {
            throw new DomainException(EsperaDoDono::AVISO);
        }
        DB::transaction(function () use ($tarefa, $campos, $extras, $quem, $vistos): void {
            $this->ninguemMudou($tarefa->task_id, $campos + $extras, $vistos);
            $prazoMudou = array_key_exists('prazo_cliente', $extras)
                && ($extras['prazo_cliente'] ?: null) !== ($this->extras->de($tarefa->task_id)['prazo_cliente'] ?? null);
            if ($extras !== []) {
                $this->extras->gravar($tarefa->task_id, $extras, $quem);
            }
            if ($campos !== []) {
                $this->tarefas->update($tarefa->task_id, $campos, PessoaDaTarefa::nome($quem));
            }
            if ($prazoMudou && Recursos::ligadoEmAlgum('cliente_prazo')) {
                $this->pedidos->avisarPrazo($tarefa->task_id, Recursos::empresas('cliente_prazo'));
            }
        });
    }

    public function comentar(string $id, string $texto, User $quem): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $this->tarefas->comment($this->achar($id)->task_id, $texto, PessoaDaTarefa::nome($quem));
    }

    /** Outra pessoa conferiu e está bom: termina. */
    public function conferir(string $id, User $quem): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $tarefa = $this->achar($id);
        if ($tarefa->status !== 'review') {
            throw new DomainException('Esta tarefa não está em conferência.');
        }
        DB::transaction(function () use ($tarefa, $quem): void {
            $this->extras->conferida($tarefa->task_id, $quem);
            $prova = $this->extras->de($tarefa->task_id)['como_testado'] ?? null;
            $this->tarefas->update($tarefa->task_id, array_filter([
                'acceptance_ref' => $tarefa->acceptance_ref ?: ($prova ? mb_substr($prova, 0, 180) : null),
            ]) + ['status' => 'done'], PessoaDaTarefa::nome($quem));
        });
    }

    /** Conferiu e falta algo: volta para quem fez, com o motivo no comentário. */
    public function devolver(string $id, string $motivo, User $quem): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $tarefa = $this->achar($id);
        DB::transaction(function () use ($tarefa, $motivo, $quem): void {
            $autor = PessoaDaTarefa::nome($quem);
            $this->tarefas->comment($tarefa->task_id, "Devolvida: {$motivo}", $autor);
            $this->tarefas->update($tarefa->task_id, ['status' => 'doing'], $autor);
            $this->extras->devolvida($tarefa->task_id, $motivo);
        });
    }

    public function aprovar(string $id, User $quem): int
    {
        $this->pessoas->exigir($quem, 'decidir');
        $tarefa = $this->achar($id);

        return DB::transaction(function () use ($tarefa, $quem): int {
            $novo = DB::table('mcp_task_aprovacoes')->insertOrIgnore(['task_id' => $tarefa->task_id, 'user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
            if ($novo) {
                EventoDaTarefa::log(taskId: $tarefa->task_id, eventType: 'field_updated', author: PessoaDaTarefa::nome($quem), note: 'Aprovou a mudança sensível');
            }

            return DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa->task_id)->count();
        });
    }

    /**
     * Muda várias de uma vez. Cada uma vale por si: a que não pode mudar volta com o motivo.
     *
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $campos
     * @return array{mudadas: int, recusadas: array<string, string>}
     */
    public function mudarVarias(array $ids, array $campos, User $quem): array
    {
        $recusadas = [];
        foreach (array_unique($ids) as $id) {
            try {
                $this->mudar($id, $campos, $quem);
            } catch (\RuntimeException|DomainException $e) {
                $recusadas[$id] = $e->getMessage();
            }
        }

        return ['mudadas' => count(array_unique($ids)) - count($recusadas), 'recusadas' => $recusadas];
    }

    /** @return array<string, mixed>  tudo o que a gaveta mostra */
    public function detalhe(string $id): array
    {
        $t = $this->achar($id);
        $extras = $this->extras->de($t->task_id);
        $pedidos = $this->pedidos->porTarefa([$t->task_id])[$t->task_id] ?? null;
        $gente = $this->pessoas->todas();
        $versao = DB::table('forja_dev_versao_tarefas as vt')->join('forja_dev_versoes as v', 'v.id', '=', 'vt.versao_id')
            ->where('vt.task_id', $t->task_id)->orderByDesc('v.id')->first(['v.produto', 'v.numero', 'v.situacao', 'v.publicada_em']);
        $aprovacoes = DB::table('mcp_task_aprovacoes')->where('task_id', $t->task_id)->pluck('user_id');

        return [
            'id'          => $t->task_id,
            'numero'      => $t->getDisplayIdAttribute(),
            'titulo'      => $t->title,
            'detalhes'    => $t->description,
            'tipo'        => $t->type,
            'situacao'    => $t->status,
            'pode_ir'     => McpTask::TRANSITIONS[$t->status],
            'prioridade'  => $t->priority,
            'modulo'      => $t->module,
            'quem'        => $t->owner,
            'quem_nome'   => $this->pessoas->chama($t->owner),
            'dono_saiu'   => $this->pessoas->saiu($t->owner),
            'prazo'       => $t->due_date?->toDateString(),
            'horas'       => $t->estimate_h === null ? null : (float) $t->estimate_h,
            'extras'      => array_intersect_key($extras, ExtrasDaTarefa::CAMPOS + ['devolvida_motivo' => 1]),
            'conferida'   => isset($extras['conferida_por']) ? ($gente->get((int) $extras['conferida_por'])['nome'] ?? 'Outra pessoa') : null,
            'aprovacoes'  => $aprovacoes->map(fn ($u) => $gente->get((int) $u)['nome'] ?? 'Outra pessoa')->all(),
            // A mesma conta da fila: quem pediu e quem apoiou pelo plano.
            'clientes'    => count(array_unique([...($pedidos['empresas'] ?? []), ...DB::table('forja_dev_apoios')->where('task_id', $t->task_id)->pluck('business_id')->map(intval(...))->all()])),
            'pedidos'     => $pedidos['pedidos'] ?? 0,
            'versao'      => $versao === null ? null : (array) $versao,
            'notas'       => DB::table('forja_dev_avaliacoes')->where('task_id', $t->task_id)->orderByDesc('updated_at')->limit(20)->get(['nota', 'texto'])->all(),
            'horas_feitas' => round((int) DB::table('forja_dev_horas')->where('task_id', $t->task_id)->sum('minutos') / 60, 1),
            'travada_por' => McpTask::openBlockers($this->dependeDe($t), McpTask::statusMapFor($this->dependeDe($t))),
            'subtarefas'  => McpTask::where('parent_task_id', $t->id)->orderBy('id')->get(['task_id', 'title', 'status'])->toArray(),
            'codigo'      => DB::table('mcp_git_links')->where('task_id', $t->task_id)->orderByDesc('id')->limit(10)
                ->get(['action', 'pr_number', 'branch', 'occurred_at'])->all(),
            'comentarios' => McpTaskComment::where('task_id', $t->task_id)->orderBy('id')->get(['author', 'body', 'created_at'])
                // A hora daqui: o formato padrão do modelo sairia na hora de Londres.
                ->map(fn (McpTaskComment $c): array => ['author' => $this->pessoas->chama($c->author), 'body' => $c->body, 'created_at' => $c->created_at?->toDateTimeString()])->all(),
            'historico'   => HistoricoSemDados::ler($t->task_id, McpTaskEvent::where('task_id', $t->task_id)->where('event_type', '!=', 'commented')->orderByDesc('id')->limit(60)
                ->get())->map(fn (McpTaskEvent $e): array => $this->noHistorico($e))->all(),
        ];
    }

    public function depender(string $id, string $de, User $quem): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $a = $this->achar($id);
        $b = $this->achar($de);
        DB::transaction(function () use ($a, $b, $quem): void {
            // Relê com a linha presa: a lista lida antes já pode ter outra dependência. Sempre na mesma
            // ordem, para dois pedidos cruzados não se prenderem.
            $presas = McpTask::whereIn('id', [$a->id, $b->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $a = $presas[$a->id];
            if (in_array($a->task_id, $this->cadeia($b), true)) {
                throw new DomainException('Uma já espera a outra: as duas ficariam travadas.');
            }
            $this->tarefas->link($a->task_id, $b->task_id, 'blocks', PessoaDaTarefa::nome($quem));
            // A lista e o quadro leem daqui o cadeado.
            $a->forceFill(['blocked_by' => array_values(array_unique([...($a->blocked_by ?? []), $b->task_id]))])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $campos
     * @param  array<string, mixed>  $vistos
     */
    private function ninguemMudou(string $id, array $campos, array $vistos): void
    {
        $confere = array_intersect_key($vistos, $campos);
        if ($confere === []) {
            return;
        }
        $agora = McpTask::where('task_id', $id)->lockForUpdate()->firstOrFail();
        $extras = $this->extras->de($id);
        $texto = static fn (mixed $v): string => $v instanceof CarbonInterface ? $v->toDateString() : (is_bool($v) ? (string) (int) $v : str_replace("\r\n", "\n", trim((string) $v)));
        foreach ($confere as $campo => $visto) {
            $valor = array_key_exists($campo, ExtrasDaTarefa::CAMPOS) ? ($extras[$campo] ?? null) : $agora->getAttribute($campo);
            if ($texto($valor) === $texto($visto) || $texto($valor) === $texto($campos[$campo]) || (is_numeric($valor) && is_numeric($visto) && (float) $valor === (float) $visto)) {
                continue;
            }
            $nome = ExtrasDaTarefa::CAMPOS[$campo] ?? self::NOMES[$campo] ?? $campo;
            $quem = McpTaskEvent::where('task_id', $id)->whereIn('note', ["Campo '{$campo}' atualizado via tasks-update", $nome])->orderByDesc('id')->value('author');
            throw new DomainException(($quem ? "{$this->pessoas->chama($quem)} mudou" : 'Alguém mudou') . " \"{$nome}\" enquanto você escrevia. Feche e abra a tarefa para ver o que está gravado; copie antes o seu texto.");
        }
    }

    public function achar(string $id): McpTask
    {
        return McpTask::where('task_id', $id)->orWhere('identifier', $id)->first()
            ?? throw new DomainException("Não achei a tarefa {$id}.");
    }

    /** @return array<string, mixed>  o que mudou, com o nome que a tela dá ao campo */
    private function noHistorico(McpTaskEvent $e): array
    {
        $outra = preg_match('/^Linked \w+ (\S+)$/', (string) $e->note, $l) ? $l[1] : null;
        $campo = preg_match("/^Campo '(\w+)' atualizado/", (string) $e->note, $m) ? $m[1] : null;

        $gente = $campo === 'owner' || $e->event_type === 'assigned';

        return [
            'event_type' => $e->event_type, 'from_value' => $gente ? $this->pessoas->chama($e->from_value) : $e->from_value,
            'to_value' => $gente ? $this->pessoas->chama($e->to_value) : $e->to_value, 'author' => $this->pessoas->chama($e->author), 'note' => $outra ? "disse que esta espera a {$outra}" : $e->note, 
            // `occurred_at` antigo foi gravado pelo relógio do banco, que pode estar em outro fuso.
            'occurred_at' => ($e->created_at ?? $e->occurred_at)?->toDateTimeString(),
            'campo' => $campo ? (self::NOMES[$campo] ?? null) : (in_array($e->note, ExtrasDaTarefa::CAMPOS, true) ? $e->note : null),
            'texto_antes' => $e->getAttribute('texto_antes'),
        ];
    }

    /** @return list<string> */
    private function dependeDe(McpTask $t): array
    {
        $ligadas = DB::table('mcp_task_dependencies')->where('task_id', $t->task_id)->where('type', 'blocks')->pluck('depends_on_task_id')->all();

        return array_values(array_unique([...($t->blocked_by ?? []), ...$ligadas]));
    }

    /** @return list<string>  a tarefa e tudo de que ela depende */
    private function cadeia(McpTask $t): array
    {
        $vistas = [];
        $fila = [$t->task_id];
        while (($atual = array_shift($fila)) !== null && count($vistas) < 200) {
            if (in_array($atual, $vistas, true)) {
                continue;
            }
            $vistas[] = $atual;
            array_push($fila, ...DB::table('mcp_task_dependencies')->where('task_id', $atual)->where('type', 'blocks')->pluck('depends_on_task_id')->all());
        }

        return $vistas;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\EsqueceQuemPediu;
use App\Contracts\Tarefas\PedidosDoCliente;
use App\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\HistoricoSemDados;

/**
 * O que quem usa o sistema vê do trabalho: o plano que o dono escolheu mostrar, o próprio apoio e a
 * própria nota. Número interno, quem faz, prioridade e o nome de outra empresa nunca passam daqui.
 */
final class LadoDoCliente implements EsqueceQuemPediu
{
    public function __construct(private readonly PedidosDoCliente $pedidos) {}

    /** @return list<array{id: int, titulo: string, situacao: string, prazo: ?string, apoiei: bool}> */
    public function plano(User $pessoa): array
    {
        $meus = DB::table('forja_dev_apoios')->where('user_id', $pessoa->id)->pluck('task_id')->flip();

        $itens = DB::table('mcp_task_extras as x')->join('mcp_tasks as t', 't.task_id', '=', 'x.task_id')
            ->whereNotNull('x.titulo_publico')->whereNotIn('t.status', ['cancelled', McpTask::AWAITING_HUMAN])
            ->where(fn ($q) => $q->where('t.status', '!=', 'done')->orWhere('t.completed_at', '>=', now()->subDays(60)))
            ->orderByRaw("FIELD(t.status, 'doing', 'review', 'blocked', 'todo', 'backlog', 'done')")->orderBy('x.id')->limit(60)
            ->get(['x.id', 'x.titulo_publico', 'x.prazo_cliente', 't.task_id', 't.status']);
        // Pronto é quando chegou a esta empresa: a versão desfeita, ou solta só para outras, ainda não é.
        $versao = DB::table('forja_dev_versao_tarefas as vt')->join('forja_dev_versoes as v', 'v.id', '=', 'vt.versao_id')
            ->whereIn('vt.task_id', $itens->where('status', 'done')->pluck('task_id'))->orderBy('v.id')->get(['vt.task_id', 'v.situacao', 'v.empresas'])->keyBy('task_id');
        $chegou = static function (string $tarefa) use ($versao, $pessoa): bool {
            $v = $versao->get($tarefa);

            return $v === null || ($v->situacao === 'publicada' && ($v->empresas === null || in_array((int) $pessoa->business_id, array_map(intval(...), json_decode($v->empresas, true) ?: []), true)));
        };

        return $itens->map(fn (object $t): array => [
                'id' => (int) $t->id, 'titulo' => $t->titulo_publico,
                'situacao' => match ($t->status) {
                    'done' => $chegou($t->task_id) ? 'Pronto' : 'Em andamento', 'doing', 'review', 'blocked' => 'Em andamento', default => 'Planejado',
                },
                'prazo' => $t->prazo_cliente, 'apoiei' => $meus->has($t->task_id),
            ])->all();
    }

    /** Apoiar o que já está no plano, em vez de abrir outro pedido. De novo, tira o apoio. */
    public function apoiar(int $item, User $pessoa): bool
    {
        // Só o que esta pessoa vê no plano, e que ainda não chegou a ela.
        $visto = collect($this->plano($pessoa))->firstWhere('id', $item);
        $tarefa = $visto === null || $visto['situacao'] === 'Pronto' ? throw new DomainException('Este item saiu do plano.')
            : (string) DB::table('mcp_task_extras')->where('id', $item)->value('task_id');
        if (DB::table('forja_dev_apoios')->where('task_id', $tarefa)->where('user_id', $pessoa->id)->delete() > 0) {
            return false;
        }
        DB::table('forja_dev_apoios')->insertOrIgnore(['business_id' => (int) $pessoa->business_id, 'task_id' => $tarefa, 'user_id' => $pessoa->id, 'created_at' => now(), 'updated_at' => now()]);

        return true;
    }

    /** Só quem pediu, e só depois de pronto, diz se ficou bom. Vale a última nota. */
    public function avaliar(string $tarefa, int $nota, ?string $texto, User $pessoa): void
    {
        if (! $this->pedidos->pediu($tarefa, $pessoa) || McpTask::where('task_id', $tarefa)->value('status') !== 'done') {
            throw new DomainException('Este chamado ainda não terminou.');
        }
        DB::table('forja_dev_avaliacoes')->updateOrInsert(['task_id' => $tarefa, 'user_id' => $pessoa->id], [
            'business_id' => (int) $pessoa->business_id, 'nota' => max(1, min(5, $nota)), 'texto' => $texto === null ? null : mb_substr($texto, 0, 300), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Onde a equipe pode ter escrito de quem relatou, com o que cabe em cada coluna. */
    private const TEXTOS_DA_TAREFA = [
        'mcp_tasks' => ['title' => 250, 'description' => null, 'acceptance_ref' => 500, 'custom_fields' => null],
        'mcp_task_extras' => ['como_testado' => null, 'devolvida_motivo' => 500, 'titulo_publico' => 160, 'resultado_esperado' => 500, 'resultado_obtido' => 500],
        'mcp_task_comments' => ['body' => null],
        'mcp_git_links' => ['message' => null],
        'forja_dev_defeitos' => ['o_que_houve' => null, 'o_que_evita' => null],
        'forja_dev_horas' => ['nota' => 200],
    ];

    /**
     * A nota fica, sem dono e sem dado da pessoa. Em tudo o que a equipe escreveu na tarefa sai o que diz
     * quem é a pessoa. O histórico é auditoria e não muda; dali em diante ele é mostrado sem os textos
     * ({@see HistoricoSemDados}).
     */
    public function daTarefa(string $tarefa, ?int $pessoa, Closure $limpar): void
    {
        if ($pessoa !== null) {
            foreach (DB::table('forja_dev_avaliacoes')->where('task_id', $tarefa)->where('user_id', $pessoa)->get(['id', 'texto']) as $n) {
                DB::table('forja_dev_avaliacoes')->where('id', $n->id)->update(['user_id' => null, 'texto' => $limpar($n->texto)]);
            }
            DB::table('forja_dev_apoios')->where('task_id', $tarefa)->where('user_id', $pessoa)->delete();
        }
        $t = McpTask::where('task_id', $tarefa)->lockForUpdate()->first();
        if ($t === null) {
            return;
        }
        foreach (self::TEXTOS_DA_TAREFA as $tabela => $colunas) {
            foreach (DB::table($tabela)->where('task_id', $tarefa)->get(['id', ...array_keys($colunas)]) as $linha) {
                $novo = [];
                foreach ($colunas as $coluna => $cabe) {
                    $era = $linha->{$coluna};
                    if ($era === null || $era === '') {
                        continue;
                    }
                    $limpo = $coluna === 'custom_fields' ? self::nosTextos($era, $limpar) : (string) $limpar($era);
                    if ($limpo !== $era) {
                        $novo[$coluna] = $cabe === null ? $limpo : mb_substr($limpo, 0, $cabe);
                    }
                }
                if ($novo !== []) {
                    DB::table($tabela)->where('id', $linha->id)->update($novo);
                }
            }
        }
        HistoricoSemDados::marcar($tarefa);
    }

    /** Dentro do JSON só os textos mudam: um número trocado por palavra quebraria o campo. */
    private static function nosTextos(string $json, Closure $limpar): string
    {
        $campos = json_decode($json, true);
        if (! is_array($campos)) {
            return $json;
        }
        $limpos = $campos;
        array_walk_recursive($limpos, static function (mixed &$v) use ($limpar): void {
            $v = is_string($v) ? $limpar($v) : $v;
        });

        return $limpos === $campos ? $json : (string) json_encode($limpos, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  list<string>  $tarefas
     * @return array<string, int>  a nota que esta pessoa já deu
     */
    public function minhasNotas(array $tarefas, User $pessoa): array
    {
        return DB::table('forja_dev_avaliacoes')->where('user_id', $pessoa->id)->whereIn('task_id', $tarefas)->pluck('nota', 'task_id')->map(intval(...))->all();
    }
}

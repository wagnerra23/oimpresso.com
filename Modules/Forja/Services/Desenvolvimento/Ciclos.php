<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\FechaCiclo;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpCycleGoal;
use Modules\Jana\Entities\Mcp\McpProject;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;
use Modules\Jana\Services\TaskRegistry\RegrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/** O ciclo de trabalho: o que entra, se cabe na equipe, quanto falta por dia e quanto a equipe entrega. */
final class Ciclos implements FechaCiclo
{
    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly TaskCrudService $tarefas) {}

    /** @param  array{nome: string, de: string, ate: string, meta: string, projeto?: ?string, metas?: list<string>}  $d */
    public function abrir(array $d, User $quem): int
    {
        $this->pessoas->exigir($quem, 'decidir');
        if ($d['ate'] <= $d['de']) {
            throw new DomainException('O fim do ciclo precisa ser depois do começo.');
        }

        return DB::transaction(function () use ($d, $quem): int {
            $projeto = McpProject::where('key', $d['projeto'] ?? TarefasDaEquipe::PROJETO)->lockForUpdate()->first()
                ?? throw new DomainException('Escolha a equipe do ciclo.');
            // Um ativo por equipe: com um andando, o novo fica planejado e começa quando este fechar.
            $andando = McpCycle::where('project_id', $projeto->id)->where('status', 'active')->exists();
            $n = McpCycle::withTrashed()->where('project_id', $projeto->id)->count() + 1;
            while (McpCycle::withTrashed()->where('project_id', $projeto->id)->where('key', "CICLO-{$n}")->exists()) {
                $n++;
            }
            $ciclo = McpCycle::create([
                'project_id' => $projeto->id, 'key' => "CICLO-{$n}", 'name' => $d['nome'], 'start_date' => $d['de'], 'end_date' => $d['ate'],
                'goal' => $d['meta'], 'status' => $andando ? 'planning' : 'active', 'owner_user_id' => $quem->id,
            ]);
            foreach (array_values(array_filter($d['metas'] ?? [])) as $i => $meta) {
                McpCycleGoal::create(['cycle_id' => $ciclo->id, 'description' => $meta, 'status' => 'open', 'sort_order' => $i]);
            }

            return (int) $ciclo->id;
        });
    }

    /** @param  list<string>  $ids */
    public function escolher(int $ciclo, array $ids, bool $entra, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        $c = McpCycle::where('status', '!=', 'closed')->find($ciclo) ?? throw new DomainException('Este ciclo já fechou.');
        foreach ($ids as $id) {
            $this->tarefas->update($id, ['cycle_id' => $entra ? $c->id : null], PessoaDaTarefa::nome($quem));
        }
    }

    /**
     * Fecha o ciclo. O que sobrou vai para o próximo, ou fica sem ciclo, e o fechamento guarda a lista.
     *
     * @param  array{bom?: ?string, ruim?: ?string}  $conversa
     * @return array{entregues: int, sobraram: int}
     */
    public function fechar(int $ciclo, ?int $proximo, array $conversa, User $quem): array
    {
        $this->pessoas->exigir($quem, 'decidir');

        return $this->encerrar($ciclo, $proximo, $conversa, PessoaDaTarefa::nome($quem));
    }

    /**
     * O ciclo que venceu e ninguém fechou: a noite fecha, leva o que sobrou para o próximo aberto da mesma
     * equipe e começa o próximo. Sem próximo, a sobra volta para a fila, sem ciclo.
     */
    public function vencido(int $ciclo): array
    {
        $c = McpCycle::findOrFail($ciclo);
        $proximo = McpCycle::where('project_id', $c->project_id)->where('id', '!=', $c->id)->where('status', '!=', 'closed')
            ->where('end_date', '>=', now()->toDateString())->orderBy('start_date')->value('id');

        return RegrasDaTarefa::comoSistema(fn (): array => $this->encerrar($ciclo, $proximo === null ? null : (int) $proximo, [], 'sistema', sozinho: true));
    }

    /**
     * @param  array{bom?: ?string, ruim?: ?string}  $conversa
     * @return array{entregues: int, sobraram: int}
     */
    private function encerrar(int $ciclo, ?int $proximo, array $conversa, string $autor, bool $sozinho = false): array
    {
        return DB::transaction(function () use ($ciclo, $proximo, $conversa, $autor, $sozinho): array {
            $c = McpCycle::where('status', '!=', 'closed')->lockForUpdate()->find($ciclo) ?? throw new DomainException('Este ciclo já fechou.');
            if ($proximo !== null && ! McpCycle::where('id', $proximo)->where('id', '!=', $c->id)->where('project_id', $c->project_id)->where('status', '!=', 'closed')->exists()) {
                throw new DomainException('Escolha um ciclo aberto da mesma equipe.');
            }
            $dentro = McpTask::where('cycle_id', $c->id)->where('status', '!=', 'cancelled')->get();
            $sobra = $dentro->where('status', '!=', 'done');
            foreach ($sobra as $t) {
                $this->tarefas->update($t->task_id, ['cycle_id' => $proximo], $autor);
            }
            if ($proximo !== null && $c->status === 'active') {
                McpCycle::where('id', $proximo)->update(['status' => 'active']);
            }
            $r = ['entregues' => $dentro->count() - $sobra->count(), 'sobraram' => $sobra->count()];
            $c->update(['status' => 'closed', 'retro' => $r + [
                'horas'    => round((float) $dentro->where('status', 'done')->sum('estimate_h'), 1),
                'sobra'    => $sobra->pluck('task_id')->values()->all(),
                'proximo'  => $proximo,
                'sucessos' => array_filter([$conversa['bom'] ?? null]),
                'falhas'   => array_filter([$conversa['ruim'] ?? null]),
            ] + ($sozinho ? ['auto_closed' => true, 'auto_closed_at' => now()->toIso8601String()] : [])]);

            return $r;
        });
    }

    public function marcarMeta(int $meta, string $situacao, ?string $resultado, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        McpCycleGoal::findOrFail($meta)->update(['status' => $situacao, 'achieved_value' => $resultado]);
    }

    /** Liga a tarefa à meta que ela ajuda, dentro do mesmo ciclo. */
    public function ligarMeta(string $tarefa, ?int $meta, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        $t = McpTask::where('task_id', $tarefa)->firstOrFail();
        if ($meta !== null && ! McpCycleGoal::where('id', $meta)->where('cycle_id', $t->cycle_id)->exists()) {
            throw new DomainException('A meta é de outro ciclo.');
        }
        $campos = is_array($t->custom_fields) ? $t->custom_fields : [];
        $campos['meta_do_ciclo'] = $meta;
        $this->tarefas->update($t->task_id, ['custom_fields' => array_filter($campos, static fn ($v): bool => $v !== null)], PessoaDaTarefa::nome($quem));
    }

    /** @return array<string, mixed>|null */
    public function painel(int $id): ?array
    {
        $c = McpCycle::find($id);
        if ($c === null) {
            return null;
        }
        $de = CarbonImmutable::parse($c->start_date)->startOfDay();
        $ate = CarbonImmutable::parse($c->end_date)->endOfDay();
        $tarefas = McpTask::where('cycle_id', $c->id)->where('status', '!=', 'cancelled')->orderBy('id')->get();
        $manutencao = DB::table('mcp_task_extras')->whereIn('task_id', $tarefas->pluck('task_id'))->where('manutencao', true)->pluck('task_id');
        $horas = $this->horas($tarefas);
        $cabe = array_sum($this->pessoas->horasEntre($de, $ate, $this->daEquipe((int) $c->project_id)));
        $pctManutencao = Recursos::ajuste('manutencao_pct');

        return [
            'id' => (int) $c->id, 'nome' => $c->name ?: $c->key, 'meta' => $c->goal, 'situacao' => $c->status,
            'de' => $de->toDateString(), 'ate' => $ate->toDateString(),
            'cabe' => $cabe, 'previsto' => $horas, 'sem_previsao' => $tarefas->whereNull('estimate_h')->count(),
            'passa' => $cabe > 0 && $horas > $cabe,
            'manutencao' => ['reservado' => round($cabe * $pctManutencao / 100, 1), 'usado' => $this->horas($tarefas->whereIn('task_id', $manutencao))],
            'tarefas' => $tarefas->map(fn (McpTask $t): array => [
                'id' => $t->task_id, 'titulo' => $t->title, 'situacao' => $t->status, 'quem' => $this->pessoas->chama($t->owner), 'horas' => $t->estimate_h === null ? null : (float) $t->estimate_h,
                'meta' => $t->custom_fields['meta_do_ciclo'] ?? null,
            ])->values()->all(),
            'metas' => McpCycleGoal::where('cycle_id', $c->id)->orderBy('sort_order')->get()->map(function (McpCycleGoal $g) use ($tarefas): array {
                $dela = $tarefas->filter(fn (McpTask $t): bool => (int) ($t->custom_fields['meta_do_ciclo'] ?? 0) === (int) $g->id);

                return ['id' => (int) $g->id, 'texto' => $g->description, 'situacao' => $g->status, 'resultado' => $g->achieved_value,
                    'tarefas' => $dela->count(), 'prontas' => $dela->where('status', 'done')->count()];
            })->all(),
            'dias' => $this->diaADia($tarefas, $de, $ate),
            'fim' => $c->status === 'closed' ? $this->fim((array) $c->retro) : null,
        ];
    }

    /**
     * Como o ciclo terminou: o que foi entregue, para onde foi a sobra e o que a equipe escreveu.
     *
     * @param  array<string, mixed>  $r
     * @return array{entregues: int, sobraram: int, proximo: ?string, bom: ?string, ruim: ?string}
     */
    private function fim(array $r): array
    {
        $texto = static fn (string $k): ?string => implode("\n", array_filter((array) ($r[$k] ?? []), is_string(...))) ?: null;

        return ['entregues' => (int) ($r['entregues'] ?? 0), 'sobraram' => (int) ($r['sobraram'] ?? 0),
            'proximo' => empty($r['proximo']) ? null : McpCycle::where('id', $r['proximo'])->value('name'), 'bom' => $texto('sucessos'), 'ruim' => $texto('falhas')];
    }

    /**
     * Quanto a equipe entrega por ciclo, na média dos últimos fechados.
     *
     * @return array{ciclos: list<array{nome: string, tarefas: int, horas: float}>, tarefas: float, horas: float}
     */
    public function ritmo(?int $projeto = null, int $quantos = 3): array
    {
        $ciclos = McpCycle::where('status', 'closed')->when($projeto, fn ($q) => $q->where('project_id', $projeto))->orderByDesc('end_date')->limit($quantos)->get()
            ->map(function (McpCycle $c): array {
                $feitas = McpTask::where('cycle_id', $c->id)->where('status', 'done')->get();

                return ['nome' => $c->name ?: $c->key, 'tarefas' => $feitas->count(), 'horas' => $this->horas($feitas)];
            });

        return ['ciclos' => $ciclos->reverse()->values()->all(), 'tarefas' => round((float) $ciclos->avg('tarefas'), 1), 'horas' => round((float) $ciclos->avg('horas'), 1)];
    }

    /**
     * Os ciclos abertos de todas as equipes, com o que cada um espera de fora.
     *
     * @return list<array{id: int, nome: string, equipe: string, situacao: string, de: string, ate: string, meta: ?string, tarefas: int, prontas: int, espera: list<array{id: string, titulo: string, de: string, de_titulo: string, de_equipe: string, de_situacao: string}>}>
     */
    public function planos(): array
    {
        $equipes = DB::table('forja_dev_equipes')->get()->flatMap(fn (object $e): array => array_fill_keys(json_decode((string) $e->projetos, true) ?: [], $e->nome));
        $projetos = DB::table('mcp_jira_projects')->get(['id', 'key', 'name'])->mapWithKeys(fn (object $p): array => [(int) $p->id => $equipes[$p->key] ?? $p->name]);
        $ciclos = McpCycle::where('status', '!=', 'closed')->orderBy('start_date')->limit(50)->get();
        $tarefas = McpTask::whereIn('cycle_id', $ciclos->pluck('id'))->where('status', '!=', 'cancelled')->get();
        $lacos = DB::table('mcp_task_dependencies')->whereIn('task_id', $tarefas->pluck('task_id'))->where('type', 'blocks')->get(['task_id', 'depends_on_task_id'])->groupBy('task_id');
        $espera = $tarefas->mapWithKeys(fn (McpTask $t): array => [$t->task_id => array_values(array_unique([...($t->blocked_by ?? []), ...$lacos->get($t->task_id, collect())->pluck('depends_on_task_id')->all()]))]);
        $outras = McpTask::whereIn('task_id', $espera->flatten()->unique())->whereNotIn('status', McpTask::CLOSED_STATUSES)->get()->keyBy('task_id');

        return array_values($ciclos->map(function (McpCycle $c) use ($tarefas, $espera, $outras, $projetos): array {
            $minha = $projetos[(int) $c->project_id] ?? '';
            $dele = $tarefas->where('cycle_id', $c->id);
            $de = [];
            foreach ($dele->whereNotIn('status', McpTask::CLOSED_STATUSES) as $t) {
                foreach ($espera[$t->task_id] as $id) {
                    $o = $outras->get($id);
                    $dela = $o === null ? $minha : ($projetos[(int) $o->project_id] ?? '');
                    if ($o !== null && $dela !== $minha) {
                        $de[] = ['id' => $t->task_id, 'titulo' => $t->title, 'de' => $o->task_id, 'de_titulo' => $o->title, 'de_equipe' => $dela, 'de_situacao' => $o->status];
                    }
                }
            }

            return ['id' => (int) $c->id, 'nome' => $c->name ?: $c->key, 'equipe' => $minha, 'situacao' => $c->status, 'de' => CarbonImmutable::parse($c->start_date)->toDateString(),
                'ate' => CarbonImmutable::parse($c->end_date)->toDateString(), 'meta' => $c->goal, 'tarefas' => $dele->count(), 'prontas' => $dele->where('status', 'done')->count(), 'espera' => $de];
        })->all());
    }

    /** @return Collection<int, covariant array{id: int, nome: string, situacao: string, projeto: string}> */
    public function lista(): Collection
    {
        return DB::table('mcp_cycles as c')->join('mcp_jira_projects as p', 'p.id', '=', 'c.project_id')->whereNull('c.deleted_at')
            ->orderByRaw("CASE c.status WHEN 'active' THEN 0 WHEN 'planning' THEN 1 ELSE 2 END")->orderByDesc('c.start_date')->limit(20)
            ->get(['c.id', 'c.name', 'c.key', 'c.status', 'p.name as projeto'])
            ->map(fn (object $c): array => ['id' => (int) $c->id, 'nome' => $c->name ?: $c->key, 'situacao' => $c->status, 'projeto' => $c->projeto]);
    }

    /** @return list<int>|null  as pessoas da equipe que cuida do projeto; nulo = todas */
    private function daEquipe(int $projeto): ?array
    {
        $chave = McpProject::where('id', $projeto)->value('key');
        $equipe = DB::table('forja_dev_equipes')->get()->first(fn (object $e): bool => in_array($chave, json_decode((string) $e->projetos, true) ?: [], true));

        return $equipe === null ? null : $this->pessoas->todas()->where('equipe_id', $equipe->id)->pluck('id')->all();
    }

    /**
     * Quantas tarefas e horas faltavam no fim de cada dia útil, e onde a linha reta passaria.
     *
     * @param  Collection<int, McpTask>  $tarefas
     * @return list<array{dia: string, faltam: ?int, horas: ?float, ideal: float}>
     */
    private function diaADia(Collection $tarefas, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $dias = $this->pessoas->diasUteis($de, $ate);
        $total = $tarefas->count();
        $hoje = now()->toDateString();

        return array_map(function (string $dia, int $i) use ($tarefas, $total, $dias, $hoje): array {
            $faltam = $tarefas->filter(fn (McpTask $t): bool => ! ($t->status === 'done' && $t->completed_at?->toDateString() <= $dia));

            return [
                'dia' => $dia, 'ideal' => round($total * (1 - ($i + 1) / count($dias)), 1),
                'faltam' => $dia > $hoje ? null : $faltam->count(), 'horas' => $dia > $hoje ? null : $this->horas($faltam),
            ];
        }, $dias, array_keys($dias));
    }

    private function horas(Collection $tarefas): float
    {
        return round((float) $tarefas->sum(fn (McpTask $t): float => (float) $t->estimate_h), 1);
    }
}

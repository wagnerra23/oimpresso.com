<?php

declare(strict_types=1);

namespace Modules\Forja\Services;

use App\Util\OtelHelper;
use Illuminate\Support\Collection;
use Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe;
use Modules\Jana\Entities\Mcp\McpProject;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Forja\Entities\McpActor;

/**
 * TrabalhoService — a fonte ÚNICA da tela `/forja/trabalho`, que funde os três
 * backlogs que o hub tinha.
 *
 * ── O QUE ISTO RESOLVE ──────────────────────────────────────────────────────
 * Medido em 2026-08-08: a mesma pergunta ("o que tem pra fazer?") era respondida
 * por TRÊS implementações independentes, com escopos e riquezas diferentes:
 *
 *   Pages/Forja/Backlog/Index.tsx    416 ln  · project=FORJA · filtros + KPIs + epics/owners/sprints
 *   _components/ForjaBacklog.tsx     207 ln  · project=FORJA · lista chapada, sem filtro
 *   Pages/team-mcp/Tasks/Index.tsx   647 ln  · TODAS as tasks · KPI-filtros + ActorSeal
 *
 * A decisão de qual sobrevive é [W] (US-FORJA-006). Recomendação executada: **as
 * nativas vencem** — são as ricas (têm `casos.md` defendido por gate), e o cockpit
 * é a versão enxuta. Este service é a lógica da NATIVA (`BacklogController`)
 * generalizada, mais o que só as outras duas tinham.
 *
 * ── O QUE VEIO DE CADA UMA ──────────────────────────────────────────────────
 *   da NATIVA      : filtros (status/priority/owner/epic/cycle/sprint/q/sort),
 *                    KPIs, memoização por (escopo, filtros), teto da lista
 *   do COCKPIT     : a projeção `forja_*` (tipo/fase/papel/onda) sobre custom_fields
 *   do TEAM-MCP    : o escopo SEM recorte de projeto — todas as tasks do time
 *
 * ── SEM FILTRO DE FRENTE, POR DECISÃO ───────────────────────────────────────
 * [W] 2026-08-08: a lista abre com TODAS as `mcp_tasks`; o recorte por projeto se
 * faz agrupando por Frente ou buscando, não por um chip que esconde o resto. Por
 * isso `$projectId` é opcional aqui e o default é `null` (tudo) — o inverso do
 * `ForjaBacklogService`, que devolvia `[]` sem project.
 *
 * Multi-tenant Tier 0 (ADR 0093): `mcp_tasks` é REPO-WIDE (governança da
 * plataforma) — sem `business_id` por design, igual aos três que ele funde.
 */
class TrabalhoService
{
    /**
     * Teto da lista. Era 500, herdado da nativa; com 735 tarefas abertas ele escondia 174 "A fazer" e
     * todas as bloqueadas (medido em produção em 2026-12-31).
     */
    public const LIMIT = 1000;

    /**
     * Memoização por filtros — POR INSTÂNCIA, nunca `static`.
     *
     * O `BacklogController` usa `static $cache` e ali passa despercebido porque
     * controller nasce e morre no request. Num SERVICE o mesmo truque vaza: o
     * processo PHP é reusado entre testes (o Pest rodou UC-TRAB-04 primeiro, ele
     * cacheou `filtrosPadrao()`, e os casos seguintes receberam o resultado velho
     * — sem as fixtures que tinham acabado de criar). Fora do teste o vetor é o
     * mesmo: worker de fila é processo longo.
     *
     * Instância basta pro ganho real — quem chama `app(TrabalhoService::class)`
     * uma vez e defere duas props reusa a mesma instância, que é o caso do
     * controller.
     *
     * @var array<string,array{pool: Collection<int,array<string,mixed>>, status: array<string,string>, tasks: Collection<int,array<string,mixed>>, kpis: array<string,int>}>
     */
    private array $cache = [];

    /** Ordenações aceitas. `rank` é o default e mora em {@see self::aplicarOrdem}. */
    public const SORTS = ['rank', 'recent', 'due', 'title', 'id', 'execucao'];

    /**
     * Filtros que o atalho "Gantt" carrega de `/forja/trabalho` para
     * `/forja/roadmap-gantt` — os que o DESTINO de fato lê da query string
     * (`RoadmapGanttController::index`, `$request->get(...)`).
     *
     * ⚠️ Não confunda com o payload de SAÍDA do Gantt: ele serializa `status`,
     * `type`, `due_date` e mais uma dúzia de campos, mas **não** os aceita como
     * filtro de entrada. Mandar `status=` no link seria parâmetro que o destino
     * ignora em silêncio — o usuário veria a lista "não filtrar" e não saberia
     * por quê. Por isso o `UC-TRAB-10` cruza esta constante com o controller de
     * lá: se o Gantt parar de ler um destes, o caso cai.
     */
    public const FILTROS_ATALHO_GANTT = ['cycle', 'owner', 'priority', 'module'];

    /**
     * Agrupamentos da Lista — os cinco do protótipo (`FJ_GROUPS` em
     * `prototipo-ui/cowork/Wagner/forja-atomos.jsx`), na mesma ordem. PARIDADE §11 Onda 4.
     * Situação entrou e Frente e Fase saíram no protótipo que [W] aprovou em 2026-12-22 (ADR 0507).
     *
     * Nenhum deles toca a consulta: agrupar é como se OLHA a mesma lista. Viajam
     * na query string pelo mesmo motivo de `visao`/`eixo` — compartilhar o link
     * leva a pessoa ao que se está vendo — e por isso saem da chave de cache.
     *
     * `UC-TRAB-14` cruza esta lista com a do protótipo: se o Cowork mudar os
     * agrupamentos, o caso cai em vez de a tela divergir em silêncio.
     */
    public const GRUPOS = ['status', 'onda', 'papel', 'prioridade', 'modulo'];

    /**
     * O KPI-filtro do protótipo (`healthFilter`): clicar o cartão recorta a lista.
     *
     * ⚠️ Ele recorta a LISTA, nunca os KPIs — no protótipo o número vem do `pool`,
     * não do `filtered`. Se os KPIs respondessem ao próprio filtro, clicar "P0"
     * zeraria "Fazendo" e "Bloqueadas", e o painel deixaria de dizer o tamanho do
     * problema. Por isso {@see self::build} devolve o pool e a régua, e
     * {@see self::filtrar} corta depois.
     */
    public const SAUDE = ['p0', 'fazendo', 'bloqueadas'];

    /**
     * Papéis do loop (`FORJA_ACTORS` do protótipo) — filtro da barra de baixo.
     *
     * Espelho consciente da FONTE DE DESIGN, não do código: `forja_papel` é
     * texto livre em `custom_fields`, então sem allowlist a barra desenharia
     * botão para qualquer sujeira digitada. `UC-TRAB-12` cruza os dois lados.
     */
    public const PAPEIS = ['W', 'CC', 'CD', 'CL', 'CA', 'AN', 'W2'];

    /**
     * Filtros default — o que a tela usa quando o [W] não pediu nada.
     *
     * @return array<string,mixed>
     */
    public static function filtrosPadrao(): array
    {
        return [
            'status'   => null,
            'priority' => null,
            'owner'    => null,
            'module'   => null,
            'frente'   => null,   // = project_id; null = TODAS (decisão [W])
            'equipe'   => null,   // os projetos de uma equipe (US-FORJA-030); null = TODAS
            'epic'     => null,
            'cycle'    => null,
            'sprint'   => null,
            'q'        => '',
            'sort'     => 'rank',
            // Sub-visão da MESMA lista (não são telas distintas — mesmo pool,
            // mesmos filtros). Ficam nos filtros pra viajar na URL.
            'visao'    => 'lista',
            'eixo'     => 'execucao',
            // PARIDADE §11 Onda 4 — os três controles que o protótipo tem e a
            // tela não tinha. Nenhum entra na chave de cache (ver `build`).
            //
            // `grupo` default = a situação, como no protótipo aprovado por [W] em
            // 2026-12-22: a pergunta de quem abre é "em que pé está?". Era Frente.
            'grupo'    => 'status',
            'saude'    => null,
            'papel'    => null,
        ];
    }

    /**
     * Tasks + KPIs (compartilham a query). Memoizado por filtros pra não dobrar
     * a consulta quando as duas props deferidas são pedidas na mesma render —
     * mesmo truque do `BacklogController::buildTasksAndKpis`.
     *
     * @param  array<string,mixed>  $filtros
     * @return array{pool: Collection<int,array<string,mixed>>, status: array<string,string>, tasks: Collection<int,array<string,mixed>>, kpis: array<string,int>}
     */
    public function build(array $filtros): array
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — mcp_tasks é repo-wide (ADR 0070/0093), sem tenant por design

        // A chave IGNORA `visao`/`eixo`: eles mudam como se OLHA, não o que se
        // consulta. Sem isto, alternar Lista↔Quadro refaria a query inteira por
        // nada — o pool é o mesmo, e é justamente esse o ponto da fusão.
        // `grupo`/`saude`/`papel` saem pela MESMA razão: nenhum toca a consulta.
        // Agrupar é como se olha; `saude`/`papel` recortam a coleção depois, em
        // {@see self::filtrar}, pra que os KPIs sigam medindo o pool inteiro.
        $paraChave = $filtros;
        unset($paraChave['visao'], $paraChave['eixo'], $paraChave['grupo'], $paraChave['saude'], $paraChave['papel']);
        $chave = md5(serialize($paraChave));
        if (isset($this->cache[$chave])) {
            return $this->cache[$chave];
        }

        return $this->cache[$chave] = OtelHelper::span('forja.trabalho.build', [], function () use ($filtros): array {
            $q = McpTask::query()
                ->when($filtros['frente']   ?? null, fn ($qq, $v) => $qq->where('project_id', $v))
                ->when($filtros['equipe']   ?? null, fn ($qq, $v) => $qq->whereIn('project_id', PessoasDaEquipe::projetosDe((int) $v) ?? []))
                ->when($filtros['priority'] ?? null, fn ($qq, $v) => $qq->where('priority', $v))
                ->when($filtros['owner']    ?? null, fn ($qq, $v) => $qq->where('owner', $v))
                ->when($filtros['module']   ?? null, fn ($qq, $v) => $qq->where('module', $v))
                ->when($filtros['epic']     ?? null, fn ($qq, $v) => $qq->where('epic_id', $v))
                ->when($filtros['cycle']    ?? null, fn ($qq, $v) => $qq->where('cycle_id', $v))
                ->when($filtros['sprint']   ?? null, fn ($qq, $v) => $qq->where('sprint', $v));

            // Sem filtro, só o que está aberto: "o que tem para fazer?". A busca acha também a concluída
            // (o chamado fechado leva a ela), e 'all' mostra até a cancelada.
            $status = $filtros['status'] ?? null;
            if ($status && $status !== 'all') {
                $q->where('status', $status);
            } elseif ($status !== 'all') {
                $q->whereNotIn('status', trim((string) ($filtros['q'] ?? '')) === '' ? McpTask::CLOSED_STATUSES : ['cancelled']);
            }

            $busca = trim((string) ($filtros['q'] ?? ''));
            if ($busca !== '') {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $busca) . '%';
                $q->where(function ($qq) use ($like) {
                    $qq->where('title', 'like', $like)
                        ->orWhere('task_id', 'like', $like)
                        ->orWhere('identifier', 'like', $like)
                        ->orWhere('owner', 'like', $like)
                        ->orWhere('module', 'like', $like);
                });
            }

            $this->aplicarOrdem($q, (string) ($filtros['sort'] ?? 'rank'));

            // TODAS as tarefas do filtro, na ordem, só com o que os números e o recorte leem. A linha
            // inteira só é lida para as que vão à tela, em `montar()`.
            $leves = $q->get(['id', 'task_id', 'status', 'priority', 'owner', 'due_date', 'blocked_by', 'custom_fields']);
            $status = McpTask::statusMapFor($leves->pluck('blocked_by')->flatten()->all());
            $pool = $leves->toBase()->map(fn (McpTask $t): array => $this->leve($t, $status));
            $tasks = $this->montar($pool, $status);

            return [
                'pool'   => $pool,
                'status' => $status,
                'tasks'  => $tasks,
                'kpis'   => ['mostradas' => $tasks->count()] + $this->kpis($pool),
            ];
        });
    }

    /**
     * Só o que os números, o recorte e o corte leem de uma tarefa.
     *
     * @param  array<string,string>  $status
     * @return array<string,mixed>
     */
    private function leve(McpTask $t, array $status): array
    {
        return $this->situacao($t, $status) + [
            'id'          => (int) $t->id,
            'forja_papel' => is_array($t->custom_fields) ? ($t->custom_fields['forja_papel'] ?? null) : null,
        ];
    }

    /**
     * O que a tela mostra: o recorte do cartão e do papel sobre TODAS as tarefas, e só depois o corte.
     *
     * Recortar as já cortadas escondia tarefa: o cartão dizia 53 paradas e o clique trazia 24 (UC-TRAB-23).
     *
     * @param  array<string,mixed>  $filtros
     * @return array{tasks: Collection<int,array<string,mixed>>, encontradas: int}
     */
    public function lista(array $filtros): array
    {
        $r = $this->build($filtros);
        $recorte = $this->filtrar($r['pool'], $filtros);

        return [
            'tasks'       => $recorte->count() === $r['pool']->count() ? $r['tasks'] : $this->montar($recorte, $r['status']),
            'encontradas' => $recorte->count(),
        ];
    }

    /**
     * Os números do topo (sempre do conjunto inteiro) e quantas o recorte achou e a tela mostra.
     *
     * @param  array<string,mixed>  $filtros
     * @return array<string,int>
     */
    public function numeros(array $filtros): array
    {
        $achadas = $this->lista($filtros)['encontradas'];

        return ['encontradas' => $achadas, 'mostradas' => min($achadas, self::LIMIT)] + $this->build($filtros)['kpis'];
    }

    /**
     * Corta no teto e lê a linha inteira das que ficaram, na mesma ordem. Quem sai primeiro é a fila (a
     * fazer, backlog) e o que terminou: o que está em curso ou bloqueado não some do Quadro (UC-TRAB-24).
     *
     * @param  Collection<int,array<string,mixed>>  $pool
     * @param  array<string,string>  $status
     * @return Collection<int,array<string,mixed>>
     */
    private function montar(Collection $pool, array $status): Collection
    {
        if ($pool->count() > self::LIMIT) {
            [$fila, $emCurso] = $pool->partition(fn (array $t): bool => in_array($t['status'], ['todo', 'backlog', ...McpTask::CLOSED_STATUSES], true));
            $pool = $emCurso->union($fila)->take(self::LIMIT)->sortKeys();
        }
        $linhas = McpTask::query()->whereIn('id', $pool->pluck('id')->all())->get()->keyBy('id');

        return $pool->map(fn (array $t): ?McpTask => $linhas->get($t['id']))->filter()->values()
            ->map(fn (McpTask $t): array => $this->serialize($t, $status));
    }

    /**
     * O recorte que o KPI-filtro e a barra de Papel fazem SOBRE o pool.
     *
     * Fica fora de {@see self::build} de propósito: os KPIs têm que continuar
     * medindo o pool inteiro enquanto a lista encolhe (é o que o protótipo faz —
     * o cartão diz o tamanho do problema, o clique mostra quais são). Se isto
     * virasse `where` na query, clicar "P0" zeraria "Fazendo" e "Bloqueadas".
     *
     * Quem chama passa o conjunto inteiro e corta depois: ver {@see self::lista}.
     *
     * @param  Collection<int,array<string,mixed>>  $tasks
     * @param  array<string,mixed>  $filtros
     * @return Collection<int,array<string,mixed>>
     */
    public function filtrar(Collection $tasks, array $filtros): Collection
    {
        $saude = $filtros['saude'] ?? null;
        if (in_array($saude, self::SAUDE, true)) {
            $tasks = $tasks->filter(fn (array $t): bool => match ($saude) {
                // Mesmas três definições do protótipo (bloco `kp` do forja-page.jsx):
                // P0 conta só o que segue ABERTO — P0 concluída ou cancelada não é problema.
                'p0'         => ($t['priority'] ?? null) === 'p0'
                    && ! in_array($t['status'] ?? null, McpTask::CLOSED_STATUSES, true),
                'fazendo'    => ($t['status'] ?? null) === 'doing',
                // A mesma definição do número do cartão: ver `situacao()`.
                //
                // `default` em vez do literal `'bloqueadas'`: o `in_array` acima já
                // estreitou o tipo pra allowlist, então depois dos dois arms o
                // PHPStan sabe que só resta esse valor — e acusa o arm literal como
                // sempre-verdadeiro. Ele está certo, e o `default => true` que vinha
                // depois era inalcançável.
                default      => (bool) ($t['is_blocked'] ?? false),
            });
        }

        $papel = $filtros['papel'] ?? null;
        if (in_array($papel, self::PAPEIS, true)) {
            $tasks = $tasks->filter(fn (array $t): bool => ($t['forja_papel'] ?? null) === $papel);
        }

        return $tasks->values();
    }

    /**
     * A ordem da lista.
     *
     * `rank` (default) é a ordem da NATIVA: estado do trabalho primeiro, depois
     * prioridade. Não é o "rank híbrido com pin" que o pedido descreve — esse
     * depende de user-pref persistida, que é PR próprio; aqui fica a ordem que já
     * existia e que ninguém precisa reaprender.
     *
     * `execucao` é o segundo eixo (o que está ANDANDO primeiro), pro dia a dia de
     * quem executa em vez de priorizar.
     */
    private function aplicarOrdem(mixed $q, string $sort): void
    {
        match ($sort) {
            'recent'   => $q->orderBy('updated_at', 'desc'),
            'due'      => $q->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date'),
            'title'    => $q->orderBy('title'),
            'id'       => $q->orderBy('task_id'),
            'execucao' => $q->orderByRaw("FIELD(status,'doing','review','blocked','todo','backlog','done','cancelled')")
                ->orderBy('updated_at', 'desc'),
            default    => $q->orderByRaw("FIELD(status,'doing','review','todo','blocked','backlog','done','cancelled')")
                ->orderByRaw("FIELD(priority,'p0','p1','p2','p3','')")
                ->orderBy('task_id'),
        };
    }

    /**
     * O que os números do topo e a lista leem do mesmo jeito.
     *
     * Travada = situação "bloqueada" OU depender de tarefa que ainda não fechou, mesmo que ninguém
     * tenha virado a situação. Dependência concluída não trava, e tarefa encerrada não está travada
     * (UC-TRAB-22). Atrasada = o prazo já passou; a que vence hoje ainda está em dia (UC-TRAB-21).
     *
     * @param  array<string,string>  $statusPorId  de {@see McpTask::statusMapFor()}
     * @return array<string,mixed>
     */
    private function situacao(McpTask $t, array $statusPorId): array
    {
        $encerrada = in_array($t->status, McpTask::CLOSED_STATUSES, true);
        $travas = $encerrada ? [] : McpTask::openBlockers($t->blocked_by, $statusPorId);

        return [
            'status'     => (string) $t->status,
            'priority'   => $t->priority ?? 'p2',
            'owner'      => $t->owner,
            'blocked_by' => $travas,
            'is_blocked' => $t->status === 'blocked' || $travas !== [],
            'is_overdue' => ! $encerrada && $t->due_date !== null && $t->due_date->lt(today()),
        ];
    }

    /**
     * Os KPIs da fileira de filtros.
     *
     * @param  Collection<int,array<string,mixed>>  $tasks
     * @return array<string,int>
     */
    private function kpis(Collection $tasks): array
    {
        $abertas = $tasks->whereNotIn('status', ['done', 'cancelled']);

        return [
            'total'    => $tasks->count(),
            'ativas'   => $abertas->count(),
            'p0'       => $abertas->where('priority', 'p0')->count(),
            'fazendo'  => $tasks->where('status', 'doing')->count(),
            'bloqueadas' => $tasks->where('is_blocked', true)->count(),
            'sem_dono' => $abertas->whereNull('owner')->count(),
            'atrasadas' => $tasks->where('is_overdue', true)->count(),
        ];
    }

    /**
     * Serializa 1 task pra lista unificada.
     *
     * União dos três: os campos da nativa + a projeção `forja_*` do cockpit +
     * `frente` (o projeto), que só faz sentido quando a lista mistura projetos.
     *
     * @param  array<string,string>  $statusPorId
     * @return array<string,mixed>
     */
    private function serialize(McpTask $t, array $statusPorId): array
    {
        $cf = is_array($t->custom_fields) ? $t->custom_fields : [];

        return $this->situacao($t, $statusPorId) + [
            // — da nativa (Pages/Forja/Backlog) —
            'task_id'      => $t->task_id,
            'identifier'   => $t->identifier,
            'display_id'   => $t->getDisplayIdAttribute(),
            'title'        => (string) $t->title,
            'module'       => $t->module,
            'sprint'       => $t->sprint,
            'type'         => $t->type,
            'estimate_h'   => $t->estimate_h !== null ? (float) $t->estimate_h : null,
            'story_points' => $t->story_points !== null ? (float) $t->story_points : null,
            'due_date'     => optional($t->due_date)->toDateString(),
            'epic_id'      => $t->epic_id,
            'cycle_id'     => $t->cycle_id,

            // — do cockpit (ForjaBacklogService): projeção sobre custom_fields —
            // `fase` só existe pra trabalho do pipeline de TELA (F0→F4). Task de
            // infra/gate/ADR não tem, e isso é correto — não é dado faltando.
            'forja_tipo'  => isset($cf['forja_tipo'])  ? (string) $cf['forja_tipo']  : null,
            'forja_fase'  => isset($cf['forja_fase'])  ? (string) $cf['forja_fase']  : null,
            'forja_papel' => isset($cf['forja_papel']) ? (string) $cf['forja_papel'] : null,
            'forja_onda'  => isset($cf['forja_onda'])  ? (string) $cf['forja_onda']  : null,

            // — do team-mcp/Tasks: a lista mistura projetos, então a frente importa —
            'frente_id'   => $t->project_id,
        ];
    }

    /**
     * Mapa `project_id => key` pra tela rotular a Frente sem N+1.
     *
     * @return array<int,string>
     */
    /**
     * Slugs dos atores que são AGENTE (não humano) — alimenta o `<ActorSeal>`.
     *
     * MESMO predicado do {@see \Modules\Forja\Http\Controllers\TasksAdminController}
     * (`type=ai_agent` + não revogado + lowercase, ADR 0081 Identity Mesh). Está
     * duplicado de propósito NESTA onda: unificar exigiria tocar aquele controller,
     * que é outro intent. Se um terceiro consumidor aparecer, extraia — dois é o
     * limite razoável antes de virar dívida.
     *
     * O front marca `owner ∈ agents` como agente; o resto cai em humano. Agente
     * nunca se disfarça de humano — a lista é allowlist, não heurística de nome.
     *
     * @return array<int,string>
     */
    public function agentes(): array
    {
        return McpActor::query()
            ->where('type', 'ai_agent')
            ->whereNull('revoked_at')
            ->pluck('slug')
            ->map(fn ($s) => strtolower((string) $s))
            ->values()
            ->toArray();
    }

    public function frentes(): array
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — mcp_projects é repo-wide (ADR 0070/0093)

        return OtelHelper::span('forja.trabalho.frentes', [], function (): array {
            return McpProject::query()->pluck('key', 'id')->all();
        });
    }
}

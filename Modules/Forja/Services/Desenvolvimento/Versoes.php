<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\LiberacaoPorEtapas;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/**
 * As versões do sistema: a planejada, com o que falta; a publicada, com o que foi nela; e a que deu
 * problema e foi desfeita. O registro nunca some.
 */
final class Versoes implements LiberacaoPorEtapas
{
    /** O programa na internet e o instalado no computador do cliente andam separados. */
    public const PRODUTOS = ['online' => 'Online', 'instalado' => 'Programa instalado'];

    public const CONFERENCIA = [
        'Testes passaram', 'Cópia do banco feita', 'Alguém usou a tela como o cliente usa', 'Sei como voltar atrás', 'O aviso ao cliente está pronto',
    ];

    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly TaskCrudService $tarefas) {}

    /** @param  array{produto: string, numero: string, para?: ?string, urgente?: bool, corrige?: ?int}  $d */
    public function planejar(array $d, User $quem): int
    {
        $this->pessoas->exigir($quem, 'publicar');
        if (! isset(self::PRODUTOS[$d['produto']])) {
            throw new DomainException('Escolha o produto da versão.');
        }
        if (DB::table('forja_dev_versoes')->where('produto', $d['produto'])->where('numero', $d['numero'])->exists()) {
            throw new DomainException("A versão {$d['numero']} já existe.");
        }

        return (int) DB::table('forja_dev_versoes')->insertGetId([
            'produto'        => $d['produto'],
            'numero'         => $d['numero'],
            'tipo'           => ($d['urgente'] ?? false) ? 'urgente' : 'normal',
            'planejada_para' => $d['para'] ?? null,
            'corrige_id'     => $d['corrige'] ?? null,
            'conferencia'    => json_encode(array_map(static fn (string $i): array => ['item' => $i, 'por' => null, 'em' => null], self::CONFERENCIA)),
            'created_at'     => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  list<string>  $tarefas */
    public function incluir(int $id, array $tarefas, User $quem): void
    {
        $this->pessoas->exigir($quem, 'publicar');
        $versao = $this->planejada($id);
        foreach (McpTask::whereIn('task_id', $tarefas)->pluck('task_id') as $t) {
            $em = DB::table('forja_dev_versao_tarefas as vt')->join('forja_dev_versoes as v', 'v.id', '=', 'vt.versao_id')
                ->where('vt.task_id', $t)->where('v.situacao', 'planejada')->where('v.produto', $versao->produto)->where('v.id', '!=', $id)->value('v.numero');
            if ($em !== null) {
                throw new DomainException("A tarefa {$t} já está na versão {$em}.");
            }
            DB::table('forja_dev_versao_tarefas')->insertOrIgnore(['versao_id' => $id, 'task_id' => $t, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function tirar(int $id, string $tarefa, User $quem): void
    {
        $this->pessoas->exigir($quem, 'publicar');
        $this->planejada($id);
        DB::table('forja_dev_versao_tarefas')->where('versao_id', $id)->where('task_id', $tarefa)->delete();
    }

    public function conferir(int $id, int $item, bool $feito, User $quem): void
    {
        $this->pessoas->exigir($quem, 'publicar');
        DB::transaction(function () use ($id, $item, $feito, $quem): void {
            $lista = json_decode((string) $this->planejada($id, trava: true)->conferencia, true) ?: [];
            if (! isset($lista[$item])) {
                throw new DomainException('Este item não existe mais.');
            }
            $lista[$item]['por'] = $feito ? PessoaDaTarefa::nome($quem) : null;
            $lista[$item]['em'] = $feito ? now()->toDateTimeString() : null;
            $this->mudar($id, ['conferencia' => json_encode($lista)]);
        });
    }

    /**
     * Põe a versão no ar. As tarefas em conferência terminam aqui, e quem pediu recebe a resposta.
     *
     * @param  array<int>|null  $empresas  só estas recebem primeiro; nulo = todas
     * @return list<string>  tarefas que não puderam terminar, com o motivo
     */
    public function publicar(int $id, User $quem, ?array $empresas = null): array
    {
        $this->pessoas->exigir($quem, 'publicar');

        return DB::transaction(function () use ($id, $quem, $empresas): array {
            $versao = $this->planejada($id, trava: true);
            $falta = $this->oQueFalta($versao);
            if ($falta !== []) {
                throw new DomainException('Ainda não dá para publicar: ' . implode('; ', $falta) . '.');
            }
            $this->mudar($id, [
                'situacao' => 'publicada', 'publicada_em' => now(), 'publicada_por' => $quem->id,
                'empresas' => $empresas === null || $empresas === [] ? null : json_encode(array_values(array_map(intval(...), $empresas))),
            ]);

            return $empresas === null || $empresas === [] ? $this->terminarTarefas($id, PessoaDaTarefa::nome($quem)) : [];
        });
    }

    /** A versão que saiu para uma empresa passa a valer para todas. */
    public function liberarParaTodas(int $id, User $quem): array
    {
        $this->pessoas->exigir($quem, 'publicar');

        return DB::transaction(function () use ($id, $quem): array {
            $versao = $this->achar($id, trava: true);
            if ($versao->situacao !== 'publicada' || $versao->empresas === null) {
                throw new DomainException('Esta versão não está liberada por etapas.');
            }
            $this->mudar($id, ['empresas' => null]);

            return $this->terminarTarefas($id, PessoaDaTarefa::nome($quem));
        });
    }

    public function desfazer(int $id, string $motivo, User $quem): void
    {
        $this->pessoas->exigir($quem, 'publicar');
        DB::transaction(function () use ($id, $motivo): void {
            if ($this->achar($id, trava: true)->situacao !== 'publicada') {
                throw new DomainException('Só dá para desfazer uma versão publicada.');
            }
            $this->mudar($id, ['situacao' => 'desfeita', 'desfeita_em' => now(), 'desfeita_motivo' => mb_substr($motivo, 0, 500)]);
        });
    }

    /** O sistema voltou ao normal depois do problema: fecha a conta do tempo parado. */
    public function normalizou(int $id, User $quem): void
    {
        $this->pessoas->exigir($quem, 'publicar');
        if ($this->achar($id)->desfeita_em === null) {
            throw new DomainException('Esta versão não teve problema.');
        }
        DB::table('forja_dev_versoes')->where('id', $id)->whereNull('normalizada_em')->update(['normalizada_em' => now(), 'updated_at' => now()]);
    }

    /** @return list<string>  o que impede publicar, em frases curtas */
    public function oQueFalta(object $versao): array
    {
        $falta = [];
        $tarefas = $this->tarefasDe((int) $versao->id);
        if ($tarefas->isEmpty()) {
            $falta[] = 'nenhuma tarefa na versão';
        }
        $abertas = $tarefas->whereNotIn('status', ['done', 'review', 'cancelled'])->count();
        if ($abertas > 0) {
            $falta[] = $abertas === 1 ? 'falta terminar 1 tarefa' : "falta terminar {$abertas} tarefas";
        }
        $itens = json_decode((string) $versao->conferencia, true) ?: [];
        $abertos = count(array_filter($itens, static fn (array $i): bool => $i['por'] === null));
        // A correção urgente não espera a lista nem o dia: ela é a saída do problema.
        if ($versao->tipo !== 'urgente') {
            if ($abertos > 0) {
                $falta[] = $abertos === 1 ? 'falta conferir 1 item' : "falta conferir {$abertos} itens";
            }
            if ($motivo = $this->diaFechado(now()->toDateString())) {
                $falta[] = "hoje não se publica ({$motivo})";
            }
        }

        return $falta;
    }

    public function fecharDias(string $de, string $ate, string $motivo, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        if ($ate < $de) {
            throw new DomainException('A data final vem antes da inicial.');
        }
        DB::table('forja_dev_dias_fechados')->insert(['de' => $de, 'ate' => $ate, 'motivo' => $motivo, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function abrirDias(int $id, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        DB::table('forja_dev_dias_fechados')->where('id', $id)->delete();
    }

    private function diaFechado(string $dia): ?string
    {
        return DB::table('forja_dev_dias_fechados')->where('de', '<=', $dia)->where('ate', '>=', $dia)->value('motivo');
    }

    /**
     * O sistema subiu: registra a versão sozinho, com o que terminou desde a anterior. Rodar de novo
     * com o mesmo código não cria outra.
     */
    public function registrarSozinha(string $produto, string $commit, CarbonImmutable $quando): ?int
    {
        // Com o PR dito na entrega, quem manda é o que está no ar: a tarefa aprovada antes da publicação
        // entra na versão em que a correção subiu, e não na que saiu logo depois do sim.
        // Conta desde a primeira versão, para não levar o passado todo.
        if (DB::table('forja_dev_versoes')->where('produto', $produto)->where('commit_sha', $commit)->exists()) {
            return null;
        }
        $desde = DB::table('forja_dev_versoes')->where('produto', $produto)->min('publicada_em');
        $comPr = $desde === null ? collect() : McpTask::where('status', 'done')->whereBetween('completed_at', [$desde, $quando])->whereNotNull('custom_fields')
            ->whereNotIn('task_id', DB::table('forja_dev_versao_tarefas')->select('task_id'))->get()
            ->mapWithKeys(fn (McpTask $t): array => [$t->task_id => CorrecaoNoAr::prDe($t)])->filter();
        $noAr = $comPr->isEmpty() ? [] : app(CorrecaoNoAr::class)->prs();

        return DB::transaction(function () use ($produto, $commit, $quando, $comPr, $noAr): ?int {
            $ultima = DB::table('forja_dev_versoes')->where('produto', $produto)->whereNotNull('publicada_em')
                ->orderByDesc('publicada_em')->orderByDesc('id')->lockForUpdate()->first();
            if ($ultima?->commit_sha === $commit || DB::table('forja_dev_versoes')->where('produto', $produto)->where('commit_sha', $commit)->exists()) {
                return null;
            }
            // Publicada à mão há pouco e ainda sem o código: é esta mesma.
            if ($ultima !== null && $ultima->commit_sha === null && $quando->diffInMinutes(CarbonImmutable::parse($ultima->publicada_em), true) <= 120) {
                $this->mudar((int) $ultima->id, ['commit_sha' => $commit]);

                return (int) $ultima->id;
            }
            $base = $quando->format('Y.m.d');
            for ($n = 1, $numero = $base; DB::table('forja_dev_versoes')->where('produto', $produto)->where('numero', $numero)->exists(); $n++) {
                $numero = "{$base}-" . ($n + 1);
            }
            $id = (int) DB::table('forja_dev_versoes')->insertGetId([
                'produto' => $produto, 'numero' => $numero, 'situacao' => 'publicada', 'publicada_em' => $quando, 'commit_sha' => $commit,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            // Sem versão anterior não há "desde quando": a primeira nasce sem tarefas, para não levar o passado todo.
            if ($ultima !== null) {
                $saiu = McpTask::where('status', 'done')->where('completed_at', '>', $ultima->publicada_em)->where('completed_at', '<=', $quando)
                    ->whereExists(fn ($q) => $q->from('mcp_git_links')->whereColumn('mcp_git_links.task_id', 'mcp_tasks.task_id')->whereIn('action', ['pr_merged', 'fixes']))
                    ->whereNotIn('task_id', $comPr->keys())->pluck('task_id')
                    ->merge($comPr->filter(fn (int $pr): bool => isset($noAr[$pr]))->keys())->unique()->values();
                DB::table('forja_dev_versao_tarefas')->insertOrIgnore($saiu->map(fn (string $t): array => ['versao_id' => $id, 'task_id' => $t, 'created_at' => now(), 'updated_at' => now()])->all());
            }

            return $id;
        });
    }

    /** O commit que está no ar, lido da pasta do sistema; nulo onde não há git. */
    public static function commitNoAr(?string $raiz = null): ?string
    {
        $git = ($raiz ?? base_path()) . '/.git';
        if (! is_dir($git) || ! is_readable("{$git}/HEAD")) {
            return null;
        }
        $cabeca = trim((string) file_get_contents("{$git}/HEAD"));
        if (! str_starts_with($cabeca, 'ref: ')) {
            return preg_match('/^[0-9a-f]{40}$/', $cabeca) ? $cabeca : null;
        }
        $ref = substr($cabeca, 5);
        if (is_readable("{$git}/{$ref}")) {
            return trim((string) file_get_contents("{$git}/{$ref}")) ?: null;
        }
        $pacote = is_readable("{$git}/packed-refs") ? (string) file_get_contents("{$git}/packed-refs") : '';

        return preg_match('/^([0-9a-f]{40}) ' . preg_quote($ref, '/') . '$/m', $pacote, $m) ? $m[1] : null;
    }

    /** @return Collection<int, covariant array<string, mixed>> */
    public function lista(?string $produto = null, int $quantas = 30): Collection
    {
        $versoes = DB::table('forja_dev_versoes')->when($produto, fn ($q) => $q->where('produto', $produto))
            ->orderByRaw("CASE WHEN situacao = 'planejada' THEN 0 ELSE 1 END")->orderByDesc('publicada_em')->orderByDesc('id')->limit($quantas)->get();
        $tarefas = DB::table('forja_dev_versao_tarefas as vt')->join('mcp_tasks as t', 't.task_id', '=', 'vt.task_id')
            ->whereIn('vt.versao_id', $versoes->pluck('id'))->get(['vt.versao_id', 't.task_id', 't.title', 't.status', 't.type'])->groupBy('versao_id');
        $defeitos = DB::table('forja_dev_defeitos')->whereIn('versao_id', $versoes->pluck('id'))->selectRaw('versao_id, count(*) as n')->groupBy('versao_id')->pluck('n', 'versao_id');

        return $versoes->map(fn (object $v): array => [
            'id'           => (int) $v->id,
            'produto'      => $v->produto,
            'numero'       => $v->numero,
            'urgente'      => $v->tipo === 'urgente',
            'situacao'     => $v->situacao,
            'para'         => $v->planejada_para,
            'publicada_em' => $v->publicada_em,
            'sozinha'      => $v->publicada_em !== null && $v->publicada_por === null,
            'empresas'     => $v->empresas === null ? null : json_decode($v->empresas, true),
            'desfeita_motivo' => $v->desfeita_motivo,
            'normalizada_em'  => $v->normalizada_em,
            'conferencia'  => array_map(fn (array $i): array => ['por' => $this->pessoas->chama($i['por'] ?? null)] + $i, json_decode((string) $v->conferencia, true) ?: []),
            'tarefas'      => $tarefas->get($v->id, collect())->map(fn (object $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'situacao' => $t->status, 'tipo' => $t->type])->values()->all(),
            'defeitos'     => (int) ($defeitos[$v->id] ?? 0),
            'falta'        => $v->situacao === 'planejada' ? $this->oQueFalta($v) : [],
        ]);
    }

    /**
     * Em que versão está cada cliente. O online é o mesmo para todos, menos quando a versão saiu por
     * etapas; o instalado é o que cada computador informou.
     *
     * @return Collection<int, \stdClass>  business_id, empresa, produto, numero e visto_em
     */
    public function porEmpresa(): Collection
    {
        $instalado = DB::table('forja_dev_versao_empresas as e')->join('business as b', 'b.id', '=', 'e.business_id')
            ->get(['e.business_id', 'b.name as empresa', 'e.produto', 'e.numero', 'e.visto_em']);
        $noAr = DB::table('forja_dev_versoes')->where('produto', 'online')->where('situacao', 'publicada')->orderByDesc('publicada_em')->orderByDesc('id')->limit(200)->get(['numero', 'empresas']);
        $daVez = $noAr->firstWhere('empresas', null)?->numero;
        // Só as etapas mais novas que a última versão de todas ainda separam as empresas.
        $etapas = $noAr->takeUntil(fn (object $v): bool => $v->empresas === null)->map(fn (object $v): array => [$v->numero, json_decode($v->empresas, true) ?: []]);
        $online = $noAr->isEmpty() ? collect() : DB::table('business')->where('is_active', 1)->limit(2000)->get(['id', 'name'])
            ->map(fn (object $b): object => (object) ['business_id' => (int) $b->id, 'empresa' => $b->name, 'produto' => 'online', 'visto_em' => null,
                'numero' => $etapas->first(fn (array $e): bool => in_array((int) $b->id, $e[1], true))[0] ?? $daVez])
            ->filter(fn (object $l): bool => $l->numero !== null);

        return $instalado->concat($online)->sortBy(fn (object $l): string => mb_strtolower($l->empresa) . $l->produto)->values();
    }

    /** `$em` é quando o computador abriu o programa; sem isso, a tela não inventa data. */
    public function vista(int $businessId, string $produto, string $numero, ?string $em = null): void
    {
        DB::table('forja_dev_versao_empresas')->updateOrInsert(
            ['business_id' => $businessId, 'produto' => $produto],
            ['numero' => mb_substr($numero, 0, 40), 'visto_em' => $em, 'updated_at' => now()],
        );
    }

    /** @var array<string, list<list<int>|null>>  as versões no ar de cada tarefa, lidas uma vez por pedido */
    private array $etapasDa = [];

    public function chegou(string $tarefa, int $empresa): bool
    {
        $this->etapasDa[$tarefa] ??= array_values(DB::table('forja_dev_versao_tarefas as vt')->join('forja_dev_versoes as v', 'v.id', '=', 'vt.versao_id')
            ->where('vt.task_id', $tarefa)->where('v.situacao', 'publicada')->pluck('v.empresas')
            ->map(fn (?string $e): ?array => $e === null ? null : array_map(intval(...), json_decode($e, true) ?: []))->all());

        return array_any($this->etapasDa[$tarefa], static fn (?array $e): bool => $e === null || in_array($empresa, $e, true));
    }

    public function achar(int $id, bool $trava = false): object
    {
        return DB::table('forja_dev_versoes')->when($trava, fn ($q) => $q->lockForUpdate())->find($id)
            ?? throw new DomainException('Esta versão não existe.');
    }

    private function planejada(int $id, bool $trava = false): object
    {
        $v = $this->achar($id, $trava);
        if ($v->situacao !== 'planejada') {
            throw new DomainException('Esta versão já saiu.');
        }

        return $v;
    }

    /** @param  array<string, mixed>  $campos */
    private function mudar(int $id, array $campos): void
    {
        DB::table('forja_dev_versoes')->where('id', $id)->update($campos + ['updated_at' => now()]);
    }

    /** @return Collection<int, McpTask> */
    private function tarefasDe(int $id): Collection
    {
        return McpTask::whereIn('task_id', DB::table('forja_dev_versao_tarefas')->where('versao_id', $id)->select('task_id'))->get();
    }

    /** @return list<string> */
    private function terminarTarefas(int $id, string $autor): array
    {
        $presas = [];
        foreach ($this->tarefasDe($id)->where('status', 'review') as $t) {
            try {
                $this->tarefas->update($t->task_id, ['status' => 'done'], $autor);
            } catch (\RuntimeException $e) {
                $presas[] = "{$t->task_id}: {$e->getMessage()}";
            }
        }

        return $presas;
    }
}

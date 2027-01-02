<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Desenvolvimento;

use App\Http\Controllers\Controller;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Services\Desenvolvimento\Ajudante;
use Modules\Forja\Services\Desenvolvimento\Ciclos;
use Modules\Forja\Services\Desenvolvimento\Contratos;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\Horas;
use Modules\Forja\Services\Desenvolvimento\Medidas;
use Modules\Forja\Services\Desenvolvimento\Novidades;
use Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe;
use Modules\Forja\Services\Desenvolvimento\Planilha;
use Modules\Forja\Services\Desenvolvimento\RegrasProntas;
use Modules\Forja\Services\Desenvolvimento\Versoes;
use Modules\Jana\Entities\Mcp\McpCycle;
use Modules\Jana\Entities\Mcp\McpTask;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * As telas da empresa de software ao lado da Lista: defeitos no ar, ciclos, versões, novidades,
 * horas e medidas. Cada aba só existe com a chave dela ligada; Ajustes, onde se liga, é do dono.
 */
class PainelController extends Controller
{
    use RespondeNaTela;

    public const ABAS = ['defeitos' => 'Defeitos no ar', 'ciclos' => 'Ciclos', 'versoes' => 'Versões', 'novidades' => 'Novidades', 'horas' => 'Horas', 'medidas' => 'Medidas'];

    public function __construct(private readonly PessoasDaEquipe $pessoas)
    {
        $this->middleware('auth');
        $this->middleware('can:jana.mcp.usage.all');
    }

    /** @return array<string, string>  as abas que esta pessoa tem */
    public static function abasDe(User $quem): array
    {
        return array_filter(self::ABAS, Recursos::ligado(...), ARRAY_FILTER_USE_KEY) + ($quem->can('superadmin') ? ['ajustes' => 'Ajustes'] : []);
    }

    public function index(Request $request, ?string $aba = null): Response|RedirectResponse
    {
        /** @var User $eu */
        $eu = $request->user();
        $abas = self::abasDe($eu);
        abort_if($abas === [], 404);
        if ($aba === null) {
            return redirect('/forja/desenvolvimento/' . array_key_first($abas));
        }
        abort_unless(isset($abas[$aba]), 404);

        return Inertia::render('Forja/Desenvolvimento/Index', [
            'aba'     => $aba,
            'abas'    => $abas,
            'pode'    => ['fazer' => $this->pessoas->pode($eu, 'fazer'), 'decidir' => $this->pessoas->pode($eu, 'decidir'),
                'publicar' => $this->pessoas->pode($eu, 'publicar'), 'dono' => $eu->can('superadmin')],
            'filtros' => ['mes' => $this->mes($request), 'ciclo' => $request->integer('ciclo') ?: null, 'dias' => max(7, min(365, $request->integer('dias', 90))),
                'equipe' => $request->integer('equipe') ?: null],
            'dados'   => Inertia::defer(fn (): array => $this->{$aba}($request, $eu)),
        ]);
    }

    // ───── O que cada aba mostra ─────

    /** @return array<string, mixed> */
    private function defeitos(): array
    {
        return ['erros' => app(Defeitos::class)->lista()->values()->take(200)->all(), 'equipe' => $this->nomes(),
            'versoes' => DB::table('forja_dev_versoes')->whereNotNull('publicada_em')->orderByDesc('publicada_em')->limit(30)->get(['id', 'numero'])->all()];
    }

    /** @return array<string, mixed> */
    private function ciclos(Request $request): array
    {
        $svc = app(Ciclos::class);
        $lista = $svc->lista();
        $id = $request->integer('ciclo') ?: ($lista->firstWhere('situacao', 'active')['id'] ?? $lista->first()['id'] ?? null);

        return [
            'lista'  => $lista->all(),
            'ciclo'  => $id === null ? null : $svc->painel((int) $id),
            // O ritmo é o da equipe deste ciclo: misturar as outras daria uma média que ninguém entrega.
            'ritmo'  => $svc->ritmo($id === null ? null : (int) McpCycle::where('id', $id)->value('project_id')),
            'planos' => $svc->planos(),
            'equipes' => $this->equipes(),
            'soltas' => McpTask::whereNull('cycle_id')->whereIn('status', ['todo', 'doing', 'review', 'blocked'])->orderByRaw("FIELD(priority, 'p0', 'p1', 'p2', 'p3')")
                ->limit(200)->get(['task_id', 'title', 'estimate_h', 'priority'])->map(fn (McpTask $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'horas' => $t->estimate_h === null ? null : (float) $t->estimate_h, 'prioridade' => $t->priority])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function versoes(): array
    {
        $svc = app(Versoes::class);

        return [
            'versoes'  => $svc->lista()->all(),
            'produtos' => Versoes::PRODUTOS,
            'clientes' => $svc->porEmpresa()->all(),
            'fechados' => DB::table('forja_dev_dias_fechados')->where('ate', '>=', now()->toDateString())->orderBy('de')->get(['id', 'de', 'ate', 'motivo'])->all(),
            'prontas'  => McpTask::whereIn('status', ['todo', 'doing', 'review', 'done'])->whereNotIn('task_id', DB::table('forja_dev_versao_tarefas')->select('task_id'))
                ->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subDays(60)))
                ->orderByRaw("FIELD(status, 'review', 'done', 'doing', 'todo')")->limit(200)->get(['task_id', 'title', 'status'])
                ->map(fn (McpTask $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'situacao' => $t->status])->all(),
            'empresas' => $this->empresas(),
        ];
    }

    /** @return array<string, mixed> */
    private function novidades(): array
    {
        return ['lista' => app(Novidades::class)->daEquipe()->all(), 'tipos' => Novidades::TIPOS, 'no_cliente' => Recursos::ligadoEmAlgum('cliente_novidades'), 'empresas' => $this->empresas(),
            'ia' => Recursos::ligado('ia'), 'versoes' => DB::table('forja_dev_versoes')->where('situacao', '!=', 'desfeita')->orderByDesc('id')->limit(20)->get(['id', 'numero'])->all()];
    }

    /** @return array<string, mixed> */
    private function horas(Request $request, User $eu): array
    {
        $svc = app(Horas::class);
        $mes = $this->mes($request);
        $de = CarbonImmutable::parse("{$mes}-01");

        return [
            'fechado'   => $svc->fechado($mes),
            'atos'      => $svc->atos($mes)->all(),
            'clientes'  => $svc->porCliente($mes, $eu),
            'lancamentos' => $svc->lancamentos($mes)->all(),
            'previsto'  => $svc->previstoEFeito($de, $de->endOfMonth()),
            'contratos' => app(Contratos::class)->lista($eu),
            'empresas'  => $this->empresas(),
            'eu'        => $eu->id,
        ];
    }

    /** @return array<string, mixed> */
    private function medidas(Request $request): array
    {
        $svc = app(Medidas::class);
        $dias = max(7, min(365, $request->integer('dias', 90)));

        $equipe = $request->integer('equipe') ?: null;

        return ['equipes' => $this->equipes(), 'periodo' => $svc->periodo(CarbonImmutable::now()->subDays($dias), CarbonImmutable::now(), $equipe), 'semana' => $svc->semana(null, $equipe), 'sem_dono' => $svc->semDono(),
            'resultados' => DB::table('mcp_task_extras as x')->join('mcp_tasks as t', 't.task_id', '=', 'x.task_id')->whereNotNull('x.resultado_esperado')->where('t.status', 'done')
                ->orderByDesc('t.completed_at')->limit(50)->get(['t.task_id as id', 't.title as titulo', 'x.resultado_esperado as esperado', 'x.resultado_obtido as obtido'])->all(),
            'empresas' => $this->empresas()];
    }

    /** @return array<string, mixed> */
    private function ajustes(Request $request, User $eu): array
    {
        $custos = $this->pessoas->custos($eu);

        return [
            'catalogo' => Recursos::CATALOGO, 'ligados' => (object) Recursos::todos(), 'numeros' => Recursos::ajustes(),
            'pessoas'  => $this->pessoas->todas()->map(fn (array $p): array => $p + ['custo_hora' => $custos[$p['id']] ?? null])->values()->all(),
            'papeis'   => PessoasDaEquipe::PAPEIS, 'equipes' => $this->equipes(),
            'projetos' => DB::table('mcp_jira_projects')->orderBy('name')->get(['key', 'name'])->all(),
            'regras'   => app(RegrasProntas::class)->lista(), 'acoes' => RegrasProntas::ACOES,
            'folgas'   => DB::table('forja_dev_ausencias')->where('ate', '>=', now()->toDateString())->orderBy('de')->get(['id', 'user_id', 'de', 'ate'])->all(),
            'empresas' => $this->empresas(),
        ];
    }

    // ───── Defeitos ─────

    public function defeitoVirarTarefa(Request $request, string $assinatura, Defeitos $defeitos): JsonResponse
    {
        return $this->fazer('defeitos', function (User $eu) use ($request, $assinatura, $defeitos): array {
            $id = $defeitos->virarTarefa($assinatura, $request->validate(['quem' => ['nullable', Rule::in($this->pessoas->todas()->pluck('usuario')->push('claude'))]])['quem'] ?? null, $eu);

            return ['msg' => "É a tarefa {$id}.", 'id' => $id];
        });
    }

    public function defeitoAnotar(Request $request, string $assinatura, Defeitos $defeitos): JsonResponse
    {
        return $this->fazer('defeitos', function (User $eu) use ($request, $assinatura, $defeitos): string {
            $defeitos->anotar($assinatura, $request->validate([
                'gravidade' => ['sometimes', 'integer', 'between:1,4'], 'versao_id' => ['sometimes', 'nullable', 'integer', 'exists:forja_dev_versoes,id'],
                'o_que_houve' => ['sometimes', 'nullable', 'string', 'max:5000'], 'o_que_evita' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ]), $eu);

            return 'Salvo.';
        });
    }

    // ───── Ciclos ─────

    public function cicloAbrir(Request $request, Ciclos $ciclos): JsonResponse
    {
        return $this->fazer('ciclos', function (User $eu) use ($request, $ciclos): array {
            $id = $ciclos->abrir($request->validate([
                'nome' => ['required', 'string', 'max:100'], 'de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d'],
                'meta' => ['required', 'string', 'max:500'], 'projeto' => ['nullable', 'string', 'max:24'], 'metas' => ['nullable', 'array', 'max:10'], 'metas.*' => ['nullable', 'string', 'max:300'],
            ], ['nome.*' => 'Dê um nome ao ciclo.', 'de.*' => 'Diga quando começa.', 'ate.*' => 'Diga quando termina.', 'meta.*' => 'Escreva a meta do ciclo.']), $eu);

            return ['msg' => 'Ciclo aberto.', 'id' => $id];
        });
    }

    public function cicloEscolher(Request $request, int $id, Ciclos $ciclos): JsonResponse
    {
        return $this->fazer('ciclos', function (User $eu) use ($request, $id, $ciclos): string {
            $d = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['string', 'max:40'], 'entra' => ['required', 'boolean']]);
            $ciclos->escolher($id, $d['ids'], (bool) $d['entra'], $eu);

            return $d['entra'] ? 'Entrou no ciclo.' : 'Saiu do ciclo.';
        });
    }

    public function cicloFechar(Request $request, int $id, Ciclos $ciclos): JsonResponse
    {
        return $this->fazer('ciclos', function (User $eu) use ($request, $id, $ciclos): string {
            $d = $request->validate(['proximo' => ['nullable', 'integer'], 'bom' => ['nullable', 'string', 'max:1000'], 'ruim' => ['nullable', 'string', 'max:1000']]);
            $r = $ciclos->fechar($id, $d['proximo'] ?? null, $d, $eu);

            return "Ciclo fechado: {$r['entregues']} entregues, {$r['sobraram']} " . (($d['proximo'] ?? null) ? 'foram para o próximo.' : 'ficaram sem ciclo.');
        });
    }

    public function metaMarcar(Request $request, int $id, Ciclos $ciclos): JsonResponse
    {
        return $this->fazer('ciclos', function (User $eu) use ($request, $id, $ciclos): string {
            $d = $request->validate(['situacao' => ['required', Rule::in(['open', 'done', 'missed'])], 'resultado' => ['nullable', 'string', 'max:80']]);
            $ciclos->marcarMeta($id, $d['situacao'], $d['resultado'] ?? null, $eu);

            return 'Salvo.';
        });
    }

    public function metaLigar(Request $request, Ciclos $ciclos): JsonResponse
    {
        return $this->fazer('ciclos', function (User $eu) use ($request, $ciclos): string {
            $d = $request->validate(['tarefa' => ['required', 'string', 'max:40'], 'meta' => ['nullable', 'integer']]);
            $ciclos->ligarMeta($d['tarefa'], $d['meta'] ?? null, $eu);

            return 'Salvo.';
        });
    }

    // ───── Versões ─────

    public function versaoPlanejar(Request $request, Versoes $versoes): JsonResponse
    {
        return $this->fazer('versoes', function (User $eu) use ($request, $versoes): array {
            $id = $versoes->planejar($request->validate([
                'produto' => ['required', Rule::in(array_keys(Versoes::PRODUTOS))], 'numero' => ['required', 'string', 'max:40'], 'para' => ['nullable', 'date_format:Y-m-d'],
                'urgente' => ['nullable', 'boolean'], 'corrige' => ['nullable', 'integer', 'exists:forja_dev_versoes,id'],
            ], ['numero.*' => 'Dê um número à versão.']), $eu);

            return ['msg' => 'Versão planejada.', 'id' => $id];
        });
    }

    public function versaoAcao(Request $request, int $id, string $acao, Versoes $versoes): JsonResponse
    {
        return $this->fazer('versoes', function (User $eu) use ($request, $id, $acao, $versoes): string {
            $d = $request->validate([
                'tarefas' => ['nullable', 'array', 'max:200'], 'tarefas.*' => ['string', 'max:40'], 'tarefa' => ['nullable', 'string', 'max:40'],
                'item' => ['nullable', 'integer'], 'feito' => ['nullable', 'boolean'], 'empresas' => ['nullable', 'array'], 'empresas.*' => ['integer', 'exists:business,id'],
                'motivo' => [$acao === 'desfazer' ? 'required' : 'nullable', 'string', 'min:3', 'max:500'],
            ], ['motivo.*' => 'Escreva o que deu errado.']);
            $presas = [];
            switch ($acao) {
                case 'incluir': $versoes->incluir($id, $d['tarefas'] ?? [], $eu); break;
                case 'tirar': $versoes->tirar($id, (string) ($d['tarefa'] ?? ''), $eu); break;
                case 'conferir': $versoes->conferir($id, (int) ($d['item'] ?? -1), (bool) ($d['feito'] ?? true), $eu); break;
                case 'publicar': $presas = $versoes->publicar($id, $eu, $d['empresas'] ?? null); break;
                case 'liberar': $presas = $versoes->liberarParaTodas($id, $eu); break;
                case 'desfazer': $versoes->desfazer($id, $d['motivo'], $eu); break;
                default: $versoes->normalizou($id, $eu);
            }
            $msg = ['publicar' => 'Versão registrada como publicada.', 'liberar' => 'Liberada para todas.', 'desfazer' => 'Marcada como desfeita.'][$acao] ?? 'Salvo.';

            return $msg . ($presas === [] ? '' : ' Não terminaram: ' . implode(' ', $presas));
        });
    }

    public function diasFechar(Request $request, Versoes $versoes): JsonResponse
    {
        return $this->fazer('versoes', function (User $eu) use ($request, $versoes): string {
            $d = $request->validate(['de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d'], 'motivo' => ['required', 'string', 'max:120']], ['*.required' => 'Diga de quando até quando, e por quê.']);
            $versoes->fecharDias($d['de'], $d['ate'], $d['motivo'], $eu);

            return 'Nesses dias só sai correção urgente.';
        });
    }

    public function diasAbrir(int $id, Versoes $versoes): JsonResponse
    {
        return $this->fazer('versoes', function (User $eu) use ($id, $versoes): string {
            $versoes->abrirDias($id, $eu);

            return 'Os dias voltaram ao normal.';
        });
    }

    // ───── Novidades ─────

    public function novidadeSalvar(Request $request, Novidades $novidades): JsonResponse
    {
        return $this->fazer('novidades', function (User $eu) use ($request, $novidades): array {
            $d = $request->validate([
                'id' => ['nullable', 'integer'], 'tipo' => ['required', Rule::in(array_keys(Novidades::TIPOS))], 'titulo' => ['required', 'string', 'max:160'], 'texto' => ['required', 'string', 'max:5000'],
                'modulos' => ['nullable', 'array', 'max:80'], 'modulos.*' => ['string', 'max:60'], 'empresas' => ['nullable', 'array'], 'empresas.*' => ['integer', 'exists:business,id'],
                'inicio' => ['nullable', 'date'], 'fim' => ['nullable', 'date'],
            ], ['titulo.*' => 'Escreva o título.', 'texto.*' => 'Escreva o que mudou.']);
            foreach (['inicio', 'fim'] as $k) {
                $d[$k] = empty($d[$k]) ? null : CarbonImmutable::parse($d[$k])->toDateTimeString();
            }

            return ['msg' => 'Rascunho salvo.', 'id' => $novidades->salvar($d['id'] ?? null, $d, $eu)];
        });
    }

    public function novidadeDaVersao(int $versao, Novidades $novidades): JsonResponse
    {
        return $this->fazer('novidades', fn (User $eu): array => ['msg' => 'Rascunho pronto para você ajustar.', 'id' => $novidades->rascunharDaVersao($versao, $eu)]);
    }

    public function novidadeAcao(Request $request, int $id, string $acao, Novidades $novidades): JsonResponse
    {
        return $this->fazer('novidades', function (User $eu) use ($request, $id, $acao, $novidades): string {
            if ($acao === 'atualizar') {
                $d = $request->validate(['texto' => ['required', 'string', 'max:500'], 'resolvido' => ['nullable', 'boolean']], ['texto.*' => 'Escreva o que mudou.']);
                $novidades->atualizar($id, $d['texto'], (bool) ($d['resolvido'] ?? false), $eu);

                return 'Aviso atualizado.';
            }
            if ($acao === 'publicar') {
                // O cartão da Jana manda o texto como o dono deixou; a tela da Equipe publica o que já salvou.
                $d = $request->validate(['titulo' => ['sometimes', 'required', 'string', 'max:160'], 'texto' => ['sometimes', 'required', 'string', 'max:5000'], 'visto' => ['nullable', 'string']],
                    ['titulo.*' => 'Escreva o título.', 'texto.*' => 'Escreva o que mudou.']);
                $novidades->publicar($id, $eu, array_diff_key($d, ['visto' => 1]), $d['visto'] ?? null);

                return 'Publicada.';
            }
            if ($acao === 'dispensar') {
                $novidades->dispensar($id, $eu);

                return 'Dispensada. Nada vai para os clientes.';
            }
            $novidades->retirar($id, $eu);

            return 'Retirada do cliente.';
        });
    }

    public function novidadeReescrever(Request $request, Ajudante $ajudante): JsonResponse
    {
        return $this->fazer('ia', fn (User $eu): array => ['texto' => $ajudante->rascunho('novidade', $request->validate(['texto' => ['required', 'string', 'max:5000']])['texto'], $eu)]);
    }

    // ───── Horas e contratos ─────

    public function horaSalvar(Request $request, Horas $horas, ?int $id = null): JsonResponse
    {
        return $this->fazer('horas', function (User $eu) use ($request, $horas, $id): array {
            $d = $request->validate([
                'minutos' => ['required', 'integer', 'min:1', 'max:1440'], 'dia' => ['required', 'date_format:Y-m-d'], 'tarefa' => ['nullable', 'string', 'max:40'],
                'cliente' => ['nullable', 'integer'], 'cobra' => ['nullable', 'boolean'], 'nota' => ['nullable', 'string', 'max:200'],
            ], ['minutos.*' => 'Diga quanto tempo levou.', 'dia.*' => 'Diga o dia.']);
            if ($id === null) {
                return ['msg' => 'Horas lançadas.', 'id' => $horas->lancar($d, $eu)];
            }
            $horas->corrigir($id, $d, $eu);

            return ['msg' => 'Horas corrigidas.'];
        });
    }

    public function horaApagar(int $id, Horas $horas): JsonResponse
    {
        return $this->fazer('horas', function (User $eu) use ($id, $horas): string {
            $horas->apagar($id, $eu);

            return 'Lançamento apagado.';
        });
    }

    public function horaDecidir(Request $request, Horas $horas): JsonResponse
    {
        return $this->fazer('horas', function (User $eu) use ($request, $horas): string {
            $d = $request->validate(['ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer'], 'aprova' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:200']]);
            $n = $horas->decidir($d['ids'], (bool) $d['aprova'], $d['motivo'] ?? null, $eu);

            return ($n === 1 ? '1 lançamento ' : "{$n} lançamentos ") . ($d['aprova'] ? ($n === 1 ? 'aprovado.' : 'aprovados.') : ($n === 1 ? 'devolvido.' : 'devolvidos.'));
        });
    }

    public function mesMudar(Request $request, string $mes, Horas $horas): JsonResponse
    {
        return $this->fazer('horas', function (User $eu) use ($request, $mes, $horas): string {
            if ($request->boolean('reabrir')) {
                $horas->reabrirMes($mes, $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']], ['motivo.*' => 'Escreva por que vai reabrir.'])['motivo'], $eu);

                return 'Mês reaberto.';
            }
            $horas->fecharMes($mes, $eu);

            return 'Mês fechado.';
        });
    }

    public function horasBaixar(Request $request, Horas $horas, Planilha $planilha): StreamedResponse
    {
        abort_unless(Recursos::ligado('horas'), 404);

        return $planilha->horas($horas, $this->mes($request), $request->integer('cliente') ?: null);
    }

    public function contratoSalvar(Request $request, int $empresa, Contratos $contratos): JsonResponse
    {
        return $this->fazer('horas', function (User $eu) use ($request, $empresa, $contratos): string {
            $contratos->gravar($empresa, $request->validate([
                'minutos_mes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:600000'], 'valor_mes' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
                'prazos' => ['sometimes', 'nullable', 'array'], 'prazos.*' => ['nullable', 'integer', 'min:1', 'max:2000'],
            ]), $eu);

            return 'Contrato salvo.';
        });
    }

    public function relatorioDoCliente(Request $request, int $empresa, Contratos $contratos): JsonResponse
    {
        return $this->fazer('medidas', function () use ($request, $empresa, $contratos): array {
            $de = CarbonImmutable::parse($this->mes($request) . '-01');

            return ['relatorio' => $contratos->relatorio($empresa, $de, $de->endOfMonth())];
        });
    }

    // ───── Ajustes (só o dono) ─────

    public function recursoMudar(Request $request, string $recurso): JsonResponse
    {
        return $this->doDono(function () use ($request, $recurso): string {
            $d = $request->validate(['ligado' => ['required', 'boolean'], 'empresas' => ['nullable', 'array'], 'empresas.*' => ['integer', 'exists:business,id']]);
            abort_unless(isset(Recursos::CATALOGO[$recurso]), 404);
            Recursos::gravar($recurso, $d['ligado'] ? (($d['empresas'] ?? []) ?: true) : false);

            return Recursos::CATALOGO[$recurso]['nome'] . ($d['ligado'] ? ': ligado.' : ': desligado.');
        });
    }

    public function numerosMudar(Request $request): JsonResponse
    {
        return $this->doDono(function () use ($request): string {
            Recursos::gravarAjustes($request->validate(collect(Recursos::AJUSTES)->map(fn (): array => ['sometimes', 'integer', 'min:0', 'max:2000'])->all()));

            return 'Salvo.';
        });
    }

    public function pessoaMudar(Request $request, int $id): JsonResponse
    {
        return $this->doDono(function () use ($request, $id): string {
            $this->pessoas->gravar($id, $request->validate([
                'papeis' => ['sometimes', 'array'], 'papeis.*' => [Rule::in(array_keys(PessoasDaEquipe::PAPEIS))], 'horas_semana' => ['sometimes', 'nullable', 'numeric', 'between:0,80'],
                'custo_hora' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'], 'equipe_id' => ['sometimes', 'nullable', 'integer', 'exists:forja_dev_equipes,id'],
            ]));

            return 'Salvo.';
        });
    }

    public function folgaCriar(Request $request, int $id): JsonResponse
    {
        return $this->doDono(function () use ($request, $id): string {
            $d = $request->validate(['de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d']], ['*.required' => 'Diga de quando até quando.']);
            $this->pessoas->folga($id, $d['de'], $d['ate']);

            return 'Folga anotada.';
        });
    }

    public function folgaApagar(int $id): JsonResponse
    {
        return $this->doDono(function () use ($id): string {
            DB::table('forja_dev_ausencias')->where('id', $id)->delete();

            return 'Folga tirada.';
        });
    }

    public function equipeSalvar(Request $request, ?int $id = null): JsonResponse
    {
        return $this->doDono(function () use ($request, $id): string {
            $d = $request->validate(['nome' => ['required', 'string', 'max:60', Rule::unique('forja_dev_equipes', 'nome')->ignore($id)], 'projetos' => ['nullable', 'array'], 'projetos.*' => ['exists:mcp_jira_projects,key']],
                ['nome.unique' => 'Já existe uma equipe com este nome.', 'nome.required' => 'Dê um nome à equipe.']);
            $linha = ['nome' => $d['nome'], 'projetos' => json_encode($d['projetos'] ?? []), 'updated_at' => now()];
            $id === null ? DB::table('forja_dev_equipes')->insert($linha + ['created_at' => now()]) : DB::table('forja_dev_equipes')->where('id', $id)->update($linha);

            return 'Equipe salva.';
        });
    }

    public function regraSalvar(Request $request, RegrasProntas $regras, ?int $id = null): JsonResponse
    {
        return $this->doDono(function (User $eu) use ($request, $regras, $id): string {
            $regras->gravar($id, $request->validate([
                'nome' => ['required', 'string', 'max:120'], 'situacao' => ['required', 'string'], 'tipo' => ['nullable', Rule::in(McpTask::TYPES)],
                'acao' => ['required', 'string'], 'valor' => ['nullable', 'string', 'max:60'], 'ligada' => ['nullable', 'boolean'],
            ], ['nome.*' => 'Dê um nome à regra.']), $eu);

            return 'Regra salva.';
        });
    }

    public function regraApagar(int $id, RegrasProntas $regras): JsonResponse
    {
        return $this->doDono(function (User $eu) use ($id, $regras): string {
            $regras->apagar($id, $eu);

            return 'Regra apagada.';
        });
    }

    /** @param  \Closure(User): (string|array<string, mixed>)  $acao */
    private function doDono(\Closure $acao): JsonResponse
    {
        abort_unless(auth()->user()->can('superadmin'), 403);

        return $this->responder($acao);
    }

    private function mes(Request $request): string
    {
        $mes = $request->input('mes');

        return is_string($mes) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $mes) ? $mes : now()->format('Y-m');
    }

    /** @return list<array{usuario: string, nome: string}> */
    private function nomes(): array
    {
        return $this->pessoas->todas()->map(fn (array $p): array => ['usuario' => $p['usuario'], 'nome' => $p['nome']])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function equipes(): array
    {
        return DB::table('forja_dev_equipes')->orderBy('nome')->get()->map(fn (object $e): array => ['id' => (int) $e->id, 'nome' => $e->nome, 'projetos' => json_decode((string) $e->projetos, true) ?: []])->all();
    }

    /**
     * SUPERADMIN: a equipe da plataforma escolhe o cliente das horas, da versão e do aviso.
     *
     * @return list<array{id: int, nome: string}>
     */
    private function empresas(): array
    {
        return DB::table('business')->where('is_active', 1)->orderBy('name')->limit(2000)->get(['id', 'name as nome'])->map(fn (object $b): array => (array) $b)->all();
    }
}

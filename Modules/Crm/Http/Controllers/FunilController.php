<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Entities\Deal;
use Modules\Crm\Services\DealPipelineService;
use Modules\Crm\Services\Vendas\ContatoNovo;
use Modules\Crm\Services\Vendas\FunilDaEmpresa;
use Modules\Crm\Services\Vendas\NegocioService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\VisaoDoVendedor;

/**
 * Funil de vendas em kanban sobre `crm_deals` (US-CRM-092 · ADR 0441).
 *
 * O motor é o `DealPipelineService` (mover etapa com histórico, resumo por etapa, previsão
 * ponderada), que já existia sem tela. Permissões próprias: `crm.funil.ver` para abrir e
 * `crm.funil.editar` para criar negócio e mover de etapa — ninguém tem por padrão, então a tela
 * nasce desligada em toda empresa até o admin liberar no papel (Camada 3).
 *
 * Tier 0 (ADR 0093): business_id da sessão em toda leitura e escrita; contato de outra empresa
 * é recusado; negócio de outra empresa dá 404.
 */
class FunilController extends Controller
{
    /** Rótulos das etapas em PT, na ordem de `Deal::STAGES`. */
    public const ROTULOS = [
        Deal::STAGE_LEAD => 'Lead',
        Deal::STAGE_QUALIFICACAO => 'Qualificado',
        Deal::STAGE_PROPOSTA => 'Proposta',
        Deal::STAGE_NEGOCIACAO => 'Negociação',
        Deal::STAGE_GANHO => 'Ganho',
        Deal::STAGE_PERDIDO => 'Perdido',
    ];

    public function __construct(
        private readonly DealPipelineService $pipeline,
        private readonly RecursosDeVendas $recursos,
        private readonly FunilDaEmpresa $funil,
        private readonly VisaoDoVendedor $visao,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(auth()->user()?->can('crm.funil.ver'), 403);
        $businessId = (int) $request->session()->get('user.business_id');

        // Busca e filtro por responsável no servidor (onda F-backend, UC-CRMFN-06). O resumo (KPIs)
        // segue sem filtro — é o funil da empresa inteira, com a mesma fórmula de antes.
        $texto = fn (string $c): string => is_scalar($v = $request->input($c)) ? trim((string) $v) : ''; // `?q[]=x` vale como vazio
        $filtros = array_filter([
            'q' => $texto('q'),
            'responsavel' => ctype_digit($texto('responsavel')) ? $texto('responsavel') : '',
        ], fn ($v) => $v !== '');

        // US-CRM-100 a 102: com as funções desligadas é um funil só, com as seis etapas e todos os negócios, como antes.
        $funcoes = $this->recursos->daEmpresa($businessId);
        $funis = $this->funil->funis($businessId);
        $funilId = ctype_digit($texto('funil')) && in_array((int) $texto('funil'), array_column($funis, 'id'), true) ? (int) $texto('funil') : null;
        $escopo = ['proprios' => $funcoes['funis_proprios'], 'funil' => $funilId, 'donos' => $this->visao->donos($businessId, auth()->user())];
        $etapas = $this->funil->etapas($businessId, $funilId);

        return Inertia::render('Crm/Funil/Index', [
            'filtros' => $filtros + ($funilId !== null ? ['funil' => (string) $funilId] : []),
            'etapas' => $etapas,
            'funis' => array_map(fn ($f) => ['value' => (string) ($f['id'] ?? ''), 'label' => $f['nome']], $funis),
            'completo' => $funcoes['negocio_completo'],
            'motivos' => NegocioService::MOTIVOS,
            'pode_gerir' => (bool) auth()->user()?->can('crm.vendas.gerir'),
            'pede_prometido' => $funcoes['fechamento'],
            'equipe' => $funcoes['negocio_completo'] && auth()->user()?->can('crm.vendas.gerir') ? $this->equipe($businessId) : [],
            'pode_editar' => (bool) auth()->user()?->can('crm.funil.editar'),
            'negocios' => Inertia::defer(fn () => $this->negocios($businessId, $filtros, $escopo, $etapas, $funcoes['negocio_completo'])),
            // Soma e quantidade de cada coluna saem do banco: o quadro mostra até POR_ETAPA cartões por etapa.
            'colunas' => Inertia::defer(fn () => $this->colunas($businessId, $filtros, $escopo, $etapas)),
            'responsaveis' => Inertia::defer(fn () => $this->responsaveis($businessId, $escopo['donos'])),
            'resumo' => Inertia::defer(fn () => $funcoes['funis_proprios'] || $escopo['donos'] !== null
                ? $this->funil->resumo($businessId, $funilId, Carbon::now()->endOfMonth(), $escopo['donos'])
                : ['por_etapa' => $this->pipeline->pipelineSummary($businessId), 'previsao_mes' => $this->pipeline->forecastFechamento($businessId, Carbon::now()->endOfMonth())]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->can('crm.funil.editar'), 403);
        $businessId = (int) $request->session()->get('user.business_id');

        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:191'],
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $businessId)],
            'valor_estimado' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'data_fechamento_prevista' => ['nullable', 'date'],
            'funil_id' => ['nullable', 'integer'],
        ]);
        $funilId = isset($dados['funil_id']) && $this->recursos->ligado($businessId, 'funis_proprios') ? (int) $dados['funil_id'] : null;
        $funil = collect($this->funil->funis($businessId))->firstWhere('id', $funilId);
        abort_if($funil === null, 404);

        $deal = Deal::query()->create([
            'business_id' => $businessId,
            'contact_id' => (int) $dados['contact_id'],
            'titulo' => $dados['titulo'],
            'stage' => $funil['etapas'][0]['id'],
            'funil_id' => $funilId,
            // Valor de negócio vem como número (não texto pt-BR) e é arredondado a 2 casas.
            'valor_estimado' => round((float) $dados['valor_estimado'], 2),
            'data_fechamento_prevista' => $dados['data_fechamento_prevista'] ?? null,
            'owner_user_id' => (int) auth()->id(),
        ]);
        app(ContatoNovo::class)->nasceu($businessId, (int) $deal->id, false);

        return back()->with('success', 'Negócio criado no funil.');
    }

    public function mover(Request $request, int $id): RedirectResponse
    {
        abort_unless(auth()->user()?->can('crm.funil.editar'), 403);
        $businessId = (int) $request->session()->get('user.business_id');

        $completo = $this->recursos->ligado($businessId, 'negocio_completo');
        $dados = $request->validate([
            'etapa' => ['required', 'string', $completo ? 'max:40' : Rule::in(Deal::STAGES)],
            'razao' => ['nullable', 'string', 'max:500'],
            'motivo' => ['nullable', 'string', 'max:40'],
            'prometido' => ['nullable', 'string', 'max:5000'],
        ]);
        $dono = Deal::query()->where('business_id', $businessId)->where('id', $id)->value('owner_user_id');
        abort_if($dono === null, 404);
        $this->visao->exigir($businessId, auth()->user(), (int) $dono);

        if ($completo) {
            try {
                app(NegocioService::class)->mover($businessId, $id, $dados['etapa'], ['motivo' => $dados['motivo'] ?? null, 'texto' => $dados['razao'] ?? null, 'prometido' => $dados['prometido'] ?? null], (int) auth()->id());
            } catch (\DomainException $e) {
                return back()->withErrors(['etapa' => $e->getMessage()]);
            }

            return back()->with('success', 'Negócio movido.');
        }

        try {
            $this->pipeline->moverStage($businessId, $id, $dados['etapa'], $dados['razao'] ?? null);
        } catch (\RuntimeException) {
            return back()->withErrors(['etapa' => 'Negócio ganho ou perdido não muda de etapa.']);
        }

        return back()->with('success', 'Negócio movido para '.self::ROTULOS[$dados['etapa']].'.');
    }

    /** Cartões carregados por etapa; acima disso a coluna avisa quantos faltam e a busca acha o resto. */
    public const POR_ETAPA = 100;

    /** Consulta dos negócios da empresa com os filtros da tela; a lista e a soma saem dela. */
    private function consulta(int $businessId, array $filtros, array $escopo): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('crm_deals as d')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'd.contact_id')->where('c.business_id', $businessId))
            ->leftJoin('users as u', 'u.id', '=', 'd.owner_user_id')
            ->where('d.business_id', $businessId)
            ->whereNull('d.deleted_at')
            ->when($escopo['proprios'], fn ($x) => $escopo['funil'] === null ? $x->whereNull('d.funil_id') : $x->where('d.funil_id', $escopo['funil']))
            ->when($escopo['donos'] !== null, fn ($x) => $x->whereIn('d.owner_user_id', $escopo['donos'] ?: [0]));

        if (! empty($filtros['responsavel'])) {
            $q->where('d.owner_user_id', (int) $filtros['responsavel']);
        }
        if (! empty($filtros['q'])) {
            $termo = '%'.$filtros['q'].'%';
            $q->where(fn ($w) => $w->where('d.titulo', 'like', $termo)
                ->orWhere('c.name', 'like', $termo)
                ->orWhere('c.supplier_business_name', 'like', $termo));
        }

        return $q;
    }

    /** @return array<string, array{total: float, quantos: int}> */
    private function colunas(int $businessId, array $filtros, array $escopo, array $etapas): array
    {
        $r = $this->consulta($businessId, $filtros, $escopo)->groupBy('d.stage')
            ->selectRaw('d.stage, COUNT(*) as quantos, COALESCE(SUM(d.valor_estimado), 0) as total')->get()->keyBy('stage');

        return collect($etapas)->mapWithKeys(fn (array $e) => [$e['id'] => [
            'total' => round((float) ($r->get($e['id'])->total ?? 0), 2), 'quantos' => (int) ($r->get($e['id'])->quantos ?? 0),
        ]])->all();
    }

    /** @return list<array<string, mixed>> */
    private function negocios(int $businessId, array $filtros, array $escopo, array $etapas, bool $completo): array
    {
        return collect($etapas)
            ->flatMap(fn (array $etapa) => $this->negociosDaEtapa($businessId, $filtros, $escopo, $etapa, $completo))
            ->values()->all();
    }

    private function negociosDaEtapa(int $businessId, array $filtros, array $escopo, array $etapa, bool $completo): \Illuminate\Support\Collection
    {
        return $this->consulta($businessId, $filtros, $escopo)->where('d.stage', $etapa['id'])
            ->orderByDesc('d.updated_at')->orderByDesc('d.id')
            ->limit(self::POR_ETAPA)
            ->get([
                DB::raw($completo ? '(SELECT MIN(t.vence_em) FROM crm_negocio_tarefas t WHERE t.deal_id = d.id AND t.feita_em IS NULL) as proxima' : 'NULL as proxima'),
                'd.etapa_desde', 'd.created_at',
                'd.id', 'd.titulo', 'd.stage', 'd.valor_estimado', 'd.data_fechamento_prevista', 'd.updated_at',
                'c.id as contato_id', 'c.name as contato', 'c.supplier_business_name as empresa',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as responsavel"),
            ])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'titulo' => (string) $r->titulo,
                'etapa' => (string) $r->stage,
                'valor' => (float) $r->valor_estimado,
                'fechamento_previsto' => $r->data_fechamento_prevista ? Carbon::parse($r->data_fechamento_prevista)->format('d/m/Y') : null,
                'atualizado_em' => Carbon::parse($r->updated_at)->toIso8601String(),
                'contato_id' => $r->contato_id !== null ? (int) $r->contato_id : null,
                'contato' => trim((string) ($r->empresa ?: $r->contato)) ?: null,
                'responsavel' => trim((string) $r->responsavel) ?: null,
            ] + ($completo ? $this->ritmo($r, $etapa) : []));
    }

    /** US-CRM-100: dias na etapa, se passou do prazo e quando é a próxima tarefa. */
    private function ritmo(object $r, array $etapa): array
    {
        $dias = (int) Carbon::parse($r->etapa_desde ?? $r->created_at)->diffInDays(now(), true);

        return [
            'dias_na_etapa' => $dias,
            'parado' => ! $etapa['terminal'] && $etapa['prazo_dias'] > 0 && $dias >= $etapa['prazo_dias'],
            'proxima_tarefa' => $r->proxima ? Carbon::parse($r->proxima)->format('d/m') : null,
            'tarefa_atrasada' => $r->proxima !== null && Carbon::parse($r->proxima)->isPast(),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function equipe(int $businessId): array
    {
        return DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->where('allow_login', 1)->where('user_type', 'user')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => trim($u->first_name.' '.$u->last_name) ?: 'Sem nome'])->all();
    }

    /**
     * Quem é dono de algum negócio desta empresa — as opções do filtro "Responsável".
     *
     * @return list<array{value: string, label: string}>
     */
    private function responsaveis(int $businessId, ?array $donos = null): array
    {
        return DB::table('crm_deals as d')
            ->join('users as u', fn ($j) => $j->on('u.id', '=', 'd.owner_user_id')->where('u.business_id', $businessId))
            ->where('d.business_id', $businessId)
            ->whereNull('d.deleted_at')
            ->when($donos !== null, fn ($q) => $q->whereIn('d.owner_user_id', $donos ?: [0]))
            ->groupBy('u.id', 'u.first_name', 'u.last_name')
            ->orderBy('u.first_name')
            ->get(['u.id', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as nome")])
            ->map(fn ($r) => ['value' => (string) $r->id, 'label' => trim((string) $r->nome) ?: 'Sem nome'])
            ->values()
            ->all();
    }
}

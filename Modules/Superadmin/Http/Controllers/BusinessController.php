<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\Services\Plataforma\ClientesDaPlataforma;
use App\Services\Support\SupportAccessService;
use App\User;
use App\Util\OtelHelper;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Superadmin\Observers\BusinessAutoSubscriptionObserver;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Http\Requests\StoreBusinessRequest;
use Modules\Superadmin\Http\Requests\UpdateBusinessPasswordRequest;
use Modules\Superadmin\Notifications\PasswordUpdateNotification;
use Modules\Superadmin\Services\BusinessAuditService;
use Modules\Superadmin\Support\RotuloAssinatura;
use Spatie\Permission\Models\Permission;
use Yajra\DataTables\Facades\DataTables;

class BusinessController extends BaseController
{
    /** Licença do Office · assinatura do online (`FILTROS` do RotuloAssinatura) · cadastro. */
    private const CONTRATOS = ['liberado', 'bloqueado', 'ativa', 'pendente', 'vencida', 'cancelada', 'bloqueada', 'sem', 'inativo'];

    protected $businessUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Lista de negócios (`GET /superadmin/business`) — onda SA-O2.
     *
     * Deixou de servir DataTables por AJAX e passou a Inertia com paginação SERVER-SIDE.
     * A troca não é cosmética: o legado trazia a página inteira pro DataTables montar, e
     * o `groupBy('business.id')` que ele usava para desfazer a multiplicação do join com
     * `business_locations` quebra a contagem do `paginate()` (o COUNT passa a ser por
     * grupo). Aqui o local vira SUBQUERY ESCALAR e a assinatura entra pela mais recente
     * (`MAX(id)`), então cada negócio é exatamente uma linha e o total pagina certo.
     */
    public function index(Request $request): InertiaResponse
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        return OtelHelper::spanBiz('superadmin.negocios.index', function () use ($request) {
            $aberto = (int) $request->input('negocio', 0);
            $novo = $request->boolean('novo');

            $filtros = [
                'q' => trim((string) $request->input('q', '')),
                'sistema' => $this->opcaoValida($request->input('sistema'), ['office', 'online']),
                'uso' => $this->opcaoValida($request->input('uso'), ['em', 'sem', 'conferir']),
                'contrato' => $this->opcaoValida($request->input('contrato'), self::CONTRATOS),
                'pacote' => $request->input('pacote'),
                'ordem' => $this->opcaoValida($request->input('ordem'), ['uso', '-uso', 'nome', '-nome']) ?? 'uso',
            ];

            return Inertia::render('superadmin/Negocios/Index', [
                'filtros' => $filtros,
                'aberto' => $aberto > 0 ? $aberto : null,
                'pacotes' => Inertia::defer(fn () => $this->opcoesDePacote()),
                'contagens' => Inertia::defer(fn () => app(ClientesDaPlataforma::class)->contagens()),
                'negocios' => Inertia::defer(fn () => $this->negociosPayload($filtros)),
                // Drawer PT-02: e um ESTADO da lista (?negocio=<id>), nao outra tela. Só
                // consulta quando ha id — sem id, a closure nem roda.
                'detalhe' => Inertia::defer(
                    fn () => $aberto > 0 ? $this->detalheDoNegocio($aberto) : null
                ),
                // Drawer "Novo negócio" (thread Superadmin 02, PR-2): também é estado da lista
                // (`?novo=1`). As opções do formulário só são consultadas quando ele abre.
                'novo' => $novo,
                'formNovo' => Inertia::defer(fn () => $novo ? $this->opcoesDoFormNovo() : null),
            ]);
        }, ['component' => 'superadmin.negocios.index']);
    }

    /**
     * Opções do drawer "Novo negócio" — as mesmas listas que a Blade `business.create` montava
     * (moedas, fusos, pacotes ativos por `sort_order`, gateways configurados).
     *
     * @return array<string, mixed>
     */
    private function opcoesDoFormNovo(): array
    {
        $moedas = collect($this->businessUtil->allCurrencies())
            ->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])
            ->values()->all();

        return [
            'moedas' => $moedas,
            'moeda_padrao' => DB::table('currencies')->where('code', 'BRL')->value('id'),
            'fusos' => array_values($this->businessUtil->allTimeZones()),
            'fuso_padrao' => config('app.timezone'),
        ] + $this->opcoesDeAssinatura();
    }

    /**
     * Pacotes ativos (por `sort_order`) e formas de pagamento configuradas — as listas que a
     * Blade `add_subscription` montava. Servem ao "Novo negócio" e ao "Adicionar assinatura" do
     * drawer, que gravam pelo mesmo `_add_subscription`.
     *
     * @return array{pacotes: list<array<string, mixed>>, gateways: list<array{id: string, nome: string}>}
     */
    private function opcoesDeAssinatura(): array
    {
        return [
            'pacotes' => Package::active()->orderBy('sort_order')
                ->get(['id', 'name', 'user_count', 'location_count'])
                ->map(fn ($p) => [
                    'id' => (int) $p->id,
                    'nome' => (string) $p->name,
                    'usuarios' => (int) $p->user_count,
                    'locais' => (int) $p->location_count,
                ])->values()->all(),
            'gateways' => collect($this->_payment_gateways())
                ->map(fn ($nome, $id) => ['id' => (string) $id, 'nome' => (string) $nome])
                ->values()->all(),
        ];
    }

    /** Opção de filtro fora da lista vira `null` — nunca chega cru na query. */
    private function opcaoValida(?string $valor, array $aceitos): ?string
    {
        return in_array($valor, $aceitos, true) ? $valor : null;
    }

    /**
     * Pacotes para o filtro. Só id + nome: a lista é combo, não catálogo.
     *
     * @return array<int, array{id: int, nome: string}>
     */
    private function opcoesDePacote(): array
    {
        return Package::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->name])
            ->all();
    }

    /**
     * Página de clientes já filtrada. A empresa operadora não é cliente e fica fora.
     *
     * SUPERADMIN: leitura GLOBAL cross-tenant intencional (ADR 0093 §exceções) — esta tela
     * existe para enxergar todos os negócios da plataforma.
     */
    private function negociosPayload(array $filtros): array
    {
        $hoje = \Carbon::today()->toDateString();

        // DB::table, não Business::query(): as colunas do JOIN (`sub_status`, `pacote`,
        // `cidade`, `dono`…) não existem no model, e hidratar Eloquent pra montar uma lista
        // de leitura não paga. O PHPStan reclamava disso com razão (`property.notFound`).
        $clientes = app(ClientesDaPlataforma::class);
        $query = $clientes->comUso($clientes->doSistema($clientes->consulta(), $filtros['sistema']), $filtros['uso'])
            // A assinatura MAIS RECENTE de cada negócio, uma só. Sem o MAX(id) o join
            // multiplicaria a linha por assinatura histórica e a paginação mentiria.
            ->leftJoin('subscriptions AS s', function ($join) {
                $join->on('business.id', '=', 's.business_id')
                    ->whereRaw('s.id = (SELECT MAX(s2.id) FROM subscriptions s2 WHERE s2.business_id = business.id AND s2.deleted_at IS NULL)');
            })
            ->leftJoin('packages AS p', 's.package_id', '=', 'p.id')
            ->leftJoin('users AS u', 'u.id', '=', 'business.owner_id')
            ->select([
                'business.id',
                'business.name',
                'business.is_active',
                'business.is_officeimpresso',
                'business.officeimpresso_bloqueado',
                'business.demonstracao',
                'up.ultimo AS uso_programa',
                'uv.ultimo AS uso_venda',
                'u.email AS dono_email',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS dono"),
                's.status AS sub_status',
                's.end_date AS sub_fim',
                'p.name AS pacote',
                // Subquery escalar em vez de join: `business_locations` é 1-para-N e o join
                // duplicaria o negócio por local.
                DB::raw('(SELECT bl.city FROM business_locations bl WHERE bl.business_id = business.id ORDER BY bl.id LIMIT 1) AS cidade'),
            ]);

        if ($filtros['q'] !== '') {
            $termo = '%'.$filtros['q'].'%';
            $query->where(function ($w) use ($termo, $filtros) {
                $w->where('business.name', 'like', $termo)
                    ->orWhere('u.email', 'like', $termo)
                    ->orWhere('u.first_name', 'like', $termo)
                    ->orWhere('u.last_name', 'like', $termo)
                    ->orWhereExists(fn ($l) => $l->from('business_locations AS lc')
                        ->whereColumn('lc.business_id', 'business.id')->where('lc.city', 'like', $termo));

                // Busca por número do negócio só quando o termo É um número — senão a
                // comparação vira cast implícito e casa linha errada.
                if (ctype_digit($filtros['q'])) {
                    $w->orWhere('business.id', (int) $filtros['q']);
                }
            });
        }

        if (! empty($filtros['pacote'])) {
            $query->where('p.id', (int) $filtros['pacote']);
        }

        // O contrato é o do SISTEMA do cliente, como a coluna mostra: licença no Office, assinatura no online.
        $contrato = $filtros['contrato'];
        if ($contrato === 'liberado' || $contrato === 'bloqueado') {
            $clientes->doSistema($query, 'office')
                ->whereRaw('COALESCE(business.officeimpresso_bloqueado, 0) = ?', [$contrato === 'bloqueado' ? 1 : 0]);
        } elseif ($contrato === 'inativo') {
            $query->where('business.is_active', 0);
        } elseif ($contrato !== null) {
            $clientes->doSistema($query, 'online');
            $contrato === 'sem' ? $query->whereNull('s.id') : RotuloAssinatura::filtro($query, $contrato, $hoje, 's.status', 's.end_date', 's.trial_end_date');
        }

        // `uso` = quem usou há menos tempo primeiro; quem nunca usou vai para o fim. O id desempata a paginação.
        $sentido = str_starts_with($filtros['ordem'], '-') ? 'desc' : 'asc';
        if (ltrim($filtros['ordem'], '-') === 'nome') {
            $query->orderBy('business.name', $sentido);
        } else {
            $query->orderByRaw("GREATEST(COALESCE(up.ultimo, '1970-01-02'), COALESCE(uv.ultimo, '1970-01-02')) ".($sentido === 'asc' ? 'DESC' : 'ASC'));
        }

        $pagina = $query->orderByDesc('business.id')->paginate(20)->withQueryString();
        $maquinas = $clientes->maquinas(collect($pagina->items())->pluck('id')->map(fn ($id) => (int) $id)->all());

        return [
            'linhas' => collect($pagina->items())->map(fn ($b) => [
                'id' => (int) $b->id,
                'nome' => (string) $b->name,
                'dono' => trim((string) ($b->dono ?? '')) ?: null,
                'email' => $b->dono_email,
                'cidade' => $b->cidade,
                'pacote' => $b->pacote,
                'ativo' => (bool) $b->is_active,
                'assinatura' => $this->rotuloDeAssinatura($b->sub_status, $b->sub_fim),
                'sistema' => $b->is_officeimpresso ? 'office' : 'online',
                'bloqueado' => (bool) $b->officeimpresso_bloqueado,
                'demonstracao' => (bool) $b->demonstracao,
                'uso' => $clientes->uso((bool) $b->is_officeimpresso, $b->uso_programa, $b->uso_venda),
                'maquinas' => $maquinas[(int) $b->id] ?? ['total' => 0, 'versao' => null],
            ])->all(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'por_pagina' => $pagina->perPage(),
        ];
    }

    /**
     * Detalhe de UM negócio para o drawer (PT-02) — onda SA-O2b.
     *
     * Chega por partial reload (`?negocio=<id>`), sem rota de página nova: o drawer é um
     * estado da lista, não outra tela.
     *
     * DUAS SEÇÕES DO F1 FICARAM DE FORA, e não por esquecimento (medido em prod 2026-08-19):
     *
     *  · **Valor recorrente / MRR do negócio** — a cobrança recorrente vive em
     *    `rb_subscriptions`, que aponta pra `contacts` do biz=1 (a carteira do CRM), e NÃO
     *    existe FK ligando contato a `business`. Tentar casar por nome acerta 4 de 109.
     *    Mostrar o valor errado no drawer de um cliente é pior que não mostrar.
     *
     *  · **Uso contra o teto do pacote** — só 5 dos 75 pacotes têm limite definido
     *    (`user_count > 0`); nos outros 70 o teto é 0, que no UltimatePOS significa
     *    ILIMITADO. Barra de progresso contra ilimitado não informa nada.
     *
     * @return array<string, mixed>|null  null quando o id não existe
     */
    private function detalheDoNegocio(int $negocioId): ?array
    {
        // SUPERADMIN: leitura GLOBAL cross-tenant intencional (ADR 0093 §exceções).
        $b = DB::table('business')
            ->leftJoin('users AS u', 'u.id', '=', 'business.owner_id')
            ->leftJoin('currencies AS cur', 'cur.id', '=', 'business.currency_id')
            ->where('business.id', $negocioId)
            ->select([
                'business.id',
                'business.name',
                'business.is_active',
                'business.is_officeimpresso',
                'business.officeimpresso_bloqueado',
                'business.created_at',
                'business.tax_label_1',
                'business.tax_number_1',
                'business.tax_label_2',
                'business.tax_number_2',
                'business.time_zone',
                'business.logo',
                'business.created_by',
                'cur.currency AS moeda',
                'u.email AS dono_email',
                'u.contact_number AS dono_fone',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS dono"),
                DB::raw('(SELECT bl.city FROM business_locations bl WHERE bl.business_id = business.id ORDER BY bl.id LIMIT 1) AS cidade'),
                DB::raw('(SELECT bl.mobile FROM business_locations bl WHERE bl.business_id = business.id ORDER BY bl.id LIMIT 1) AS fone_negocio'),
            ])
            ->first();

        if ($b === null) {
            return null;
        }

        // Histórico completo de licenciamento, do mais recente pro mais antigo. Sem limite:
        // a página /superadmin/business/{id} mostrava todas, e ela saiu (thread Superadmin 02).
        // Pago via, transação, fim do teste e quem lançou vieram de lá.
        $historico = DB::table('subscriptions AS s')
            ->leftJoin('packages AS p', 'p.id', '=', 's.package_id')
            ->leftJoin('users AS cu', 'cu.id', '=', 's.created_id')
            ->where('s.business_id', $negocioId)
            ->whereNull('s.deleted_at')
            ->orderByDesc('s.id')
            ->get([
                's.id', 's.status', 's.start_date', 's.end_date', 's.trial_end_date',
                's.paid_via', 's.payment_transaction_id', 's.created_at', 'p.name AS pacote',
                DB::raw("TRIM(CONCAT(COALESCE(cu.first_name, ''), ' ', COALESCE(cu.last_name, ''))) AS criado_por"),
            ])
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'pacote' => $s->pacote,
                'inicio' => $s->start_date ? \Carbon::parse($s->start_date)->format('d/m/Y') : null,
                'fim' => $s->end_date ? \Carbon::parse($s->end_date)->format('d/m/Y') : null,
                'fim_teste' => $s->trial_end_date ? \Carbon::parse($s->trial_end_date)->format('d/m/Y') : null,
                'pago_via' => $s->paid_via ?: null,
                'transacao' => $s->payment_transaction_id ?: null,
                'lancada_em' => $s->created_at ? \Carbon::parse($s->created_at)->format('d/m/Y') : null,
                'lancada_por' => trim((string) ($s->criado_por ?? '')) ?: null,
                'situacao' => $this->rotuloDeAssinatura($s->status, $s->end_date),
            ])
            ->all();

        // Locais do negócio — vieram da página show (thread Superadmin 02).
        $locais = DB::table('business_locations')
            ->where('business_id', $negocioId)
            ->orderBy('id')
            ->get(['id', 'name', 'location_id', 'landmark', 'city', 'zip_code', 'state', 'country'])
            ->map(fn ($l) => [
                'id' => (int) $l->id,
                'nome' => (string) $l->name,
                'codigo' => $l->location_id ?: null,
                'referencia' => $l->landmark ?: null,
                'cidade' => $l->city ?: null,
                'cep' => $l->zip_code ?: null,
                'uf' => $l->state ?: null,
                'pais' => $l->country ?: null,
            ])
            ->all();

        $autor = ! empty($b->created_by)
            ? DB::table('users')->where('id', $b->created_by)->first(['surname', 'first_name', 'last_name'])
            : null;
        $criadoPor = $autor ? implode(' ', array_filter([$autor->surname, $autor->first_name, $autor->last_name])) : null;

        // Uso contra o teto do pacote VIGENTE. Teto 0 = ILIMITADO no UltimatePOS — confirmado
        // por [W] em 2026-08-19 — e ilimitado NÃO vira barra de progresso: vira a palavra.
        // Medido no mesmo dia: só 5 dos 75 pacotes definem limite; nos outros 70 esta seção
        // mostra o consumo real sem teto, que continua sendo informação útil.
        $pacoteVigente = DB::table('subscriptions AS s')
            ->join('packages AS p', 'p.id', '=', 's.package_id')
            ->where('s.business_id', $negocioId)
            ->where('s.status', 'approved')
            ->orderByDesc('s.id')
            ->first(['p.user_count', 'p.location_count', 'p.product_count', 'p.invoice_count']);

        $uso = [
            [
                'rotulo' => 'Usuários',
                'usado' => DB::table('users')->where('business_id', $negocioId)->count(),
                'teto' => $pacoteVigente ? (int) $pacoteVigente->user_count : null,
            ],
            [
                'rotulo' => 'Locais',
                'usado' => DB::table('business_locations')->where('business_id', $negocioId)->count(),
                'teto' => $pacoteVigente ? (int) $pacoteVigente->location_count : null,
            ],
            [
                'rotulo' => 'Produtos',
                'usado' => DB::table('products')->where('business_id', $negocioId)->count(),
                'teto' => $pacoteVigente ? (int) $pacoteVigente->product_count : null,
            ],
        ];

        $ultimaVenda = DB::table('transactions')
            ->where('business_id', $negocioId)
            ->whereIn('type', ['sell'])
            ->max('transaction_date');

        $clientes = app(ClientesDaPlataforma::class);
        $ultimoPrograma = $clientes->ultimoPrograma($negocioId);

        return [
            'id' => (int) $b->id,
            'nome' => (string) $b->name,
            'cidade' => $b->cidade,
            'ativo' => (bool) $b->is_active,
            'criado' => $b->created_at ? \Carbon::parse($b->created_at)->format('d/m/Y') : null,
            'dono' => trim((string) ($b->dono ?? '')) ?: null,
            'email' => $b->dono_email,
            'fone_dono' => $b->dono_fone,
            'fone_negocio' => $b->fone_negocio,
            'ultima_venda' => $ultimaVenda ? \Carbon::parse($ultimaVenda)->format('d/m/Y') : null,
            'uso' => $uso,
            'historico' => $historico,
            'cadastro' => [
                'moeda' => $b->moeda,
                'imposto_1' => ! empty($b->tax_number_1) ? trim($b->tax_label_1.': '.$b->tax_number_1, ': ') : null,
                'imposto_2' => ! empty($b->tax_number_2) ? trim($b->tax_label_2.': '.$b->tax_number_2, ': ') : null,
                'fuso' => $b->time_zone ?: null,
                'criado_por' => trim((string) $criadoPor) ?: null,
                'logo' => ! empty($b->logo) ? url('uploads/business_logos/'.$b->logo) : null,
            ],
            'locais' => $locais,
            'usuarios' => $this->usuariosDoNegocio($negocioId),
            'regras' => RegrasDaEmpresaController::da($negocioId),
            'sistema' => $b->is_officeimpresso ? 'office' : 'online',
            'bloqueado' => (bool) $b->officeimpresso_bloqueado,
            'sinal' => $clientes->uso((bool) $b->is_officeimpresso, $ultimoPrograma, $ultimaVenda),
            'maquinas' => $clientes->maquinas([$negocioId])[$negocioId] ?? ['total' => 0, 'versao' => null],
            'pessoas' => $clientes->pessoas($negocioId),
            // O suporte nunca entra na operadora nem nas excluídas (ADR 0305): sem o botão, em vez de um 403.
            'suporte' => ! in_array($negocioId, app(SupportAccessService::class)->excludedBusinessIds(), true),
            // "Adicionar assinatura" no rodapé do drawer (protótipo NegocioDrawer).
            'opcoes_assinatura' => $this->opcoesDeAssinatura(),
        ];
    }

    /**
     * Usuários do negócio para o drawer — a mesma lista que a página show buscava por
     * DataTables em `usersList()`: sem o próprio superadmin logado e sem agente de comissão.
     * As ações (definir senha, entrar como) seguem o `@can('user.update')` de lá.
     *
     * SUPERADMIN: leitura cross-tenant intencional (ADR 0093 §exceções) — o negócio é escolhido
     * na lista de todos os negócios.
     *
     * @return array{pode_agir: bool, lista: array<int, array<string, mixed>>}
     */
    private function usuariosDoNegocio(int $negocioId): array
    {
        $usuarios = User::where('business_id', $negocioId)
            ->where('id', '!=', auth()->id())
            ->where('is_cmmsn_agnt', 0)
            ->orderBy('id')
            ->get(['id', 'username', 'surname', 'first_name', 'last_name', 'email']);

        return [
            'pode_agir' => auth()->user()->can('user.update'),
            'lista' => $usuarios->map(fn ($u) => [
                'id' => (int) $u->id,
                'username' => $u->username ?: null,
                'nome' => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name]))) ?: null,
                'email' => $u->email,
                'papel' => $this->moduleUtil->getUserRoleName($u->id) ?: null,
            ])->all(),
        ];
    }

    /**
     * Enum do banco → PT-BR. A tela NUNCA mostra o valor cru.
     *
     * O mapa em si mora em `RotuloAssinatura` desde a SA-O4a — ver o docblock de lá para o
     * que a tabela esconde (`trial` não é status; `approved` depende da data).
     */
    private function rotuloDeAssinatura(?string $status, $fim): string
    {
        return RotuloAssinatura::de($status, $fim);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function create()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Superadmin 02, PR-2: criar é o drawer "Novo negócio" da lista (`?novo=1`).
        return redirect()->action([self::class, 'index'], ['novo' => 1]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(StoreBusinessRequest $request)
    {
        // D8.b Wave 13 — StoreBusinessRequest valida payload + authorize() força permission `superadmin`.
        // Mantém abort(403) defensivo caso FormRequest seja bypassed em testes.
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            DB::beginTransaction();

            //Create owner.
            $owner_details = $request->only(['surname', 'first_name', 'last_name', 'username', 'email', 'password']);
            // O drawer não manda tratamento, ponto de referência, site nem telefone alternativo, e o core lê
            // essas chaves direto: sem elas o cadastro inteiro falhava com "algo deu errado".
            $owner_details += ['surname' => null, 'last_name' => null];
            // O produto é em português: `env()` vem vazio com a configuração em cache e a empresa nascia em inglês.
            $owner_details['language'] = config('app.locale') === 'en' ? 'pt' : config('app.locale');
            // Demonstração: ninguém entra com este usuário. A senha é sorteada, guardada só como hash e não aparece em lugar nenhum.
            $demonstracao = $request->boolean('demonstracao');
            if ($demonstracao) {
                $owner_details = ['password' => Str::random(64), 'email' => null] + $owner_details;
            }

            $user = User::create_user($owner_details);

            $business_details = $request->only(['name', 'start_date', 'currency_id', 'tax_label_1', 'tax_number_1', 'tax_label_2', 'tax_number_2', 'time_zone', 'accounting_method', 'fy_start_month']);

            $business_location = $request->only(['name', 'country', 'state', 'city', 'zip_code', 'landmark', 'website', 'mobile', 'alternate_number']);
            $business_location += ['landmark' => null, 'website' => null, 'mobile' => null, 'alternate_number' => null];

            $documento_repetido = \Modules\Superadmin\Rules\CnpjSemEmpresa::aviso((string) $request->input('tax_number_1'));

            //Create the business
            $business_details['owner_id'] = $user->id;
            if ($demonstracao) {
                $business_details['demonstracao'] = true;
                $business_details['name'] = Str::contains(Str::lower(Str::ascii($business_details['name'])), 'demonstracao') ? $business_details['name'] : $business_details['name'].' (demonstração)';
            }
            if (! empty($business_details['start_date'])) {
                $business_details['start_date'] = $this->businessUtil->uf_date($business_details['start_date']);
            }

            //upload logo
            $logo_name = $this->businessUtil->uploadFile($request, 'business_logo', 'business_logos', 'image');
            if (! empty($logo_name)) {
                $business_details['logo'] = $logo_name;
            }

            // Sem isto vale o padrão da coluna, mês/dia/ano.
            $business_details['date_format'] = 'd/m/Y';

            //default enabled modules
            $business_details['enabled_modules'] = ['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses'];

            //created_by
            $business_details['created_by'] = $request->session()->get('user.id');

            // Com o plano escolhido aqui, a assinatura é a de baixo; sem plano, vale a automática.
            $criar = fn () => $this->businessUtil->createNewBusiness($business_details);
            $comPlano = $request->filled('package_id') && ($demonstracao || $request->filled('paid_via'));
            $business = $comPlano ? BusinessAutoSubscriptionObserver::semAssinaturaAutomatica($criar) : $criar();

            //Update user with business id
            $user->business_id = $business->id;
            $user->save();

            // Office ou online: decide a aba do cliente e o sinal de uso. Sem resposta = online, como antes.
            if ($request->input('sistema') === 'office') {
                DB::table('business')->where('id', $business->id)->update(['is_officeimpresso' => 1]);
            }

            $this->businessUtil->newBusinessDefaultResources($business->id, $user->id);
            $new_location = $this->businessUtil->addLocation($business->id, $business_location);

            //create new permission with the new location
            Permission::create(['name' => 'location.'.$new_location->id]);

            $subscription_details = $request->only(['package_id', 'paid_via', 'payment_transaction_id']);
            if ($demonstracao) {
                $subscription_details = ['package_id' => $request->input('package_id'), 'paid_via' => 'offline', 'payment_transaction_id' => null];
            }

            //Add subscription if present
            if (! empty($subscription_details['package_id']) && ! empty($subscription_details['paid_via'])) {
                $subscription = $this->_add_subscription($business->id, $subscription_details['package_id'], $subscription_details['paid_via'], $subscription_details['payment_transaction_id'] ?? null, $request->session()->get('user.id'), true);
                if ($demonstracao) { // o pacote só libera os módulos: preço zero e sem vencer
                    $subscription->update(['package_price' => 0, 'end_date' => now()->addYears(10)->toDateString()]);
                }
            }

            DB::commit();

            //Module function to be called after after business is created
            if (config('app.env') != 'demo') {
                $this->moduleUtil->getModuleData('after_business_created', ['business' => $business]);
            }

            $output = ['success' => 1,
                'msg' => trim(__('business.business_created_succesfully').' '.($documento_repetido !== null ? 'Atenção: '.$documento_repetido : '')),
            ];

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'index'])
                ->with('status', $output);
        } catch (\Exception $e) {
            DB::rollBack();
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->_log_emergency_redacted($e, 'BusinessController@store');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];

            // A senha do dono não volta para a tela nem fica guardada na sessão.
            return back()->with('status', $output)->withInput($request->except('password'));
        }
    }

    /**
     * Show the specified resource.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function show($business_id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Superadmin 02: o detalhe é o drawer da lista (`?negocio=<id>`). Tudo que a
        // página Blade mostrava — dados fiscais, locais, usuários com definir senha e entrar
        // como, pago via e transação de cada assinatura — está no `detalheDoNegocio()`.
        return redirect()->action([self::class, 'index'], ['negocio' => (int) $business_id]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $notAllowed = $this->businessUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }

            //Check if logged in busines id is same as deleted business then not allowed.
            $business_id = request()->session()->get('user.business_id');

            // Pré-condições centralizadas (negócio 1 protegido, próprio negócio, último negócio).
            // A recusa sai pelo mesmo `return` de antes, para não abrir mais um retorno no método.
            $pode = app(BusinessAuditService::class)->canDestroy((int) $id, (int) $business_id);
            if ($business_id == $id || ! $pode['can_destroy']) {
                $output = ['success' => 0, 'msg' => $business_id == $id
                    ? __('superadmin.lang.cannot_delete_current_business')
                    : $pode['reason']];

                return back()->with('status', $output);
            }

            DB::beginTransaction();

            // Decisão B5 ([W] 2026-11-18): excluir empresa NÃO apaga nada — só desativa. Num ERP
            // venda, nota e financeiro têm dever de guarda. Antes apagava transações, estoque por
            // local e o registro da empresa, e deixava o resto (produtos, contatos, usuários) órfão.
            app(\App\Services\Support\SupportAuditService::class)->recordAlteracaoAlheia(
                auth()->user(), (int) $id, \App\Services\Support\SupportAuditService::ACTION_ALTEROU_EMPRESA,
            );
            Business::where('id', $id)
                ->update(['is_active' => 0]);

            // Trilha: quem desativou qual negócio (ids e o IP). `business_id` do registro é o
            // negócio desativado, não o da sessão do superadmin.
            activity('superadmin_negocio')
                ->causedBy(auth()->user())
                ->event('negocio_desativado')
                ->withProperties(['negocio_id' => (int) $id, 'ip' => request()->ip(), 'via' => 'excluir'])
                ->tap(function ($activity) use ($id) {
                    $activity->business_id = (int) $id;
                })
                ->log('negocio_desativado');

            DB::commit();

            $output = ['success' => 1, 'msg' => __('lang_v1.success')];

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'index'])
                ->with('status', $output);
        } catch (\Exception $e) {
            DB::rollBack();
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->_log_emergency_redacted($e, 'BusinessController@destroy');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];

            return back()->with('status', $output)->withInput();
        }
    }

    /**
     * Changes the activation status of a business.
     *
     * @return Response
     */
    public function toggleActive(Request $request, $business_id, $is_active)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $notAllowed = $this->businessUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        // A rota já restringe a 0/1; a checagem fica aqui também para quem chamar o método direto.
        if (! in_array((string) $is_active, ['0', '1'], true)) {
            abort(422);
        }

        app(\App\Services\Support\SupportAuditService::class)->recordAlteracaoAlheia(
            auth()->user(), (int) $business_id, \App\Services\Support\SupportAuditService::ACTION_ALTEROU_EMPRESA,
        );
        Business::where('id', $business_id)
            ->update(['is_active' => (int) $is_active]);

        $output = ['success' => 1,
            'msg' => __('lang_v1.success'),
        ];

        return back()->with('status', $output);
    }

    /**
     * Shows user list for a particular business
     *
     * @return Response
     */
    public function usersList($business_id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $user_id = request()->session()->get('user.id');

            $users = User::where('business_id', $business_id)
                        ->where('id', '!=', $user_id)
                        ->where('is_cmmsn_agnt', 0)
                        ->select(['id', 'username',
                            DB::raw("CONCAT(COALESCE(surname, ''), ' ', COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) as full_name"), 'email', ]);

            return Datatables::of($users)
                ->addColumn(
                    'role',
                    function ($row) {
                        $role_name = $this->moduleUtil->getUserRoleName($row->id);

                        return $role_name;
                    }
                )
                ->addColumn(
                    'action',
                    '@can("user.update")
                        <a href="#" class="btn btn-xs btn-primary update_user_password" data-user_id="{{$id}}" data-user_name="{{$full_name}}"><i class="glyphicon glyphicon-edit"></i> @lang("superadmin::lang.update_password")</a>
                        &nbsp;
                        @if(!empty($username))
                        <a href="{{route("sign-in-as-user", $id)}}?save_current=true" onclick="var m = prompt(\'Motivo do acesso (aparece no histórico do cliente):\'); if (!m) { return false; } this.href = this.href.split(\'&motivo=\')[0] + \'&motivo=\' + encodeURIComponent(m);" class="btn btn-xs btn-success"><i class="fas fa-sign-in-alt"></i> @lang("lang_v1.login_as_username", ["username" => $username])</a>
                        @endif
                    @endcan'
                )
                ->filterColumn('full_name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(surname, ''), ' ', COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->removeColumn('id')
                ->rawColumns(['action'])
                ->make(true);
        }
    }

    /**
     * Updates user password from superadmin
     *
     * @return Response|array<string, int|string>
     */
    public function updatePassword(UpdateBusinessPasswordRequest $request)
    {
        // D8.b Wave 13 — UpdateBusinessPasswordRequest valida user_id + min:8 + authorize().
        // Mantém abort(403) defensivo caso FormRequest seja bypassed em testes.
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $notAllowed = $this->businessUtil->notAllowedInDemo();
            if (! empty($notAllowed)) {
                return $notAllowed;
            }

            $user = User::findOrFail($request->input('user_id'));
            if ((int) $user->business_id !== (int) auth()->user()->business_id && app(\App\Services\Acesso\LiberacaoDoSuporte::class)->fechada((int) $user->business_id)) {
                return ['success' => 0, 'msg' => 'Esta empresa autoriza cada entrada do suporte. Peça ao administrador dela que libere em Segurança, na aba Suporte.'];
            }
            if ($motivo = app(\App\Services\Acesso\TrocaDeSenha::class)->recusaPara($user, $request->input('password'))) {
                return ['success' => 0, 'msg' => $motivo];
            }
            // PR C1: troca de senha de usuário de outra empresa fica no painel de acessos (antes do save).
            app(\App\Services\Support\SupportAuditService::class)->recordAlteracaoAlheia(
                auth()->user(), (int) $user->business_id, \App\Services\Support\SupportAuditService::ACTION_TROCOU_SENHA, (int) $user->id,
            );
            $user->password = Hash::make($request->input('password'));
            $user->save();
            app(\App\Services\Acesso\TrocaDeSenha::class)->depois($user);

            //Send password update notification
            if ($this->moduleUtil->IsMailConfigured()) {
                $user->notify(new PasswordUpdateNotification());
            }

            $output = ['success' => 1,
                'msg' => __('superadmin::lang.password_updated_successfully'),
            ];
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->_log_emergency_redacted($e, 'BusinessController@updatePassword');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }
}

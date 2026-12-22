<?php

namespace Modules\Officeimpresso\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Http\Controllers\Controller;
use App\Services\FeatureFlagService;
use Modules\Officeimpresso\Entities\Licenca_Computador;
use Modules\Officeimpresso\Entities\LicencaLog;
use App\Support\Privacy\PiiRedactor;
use Modules\Officeimpresso\Http\Requests\StoreLicencaRequest;
use Modules\Officeimpresso\Http\Requests\RevokeLicencaRequest;
use Modules\Officeimpresso\Services\AcessoOperador;
use Modules\Officeimpresso\Services\LicencasContratadas;
use Modules\Officeimpresso\Services\SituacaoPagamento;
use Modules\Officeimpresso\Services\LicencaService;
use App\Business;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Entities\Package;

/**
 * Wave 16 governance D4 Architecture: Controller magro, regras de negocio
 * delegadas a LicencaService (Service injetado via DI no constructor).
 */
class LicencaComputadorController extends Controller
{
    /** Tela React da ficha (`computadores` e `viewLicencas`, RUNBOOK-empresa). Ligada para todas no cutover [W] 2026-10-13; `?legacy=1` abre a Blade. */
    private const FLAG_EMPRESA = 'useV2OfficeimpressoEmpresa';

    public function __construct(private LicencaService $licencaService)
    {
    }

    /**
     * Autoriza a LEITURA da gestão de licenças (empresas licenciadas, máquinas,
     * pacote). Aceita o `superadmin` (acesso histórico) OU a permissão delegável
     * `officeimpresso.access`, que pode ser concedida ao suporte com login
     * próprio SEM abrir o Financeiro (gated por `superadmin`).
     *
     * Antes desta guarda o grupo de rotas /officeimpresso/* pedia só `auth` —
     * o menu escondia os links (DataController::modifyAdminMenu) mas a URL
     * direta era acessível a QUALQUER usuário autenticado, de qualquer
     * business. Esconder link não é autorização.
     */
    private function authorizeAccess(): void
    {
        // Só vale para usuário da empresa operadora (AcessoOperador): viewLicencas($id),
        // businessall e show($id) leem licença de QUALQUER empresa.
        abort_unless(
            AcessoOperador::pode(auth()->user(), 'officeimpresso.access'),
            403,
            'Unauthorized action.'
        );
    }

    /**
     * Autoriza ESCRITA em máquina individual (liberar/bloquear, criar, editar).
     * É a tarefa de assistência do dia a dia — delegável ao suporte via
     * `officeimpresso.licencas.gerenciar`.
     *
     * A permissão só vale para usuário da empresa OPERADORA (`AcessoOperador`): esta
     * guarda não confere o negócio do equipamento, então papel de empresa cliente com
     * a permissão seria escrita cross-tenant (ADR 0093).
     *
     * Ações que atingem a EMPRESA inteira (businessupdate, businessbloqueado) e
     * a exclusão têm guardas próprias — ter `gerenciar` NÃO as concede.
     */
    private function authorizeGerenciar(): void
    {
        abort_unless(
            AcessoOperador::pode(auth()->user(), 'officeimpresso.licencas.gerenciar'),
            403,
            'Unauthorized action.'
        );
    }

    /**
     * Autoriza escopo EMPRESA INTEIRA — versão obrigatória de todos os desktops
     * do cliente (businessupdate) e bloqueio/liberação do cliente inteiro
     * (businessbloqueado).
     *
     * Delegável via `officeimpresso.empresa.gerenciar` (decisão [W] 2026-07-30:
     * "pode liberar" — o suporte assume a gestão de licenças ponta a ponta, sem
     * o superadmin como gargalo). Ambas as ações são REVERSÍVEIS: bloquear e
     * liberar são o mesmo toggle, e a versão obrigatória se reescreve.
     *
     * Separada de authorizeExcluir() de propósito — bloquear o cliente é
     * reversível, apagar o registro não é. Mesma lógica que já separa `access`
     * (ver) de `licencas.gerenciar` (mexer).
     */
    private function authorizeEmpresa(): void
    {
        abort_unless(
            AcessoOperador::pode(auth()->user(), 'officeimpresso.empresa.gerenciar'),
            403,
            'Unauthorized action.'
        );
    }

    /**
     * Autoriza EXCLUSÃO de licença — destrutivo e irreversível (o registro sai
     * do banco; o histórico de acesso em licenca_log fica órfão).
     *
     * Delegável via `officeimpresso.licencas.excluir`, permissão própria e
     * separada: quem pode bloquear uma máquina não deveria apagá-la por tabela.
     */
    private function authorizeExcluir(): void
    {
        abort_unless(
            AcessoOperador::pode(auth()->user(), 'officeimpresso.licencas.excluir'),
            403,
            'Unauthorized action.'
        );
    }

    /**
     * Lista de licenças (máquinas): a tela Inertia `Officeimpresso/Licencas/Index`.
     *
     * Cutover (RUNBOOK-licencas §F5 item 11, [W] 2026-10-06): a flag `useV2OfficeimpressoLicencas`
     * e o Blade `licenca_computador/index` saíram. A tela estava ligada para todos desde o #8394
     * (01/10); a decisão foi não esperar o canário porque só o time interno usa a tela.
     */
    public function index()
    {
        $this->authorizeAccess();

        $business_id = (int) request()->session()->get('user.business_id');

        $todas = $this->podeVerTodasEmpresas();

        return Inertia::render('Officeimpresso/Licencas/Index', [
            'permissions' => [
                'pode_ver_todas_empresas' => $todas,
                'pode_gerenciar' => AcessoOperador::pode(auth()->user(), 'officeimpresso.licencas.gerenciar'),
            ],
            'licencas'    => Inertia::defer(fn () => $this->buildLicencasPayload($business_id, $todas)),
            // Drawer (PR-b): só vem quando o drawer pede (`only: ['detalhe']`, `?licenca=`).
            'detalhe'     => Inertia::optional(fn () => $this->buildDetalhe((int) request()->query('licenca'), $business_id, $todas)),
        ]);
    }

    /**
     * Quem vê máquina de todos os negócios nesta tela: só `superadmin`. Quem tem
     * `officeimpresso.access` sem superadmin segue vendo só o negócio da sessão — é a regra
     * do `index()` desde sempre e esta tela não a amplia (thread 06, 2026-10-01).
     */
    private function podeVerTodasEmpresas(): bool
    {
        return (bool) auth()->user()->can('superadmin');
    }

    /**
     * DTO explícito de cada máquina — nunca o model: `Licenca_Computador` não tem `$hidden`
     * e o banco ainda guarda `senha`/`contra_senha`/`serial`. Só as colunas abaixo saem.
     *
     * `hd_compartilhado` = quantos OUTROS negócios têm o mesmo HD (L4: a API atualiza todas
     * as linhas do HD e recusa se qualquer uma estiver bloqueada). Contado sobre as linhas já
     * escopadas — quem não vê os outros negócios não fica sabendo deles (Tier 0).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildLicencasPayload(int $business_id, bool $todas): array
    {
        $linhas = DB::table('licenca_computador as lc')
            ->leftJoin('business as b', 'b.id', '=', 'lc.business_id')
            // SUPERADMIN: sem filtro de negócio só quando $todas (superadmin) — senão, a sessão.
            ->when(! $todas, fn ($q) => $q->where('lc.business_id', $business_id))
            ->orderByDesc('lc.id')
            ->get([
                'lc.id', 'lc.business_id', 'b.name as empresa', 'b.versao_obrigatoria',
                'lc.hostname', 'lc.user_win', 'lc.hd', 'lc.versao_exe', 'lc.versao_banco',
                'lc.dt_ultimo_acesso', 'lc.dt_validade', 'lc.bloqueado', 'lc.motivo',
            ]);

        $bizPorHd = $linhas->filter(fn ($l) => filled($l->hd))
            ->groupBy('hd')
            ->map(fn ($g) => $g->pluck('business_id')->unique()->count());

        $agora = now();

        return $linhas->map(function ($l) use ($bizPorHd, $agora) {
            $acesso = $l->dt_ultimo_acesso ? Carbon::parse($l->dt_ultimo_acesso) : null;
            // Vocabulário do protótipo (`StatusBadge kind="frescor"`): <24 h · <7 d · <30 d · resto/nunca.
            $frescor = match (true) {
                $acesso === null => 'distante',
                $acesso->gt($agora->copy()->subDay()) => 'recente',
                $acesso->gt($agora->copy()->subDays(7)) => 'fresc',
                $acesso->gt($agora->copy()->subDays(30)) => 'frio',
                default => 'distante',
            };

            return [
                'id'                 => (int) $l->id,
                'business_id'        => (int) $l->business_id,
                'empresa'            => $l->empresa,
                'hostname'           => $l->hostname,
                'user_win'           => $l->user_win,
                'hd'                 => $l->hd,
                'versao_exe'         => $l->versao_exe,
                'versao_banco'       => $l->versao_banco,
                'versao_obrigatoria' => $l->versao_obrigatoria,
                'dt_ultimo_acesso'   => $acesso?->toIso8601String(),
                'frescor'            => $frescor,
                'dt_validade'        => $l->dt_validade ? Carbon::parse($l->dt_validade)->toDateString() : null,
                'bloqueado'          => (bool) $l->bloqueado,
                'motivo'             => $l->motivo,
                'hd_compartilhado'   => filled($l->hd) ? max(0, ($bizPorHd[$l->hd] ?? 1) - 1) : 0,
            ];
        })->values()->all();
    }

    /**
     * Ficha do equipamento + histórico (drawer PT-02, thread 06 PR-b). Mesma regra de visão da
     * lista: fora do escopo devolve null. Ficha é DTO explícito — `senha`, `contra_senha`,
     * `serial`, `token`, `usuario` e `conexao` nunca saem. `motivo` aqui é a mensagem que o
     * desktop recebe ao ser recusado (a API devolve `N;<motivo>`); o motivo do operador fica no
     * histórico, em `licenca_log` (source `admin_action`).
     *
     * @return array<string, mixed>|null
     */
    private function buildDetalhe(int $id, int $business_id, bool $todas): ?array
    {
        $m = DB::table('licenca_computador as lc')
            ->leftJoin('business as b', 'b.id', '=', 'lc.business_id')
            // SUPERADMIN: sem filtro de negócio só quando $todas (superadmin) — senão, a sessão.
            ->when(! $todas, fn ($q) => $q->where('lc.business_id', $business_id))
            ->where('lc.id', $id)
            ->first([
                'lc.id', 'lc.business_id', 'b.name as empresa', 'b.versao_obrigatoria',
                'lc.hostname', 'lc.user_win', 'lc.hd', 'lc.sistema_operacional', 'lc.ip_interno',
                'lc.processador', 'lc.memoria', 'lc.pasta_instalacao', 'lc.versao_exe', 'lc.versao_banco',
                'lc.created_at', 'lc.dt_ultimo_acesso', 'lc.dt_ultima_assistencia', 'lc.dt_validade',
                'lc.bloqueado', 'lc.motivo',
            ]);
        if (! $m) {
            return null;
        }
        $m->id = (int) $m->id;
        $m->business_id = (int) $m->business_id;
        $m->bloqueado = (bool) $m->bloqueado;

        $historico = LicencaLog::query()
            ->leftJoin('users as u', 'u.id', '=', 'licenca_log.user_id')
            ->where('licenca_log.licenca_id', $m->id)
            ->where(fn ($q) => $q->where('licenca_log.business_id', $m->business_id)->orWhereNull('licenca_log.business_id'))
            ->orderByDesc('licenca_log.created_at')
            ->limit(50)
            ->get([
                'licenca_log.id', 'licenca_log.created_at', 'licenca_log.event', 'licenca_log.source',
                'licenca_log.ip', 'licenca_log.endpoint', 'licenca_log.http_status', 'licenca_log.error_code',
                'licenca_log.metadata', 'u.first_name', 'u.surname',
            ])
            ->map(function ($g) {
                $admin = $g->source === 'admin_action';

                return [
                    'id'          => (int) $g->id,
                    'quando'      => $g->created_at?->toIso8601String(),
                    'evento'      => $g->event,
                    'origem'      => $g->source,
                    'ip'          => $g->ip,
                    'rota'        => $g->endpoint,
                    'http_status' => $g->http_status,
                    'erro'        => $g->error_code,
                    'motivo'      => $admin ? ($g->metadata['motivo'] ?? null) : null,
                    'autor'       => $admin ? (trim(($g->first_name ?? '') . ' ' . ($g->surname ?? '')) ?: null) : null,
                ];
            })->values()->all();

        return ['ficha' => (array) $m, 'historico' => $historico];
    }

    /**
     * View "computadores" — pagina principal do cliente.
     */
    public function computadores()
    {
        $this->authorizeAccess();

        $business_id = request()->session()->get('user.business_id');

        if ($this->fichaReact((int) $business_id)) {
            return $this->renderFicha((int) $business_id);
        }

        $active = Subscription::active_subscription($business_id);
        $package = $active ? Package::find($active->package_id) : null;

        $licencas = $this->licencaService->listarPorEmpresa($business_id);
        $empresa = Business::where('id', $business_id)->first();

        return view('officeimpresso::licenca_computador.computadores', compact('licencas', 'empresa', 'active', 'package'));
    }

    /**
     * View superadmin: lista licencas de uma empresa qualquer.
     */
    public function viewLicencas($id)
    {
        $this->authorizeAccess();

        // Empresa fora do suporte (config `support_excluded_business_ids`, pedido [W] 2026-12-21):
        // a ficha mostra pacote e assinatura, então só o superadmin a abre. A operadora segue
        // abrindo pela URL — a exclusão aqui é só a lista extra, não a operadora.
        $acesso = app(\App\Services\Support\SupportAccessService::class);
        abort_if(
            (int) $id !== $acesso->operatorBusinessId()
                && in_array((int) $id, $acesso->excludedBusinessIds(), true)
                && ! auth()->user()->can('superadmin'),
            404
        );

        // Decisão D1 [W] 2026-10-12 (empresa-parity): a ficha de QUALQUER empresa é visível a quem
        // passa no authorizeAccess(), que já exige usuário da empresa operadora (AcessoOperador).
        // É o trabalho do suporte da WR2 — o id da URL não é filtrado pela sessão de propósito.
        if ($this->fichaReact((int) request()->session()->get('user.business_id'))) {
            abort_unless(DB::table('business')->where('id', (int) $id)->exists(), 404);

            return $this->renderFicha((int) $id);
        }

        $active = Subscription::active_subscription($id);
        $package = $active ? Package::find($active->package_id) : null;

        $licencas = $this->licencaService->listarPorEmpresa($id);
        $empresa = Business::where('id', $id)->first();

        return view('officeimpresso::licenca_computador.computadores', compact('licencas', 'empresa', 'active', 'package'));
    }

    /**
     * View superadmin: todas empresas com officeimpresso ativo — a tela Inertia
     * `Officeimpresso/Empresas/Index`.
     *
     * Cutover (RUNBOOK-empresas §F5, [W] 2026-10-27): a flag `useV2OfficeimpressoEmpresas` e o Blade
     * `licenca_computador/businessall` saíram. A tela estava ligada para todas desde 2026-10-13.
     */
    public function businessall()
    {
        $this->authorizeAccess();

        return Inertia::render('Officeimpresso/Empresas/Index', [
            'empresas' => Inertia::defer(fn () => $this->buildEmpresasPayload()),
            'kpis'     => Inertia::defer(fn () => $this->buildEmpresasKpis()),
        ]);
    }

    /**
     * Flag ligada e sem `?legacy=1`. O `legacy=1` é a rota de fuga para a Blade até o cutover — o
     * link "Abrir na tela antiga" da Page usa este parâmetro. As ações da ficha já estão na React.
     */
    private function fichaReact(int $businessIdSessao): bool
    {
        return ! request()->boolean('legacy')
            && app(FeatureFlagService::class)->isOn(self::FLAG_EMPRESA, ['business_id' => $businessIdSessao]);
    }

    /**
     * Ficha da empresa em React (`Officeimpresso/Empresa/Show`), com as ações da Blade: editar a
     * configuração, bloquear a empresa e bloquear máquina (este pelo mesmo `toggle-block` da lista).
     * `permissions` é eager e só esconde botão — quem autoriza é o authorizeEmpresa()/Gerenciar().
     */
    private function renderFicha(int $empresaId)
    {
        $user = auth()->user();

        return Inertia::render('Officeimpresso/Empresa/Show', [
            'empresa'      => $this->buildFichaEmpresa($empresaId),
            'permissions'  => [
                'empresa'   => AcessoOperador::pode($user, 'officeimpresso.empresa.gerenciar'),
                'gerenciar' => AcessoOperador::pode($user, 'officeimpresso.licencas.gerenciar'),
            ],
            'computadores' => Inertia::defer(fn () => $this->buildFichaComputadores($empresaId)),
            'assinatura'   => Inertia::defer(fn () => $this->buildFichaAssinatura($empresaId)),
            // Só a palavra (em_dia | em_atraso | sem_vinculo): nada de valor sai da empresa das
            // mensalidades (SituacaoPagamento, decisão [W] 2026-12-21).
            'mensalidade'  => Inertia::defer(fn () => ['situacao' => app(SituacaoPagamento::class)->paraEmpresa($empresaId)]),
        ]);
    }

    /**
     * Ficha em DTO — nunca o model `Business`, que carrega o cadastro inteiro do ERP.
     * O último acesso é o da máquina mais recente: `business.dt_ultimo_acesso` não tem escritor
     * (mesma decisão da lista, empresas-parity D1).
     *
     * @return array<string, mixed>
     */
    private function buildFichaEmpresa(int $empresaId): array
    {
        $b = DB::table('business')->where('id', $empresaId)->first([
            'id', 'name', 'razao_social', 'rua', 'telefone', 'versao_obrigatoria',
            'versao_disponivel', 'caminho_banco_servidor', 'officeimpresso_bloqueado',
        ]);
        $acesso = DB::table('licenca_computador')->where('business_id', $empresaId)->max('dt_ultimo_acesso');

        return [
            'id'                     => (int) $b->id,
            'name'                   => $b->name,
            'razao_social'           => $b->razao_social,
            'rua'                    => $b->rua,
            'telefone'               => $b->telefone,
            'versao_obrigatoria'     => $b->versao_obrigatoria,
            'versao_disponivel'      => $b->versao_disponivel,
            'caminho_banco_servidor' => $b->caminho_banco_servidor,
            'ultimo_acesso'          => $acesso && ! str_starts_with((string) $acesso, '0000') ? Carbon::parse($acesso)->toIso8601String() : null,
            'bloqueado'              => (bool) $b->officeimpresso_bloqueado,
            'pacote_url'             => action('\Modules\Superadmin\Http\Controllers\SubscriptionController@index', [$empresaId]),
        ];
    }

    /**
     * Máquinas da empresa em DTO explícito: `Licenca_Computador` não tem `$hidden` e guarda
     * `senha`, `contra_senha`, `serial` e `token` (empresa-parity item 45). Ordem do Blade: a do banco.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildFichaComputadores(int $empresaId): array
    {
        return DB::table('licenca_computador')
            ->where('business_id', $empresaId)
            ->orderBy('id')
            ->get(['id', 'dt_cadastro', 'user_win', 'pasta_instalacao', 'versao_exe', 'ip_interno', 'caminho_banco', 'dt_ultimo_acesso', 'bloqueado'])
            ->map(fn ($l) => [
                'id'               => (int) $l->id,
                'dt_cadastro'      => $l->dt_cadastro,
                'user_win'         => $l->user_win,
                'pasta_instalacao' => $l->pasta_instalacao,
                'versao_exe'       => $l->versao_exe,
                'ip_interno'       => $l->ip_interno,
                'caminho_banco'    => $l->caminho_banco,
                'dt_ultimo_acesso' => $l->dt_ultimo_acesso,
                'bloqueado'        => (bool) $l->bloqueado,
            ])
            ->values()
            ->all();
    }

    /**
     * Pacote e assinatura — os blocos que o Blade só mostra se existirem (empresa-parity 11-14).
     * O vencimento passa pela mesma conta do `@format_date` (formato da sessão). Os dias restantes
     * repetem a conta do Blade, `Carbon::today()->diffInDays($end)`: no Carbon 3 ela tem SINAL
     * (vencida há 10 dias dá -10). O empresa-parity item 14 dizia "valor absoluto" — era a semântica
     * do Carbon 2; porta-se o que a Blade mostra hoje.
     *
     * `em_uso` e `bloqueadas` contam as máquinas da empresa para o cartão de licenças: em uso é a
     * máquina liberada (a que abre o desktop); bloqueada inclui a nova que espera aprovação.
     * `licencas_contratadas` vem da assinatura do RecurringBilling (LicencasContratadas, decisão
     * [W] 2026-12-21), não mais do pacote do superadmin; `assinatura_rb` diz se ela existe. A API
     * não aplica o número — o cartão só mostra a conta.
     *
     * @return array{licencas_contratadas: int|null, assinatura_rb: bool, fim: string|null, dias_restantes: int|null, em_uso: int, bloqueadas: int}
     */
    private function buildFichaAssinatura(int $empresaId): array
    {
        $contagem = DB::table('licenca_computador')
            ->where('business_id', $empresaId)
            ->selectRaw('COALESCE(SUM(CASE WHEN bloqueado = 1 THEN 0 ELSE 1 END), 0) as em_uso,'
                .' COALESCE(SUM(CASE WHEN bloqueado = 1 THEN 1 ELSE 0 END), 0) as bloqueadas')
            ->first();

        // O docblock legado de active_subscription() devolve um tipo inexistente; o real é first().
        /** @var Subscription|null $active */
        $active = Subscription::active_subscription($empresaId);
        $licencas = app(LicencasContratadas::class)->paraEmpresa($empresaId);

        return [
            'licencas_contratadas' => $licencas['contratadas'],
            'assinatura_rb'   => $licencas['assinatura'],
            'fim'             => $active ? \Carbon::createFromTimestamp(strtotime($active->end_date))
                ->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y'))) : null,
            'dias_restantes'  => $active ? (int) round(\Carbon::today()->diffInDays($active->end_date)) : null,
            'em_uso'          => (int) $contagem->em_uso,
            'bloqueadas'      => (int) $contagem->bloqueadas,
        ];
    }

    /**
     * Lista de empresas licenciadas em DTO — nunca o model `Business`, que carrega o cadastro
     * inteiro do ERP e iria serializado no `data-page` do HTML (empresas-parity item 28).
     *
     * Global por design (empresas-parity item 27): é a lista de clientes da operadora, e o
     * `authorizeAccess()` só deixa entrar usuário da empresa operadora (`AcessoOperador`).
     *
     * Colunas (decisão [W] 2026-10-12, D1 do empresas-parity): `versao_obrigatoria` e o último
     * acesso entram; máquinas e banco ficam para a ficha. O último acesso é o MAIOR
     * `licenca_computador.dt_ultimo_acesso` da empresa: `business.dt_ultimo_acesso` não tem
     * escritor (a API grava na máquina — Connector `LicencaComputadorController` e
     * `OImpressoRegistroController`), então lê-lo daria sempre vazio.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildEmpresasPayload(): array
    {
        $acesso = DB::table('licenca_computador')
            ->select('business_id', DB::raw('MAX(dt_ultimo_acesso) as ultimo_acesso'))
            ->groupBy('business_id');

        $linhas = DB::table('business as b')
            // SUPERADMIN: lista global por design — a guarda é o authorizeAccess() (operadora).
            ->leftJoinSub($acesso, 'a', 'a.business_id', '=', 'b.id')
            ->where('b.is_officeimpresso', true)
            ->orderByDesc('b.id')
            ->get([
                'b.id', 'b.name', 'b.razao_social', 'b.cnpj', 'b.versao_disponivel',
                'b.versao_obrigatoria', 'b.officeimpresso_bloqueado', 'a.ultimo_acesso',
            ])
            ->map(fn ($b) => [
                'id'                 => (int) $b->id,
                'name'               => $b->name,
                'razao_social'       => $b->razao_social,
                'cnpj'               => $b->cnpj,
                'versao_disponivel'  => $b->versao_disponivel,
                'versao_obrigatoria' => $b->versao_obrigatoria,
                // Data zero do MySQL (`0000-00-00 …`) é "sem acesso": o Carbon a leria como -0001-11-30.
                'ultimo_acesso'      => $b->ultimo_acesso && ! str_starts_with((string) $b->ultimo_acesso, '0000')
                    ? Carbon::parse($b->ultimo_acesso)->toIso8601String() : null,
                'bloqueado'          => (bool) $b->officeimpresso_bloqueado,
            ])
            ->values()
            ->all();

        // Uma consulta para a lista inteira; só a palavra entra no payload (SituacaoPagamento).
        $situacao = app(SituacaoPagamento::class)->paraEmpresas(array_column($linhas, 'id'));

        return array_map(fn ($l) => $l + ['mensalidade' => $situacao[$l['id']]], $linhas);
    }

    /**
     * KPIs da lista — antes calculados no Blade com `collect()` (empresas-parity D5).
     *
     * @return array{total: int, ativas: int, bloqueadas: int}
     */
    private function buildEmpresasKpis(): array
    {
        $linha = DB::table('business')
            ->where('is_officeimpresso', true)
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN officeimpresso_bloqueado = 1 THEN 1 ELSE 0 END), 0) as bloqueadas')
            ->first();

        $total = (int) $linha->total;
        $bloqueadas = (int) $linha->bloqueadas;

        return ['total' => $total, 'ativas' => $total - $bloqueadas, 'bloqueadas' => $bloqueadas];
    }

    /**
     * Form criar.
     */
    public function create()
    {
        $this->authorizeGerenciar();

        return view('officeimpresso::licenca_computador.create');
    }

    /**
     * Form editar (scopado a business_id da sessao).
     */
    public function edit($id)
    {
        $this->authorizeGerenciar();

        $business_id = request()->session()->get('user.business_id');
        $licenca = $this->licencaService->buscarParaEdit((int) $id, (int) $business_id);

        return view('officeimpresso::licenca_computador.create', compact('licenca'));
    }

    public function store(StoreLicencaRequest $request)
    {
        $this->authorizeGerenciar();

        $computador = $this->licencaService->criar($request->validated());

        return response()->json($computador, 201);
    }

    /**
     * Colunas que o `show` devolve. Lista de PERMISSÃO, não de exclusão: coluna nova na
     * tabela não sai até alguém a pôr aqui. Ficam de fora `senha`, `contra_senha`, `serial`,
     * `token`, `usuario`, `conexao`, `caminho_banco` e `exe_caminho_banco` — credencial e
     * endereço do banco do cliente, que o suporte com `officeimpresso.access` não precisa ver.
     */
    private const CAMPOS_SHOW = [
        'id', 'business_id', 'hostname', 'user_win', 'hd', 'sistema_operacional', 'ip_interno',
        'processador', 'memoria', 'pasta_instalacao', 'versao_exe', 'versao_banco',
        'dt_cadastro', 'dt_ultimo_acesso', 'dt_ultima_assistencia', 'dt_validade',
        'bloqueado', 'motivo', 'created_at', 'updated_at',
    ];

    /**
     * Uma máquina em JSON, em DTO explícito como as outras telas do controller.
     * Antes (até 2026-11) devolvia o model cru — `Licenca_Computador` não tem `$hidden` —
     * e a credencial do desktop saía para quem só tinha leitura.
     *
     * Sem filtro de empresa de propósito: `authorizeAccess()` só deixa passar usuário da
     * empresa operadora (AcessoOperador), que vê todas por desenho.
     */
    public function show($id)
    {
        $this->authorizeAccess();

        $computador = DB::table('licenca_computador')->where('id', (int) $id)->first(self::CAMPOS_SHOW);
        if (! $computador) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }
        $computador->id = (int) $computador->id;
        $computador->business_id = (int) $computador->business_id;
        $computador->bloqueado = (bool) $computador->bloqueado;

        return response()->json($computador, 200);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeGerenciar();

        $validated = $request->validate([
            'licenca_id' => 'required|exists:licenca,id',
            'hd' => 'required|unique:licenca_computador,hd,' . $id,
            'processador' => 'required',
            'memoria' => 'required',
            'versao_exe' => 'required',
            'bloqueado' => 'boolean',
        ]);

        $computador = $this->licencaService->atualizar((int) $id, $validated);
        if (! $computador) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }
        return response()->json($computador, 200);
    }

    public function destroy($id)
    {
        $this->authorizeExcluir();

        $ok = $this->licencaService->remover((int) $id);
        if (! $ok) {
            return response()->json(['error' => 'Computador não encontrado'], 404);
        }
        return response()->json(['message' => 'Computador deletado com sucesso'], 200);
    }

    public function toggleBlock(RevokeLicencaRequest $request, $id)
    {
        $this->authorizeGerenciar();

        // Drawer da lista (thread 06 PR-b) manda a INTENÇÃO (`bloquear`) com motivo obrigatório.
        // Sem `bloquear` (Blade, tela de Logs) segue o toggle de sempre — nada muda para eles.
        if ($request->has('bloquear')) {
            return $this->bloquearComMotivo($request, (int) $id);
        }

        try {
            $this->licencaService->alternarBloqueio((int) $id);
            return redirect()->back()->with('status', 'Status de bloqueio alterado com sucesso.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Erro ao alterar o status de bloqueio.');
        }
    }

    /**
     * Bloqueia/libera com motivo. Mesmo alvo e mesma ação do toggle (`alternarBloqueio`) — a regra
     * do que o desktop recebe não muda: `licenca_computador.motivo` (a mensagem `N;<motivo>`) NÃO é
     * reescrito. O motivo do operador vai para `licenca_log` (source `admin_action`) com o
     * `business_id` do EQUIPAMENTO, não o da sessão — o superadmin age em outro negócio, e é o
     * negócio do equipamento que precisa encontrar o registro (o `Util::activityLog` usaria a sessão).
     */
    private function bloquearComMotivo(Request $request, int $id)
    {
        $dados = $request->validate([
            'bloquear' => ['required', 'boolean'],
            'motivo'   => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'motivo.required' => 'Informe o motivo — ele fica no histórico da máquina.',
            'motivo.min'      => 'Motivo precisa ter pelo menos 5 caracteres.',
            'motivo.max'      => 'Motivo não pode passar de 500 caracteres.',
        ]);
        $bloquear = (bool) $dados['bloquear'];
        $licenca = Licenca_Computador::findOrFail($id);

        // Intenção já cumprida (duplo clique, outra aba): não inverte de volta.
        if ((bool) $licenca->bloqueado === $bloquear) {
            throw ValidationException::withMessages([
                'bloquear' => $bloquear ? 'Esta máquina já está bloqueada.' : 'Esta máquina já está liberada.',
            ]);
        }

        // Texto livre que fica no log para sempre: CPF/CNPJ/e-mail/telefone saem redigidos.
        $motivo = app(PiiRedactor::class)->redact(trim($dados['motivo']));

        DB::transaction(function () use ($licenca, $bloquear, $motivo, $request) {
            $this->licencaService->alternarBloqueio((int) $licenca->id);
            LicencaLog::create([
                'licenca_id'  => $licenca->id,
                'business_id' => $licenca->business_id,
                'user_id'     => auth()->id(),
                'event'       => $bloquear ? 'maquina_bloqueada' : 'maquina_liberada',
                'ip'          => $request->ip(),
                'endpoint'    => 'licenca_computador/' . $licenca->id . '/toggle-block',
                'http_method' => 'POST',
                'metadata'    => ['motivo' => $motivo],
                'source'      => 'admin_action',
                'created_at'  => now(),
            ]);
        });

        return redirect()->back()->with('status', $bloquear ? 'Máquina bloqueada.' : 'Máquina liberada.');
    }

    public function businessupdate(Request $request, $id)
    {
        $this->authorizeEmpresa();

        // Fora do try: dentro dele a ValidationException virava o flash genérico de erro e o
        // formulário nunca sabia qual campo falhou. E valida `caminho_banco_servidor`, o campo que
        // o formulário manda e o service salva — a regra antiga olhava `caminho_banco`, que ninguém
        // envia (empresa-parity D3).
        $request->validate([
            'caminho_banco_servidor' => 'nullable|string|max:255',
            'versao_obrigatoria' => 'nullable|string|max:50',
            'versao_disponivel' => 'nullable|string|max:50',
        ]);

        try {
            $this->licencaService->atualizarEmpresa((int) $id, $request->only([
                'caminho_banco_servidor', 'versao_obrigatoria', 'versao_disponivel',
                'officeimpresso_numerodemaquinas',
            ]));

            return redirect()->back()->with('status', 'Dados da empresa atualizados com sucesso!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Erro ao alterar os dados da empresa.');
        }
    }

    public function businessbloqueado(Request $request, $id)
    {
        $this->authorizeEmpresa();

        // A ficha React manda a INTENÇÃO (`bloquear`): um duplo clique ou outra aba não desfaz o
        // bloqueio. Sem `bloquear` (Blade) segue o toggle de sempre.
        if ($request->has('bloquear')) {
            $bloquear = (bool) $request->validate(['bloquear' => ['required', 'boolean']])['bloquear'];
            $empresa = DB::table('business')->where('id', (int) $id)->first(['officeimpresso_bloqueado']);
            abort_if($empresa === null, 404);
            if ((bool) $empresa->officeimpresso_bloqueado === $bloquear) {
                throw ValidationException::withMessages([
                    'bloquear' => $bloquear ? 'Esta empresa já está bloqueada.' : 'Esta empresa já está liberada.',
                ]);
            }
        }

        try {
            $this->licencaService->alternarBloqueioEmpresa((int) $id);
            return redirect()->back()->with('status', 'Status de bloqueio alterado com sucesso!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Erro ao alterar o status de bloqueio.');
        }
    }
}

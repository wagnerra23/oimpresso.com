<?php

namespace App\Http\Middleware;

use App\Services\ShellMenuBuilder;
use App\Support\Shell\PropUmaVez;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Blade view carregado como root de respostas Inertia.
     */
    protected $rootView = 'layouts.inertia';

    /**
     * Versão de assets — usada pelo Inertia para invalidar cache do cliente
     * quando o bundle muda.
     *
     * IMPORTANTE: o default do Inertia lê `public/mix-manifest.json` (legado
     * do UltimatePOS com Laravel Mix). Esse arquivo muda quando rodamos `npm
     * run production` do core, mesmo sem mexer no bundle Inertia — causando
     * version mismatch em toda navegação → 409 + full page reload.
     *
     * Solução: usar APENAS o manifest do nosso build Inertia
     * (`public/build-inertia/manifest.json`). Assim, a versão só muda quando
     * o bundle Inertia muda de fato.
     */
    public function version(Request $request): ?string
    {
        $inertiaManifest = public_path('build-inertia/manifest.json');
        if (file_exists($inertiaManifest)) {
            return md5_file($inertiaManifest);
        }
        return parent::version($request);
    }

    /**
     * Mesma resposta de sempre; na moldura ao lado acrescenta só os cabeçalhos de emoldurar.
     */
    public function handle(Request $request, \Closure $next)
    {
        $resposta = \App\Support\Shell\MolduraAoLado::cabecalhos($request, parent::handle($request, $next));
        // Tela adiantada pelo menu (UC-SHELL-40): ninguém a viu ainda, então o aviso de "salvo" ou de erro fica para o próximo pedido.
        if (self::adiantada($request) && $request->hasSession()) {
            $request->session()->reflash();
        }

        return $resposta;
    }

    /** O navegador pediu a tela antes do clique, porque o mouse parou no item do menu. */
    private static function adiantada(Request $request): bool
    {
        return (bool) $request->header('X-Inertia') && $request->prefetch();
    }

    /**
     * Props compartilhadas em toda resposta Inertia.
     *
     * Regras críticas UltimatePOS:
     *  - business_id é lido da SESSÃO (nunca do cliente)
     *  - nada aqui deve vazar dados de outro tenant
     *  - permissões são avaliadas no servidor (can()) — cliente apenas recebe booleanos
     */
    public function share(Request $request): array
    {
        $session = $request->session();
        $user = $request->user();

        $businessId = $session->get('user.business_id');

        $menus = app(ShellMenuBuilder::class);

        $props = array_merge(parent::share($request), [
            // Marca da pele (US-ASSOC-017): 'vivafibro' depois da entrada VivaFibro; senão a do sistema.
            // Preguiçosa: a entrada VivaFibro grava a marca na sessão no próprio controller. Em
            // app.vivafibro.com.br a marca vem do endereço (config uniafibro.apps), então sobrevive ao logout.
            'marca' => fn () => \App\Support\Uniafibro\MarcaDoApp::doHost($request->getHost()) === 'vivafibro'
                || ($request->hasSession() && $request->session()->get('marca') === 'vivafibro') ? 'vivafibro' : 'oimpresso',
            'auth' => [
                'user' => $user ? [
                    'id'                    => $user->id,
                    'name'                  => $user->first_name . ' ' . ($user->last_name ?? ''),
                    'email'                 => $user->email,
                    'business_id'           => (int) $businessId,
                    'is_admin'              => (bool) $session->get('is_admin', false),
                    'ui_theme'              => $user->ui_theme,               // 'light'|'dark'|null
                    'ui_sidebar_collapsed'  => (bool) ($user->ui_sidebar_collapsed ?? false),
                    'ui_presence'           => $user->ui_presence ?? 'disponivel', // disponivel|ocupado|ausente|invisivel
                ] : null,
                'can' => $user ? $this->userPermissions($user) : [],
                // Campos que a empresa escondeu da função de quem está aqui: a tela mostra o aviso no lugar do valor.
                'campos_escondidos' => $user instanceof \App\User ? app(\App\Services\Acesso\CamposSensiveis::class)->de($user, (int) $businessId) : [],
                // Wagner 2026-05-20: superadmin "Sign in as user" (ManageUserController::signInAsUser)
                // grava previous_user_id/previous_username na sessao. Expor pro React permite
                // AppShellV2 mostrar banner "Voltar para X" em todas as telas Inertia (antes
                // so funcionava em telas Blade via header.blade.php).
                'switched_from' => $session->get('previous_user_id') ? [
                    'user_id'  => (int) $session->get('previous_user_id'),
                    'username' => (string) $session->get('previous_username'),
                ] : null,
            ],
            // Lida na hora de responder: na primeira página de uma sessão nova ("lembrar de mim", endereço salvo) quem
            // preenche a empresa é o SetSessionData, que roda depois deste middleware (UC-VLOJ-821).
            'business' => fn () => $this->empresaDaSessao($session),
            // Flags de IA do Ponto expostas ao React (hook `useAiFlags()`).
            // Fonte: Modules/Ponto/Config/config.php (namespace `pontowr2`).
            // Eram `env()` aqui, fora de config/ — e em produção o `config:cache`
            // está ligado, então o `.env` não é carregado e `env()` devolvia
            // sempre o default: ligar a flag no .env de prod não ligava nada
            // (medido 2026-07-28). O default `false` do call-site é o mesmo de
            // antes, e cobre também o caso do módulo Ponto não estar carregado.
            'ai' => [
                'enabled'                      => (bool) config('pontowr2.ai.enabled', false),
                'classificacao_intercorrencia' => (bool) config('pontowr2.ai.classificacao_intercorrencia', false),
                'explicacao_divergencia'       => (bool) config('pontowr2.ai.explicacao_divergencia', false),
                'geracao_justificativa'        => (bool) config('pontowr2.ai.geracao_justificativa', false),
            ],
            'flash' => [
                // UltimatePOS retorna ->with('status', ['success'=>0|1, 'msg'=>...]).
                // A mensagem (de sucesso E de erro) vai SEMPRE em 'status.msg'.
                // Sem tratar isso, uma venda bloqueada (PurchaseSellMismatch /
                // estoque) falhava em SILÊNCIO: flash.error lia 'status.error'
                // (key inexistente) → null → o React não avisava nada e a venda
                // "sumia". Catalogado 2026-06-04 (vendas Martinho/ROTA LIVRE
                // bloqueadas sem aviso). Agora a msg do store chega ao frontend.
                'success' => function () use ($session) {
                    $msg = $session->get('status.msg');
                    if ($session->get('status.aviso') === true) {
                        return null; // gravou ou conferiu, mas pede atenção: sai em `warning`, não em verde
                    }
                    if ($msg !== null && (bool) $session->get('status.success')) {
                        return $msg; // UltimatePOS: ['success'=>1,'msg'=>...]
                    }
                    return $session->get('status.success') ?? $session->get('success');
                },
                'error' => function () use ($session) {
                    $msg = $session->get('status.msg');
                    // status presente + success falsy (0/''/false) + msg → erro a exibir.
                    if ($msg !== null && $session->has('status') && ! (bool) $session->get('status.success')) {
                        return $msg;
                    }
                    return $session->get('status.error') ?? $session->get('error');
                },
                'info'    => fn () => $session->get('status.info')    ?? $session->get('info'),
                'warning' => fn () => $session->get('status.aviso') === true ? $session->get('status.msg') : $session->get('warning'),
                // Muda a cada gravação: a mesma mensagem, dada duas vezes, aparece duas vezes. Quem grava pode mandar o seu;
                // sem ele, nasce aqui, junto da mensagem. O filtro da lista recarrega só parte da página e o navegador
                // guarda a mensagem velha com o mesmo id: é assim que ela não aparece de novo.
                'id'      => fn () => $session->get('status.id') ?? ($this->temMensagem($session) ? (string) Str::uuid() : null),
                // US-WA-074 (ADR 0142): payload de slash command em notas internas.
                // Shape: {kind: 'success'|'error', badge?, link_url?, error_message?,
                // command, message_id}. UI renderiza badge ao lado da bubble.
                'slash'   => fn () => $session->get('slash'),
                // Retransmitir recusado antes do envio: {message, acao}, a mesma forma do Emitir (UC-FNFE-153). A janela mostra no lugar.
                'recusa_da_nota' => fn () => $session->get('recusa_da_nota'),
            ],
            'shell' => [
                // Menu lazy: só computa quando a página precisa. `menu`, `menu_novo` e `topnavs` só descem de novo
                // quando mudam (UC-SHELL-39): eram quase todo o peso de cada troca de tela.
                'menu'    => new PropUmaVez('menu', $request, fn () => $user ? $menus->build($request) : []),
                // O menu que a pessoa vê (ADR 0511). `menu` é a lista dos módulos: as telas leem abas e permissões dela.
                'menu_novo' => new PropUmaVez('menu_novo', $request, fn () => $user ? $menus->porRamo($request) : null),
                // TopNavs por módulo (ADR arq/0011) — fonte independente da sidebar
                'topnavs' => new PropUmaVez('topnavs', $request, fn () => $user ? $menus->buildTopNavs($request) : (object) []),
                // Cockpit shell props (ADR UI-0008): business + user formatados pra
                // AppShellV2 consumir direto via usePage().shell.cockpit. Lazy:
                // só computa quando a página tem layout Cockpit, não impacta páginas
                // que ainda usam AppShell legado.
                'cockpit' => fn () => $user ? $this->cockpitShellProps($request, $user, $businessId) : null,
                // NFe certificado A1 status — alerta visual no Sidebar quando ≤30d ou
                // vencido (US-NFE-001 último item). Lazy: só computa quando a página
                // pede `shell.nfe_cert_status`. Silencioso se módulo NfeBrasil não
                // instalado (try/catch — não trava render).
                'nfe_cert_status' => fn () => $user && $businessId ? $this->nfeCertStatus((int) $businessId) : null,
                // Plano acabando, vencido ou no limite: só para quem administra a empresa.
                'aviso_do_sistema' => fn () => $user && app(\App\Services\Acesso\RegrasDaPlataforma::class)->vale('pagina_de_situacao') ? app(\App\Services\SituacaoDoSistema::class)->avisoAberto() : null,
                'aviso_do_plano' => fn () => $user instanceof \App\User && $businessId ? $this->avisoDoPlano($user, (int) $businessId) : null,
                // US-WA-083: counts reais pros 3 atalhos da Sidebar (Tarefas,
                // Chat, Atendimento). Antes eram hard-coded mock `{6, 3, 2}` em
                // Sidebar.tsx — Wagner reportou que o "2" do Atendimento não
                // batia com unread real (era mock estático). Lazy: só computa
                // quando a página pede `shell.sidebar_counts`. Try/catch
                // envolve cada count separadamente (módulos podem estar
                // desinstalados / migrations ausentes).
                'sidebar_counts' => fn () => $user && $businessId ? $this->sidebarCounts((int) $businessId, $user->id) + ['jana' => $this->decisoesEsperando($request)] : null,
                // Wagner 2026-05-18: visibilidade dos shortcuts topo
                // (Tarefas / IA / Atendimento). Cliente sem o módulo →
                // shortcut some do topo. Lazy: só computa quando a página
                // pede `shell.shortcuts`. Espelha padrão Cockpit do
                // `prototipo-ui/_cowork-export-2026-05-15/data.jsx`.
                // ADR 0475 (U1): no espaço da associação os atalhos de ERP não aparecem — decidido pelo
                // usuário (a empresa dele), porque no 1º pedido depois do login a sessão ainda não tem empresa.
                // Pedido [W] 2026-12-08: pelo endereço com a marca (app.vivafibro.com.br) também não.
                'shortcuts' => fn () => $user && (app(\App\Services\Espaco\EspacoDaEmpresa::class)->doUsuario($user) !== null
                        || \App\Support\Uniafibro\RecorteDaMarca::doHost($request->getHost()) !== null)
                    ? ['ia' => false, 'tarefas' => false, 'atendimento' => false]
                    : ($user && $businessId ? $this->sidebarShortcuts((int) $businessId) : null),
                // Botão "Reclamar ou sugerir" do AppShellV2 — de todo usuário logado (ADR 0495),
                // só some sem o módulo instalado — ver vozDoClienteAtivo().
                'voz_do_cliente' => fn () => $user && $businessId ? $this->vozDoClienteAtivo((int) $businessId, $user) : false,
                // Respostas e perguntas da equipe que a pessoa ainda não leu em "Meus chamados".
                'voz_novidades' => fn () => $user && $businessId ? $this->vozNovidades((int) $businessId, (int) $user->id) : 0,
                // Notas recusadas e recebidas que esperam a pessoa, por aba (UC-SHELL-44). Só nas telas do Fiscal: fora delas não consulta.
                'notas_esperando' => fn () => $user instanceof \App\User && $businessId ? $this->notasEsperando($request, $user, (int) $businessId) : null,
                // Sino do layout: notificações do Laravel que a pessoa ainda não leu.
                'sino' => fn () => $user instanceof \App\User ? $this->sinoNaoLidas($user) : 0,
                // O que a empresa de software conta ao cliente (US-FORJA-030): nulo com as chaves desligadas e para quem entra por outra porta, como o contador.
                'do_sistema' => fn () => $user instanceof \App\User && $businessId ? $this->doSistema((int) $businessId, $user) : null,
                // ADR 0475 (U1): espaço da empresa (ex.: `associacao`) ou null. Com espaço, o sidebar
                // não mostra os atalhos de ERP (IA, Tarefas, Atendimento) e as telas sabem que estão nele.
                'espaco' => fn () => $user ? (app(\App\Services\Espaco\EspacoDaEmpresa::class)->doUsuario($user)['chave'] ?? null) : null,

                // Links do menu da conta: a documentação interna e os casos por tela têm cada um a sua permissão.
                'documentacao' => fn () => $user instanceof \App\User ? [
                    'interna' => \App\Http\Controllers\DocumentacaoController::podeVer($user),
                    'casos' => \App\Http\Controllers\CasosPorTelaController::pode($user, \App\Http\Controllers\CasosPorTelaController::PERMISSAO_VER),
                ] : null,

                // Moldura da tela: `lado` = a mesma tela sem o menu, para o painel ao lado da conversa
                // da Jana (`?lado=1`, atrás de chave, RUNBOOK-tela-unica §8 etapa 1). Barato: lê o
                // pedido e a chave, sem consulta ao banco. Preguiçosa e lendo a empresa da sessão na
                // hora de desenhar: este middleware roda antes do SetSessionData, e na 1ª tela depois
                // do login a empresa ainda não estava na sessão; a moldura saía sempre `inteira`.
                'moldura' => fn () => \App\Support\Shell\MolduraAoLado::ligada(
                    $request,
                    ($id = (int) $request->session()->get('user.business_id')) > 0 ? $id : null,
                ) ? 'lado' : 'inteira',
            ],
            // Tier da Jana (`jana.pro`) — lazy, só computa quando a Page pede.
            //
            // Aqui mora um dado que NÃO existia: até 2026-08-27 o selo `plano Pro` do
            // header não podia ser pintado porque nada no sistema sabia o plano — o
            // `ProController` mandava `'plan' => 'free'` literal e o protótipo tratava
            // `pro` como toggle de simulação (PARIDADE §8.1). Agora vem do pacote.
            //
            // Por que shared e não prop de controller: o selo vive no header que as 4
            // telas da área compartilham. Passar por controller obrigaria os 4 a
            // concordarem sobre a mesma chave — que é exatamente a divergência que o
            // `JanaModuleChaveCanonicaTest` existe pra impedir no caso do `jana_module`.
            'jana' => [
                'pro' => fn () => $user && $businessId ? $this->janaPlanoPro((int) $businessId) : false,
                // Anel do rodapé do menu (UC-SB-24): quanto a empresa usou de IA no mês contra o limite dela.
                // Sem limite definido não há o que mostrar.
                'uso' => fn () => $user && $businessId ? $this->janaUsoNoMes((int) $businessId) : null,
            ],
            // US-SELL-015 — props de UI específicas do módulo Sells, lazy
            // (só computa quando a Page solicita `sells.*`). ADR 0136:
            //   - viewMode.default = 'grade-avancada' pra business com
            //     legacy_origin='officeimpresso' (power-user gráfica migrado)
            //   - viewMode.default = 'lista' pra demais (ROTA LIVRE + novos)
            // Frontend (Sells/Index.tsx) usa esse default APENAS quando
            // localStorage está vazio — toggle manual do user precede.
            'sells' => [
                'viewMode' => [
                    'default' => fn () => $businessId
                        ? $this->sellsViewModeDefault((int) $businessId)
                        : 'lista',
                ],
            ],
            'locale'     => app()->getLocale(),
            'csrf_token' => fn () => csrf_token(),
            // Rotas publicas condicionais a modulos ativos. Espelha o padrao
            // Blade `@if(Route::has('xxx'))` (home_header.blade.php, auth2.blade.php)
            // pra menus Inertia (SiteHeader). Quando o modulo e desativado em
            // /manage-modules, a rota some, a flag vira false, link some do menu.
            'publicRoutes' => [
                'consultaOs'   => \Route::has('consulta-os.index'),
                'repairStatus' => \Route::has('repair-status'),
            ],
            // ADR 0191 — consent banner LGPD (pré-req Microsoft Clarity).
            // Lido em ConsentBanner.tsx pra decidir se mostra a barra. Cookie
            // é HttpOnly (JS não enxerga) — share é o canal pro frontend.
            'consent' => $this->consentShare($request),
            // ADR 0191 — Microsoft Clarity config (null quando snippet NÃO deve
            // carregar: env off, sem project_id, anon, superadmin/oimpresso,
            // ou sem consent analytics). Frontend não lê — snippet vem do Blade
            // partial pra carregar cedo (evita race com hydration React).
            'clarity' => $this->clarityShare($request),
            // Uso real das tarefas principais (config/usabilidade.php). `ligada` false
            // = o coletor nem é baixado no navegador. Só o mapa tarefa→telas desce.
            'usabilidade' => fn () => $this->usabilidadeShare($request),
        ]);

        if (self::adiantada($request)) {
            $props['flash'] = array_map(fn () => null, $props['flash']);
        }

        return $props;
    }

    /**
     * Coleta de uso real (config/usabilidade.php): ligada só com a chave ligada,
     * usuário autenticado com empresa na sessão e que não seja interno
     * (superadmin/user_oimpresso — mesma regra da ADR 0191 §5).
     *
     * @return array{ligada: bool, tarefas: array<string, list<string>>}
     */
    protected function usabilidadeShare(Request $request): array
    {
        $desligada = ['ligada' => false, 'tarefas' => []];
        if (! config('usabilidade.telemetria.ligada')) {
            return $desligada;
        }
        $user = $request->user();
        if (! $user || ! $request->hasSession() || ! $request->session()->get('user.business_id')) {
            return $desligada;
        }
        if (in_array($user->user_type ?? null, ['superadmin', 'user_oimpresso'], true)) {
            return $desligada;
        }

        return [
            'ligada'  => true,
            'tarefas' => array_map('array_values', (array) config('usabilidade.tarefas', [])),
        ];
    }

    /**
     * Microsoft Clarity config pro Inertia share (ADR 0191).
     *
     * Retorna `null` (snippet NÃO renderiza) quando QUALQUER guard falha:
     *   - `services.clarity.enabled` = false (default — Wagner ativa manual)
     *   - `services.clarity.project_id` ausente
     *   - usuário não autenticado
     *   - user_type ∈ ['superadmin', 'user_oimpresso'] (Wagner não polui dataset)
     *   - consent analytics não aceito (LGPD opt-in obrigatório)
     *
     * Multi-tenant Tier 0 (ADR 0093): `business_id` vem de `auth.user.business_id`
     * server-side, NUNCA de query string ou input cliente.
     */
    protected function clarityShare(Request $request): ?array
    {
        if (! config('services.clarity.enabled')) {
            return null;
        }
        $projectId = config('services.clarity.project_id');
        if (! $projectId) {
            return null;
        }
        $user = $request->user();
        if (! $user) {
            return null;
        }
        if (in_array($user->user_type, ['superadmin', 'user_oimpresso'], true)) {
            return null;
        }
        // PR C1: empresa com dado de saúde (associação, clínica, VivaFibro) nunca carrega Clarity.
        if (\App\Support\Saude\AnaliseDeTerceiros::bloqueada((int) $user->business_id)) {
            return null;
        }
        if (! $this->consentAnalyticsAccepted($request)) {
            return null;
        }

        return [
            'project_id'    => (string) $projectId,
            'business_id'   => (string) $user->business_id,
            'user_type'     => (string) $user->user_type,
            'mask_strategy' => (string) config('services.clarity.mask_strategy', 'mask-all'),
        ];
    }

    /**
     * Verifica se o usuário aceitou cookies de analytics via banner LGPD.
     * Reusa o cookie já parseado pelo `consentShare()`.
     */
    protected function consentAnalyticsAccepted(Request $request): bool
    {
        $raw = $request->cookie((string) config('services.consent.cookie_name', 'oimpresso_consent_v1'));
        if (! $raw) {
            return false;
        }
        $decoded = json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return false;
        }
        return (bool) ($decoded['analytics'] ?? false);
    }

    /**
     * Estado do consent LGPD pro frontend (ADR 0191). Cookie é fonte de verdade;
     * needs_banner=true quando ausente OU JSON corrompido.
     */
    protected function consentShare(Request $request): array
    {
        $raw = $request->cookie((string) config('services.consent.cookie_name', 'oimpresso_consent_v1'));
        $decoded = $raw ? json_decode((string) $raw, true) : null;

        if (! is_array($decoded)) {
            return ['needs_banner' => true, 'analytics_accepted' => false, 'marketing_accepted' => false];
        }

        return [
            'needs_banner'       => false,
            'analytics_accepted' => (bool) ($decoded['analytics'] ?? false),
            'marketing_accepted' => (bool) ($decoded['marketing'] ?? false),
        ];
    }

    /**
     * Seleção curta de permissões compartilhadas com o cliente.
     *
     * Mantenha ENXUTO — evita vazar surface-area de permissões.
     * Acrescente chaves conforme telas Inertia forem criadas.
     */
    protected function userPermissions($user): array
    {
        // O contador do portal (`Advisor`, guard `web-advisor`) não tem permissões Spatie. O
        // `auth:web-advisor` roda antes deste middleware, então ele chega aqui como usuário e
        // `can()` derrubava o painel `/advisor` com 500 (auditoria Financeiro 2026-11-05).
        if (! $user instanceof \Illuminate\Contracts\Auth\Access\Authorizable) {
            return [];
        }

        $checks = [
            'ponto.access',
            'ponto.colaboradores.manage',
            'ponto.aprovacoes.manage',
            'ponto.relatorios.view',
            'ponto.configuracoes.manage',
            // Aba "Caixa do dia" da barra de Vendas (Pages/Sells/_components/AbasVendas.tsx):
            // /vendas/caixa não tem item na sidebar, então a aba não pode herdar o filtro
            // dela. São as três permissões que SellController::inertiaCaixa aceita.
            'direct_sell.view',
            'view_own_sell_only',
            'view_commission_agent_sell',
            // Quadro interno de débitos das telas do Fiscal: só a plataforma vê.
            'superadmin',
        ];

        $can = [];
        foreach ($checks as $permission) {
            $can[$permission] = (bool) $user->can($permission);
        }

        return $can;
    }

    /**
     * Shell props pro AppShellV2 (Cockpit) — single source of truth pra
     * business/user/businesses-disponiveis. Lazy via Inertia closure: só roda
     * quando o cliente solicitar `shell.cockpit` (ou seja, quando a página
     * usa AppShellV2). Páginas no AppShell legado não pagam custo. Pública porque o menu por ramo na
     * tela antiga (`layouts/partials/menu_por_ramo`) mostra a mesma empresa e a mesma pessoa.
     */
    public function cockpitShellProps(Request $request, $user, $businessId): array
    {
        $isSuper = $user && ($user->user_type === 'superadmin' || $user->user_type === 'user_oimpresso');

        // Businesses disponíveis pro CompanyPicker:
        // - Superadmin/admin oimpresso: TODAS (limit 50) — troca ainda pela Fase 4 do cockpit
        // - Outros: a current + as associações em que o profissional atende por vínculo
        //   (ADR 0472 · US-LC-016); `trocaUrl` entra com o usuário dele naquela empresa.
        if ($isSuper) {
            $businesses = \App\Business::orderBy('name')->limit(50)->get(['id', 'name'])->map(fn ($b) => [
                'id'       => $b->id,
                'nome'     => $b->name,
                'iniciais' => $this->iniciais($b->name),
                'ativa'    => $b->id === (int) $businessId,
                'trocaUrl' => null,
            ])->values()->all();
        } else {
            $empresas = [];
            if (class_exists(\Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional::class)) {
                try {
                    $empresas = app(\Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional::class)->disponiveis($request);
                } catch (\Illuminate\Database\QueryException $e) {
                    // Base sem as tabelas do LinhaCuidado (lane sem a migration do módulo): só a empresa atual.
                    $empresas = [];
                }
            }
            if ($empresas === []) {
                $empresas = \App\Business::where('id', $businessId)->get(['id', 'name'])
                    ->map(fn ($b) => ['business_id' => (int) $b->id, 'nome' => (string) $b->name, 'ativa' => true])->all();
            }
            // Outros logins da mesma pessoa, na empresa que liberou a troca (regra `varias_empresas`).
            foreach ($user instanceof \App\User ? app(\App\Services\Acesso\MinhasEmpresas::class)->outras($user) : [] as $e) {
                if (! in_array($e['business_id'], array_column($empresas, 'business_id'), true)) {
                    $empresas[] = ['business_id' => $e['business_id'], 'nome' => $e['empresa'], 'ativa' => false, 'troca' => '/minhas-empresas/'.$e['business_id'].'/entrar'];
                }
            }
            $businesses = array_map(fn (array $e) => [
                'id'       => $e['business_id'],
                'nome'     => $e['nome'],
                'iniciais' => $this->iniciais($e['nome']),
                'ativa'    => $e['ativa'],
                'trocaUrl' => $e['ativa'] ? null : ($e['troca'] ?? '/profissional/empresas/'.$e['business_id'].'/entrar'),
            ], $empresas);
        }

        $userNome = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->username ?? 'Usuário');

        // Cargo real do Spatie role (formato `{Nome}#{biz_id}` — strip suffix).
        // Wagner pediu 2026-05-05: footer mostra role, não label genérico.
        $roleName = null;
        try {
            $firstRole = method_exists($user, 'roles') ? $user->roles()->first() : null;
            $roleName = $firstRole?->name;
            if ($roleName) {
                $roleName = preg_replace('/#\d+$/', '', $roleName);
            }
        } catch (\Throwable $e) {
            $roleName = null;
        }
        $cargo = $isSuper ? 'Superadmin' : ($roleName ?: 'Usuário');

        return [
            'businessNome'     => $request->session()->get('business.name', 'Oimpresso Matriz'),
            'businesses'       => $businesses,
            'usuarioNome'      => $userNome,
            'usuarioNomeCurto' => $user->first_name ?? 'Usuário',
            'usuarioEmail'     => $user->email ?? '',
            'usuarioCargo'     => $cargo,
            'usuarioIniciais'  => $this->iniciais($userNome),
        ];
    }

    /**
     * NFe certificado A1 — status compacto pro Sidebar.
     *
     * @return array{status: 'sem_cert'|'ok'|'vencendo'|'vencido', dias_restantes: ?int}|null
     *   `null` quando módulo NfeBrasil não está instalado/disponível.
     *
     * Threshold "vencendo" = ≤30d (alinhado com US-NFE-001 DoD).
     * Try/catch envolve tudo: o render do shell NUNCA pode falhar por causa
     * de cert NFe (mesmo se a tabela `nfe_certificados` não existir, ou se
     * a service class não foi resolvida).
     */
    protected function nfeCertStatus(int $businessId): ?array
    {
        try {
            if (! class_exists(\Modules\NfeBrasil\Services\CertificadoService::class)) {
                return null;
            }
            $service = app(\Modules\NfeBrasil\Services\CertificadoService::class);
            $dias = $service->verificarVencimento($businessId);

            if ($dias === null) {
                return ['status' => 'sem_cert', 'dias_restantes' => null];
            }
            if ($dias < 0) {
                return ['status' => 'vencido', 'dias_restantes' => $dias];
            }
            if ($dias <= 30) {
                return ['status' => 'vencendo', 'dias_restantes' => $dias];
            }
            return ['status' => 'ok', 'dias_restantes' => $dias];
        } catch (\Throwable $e) {
            // Módulo desinstalado / migration ausente / cert corrompido — render
            // do shell continua sem badge.
            return null;
        }
    }

    /** @return array{tom: string, titulo: string, detalhe: string}|null */
    private function avisoDoPlano(\App\User $user, int $businessId): ?array
    {
        try {
            return $user->hasRole('Admin#'.$businessId) && app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('avisar_plano', $businessId)
                ? app(\App\Contracts\Acesso\PlanoDaEmpresa::class)->aviso($businessId) : null;
        } catch (\Throwable) {
            return null; // o aviso nunca impede a tela de abrir
        }
    }

    /** Decisões do motor esperando o dono: contador da Jana no menu. Sem motor, ou com erro, fica 0. */
    protected function decisoesEsperando(Request $request): int
    {
        try {
            return app(\App\Contracts\Motor\TelaDoDono::class)->esperando($request);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Os números que o menu por ramo mostra ao lado do lugar, também na tela antiga (ADR 0511).
     *
     * @return array{jana: int, atendimento: int}
     */
    public function numerosDoMenu(Request $request, int $businessId): array
    {
        return ['jana' => $this->decisoesEsperando($request), 'atendimento' => $this->conversasNaoLidas($businessId, (int) auth()->id())];
    }

    /** Mensagens não lidas que a pessoa enxerga na Caixa desta empresa; 0 sem o módulo Whatsapp (UC-CXU-102). */
    protected function conversasNaoLidas(int $businessId, int $userId): int
    {
        try {
            return app()->bound(\App\Contracts\Atendimento\NaoLidasDoAtendimento::class)
                ? app(\App\Contracts\Atendimento\NaoLidasDoAtendimento::class)
                    ->daPessoa($businessId, $userId, (bool) (auth()->user()?->can('whatsapp.view-all-phones') ?? false))
                : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Counts reais pros atalhos da Sidebar (US-WA-083).
     *
     * Retorna 3 inteiros pra UI render badge no `SidebarShortcuts`:
     *  - `atendimento`: soma de `unread_count` das conversas que a pessoa
     *    enxerga na Caixa (canais liberados, sem o celular do dono)
     *  - `tarefas`: tasks `mcp_tasks` do user atual em status ativo
     *    (todo/doing/blocked). Resolvido via `mcp_actors.slug` (user_id FK)
     *  - `chat`: notificações `mcp_inbox_notifications` não lidas
     *
     * Multi-tenant Tier 0 (ADR 0093): `atendimento` filtra por `business_id`;
     * `tarefas`/`chat` filtram por `user_id` (próprio do user).
     *
     * Try/catch per-key — qualquer count individual que falhe vira 0 sem
     * travar render. Wagner viu mock "2" estático em produção sem perceber
     * que era hard-coded — agora reflete dado real.
     */
    protected function sidebarCounts(int $businessId, int $userId): array
    {
        $counts = ['atendimento' => $this->conversasNaoLidas($businessId, $userId), 'tarefas' => 0, 'chat' => 0];

        try {
            // Tarefas: mapping user_id → actor.slug → tasks.owner.
            // ADR 0070 task system: owner é slug ("wagner") não username
            // UltimatePOS ("WR23"). `mcp_actors.user_id` é o link.
            $actorSlug = \DB::table('mcp_actors')
                ->where('user_id', $userId)
                ->whereNull('revoked_at')
                ->value('slug');

            if ($actorSlug) {
                $counts['tarefas'] = (int) \DB::table('mcp_tasks')
                    ->where('owner', $actorSlug)
                    ->whereIn('status', ['todo', 'doing', 'blocked'])
                    ->count();
            }
        } catch (\Throwable $e) {
            // mcp_actors/mcp_tasks ausentes — fica 0.
        }

        try {
            // Chat: inbox notifications não lidas do user.
            $counts['chat'] = (int) \DB::table('mcp_inbox_notifications')
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->count();
        } catch (\Throwable $e) {
            // mcp_inbox_notifications ausente — fica 0.
        }

        return $counts;
    }

    /**
     * Visibilidade dos shortcuts topo da Sidebar (Wagner 2026-05-18).
     *
     * Retorna 3 booleans pra Sidebar.tsx esconder shortcut quando cliente
     * não tem o módulo correspondente (regra "cliente não quer módulo →
     * some do menu"). Espelha padrão Cockpit do protótipo
     * `prototipo-ui/_cowork-export-2026-05-15/data.jsx`.
     *
     *  - `ia`: true se Jana (Copiloto) instalado pra este business
     *  - `tarefas`: true se MCP tasks disponível (universal — tabela
     *    `mcp_tasks` existe) — sempre true em prod
     *  - `atendimento`: true se Whatsapp instalado pra este business
     *
     * Multi-tenant Tier 0 (ADR 0093): consulta `module_business_permissions`
     * filtrado por business_id da sessão via `ModuleUtil`. Try/catch per-key
     * — qualquer falha vira `true` (back-compat: não esconde shortcut por
     * causa de erro técnico).
     */
    protected function sidebarShortcuts(int $businessId): array
    {
        $shortcuts = ['ia' => true, 'tarefas' => true, 'atendimento' => true];


        $moduleUtil = new \App\Utils\ModuleUtil();

        try {
            // IA: módulo Jana habilitado pra este business.
            // Superadmin sempre vê; usuário comum precisa do package.
            //
            // A chave é `jana_module` desde 2026-08-26 (decisão [W]: *"copiloto_module é
            // erro"*). Tem de ser a MESMA que o `Modules\Jana\...\DataController` lê — se
            // as duas divergirem, o atalho do sidebar e o item do menu discordam sobre o
            // mesmo módulo, e o usuário vê um sem o outro.
            $shortcuts['ia'] = (bool) $moduleUtil->hasThePermissionInSubscription(
                $businessId,
                'jana_module',
                'superadmin_package'
            );
        } catch (\Throwable $e) {
            // Subscription/package indisponível — mantém true (back-compat).
            $shortcuts['ia'] = true;
        }

        try {
            // Atendimento: módulo Whatsapp habilitado pra este business.
            $shortcuts['atendimento'] = (bool) $moduleUtil->hasThePermissionInSubscription(
                $businessId,
                'whatsapp_module',
                'superadmin_package'
            );
        } catch (\Throwable $e) {
            $shortcuts['atendimento'] = true;
        }

        // Tarefas: universal — MCP tasks system sempre disponível em prod
        // (`mcp_tasks` table existe desde Sprint 0). Try/catch só pra dev.
        // Visibilidade per-business deve ser via subscription package
        // (Modules/Superadmin/PackagesController). NUNCA hardcode biz=N.
        try {
            $shortcuts['tarefas'] = \Schema::hasTable('mcp_tasks');
        } catch (\Throwable $e) {
            $shortcuts['tarefas'] = true;
        }

        return $shortcuts;
    }

    /**
     * O botão "Reclamar ou sugerir" aparece para este usuário nesta empresa?
     *
     * Desde a ADR 0495 (US-VOZDOCLIENTE-005, [W] 2026-12-11) o botão é de todo usuário
     * logado de toda empresa: abrir chamado não depende de pacote nem de permissão. Resta um
     * portão, no servidor: a rota de gravação existe (módulo VozDoCliente instalado e ativo).
     * Até 2026-12-11 havia mais dois — `vozdocliente_module` no pacote e a permissão
     * `vozdocliente.reportar` — e o resultado medido em produção foi nenhuma empresa com o botão.
     *
     * Falha técnica esconde o botão (false): é funcionalidade nova, e botão que
     * leva a 403 é pior do que botão ausente.
     */
    public function vozDoClienteAtivo(int $businessId, $user): bool
    {
        if (! $user instanceof \Illuminate\Contracts\Auth\Access\Authorizable) {
            return false;
        }

        try {
            if (! \Route::has('voz-do-cliente.sinal.store')) {
                return false;
            }

            // ADR 0495 (US-VOZDOCLIENTE-005): o botão aparece para todo usuário logado de toda
            // empresa — abrir chamado não depende de pacote nem de permissão. Só some se o módulo
            // não estiver instalado (sem a rota de gravação, o botão levaria a 404).
            return $businessId > 0;
        } catch (\Throwable $e) {
            // O botão some, mas não sem rastro. Só ids e o tipo do erro: a mensagem da exceção
            // pode carregar dado da sessão, e o nome da pessoa não entra no log.
            \Log::warning('voz-do-cliente: falha ao decidir o botão Reclamar ou sugerir; botão escondido', [
                'business_id' => $businessId,
                'user_id' => method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : null,
                'erro' => get_class($e),
                'onde' => basename($e->getFile()).':'.$e->getLine(),
            ]);

            return false;
        }
    }

    /**
     * Novidades, plano e o aviso que fica no alto. Falha vira nulo, não erro de tela.
     *
     * @return array{novidades: bool, plano: bool, aviso: array<string, mixed>|null}|null
     */
    private function doSistema(int $businessId, \App\User $user): ?array
    {
        try {
            $ve = \App\Support\Desenvolvimento\RecursosDoDesenvolvimento::doCliente($businessId);
            if (! $ve['novidades'] && ! $ve['plano']) {
                return null;
            }

            return $ve + ['aviso' => $ve['novidades'] ? app(\App\Contracts\Tarefas\AvisoDoSistema::class)->noAlto($user) : null];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Consulta curta no índice (business_id, user_id, tem_novidade); falha vira zero, não erro de tela. */
    private function sinoNaoLidas(\App\User $user): int
    {
        try {
            return app(\App\Services\Shell\Sino::class)->naoLidas($user);
        } catch (\Throwable $e) {
            return 0; // sem a tabela, o layout abre sem o número
        }
    }

    /** @return array<string, int>|null endereço da aba => quantas; falha vira nulo, não erro de tela */
    private function notasEsperando(Request $request, \App\User $user, int $businessId): ?array
    {
        if (! $request->is('fiscal', 'fiscal/*', 'nfse', 'nfse/*', 'nfe-brasil/*') || ! app()->bound(\App\Contracts\Fiscal\NotasEsperando::class)) {
            return null;
        }
        try {
            return app(\App\Contracts\Fiscal\NotasEsperando::class)->daPessoa($user, $businessId);
        } catch (\Throwable $e) {
            return null; // sem a tabela, o menu abre sem o número
        }
    }

    private function vozNovidades(int $businessId, int $userId): int
    {
        try {
            return \Route::has('voz-do-cliente.meus')
                ? \Illuminate\Support\Facades\DB::table('voz_sinais')->where('business_id', $businessId)
                    ->where('user_id', $userId)->where('tem_novidade', true)->count()
                : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Tier do módulo Jana para este business. A regra mora em {@see \App\Support\Plataforma\PlanoDaJana}
     * (lê a assinatura direto, sem o bypass de superadmin; fail-safe `false`). Este método fica para
     * os chamadores daqui e para o teste que o invoca por reflexão (UC-JPAIN-17).
     */
    private function janaPlanoPro(int $businessId): bool
    {
        return app(\App\Support\Plataforma\PlanoDaJana::class)->ehPro($businessId);
    }

    /**
     * Respostas da IA no mês e a franquia do Pro, pro anel do rodapé (UC-SB-24).
     *
     * O menu sai em TODA página: sem cache, cada clique contaria as mensagens do mês. Guarda 5 min,
     * e a chave leva a empresa (Tier 0): uma empresa nunca lê a conta guardada de outra.
     * Sem a Jana instalada, ou com erro na conta, o rodapé fica sem anel.
     *
     * @return array{respostas: int, franquia: int, parada: bool, conversa: bool}|null
     */
    protected function janaUsoNoMes(int $businessId): ?array
    {
        try {
            // Guarda a lista vazia para quem não tem limite: nulo não ficaria guardado.
            return Cache::remember("jana:uso:biz:{$businessId}", 300, function () use ($businessId) {
                $estado = app(\App\Contracts\Ia\LimiteDeIa::class)->estado($businessId);

                return $estado['franquia'] === null ? [] : [
                    'respostas' => $estado['respostas'],
                    'franquia'  => $estado['franquia'],
                    'parada'    => $estado['parada'],
                    'conversa'  => ! $estado['conversa_parada'],
                ];
            }) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * US-SELL-015 — Default de viewMode pra Lista de Vendas (`/sells`).
     *
     * Roteia 'grade-avancada' (densa DevExpress-style — 30+ colunas + multi-
     * select + agrupamento) pra business migrado do Delphi WR Comercial,
     * onde power-user espera o grid legado. 'lista' (Cockpit V2 enxuta — 5
     * colunas + drawer) pra demais clientes (ROTA LIVRE biz=4 + novos).
     *
     * Default usado APENAS quando localStorage do user está vazio — toggle
     * manual do user (`oimpresso.sells.viewMode`) sempre tem precedência no
     * frontend.
     *
     * Multi-tenant Tier 0 (ADR 0093): consulta `business.legacy_origin`
     * filtrado por business_id da sessão. Try/catch envolve consulta — se
     * coluna ausente (migration pendente) retorna 'lista' silenciosamente
     * (back-compat).
     *
     * Refs: ADR 0136 (Sells: split Lista vs Grade Avançada toggle).
     *
     * @return 'lista'|'grade-avancada'
     */
    protected function sellsViewModeDefault(int $businessId): string
    {
        try {
            $origin = \DB::table('business')
                ->where('id', $businessId)
                ->value('legacy_origin');

            return $origin === 'officeimpresso' ? 'grade-avancada' : 'lista';
        } catch (\Throwable $e) {
            // Coluna ausente / DB indisponível — fallback seguro.
            return 'lista';
        }
    }

    /** @return array{id: int, name: mixed, currency_symbol: mixed, default_sales_tax: mixed}|null */
    private function empresaDaSessao(\Illuminate\Contracts\Session\Session $session): ?array
    {
        $id = $session->get('user.business_id');
        if (! $id) {
            return null;
        }
        $empresa = $session->get('business');

        return [
            'id'                 => (int) $id,
            'name'               => $empresa['name']               ?? $session->get('business.name'),
            'currency_symbol'    => $empresa['currency_symbol']    ?? $session->get('business.currency_symbol'),
            'default_sales_tax'  => $empresa['default_sales_tax']  ?? null,
        ];
    }

    /** Esta resposta leva alguma mensagem para a pessoa? As mesmas chaves que o `flash` lê. */
    private function temMensagem(\Illuminate\Contracts\Session\Session $session): bool
    {
        foreach (['status', 'success', 'error', 'info', 'warning'] as $chave) {
            if (! empty($session->get($chave))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Iniciais (até 2 letras) pra avatares: "Wagner Rocha" -> "WR".
     */
    protected function iniciais(string $nome): string
    {
        $partes = preg_split('/\s+/', trim($nome)) ?: [];
        $iniciais = '';
        foreach ($partes as $p) {
            if ($p === '') continue;
            $iniciais .= mb_strtoupper(mb_substr($p, 0, 1));
            if (mb_strlen($iniciais) >= 2) break;
        }
        return $iniciais ?: '?';
    }
}

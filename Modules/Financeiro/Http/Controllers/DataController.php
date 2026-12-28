<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController do módulo Financeiro.
 *
 * Descoberto automaticamente pelo middleware `AdminSidebarMenu` do core
 * UltimatePOS (convenção: Modules\<Nome>\Http\Controllers\DataController).
 *
 * Ver pattern: Modules/PontoWr2/Http/Controllers/DataController.php
 */
class DataController extends Controller
{
    /**
     * Texto do sino: o aviso da manhã da empresa e o resumo da conferência do dinheiro (este, só a equipe da plataforma recebe).
     *
     * @return array<string, mixed>
     */
    public function parse_notification($notification): array
    {
        if ($notification->type === \Modules\Financeiro\Notifications\AvisoDoDiaNotification::class) { // US-FIN-102
            return [
                'msg' => e((string) (((array) $notification->data)['texto'] ?? '')),
                'icon_class' => 'fas fa-calendar-day bg-yellow',
                'link' => url('/financeiro/unificado'),
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at?->diffForHumans(),
            ];
        }
        if ($notification->type !== \Modules\Financeiro\Notifications\ConferenciaDoDinheiroNotification::class) {
            return [];
        }

        return [
            'msg' => e((string) (((array) $notification->data)['texto'] ?? 'Conferência do dinheiro: há divergências.')),
            'icon_class' => 'fas fa-balance-scale bg-yellow',
            'link' => '#',
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at?->diffForHumans(),
        ];
    }

    /**
     * Feature flag do módulo para painel Superadmin > Packages.
     * 3 tiers: Free / Pro R$ [redacted Tier 0] / Enterprise R$ [redacted Tier 0] (ver requisitos/Financeiro/README.md).
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'financeiro_module',
                'label'   => __('financeiro::financeiro.module_label'),
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões registradas no cadastro de Roles do UltimatePOS.
     * 13 permissões alinhadas com SPEC.md US-FIN-001 .. US-FIN-013.
     */
    public function user_permissions(): array
    {
        return [
            ['value' => 'financeiro.access',                     'label' => __('financeiro::financeiro.permissao_acesso'),                     'default' => false],
            ['value' => 'financeiro.dashboard.view',             'label' => __('financeiro::financeiro.permissao_dashboard_view'),             'default' => false],
            ['value' => 'financeiro.contas_receber.view',        'label' => __('financeiro::financeiro.permissao_contas_receber_view'),        'default' => false],
            ['value' => 'financeiro.contas_receber.create',      'label' => __('financeiro::financeiro.permissao_contas_receber_create'),      'default' => false],
            ['value' => 'financeiro.contas_receber.baixar',      'label' => __('financeiro::financeiro.permissao_contas_receber_baixar'),      'default' => false],
            ['value' => 'financeiro.contas_pagar.view',          'label' => __('financeiro::financeiro.permissao_contas_pagar_view'),          'default' => false],
            ['value' => 'financeiro.contas_pagar.create',        'label' => __('financeiro::financeiro.permissao_contas_pagar_create'),        'default' => false],
            // US-GOV-059 classe C: já exigida pelo CaixaController (L209) e não
            // existia nem aqui nem na tabela `permissions` (verificado em prod).
            // O sufixo `.create` já é o padrão do módulo (contas_pagar/contas_receber).
            ['value' => 'financeiro.lancamentos.create',         'label' => __('financeiro::financeiro.permissao_lancamentos_create'),         'default' => false],
            ['value' => 'financeiro.contas_pagar.pagar',         'label' => __('financeiro::financeiro.permissao_contas_pagar_pagar'),         'default' => false],
            // US-FIN-079 — pagar PELO BANCO (saída de dinheiro real), separada de registrar baixa.
            ['value' => 'financeiro.contas_pagar.pagar_banco',   'label' => __('financeiro::financeiro.permissao_contas_pagar_pagar_banco'),   'default' => false],
            ['value' => 'financeiro.titulo.aprovar',             'label' => __('financeiro::financeiro.permissao_titulo_aprovar'),             'default' => false],
            // 2026-12-09 (PR #12132): agrupar parcelas (a receber da venda + a pagar da devolução).
            ['value' => 'financeiro.titulo.agrupar',             'label' => __('financeiro::financeiro.permissao_titulo_agrupar'),             'default' => false],
            // Receber parcela vencida sem cobrar a multa e os juros da loja (chave `juros_no_crediario`).
            ['value' => 'financeiro.juros.dispensar',            'label' => __('financeiro::financeiro.permissao_juros_dispensar'),            'default' => false],
            // UC-COB-15 (2026-12-11): cancelar boleto/Pix no banco, separado de ver o Financeiro.
            ['value' => 'financeiro.cobranca.cancelar',          'label' => __('financeiro::financeiro.permissao_cobranca_cancelar'),          'default' => false],
            ['value' => 'financeiro.caixa.view',                 'label' => __('financeiro::financeiro.permissao_caixa_view'),                 'default' => false],
            ['value' => 'financeiro.contas_bancarias.manage',    'label' => __('financeiro::financeiro.permissao_contas_bancarias_manage'),    'default' => false],
            ['value' => 'financeiro.conciliacao.manage',         'label' => __('financeiro::financeiro.permissao_conciliacao_manage'),         'default' => false],
            ['value' => 'financeiro.relatorios.view',            'label' => __('financeiro::financeiro.permissao_relatorios_view'),            'default' => false],
            ['value' => 'financeiro.relatorios.share',           'label' => __('financeiro::financeiro.permissao_relatorios_share'),           'default' => false],
            ['value' => 'financeiro.extrato.view',               'label' => __('financeiro::financeiro.permissao_extrato_view'),               'default' => false],
            // Onda 31 (2026-05-20) #57 US-FIN-037 — Portal Advisor contadores parceiros.
            ['value' => 'financeiro.advisor.grant',              'label' => __('financeiro::financeiro.permissao_advisor_grant'),              'default' => false],
        ];
    }

    /**
     * Injeta menu na sidebar admin. Order=85 (antes do PontoWr2 order=88).
     */
    public function modifyAdminMenu(): void
    {
        if (! $this->temNoMenu(auth()->user())) {
            return;
        }

        $background_color = config('app.env') == 'demo' ? '#ffd6a5' : '';
        $seg2 = request()->segment(2);

        $user = auth()->user();
        $pode = fn (string $permissao): bool => $user->can('superadmin') || $user->can($permissao);

        // Cada aba declara a permissão que a tela exige. A entrada só existe se sobrar aba,
        // e aponta para a primeira que a pessoa abre: o menu não mostra link que dá 403.
        // [W] 2026-12-10 — a sidebar diz o assunto e as abas são as visões dele:
        //   Caixa      a gaveta do caixa (é outra coisa que finanças da empresa); com o fechamento da rede de lojas ligado, duas abas;
        //   Banco      o que o banco diz e o casamento com o sistema;
        //   Financeiro operar e analisar, mais a configuração, que a barra põe no menu
        //              "Configurar" (CONFIG_KEYS em financeiroMenu.ts), fora das abas.
        $caixa = $this->abasVisiveis($pode, [
            ['key' => 'caixa', 'label' => 'Caixa', 'href' => '/financeiro/caixa', 'can' => 'view_cash_register'],
            // [W] 2026-12-25 "Sim, levar ao Caixa": o Fechamento do dia da rede de lojas, só com a chave da empresa (UC-VLOJ-794).
            // Quem fecha o dia e não vê os turnos entra direto nele.
            ...(app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) session('user.business_id'), 'fechamento_da_rede') ? [
                ['key' => 'fechamento', 'label' => 'Fechamento do dia', 'href' => '/loja/fechamento', 'can' => 'close_cash_register'],
            ] : []),
        ]);
        $banco = $this->abasVisiveis($pode, [
            ['key' => 'extrato',          'label' => 'Extrato',          'href' => '/financeiro/extrato',          'can' => 'financeiro.extrato.view'],
            ['key' => 'conciliacao',      'label' => 'Conciliação',      'href' => '/financeiro/conciliacao',      'can' => 'financeiro.conciliacao.manage'],
            ['key' => 'contas-bancarias', 'label' => 'Contas bancárias', 'href' => '/financeiro/contas-bancarias', 'can' => 'financeiro.contas_bancarias.manage'],
        ]);
        $hub = $this->abasVisiveis($pode, [
            // A Unificada abre também para quem só vê contas a receber ou a pagar (presa na aba dele).
            ['key' => 'unificado',     'label' => 'Lançamentos',    'href' => '/financeiro/unificado',    'can' => ['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view']],
            ['key' => 'cobranca',       'label' => 'Cobrança',         'href' => '/financeiro/cobranca',       'can' => 'financeiro.dashboard.view'],
            // Despesas só tem tela no Financeiro com a flag ligada (US-MWART-015/016). Desligada,
            // /expenses redireciona para a Unificada (RedirectLegacyFinanceiro) e a aba levaria a outra tela.
            ...($this->despesasNoFinanceiro() ? [
                ['key' => 'despesas', 'label' => 'Despesas', 'href' => '/expenses', 'can' => ['all_expense.access', 'view_own_expense']],
            ] : []),
            ['key' => 'fluxo',         'label' => 'Fluxo de caixa', 'href' => '/financeiro/fluxo',        'can' => 'financeiro.dashboard.view'],
            ['key' => 'dre',           'label' => 'DRE',            'href' => '/financeiro/dre',          'can' => 'financeiro.relatorios.view'],
            ['key' => 'relatorios',    'label' => 'Relatórios',     'href' => '/financeiro/relatorios',   'can' => 'financeiro.relatorios.view'],
            // F2 PR-2 (2026-06-10) — Impostos & obrigações (estimativa Simples; oficial = Fiscal).
            ['key' => 'impostos',      'label' => 'Impostos e obrigações', 'href' => '/financeiro/impostos', 'can' => 'financeiro.dashboard.view'],
            // US-FIN-077 — arquivo de lançamentos para o sistema do contador.
            ['key' => 'exportacao-contabil', 'label' => 'Contabilidade', 'href' => '/financeiro/exportacao-contabil', 'can' => 'financeiro.relatorios.view'],
            // US-FIN-100 — só na empresa com alguma rotina ligada (sem nenhuma, a tela responde 404).
            ...(app(\Modules\Financeiro\Services\Rotinas\RotinasDoFinanceiro::class)->para((int) session('user.business_id'), $user) !== [] ? [
                ['key' => 'rotinas', 'label' => 'Rotinas', 'href' => '/financeiro/rotinas', 'can' => ['financeiro.dashboard.view', 'financeiro.lancamentos.create']],
            ] : []),
            // Configuração: vai para o menu "Configurar" da barra, não para as abas.
            ['key' => 'plano-contas',  'label' => 'Plano de contas', 'href' => '/financeiro/plano-contas', 'can' => 'financeiro.dashboard.view'],
            ['key' => 'categorias',    'label' => 'Categorias',     'href' => '/financeiro/categorias',   'can' => 'financeiro.dashboard.view'],
            ...($this->despesasNoFinanceiro() ? [
                ['key' => 'categorias-despesa', 'label' => 'Categorias de despesa', 'href' => '/expense-categories', 'can' => ['expense.add', 'expense.edit']],
            ] : []),
            // A mesma permissão que a tela pede (Modules/PaymentGateway/Routes/web.php): sem ela o item levava a um 403.
            ['key' => 'gateway',       'label' => 'Gateway de pagamento', 'href' => '/settings/payment-gateways', 'can' => 'business_settings.access'],
            ['key' => 'contador',      'label' => 'Contador',       'href' => '/financeiro/configuracoes/contador', 'can' => 'financeiro.advisor.grant'],
        ]);

        // Sidebar FINANÇAS ([W] 2026-12-10; antes, 2026-05-26: Caixa · Cobrança · Financeiro):
        //     ├── Caixa             /financeiro/caixa        (85.00) — sem abas
        //     ├── Financeiro        /financeiro/unificado    (85.20) — Cobrança entrou aqui como aba
        //     ├── Banco             /financeiro/extrato      (85.30)
        //     └── Cobrança Recorrente /recurring-billing     (86.00 — RecurringBilling DataController)
        // Gateway de Pagamento segue sem entrada própria (PaymentGateway DataController não
        // chama Menu::modify): fica no "Configurar" do Financeiro e no botão da Cobrança.
        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($background_color, $seg2, $caixa, $banco, $hub, $pode) {
                // ENTRY 1 — Caixa (a gaveta do PDV: abrir/fechar caixa). Sem abas.
                if ($caixa !== []) {
                    $menu->url(
                        url($caixa[0]['href']),
                        // [W] 2026-12-21: volta a ser só "Caixa" (revê o "Caixa do PDV" de 2026-12-10,
                        // ADR 0494). Cliente de retaguarda também usa o caixa, como a oficina
                        // mecânica, e não tem PDV.
                        'Caixa',
                        array_filter([
                            'icon'     => 'fa fas fa-cash-register',
                            'style'    => 'background-color:' . $background_color,
                            'active'   => $seg2 === 'caixa' || request()->is('loja/fechamento*'),
                            'group'    => 'financas',
                            'shortcut' => 'G X', // X do protótipo (sidebar.jsx). Era G C, repetido com o CRM: o atalho repetido não liga em nenhum dos dois
                            'primary'  => $pode('view_cash_register') ? [
                                'label'    => 'Abrir caixa',
                                'href'     => '/financeiro/caixa',
                                'shortcut' => 'N',
                                'acao'     => 'navegar', // só leva à tela: sem o "+" de criação ([W] 2026-09-29)
                            ] : null,
                            // Uma aba só: a barra não aparece (financeiroMenu.ts esconde barra de 1 aba).
                            'ghosts'   => $caixa,
                        ], fn ($v) => $v !== null)
                    )->order(85.00);
                }

                // ENTRY 2 — Banco: o extrato, a conciliação com os títulos e as contas.
                if ($banco !== []) {
                    $menu->url(
                        url($banco[0]['href']),
                        'Banco',
                        [ // sem `primary`, nada pode vir nulo: dispensa o array_filter das outras entradas
                            'icon'     => 'fa fas fa-building-columns',
                            'style'    => 'background-color:' . $background_color,
                            'active'   => in_array($seg2, ['extrato', 'conciliacao', 'contas-bancarias'], true),
                            'group'    => 'financas',
                            'shortcut' => 'G B',
                            'ghosts'   => $banco,
                        ]
                    )->order(85.30);
                }

                // ENTRY 3 — Financeiro (hub geral). Mantém label do lang module_label
                // pra compat com modules superadmin + traduções i18n. Ghosts =
                // restante das telas legacy (Fluxo/DRE/Pagar/Categorias/etc).
                if ($hub !== []) {
                    $financeiroAtiva = in_array($seg2, [
                        'unificado','lancamentos','contas-pagar','fluxo','dre','plano-contas',
                        'categorias','dashboard','configuracoes','relatorios','exportacao-contabil',
                        'cobranca','contas-receber','boletos','impostos',
                    ]) || (request()->segment(1) === 'settings' && $seg2 === 'payment-gateways');
                    $menu->url(
                        url($hub[0]['href']),
                        __('financeiro::financeiro.module_label'),
                        array_filter([
                            'icon'     => 'fa fas fa-coins',
                            'style'    => 'background-color:' . $background_color,
                            'active'   => $financeiroAtiva,
                            'group'    => 'financas',
                            'shortcut' => 'G F',
                            'primary'  => $pode('financeiro.dashboard.view') ? [
                                'label'    => 'Novo título',
                                'href'     => '/financeiro/unificado/novo',
                                'shortcut' => 'N',
                            ] : null,
                            'ghosts'   => $hub,
                        ], fn ($v) => $v !== null)
                    )->order(85.20);
                }
            }
        );
    }

    /**
     * Abas que a pessoa consegue abrir, sem a chave `can` (o React não precisa dela).
     *
     * @param  callable(string): bool  $pode
     * @param  list<array{key: string, label: string, href: string, can: string}>  $abas
     * @return list<array{key: string, label: string, href: string}>
     */
    private function abasVisiveis(callable $pode, array $abas): array
    {
        // `can` aceita uma permissão ou uma lista (basta uma delas), como no controller da tela.
        $visiveis = array_filter($abas, function (array $aba) use ($pode): bool {
            foreach ((array) $aba['can'] as $permissao) {
                if ($pode($permissao)) {
                    return true;
                }
            }

            return false;
        });

        return array_values(array_map(fn (array $aba): array => array_diff_key($aba, ['can' => true]), $visiveis));
    }

    /**
     * Esta pessoa tem as entradas do Financeiro no menu? O menu da loja faz a mesma pergunta: o Fechamento do dia só fica em Vendas
     * para quem não tem o item Caixa (UC-VLOJ-794).
     */
    public function temNoMenu(\App\User $pessoa): bool
    {
        $modulos = app(ModuleUtil::class);
        $ligado = $pessoa->can('superadmin')
            ? $modulos->isModuleInstalled('Financeiro')
            : (bool) $modulos->hasThePermissionInSubscription(session('user.business_id'), 'financeiro_module', 'superadmin_package');

        // Wagner 2026-05-18: quem decide é o pacote da empresa (Modules/Superadmin/PackagesController) e a permissão `financeiro.access`,
        // sem empresa fixa no código: "habilitar é compra de pacote no modulo superadmin".
        return $ligado && ($pessoa->can('superadmin') || $pessoa->can('financeiro.access'));
    }

    /** Mesma flag que ExpenseController e RedirectLegacyFinanceiro consultam. */
    private function despesasNoFinanceiro(): bool
    {
        $business_id = (int) (session('user.business_id') ?? auth()->user()?->business_id);

        return app(FeatureFlagService::class)->isOn('useV2FinanceiroDespesas', ['business_id' => $business_id]);
    }
}

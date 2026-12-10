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
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Financeiro');
        } else {
            $business_id = session('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'financeiro_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        // Wagner 2026-05-18: removido gate SUPERADMIN-ONLY (era "em desenvolvimento"
        // 2026-04-25). Após Onda 7 KB-9.75 (Curadoria+IA+CrossLink) módulo está
        // piloto-ready. Visibilidade agora controlada pelo pacote subscription
        // do business (configurável via Modules/Superadmin/PackagesController) +
        // permissão de usuário `financeiro.access` — pattern UltimatePOS canon
        // (NÃO hardcode biz=N — Wagner 2026-05-18: "habilitar é compra de
        // pacote no modulo superadmin").
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('financeiro.access')) {
            return;
        }

        $background_color = config('app.env') == 'demo' ? '#ffd6a5' : '';
        $seg2 = request()->segment(2);

        $user = auth()->user();
        $pode = fn (string $permissao): bool => $user->can('superadmin') || $user->can($permissao);

        // Cada aba declara a permissão que a tela exige. A entrada só existe se sobrar aba,
        // e aponta para a primeira que a pessoa abre: o menu não mostra link que dá 403.
        $caixa = $this->abasVisiveis($pode, [
            ['key' => 'caixa',            'label' => 'Caixa',            'href' => '/financeiro/caixa',            'can' => 'view_cash_register'],
            ['key' => 'conciliacao',      'label' => 'Conciliação',      'href' => '/financeiro/conciliacao',      'can' => 'financeiro.conciliacao.manage'],
            ['key' => 'contas-bancarias', 'label' => 'Contas Bancárias', 'href' => '/financeiro/contas-bancarias', 'can' => 'financeiro.contas_bancarias.manage'],
            ['key' => 'extrato',          'label' => 'Extrato',          'href' => '/financeiro/extrato',          'can' => 'financeiro.extrato.view'],
        ]);
        $cobranca = $this->abasVisiveis($pode, [
            ['key' => 'cobranca',       'label' => 'Cobrança',         'href' => '/financeiro/cobranca',       'can' => 'financeiro.dashboard.view'],
            ['key' => 'contas-receber', 'label' => 'Contas a Receber', 'href' => '/financeiro/contas-receber', 'can' => 'financeiro.contas_receber.view'],
            // A tela do gateway só exige login; fica junto de quem já opera a cobrança.
            ['key' => 'gateway',        'label' => 'Gateway',          'href' => '/settings/payment-gateways', 'can' => 'financeiro.dashboard.view'],
        ]);
        $hub = $this->abasVisiveis($pode, [
            // A Unificada abre também para quem só vê contas a receber ou a pagar (presa na aba dele).
            ['key' => 'unificado',     'label' => 'Lançamentos',    'href' => '/financeiro/unificado',    'can' => ['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view']],
            ['key' => 'fluxo',         'label' => 'Fluxo de Caixa', 'href' => '/financeiro/fluxo',        'can' => 'financeiro.dashboard.view'],
            ['key' => 'dre',           'label' => 'DRE',            'href' => '/financeiro/dre',          'can' => 'financeiro.relatorios.view'],
            ['key' => 'relatorios',    'label' => 'Relatórios',     'href' => '/financeiro/relatorios',   'can' => 'financeiro.relatorios.view'],
            // F2 PR-2 (2026-06-10) — Impostos & obrigações (estimativa Simples; oficial = Fiscal).
            ['key' => 'impostos',      'label' => 'Impostos',       'href' => '/financeiro/impostos',     'can' => 'financeiro.dashboard.view'],
            // Dashboard deprecado 2026-06-06 (Wagner não usa) — landing = Unificada.
            ['key' => 'plano-contas',  'label' => 'Plano de Contas', 'href' => '/financeiro/plano-contas', 'can' => 'financeiro.dashboard.view'],
            ['key' => 'categorias',    'label' => 'Categorias',     'href' => '/financeiro/categorias',   'can' => 'financeiro.dashboard.view'],
            ['key' => 'contador',      'label' => 'Contador',       'href' => '/financeiro/configuracoes/contador', 'can' => 'financeiro.advisor.grant'],
            // US-FIN-077 — arquivo de lançamentos para o sistema do contador.
            ['key' => 'exportacao-contabil', 'label' => 'Contabilidade', 'href' => '/financeiro/exportacao-contabil', 'can' => 'financeiro.relatorios.view'],
            // Despesas e Categorias de despesa só têm tela no Financeiro com a flag ligada
            // (US-MWART-015/016). Desligada, /expenses e /expense-categories redirecionam
            // para a Unificada e para Categorias (RedirectLegacyFinanceiro), e a aba levaria
            // a outra tela. A barra do Financeiro (financeiroMenu.ts) só as mostra se vierem aqui.
            ...($this->despesasNoFinanceiro() ? [
                ['key' => 'despesas',           'label' => 'Despesas',              'href' => '/expenses',           'can' => ['all_expense.access', 'view_own_expense']],
                ['key' => 'categorias-despesa', 'label' => 'Categorias de despesa', 'href' => '/expense-categories', 'can' => ['expense.add', 'expense.edit']],
            ] : []),
        ]);

        // Wagner 2026-05-26 direção canon: grupo FINANÇAS agora tem 4 entries
        // FLAT no sidebar — substitui 1 entry "Financeiro" com 13 ghosts.
        // Espelha PR #1541 (Fiscal flat) e PR #1547 (Governança removida).
        //
        //   sidebar FINANÇAS
        //     ├── Caixa             /financeiro/caixa            (order 85.00)
        //     ├── Cobrança          /financeiro/cobranca         (order 85.10) — Gateway vira GHOST aqui
        //     ├── Financeiro (hub)  /financeiro/unificado        (order 85.20)
        //     └── Cobrança Recorrente /recurring-billing         (order 86.00 — RecurringBilling DataController)
        //
        // Gateway de Pagamento NÃO é mais entry própria do sidebar (PaymentGateway
        // DataController deixou de chamar Menu::modify). Vive como ghost da
        // Cobrança — fica acessível via PageHeader em /financeiro/cobranca.
        Menu::modify(
            'admin-sidebar-menu',
            function ($menu) use ($background_color, $seg2, $caixa, $cobranca, $hub, $pode) {
                // ENTRY 1 — Caixa (operação Larissa diária: abrir/fechar caixa).
                if ($caixa !== []) {
                    $menu->url(
                        url($caixa[0]['href']),
                        'Caixa',
                        array_filter([
                            'icon'     => 'fa fas fa-cash-register',
                            'style'    => 'background-color:' . $background_color,
                            'active'   => $seg2 === 'caixa',
                            'group'    => 'financas',
                            'shortcut' => 'G C',
                            'primary'  => $pode('view_cash_register') ? [
                                'label'    => 'Abrir caixa',
                                'href'     => '/financeiro/caixa',
                                'shortcut' => 'N',
                                'acao'     => 'navegar', // só leva à tela: sem o "+" de criação ([W] 2026-09-29)
                            ] : null,
                            'ghosts'   => $caixa,
                        ], fn ($v) => $v !== null)
                    )->order(85.00);
                }

                // ENTRY 2 — Cobrança (emitir boleto/pix/cartão). Gateway de
                // Pagamento é GHOST aqui (PR #1577+ Wagner 2026-05-26).
                if ($cobranca !== []) {
                    $cobrancaAtiva = in_array($seg2, ['cobranca', 'contas-receber', 'boletos'])
                        || (request()->segment(1) === 'settings' && $seg2 === 'payment-gateways');
                    $menu->url(
                        url($cobranca[0]['href']),
                        'Cobrança',
                        array_filter([
                            'icon'     => 'fa fas fa-file-invoice-dollar',
                            'style'    => 'background-color:' . $background_color,
                            'active'   => $cobrancaAtiva,
                            'group'    => 'financas',
                            'shortcut' => 'G B',
                            'primary'  => $pode('financeiro.dashboard.view') ? [
                                'label'    => 'Nova cobrança',
                                'href'     => '/financeiro/cobranca',
                                'shortcut' => 'N',
                            ] : null,
                            'ghosts'   => $cobranca,
                        ], fn ($v) => $v !== null)
                    )->order(85.10);
                }

                // ENTRY 3 — Financeiro (hub geral). Mantém label do lang module_label
                // pra compat com modules superadmin + traduções i18n. Ghosts =
                // restante das telas legacy (Fluxo/DRE/Pagar/Categorias/etc).
                if ($hub !== []) {
                    $financeiroAtiva = in_array($seg2, [
                        'unificado','lancamentos','contas-pagar','fluxo','dre','plano-contas',
                        'categorias','dashboard','configuracoes','relatorios','exportacao-contabil',
                    ]);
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

    /** Mesma flag que ExpenseController e RedirectLegacyFinanceiro consultam. */
    private function despesasNoFinanceiro(): bool
    {
        $business_id = (int) (session('user.business_id') ?? auth()->user()?->business_id);

        return app(FeatureFlagService::class)->isOn('useV2FinanceiroDespesas', ['business_id' => $business_id]);
    }
}

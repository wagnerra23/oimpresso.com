<?php

namespace Modules\Fiscal\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Modules\Fiscal\Http\Controllers\DasController;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController do módulo Fiscal (cockpit unificado).
 *
 * Descoberto automaticamente pelo middleware `AdminSidebarMenu` do core
 * UltimatePOS (convenção: Modules\<Nome>\Http\Controllers\DataController).
 *
 * Padrão alinhado com Modules/Financeiro/Http/Controllers/DataController.php.
 *
 * Sidebar: 1 entrada top-level "Fiscal" levando direto a /fiscal/nfe no PR #1
 * (única sub-página entregue). Quando PR #2 entregar cockpit /fiscal,
 * trocar URL pra /fiscal e adicionar sub-itens em SIDEBAR_GROUPS frontend.
 */
class DataController extends Controller
{
    /**
     * Feature flag do módulo para painel Superadmin > Packages.
     * Tier único Free no PR #1 — pricing tier definido em ADR futura.
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'fiscal_module',
                'label'   => __('fiscal::fiscal.module_label'),
                'default' => false,
            ],
        ];
    }

    /**
     * Permissões registradas no cadastro de Roles do UltimatePOS (Camada 3 do
     * `memory/proibicoes.md` §multi-tenant — habilitar é ato na UI canônica
     * `/roles/{id}/edit`, NUNCA hardcode por business).
     *
     * A contagem NÃO é restateada aqui de propósito: quem sabe quantas são é a
     * própria lista abaixo, e um número em prosa apodrece no primeiro item novo
     * (este docblock dizia "6" com 7 na lista).
     */
    public function user_permissions(): array
    {
        return [
            ['value' => 'fiscal.access',           'label' => __('fiscal::fiscal.permissao_acesso'),      'default' => false],
            ['value' => 'fiscal.nfe.view',         'label' => __('fiscal::fiscal.permissao_nfe_view'),    'default' => false],
            ['value' => 'fiscal.nfe.acoes',        'label' => __('fiscal::fiscal.permissao_nfe_acoes'),   'default' => false],
            ['value' => 'fiscal.nfse.view',        'label' => __('fiscal::fiscal.permissao_nfse_view'),   'default' => false],
            ['value' => 'fiscal.dfe.manage',       'label' => __('fiscal::fiscal.permissao_dfe_manage'),  'default' => false],
            ['value' => 'fiscal.sped.export',      'label' => __('fiscal::fiscal.permissao_sped_export'), 'default' => false],
            ['value' => 'fiscal.config.edit',      'label' => __('fiscal::fiscal.permissao_config_edit'), 'default' => false],
            // Gate próprio das DUAS ações que param a emissão da empresa inteira
            // (trocar ambiente SEFAZ · substituir certificado A1). `default => false`
            // e sem atribuição automática em lugar nenhum: quem concede é [W].
            ['value' => 'fiscal.config.ambiente',  'label' => __('fiscal::fiscal.permissao_config_ambiente'), 'default' => false],
        ];
    }

    /**
     * Injeta menu na sidebar admin. Order=84 (antes do Financeiro 85, depois
     * de NfeBrasil tradicional — mantém afinidade visual fiscal-financeiro).
     *
     * Pattern Wagner 2026-05-18 — habilitação SEMPRE via package subscription
     * + permissão Spatie. NUNCA hardcode `if (business_id === N)`.
     */
    public function modifyAdminMenu(): void
    {
        // Do container (não `new`): os testes trocam o pacote por empresa com partial mock.
        $module_util = app(ModuleUtil::class);

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Fiscal');
        } else {
            $business_id = session('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'fiscal_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.access')) {
            return;
        }

        $background_color = config('app.env') == 'demo' ? '#ffd6a5' : '';
        $is_fiscal = request()->segment(1) == 'fiscal';

        // Cada entry só aparece para quem passa no gate do controller da rota dela —
        // menu que mostra item e rota que devolve 403 é a mesma regra escrita duas vezes
        // e discordando (auditoria Fiscal 2026-11-05, lote 1.2). A permissão de cada
        // item é a MESMA do `abort(403)` do controller:
        //   /fiscal/nfe    → NfeCockpitController::index  → fiscal.nfe.view
        //   /fiscal/dfe    → DfeController::index         → fiscal.dfe.manage
        //   /fiscal/config → ConfigController::index      → fiscal.config.edit
        //   /nfe-brasil/tributacao → TributacaoController   → nfe.tributacao.manage
        //     (a mesma permissão das mutações da tela; até 2026-11-17 a Tributação não
        //     tinha item no menu e só se chegava por URL ou por link pequeno no Certificado)
        $user = auth()->user();
        $pode = fn (string $permissao): bool => $user->can('superadmin') || $user->can($permissao);
        $ver_notas = $pode('fiscal.nfe.view');
        //   /fiscal/nfse   → NfseCockpitController::index → fiscal.nfse.view
        //     (onda E 2026-12-14: gráfica emite NFS-e de serviço gráfico todo dia, e a lista só
        //     abria por URL; o item "NFS-e" do NFSe saiu do menu em 2026-05-22 à espera disto)
        $ver_nfse = $pode('fiscal.nfse.view');
        $ver_dfe = $pode('fiscal.dfe.manage');
        $ver_config = $pode('fiscal.config.edit');
        $ver_tributacao = $pode('nfe.tributacao.manage');
        //   /fiscal/das    → DasController::index → fiscal.access + flag da empresa (desligada → 404)
        //     ([W] 2026-12-04: "DAS coloque sim"; até aqui só se chegava por URL)
        $ver_das = (bool) app(FeatureFlagService::class)->isOn(
            DasController::FLAG,
            ['business_id' => (int) session('user.business_id')]
        );

        if (! $ver_notas && ! $ver_nfse && ! $ver_dfe && ! $ver_config && ! $ver_tributacao && ! $ver_das) {
            return;
        }

        // 2026-05-25 — Onda ESTABILIZAR (GAP-FISCAL-001): cockpit Fiscal volta a
        // ser hub canon do sidebar com 4 entries flat no grupo fiscal apontando
        // pra /fiscal/*. NfeBrasil/DataController removeu as 3 entries duplicadas
        // (Notas/Manifestação/Certificado) — agora elas vivem aqui consolidadas
        // sob o cockpit. NfeBrasil vira motor headless (Services + rotas
        // backend ainda existem pra superadmin troubleshooting).
        //
        // 2026-05-26 — Wagner direção: REMOVIDA entry "Fiscal" (cockpit dashboard
        // order 93) do sidebar — duplicava visualmente com "Notas Fiscais" logo
        // abaixo. Rota /fiscal CONTINUA ativa (FiscalCockpitController.index) —
        // acesso via URL direta ou Cmd+K palette. Sidebar fica com 3 entries
        // flat: Notas Fiscais · Manifestação · Certificado.
        //
        // Ordering: Notas 95 · Manifestação 96 · Certificado 97.
        // Mantém afinidade visual antes do Financeiro (order 85).
        Menu::modify('admin-sidebar-menu', function ($menu) use ($background_color, $is_fiscal, $ver_notas, $ver_nfse, $ver_dfe, $ver_config, $ver_tributacao, $ver_das) {
            if ($ver_notas) {
                // Entry 1 — Notas Fiscais (cockpit NF-e/NFC-e — sub-página 2)
                // Active também quando segment(2) é null pra cobrir /fiscal raiz
                // (URL direta cai aqui visualmente até o user clicar).
                $menu->url(
                    url('/fiscal/nfe'),
                    'Notas Fiscais',
                    [
                        'icon'   => 'fa fas fa-receipt',
                        'style'  => 'background-color:' . $background_color,
                        'active' => $is_fiscal && in_array(request()->segment(2), [null, 'nfe'], true),
                        'group'  => 'fiscal',
                    ]
                )->order(95);
            }

            if ($ver_nfse) {
                // Entry 1b — Notas de serviço (Fiscal/Nfse.tsx — sub-página 3). Mesma ordem das
                // Notas Fiscais: as duas notas de saída lado a lado, antes da Manifestação.
                $menu->url(
                    url('/fiscal/nfse'),
                    'Notas de serviço',
                    [
                        'icon'   => 'fa fas fa-file-invoice',
                        'style'  => 'background-color:' . $background_color,
                        'active' => $is_fiscal && request()->segment(2) === 'nfse',
                        'group'  => 'fiscal',
                    ]
                )->order(95);
            }

            if ($ver_dfe) {
                // Entry 2 — Manifestação DF-e (Fiscal/Dfe.tsx — sub-página 4)
                // Pré-2026-05-25 apontava pra /nfe-brasil/manifestacao (legacy NfeBrasil).
                // Consolidado pra /fiscal/dfe canon (com 4 botões via ManifestacaoService).
                $menu->url(
                    url('/fiscal/dfe'),
                    'Manifestação',
                    [
                        'icon'   => 'fa fas fa-inbox',
                        'style'  => 'background-color:' . $background_color,
                        'active' => $is_fiscal && request()->segment(2) === 'dfe',
                        'group'  => 'fiscal',
                    ]
                )->order(96);
            }

            if ($ver_config) {
                // Entry 3 — Certificado A1 (Fiscal/Config.tsx — sub-página 6)
                // Pré-2026-05-25 apontava pra /nfe-brasil/configuracao/certificado.
                // Consolidado pra /fiscal/config canon (read-only + link Editar → NfeBrasil
                // pra upload cert — fluxo permanece em NfeBrasil canon).
                $menu->url(
                    url('/fiscal/config'),
                    'Certificado',
                    [
                        'icon'   => 'fa fas fa-shield-alt',
                        'style'  => 'background-color:' . $background_color,
                        'active' => $is_fiscal && request()->segment(2) === 'config',
                        'group'  => 'fiscal',
                    ]
                )->order(97);
            }

            if ($ver_tributacao) {
                // Entry 4 — Tributação (NfeBrasil/Tributacao/Index.tsx): regras por NCM,
                // configuração padrão, naturezas de operação e simulador. A rota mora no
                // NfeBrasil e exige o mesmo pacote `fiscal_module` (FiscalLiberado).
                $menu->url(
                    url('/nfe-brasil/tributacao'),
                    'Tributação',
                    [
                        'icon'   => 'fa fas fa-percent',
                        'style'  => 'background-color:' . $background_color,
                        'active' => request()->segment(1) === 'nfe-brasil' && request()->segment(2) === 'tributacao',
                        'group'  => 'fiscal',
                    ]
                )->order(98);
            }

            if ($ver_das) {
                // Entry 5 — Apuração do DAS (Fiscal/Das.tsx · US-FISCAL-030). Mesmo gate da rota:
                // fiscal.access (já exigido no topo) + a flag da empresa; sem a flag a rota dá 404,
                // então o item também some.
                $menu->url(
                    url('/fiscal/das'),
                    'Apuração do DAS',
                    [
                        'icon'   => 'fa fas fa-calculator',
                        'style'  => 'background-color:' . $background_color,
                        'active' => $is_fiscal && request()->segment(2) === 'das',
                        'group'  => 'fiscal',
                    ]
                )->order(99);
            }
        });
    }
}

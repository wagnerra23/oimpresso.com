<?php

namespace Modules\Fiscal\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Modules\Fiscal\Http\Controllers\DasController;
use Modules\Fiscal\Http\Controllers\TransporteController;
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

        //   /fiscal/transporte → TransporteController::index → fiscal.access + flag da empresa
        //     (US-FISCAL-029; desligada → 404, então a aba também some)
        $ver_transporte = (bool) app(FeatureFlagService::class)->isOn(
            TransporteController::FLAG,
            ['business_id' => (int) session('user.business_id')]
        );

        $ver_sped = $pode('fiscal.sped.export');

        // [W] 2026-12-21: "Fiscal vira uma entrada só com abas" — como no protótipo (`data.jsx`,
        // grupo FISCAL: uma entrada "Fiscal" e as sub-telas como abas). Até aqui eram seis itens
        // soltos (Notas Fiscais · Notas de serviço · Manifestação · Certificado · Tributação ·
        // Apuração do DAS). Revê a sidebar flat de 2026-05-25/26.
        //
        // A entrada aponta para o painel /fiscal (CockpitController exige só fiscal.access, já
        // conferido acima), que também é a 1ª aba da barra das telas (`FX_PAGES`). Cada aba leva a
        // permissão do `abort(403)` do controller dela — a regra de não mostrar link que dá 403
        // segue (auditoria Fiscal 2026-11-05, lote 1.2). Sem nenhuma aba, a entrada não existe.
        // Rótulos e ordem: os das abas da sidebar no protótipo (`data.jsx`, ghosts de "fiscal"). A barra
        // dentro das telas segue `FX_PAGES` (`fiscal-page.jsx` → FX_TABS) e não muda aqui.
        $abas = array_values(array_filter([
            $ver_notas ? ['key' => 'nfe', 'label' => 'NF-e · NFC-e', 'href' => '/fiscal/nfe'] : null,
            $ver_nfse ? ['key' => 'nfse', 'label' => 'NFS-e', 'href' => '/fiscal/nfse'] : null,
            $ver_transporte ? ['key' => 'transporte', 'label' => 'MDF-e · CT-e', 'href' => '/fiscal/transporte'] : null,
            //   /fiscal/rascunhos → RascunhosController → fiscal.nfe.view + chave da loja (desligada → 404)
            $ver_notas && RascunhosController::ligada((int) session('user.business_id')) ? ['key' => 'rascunhos', 'label' => 'Notas a transmitir', 'href' => '/fiscal/rascunhos'] : null,
            //   /fiscal/eventos → EventosController → fiscal.nfe.view
            $ver_notas ? ['key' => 'fiscal_eventos', 'label' => 'Eventos', 'href' => '/fiscal/eventos'] : null,
            $ver_dfe ? ['key' => 'dfe', 'label' => 'Manifesto DF-e', 'href' => '/fiscal/dfe'] : null,
            $ver_config ? ['key' => 'fiscal_config', 'label' => 'Certificado e configuração', 'href' => '/fiscal/config'] : null,
            // A tela da Tributação mora no NfeBrasil e exige o mesmo pacote `fiscal_module`.
            $ver_tributacao ? ['key' => 'fiscal_tributacao', 'label' => 'Tributação', 'href' => '/nfe-brasil/tributacao'] : null,
            //   /fiscal/sped → SpedController → fiscal.sped.export
            $ver_sped ? ['key' => 'sped', 'label' => 'SPED e livros', 'href' => '/fiscal/sped'] : null,
            // Sem a flag da empresa a rota do DAS dá 404, então a aba também some.
            $ver_das ? ['key' => 'das', 'label' => 'Apuração do DAS', 'href' => '/fiscal/das'] : null,
        ]));

        if ($abas === []) {
            return;
        }

        $ativo = $is_fiscal
            || (request()->segment(1) === 'nfe-brasil' && request()->segment(2) === 'tributacao');

        Menu::modify('admin-sidebar-menu', function ($menu) use ($background_color, $ativo, $abas) {
            $menu->url(
                url('/fiscal'),
                'Fiscal',
                [
                    'icon'   => 'fa fas fa-receipt',
                    'style'  => 'background-color:' . $background_color,
                    'active' => $ativo,
                    'group'  => 'fiscal',
                    'ghosts' => $abas,
                ]
            )->order(95);
        });
    }
}

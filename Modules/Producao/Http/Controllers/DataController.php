<?php

namespace Modules\Producao\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * DataController — Modules/Producao (ADR 0431).
 *
 * Convenção UltimatePOS: `superadmin_package` e `user_permissions` são lidos nas
 * telas de Pacotes e de Papéis; `modifyAdminMenu` roda a cada request da sidebar.
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca
 * por `if ($business_id === N)` no código — Tier 0 pareado com o `business_id`
 * global scope ({@see memory/proibicoes.md}).
 */
class DataController extends Controller
{
    /**
     * `default => false`: Produção é add-on contratado. O piloto (biz=1, D-PILOTO)
     * entra marcando o pacote, não por código.
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'producao_module',
                'label'   => 'Modulo Producao (PCP)',
                'default' => false,
            ],
        ];
    }

    /**
     * As duas últimas foram aprovadas por [W] em 2026-10-15 (D-PERM). Sem
     * `producao.desempenho.ver`, produtividade só aparece por setor, nunca por
     * pessoa (UC-PCV-27).
     */
    public function user_permissions(): array
    {
        return [
            [
                'value'   => 'producao.access',
                'label'   => 'Producao: acessar o modulo',
                'default' => false,
            ],
            [
                'value'   => 'producao.etapa.mover',
                'label'   => 'Producao: mover etapa da OS no quadro',
                'default' => false,
            ],
            [
                'value'   => 'producao.desempenho.ver',
                'label'   => 'Producao: ver produtividade por pessoa',
                'default' => false,
            ],
        ];
    }

    /**
     * Item da sidebar desde a thread 03 (primeiras telas: Roteiros e Postos). Três camadas,
     * como o golden do Arquivos: pacote `producao_module` → permissão `producao.access` → item.
     * O item apontava para Roteiros até o Painel existir; desde a thread 06 (2026-10-21) abre o Painel,
     * que é a vista inicial do protótipo (`producao-cv-page.jsx`, VISTAS[0]).
     */
    public function modifyAdminMenu(): void
    {
        // Pelo container (era `new`): o mesmo objeto de antes, e o teste do menu troca só o pacote (sem banco).
        $module_util = app(ModuleUtil::class);

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('Producao');
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled = (bool) $module_util->hasThePermissionInSubscription($business_id, 'producao_module', 'superadmin_package');
        }

        if (! $is_enabled || ! (auth()->user()->can('superadmin') || auth()->user()->can('producao.access'))) {
            return;
        }

        $segmento_ativo = request()->segment(1) === 'producao';
        $no_relatorio = $segmento_ativo && request()->segment(2) === 'relatorios';
        $ve_custo = auth()->user()->can('superadmin') || auth()->user()->can('producao.desempenho.ver');

        Menu::modify('admin-sidebar-menu', function ($menu) use ($segmento_ativo, $no_relatorio, $ve_custo) {
            $menu->url(url('/producao/painel'), 'Painel de produção', [
                'icon' => 'fa fa-industry',
                'active' => $segmento_ativo && ! $no_relatorio,
                // [W] 2026-10-19: Produção fica no grupo PRODUÇÃO do sidebar. Sem `group`
                // o label 'Produção' casava a whitelist de CADASTRO (Sidebar.tsx).
                'group' => 'producao',
                // [W] 2026-12-03 ("pode colocar no menu"): as abas da Produção (ADR 0180 · 0182),
                // na mesma ordem de `ProducaoAbas.tsx`. Quadro, Linha, Roteiros e Postos não
                // tinham caminho no menu — só pelas abas de dentro do Painel.
                'ghosts' => [
                    ['key' => 'painel',   'label' => 'Painel',             'href' => '/producao/painel',   'icon' => 'layout-dashboard'],
                    ['key' => 'quadro',   'label' => 'Quadro',             'href' => '/producao/quadro',   'icon' => 'kanban'],
                    ['key' => 'linha',    'label' => 'Linha do tempo',     'href' => '/producao/linha',    'icon' => 'gantt-chart'],
                    ['key' => 'pessoas',  'label' => 'Pessoas',            'href' => '/producao/pessoas',  'icon' => 'users'],
                    ['key' => 'tarefas',  'label' => 'Tarefas',            'href' => '/producao/tarefas',  'icon' => 'list-checks'],
                    ['key' => 'roteiros', 'label' => 'Roteiros',           'href' => '/producao/roteiros', 'icon' => 'route'],
                    ['key' => 'postos',   'label' => 'Postos e cadastros', 'href' => '/producao/postos',   'icon' => 'factory'],
                    // Onda E (2026-12-14) · UC-PCAPA-07: o celular do operador não tinha caminho no menu (só o
                    // endereço digitado ou o QR). Fica fora de ProducaoAbas: é a tela do operador, não uma vista do PCP.
                    ['key' => 'apontamento', 'label' => 'Apontamento (celular)', 'href' => '/producao/apontamento', 'icon' => 'clock'],
                ],
            ]);
            // US-REL-003 — relatório de custo: só para quem vê custo na Produção (D6, [W] 2026-12-03).
            if ($ve_custo) {
                $menu->url(url('/producao/relatorios/lucro-por-os'), 'Lucro por OS', [
                    'icon' => 'fa fa-chart-line',
                    'active' => $no_relatorio,
                    'group' => 'producao',
                ]);
            }
        });
    }
}

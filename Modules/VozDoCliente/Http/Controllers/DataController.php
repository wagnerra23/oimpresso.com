<?php

namespace Modules\VozDoCliente\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Menu;
use Modules\VozDoCliente\Entities\Sinal;

/**
 * DataController — Modules/VozDoCliente.
 *
 * Convenção UltimatePOS: o middleware AdminSidebarMenu chama
 * `modifyAdminMenu` a cada request da sidebar admin; `superadmin_package` e
 * `user_permissions` são lidos nas telas de Pacotes e de Papéis.
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel),
 * nunca por `if ($business_id === N)` no código — Tier 0 pareado com o
 * `business_id` global scope ({@see memory/proibicoes.md}).
 */
class DataController extends Controller
{
    /**
     * `default => false`: Voz do Cliente é add-on VENDÁVEL, não capacidade
     * incluída no núcleo. Business só passa a ter depois de contratar — e a
     * ativação é marcar aqui + "Atualizar inscrições existentes".
     */
    public function superadmin_package(): array
    {
        return [
            [
                'name'    => 'vozdocliente_module',
                'label'   => 'Modulo Voz do Cliente (canal de sinal + triagem)',
                'default' => false,
            ],
        ];
    }

    public function user_permissions(): array
    {
        return [
            [
                'value'   => 'vozdocliente.reportar',
                'label'   => 'Voz do Cliente: relatar um problema',
                'default' => true,
            ],
            [
                'value'   => 'vozdocliente.triar',
                'label'   => 'Voz do Cliente: ver a caixa e triar sinais',
                'default' => false,
            ],
        ];
    }

    public function modifyAdminMenu(): void
    {
        $superadmin = auth()->user()->can('superadmin');
        $abas = self::abas($this->veEntrada($superadmin));
        if ($abas === []) {
            return;
        }

        // [W] 2026-12-22: "o módulo Forja vai se tornar Chamados" (ADR 0507). Um item só, com as
        // abas do caminho do chamado. O superadmin e a equipe o veem em PLATAFORMA; quem só tria os
        // chamados da própria empresa segue em SISTEMA.
        $daEquipe = $superadmin || count($abas) > 1;
        $temEntrada = $abas[0]['key'] === 'entrada';
        $ativo = request()->segment(1) === 'voz-do-cliente'
            || (request()->segment(1) === 'forja' && request()->segment(2) !== 'motor');

        // `url()` literal, NÃO `action([Controller::class, 'index'])`: este método
        // roda em TODA request da sidebar, e `action()` lança se a rota não
        // resolver (módulo desabilitado, cache de rota velho) — derrubaria o app
        // inteiro, não só o menu. Espelha Modules/Auditoria.
        //
        // Label PT-BR literal: LegacyMenuAdapter lê a string crua e NÃO resolve
        // __('alias::file.key') — chave de tradução aqui sai crua em produção.
        Menu::modify('admin-sidebar-menu', function ($menu) use ($ativo, $abas, $daEquipe, $temEntrada, $superadmin) {
            $menu->url(url($abas[0]['href']), 'Chamados', [
                'icon'   => 'fa fa-comment',
                'active' => $ativo,
                // Em SISTEMA fica entre "Fluxos e regras" e "Usuários", como no protótipo
                // `data.jsx` ([W] 2026-12-11). Sem `group`, o label não está na lista de
                // fallback do Sidebar.tsx e o item caía em MAIS.
                'group'  => $daEquipe ? 'plataforma' : 'sistema',
                'pendentes' => $temEntrada ? $this->pendentesDeTriagem($superadmin) : 0,
            ] + (count($abas) > 1 ? ['ghosts' => $abas] : []));
        });
    }

    /**
     * As abas do módulo Chamados para o usuário da sessão, na ordem do caminho do chamado (ADR 0507).
     * O sidebar e as telas (`ModuleTabs`) leem esta mesma lista. Cada aba usa a permissão que a
     * própria tela exige, para nenhuma responder 403 no clique.
     *
     * @return list<array{key: string, label: string, href: string}>
     */
    public static function abas(bool $veEntrada): array
    {
        $user = auth()->user();
        $equipe = $user->can('jana.mcp.usage.all') && Route::has('forja.aprovacoes.index');

        return array_values(array_filter([
            $veEntrada ? ['key' => 'entrada', 'label' => 'Entrada', 'href' => '/voz-do-cliente'] : null,
            $equipe ? ['key' => 'aprovar', 'label' => 'Aprovar', 'href' => '/forja/aprovacoes'] : null,
            $equipe ? ['key' => 'andamento', 'label' => 'Em andamento', 'href' => '/forja/trabalho'] : null,
            $equipe ? ['key' => 'concluidos', 'label' => 'Concluídos', 'href' => '/forja/changelog'] : null,
            $equipe && $user->can('jana.mcp.tasks.read') ? ['key' => 'planejamento', 'label' => 'Planejamento', 'href' => '/forja/roadmap-gantt'] : null,
            $equipe && $user->can('superadmin') ? ['key' => 'tecnico', 'label' => 'Técnico', 'href' => '/forja/saude'] : null,
        ]));
    }

    /** Quem tria enxerga a Entrada; quem apenas relata usa o botão da própria tela. */
    private function veEntrada(bool $superadmin): bool
    {
        $module_util = new ModuleUtil();
        if ($superadmin) {
            return (bool) $module_util->isModuleInstalled('VozDoCliente');
        }

        return auth()->user()->can('vozdocliente.triar') && $module_util->hasThePermissionInSubscription(
            session()->get('user.business_id'), 'vozdocliente_module', 'superadmin_package'
        );
    }

    /** Chamados sem triagem, o número ao lado do item. A mesma conta que a caixa mostra para a pessoa. */
    private function pendentesDeTriagem(bool $superadmin): int
    {
        try {
            // SUPERADMIN: fila única de todas as empresas, como na caixa (decisão [W] 2026-12-11).
            $chamados = $superadmin
                ? Sinal::withoutGlobalScope('business_id')
                : Sinal::query()->where('voz_sinais.business_id', (int) session('user.business_id'));

            return $chamados->where('voz_sinais.status', Sinal::STATUS_PENDENTE)->count();
        } catch (\Throwable $e) {
            report($e);

            return 0; // sem o número, o menu abre normalmente
        }
    }
}

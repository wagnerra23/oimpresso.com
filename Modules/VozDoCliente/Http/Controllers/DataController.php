<?php

namespace Modules\VozDoCliente\Http\Controllers;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento;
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
    /** Nome do item no menu; o front acha as abas por ele (`resources/js/Lib/abas-chamados.ts`). */
    public const ITEM_EQUIPE = 'Equipe';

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
        $veChamados = $this->veChamados($superadmin);
        $equipe = self::abasDaEquipe();
        if (! $veChamados && $equipe === []) {
            return;
        }

        // [W] 2026-12-22: "acho que precisa separar melhor os assuntos" (ADR 0507). Dois itens: Chamados
        // é o que os clientes relataram; Equipe é o trabalho de dentro (o que era a Forja). A parte
        // técnica é da Manutenção (Superadmin) e a decisão do dono, do canal Chamados da Jana.
        // O superadmin e a equipe veem Chamados em PLATAFORMA; quem só tria a própria empresa, em SISTEMA.
        $emPlataforma = $superadmin || $equipe !== [];
        $naEquipe = request()->segment(1) === 'forja'
            && ! in_array(request()->segment(2), ['motor', 'saude', 'mcp', 'integrador', 'handoffs'], true);

        // `url()` literal, NÃO `action([Controller::class, 'index'])`: este método
        // roda em TODA request da sidebar, e `action()` lança se a rota não
        // resolver (módulo desabilitado, cache de rota velho) — derrubaria o app
        // inteiro, não só o menu. Espelha Modules/Auditoria.
        //
        // Label PT-BR literal: LegacyMenuAdapter lê a string crua e NÃO resolve
        // __('alias::file.key') — chave de tradução aqui sai crua em produção.
        Menu::modify('admin-sidebar-menu', function ($menu) use ($veChamados, $equipe, $emPlataforma, $naEquipe, $superadmin) {
            if ($equipe !== []) {
                $menu->url(url('/forja/trabalho'), self::ITEM_EQUIPE, [
                    'icon' => 'fa fa-users', 'active' => $naEquipe, 'group' => 'plataforma', 'ghosts' => $equipe,
                ]);
            }
            if (! $veChamados) {
                return;
            }
            $menu->url(url('/voz-do-cliente'), 'Chamados', [
                'icon'   => 'fa fa-comment',
                'active' => request()->segment(1) === 'voz-do-cliente',
                // Em SISTEMA fica entre "Fluxos e regras" e "Usuários", como no protótipo
                // `data.jsx` ([W] 2026-12-11). Sem `group`, o label não está na lista de
                // fallback do Sidebar.tsx e o item caía em MAIS.
                'group'  => $emPlataforma ? 'plataforma' : 'sistema',
                'pendentes' => $this->pendentesDeTriagem($superadmin),
            ]);
        });
    }

    /**
     * As abas da Equipe para o usuário da sessão (ADR 0507). O sidebar e as telas (`ForjaHub`) leem esta
     * mesma lista. Cada aba usa a permissão que a própria tela exige, para nenhuma responder 403 no clique.
     *
     * @return list<array{key: string, label: string, href: string}>
     */
    public static function abasDaEquipe(): array
    {
        $user = auth()->user();
        if (! $user->can('jana.mcp.usage.all') || ! Route::has('forja.trabalho')) {
            return [];
        }

        return array_values(array_filter([
            ['key' => 'lista', 'label' => 'Lista', 'href' => '/forja/trabalho'],
            ['key' => 'quadro', 'label' => 'Quadro', 'href' => '/forja/trabalho?visao=quadro'],
            $user->can('jana.mcp.tasks.read') ? ['key' => 'planejamento', 'label' => 'Planejamento', 'href' => '/forja/roadmap-gantt'] : null,
            ['key' => 'entregas', 'label' => 'Entregas', 'href' => '/forja/changelog'],
            // Fora de config/core_topnavs.php de propósito: esta só existe com alguma função ligada (US-FORJA-030),
            // e o config vale sempre. Quem prova que ela aparece e some é o UC-DEV-111.
            RecursosDoDesenvolvimento::abaDaEquipe(),
        ]));
    }

    /** Quem tria enxerga Chamados; quem apenas relata usa o botão da própria tela. */
    private function veChamados(bool $superadmin): bool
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

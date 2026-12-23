<?php

namespace Modules\VozDoCliente\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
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
        $module_util = new ModuleUtil();

        if (auth()->user()->can('superadmin')) {
            $is_enabled = $module_util->isModuleInstalled('VozDoCliente');
        } else {
            $business_id = session()->get('user.business_id');
            $is_enabled  = (bool) $module_util->hasThePermissionInSubscription(
                $business_id,
                'vozdocliente_module',
                'superadmin_package'
            );
        }

        if (! $is_enabled) {
            return;
        }

        // Só quem tria enxerga a caixa no menu. Quem apenas relata usa o atalho
        // da própria tela (a rota de gravação), não precisa de item de sidebar.
        $pode_triar = auth()->user()->can('superadmin')
            || auth()->user()->can('vozdocliente.triar');

        if (! $pode_triar) {
            return;
        }

        // [W] 2026-12-22: "Chamados" (o nome da ADR 0495). Para o superadmin o item fica em PLATAFORMA,
        // abaixo de Clientes, com a fila de todas as empresas; quem só tria segue em SISTEMA.
        $superadmin = auth()->user()->can('superadmin');
        $pendentes = $this->pendentesDeTriagem($superadmin);

        $segmento_ativo = request()->segment(1) === 'voz-do-cliente';

        // `url()` literal, NÃO `action([Controller::class, 'index'])`: este método
        // roda em TODA request da sidebar, e `action()` lança se a rota não
        // resolver (módulo desabilitado, cache de rota velho) — derrubaria o app
        // inteiro, não só o menu. Espelha Modules/Auditoria.
        //
        // Label PT-BR literal: LegacyMenuAdapter lê a string crua e NÃO resolve
        // __('alias::file.key') — chave de tradução aqui sai crua em produção.
        Menu::modify('admin-sidebar-menu', function ($menu) use ($segmento_ativo, $superadmin, $pendentes) {
            $menu->url(url('/voz-do-cliente'), 'Chamados', [
                'icon'   => 'fa fa-comment',
                'active' => $segmento_ativo,
                // Em SISTEMA fica entre "Fluxos e regras" e "Usuários", como no protótipo
                // `data.jsx` ([W] 2026-12-11). Sem `group`, o label não está na lista de
                // fallback do Sidebar.tsx e o item caía em MAIS.
                'group'  => $superadmin ? 'plataforma' : 'sistema',
                'pendentes' => $pendentes,
            ]);
        });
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

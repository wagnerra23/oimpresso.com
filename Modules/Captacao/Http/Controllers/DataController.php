<?php

namespace Modules\Captacao\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Captacao\Services\CaptacaoAcesso;

/**
 * DataController — Modules/Captacao (ADR 0452).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). O dropdown "Captação" nasce na onda 2 com
 * projetos e fontes; aportes (onda 3) e emendas (US-CAPT-006) entram nele, e a prestação de contas (onda 4) fecha a lista.
 */
class DataController extends Controller
{
    public const PACOTE = CaptacaoAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Captacao (projetos de captacao de recursos)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => CaptacaoAcesso::PERMISSAO, 'label' => 'Captacao: acessar o modulo', 'default' => false],
            ['value' => CaptacaoAcesso::PERMISSAO_EDITAR, 'label' => 'Captacao: cadastrar projetos, fontes, aportes e comprovantes', 'default' => false],
        ];
    }

    /**
     * Dropdown "Captação". A mesma regra do middleware das rotas ({@see CaptacaoAcesso::liberado}),
     * para menu e rota nunca discordarem.
     */
    public function modifyAdminMenu(): void
    {
        if (! app(CaptacaoAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        $ativo = request()->segment(1) === 'captacao';

        Menu::modify('admin-sidebar-menu', function ($menu) use ($ativo) {
            $menu->dropdown('Captação', function ($sub) {
                // onda 2 · US-CAPT-002
                $sub->url(url('/captacao/projetos'), 'Projetos', [
                    'icon' => 'fa fa-folder-open',
                    'active' => request()->segment(1) === 'captacao' && request()->segment(2) === 'projetos',
                ]);
                $sub->url(url('/captacao/fontes'), 'Fontes de recurso', [
                    'icon' => 'fa fa-landmark',
                    'active' => request()->segment(1) === 'captacao' && request()->segment(2) === 'fontes',
                ]);                // onda 3 · US-CAPT-003
                $sub->url(url('/captacao/aportes'), 'Aportes', [
                    'icon' => 'fa fa-donate',
                    'active' => request()->segment(1) === 'captacao' && request()->segment(2) === 'aportes',
                ]);
                // US-CAPT-006
                $sub->url(url('/captacao/emendas'), 'Emendas parlamentares', [
                    'icon' => 'fa fa-file-signature',
                    'active' => request()->segment(1) === 'captacao' && request()->segment(2) === 'emendas',
                ]);
                // onda 4 · US-CAPT-004
                $sub->url(url('/captacao/prestacao'), 'Prestação de contas', [
                    'icon' => 'fa fa-file-invoice-dollar',
                    'active' => request()->segment(1) === 'captacao' && request()->segment(2) === 'prestacao',
                ]);
            }, [
                'icon' => 'fa fa-hand-holding-usd',
                'active' => $ativo,
                // [W] 2026-12-01 (lote S1 · ADR 0462): grupo REDE do sidebar.
                'group' => 'rede',
            ]);
        });
    }
}

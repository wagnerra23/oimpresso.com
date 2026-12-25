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
        // ADR 0504 onda 3: o catálogo comum de editais é tela da plataforma. A aba só aparece para
        // superadmin, a mesma regra da rota (`can:superadmin`); para o resto, não existe.
        $plataforma = (bool) auth()->user()?->can('superadmin');

        Menu::modify('admin-sidebar-menu', function ($menu) use ($ativo, $plataforma) {
            // ADR 0470 ([W] 2026-12-02): Captação é UM link + `ghosts`, no molde do Fisio (ADR 0182 ·
            // 0418). As abas de toda tela da Captação (`CaptacaoHeader` → `ModuleTabs`) saem desta
            // lista: menu e abas têm uma fonte só. Ordem do protótipo aprovado (CaptProjetos.dc.html).
            $menu->url(url('/captacao/projetos'), 'Captação', [
                'icon' => 'fa fa-hand-holding-usd',
                'active' => $ativo,
                // [W] 2026-12-01 (lote S1 · ADR 0462): grupo do sidebar (rótulo ASSOCIAÇÃO desde a ADR 0470).
                'group' => 'rede',
                'primary' => ['label' => 'Novo projeto', 'href' => '/captacao/projetos?novo=1', 'acao' => 'criar'],
                'ghosts' => [
                    ['key' => 'projetos',  'label' => 'Projetos',            'href' => '/captacao/projetos',  'icon' => 'folder-open'],
                    ['key' => 'fontes',    'label' => 'Fontes',              'href' => '/captacao/fontes',    'icon' => 'landmark'],
                    ['key' => 'emendas',   'label' => 'Emendas',             'href' => '/captacao/emendas',   'icon' => 'file-signature'],
                    ['key' => 'aportes',   'label' => 'Aportes',             'href' => '/captacao/aportes',   'icon' => 'hand-coins'],
                    ['key' => 'prestacao', 'label' => 'Prestação de contas', 'href' => '/captacao/prestacao', 'icon' => 'file-check'],
                    ['key' => 'gestao',    'label' => 'Gestão',              'href' => '/captacao/gestao',    'icon' => 'landmark'],
                    ...($plataforma ? [['key' => 'editais', 'label' => 'Catálogo de editais', 'href' => '/captacao/editais', 'icon' => 'library']] : []),
                ],
            ]);
        });
    }
}

<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Associacoes\Services\AssociacoesAcesso;

/**
 * DataController — Modules/Associacoes (ADR 0451).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). O dropdown "Associações" nasce na onda 3
 * com a lista de associações; as ondas 4 e 5 acrescentam uma linha cada dentro dele.
 *
 * Papéis (ADR 0469, sem papel de rede): cada associação é uma empresa e quem tem
 * `associacoes.access` nela vê a própria associação. A permissão `associacoes.rede` saiu: só o
 * superadmin (a plataforma) vê o agregado de todas, no "Painel da plataforma". A regra mora em
 * {@see AssociacoesAcesso}, usada por menu, rota e lista.
 */
class DataController extends Controller
{
    public const PACOTE = AssociacoesAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Associacoes (rede de associacoes)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => 'associacoes.access', 'label' => 'Associacoes: acessar o modulo', 'default' => false],
            ['value' => 'associacoes.editar', 'label' => 'Associacoes: cadastrar associacoes, documentos e associadas', 'default' => false],
        ];
    }

    /**
     * Dropdown "Associações". A mesma regra do middleware das rotas ({@see AssociacoesAcesso::liberado}),
     * para menu e rota nunca discordarem. A onda 3 (US-ASSOC-002) é dona do dropdown e acrescenta
     * as linhas dela; a onda 4 (US-ASSOC-003) é dona só da linha "Associadas".
     */
    public function modifyAdminMenu(): void
    {
        // Mesma regra de rota e lista (AssociacoesAcesso): pacote + `associacoes.access`.
        if (! app(AssociacoesAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        $ativo = request()->segment(1) === 'associacoes';

        // Superadmin fora da empresa de uma associação = a plataforma (ADR 0469).
        $plataforma = app(AssociacoesAcesso::class)->vePlataforma(auth()->user());

        Menu::modify('admin-sidebar-menu', function ($menu) use ($ativo, $plataforma) {
            $menu->dropdown('Associações', function ($sub) use ($plataforma) {
                // onda 3 · US-ASSOC-002
                $sub->url(url('/associacoes/lista'), 'Associações', [
                    'icon' => 'fa fa-sitemap',
                    'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'lista',
                ]);
                // onda 4 · US-ASSOC-003
                $sub->url(url('/associacoes/associadas'), 'Associadas', [
                    'icon' => 'fa fa-users',
                    'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'associadas',
                ]);
                // onda 5 · US-ASSOC-004: o painel da associação (a plataforma tem o dela, abaixo).
                if (! $plataforma) {
                    $sub->url(url('/associacoes'), 'Painel', [
                        'icon' => 'fa fa-tachometer-alt',
                        'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === null,
                    ]);
                }
                // Plataforma ([W] 2026-12-02 · ADR 0469): só o superadmin fora da empresa de uma
                // associação — painel agregado, dossiê, leis, mapeamento e empresas das associações.
                if ($plataforma) {
                    $sub->url(url('/associacoes/plataforma'), 'Painel da plataforma', [
                        'icon' => 'fa fa-globe-americas',
                        'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'plataforma',
                    ]);
                    $sub->url(url('/associacoes/leis'), 'Biblioteca de leis', [
                        'icon' => 'fa fa-balance-scale',
                        'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'leis',
                    ]);
                    $sub->url(url('/associacoes/mapa'), 'Mapeamento e tarefas', [
                        'icon' => 'fa fa-map-marked-alt',
                        'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'mapa',
                    ]);
                    // T1 · ADR 0464 · US-ASSOC-006: empresa de cada associação (só a plataforma).
                    $sub->url(url('/associacoes/empresas'), 'Empresas das associações', [
                        'icon' => 'fa fa-building',
                        'active' => request()->segment(1) === 'associacoes' && request()->segment(2) === 'empresas',
                    ]);
                }
            }, [
                'icon' => 'fa fa-hands-helping',
                'active' => $ativo,
                // [W] 2026-12-01 (lote S1 · ADR 0462): grupo de key `rede`, rótulo ASSOCIAÇÃO desde a ADR 0469.
                'group' => 'rede',
            ]);
        });
    }
}

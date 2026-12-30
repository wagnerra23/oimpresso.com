<?php

namespace Modules\Associacoes\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use Illuminate\Routing\Controller;
use Menu;
use Modules\Associacoes\Services\AlimentosDoados;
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
            // ADR 0475 (U1) · ADR 0479: marcado no pacote, a empresa vê o espaço da associação (só Início,
            // Associados, Saúde, Direitos, Captação e Associação — até 6 itens; Documentos e Mensalidades
            // nas abas de Associação; o Jurídico entra por Direitos).
            ['name' => 'espaco_associacao', 'label' => 'Espaco da associacao (menu so da associacao, sem Vendas/Fiscal/Estoque)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => 'associacoes.access', 'label' => 'Associacoes: acessar o modulo', 'default' => false],
            ['value' => 'associacoes.editar', 'label' => 'Associacoes: cadastrar associacoes, documentos e associadas', 'default' => false],
            ['value' => AlimentosDoados::PERMISSAO, 'label' => 'Associacoes: receber alimentos doados e ver o estoque deles', 'default' => false],
            ['value' => AlimentosDoados::PERMISSAO_FAMILIAS, 'label' => 'Associacoes: montar cestas, ver as famílias atendidas e entregar', 'default' => false],
            ['value' => AlimentosDoados::PERMISSAO_AUTORIZAR, 'label' => 'Associacoes: autorizar a segunda cesta no mesmo mês', 'default' => false],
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
            // ADR 0470 D6 ([W] 2026-12-02, canvas aprovado): "Associação" é UM link + `ghosts`, no
            // molde do Fisio (ADR 0182 · 0418). As abas de toda tela da Associação (AssociacaoHeader →
            // ModuleTabs) saem desta lista: menu e abas têm uma fonte só. Cada associação é uma
            // empresa (ADR 0470 D0), então nenhuma aba pede id de associação.
            $abas = [
                ['key' => 'painel',       'label' => 'Painel',                 'href' => '/associacoes',              'icon' => 'layout-dashboard'],
                ['key' => 'associadas',   'label' => 'Associados',             'href' => '/associacoes/associadas',   'icon' => 'users'],
                // [W] 2026-12-03 ("pode colocar no menu"): telas que só se abriam por botão de outra tela.
                ['key' => 'importar',     'label' => 'Importar associados',    'href' => '/associacoes/associados/importar',   'icon' => 'upload'],
                ['key' => 'mensalidades', 'label' => 'Mensalidades',           'href' => '/associacoes/mensalidades', 'icon' => 'wallet'],
                ['key' => 'lembretes',    'label' => 'Lembretes',              'href' => '/associacoes/mensalidades/lembretes', 'icon' => 'bell'],
                // US-ASSOC-035/036 (canvas AssocAtividades · AssocRelatorios): ordem das abas do canvas.
                ['key' => 'atividades',   'label' => 'Atividades',             'href' => '/associacoes/atividades',   'icon' => 'calendar-days'],
                // [W] 2026-12-10 ("pode resolver"): a tela dos parceiros, vouchers e aulas só abria pelo endereço.
                ['key' => 'para-o-associado', 'label' => 'Para o associado', 'href' => '/associacoes/para-o-associado', 'icon' => 'receipt'],
                ['key' => 'assembleias',  'label' => 'Assembleias',            'href' => '/associacoes/assembleias',  'icon' => 'calendar-check'],
                ['key' => 'documentos',   'label' => 'Documentos e diretoria', 'href' => '/associacoes/documentos',   'icon' => 'folder-open'],
                ['key' => 'dossie',       'label' => 'Dossiê',                 'href' => '/associacoes/dossie',       'icon' => 'book-open'],
                ['key' => 'relatorios',   'label' => 'Relatórios',             'href' => '/associacoes/relatorios',   'icon' => 'file-text'],
                // US-ASSOC-060: contas, assembleia, votação, eventos, doações, voluntários, histórico e funções.
                ['key' => 'gestao',       'label' => 'Gestão',                 'href' => '/associacoes/gestao',       'icon' => 'landmark'],
            ];
            // A lista de Mensalidades soma a empresa: quem só vê parte das contas recebe pela ficha do associado (US-FIN-102).
            if (ContasDaPessoa::limitada((int) session('user.business_id'))) {
                $abas = array_values(array_filter($abas, fn (array $x) => $x['key'] !== 'mensalidades'));
            }
            // Plataforma ([W] 2026-12-02 · ADR 0469): só o superadmin fora da empresa de uma
            // associação — painel agregado, lista das fichas, leis, mapeamento e empresas.
            if ($plataforma) {
                $abas = [
                    ['key' => 'plataforma', 'label' => 'Painel da plataforma',     'href' => '/associacoes/plataforma', 'icon' => 'globe'],
                    ['key' => 'lista',      'label' => 'Associações',              'href' => '/associacoes/lista',      'icon' => 'network'],
                    ['key' => 'associadas', 'label' => 'Associados',               'href' => '/associacoes/associadas', 'icon' => 'users'],
                    ['key' => 'leis',       'label' => 'Biblioteca de leis',       'href' => '/associacoes/leis',       'icon' => 'scale'],
                    ['key' => 'mapa',       'label' => 'Entidades',                'href' => '/associacoes/mapa',       'icon' => 'map'],
                    ['key' => 'empresas',   'label' => 'Empresas das associações', 'href' => '/associacoes/empresas',   'icon' => 'building'],
                ];
            }

            $menu->url(url($plataforma ? '/associacoes/plataforma' : '/associacoes'), 'Associação', [
                'icon' => 'fa fa-hands-helping',
                'active' => $ativo,
                // [W] 2026-12-01 (lote S1 · ADR 0462): grupo de key `rede`, rótulo ASSOCIAÇÃO desde a ADR 0469.
                'group' => 'rede',
                'ghosts' => $abas,
            ]);
        });
    }
}

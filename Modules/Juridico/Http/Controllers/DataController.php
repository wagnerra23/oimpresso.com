<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * DataController — Modules/Juridico (ADR 0461 · lote J1).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = JuridicoAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Juridico (caixa de casos autorizados pelo associado, CNIS, procuracao e prazos do advogado da associacao)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => JuridicoAcesso::PERMISSAO, 'label' => 'Juridico: advogado da associacao (ve so os casos que o associado autorizou para ele)', 'default' => false],
            ['value' => JuridicoAcesso::PERMISSAO_AUTORIZAR, 'label' => 'Juridico: registrar e revogar a autorizacao que o associado deu ao advogado escolhido', 'default' => false],
        ];
    }

    /**
     * Item "Jurídico" no grupo REDE (ADR 0180 · ADR 0462). O advogado cai na caixa de casos; quem só registra
     * a escolha do associado cai nas autorizações. A mesma regra do middleware ({@see JuridicoAcesso::liberado}).
     */
    public function modifyAdminMenu(): void
    {
        $acesso = app(JuridicoAcesso::class);
        $user = auth()->user();
        if (! $acesso->liberado($user, session()->get('user.business_id'))) {
            return;
        }
        $url = $acesso->ehAdvogado($user) ? '/juridico' : '/juridico/autorizacoes';

        Menu::modify('admin-sidebar-menu', function ($menu) use ($url) {
            $menu->url(url($url), 'Jurídico', [
                'icon' => 'fa fa-gavel',
                'active' => request()->segment(1) === 'juridico',
                'group' => 'rede',
            ]);
        });
    }
}

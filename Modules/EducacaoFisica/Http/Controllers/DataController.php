<?php

namespace Modules\EducacaoFisica\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso;

/**
 * DataController — Modules/EducacaoFisica (ADR 0461 · lote 7).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = EducacaoFisicaAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Educacao fisica (exercicio para a vida toda da linha de cuidado)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => EducacaoFisicaAcesso::PERMISSAO, 'label' => 'Educacao fisica: acessar o modulo (prescrever exige CREF, ou CREFITO no pilates, na equipe)', 'default' => false],
        ];
    }

    /** Item "Educação física" no grupo SAÚDE (ADR 0462). A mesma regra do middleware ({@see EducacaoFisicaAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(EducacaoFisicaAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/educacao-fisica'), 'Educação física', [
                'icon' => 'fa fa-heartbeat',
                'active' => request()->segment(1) === 'educacao-fisica',
                'group' => 'saude',
            ]);
        });
    }
}

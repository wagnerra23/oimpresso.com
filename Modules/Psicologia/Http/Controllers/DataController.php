<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\Psicologia\Services\PsicologiaAcesso;

/**
 * DataController — Modules/Psicologia (ADR 0461).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão. A permissão
 * abre o módulo; o registro privado continua só do autor ({@see PsicologiaAcesso::registrosVisiveis}).
 */
class DataController extends Controller
{
    public const PACOTE = PsicologiaAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Psicologia (prontuario psicologico com sigilo, linha de cuidado)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => PsicologiaAcesso::PERMISSAO, 'label' => 'Psicologia: acessar o modulo (o registro privado segue so do psicologo autor)', 'default' => false],
        ];
    }

    /** Item "Psicologia" no grupo SAÚDE (ADR 0462). A mesma regra do middleware. */
    public function modifyAdminMenu(): void
    {
        if (! app(PsicologiaAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/psicologia'), 'Psicologia', [
                'icon' => 'fa fa-heartbeat',
                'active' => request()->segment(1) === 'psicologia',
                'group' => 'saude',
            ]);
        });
    }
}
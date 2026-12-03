<?php

namespace Modules\TerapiaOcupacional\Http\Controllers;

use Illuminate\Routing\Controller;
use Menu;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso;

/**
 * DataController — Modules/TerapiaOcupacional (ADR 0461 · lote 8).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Pacote desligado por padrão.
 */
class DataController extends Controller
{
    public const PACOTE = TerapiaOcupacionalAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Terapia ocupacional (prontuario de TO e funcionalidade para o laudo)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => TerapiaOcupacionalAcesso::PERMISSAO, 'label' => 'Terapia ocupacional: acessar o modulo (escrever exige ser terapeuta ocupacional com CREFITO na equipe)', 'default' => false],
        ];
    }

    /** Item "Terapia ocupacional" no grupo SAÚDE (ADR 0462). A mesma regra do middleware ({@see TerapiaOcupacionalAcesso::liberado}). */
    public function modifyAdminMenu(): void
    {
        if (! app(TerapiaOcupacionalAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/terapia-ocupacional'), 'Terapia ocupacional', [
                'icon' => 'fa fa-hand-paper-o',
                'active' => request()->segment(1) === 'terapia-ocupacional',
                'group' => 'saude',
            ]);
        });
    }
}
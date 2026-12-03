<?php

namespace Modules\Clinica\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;
use Modules\Clinica\Services\CriarClinica;
use Modules\Clinica\Services\NiveisDaClinica;

/**
 * DataController — Modules/Clinica (ADR 0474). Pacote do superadmin desligado por padrão; as
 * permissões são as dos 5 níveis (`clinica.niveis`), sem concessão padrão — quem dá é o nível.
 */
class DataController extends Controller
{
    public function superadmin_package(): array
    {
        return [
            ['name' => CriarClinica::PACOTE, 'label' => 'Modulo Clinica (clinica do profissional indicada pelo paciente)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return array_map(
            fn (string $p) => ['value' => $p, 'label' => 'Clinica: '.str_replace(['clinica.', '.'], ['', ' '], $p), 'default' => false],
            NiveisDaClinica::permissoes(),
        );
    }

    /** Itens da clínica no grupo SAÚDE, na mesma regra do middleware ({@see \Modules\Clinica\Http\Middleware\ClinicaLiberada}). */
    public function modifyAdminMenu(): void
    {
        $biz = (int) session()->get('user.business_id');
        $user = auth()->user();
        if ($user === null || $biz <= 0 || ! $user->can('clinica.acesso')
            || ! app(ModuleUtil::class)->hasThePermissionInSubscription($biz, CriarClinica::PACOTE, 'superadmin_package')) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) use ($user) {
            $menu->url(url('/clinica'), 'Hoje', ['icon' => 'fa fa-clinic-medical', 'active' => request()->is('clinica'), 'group' => 'saude']);
            if ($user->can('clinica.agenda')) {
                $menu->url(url('/clinica/agenda'), 'Agenda', ['icon' => 'fa fa-calendar', 'active' => request()->is('clinica/agenda'), 'group' => 'saude']);
            }
            if ($user->can('clinica.equipe')) {
                $menu->url(url('/clinica/equipe'), 'Equipe', ['icon' => 'fa fa-users', 'active' => request()->is('clinica/equipe'), 'group' => 'saude']);
            }
        });
    }
}
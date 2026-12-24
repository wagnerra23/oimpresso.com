<?php

namespace Modules\Clinica\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;
use Modules\Clinica\Services\ClinicaAcesso;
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

    /**
     * Itens do espaço da clínica, na mesma regra do middleware ({@see \Modules\Clinica\Http\Middleware\ClinicaLiberada}).
     * Só na empresa que É uma clínica: lá o ShellMenuBuilder troca o menu pelo do espaço
     * (config/espacos.php) e usa estes endereços como prova de pacote + permissão. Fora dela
     * (ex.: a plataforma com o pacote) os itens caíam na SAÚDE e duplicavam "Pacientes".
     */
    public function modifyAdminMenu(): void
    {
        $biz = (int) session()->get('user.business_id');
        $user = auth()->user();
        if ($user === null || $biz <= 0 || ! $user->can('clinica.acesso')
            || ! app(ModuleUtil::class)->hasThePermissionInSubscription($biz, CriarClinica::PACOTE, 'superadmin_package')
            || ! app(ClinicaAcesso::class)->ehClinica($biz)) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) use ($user) {
            $menu->url(url('/clinica'), 'Hoje', ['icon' => 'fa fa-clinic-medical', 'active' => request()->is('clinica'), 'group' => 'espaco_clinica']);
            if ($user->can('clinica.pacientes.ver')) {
                $menu->url(url('/clinica/pacientes'), 'Pacientes', ['icon' => 'fa fa-user', 'active' => request()->is('clinica/pacientes*'), 'group' => 'espaco_clinica']);
            }
            // PR U2 (U2-04): a agenda da recepção. O "em breve" de /clinica/agenda fica para o pago (o paciente marcar sozinho).
            if ($user->can('clinica.agenda')) {
                $menu->url(url('/clinica/consultas'), 'Agenda', ['icon' => 'fa fa-calendar', 'active' => request()->is('clinica/consultas'), 'group' => 'espaco_clinica']);
            }
            if ($user->can('clinica.equipe')) {
                $menu->url(url('/clinica/equipe'), 'Equipe', ['icon' => 'fa fa-users', 'active' => request()->is('clinica/equipe'), 'group' => 'espaco_clinica']);
            }
            // Números, dinheiro e cadastros. A recepção chega às telas dela pela Agenda, sem item novo no menu.
            if (GestaoController::gere($user)) {
                $menu->url(url('/clinica/gestao'), 'Gestão', ['icon' => 'fa fa-chart-bar', 'active' => request()->is('clinica/gestao*'), 'group' => 'espaco_clinica']);
            }
        });
    }
}
<?php

namespace Modules\NucleoPaciente\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Routing\Controller;
use Menu;

/**
 * Pacote próprio no superadmin (ADR 0459 D1). Pacote e permissão sem concessão padrão. Menu: a caixa
 * de entrada "Históricos recebidos" (US-NP-008), na SAÚDE, com a mesma regra do controller.
 */
class DataController extends Controller
{
    public const PACOTE = 'nucleopaciente_module';

    public const PERMISSAO = 'np.access';

    /** Gerar e revogar convite (US-NP-004); nasce desligada. */
    public const PERM_CONVITE = 'np.convite.criar';

    /** Ver a caixa de entrada e aceitar ou recusar pacote recebido (US-NP-008); nasce desligada. */
    public const PERM_RECEBIMENTO = 'np.recebimento.decidir';

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo NucleoPaciente (historico do paciente em FHIR)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => self::PERMISSAO, 'label' => 'NucleoPaciente: acessar o modulo', 'default' => false],
            ['value' => self::PERM_CONVITE, 'label' => 'NucleoPaciente: gerar e revogar convite de recebimento', 'default' => false],
            ['value' => self::PERM_RECEBIMENTO, 'label' => 'NucleoPaciente: ver a caixa de entrada e aceitar ou recusar historico recebido', 'default' => false],
        ];
    }

    /** "Históricos recebidos" (US-NP-008): pacote da empresa + `np.recebimento.decidir`, como o RecebimentoController. */
    public function modifyAdminMenu(): void
    {
        $biz = (int) session()->get('user.business_id');
        $user = auth()->user();
        if ($user === null || $biz <= 0 || ! $user->can(self::PERM_RECEBIMENTO)
            || ! app(ModuleUtil::class)->hasThePermissionInSubscription($biz, self::PACOTE, 'superadmin_package')) {
            return;
        }

        Menu::modify('admin-sidebar-menu', function ($menu) {
            $menu->url(url('/nucleo-paciente/recebimentos'), 'Históricos recebidos', [
                'icon' => 'fa fa-inbox',
                'active' => request()->segment(1) === 'nucleo-paciente' && request()->segment(2) === 'recebimentos',
                'group' => 'saude',
            ]);
        });
    }
}

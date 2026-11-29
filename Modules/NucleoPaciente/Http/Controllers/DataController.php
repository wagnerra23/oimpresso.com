<?php

namespace Modules\NucleoPaciente\Http\Controllers;

use Illuminate\Routing\Controller;

/**
 * Pacote próprio no superadmin (ADR 0459 D1). Pacote e permissão sem concessão padrão e nenhum
 * item de menu até existir a primeira tela (US-NP-002).
 */
class DataController extends Controller
{
    public const PACOTE = 'nucleopaciente_module';

    public const PERMISSAO = 'np.access';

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
        ];
    }

    public function modifyAdminMenu(): void
    {
    }
}

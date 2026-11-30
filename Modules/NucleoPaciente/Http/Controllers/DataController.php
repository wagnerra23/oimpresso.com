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

    public function modifyAdminMenu(): void
    {
    }
}

<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\DiagnosticoFibro\Services\DfibModos;

/**
 * Pacote próprio, separado do `fisio_module` (ADR 0458 D1). Permissão sem concessão padrão e
 * nenhum item de menu: a confirmação (US-DFIB-010) abre a partir da avaliação, não do menu; quem
 * não é médico com CRM ativo recebe 403 nas rotas de uso (US-DFIB-005).
 */
class DataController extends Controller
{
    public function superadmin_package(): array
    {
        return [
            ['name' => DfibModos::PACOTE, 'label' => 'Modulo DiagnosticoFibro (apoio ACR 2016 - dispositivo medico)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => DfibModos::PERMISSAO, 'label' => 'DiagnosticoFibro: acessar o modulo', 'default' => false],
            // Confirmar e registrar não é permissão: é ser médico com CRM ativo declarado (US-DFIB-005).
            ['value' => MedicoController::PERMISSAO, 'label' => 'DiagnosticoFibro: declarar o CRM dos medicos', 'default' => false],
        ];
    }

    public function modifyAdminMenu(): void
    {
    }
}

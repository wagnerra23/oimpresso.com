<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use Illuminate\Routing\Controller;
use Modules\DiagnosticoFibro\Services\DfibModos;

/**
 * Pacote próprio, separado do `fisio_module` (ADR 0458 D1). Permissão sem concessão padrão e
 * nenhum item de menu até existir a primeira tela (US-DFIB-010).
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
        ];
    }

    public function modifyAdminMenu(): void
    {
    }
}

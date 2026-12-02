<?php

namespace Modules\Medicina\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'Medicina';
    }

    /** Lowercase sem hífen — `ModuleUtil::isModuleInstalled()` busca `<key>_version` em `system`. */
    protected function moduleSystemKey(): string
    {
        return 'medicina';
    }

    protected function moduleVersion(): string
    {
        return '0.1.0';
    }

    protected function successMessage(): string
    {
        return 'Modulo Medicina instalado. Habilite o pacote no superadmin (junto com a Linha de cuidado) e marque "Atualizar inscricoes existentes".';
    }
}

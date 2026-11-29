<?php

namespace Modules\NucleoPaciente\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'NucleoPaciente';
    }

    /** Lowercase sem hífen — `ModuleUtil::isModuleInstalled()` busca `<key>_version` em `system`. */
    protected function moduleSystemKey(): string
    {
        return 'nucleopaciente';
    }

    protected function moduleVersion(): string
    {
        return '0.1.0';
    }

    protected function successMessage(): string
    {
        return 'Modulo NucleoPaciente instalado. Ele continua desligado ate a empresa ter o pacote (ADR 0459).';
    }
}

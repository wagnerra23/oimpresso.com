<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'DiagnosticoFibro';
    }

    /** Lowercase sem hífen — `ModuleUtil::isModuleInstalled()` busca `<key>_version` em `system`. */
    protected function moduleSystemKey(): string
    {
        return 'diagnosticofibro';
    }

    protected function moduleVersion(): string
    {
        return '0.1.0';
    }

    protected function successMessage(): string
    {
        return 'Modulo DiagnosticoFibro instalado. Ele continua desligado ate a empresa ter o pacote e um modo valido (ADR 0458 D4).';
    }
}

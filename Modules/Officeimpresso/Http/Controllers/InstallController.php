<?php

namespace Modules\Officeimpresso\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

/**
 * InstallController — Modules/Officeimpresso.
 *
 * Thread Officeimpresso/04 (2026-10-01): instalar, desinstalar e atualizar NÃO rodam mais
 * por GET. Um GET pode ser disparado por prefetch de navegador, link em e-mail ou <img> de
 * outra página; desinstalar por GET desativava o módulo de licenças desktop sem clique.
 * O GET continua existindo só para um <a href> antigo não cair em 405: desde 2026-12-02
 * redireciona para /modulos (trait InstalacaoSoPorPost). A ação só roda no POST.
 */
class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'Officeimpresso';
    }

    protected function moduleSystemKey(): string
    {
        return 'officeimpresso';
    }

    protected function moduleVersion(): string
    {
        return (string) config('officeimpresso.module_version', '1.0');
    }
}

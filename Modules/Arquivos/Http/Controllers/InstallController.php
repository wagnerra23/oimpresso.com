<?php

namespace Modules\Arquivos\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

/**
 * InstallController — Modules/Arquivos.
 *
 * Acesso: /modulos → Instalar (ou POST /arquivos/install).
 * Roda 3 migrations: arquivos + arquivos_audit_log + arquivos_dedupe.
 *
 * Thread 06 (2026-10-01): instalar, desinstalar e atualizar NÃO rodam mais por GET.
 * Um GET pode ser disparado por prefetch de navegador, link em e-mail ou <img> de outra
 * página; desinstalar por GET desativava o backbone DMS de todos os negócios sem clique.
 * O GET continua existindo só para link antigo não cair em 405: desde 2026-12-02 redireciona
 * para /modulos?instalar=Arquivos (trait InstalacaoSoPorPost). A ação só roda no POST.
 *
 * @see memory/decisions/0123-modules-arquivos-backbone.md
 */
class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'Arquivos';
    }

    protected function moduleSystemKey(): string
    {
        return 'arquivos';
    }

    protected function moduleVersion(): string
    {
        return '0.1.0';
    }

    protected function successMessage(): string
    {
        return 'Módulo Arquivos instalado. Backbone DMS pronto. Outros módulos podem adotar trait HasArquivos opt-in. Storage disks: configure ARQUIVOS_DISK_DEFAULT e ARQUIVOS_DISK_VAULT em config/filesystems.php (Sprint 1 dia 4).';
    }
}

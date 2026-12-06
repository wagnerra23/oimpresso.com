<?php

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;

/**
 * InstallController — Modules/ComunicacaoVisual (CNAE 1813-0/01).
 *
 * Estende BaseModuleInstallController (ADR 0024).
 * Acesso: /comunicacao-visual/install (superadmin → Manage Modules)
 *
 * Instalar o módulo só roda as migrations. NÃO semeia material em empresa nenhuma.
 *
 * Até 2026-12-06 o `postMigrationSteps` rodava o MaterialSeeder na empresa da SESSÃO de quem
 * instalava — o superadmin —, e a empresa do cliente que ligava o pacote começava com o catálogo
 * vazio (auditoria de uso 2026-12-06, lacuna B2). A semente agora é da empresa que usa o módulo:
 * Services/CatalogoInicial, chamado quando ela abre o módulo pela primeira vez (UC-CVCAT-01..03).
 *
 * @see app/Http/Controllers/BaseModuleInstallController.php
 * @see Modules/ComunicacaoVisual/Services/CatalogoInicial.php
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md
 */
class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'ComunicacaoVisual';
    }

    protected function moduleSystemKey(): string
    {
        return 'comunicacaovisual';
    }

    protected function moduleVersion(): string
    {
        return '0.1.0';
    }

    protected function successMessage(): string
    {
        return 'Módulo Comunicação Visual instalado. Vertical CNAE 1813 — gráfica/com.visual. Cada empresa recebe os materiais padrão ao abrir o módulo pela primeira vez.';
    }
}

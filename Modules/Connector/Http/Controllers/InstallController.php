<?php

namespace Modules\Connector\Http\Controllers;

use App\Http\Controllers\BaseModuleInstallController;
use App\Http\Controllers\Concerns\InstalacaoSoPorPost;
use Illuminate\Support\Facades\Artisan;

/**
 * Connector tem requisito especial: passport:install --force pós-migração
 * (gera client OAuth pra API REST).
 *
 * CONN-O2 (thread 02, 2026-10-01): instalar, desinstalar e atualizar NÃO rodam mais
 * por GET. No Conector isso é mais grave que nos outros módulos: instalar/atualizar
 * dispara `passport:install --force`, que regera as chaves da plataforma e derruba
 * o WR Comercial (Delphi) de todos os negócios. Um GET pode ser disparado por
 * prefetch de navegador, link em e-mail ou <img> de outra página.
 *
 * O GET continua existindo só para link antigo não cair em 405: desde 2026-12-02 ele
 * redireciona para /modulos?instalar=Connector (trait InstalacaoSoPorPost), onde o diálogo
 * React mostra o aviso de avisoInstalacao() antes do POST. A ação só roda no POST.
 */
class InstallController extends BaseModuleInstallController
{
    use InstalacaoSoPorPost;

    protected function moduleName(): string
    {
        return 'Connector';
    }

    protected function moduleSystemKey(): string
    {
        return 'connector';
    }

    protected function moduleVersion(): string
    {
        return (string) config('connector.module_version', '2.0');
    }

    protected function postMigrationSteps(): void
    {
        Artisan::call('passport:install', ['--force' => true]);
    }

    /**
     * Mostrado no diálogo de confirmação do /modulos antes de instalar/reinstalar.
     */
    public function avisoInstalacao(): ?string
    {
        return 'Instalar roda as migrations e regera as chaves OAuth da plataforma (passport:install --force). '
            .'Todo app externo que usa a API, incluindo o WR Comercial, precisa autenticar de novo.';
    }
}

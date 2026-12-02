<?php

namespace App\Http\Controllers;

use App\System;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Base padronizada pra Modules/<Name>/Http/Controllers/InstallController.
 *
 * Pattern decidido em ADR memory/decisions/0023-instalacao-1-clique-modulos.md:
 *   1. Click em "Install" no /modulos (antes /manage-modules) dispara <prefix>/install
 *   2. Action: index() roda tudo direto e redireciona com toast — sem tela intermediária
 *   3. Validação de License Code/Envato REMOVIDA (Wagner já comprou; vetor de
 *      supply-chain attack)
 *
 * ⚠️ O passo 1 acima é o fluxo original (2026-04). Em 2026-10-01 os InstallController de
 * módulo passaram a executar só no POST + CSRF (trait Concerns\InstalacaoSoPorPost).
 * Em 2026-12-02 a confirmação saiu do Blade: o GET redireciona para /modulos?instalar=<Nome>,
 * que abre o diálogo React; e o "Instalar"/"Reinstalar" do /modulos chama a MESMA rotina
 * (executarInstalacao(), abaixo) via ModuleManagerService — é ela que grava <key>_version.
 * Quem prova isso é tests/Feature/Install/{InstalacaoSoPorPost,ManageModulesPost}Test.php
 * e tests/Feature/Modules/ModuleManagerServiceTest.php (UC-MOD-21).
 *
 * Subclasses só configuram 3 métodos abstratos. Hooks opcionais permitem
 * casos especiais (Connector → passport:install, Financeiro → financeiro:install --all).
 *
 * Uso típico (90% dos módulos):
 *
 *   class InstallController extends BaseModuleInstallController
 *   {
 *       protected function moduleName(): string { return 'Crm'; }
 *       protected function moduleSystemKey(): string { return 'crm'; }
 *       protected function moduleVersion(): string { return config('crm.module_version', '2.1'); }
 *   }
 *
 * Casos especiais sobrescrevem postMigrationSteps() e/ou postInstallCommand():
 *
 *   protected function postMigrationSteps(): void
 *   {
 *       Artisan::call('passport:install', ['--force' => true]);
 *   }
 *
 *   protected function postInstallCommand(): ?string
 *   {
 *       return 'financeiro:install';  // chamado com --all
 *   }
 */
abstract class BaseModuleInstallController extends Controller
{
    /**
     * Nome do módulo no Laravel Modules (case-sensitive).
     * Ex: 'Connector', 'Financeiro', 'NfeBrasil'.
     */
    abstract protected function moduleName(): string;

    /**
     * Chave usada em System::addProperty('<key>_version').
     * Geralmente lowercase do moduleName().
     * Ex: 'connector', 'financeiro', 'nfebrasil'.
     */
    abstract protected function moduleSystemKey(): string;

    /**
     * Versão do módulo (vem de config/<module>.php).
     */
    abstract protected function moduleVersion(): string;

    /**
     * Hook opcional — passos pós-migração específicos do módulo.
     * Default: nada. Ex: Connector roda passport:install --force.
     */
    protected function postMigrationSteps(): void
    {
        // override em subclass se precisar
    }

    /**
     * Se true, roda `module:publish` após migrate (pattern upstream UltimatePOS).
     * Default: true. Sobrescrever em subclasse pra módulos sem assets/views publicáveis.
     */
    protected function shouldPublishModule(): bool
    {
        return true;
    }

    /**
     * Hook opcional — comando artisan complementar do módulo
     * (ex: 'financeiro:install' que registra permissões + seeds).
     * Será chamado FORA da transação principal, com flag --all.
     * Default: null = não chama nada.
     */
    protected function postInstallCommand(): ?string
    {
        return null;
    }

    /**
     * Mensagem custom de sucesso. Default genérico.
     */
    protected function successMessage(): string
    {
        return 'Módulo ' . $this->moduleName() . ' instalado com sucesso.';
    }

    /**
     * Aviso extra que a confirmação do /modulos mostra antes de instalar/reinstalar.
     * Default: nenhum. Ex.: Connector avisa que passport:install --force regera as chaves OAuth.
     */
    public function avisoInstalacao(): ?string
    {
        return null;
    }

    /**
     * Chave System que marca o módulo como instalado (a que ModuleUtil::isModuleInstalled lê).
     */
    public function chaveVersao(): string
    {
        return $this->moduleSystemKey() . '_version';
    }

    /**
     * Passo de migrations isolado para que teste possa substituí-lo sem rodar o nWidart.
     */
    protected function rodarMigrations(): void
    {
        DB::statement('SET default_storage_engine=INNODB;');
        Artisan::call('module:migrate', [
            'module' => $this->moduleName(),
            '--force' => true,
        ]);
    }

    /**
     * A ROTINA de instalação — única, chamada pelos dois lados:
     *   - POST <prefix>/install (index() abaixo), e
     *   - /modulos "Instalar"/"Reinstalar" (App\Services\ModuleManagerService::install delega aqui).
     *
     * Não checa permissão nem redireciona: quem chama é que decide isso.
     *
     * Flow:
     *   1. Bump limites PHP (memória/tempo)
     *   2. Transação: migrate --force (idempotente) → module:publish (opt-out) →
     *      postMigrationSteps() → System {key}_version = moduleVersion()
     *   3. Commit
     *   4. postInstallCommand() opcional (fora da transação, com --all)
     *
     * @return array{success: bool, msg: string, version_key: string, post_install_command: string|null, post_install_output: string|null}
     */
    public function executarInstalacao(): array
    {
        ini_set('max_execution_time', '0');
        ini_set('memory_limit', '512M');

        $key = $this->chaveVersao();
        $cmd = $this->postInstallCommand();

        try {
            DB::beginTransaction();

            $this->rodarMigrations();

            // module:publish é pattern upstream UltimatePOS (assets/configs/views).
            // Subclasse pode opt-out sobrescrevendo shouldPublishModule() = false.
            if ($this->shouldPublishModule()) {
                try {
                    Artisan::call('module:publish', ['module' => $this->moduleName()]);
                } catch (\Throwable $e) {
                    // module:publish falha em módulos sem assets — ignora silenciosamente
                }
            }

            $this->postMigrationSteps();

            // addProperty é updateOrCreate: cobre instalar (sem linha) e reinstalar (com linha).
            System::addProperty($key, $this->moduleVersion());

            DB::commit();

            $extraOutput = null;
            if ($cmd !== null) {
                try {
                    Artisan::call($cmd, ['--all' => true]);
                    $extraOutput = Artisan::output();
                } catch (\Throwable $e) {
                    $extraOutput = "Setup parcial (rode '{$cmd} --all' manualmente): {$e->getMessage()}";
                }
            }

            return [
                'success' => true,
                'msg' => $this->successMessage()
                    . ($extraOutput ? ' Setup pós-instalação executado.' : ''),
                'version_key' => $key,
                'post_install_command' => $cmd,
                'post_install_output' => $extraOutput,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'success' => false,
                'msg' => 'Falha ao instalar ' . $this->moduleName() . ': ' . $e->getMessage(),
                'version_key' => $key,
                'post_install_command' => $cmd,
                'post_install_output' => null,
            ];
        }
    }

    /**
     * POST <prefix>/install — superadmin + executarInstalacao() + redirect /modulos com toast.
     * (O GET não chega aqui: a trait InstalacaoSoPorPost redireciona para /modulos?instalar=<Nome>.)
     */
    public function index()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Apenas superadmin pode instalar módulos.');
        }

        $resultado = $this->executarInstalacao();

        return redirect()
            ->route('modules.index')
            ->with('status', [
                'success' => $resultado['success'] ? 1 : 0,
                'msg' => $resultado['msg'],
            ]);
    }

    /**
     * POST <prefix>/install — alias pro index() (compat com o pattern 2-step legacy).
     */
    public function install()
    {
        return $this->index();
    }

    /**
     * GET <prefix>/install/uninstall — desativa módulo.
     * NÃO derruba tabelas (preservadas). Apenas limpa System property.
     */
    public function uninstall()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403);
        }

        try {
            System::removeProperty($this->moduleSystemKey() . '_version');

            $output = [
                'success' => 1,
                'msg' => 'Módulo ' . $this->moduleName() . ' desativado. Tabelas preservadas.',
            ];
        } catch (\Throwable $e) {
            $output = [
                'success' => 0,
                'msg' => 'Falha: ' . $e->getMessage(),
            ];
        }

        return redirect()
            ->route('modules.index')
            ->with('status', $output);
    }

    /**
     * GET <prefix>/install/update — re-roda migrations + atualiza versão.
     * Mesmo flow que index() (idempotente).
     */
    public function update()
    {
        return $this->index();
    }
}

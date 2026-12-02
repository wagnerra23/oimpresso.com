<?php

namespace App\Http\Controllers\Concerns;

/**
 * Instalar / desinstalar / atualizar um módulo só por POST + CSRF.
 *
 * Um GET pode ser disparado por prefetch de navegador, link em e-mail ou <img> de outra
 * página — GET que muda estado é alvo de CSRF. O GET continua registrado (link antigo não
 * cai em 405), mas NÃO executa nada: redireciona para o /modulos (React), que é onde a
 * instalação acontece — com diálogo de confirmação e toast do resultado.
 *
 *   GET <prefix>/install           → /modulos?instalar=<Nome>  (abre o diálogo de instalar)
 *   GET <prefix>/install/update    → /modulos?instalar=<Nome>  (mesma rotina: reinstalar)
 *   GET <prefix>/install/uninstall → /modulos?modulo=<Nome>    (só destaca a linha)
 *
 * Até 2026-12-02 o GET renderizava uma página Blade AdminLTE ("Instalar o módulo X ·
 * Confirmar/Cancelar"); ela saiu (pedido [W]: instalação fora do Blade).
 *
 * Uso: no início de cada ação, `if ($c = $this->confirmacaoSeNaoForPost('uninstall')) { return $c; }`.
 * Módulo que estende BaseModuleInstallController usa o trait InstalacaoSoPorPost, que já faz isso.
 */
trait ConfirmaInstalacaoPorPost
{
    /**
     * null no POST (a ação segue); no GET, o redirect para /modulos — nada é executado.
     *
     * @param  string  $acao  install | uninstall | update
     */
    protected function confirmacaoSeNaoForPost(string $acao)
    {
        if (request()->isMethod('post')) {
            return null;
        }

        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Apenas superadmin pode instalar módulos.');
        }

        return $this->telaConfirmacaoInstalacao($acao);
    }

    /**
     * GET não executa: manda para o /modulos com o módulo destacado.
     *
     * @param  string  $acao  install | uninstall | update
     */
    protected function telaConfirmacaoInstalacao(string $acao)
    {
        $modulo = $this->nomeModuloInstalacao();
        $query = $acao === 'uninstall' ? ['modulo' => $modulo] : ['instalar' => $modulo];

        return redirect()->route('modules.index', $query);
    }

    /** InstalacaoSoPorPost sobrescreve com moduleName() do BaseModuleInstallController. */
    protected function nomeModuloInstalacao(): string
    {
        // Modules\<Nome>\Http\Controllers\InstallController → <Nome>
        return explode('\\', static::class)[1] ?? class_basename(static::class);
    }
}

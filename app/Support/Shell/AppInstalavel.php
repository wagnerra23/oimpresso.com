<?php

declare(strict_types=1);

namespace App\Support\Shell;

use App\Support\Uniafibro\Marca;

/**
 * O sistema inteiro como app instalável ([W] 2026-12-30: "prefiro um app para desktop; só janela
 * e ícone"). É o próprio site aberto em janela própria, com ícone na área de trabalho: nada roda
 * na máquina, nada fica guardado nela e nada funciona sem internet.
 *
 * De propósito NÃO há service worker: sem ele não existe cópia local de tela nem de dado de
 * empresa, e cada deploy vale na hora. O navegador instala só com o manifesto.
 *
 * O manifesto (`public/app.webmanifest`) é um arquivo público e igual para todo mundo: não leva
 * nome de empresa nem dado de usuário. Quem abre o app sem sessão cai no login, como no navegador.
 */
final class AppInstalavel
{
    public const MANIFESTO = '/app.webmanifest';

    public const ICONE_APPLE = '/img/app-apple-180.png';

    /**
     * A página oferece o app do sistema? Não oferece onde já existe outro app com marca própria
     * (o do associado/paciente e o portal do Fisio) nem nos sites das associações: uma página só
     * pode apontar para um manifesto, e ali o app certo não é o do ERP.
     */
    public static function ofereceEm(string $caminho, string $host): bool
    {
        $host = (string) preg_replace('/^www\./', '', strtolower($host));
        if (array_key_exists($host, Marca::sites())) {
            return false;
        }

        // Os prefixos são escritos aqui, sem importar a classe do módulo: o núcleo não depende de
        // Modules/ (DependencyDirectionTest). Quem liga o manifesto de cada um continua sendo o módulo.
        return preg_match('#^/?(?:paciente|associacoes/m|fisio/p)/#', $caminho) !== 1;
    }
}

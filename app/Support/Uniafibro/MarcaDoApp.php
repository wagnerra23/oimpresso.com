<?php

declare(strict_types=1);

namespace App\Support\Uniafibro;

/**
 * Marca do sistema pelo endereço de entrada (config uniafibro.apps).
 *
 * Quem entra por app.vivafibro.com.br vê a pele VivaFibro do login até o fim, mesmo depois do logout
 * (que limpa a sessão). Só a pele muda: os módulos vêm do pacote da empresa e das permissões, nunca
 * do domínio (memory/proibicoes.md · habilitar módulo por business).
 */
final class MarcaDoApp
{
    public static function doHost(?string $host): ?string
    {
        $host = strtolower((string) $host);
        if ($host === '') {
            return null;
        }

        foreach ((array) config('uniafibro.apps', []) as $dominio => $marca) {
            if (strtolower((string) $dominio) === $host) {
                return (string) $marca;
            }
        }

        return null;
    }
}

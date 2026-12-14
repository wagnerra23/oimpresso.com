<?php

declare(strict_types=1);

namespace App\Support\Uniafibro;

/**
 * Marca do sistema pelo endereço de entrada (config uniafibro.apps).
 *
 * Quem entra por app.vivafibro.com.br vê a pele VivaFibro do login até o fim, mesmo depois do logout
 * (que limpa a sessão). A pele muda aqui; o recorte de módulos pela marca (pedido [W] 2026-12-08) mora em
 * RecorteDaMarca e só TIRA: dentro dele, pacote e permissões seguem decidindo (memory/proibicoes.md).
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

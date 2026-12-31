<?php

declare(strict_types=1);

namespace App\Domain\Produto;

/**
 * Os nomes que a empresa da sessão deu aos campos personalizados do produto (Configurações → Rótulos),
 * para a busca da venda mostrar "Referência" em vez de "Campo personalizado 1" (UC-V459).
 */
final class NomesDosCampos
{
    /** `{ "1": "Referência" }`, só dos quatro que a busca alcança e só dos que têm nome. */
    public static function daBusca(): object
    {
        $rotulos = json_decode((string) session('business.custom_labels'), true)['product'] ?? [];
        $nomes = [];
        for ($i = 1; $i <= 4; $i++) {
            $nome = is_array($rotulos) && is_scalar($rotulos['custom_field_' . $i] ?? null) ? trim((string) $rotulos['custom_field_' . $i]) : '';
            if ($nome !== '') {
                $nomes[(string) $i] = $nome;
            }
        }

        return (object) $nomes;
    }
}

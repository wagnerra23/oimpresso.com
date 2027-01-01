<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\RedirectResponse;

/**
 * Recusa de quem abre a edição de um documento. `back()` sozinho entra em laço: com o endereço digitado ou o F5, a página
 * anterior guardada na sessão é a própria edição, que recusa de novo até o navegador desistir (UC-SEDIT-54).
 */
final class VoltaDaRecusa
{
    /** Volta para onde a pessoa estava; se era uma tela de edição, vai para `$lista`. O motivo segue no aviso. */
    public static function com(string $motivo, string $lista): RedirectResponse
    {
        $anterior = rtrim((string) parse_url(url()->previous(), PHP_URL_PATH), '/');
        $volta = preg_match('~/edit(-v3)?$~', $anterior) === 1 ? redirect($lista) : back(302, [], url($lista));

        return $volta->with('status', ['success' => 0, 'msg' => $motivo]);
    }
}

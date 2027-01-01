<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;

/**
 * Resposta de quem exclui um documento. A tela antiga (ajax) lê `{success, msg}` em JSON; a tela React exclui com
 * `router.delete`, e JSON para o Inertia é resposta estranha: o documento sumia e a pessoa via a janela de erro do sistema.
 */
trait RespondeExclusao
{
    /**
     * @param  array<string, mixed>  $saida  o `{success, msg}` da exclusão
     * @param  string  $lista  endereço da lista, sem barra no começo (`purchases`)
     * @return array<string, mixed>|RedirectResponse
     */
    protected function respostaDaExclusao(array $saida, string $lista, int $id): array|RedirectResponse
    {
        if (! request()->hasHeader('X-Inertia')) {
            return $saida;
        }

        // Quem excluiu fica onde estava, com os filtros. Menos na tela do próprio documento, que deixou de existir.
        $daqui = trim((string) parse_url(url()->previous(), PHP_URL_PATH), '/');
        $sumiu = ! empty($saida['success']) && preg_match('~(^|/)'.preg_quote("{$lista}/{$id}", '~').'(/|$)~', $daqui) === 1;

        return ($sumiu ? redirect($lista) : redirect()->back(302, [], url($lista)))->with('status', $saida);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\ConferenciaDoLaudoDaAssociada;

/**
 * Conferência dos 7 itens do laudo na ficha do associado (US-ASSOC-013). Grava só quais critérios do
 * Manual nº 1 o laudo cumpre; o laudo mora no núcleo do paciente. Associado de outra empresa ou fora
 * do alcance D4 → 404 antes de validar; gravar exige `associacoes.editar`.
 */
class ConferenciaDoLaudoController extends Controller
{
    public function __invoke(Request $request, int $id, AssociacoesAcesso $acesso, ConferenciaDoLaudoDaAssociada $conferencia): RedirectResponse
    {
        /** @var Associada $a */
        $a = $acesso->restringir(Associada::query(), $request->user())
            ->where('assoc_associadas.business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        $u = $request->user();
        abort_unless((bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin')), 403);
        $regras = [];
        foreach (array_keys(ConferenciaDoLaudoDaAssociada::ITENS) as $chave) {
            $regras["itens.{$chave}"] = ['sometimes', 'boolean'];
        }
        $dados = $request->validate(['itens' => ['required', 'array']] + $regras, ['itens.required' => 'Marque o que o laudo cumpre.']);
        $c = $conferencia->conferir($a, $dados['itens'], (int) $u->id);
        $total = count(ConferenciaDoLaudoDaAssociada::ITENS);

        return back()->with('success', (int) $c->conferidos === $total
            ? 'Laudo conferido: 7 de 7.'
            : "Laudo conferido: {$c->conferidos} de {$total}. O que falta aparece para a associada.");
    }
}

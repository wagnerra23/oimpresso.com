<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Services\Estoque\PecaReservada;
use App\Services\Loja\SeparacaoDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Peças reservadas do carrinho, para o PDV (`Sells/Create`) e a Venda V3 (US-SELL-088). Só lê.
 *
 * Entrada: `location_id`, `variacoes[]` (até 200) e, para a venda não avisar contra si mesma, `venda_id` (venda em edição),
 * `os_id` (OS que está sendo faturada) e `origem` (`loja_separacao:N`).
 * Saída: `{ pecas: { <variação>: { disponivel, reservado, limite, texto, aviso } } }`, só as que têm reserva de outro.
 */
class PecasReservadasController extends Controller
{
    public function __invoke(Request $request, PecaReservada $pecas): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('superadmin') || $user->can('sell.create') || $user->can('direct_sell.access') || $user->can('sell.update')
            || $user->can('direct_sell.update') || $user->can('repair.create'), 403, 'Unauthorized action.');

        $empresa = (int) $request->session()->get('user.business_id');
        $filial = (int) $request->query('location_id', '0');
        $permitidas = $user->permitted_locations($empresa);
        $variacoes = collect((array) $request->query('variacoes', []))->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->take(200)->values()->all();
        if ($permitidas !== 'all' && ! in_array($filial, array_map('intval', (array) $permitidas), true)) {
            return response()->json(['pecas' => (object) []]);
        }
        $origem = $request->query('origem');
        $separacao = is_string($origem) && preg_match('/^'.SeparacaoDaLoja::ORIGEM.':(\d+)$/', $origem, $m) === 1 ? (int) $m[1] : 0;

        return response()->json(['pecas' => (object) $pecas->naVenda($empresa, $filial, $variacoes,
            (int) $request->query('venda_id', '0'), (int) $request->query('os_id', '0'), $separacao)]);
    }
}

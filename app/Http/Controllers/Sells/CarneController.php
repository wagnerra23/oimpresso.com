<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Services\Loja\CarneImpresso;
use App\Services\Loja\Crediario;
use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * GET /sells/{id}/carne e /sells/{id}/promissoria → papel do crediário, para imprimir pelo navegador (A4 ou 80 mm).
 *
 * Alcance: o mesmo da impressão da venda (`Transaction::queImprimePara`), na empresa da sessão. Outra empresa,
 * chave desligada ou venda sem parcelas → 404.
 */
class CarneController extends Controller
{
    public function __construct(private readonly CarneImpresso $papel, private readonly RegrasDaLoja $regras) {}

    public function carne(Request $request, int $id): View
    {
        return view('crediario.carne', $this->dados($request, $id) + ['bobina' => $request->query('papel') === '80']);
    }

    public function promissoria(Request $request, int $id): View
    {
        return view('crediario.promissoria', $this->dados($request, $id));
    }

    /** @return array<string, mixed> */
    private function dados(Request $request, int $id): array
    {
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($empresa, Crediario::REGRA), 404);
        $venda = Transaction::where('business_id', $empresa)->where('type', 'sell')->where('status', 'final')
            ->queImprimePara($request->user())->findOrFail($id);
        $dados = $this->papel->daVenda($venda);
        abort_if($dados === null, 404, 'Esta venda não tem parcelas valendo: o total mudou depois do parcelamento.');

        return $dados;
    }
}

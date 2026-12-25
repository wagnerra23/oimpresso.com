<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Estoque\Vez;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Closure;
use Illuminate\Http\Request;

/**
 * US-ESTOQUE-013: dois pedidos sobre o mesmo documento correm um depois do outro.
 *
 * Excluir, devolver, finalizar ou mudar a situação começa lendo o documento e termina mexendo no saldo. Com a mesma
 * compra aberta em duas telas, os dois pedidos liam o documento ainda vivo e o saldo andava duas vezes. Aqui o segundo
 * espera antes de ler: quando chega a vez dele, encontra o que o primeiro gravou e recebe a resposta de sempre.
 *
 * A vez é da família do documento (a devolução espera a compra dela, a entrada da transferência espera a saída).
 */
final class UmPorVez
{
    /** Campos do formulário que apontam o documento quando ele não está no endereço. */
    private const CAMPOS = ['transaction_id', 'purchase_id', 'purchase_return_id', 'purchase_order_ids', 'sales_order_ids'];

    /** @param int $espera segundos até desistir com o aviso */
    public function __construct(private readonly Vez $vez, private readonly RegrasDeSuprimentos $regras, private readonly int $espera = 15) {}

    /**
     * @param  string  ...$de  vazio: os documentos do endereço e do formulário. Um nome de campo: só os documentos dele (a gravação de
     *                         compra só espera os pedidos que recebe). `suprimentos`: também a fila de quem confere contrato e orçamento.
     */
    public function handle(Request $request, Closure $next, string ...$de): mixed
    {
        $empresa = (int) ($request->user()->business_id ?? 0);
        if ($request->isMethodSafe() || $empresa <= 0) {
            return $next($request);
        }
        $vezes = array_map(fn (int $id) => "documento:{$empresa}:{$id}", $this->familias($request, $empresa, array_values(array_diff($de, ['suprimentos']))));
        if (in_array('suprimentos', $de, true) && ($this->regras->ligada($empresa, 'contrato_de_fornecimento') || $this->regras->ligada($empresa, 'orcamento_de_compra'))) {
            $vezes[] = Vez::suprimentos($empresa);
        }
        if (! $this->vez->pegar($vezes, $this->espera)) {
            return $this->recusar($request);
        }
        try {
            return $next($request);
        } finally {
            $this->vez->soltar($vezes);
        }
    }

    /**
     * @param  list<string>  $campos
     * @return list<int> em ordem, para dois pedidos com os mesmos documentos não se travarem
     */
    private function familias(Request $request, int $empresa, array $campos): array
    {
        $ids = $campos !== [] ? array_map(fn ($c) => $request->input($c), $campos) : [...array_values($request->route()?->parameters() ?? []), ...array_map(fn ($c) => $request->input($c), self::CAMPOS)];
        $ids = collect($ids)->flatten()->filter(fn ($v) => is_numeric($v) && (int) $v > 0)->map(fn ($v) => (int) $v)->unique()->take(200);
        if ($ids->isEmpty()) {
            return [];
        }

        return Transaction::where('business_id', $empresa)->whereIn('id', $ids->all())->get()
            ->map(fn (Transaction $t) => (int) ($t->getAttribute('return_parent_id') ?: $t->getAttribute('transfer_parent_id') ?: $t->getAttribute('mfg_parent_production_purchase_id') ?: $t->id))
            ->unique()->sort()->values()->all();
    }

    private function recusar(Request $request): mixed
    {
        $aviso = ['success' => 0, 'msg' => 'Outra pessoa está gravando neste mesmo documento. Espere um instante e tente de novo.'];
        if ($request->is('*api/*')) {
            return response()->json(['error' => ['message' => $aviso['msg']]], 409);
        }

        return $request->ajax() && ! $request->header('X-Inertia') ? response()->json($aviso) : redirect()->back()->with('status', $aviso);
    }
}

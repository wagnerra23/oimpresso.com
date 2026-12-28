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

    /** @var list<int> os que existiam quando este pedido chegou */
    private array $documentos = [];

    /** @param int $espera segundos até desistir com o aviso */
    public function __construct(private readonly Vez $vez, private readonly RegrasDeSuprimentos $regras, private readonly int $espera = 15) {}

    /**
     * @param  string  ...$de  vazio: os documentos do endereço e do formulário. Um nome de campo: só os documentos dele (a gravação de
     *                         compra só espera os pedidos que recebe). `suprimentos`: também a fila de quem confere contrato e orçamento.
     *                         `json`: a tela lê o motivo de uma resposta com erro HTTP (cancelar a venda, devolução nova, app).
     */
    public function handle(Request $request, Closure $next, string ...$de): mixed
    {
        $empresa = (int) ($request->user()->business_id ?? 0);
        if ($request->isMethodSafe() || $empresa <= 0) {
            return $next($request);
        }
        $vezes = array_map(fn (int $id) => "documento:{$empresa}:{$id}", $this->familias($request, $empresa, array_values(array_diff($de, ['suprimentos', 'json']))));
        if (in_array('suprimentos', $de, true) && ($this->regras->ligada($empresa, 'contrato_de_fornecimento') || $this->regras->ligada($empresa, 'orcamento_de_compra'))) {
            $vezes[] = Vez::suprimentos($empresa);
        }
        $json = in_array('json', $de, true);
        if (! $this->vez->pegar($vezes, $this->espera)) {
            return $this->recusar($request, 'Outra pessoa está gravando neste mesmo documento. Espere um instante e tente de novo.', 409, $json);
        }
        try {
            return $this->sumiu($empresa) ? $this->recusar($request, 'Este documento já foi excluído por outra pessoa. Atualize a tela.', 404, $json) : $next($request);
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

        $achados = Transaction::where('business_id', $empresa)->whereIn('id', $ids->all())->get();
        $this->documentos = $achados->modelKeys();

        // A entrada de mercadoria também espera os pedidos que ela atende: duas entradas do mesmo pedido mexem no recebido dele.
        return $achados->flatMap(fn (Transaction $t) => [
            $t->getAttribute('return_parent_id') ?: $t->getAttribute('transfer_parent_id') ?: $t->getAttribute('mfg_parent_production_purchase_id') ?: $t->id,
            ...(array) $t->getAttribute('purchase_order_ids'), ...(array) $t->getAttribute('sales_order_ids'),
        ])->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all();
    }

    /** O documento existia quando o pedido chegou e o anterior da fila o excluiu. */
    private function sumiu(int $empresa): bool
    {
        return $this->documentos !== [] && Transaction::where('business_id', $empresa)->whereIn('id', $this->documentos)->count() < count($this->documentos);
    }

    private function recusar(Request $request, string $motivo, int $http, bool $json): mixed
    {
        $aviso = ['success' => false, 'msg' => $motivo];
        if ($json) {
            return response()->json(['erro' => $http === 409 ? 'em_andamento' : 'nao_encontrado', 'mensagem' => $motivo, 'message' => $motivo, 'error' => $motivo], $http);
        }
        if ($request->is('*api/*')) {
            return response()->json(['error' => ['message' => $motivo]], $http);
        }

        return $request->ajax() && ! $request->header('X-Inertia') ? response()->json($aviso) : redirect()->back()->with('status', $aviso);
    }
}

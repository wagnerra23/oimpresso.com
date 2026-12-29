<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Suprimentos\FechamentoMensal;
use App\Services\Suprimentos\PeriodoDoEstoque;
use App\Transaction;
use App\Utils\Util;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * US-ESTOQUE-009/014: o que mexe no estoque com data em período fechado não é lançado, mudado nem excluído.
 * A plataforma fecha com `php artisan suprimentos:regras {empresa} --ligar=periodo_fechado_ate --valor=20261130`, e a empresa,
 * na tela Fechar o mês (US-ESTOQUE-080); sem nenhuma das duas, nada muda. Confere a data do formulário e a do lançamento que já existe.
 */
final class PeriodoFechado
{
    public function __construct(private readonly PeriodoDoEstoque $periodo, private readonly FechamentoMensal $fechamento, private readonly Util $util) {}

    /** `$modo` = `venda`: só o que já saiu do estoque é conferido aqui; orçamento antigo segue livre. */
    public function handle(Request $request, Closure $next, string $modo = ''): mixed
    {
        $empresa = (int) $request->session()->get('user.business_id');
        if ($request->isMethodSafe() || $empresa <= 0 || $this->fechamento->vigente($empresa) === null) {
            return $next($request);
        }
        $id = collect($request->route()?->parameters() ?? [])->first(fn ($v) => is_numeric($v)) ?? $request->input('purchase_id') ?? $request->input('purchase_return_id');
        $gravado = $id === null ? null : Transaction::where('business_id', $empresa)->whereKey((int) $id)->when($modo === 'venda', fn ($q) => $q->where('status', 'final'))->value('transaction_date');
        $informada = $modo !== 'venda' && $request->filled('transaction_date') ? $this->util->uf_datetime_input((string) $request->input('transaction_date')) : null;
        $recusa = $this->periodo->recusa($empresa, $informada, $gravado);
        if ($recusa !== null) {
            $this->periodo->motivo();

            return $this->recusar($request, $recusa);
        }
        $this->periodo->motivo(); // só interessa a recusa deste pedido
        $resposta = $next($request);
        // A rede no documento recusou lá dentro e o controller trocou o motivo por "algo deu errado".
        $recusa = $this->periodo->motivo();

        return $recusa === null ? $resposta : $this->recusar($request, $recusa);
    }

    private function recusar(Request $request, string $mensagem): mixed
    {
        // As listas excluem por ajax e leem `success` e `msg`; o formulário volta com o erro no campo da data.
        if (($request->ajax() || $request->expectsJson()) && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'msg' => $mensagem]);
        }
        $request->session()->flash('status', ['success' => 0, 'msg' => $mensagem]);
        throw ValidationException::withMessages(['transaction_date' => $mensagem]);
    }
}

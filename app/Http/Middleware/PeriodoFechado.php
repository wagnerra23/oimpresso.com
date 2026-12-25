<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\Utils\Util;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * US-ESTOQUE-009: compra, ajuste, transferência e ordem com data em período fechado não são lançados, mudados nem
 * excluídos. A empresa fecha com `php artisan suprimentos:regras {empresa} --ligar=periodo_fechado_ate --valor=20261130`;
 * sem a regra, nada muda. Confere a data do formulário e a do lançamento que já existe.
 */
final class PeriodoFechado
{
    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly Util $util) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $empresa = (int) $request->session()->get('user.business_id');
        $ate = $request->isMethodSafe() || $empresa <= 0 ? null : $this->regras->valor($empresa, 'periodo_fechado_ate');
        if (! is_int($ate)) {
            return $next($request);
        }
        $id = collect($request->route()?->parameters() ?? [])->first(fn ($v) => is_numeric($v)) ?? $request->input('purchase_id');
        $datas = array_filter([
            $request->filled('transaction_date') ? $this->util->uf_datetime_input((string) $request->input('transaction_date')) : null,
            $id === null ? null : Transaction::where('business_id', $empresa)->whereKey((int) $id)->value('transaction_date'),
        ]);
        foreach ($datas as $data) {
            if ((int) Carbon::parse((string) $data)->format('Ymd') <= $ate) {
                return $this->recusar($request, 'O período até '.Carbon::createFromFormat('Ymd', (string) $ate)?->format('d/m/Y').' está fechado. Use uma data depois dele.');
            }
        }

        return $next($request);
    }

    private function recusar(Request $request, string $mensagem): mixed
    {
        // As listas excluem por ajax e leem `success` e `msg`; o formulário volta com o erro no campo da data.
        if ($request->ajax() && ! $request->header('X-Inertia')) {
            return response()->json(['success' => false, 'msg' => $mensagem]);
        }
        $request->session()->flash('status', ['success' => 0, 'msg' => $mensagem]);
        throw ValidationException::withMessages(['transaction_date' => $mensagem]);
    }
}

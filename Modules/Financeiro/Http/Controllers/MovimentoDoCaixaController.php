<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\CashRegister;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Financeiro\Services\Recursos\MovimentoDoCaixa;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/** Sangria, suprimento e aprovação do fechamento do caixa (US-FIN-099). Função desligada na empresa: 404. */
final class MovimentoDoCaixaController extends Controller
{
    public function __construct(private readonly MovimentoDoCaixa $caixa, private readonly RecursosDoFinanceiro $recursos)
    {
    }

    public function store(Request $request, int $turno): RedirectResponse
    {
        $biz = (int) session('user.business_id');
        $this->recursos->exigir($biz, 'caixa_movimentos');
        $user = $request->user();
        abort_unless($user->can('close_cash_register'), 403);
        $dono = CashRegister::where('business_id', $biz)->findOrFail($turno)->user_id;
        // No caixa de outra pessoa só mexe quem vê os caixas da empresa.
        abort_unless((int) $dono === (int) $user->id || $user->can('view_cash_register'), 403);
        $d = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(MovimentoDoCaixa::TIPOS))],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:99999999', 'decimal:0,2'],
            'motivo' => ['required', 'string', 'max:255'],
            'conta_bancaria_id' => ['nullable', 'integer', Rule::exists('fin_contas_bancarias', 'id')->where('business_id', $biz)],
            'idempotency_key' => ['nullable', 'uuid'],
        ], ['motivo.required' => 'Escreva o motivo.', 'valor.*' => 'Informe um valor maior que zero, com no máximo duas casas.']);

        return $this->responder(fn () => $this->caixa->registrar($biz, $turno, $d['tipo'], (float) $d['valor'], $d['motivo'],
            isset($d['conta_bancaria_id']) ? (int) $d['conta_bancaria_id'] : null, (int) $user->id, $d['idempotency_key'] ?? null),
            $d['tipo'] === 'sangria' ? 'Retirada registrada.' : 'Reforço registrado.');
    }

    public function aprovar(Request $request, int $turno): RedirectResponse
    {
        $biz = (int) session('user.business_id');
        $this->recursos->exigir($biz, 'caixa_conferencia');
        abort_unless($request->user()->can('view_cash_register') && $request->user()->can('close_cash_register'), 403);

        return $this->responder(fn () => $this->caixa->aprovar($biz, $turno, (int) $request->user()->id), 'Fechamento conferido.');
    }

    private function responder(\Closure $fazer, string $ok): RedirectResponse
    {
        try {
            $fazer();
        } catch (\DomainException $e) {
            return back()->withErrors(['valor' => $e->getMessage()])->with('error', $e->getMessage());
        }

        return back()->with('success', $ok);
    }
}

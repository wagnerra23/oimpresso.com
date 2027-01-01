<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use Modules\NfeBrasil\Services\Tributacao\AliquotasDaDas;

/** POST /fiscal/config/aliquota-das — alíquotas do Simples de uma competência, na empresa da sessão (UC-FCFG-42). */
class AliquotaDaDasController extends Controller
{
    public function __invoke(Request $request, AliquotasDaDas $aliquotas): RedirectResponse
    {
        if (! $request->user()->can('superadmin') && ! $request->user()->can('fiscal.config.edit')) {
            abort(403, 'Sem permissão fiscal.config.edit');
        }
        $d = $request->validate([
            'competencia' => ['required', 'string', 'size:7'],
            'mercadoria' => ['nullable', 'numeric', 'decimal:0,4'],
            'servico' => ['nullable', 'numeric', 'decimal:0,4'],
            'corrigir' => ['boolean'],
        ], ['decimal' => 'Use até 4 casas depois da vírgula.', 'numeric' => 'Escreva só o número, por exemplo 8,50.']);
        $numero = fn (string $c): ?float => isset($d[$c]) ? (float) $d[$c] : null;

        try {
            $aliquotas->salvar((int) $request->session()->get('business.id'), $d['competencia'], $numero('mercadoria'), $numero('servico'), $request->user(), (bool) ($d['corrigir'] ?? false));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['competencia' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Alíquotas da DAS salvas.']);
    }
}

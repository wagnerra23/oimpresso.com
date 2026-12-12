<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;

/**
 * Conferência das cobranças: os títulos a receber em aberto que parecem errados, para o
 * financeiro arrumar antes de o motor cobrar (ADR 0496, ADR 0497 item 2). O motor não
 * cobra título suspeito; o dono pode dizer "está certo" por motivo, com nota opcional.
 *
 * Tier 0 (ADR 0093): a empresa é SEMPRE `session('user.business_id')`, e o serviço filtra
 * `business_id` em toda tabela. Só o dono da empresa (papel `Admin#<empresa>`) ou o
 * superadmin entra, a mesma checagem da tela de decisões.
 */
class ConferenciaController extends Controller
{
    public function index(Request $request, ConferenciaDeCobrancas $conferencia): Response
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $conferencia->conferir($businessId, self::hoje());

        return Inertia::render('Forja/Motor/Conferencia', [
            'titulos'    => $dados['titulos'],
            'totais'     => $dados['totais'],
            'geral'      => $dados['geral'],
            'conferidos' => $dados['conferidos'],
            'hoje'       => self::hoje()->toDateString(),
        ]);
    }

    public function marcar(Request $request, int $titulo, ConferenciaDeCobrancas $conferencia): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'motivo' => ['required', 'string', Rule::in(array_keys(ConferenciaDeCobrancas::MOTIVOS))],
            'nota'   => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $conferencia->marcar($businessId, $titulo, $dados['motivo'], (int) $request->user()->id, $dados['nota'] ?? null, self::hoje());
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['conferencia' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Marcado como conferido. Este motivo não aparece mais para este título.']);
    }

    /** Hoje no fuso da empresa piloto, o mesmo do ciclo do motor. */
    private static function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
    }

    /** Empresa da sessão, e só para o dono dela (ou superadmin). */
    private function empresaDoDono(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);

        $ehDono = (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) || $user->can('superadmin');
        abort_unless($ehDono, 403, 'Só o dono da empresa confere as cobranças do motor.');

        return $businessId;
    }
}

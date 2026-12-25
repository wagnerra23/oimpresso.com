<?php

namespace Modules\Financeiro\Http\Controllers\Advisor;

use App\Business;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Financeiro\Jobs\ExportarContasJob;
use Modules\Financeiro\Models\AdvisorBusinessAccess;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\ResultadoRecebido;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AdvisorPortalController — Dashboard /advisor (Onda 31 #57 US-FIN-037).
 *
 * Visão multi-business pro contador — cards de cada cliente acessível via
 * grant ATIVO. Clicar num card abre `/financeiro/relatorios?advisor_view=1&business_id=X`
 * (middleware AdvisorViewScope valida + readonly enforce).
 */
class AdvisorPortalController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:web-advisor');
    }

    /**
     * GET /advisor
     */
    public function index(): InertiaResponse
    {
        /** @var \Modules\Financeiro\Models\Advisor $advisor */
        $advisor = Auth::guard('web-advisor')->user();

        // Lista de businesses acessíveis via grant ativo + scope LGPD validado.
        $accesses = AdvisorBusinessAccess::query()
            ->where('advisor_id', $advisor->id)
            ->whereNull('revoked_at')
            ->whereNull('deleted_at')
            ->get();

        $businessIds = $accesses->pluck('business_id')->unique()->values()->all();

        $businesses = Business::query()
            ->whereIn('id', $businessIds)
            ->get(['id', 'name'])
            ->keyBy('id');

        $clientes = $accesses->map(function (AdvisorBusinessAccess $a) use ($businesses) {
            $biz = $businesses->get($a->business_id);
            return [
                'access_id' => $a->id,
                'business_id' => $a->business_id,
                'business_name' => $biz?->name ?? 'Cliente removido',
                'granted_at_label' => $a->granted_at?->locale('pt_BR')->isoFormat('DD/MM/YYYY'),
                'can_view_unificado' => $a->canViewUnificado(),
                'can_view_reports' => $a->canViewReports(),
                'has_consent' => $a->hasConsent(),
                // URLs read-only (middleware AdvisorViewScope força readonly).
                'url_unificado' => "/financeiro/unificado?advisor_view=1&business_id={$a->business_id}",
                // US-FIN-102: a tela do contador, na empresa que ligou o portal.
                'url_cliente' => app(RecursosDoFinanceiro::class)->ligado((int) $a->business_id, 'portal_do_contador') && $a->canViewReports() ? "/advisor/cliente/{$a->business_id}" : null,
                'url_relatorios' => "/financeiro/relatorios?advisor_view=1&business_id={$a->business_id}",
            ];
        });

        return Inertia::render('Financeiro/Advisor/Dashboard', [
            'advisor' => [
                'id' => $advisor->id,
                'nome' => $advisor->nome,
                'email' => $advisor->email,
                'referral_code' => $advisor->referral_code,
            ],
            'clientes' => $clientes,
            'total_clientes' => $clientes->count(),
        ]);
    }

    /** GET /advisor/cliente/{empresa}?mes= — o resultado do mês do cliente que deu acesso. Só leitura (US-FIN-102). */
    public function cliente(Request $request, int $empresa, ResultadoRecebido $resultado): InertiaResponse
    {
        $this->exigirAcesso($empresa);
        $mes = $this->mes($request);

        return Inertia::render('Financeiro/Advisor/Cliente', [
            'empresa' => ['id' => $empresa, 'nome' => (string) DB::table('business')->where('id', $empresa)->value('name')],
            'mes' => $mes,
            'quadro' => $resultado->doMes($empresa, $mes),
        ]);
    }

    /** GET /advisor/cliente/{empresa}/contas?mes= — as contas da competência em planilha. */
    public function contas(Request $request, int $empresa): StreamedResponse
    {
        $this->exigirAcesso($empresa);
        $mes = $this->mes($request);

        return response()->streamDownload(fn () => ExportarContasJob::escrever(fopen('php://output', 'wb'), DB::table('fin_titulos')->where('business_id', $empresa)->whereNull('deleted_at')->where('competencia_mes', $mes)),
            "contas-{$mes}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Tier 0: a empresa só abre com acesso vivo dado por ela a este contador, com o consentimento e a função ligada. */
    private function exigirAcesso(int $empresa): void
    {
        $a = AdvisorBusinessAccess::query()->where('advisor_id', Auth::guard('web-advisor')->id())->where('business_id', $empresa)->whereNull('revoked_at')->whereNull('deleted_at')->first();
        abort_unless($a !== null && $a->canViewReports() && $a->hasConsent() && app(RecursosDoFinanceiro::class)->ligado($empresa, 'portal_do_contador'), 404);
    }

    private function mes(Request $request): string
    {
        $mes = (string) $request->query('mes', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) ? $mes : now()->format('Y-m');
    }
}

<?php

namespace Modules\DiagnosticoFibro\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\DiagnosticoFibro\Services\Crm\VerificaCrm;

/**
 * Depois do DfibLiberado: as rotas de uso só respondem ao médico com CRM ativo na empresa da
 * sessão (US-DFIB-005 · ADR 0458 D2). Sem CRM, com CRM inativo ou declarado em outra empresa: 403.
 * Superadmin não é médico e não passa.
 */
class DfibMedico
{
    public function handle(Request $request, Closure $next)
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(VerificaCrm::class)->ativo($biz, (int) $request->user()?->id), 403, __('diagnosticofibro::diagnosticofibro.sem_crm'));

        return $next($request);
    }
}

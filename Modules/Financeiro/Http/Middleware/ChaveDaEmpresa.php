<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Middleware;

use App\Contracts\Acesso\PlanoDaEmpresa;
use App\Http\Middleware\SomenteLeituraSemAssinatura;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Tenancy\ContextoEmpresa;
use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Symfony\Component\HttpFoundation\Response;

/** Acha a empresa pela chave de integração, só pelo cabeçalho Authorization: Bearer (US-FIN-102). */
final class ChaveDaEmpresa
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos, private readonly ContextoEmpresa $contexto,
        private readonly PlanoDaEmpresa $plano, private readonly RegrasDaEmpresa $regras, private readonly ModuleUtil $modulos)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $chave = (string) $request->bearerToken();
        $c = strlen($chave) < 40 ? null : DB::table('fin_chaves_integracao')->where('chave', hash('sha256', $chave))->whereNull('revogada_em')->first(['id', 'business_id', 'created_by']);
        if ($c === null || ! $this->recursos->ligado((int) $c->business_id, 'chave_de_integracao')) {
            return response()->json(['message' => 'Chave inválida.'], 401);
        }
        // Sem usuário no pedido, as conferências do plano são feitas aqui, pela empresa da chave.
        if (! $request->isMethod('GET') && $this->plano->somenteLeitura((int) $c->business_id)) {
            return response()->json(['message' => SomenteLeituraSemAssinatura::PLANO_VENCIDO], 403);
        }
        if ($this->regras->vale('conferir_modulos_do_plano', (int) $c->business_id) && ! $this->modulos->hasThePermissionInSubscription((int) $c->business_id, 'financeiro_module')) {
            return response()->json(['message' => 'Este módulo não faz parte do plano da empresa.'], 403);
        }
        DB::table('fin_chaves_integracao')->where('id', $c->id)->update(['usada_em' => now()]);
        $request->attributes->set('empresa', (int) $c->business_id);
        $request->attributes->set('autor', (int) $c->created_by);

        return $this->contexto->comEmpresa((int) $c->business_id, fn () => $next($request));
    }
}

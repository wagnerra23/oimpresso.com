<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Middleware;

use App\Tenancy\ContextoEmpresa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Symfony\Component\HttpFoundation\Response;

/** Acha a empresa pela chave de integração, só pelo cabeçalho Authorization: Bearer (US-FIN-102). */
final class ChaveDaEmpresa
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos, private readonly ContextoEmpresa $contexto)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $chave = (string) $request->bearerToken();
        $c = strlen($chave) < 40 ? null : DB::table('fin_chaves_integracao')->where('chave', hash('sha256', $chave))->whereNull('revogada_em')->first(['id', 'business_id', 'created_by']);
        if ($c === null || ! $this->recursos->ligado((int) $c->business_id, 'chave_de_integracao')) {
            return response()->json(['message' => 'Chave inválida.'], 401);
        }
        DB::table('fin_chaves_integracao')->where('id', $c->id)->update(['usada_em' => now()]);
        $request->attributes->set('empresa', (int) $c->business_id);
        $request->attributes->set('autor', (int) $c->created_by);

        return $this->contexto->comEmpresa((int) $c->business_id, fn () => $next($request));
    }
}

<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/** Rota de função nova só responde quando a empresa ligou a função. */
class RecursoLigado
{
    public function handle(Request $request, Closure $next, string $recurso): mixed
    {
        $businessId = (int) ($request->session()->get('user.business_id') ?? $request->user()?->business_id ?? 0);
        abort_unless(app(RecursosDaOficina::class)->ligado($businessId, $recurso), 404);

        return $next($request);
    }
}

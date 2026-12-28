<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class Timezone
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $timezone = config('app.timezone');

        // Rotas API nao tem session store configurado — check defensivo
        // pra nao quebrar em /api/*, /connector/api/*, etc.
        $hasSession = $request->hasSession();

        if ($hasSession && $request->session()->has('business_timezone')) {
            $timezone = $request->session()->get('business_timezone');
        } elseif ($hasSession && $request->session()->has('business')) {
            $business = $request->session()->get('business');
            $business_tz = is_object($business)
                ? ($business->time_zone ?? null)
                : ($business['time_zone'] ?? null);
            if (! empty($business_tz)) {
                $timezone = $business_tz;
            }
        } elseif (Auth::check() && optional(Auth::user()->business)->time_zone) {
            $timezone = Auth::user()->business->time_zone;
        }

        self::usar($timezone);

        return $next($request);
    }

    /** O fuso da requisição. Fora daqui, só quem atende sem sessão (o terminal da loja) chama, com o fuso da empresa dele. */
    public static function usar(string $fuso): void
    {
        config(['app.timezone' => $fuso]);
        date_default_timezone_set($fuso);
    }
}

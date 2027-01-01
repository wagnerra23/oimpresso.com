<?php

declare(strict_types=1);

namespace Modules\Direitos\Http\Middleware;

use App\Http\Middleware\AdminSidebarMenu;
use App\Http\Middleware\Language;
use App\Http\Middleware\SetSessionData;
use App\Http\Middleware\Timezone;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * O guia de direitos é público, mas também é item do menu. Para quem entrou no sistema, monta a empresa e o menu, como em
 * qualquer tela, e a página abre dentro dele. Sem login, nada muda: não pede entrada nem guarda dado.
 */
final class MenuParaQuemEntrou
{
    public const NO_SISTEMA = 'direitos.no_sistema';

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = $request->user();
        // Cliente da empresa (portal) e outros tipos de conta não têm o menu: para eles, a página pública.
        if (! $pessoa instanceof User || $pessoa->user_type === 'user_customer' || (int) $pessoa->business_id === 0) {
            return $next($request);
        }
        $request->attributes->set(self::NO_SISTEMA, true);

        return app(Pipeline::class)->send($request)
            ->through([SetSessionData::class, Language::class, Timezone::class, AdminSidebarMenu::class])
            ->then($next);
    }
}

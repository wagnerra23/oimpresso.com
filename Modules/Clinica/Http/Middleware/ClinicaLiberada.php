<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Middleware;

use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Http\Request;
use Modules\Clinica\Services\CriarClinica;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telas da clínica: a empresa da sessão tem o pacote `clinica_module` (plano Grátis) e a pessoa tem
 * `clinica.acesso` (qualquer nível). Habilitação é sempre por pacote + papel, nunca por if de empresa.
 */
class ClinicaLiberada
{
    private const SEM_ACESSO = 'Sua empresa não tem o módulo Clínica ou seu usuário não tem acesso a ele.';

    public function handle(Request $request, Closure $next): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_unless($biz > 0 && $user !== null, 403);
        abort_unless((bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, CriarClinica::PACOTE, 'superadmin_package'), 403, self::SEM_ACESSO);
        abort_unless($user->can('clinica.acesso'), 403, self::SEM_ACESSO);

        return $next($request);
    }
}
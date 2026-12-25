<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Services\Menu\MenuPorRamo;
use App\Services\Support\SupportAccessService;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Liga e desliga o menu por ramo (ADR 0511) na empresa aberta. Só o superadmin: a chave não é da empresa cliente. */
class MenuPorRamoController extends Controller
{
    public function definir(Request $request, FuncoesDaEmpresa $funcoes): RedirectResponse
    {
        abort_unless(self::podeLigar($request), 403);
        $ligar = $request->validate(['ligar' => ['required', 'boolean']])['ligar'];
        $empresa = (int) $request->session()->get('user.business_id');
        $funcoes->definir($empresa, MenuPorRamo::AREA, MenuPorRamo::FUNCAO, (bool) $ligar, [], (int) self::quem($request)?->id);

        return back()->with('success', $ligar ? 'Menu por ramo ligado nesta empresa.' : 'Menu por ramo desligado nesta empresa.');
    }

    public static function podeLigar(Request $request): bool
    {
        $quem = self::quem($request);

        return (int) $request->session()->get('user.business_id') > 0 && $quem !== null
            && ($quem->can('superadmin') || app(SupportAccessService::class)->isSuperadmin($quem));
    }

    /** Quem está usando: dentro da conta de um cliente (`sign-in-as-user`), é quem abriu a conta. */
    private static function quem(Request $request): ?User
    {
        $origem = (int) ($request->session()->get('acesso_plataforma_por') ?? $request->session()->get('previous_user_id'));

        // O portal do contador entra com outro tipo de conta, que não liga nada aqui.
        $pessoa = $origem > 0 ? User::find($origem) : $request->user();

        return $pessoa instanceof User ? $pessoa : null;
    }
}

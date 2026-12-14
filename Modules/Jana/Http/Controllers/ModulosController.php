<?php

declare(strict_types=1);

namespace Modules\Jana\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Jana\Services\Modulos\ModulosConectados;

/** Configurações dos módulos conectados, gerenciadas pela Jana (ADR 0501). */
class ModulosController extends Controller
{
    /** `valor` do ajuste; `confirmado` = a pessoa leu o aviso e disse sim. */
    public function salvar(Request $request, ModulosConectados $modulos, string $modulo, string $ajuste): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        try {
            $modulos->salvar($request->user(), $businessId, $modulo, $ajuste, $request->input('valor'), $request->boolean('confirmado'));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['valor' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Configuração salva.']);
    }
}

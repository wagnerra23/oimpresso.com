<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;

/**
 * "Seu jeito de escrever" (US-FORJA-016, onda C): o dono esquece um traço aprendido ou recomeça tudo.
 *
 * Aprender é sozinho, com as edições que o dono faz nos cartões ({@see JeitoDoDono::registrar}); aqui só
 * se desfaz o que foi aprendido. Só o DONO da empresa ({@see DonoDaEmpresa::confere}: papel Admin#empresa,
 * ativo, com login): superadmin vê a tela do motor, mas não mexe no jeito de escrever de ninguém. Tudo
 * filtrado pela empresa da sessão (traço de outra empresa = não encontrado).
 */
class JeitoDeEscreverController extends Controller
{
    public function esquecer(Request $request, int $traco, JeitoDoDono $jeito): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($jeito->esquecer($businessId, $traco, $userId));
    }

    public function recomecar(Request $request, JeitoDoDono $jeito): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($jeito->recomecar($businessId, $userId));
    }

    /** @return array{0: int, 1: int} empresa da sessão e o dono */
    private function dono(Request $request): array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);
        abort_unless(app(DonoDaEmpresa::class)->confere($businessId, (int) $user->id), 403, 'Só o dono da empresa muda o jeito de escrever do gerente.');

        return [$businessId, (int) $user->id];
    }

    /** @param  array{ok: bool, mensagem: string}  $r */
    private static function volta(array $r): RedirectResponse
    {
        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors(['jeito' => $r['mensagem']]);
    }
}

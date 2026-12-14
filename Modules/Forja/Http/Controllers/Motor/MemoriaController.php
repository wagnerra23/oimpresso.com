<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;

/**
 * "O que o gerente sabe de você" (US-FORJA-015, onda C): o dono anota, muda, apaga, confirma ou
 * descarta um palpite, e escolhe por quantos dias o "já falei com ele" segura. A tela lê pela prop
 * `memoria` do motor ({@see MemoriaDoDono::paraTela}).
 *
 * Só o DONO da empresa ({@see DonoDaEmpresa::confere}): superadmin e funcionário levam 403. A
 * empresa vem da sessão; item de outra empresa não é achado (o serviço filtra por `business_id`).
 */
class MemoriaController extends Controller
{
    public function lembrar(Request $request, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        $dados = $request->validate([
            'tipo'     => ['required', 'string', Rule::in(MemoriaDoDono::TIPOS)],
            'texto'    => ['required', 'string', 'min:3', 'max:'.MemoriaDoDono::LIMITE_TEXTO],
            'vence_em' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return self::volta($memoria->lembrar($businessId, $userId, $dados['tipo'], $dados['texto'], null, $dados['vence_em'] ?? null));
    }

    public function editar(Request $request, string $item, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        $dados = $request->validate([
            'tipo'     => ['nullable', 'string', Rule::in(MemoriaDoDono::TIPOS)],
            'texto'    => ['nullable', 'string', 'min:3', 'max:'.MemoriaDoDono::LIMITE_TEXTO],
            'vence_em' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return self::volta($memoria->editar($businessId, $item, $userId, $dados['texto'] ?? null, $dados['vence_em'] ?? null, $dados['tipo'] ?? null));
    }

    public function apagar(Request $request, string $item, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($memoria->apagar($businessId, $item, $userId));
    }

    public function confirmar(Request $request, string $item, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($memoria->confirmar($businessId, $item, $userId));
    }

    public function descartar(Request $request, string $item, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($memoria->descartar($businessId, $item, $userId));
    }

    public function diasJaFalei(Request $request, MemoriaDoDono $memoria): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        $dados = $request->validate(['dias' => ['required', 'integer', 'min:1', 'max:'.MemoriaDoDono::DIAS_MAXIMO]]);

        return self::volta($memoria->mudarDiasJaFalei($businessId, (int) $dados['dias'], $userId));
    }

    /** @return array{0: int, 1: int} empresa da sessão e o dono */
    private function dono(Request $request): array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);
        abort_unless(app(DonoDaEmpresa::class)->confere($businessId, (int) $user->id), 403, 'Só o dono da empresa mexe na memória do gerente.');

        return [$businessId, (int) $user->id];
    }

    /** @param  array{ok: bool, mensagem: string}  $r */
    private static function volta(array $r): RedirectResponse
    {
        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors(['memoria' => $r['mensagem']]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos;

/**
 * Trabalho longo do gerente (US-FORJA-017, onda C): o dono cancela um trabalho em andamento.
 *
 * Pedir é só pela conversa ("Pergunte ao motor" ou Jana); parar e retomar usam as rotas da tarefa
 * do gerente ({@see GerenteController}). Só o DONO da empresa ({@see DonoDaEmpresa::confere});
 * trabalho de outra empresa = não encontrado (o serviço filtra pela empresa da sessão).
 */
class TrabalhoLongoController extends Controller
{
    public function cancelar(Request $request, int $trabalho, TrabalhosLongos $longos): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);
        abort_unless(app(DonoDaEmpresa::class)->confere($businessId, (int) $user->id), 403, 'Só o dono da empresa cancela trabalhos do gerente.');

        $r = $longos->cancelar($businessId, $trabalho, (int) $user->id, CarbonImmutable::now());

        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors(['trabalho' => $r['mensagem']]);
    }
}

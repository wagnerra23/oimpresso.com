<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Fisio\Services\Documentos\CertificadosDosProfissionais;

/**
 * O fisioterapeuta guarda o próprio A1 (e-CPF) para assinar os documentos que emite
 * (US-FISIO-090). Só o dele, só na empresa da sessão; exige `fisio.editar` (quem emite documento).
 * O log leva só empresa e usuário.
 */
class MeuCertificadoController extends Controller
{
    public function store(Request $request, CertificadosDosProfissionais $certificados): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $dados = $request->validate([
            'arquivo' => ['required', 'file', 'max:64'],
            'senha' => ['required', 'string', 'max:200'],
        ]);
        $biz = (int) $request->session()->get('user.business_id');
        $uid = (int) $request->user()->id;

        $situacao = $certificados->guardar($biz, $uid, (string) file_get_contents($dados['arquivo']->getRealPath()), (string) $dados['senha']);
        activity('fisio')->causedBy($request->user())->withProperties(['business_id' => $biz, 'user_id' => $uid])->log('certificado_profissional_salvo');

        return response()->json(['certificado' => $situacao]);
    }

    public function destroy(Request $request, CertificadosDosProfissionais $certificados): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $uid = (int) $request->user()->id;

        $certificados->remover($biz, $uid);
        activity('fisio')->causedBy($request->user())->withProperties(['business_id' => $biz, 'user_id' => $uid])->log('certificado_profissional_removido');

        return response()->json(['certificado' => null]);
    }
}

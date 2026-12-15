<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Contracts\Notificacao\PushNoApp;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Aparelho do app das lojas para receber push — de qualquer usuário da empresa, não só de quem bate ponto
 * (a rota do Ponto segue com a regra dela). Primeiro uso: a Jana avisando o dono. Contrato em
 * memory/requisitos/AppMobile/api/tela-25-decisoes-da-jana.md.
 *
 * Tier 0 (ADR 0093): empresa e usuário vêm SEMPRE do token; o corpo traz só o token do aparelho e a plataforma.
 */
class PushController extends Controller
{
    public function __construct(private PushNoApp $push) {}

    /** POST /api/app/push/dispositivo { token, plataforma: android|ios } → { ativo: true } */
    public function registrar(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'token' => ['required', 'string', 'max:255'],
            'plataforma' => ['required', 'in:android,ios'],
        ]);
        if ($v->fails()) {
            return response()->json(['erro' => 'validacao', 'campos' => array_map(fn ($m) => $m[0], $v->errors()->toArray())], 422);
        }
        $user = $request->user();
        $this->push->registrar((int) $user->business_id, (int) $user->id, (string) $request->input('token'), (string) $request->input('plataforma'));

        return response()->json(['ativo' => true]);
    }

    /** DELETE /api/app/push/dispositivo { token } → { ativo: false } */
    public function desativar(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), ['token' => ['required', 'string', 'max:255']]);
        if ($v->fails()) {
            return response()->json(['erro' => 'validacao', 'campos' => array_map(fn ($m) => $m[0], $v->errors()->toArray())], 422);
        }
        $user = $request->user();
        $this->push->desativar((int) $user->business_id, (int) $user->id, (string) $request->input('token'));

        return response()->json(['ativo' => false]);
    }
}

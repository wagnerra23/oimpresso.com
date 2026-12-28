<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\Acesso\AcessoDoAplicativo;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\TokenEmUso;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Passport;

/** Sair do aplicativo: encerra só o acesso deste aparelho, com a renovação. */
final class SairController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $eu */
        $eu = $request->user();
        $id = TokenEmUso::de($eu)['id'];
        if ($id !== null) {
            AcessoDoAplicativo::encerrar(Passport::token()->newQuery()->whereKey($id)->where('user_id', $eu->id));
            app(RegistroDeAcesso::class)->aconteceu($eu, 'saiu_do_aplicativo', (int) $eu->business_id);
        }

        return response()->json(['ok' => true]);
    }
}

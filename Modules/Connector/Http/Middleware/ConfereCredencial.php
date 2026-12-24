<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Middleware;

use App\Services\Acesso\RegrasDaCredencial;
use App\Services\Acesso\TokenEmUso;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Aplica o que foi definido para a credencial que emitiu o acesso. Sem regra definida, nada muda. */
final class ConfereCredencial
{
    public function __construct(private readonly RegrasDaCredencial $regras) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = $request->user('api') ?? $request->user();
        $client = $pessoa instanceof User ? TokenEmUso::de($pessoa)['client'] : 0;
        // O usuário central do programa instalado nunca passa por aqui: ele não pode ser alterado.
        $central = $pessoa instanceof User && in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);
        $recusa = $client > 0 && ! $central ? $this->regras->recusa($request, $client) : null;
        if ($recusa === null) {
            return $next($request);
        }

        return response()->json(['success' => false, 'message' => $recusa['msg']], $recusa['codigo'],
            isset($recusa['espera']) ? ['Retry-After' => (string) $recusa['espera']] : []);
    }
}

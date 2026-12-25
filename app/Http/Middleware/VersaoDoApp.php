<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplicativo mais antigo que `acesso.app_versao_minima` recebe 426 com o aviso para atualizar. O aplicativo
 * diz a versão em `X-App-Versao`; quem não diz é de antes do cabeçalho e conta como antigo. Vazio aceita todos.
 */
final class VersaoDoApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $minima = (string) app(\App\Services\Acesso\RegrasDaPlataforma::class)->valor('app_versao_minima');
        $minha = preg_replace('/[^0-9.].*$/', '', trim((string) $request->header('X-App-Versao')));
        if ($minima === '' || ($minha !== '' && version_compare((string) $minha, $minima, '>='))) {
            return $next($request);
        }

        return response()->json(['message' => 'Esta versão do aplicativo não funciona mais. Atualize para continuar.', 'atualizar' => true, 'versao_minima' => $minima], 426);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Business;
use App\Services\Acesso\RegistroDeAcesso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quem baixou planilha ou arquivo de dados fica na auditoria, em qualquer tela. PDF e foto não contam. */
final class RegistraExportacao
{
    private const ARQUIVO_DE_DADOS = '/filename\*?=[^;]*\.(csv|xlsx?|ods|json|xml|zip|txt|rem)\b/i';

    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);
        $empresa = $request->hasSession() ? (int) $request->session()->get('user.business_id') : 0;
        $dispositivo = (string) $resposta->headers->get('Content-Disposition');
        if ($empresa < 1 || ! $resposta->isSuccessful() || $request->user() === null
            || preg_match(self::ARQUIVO_DE_DADOS, $dispositivo) !== 1
            || $request->attributes->has(RegistroDeAcesso::EXPORTACAO)) {
            return $resposta;
        }

        try {
            $registro = Business::query()->find($empresa);
            $registro && app(RegistroDeAcesso::class)->aconteceu($registro, 'dados_exportados', $empresa, ['o_que' => (string) ($request->route()?->uri() ?? $request->path())]);
        } catch (\Throwable $e) {
            report($e); // o arquivo já está pronto: a falha do registro não tira o arquivo de quem pediu
        }

        return $resposta;
    }
}

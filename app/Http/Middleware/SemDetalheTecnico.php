<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Falha interna chega à pessoa como mensagem simples. Muitas telas devolvem o texto da exceção; quando ele
 * é de programa ou de banco, sai daqui trocado e o original fica só no registro do servidor.
 */
final class SemDetalheTecnico
{
    private const TECNICO = '~SQLSTATE\[|File:/|\.php(?::\d+|Line:|\son line\s)|\bStack trace\b|Undefined (?:array key|variable|property|index|offset)|Attempt to read property|Call to (?:a member function|undefined)|must be of (?:the )?type |No query results for model|Class "[^"]+" not found|cURL error \d+~';

    private const TAMANHO = 65536;

    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        if ($request->hasSession() && is_array($status = $request->session()->get('status')) && $this->tecnico($status['msg'] ?? null)) {
            $request->session()->flash('status', ['msg' => $this->trocar($status['msg'])] + $status);
        }
        if ($resposta instanceof JsonResponse && ! $request->header('X-Inertia') && ($resposta->getStatusCode() >= 400 || ! $request->isMethod('GET'))
            && strlen((string) $resposta->getContent()) <= self::TAMANHO && preg_match(self::TECNICO, stripslashes((string) $resposta->getContent())) === 1) {
            $corpo = $resposta->getData(true);
            if (is_array($corpo)) {
                $resposta->setData($this->limpar($corpo));
            }
        }

        return $resposta;
    }

    /**
     * Só as chaves de mensagem: dado que a pessoa gravou (uma nota com ".php" no texto) não muda.
     *
     * @param  array<mixed>  $corpo
     * @return array<mixed>
     */
    private function limpar(array $corpo): array
    {
        unset($corpo['trace'], $corpo['exception'], $corpo['file'], $corpo['line']);
        foreach (['msg', 'message', 'error', 'erro', 'mensagem'] as $chave) {
            if ($this->tecnico($corpo[$chave] ?? null)) {
                $corpo[$chave] = $this->trocar($corpo[$chave]);
            }
        }

        return $corpo;
    }

    private function tecnico(mixed $texto): bool
    {
        return is_string($texto) && preg_match(self::TECNICO, $texto) === 1;
    }

    private function trocar(string $original): string
    {
        Log::error('Falha interna mostrada como mensagem simples', ['original' => mb_substr($original, 0, 500)]);

        return (string) __('messages.something_went_wrong');
    }
}

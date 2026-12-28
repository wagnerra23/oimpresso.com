<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\MotivoDaRecusa;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Falha interna chega à pessoa como mensagem simples. Muitas telas devolvem o texto da exceção; quando ele
 * é de programa ou de banco, sai daqui trocado e o original fica só no registro do servidor.
 */
final class SemDetalheTecnico
{
    private const TECNICO = '~SQLSTATE\[|File:/|\.php(?::\d+|Line:|\son line\s)|\bStack trace\b|Undefined (?:array key|variable|property|index|offset)|Attempt to read property|Call to (?:a member function|undefined)|must be of (?:the )?type |No query results for model|Class "[^"]+" not found|cURL error \d+~';

    private const TAMANHO = 65536;

    private const MENSAGENS = ['msg', 'message', 'error', 'erro', 'mensagem'];

    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        if ($request->hasSession()) {
            $this->limparSessao($request->session());
        }
        if (MotivoDaRecusa::houve()) {
            $this->dizerOMotivo($request, $resposta);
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

    /** A trava recusou lá dentro e a tela trocou o motivo por "algo deu errado": a pessoa lê o motivo. */
    private function dizerOMotivo(Request $request, Response $resposta): void
    {
        $status = $request->hasSession() ? $request->session()->get('status') : null;
        if (is_array($status) && ($motivo = MotivoDaRecusa::noLugarDe($status['msg'] ?? null)) !== null) {
            $request->session()->flash('status', ['msg' => $motivo] + $status);
        }
        $corpo = $resposta instanceof JsonResponse && strlen((string) $resposta->getContent()) <= self::TAMANHO ? $resposta->getData(true) : null;
        if (is_array($corpo) && ($motivo = MotivoDaRecusa::noLugarDe($corpo['msg'] ?? null)) !== null) {
            $resposta->setData(['msg' => $motivo] + $corpo);
        }
    }

    /** O que a próxima tela vai mostrar: o aviso do topo e os erros de cada campo. */
    private function limparSessao(Session $sessao): void
    {
        $status = $sessao->get('status');
        if (is_array($status) && $this->tecnico($status['msg'] ?? null)) {
            $sessao->flash('status', ['msg' => $this->trocar($status['msg'])] + $status);
        }
        foreach (['status', ...self::MENSAGENS] as $chave) {
            if ($this->tecnico($texto = $sessao->get($chave))) {
                $sessao->flash($chave, $this->trocar($texto));
            }
        }
        $erros = $sessao->get('errors');
        if ($erros instanceof ViewErrorBag) {
            foreach ($erros->getBags() as $nome => $saco) {
                $limpos = $this->limparErros($saco->getMessages());
                if ($limpos !== $saco->getMessages()) {
                    $erros->put($nome, new MessageBag($limpos));
                }
            }
        }
    }

    /**
     * Erros por campo: a mensagem técnica troca, o campo e as outras mensagens ficam.
     *
     * @param  array<mixed>  $erros
     * @return array<mixed>
     */
    private function limparErros(array $erros): array
    {
        return array_map(fn ($e) => is_array($e) ? $this->limparErros($e) : ($this->tecnico($e) ? $this->trocar($e) : $e), $erros);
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
        if (is_array($corpo['errors'] ?? null)) {
            $corpo['errors'] = $this->limparErros($corpo['errors']);
        }
        foreach (self::MENSAGENS as $chave) {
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

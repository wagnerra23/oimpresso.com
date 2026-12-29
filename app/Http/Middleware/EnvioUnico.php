<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * US-ESTOQUE-006: o clique duplo em Salvar grava uma vez só.
 *
 * O mesmo usuário mandando o MESMO corpo para a mesma rota em poucos segundos é repetição, não um segundo
 * lançamento. A primeira requisição marca o envio (`Cache::add` é atômico, então vale também para as duas
 * ao mesmo tempo); a repetida volta para a lista com o aviso e não chega ao controller. Se a primeira não
 * gravou (validação, erro), a marca sai e o usuário pode tentar de novo na hora.
 */
final class EnvioUnico
{
    public const SEGUNDOS = 20;

    public function handle(Request $request, Closure $next): mixed
    {
        if (! $request->isMethod('POST') || $request->user() === null) {
            return $next($request);
        }

        $chave = 'envio-unico:'.$request->user()->id.':'.sha1($request->path().'|'.json_encode($this->corpo($request->except(['_token']))));
        if (! Cache::add($chave, 1, self::SEGUNDOS)) {
            $texto = 'Este lançamento já foi enviado. O clique repetido não gravou de novo.';
            $aviso = ['success' => 1, 'msg' => $texto, 'mensagem' => $texto]; // 'mensagem' é a chave que os controles de /suprimentos mostram

            return $request->ajax() && ! $request->header('X-Inertia')
                ? response()->json($aviso)
                : redirect($request->path())->with('status', $aviso);
        }

        try {
            $resposta = $next($request);
        } catch (\Throwable $e) {
            Cache::forget($chave);
            throw $e;
        }
        if ((int) (session('status')['success'] ?? 0) !== 1) {
            Cache::forget($chave);
        }

        return $resposta;
    }

    /** Arquivo não vira JSON: entra o nome e o tamanho. */
    private function corpo(mixed $valor): mixed
    {
        if ($valor instanceof UploadedFile) {
            return [$valor->getClientOriginalName(), $valor->getSize()];
        }

        return is_array($valor) ? array_map(fn ($v) => $this->corpo($v), $valor) : $valor;
    }
}

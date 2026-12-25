<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Desenvolvimento;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Closure;
use DomainException;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A resposta das ações da Equipe: a frase pronta para mostrar, ou por que não deu. */
trait RespondeNaTela
{
    /** @param  Closure(User): (string|array<string, mixed>)  $acao  a frase, ou os dados com `msg` */
    protected function fazer(string $recurso, Closure $acao): JsonResponse
    {
        abort_unless(Recursos::ligado($recurso), 404);

        return $this->responder($acao);
    }

    /** @param  Closure(User): (string|array<string, mixed>)  $acao */
    protected function responder(Closure $acao): JsonResponse
    {
        /** @var User $eu */
        $eu = auth()->user();
        try {
            $r = $acao($eu);

            return response()->json(['ok' => true] + (is_array($r) ? $r : ['msg' => $r]));
        } catch (DomainException|RuntimeException $e) {
            // Só a recusa escrita por nós vira frase. Banco, 404 e o resto que também é RuntimeException seguem.
            throw_unless(in_array($e::class, [DomainException::class, RuntimeException::class], true), $e);

            return response()->json(['ok' => false, 'msg' => $e->getMessage()], 422);
        }
    }
}

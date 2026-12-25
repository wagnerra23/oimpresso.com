<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Lista no lugar de uma data (`inicio[]=x`) ou da busca vira aviso 422. O validador do framework compara datas entre
 * campos (`after:inicio`) sem conferir antes se o outro campo é texto, e a lista derrubava a tela com erro 500.
 */
class DataEhTexto
{
    private const DATA = '/^(data(_\w+)?|dia|de|ate|inicio|fim|semana|mes|prazo|vale_(de|ate)|\w+_(em|para))$/';

    private const BUSCA = ['q', 'placa', 'lojas'];

    public function handle(Request $request, Closure $next)
    {
        abort_if($this->temLista($request->all()), 422, 'Confira as datas: uma delas não é uma data.');
        foreach (self::BUSCA as $campo) {
            abort_if(is_array($request->query($campo)), 422, 'Escreva a busca como texto.');
        }

        return $next($request);
    }

    /** @param array<array-key, mixed> $dados */
    private function temLista(array $dados): bool
    {
        foreach ($dados as $campo => $valor) {
            if (is_array($valor) && ((is_string($campo) && preg_match(self::DATA, $campo) === 1) || $this->temLista($valor))) {
                return true;
            }
        }

        return false;
    }
}

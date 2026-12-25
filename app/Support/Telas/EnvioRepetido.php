<?php

declare(strict_types=1);

namespace App\Support\Telas;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * O mesmo envio grava uma vez só. O formulário manda uma chave por abertura (`_chave`); sem ela, em
 * lançamento que não tem outra trava, vale o mesmo corpo da mesma pessoa em poucos segundos. Se a
 * gravação falhou, a marca sai e a pessoa tenta de novo na hora.
 */
final class EnvioRepetido
{
    public const AVISO = 'Este lançamento já foi enviado. O clique repetido não gravou de novo.';

    /**
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T|null null quando é repetição
     */
    public static function umaVez(Request $r, Closure $fn, bool $pelaCopia = false): mixed
    {
        $chave = $r->input('_chave');
        $temChave = is_string($chave) && $chave !== '';
        if (! $temChave && ! $pelaCopia) {
            return $fn();
        }
        $k = 'envio-repetido:'.((int) $r->user()?->getAuthIdentifier()).':'.sha1($r->path().'|'.($temChave ? $chave : (string) json_encode($r->except(['_token']))));
        if (! Cache::add($k, 1, $temChave ? 3600 : 20)) {
            return null;
        }
        try {
            return $fn();
        } catch (Throwable $e) {
            Cache::forget($k);
            throw $e;
        }
    }
}

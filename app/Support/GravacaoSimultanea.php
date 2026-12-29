<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\ConcurrencyErrorDetector;
use Throwable;

/**
 * Duas gravações disputaram a mesma linha e o banco desfez uma delas (UC-VNUM-03): impasse, espera longa ou, no MariaDB
 * 11.6.2 em diante, "Record has changed since last read" (erro 1020). Nada foi gravado: basta salvar de novo.
 *
 * Quem reconhece o erro é o próprio Laravel, a mesma lista que o `DB::transaction($fn, 3)` usa para repetir.
 */
final class GravacaoSimultanea
{
    public const MENSAGEM = 'Outra gravação aconteceu no mesmo instante e esta não foi gravada. Salve de novo.';

    /** A mensagem para quem está na tela quando foi este o motivo; nula para qualquer outro erro. */
    public static function mensagemDe(Throwable $e): ?string
    {
        for ($causa = $e; $causa !== null; $causa = $causa->getPrevious()) {
            if ((new ConcurrencyErrorDetector())->causedByConcurrencyError($causa)) {
                return self::MENSAGEM;
            }
        }

        return null;
    }
}

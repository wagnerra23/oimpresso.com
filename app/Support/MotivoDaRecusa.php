<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Trava que recusa dentro do modelo passa pelo `catch` das telas, e muitas trocam o motivo por "algo deu errado". Quem
 * recusa anota aqui, e `SemDetalheTecnico` devolve o motivo à pessoa no lugar da mensagem genérica.
 */
final class MotivoDaRecusa
{
    private const CHAVE = 'motivo_da_recusa';

    public static function anotar(ValidationException $recusa): ValidationException
    {
        request()->attributes->set(self::CHAVE, (string) collect($recusa->errors())->flatten()->first());

        return $recusa;
    }

    public static function houve(): bool
    {
        return request()->attributes->has(self::CHAVE);
    }

    /** O motivo, se este texto é a mensagem genérica e houve recusa neste pedido. */
    public static function noLugarDe(mixed $texto): ?string
    {
        $motivo = request()->attributes->get(self::CHAVE);

        return is_string($motivo) && $motivo !== '' && $texto === __('messages.something_went_wrong') ? $motivo : null;
    }
}

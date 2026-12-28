<?php

declare(strict_types=1);

namespace Modules\Fisio\Casts;

use App\Casts\CifradoEmRepouso;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Texto livre da ficha (medicamento, anotação do exercício, recado). É o par do {@see CorpoClinico} para
 * coluna de texto: com a função `cifrar` ligada, o que for gravado fica cifrado; desligada, grava como
 * sempre. Lê os dois jeitos, e nada antigo é regravado sozinho.
 */
final class TextoClinico extends CifradoEmRepouso implements ComparesCastableAttributes
{
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return CorpoClinico::cifra($model, $attributes) ? Crypt::encryptString((string) $value) : (string) $value;
    }

    /** O texto cifrado muda a cada gravação: compara o que está escrito, para não acusar mudança onde não houve. */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return self::pareceCifrado((string) $firstValue) === self::pareceCifrado((string) $secondValue)
            && self::abrir($firstValue === null ? null : (string) $firstValue) === self::abrir($secondValue === null ? null : (string) $secondValue);
    }
}

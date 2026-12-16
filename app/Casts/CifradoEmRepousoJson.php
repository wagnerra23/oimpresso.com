<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Lista ou objeto clínico (JSON) cifrado em repouso, irmão de {@see CifradoEmRepouso} (ADR 0473 · C1-09).
 *
 * Grava o JSON cifrado com a APP_KEY. Lê o cifrado e, enquanto o legado não for cifrado por
 * `php artisan clinico:cifrar-legado`, também o JSON em texto puro que já estava no banco. A coluna
 * precisa ser LONGTEXT: o texto cifrado não é JSON válido e o MySQL recusaria numa coluna JSON.
 *
 * @implements CastsAttributes<array<array-key, mixed>|null, string|null>
 */
class CifradoEmRepousoJson implements CastsAttributes
{
    /** @return array<array-key, mixed>|null */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }
        $texto = (string) $value;
        if (CifradoEmRepouso::pareceCifrado($texto)) {
            $texto = Crypt::decryptString($texto);
        }
        $dados = json_decode($texto, true);

        return is_array($dados) ? $dados : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return Crypt::encryptString((string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}

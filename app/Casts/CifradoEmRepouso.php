<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Campo clínico cifrado em repouso (PR C1 · ADR 0472 · C1-09).
 *
 * Grava sempre cifrado com a APP_KEY (AES-256-CBC + MAC do Laravel). Lê o cifrado e, durante a
 * migração, também o texto puro que já estava no banco: as tabelas clínicas têm trigger de
 * imutabilidade (registro assinado não se altera), então o legado NÃO é reescrito em massa — ele
 * continua legível e é cifrado por `php artisan clinico:cifrar-legado` só onde o banco deixa.
 *
 * Valor que parece cifrado e não abre (APP_KEY trocada) NÃO vira texto: lança, para nunca mostrar
 * lixo como se fosse prontuário.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class CifradoEmRepouso implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $texto = (string) $value;
        if (! self::pareceCifrado($texto)) {
            return $texto; // legado em texto puro, anterior à ADR 0472
        }

        return Crypt::decryptString($texto);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return Crypt::encryptString((string) $value);
    }

    /** O envelope do Laravel: base64 de um JSON com iv, value e mac. */
    public static function pareceCifrado(string $valor): bool
    {
        $bruto = base64_decode($valor, true);
        if ($bruto === false || $bruto === '') {
            return false;
        }
        $env = json_decode($bruto, true);

        return is_array($env) && isset($env['iv'], $env['value'], $env['mac']);
    }

    /** Abre um valor cru do banco (texto puro legado ou cifrado). Para leituras fora do Model. */
    public static function abrir(?string $valor): ?string
    {
        if ($valor === null || ! self::pareceCifrado($valor)) {
            return $valor;
        }
        try {
            return Crypt::decryptString($valor);
        } catch (DecryptException) {
            return null;
        }
    }
}

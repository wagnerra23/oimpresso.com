<?php

declare(strict_types=1);

namespace Modules\Fisio\Casts;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Texto clínico em JSON (registro, pré-anamnese, laudo biopsicossocial e documento emitido). Com a função `cifrar` ligada, o registro novo é gravado cifrado
 * (`{"_c": "..."}`, a coluna continua JSON). O que foi gravado antes segue legível: registro assinado
 * não se altera, então nada antigo é regravado.
 *
 * @implements CastsAttributes<array<string, mixed>|null, array<string, mixed>|null>
 */
final class CorpoClinico implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }
        $d = json_decode((string) self::abrir((string) $value), true);

        return is_array($d) ? $d : null;
    }

    /** O JSON aberto de um valor cru do banco, cifrado ou não. Para leituras fora do Model. */
    public static function abrir(?string $json): ?string
    {
        $d = $json === null ? null : json_decode($json, true);

        return is_array($d) && array_keys($d) === ['_c'] && is_string($d['_c']) ? Crypt::decryptString($d['_c']) : $json;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $biz = (int) ($attributes['business_id'] ?? $model->getAttributes()['business_id'] ?? session('user.business_id') ?? 0);

        return $biz > 0 && app(FuncoesDaEmpresa::class)->ligada($biz, 'fisio', 'cifrar') ? (string) json_encode(['_c' => Crypt::encryptString($json)]) : $json;
    }
}

<?php

namespace Modules\Psicologia\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Modules\Psicologia\Services\CofreDaEmpresa;

/**
 * Cifra o atributo com a chave da empresa dona da linha (US-PSI-001 · "criptografia por tenant").
 * Sem `business_id` na linha não há chave — gravar falha em vez de cifrar com a chave errada.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class CifradoPorEmpresa implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(CofreDaEmpresa::class)->decifrar($this->empresa($model, $attributes), (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(CofreDaEmpresa::class)->cifrar($this->empresa($model, $attributes), (string) $value);
    }

    /** @param  array<string, mixed>  $attributes */
    private function empresa(Model $model, array $attributes): int
    {
        $biz = (int) ($attributes['business_id'] ?? 0);
        if ($biz <= 0) {
            throw new LogicException('Registro psicológico sem empresa: informe business_id antes do conteúdo.');
        }

        return $biz;
    }
}
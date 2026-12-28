<?php

declare(strict_types=1);

namespace Modules\Superadmin\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O CPF/CNPJ que já é de outra empresa do sistema. O cliente do programa instalado costuma já ter
 * empresa cadastrada, mas um dono também pode ter duas no mesmo CPF: por isso só avisa, e recusa
 * apenas com `superadmin_empresas.recusar_documento_repetido` ligado.
 */
final class CnpjSemEmpresa implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $repetido = config('superadmin_empresas.recusar_documento_repetido', false) ? self::aviso(is_scalar($value) ? (string) $value : null) : null;
        if ($repetido !== null) {
            $fail($repetido);
        }
    }

    /** O que dizer a quem cadastra; nulo quando o documento é novo ou não é um documento. */
    public static function aviso(?string $documento): ?string
    {
        $doc = preg_replace('/[^0-9A-Z]+/', '', mb_strtoupper((string) $documento)) ?? '';
        if (! in_array(strlen($doc), [11, 14], true) || trim($doc, '0') === '') {
            return null;
        }
        // SUPERADMIN: o cadastro de empresa é da plataforma; a procura é entre todas, de propósito.
        // O cadastro online grava em `tax_number_1`; o programa instalado, em `cnpj`.
        $colunas = array_values(array_filter(['tax_number_1', 'cnpj'], fn (string $c) => Schema::hasColumn('business', $c)));
        $outra = DB::table('business')
            ->where(function ($q) use ($colunas, $doc) {
                foreach ($colunas as $c) {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(COALESCE({$c}, '')), '.', ''), '/', ''), '-', '') = ?", [$doc]);
                }
            })
            ->orderBy('id')->first(['id', 'name']);

        return $outra ? "Este documento já é da empresa {$outra->name} (nº {$outra->id}). Confira se não é a mesma." : null;
    }
}

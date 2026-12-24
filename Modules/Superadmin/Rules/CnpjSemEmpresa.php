<?php

declare(strict_types=1);

namespace Modules\Superadmin\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * O CPF/CNPJ não pode já ser de outra empresa do sistema. O cliente do programa instalado costuma
 * já ter empresa cadastrada: o caminho é usar a que existe, não criar a segunda.
 */
final class CnpjSemEmpresa implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $doc = preg_replace('/[^0-9A-Z]+/', '', mb_strtoupper((string) $value)) ?? '';
        if (! in_array(strlen($doc), [11, 14], true)) {
            return;
        }
        // SUPERADMIN: o cadastro de empresa é da plataforma; a procura é entre todas, de propósito.
        $outra = DB::table('business')
            ->whereRaw("REPLACE(REPLACE(REPLACE(UPPER(COALESCE(tax_number_1, '')), '.', ''), '/', ''), '-', '') = ?", [$doc])
            ->orderBy('id')->first(['id', 'name']);
        if ($outra) {
            $fail("Este documento já é da empresa {$outra->name} (nº {$outra->id}). Use a que já existe.");
        }
    }
}

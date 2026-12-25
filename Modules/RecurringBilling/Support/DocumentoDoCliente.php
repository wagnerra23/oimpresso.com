<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-079 — o CPF ou CNPJ do cliente está em `tax_number` ou, no cadastro em página inteira, só em `cpf_cnpj`.
 * Quem procura pelo documento olha os dois.
 */
final class DocumentoDoCliente
{
    /** A expressão SQL do documento, para a tabela (ou apelido) de contatos informada. */
    public static function sql(string $tabela = 'contacts'): string
    {
        static $temOutra = [];
        $base = DB::connection()->getDriverName().':'.DB::connection()->getDatabaseName();
        $temOutra[$base] ??= Schema::hasColumn('contacts', 'cpf_cnpj');

        return $temOutra[$base] ? "COALESCE(NULLIF({$tabela}.tax_number, ''), {$tabela}.cpf_cnpj)" : "{$tabela}.tax_number";
    }

    /** O documento só com números, em SQL. */
    public static function digitos(string $tabela = 'contacts'): string
    {
        return self::soDigitos(self::sql($tabela));
    }

    public static function soDigitos(string $expressao): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE({$expressao}, '.', ''), '/', ''), '-', ''), ' ', '')";
    }
}

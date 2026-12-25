<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-079 — o CPF ou CNPJ do cliente está em `tax_number` ou, no cadastro em página inteira, só em `cpf_cnpj`.
 * Quem procura pelo documento olha os dois.
 */
final class DocumentoDoCliente
{
    /** Um CPF tem 11 números. Menos que isso no campo é anotação, como "ISENTO", e não documento. */
    private const MINIMO = 11;

    /** A expressão SQL do documento, para a tabela (ou apelido) de contatos informada. */
    public static function sql(string $tabela = 'contacts'): string
    {
        if (count(self::colunas()) !== 2) {
            return "{$tabela}.tax_number";
        }
        [$um, $outro] = ["{$tabela}.tax_number", "{$tabela}.cpf_cnpj"];
        $serve = fn (string $c) => 'LENGTH('.self::soDigitos($c).') >= '.self::MINIMO;

        return "CASE WHEN {$serve($um)} THEN {$um} WHEN {$serve($outro)} THEN {$outro} ELSE COALESCE(NULLIF({$um}, ''), {$outro}) END";
    }

    /** @return list<string> as colunas de documento que esta base tem, para carregar ou procurar. */
    public static function colunas(): array
    {
        static $temOutra = [];
        $base = DB::connection()->getDriverName().':'.DB::connection()->getDatabaseName();
        $temOutra[$base] ??= Schema::hasColumn('contacts', 'cpf_cnpj');

        return $temOutra[$base] ? ['tax_number', 'cpf_cnpj'] : ['tax_number'];
    }

    /** O documento de um cliente já carregado, do jeito que está no cadastro. */
    public static function de(?Model $cliente): ?string
    {
        if ($cliente === null) {
            return null;
        }
        $campos = array_map(fn (string $c) => (string) $cliente->getAttribute($c), ['tax_number', 'cpf_cnpj']);
        foreach ($campos as $c) {
            if (self::serve($c)) {
                return $c;
            }
        }

        return $campos[0] ?: ($campos[1] ?: null);
    }

    /** Tem tamanho de CPF ou CNPJ? */
    public static function serve(?string $documento): bool
    {
        return strlen(str_replace(['.', '/', '-', ' '], '', (string) $documento)) >= self::MINIMO;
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

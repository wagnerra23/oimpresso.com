<?php

declare(strict_types=1);

namespace App\Support\Busca;

/**
 * Busca de pessoa por nome, CPF ou telefone (PR U2 · U2-02 · princípio 3). Os números são
 * comparados sem pontuação dos dois lados — "(48) 9 9999-0000" acha "48999990000" — e só a partir
 * de 3 dígitos. Quem chama já limitou a consulta à empresa e ao que o usuário pode ver.
 */
final class FiltroDePessoa
{
    /** @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>|\Illuminate\Database\Query\Builder  $q */
    public static function aplicar($q, string $busca, string $tabela = 'contacts'): void
    {
        $busca = trim($busca);
        $digitos = preg_replace('/\D/', '', $busca) ?? '';
        $q->where(function ($w) use ($busca, $digitos, $tabela) {
            $w->where($tabela.'.name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%');
            if (strlen($digitos) >= 3) {
                foreach (['mobile', 'tax_number'] as $col) {
                    $w->orWhereRaw(self::soDigitos($tabela.'.'.$col).' like ?', ['%'.$digitos.'%']);
                }
            }
        });
    }

    /** Só o final de um número (celular, CPF) — nunca o número inteiro na tela da busca. */
    public static function final(?string $valor, int $n): ?string
    {
        $d = preg_replace('/\D/', '', (string) $valor) ?? '';

        return strlen($d) >= $n + 2 ? substr($d, -$n) : null;
    }

    private static function soDigitos(string $coluna): string
    {
        $expr = "COALESCE({$coluna}, '')";
        foreach (['(', ')', '-', '.', ' ', '/', '+'] as $c) {
            $expr = "REPLACE({$expr}, '{$c}', '')";
        }

        return $expr;
    }
}

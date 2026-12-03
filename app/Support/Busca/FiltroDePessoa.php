<?php

declare(strict_types=1);

namespace App\Support\Busca;

/**
 * Busca de pessoa por nome, CPF ou telefone (PR U2 · U2-02 · princípio 3). Os números são
 * comparados sem pontuação dos dois lados — "(48) 9 9999-0000" acha "48999990000". Para ninguém
 * reconstruir um número por tentativas: o telefone precisa de pelo menos 4 dígitos e o CPF/CNPJ só
 * casa COMPLETO (11 ou 14 dígitos, igual); e quem chama passa antes pelo {@see LimiteDeBusca}.
 * Quem chama já limitou a consulta à empresa e ao que o usuário pode ver.
 */
final class FiltroDePessoa
{
    /** @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $q */
    public const MIN_DIGITOS_TELEFONE = 4;

    public static function aplicar($q, string $busca, string $tabela = 'contacts'): void
    {
        $busca = trim($busca);
        $digitos = preg_replace('/\D/', '', $busca) ?? '';
        $q->where(function ($w) use ($busca, $digitos, $tabela) {
            $w->where($tabela.'.name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%');
            if (strlen($digitos) >= self::MIN_DIGITOS_TELEFONE) {
                $w->orWhereRaw(self::soDigitos($tabela.'.mobile').' like ?', ['%'.$digitos.'%']);
            }
            if (in_array(strlen($digitos), [11, 14], true)) {
                $w->orWhereRaw(self::soDigitos($tabela.'.tax_number').' = ?', [$digitos]);
            }
        });
    }

    /** A busca tem número bastante para comparar com telefone (e por isso conta no limite)? */
    public static function temNumero(string $busca): bool
    {
        return strlen(preg_replace('/\D/', '', $busca) ?? '') >= self::MIN_DIGITOS_TELEFONE;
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

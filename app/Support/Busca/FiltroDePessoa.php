<?php

declare(strict_types=1);

namespace App\Support\Busca;

/**
 * Busca de pessoa por nome, CPF ou telefone (PR U2 · U2-02 · princípio 3). Os números são comparados
 * sem pontuação dos dois lados — "(48) 9 9999-0000" acha "48999990000". Para ninguém reconstruir um
 * número por tentativas, só três formas de número comparam:
 *   - os 4 últimos dígitos do celular (EXATAMENTE 4: o final, `like '%dddd'`);
 *   - o celular completo (10 a 13 dígitos, igual depois de tirar a pontuação);
 *   - o CPF/CNPJ completo (11 ou 14 dígitos, igual).
 * Nenhum tamanho intermediário compara (5 a 9 dígitos não acham ninguém pelo número). Só essas buscas
 * contam no limite por minuto ({@see LimiteDeBusca}). Quem chama já limitou a consulta à empresa e ao
 * que o usuário pode ver.
 */
final class FiltroDePessoa
{
    /** Final do celular: exatamente estes dígitos. */
    public const DIGITOS_FINAL_CELULAR = 4;

    /** @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $q */
    public static function aplicar($q, string $busca, string $tabela = 'contacts'): void
    {
        $busca = trim($busca);
        $digitos = self::digitos($busca);
        $n = strlen($digitos);
        $q->where(function ($w) use ($busca, $digitos, $n, $tabela) {
            $w->where($tabela.'.name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%');
            if ($n === self::DIGITOS_FINAL_CELULAR) {
                $w->orWhereRaw(self::soDigitos($tabela.'.mobile').' like ?', ['%'.$digitos]);
            } elseif (self::celularCompleto($n)) {
                $w->orWhereRaw(self::soDigitos($tabela.'.mobile').' = ?', [$digitos]);
            }
            if (self::documentoCompleto($n)) {
                $w->orWhereRaw(self::soDigitos($tabela.'.tax_number').' = ?', [$digitos]);
            }
        });
    }

    /**
     * Celular completo (10 a 13 dígitos, sem pontuação) IGUAL ao do contato — nunca trecho nem final.
     * Para conferências de "já cadastrado" (/check-mobile). Devolve false, sem mexer na consulta, se o
     * número não é um celular completo: aí ninguém deve ser achado.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>|\Illuminate\Database\Query\Builder  $q
     */
    public static function aplicarCelularCompleto($q, string $numero, string $tabela = 'contacts'): bool
    {
        $digitos = self::digitos($numero);
        if (! self::celularCompleto(strlen($digitos))) {
            return false;
        }
        $q->whereRaw(self::soDigitos($tabela.'.mobile').' = ?', [$digitos]);

        return true;
    }

    /** A busca traz um número que COMPARA (4 últimos, celular completo ou CPF/CNPJ completo)? Só estas contam no limite. */
    public static function temNumero(string $busca): bool
    {
        $n = strlen(self::digitos($busca));

        return $n === self::DIGITOS_FINAL_CELULAR || self::celularCompleto($n) || self::documentoCompleto($n);
    }

    /** Só o final de um número (celular, CPF) — nunca o número inteiro na tela da busca. */
    public static function final(?string $valor, int $n): ?string
    {
        $d = self::digitos((string) $valor);

        return strlen($d) >= $n + 2 ? substr($d, -$n) : null;
    }

    private static function celularCompleto(int $n): bool
    {
        return $n >= 10 && $n <= 13;
    }

    private static function documentoCompleto(int $n): bool
    {
        return $n === 11 || $n === 14;
    }

    private static function digitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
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

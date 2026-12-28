<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Support\BR\FaixaDoCep;

/**
 * O endereço do cadastro numa linha só, para a visita, a rota e a instalação (UC-CVVIS-20).
 *
 * O cadastro guarda número e bairro à parte da rua. Quem montava o texto só com as linhas de endereço mandava o instalador
 * (e o mapa) para a rua certa sem a porta. Cadastro antigo, com o número já escrito na rua, não o repete.
 */
final class EnderecoDoCliente
{
    /** Colunas de `contacts` que `linha()` lê. */
    public const COLUNAS = ['address_line_1', 'numero', 'address_line_2', 'neighborhood', 'city', 'state'];

    /**
     * As colunas com o apelido da tabela. O número sai como `numero_da_rua`: a consulta quase sempre traz também o
     * `numero` da OS, e um esconderia o outro.
     *
     * @return list<string>
     */
    public static function colunas(string $apelido): array
    {
        return array_map(fn (string $c) => "{$apelido}.{$c}".($c === 'numero' ? ' as numero_da_rua' : ''), self::COLUNAS);
    }

    /** Endereço já escrito numa linha, sem a faixa da rua que a busca do CEP punha como complemento. */
    public static function semFaixa(?string $linha): string
    {
        return implode(', ', array_filter(array_map('trim', explode(',', (string) $linha)), fn (string $p) => FaixaDoCep::tirar($p) !== ''));
    }

    public static function linha(object $c): ?string
    {
        $v = fn (string $campo): string => trim((string) ($c->{$campo} ?? ''));
        $rua = $v('address_line_1');
        $numero = property_exists($c, 'numero_da_rua') ? $v('numero_da_rua') : $v('numero');
        if ($numero !== '' && preg_match('/(^|[^\p{L}\p{N}])'.preg_quote($numero, '/').'($|[^\p{L}\p{N}])/u', $rua) === 1) {
            $numero = '';
        }

        return implode(', ', array_filter([$rua, $numero, FaixaDoCep::tirar($v('address_line_2')), $v('neighborhood'), $v('city'), $v('state')], fn (string $x) => $x !== '')) ?: null;
    }
}

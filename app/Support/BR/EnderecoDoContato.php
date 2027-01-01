<?php

declare(strict_types=1);

namespace App\Support\BR;

use Illuminate\Support\Str;

/**
 * O endereço do cadastro do cliente, que pode estar em dois formatos: o da tela (`address_line_1`, `neighborhood`, `zip_code`) e o da
 * carga do Delphi (`rua`, `bairro`, `cep`); `numero` é a mesma coluna nos dois. Vale um endereço inteiro, nunca a mistura:
 *  - rua da tela preenchida: vale a tela, e a carga só completa o que falta se for a mesma rua;
 *  - rua da tela vazia: vale a carga, e a tela completa o que a carga não tem.
 */
final class EnderecoDoContato
{
    /** coluna da tela => coluna da carga do Delphi */
    public const ANTIGA = ['address_line_1' => 'rua', 'neighborhood' => 'bairro', 'zip_code' => 'cep'];

    /** @param object $c linha de `contacts`, modelo ou destinatário montado por quem chama */
    public static function ler(object $c, string $coluna): string
    {
        $hoje = self::cru($c, $coluna);
        if ($coluna === 'numero') {
            return self::numeroDeOutraRua($c) ? '' : $hoje;
        }
        $carga = self::cru($c, self::ANTIGA[$coluna]);
        if (self::cru($c, 'address_line_1') === '') {
            return $carga !== '' ? $carga : $hoje;
        }

        return $hoje !== '' ? $hoje : (self::ruaDaCarga($c, self::cru($c, 'address_line_1')) ? $carga : '');
    }

    public static function rua(object $c): string
    {
        return self::ler($c, 'address_line_1');
    }

    public static function numero(object $c): string
    {
        return self::ler($c, 'numero');
    }

    public static function bairro(object $c): string
    {
        return self::ler($c, 'neighborhood');
    }

    /** Só os números. */
    public static function cep(object $c): string
    {
        return (string) preg_replace('/\D/', '', self::ler($c, 'zip_code'));
    }

    /** As duas ruas são diferentes e há um número: não dá para saber de qual delas ele é. Quem emite pede, não escolhe. */
    public static function numeroDeOutraRua(object $c): bool
    {
        $rua = self::cru($c, 'address_line_1');

        return $rua !== '' && self::cru($c, 'rua') !== '' && self::cru($c, 'numero') !== '' && ! self::ruaDaCarga($c, $rua);
    }

    /**
     * O que gravar quando a pessoa salva o endereço deste cliente. O que ela não mexeu sai da lista; o que apagou ou trocou apaga também
     * o valor antigo do mesmo dado, para ele não voltar.
     *
     * @param array<string,mixed> $novo   colunas de `contacts`; as que não são do endereço passam direto
     * @param bool                $campoACampo a ficha manda só o que a pessoa escreveu; "Editar cliente" manda o formulário inteiro
     * @return array<string,mixed>
     */
    public static function gravar(object $c, array $novo, bool $campoACampo): array
    {
        $texto = fn (string $k): string => trim((string) ($novo[$k] ?? ''));
        $mexeu = function (string $k) use ($c, $novo, $texto): bool {
            $limpo = fn (string $v): string => $k === 'zip_code' ? (string) preg_replace('/\D/', '', $v) : $v;

            return array_key_exists($k, $novo) && $limpo($texto($k)) !== $limpo(self::ler($c, $k));
        };
        $trocouRua = $mexeu('address_line_1');
        $ruaNova = $trocouRua ? $texto('address_line_1') : self::cru($c, 'address_line_1');
        $outraRua = $ruaNova !== '' && ! self::ruaDaCarga($c, $ruaNova);
        $sai = [];
        foreach (['numero', 'neighborhood', 'zip_code'] as $k) {
            // Com a rua trocada, o bairro que a pessoa escreveu na ficha vale mesmo quando é igual ao antigo.
            if ($mexeu($k) || ($campoACampo && $trocouRua && array_key_exists($k, $novo))) {
                $antiga = self::ANTIGA[$k] ?? ($outraRua ? 'rua' : null); // o número passa a ser da rua de hoje
                $sai = $antiga !== null && self::cru($c, $antiga) !== '' ? $sai + [$antiga => null] : $sai;
            } else {
                unset($novo[$k]);
            }
        }
        if (! $trocouRua) {
            unset($novo['address_line_1']);
        } elseif ($ruaNova === '' && self::cru($c, 'rua') !== '') {
            $sai += ['rua' => null];
            $novo += ['numero' => null]; // era o número da rua apagada
        }

        return $sai + $novo;
    }

    private static function cru(object $c, string $coluna): string
    {
        return trim((string) ($c->{$coluna} ?? ''));
    }

    /** A rua é a da carga, sem olhar acento, caixa e pontuação; "Rua D, 5" é a Rua D quando 5 é o número do cadastro. */
    private static function ruaDaCarga(object $c, string $rua): bool
    {
        $igualar = fn (string $v): string => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($v))));
        $carga = $igualar(self::cru($c, 'rua'));

        return $carga !== '' && in_array($igualar($rua), [$carga, trim($carga . ' ' . $igualar(self::cru($c, 'numero')))], true);
    }
}

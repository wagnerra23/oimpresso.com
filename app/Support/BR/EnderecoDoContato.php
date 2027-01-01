<?php

declare(strict_types=1);

namespace App\Support\BR;

/**
 * O endereço do cadastro do cliente, nas colunas da tela (`address_line_1`, `neighborhood`, `zip_code`) ou, campo a campo, nas da
 * carga do Delphi (`rua`, `bairro`, `cep`) quando a da tela está vazia. Só lê: nada é copiado de uma coluna para a outra.
 */
final class EnderecoDoContato
{
    /** coluna da tela => coluna da carga do Delphi */
    public const ANTIGA = ['address_line_1' => 'rua', 'neighborhood' => 'bairro', 'zip_code' => 'cep'];

    /** @param object $c linha de `contacts`, modelo ou destinatário montado por quem chama */
    public static function ler(object $c, string $coluna): string
    {
        $v = trim((string) ($c->{$coluna} ?? ''));

        return $v !== '' ? $v : trim((string) ($c->{self::ANTIGA[$coluna]} ?? ''));
    }

    public static function rua(object $c): string
    {
        return self::ler($c, 'address_line_1');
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
}

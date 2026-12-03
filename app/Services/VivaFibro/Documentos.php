<?php

declare(strict_types=1);

namespace App\Services\VivaFibro;

use App\Support\Clinico\CamposCifrados;
use App\Support\Clinico\CamposEmClaro;
use InvalidArgumentException;

/**
 * Documentos da adesão VivaFibro (C1-08 · ADR 0476 D4): termos, privacidade, contrato de operador
 * de dados (aceitos) e o RIPD (publicado). Texto em resources/vivafibro/documentos/; versão e título
 * SÓ em config('vivafibro.documentos'). O hash do texto vai junto com cada aceite.
 */
class Documentos
{
    /** @return list<string> os que a associação precisa aceitar para existir */
    public static function obrigatorios(): array
    {
        return array_keys((array) config('vivafibro.documentos', []));
    }

    /** @return array{titulo: string, versao: string, arquivo: string} */
    public static function meta(string $chave): array
    {
        $meta = $chave === 'ripd' ? config('vivafibro.ripd') : config("vivafibro.documentos.{$chave}");
        if (! is_array($meta)) {
            throw new InvalidArgumentException("Documento VivaFibro desconhecido: {$chave}");
        }

        return $meta;
    }

    /**
     * Texto como a pessoa lê: o arquivo com os marcadores trocados ({{campos_cifrados}}, {{campos_cifrados_modulo}}
     * e {{campos_em_claro}} viram as listas de CamposCifrados e CamposEmClaro). O SHA-256 do aceite é deste texto renderizado.
     */
    public static function texto(string $chave): string
    {
        $arquivo = resource_path('vivafibro/documentos/'.self::meta($chave)['arquivo']);
        $texto = (string) file_get_contents($arquivo);
        $listas = [
            '{{campos_cifrados}}' => fn () => CamposCifrados::linhasParaLeitura(),
            '{{campos_cifrados_modulo}}' => fn () => CamposEmClaro::linhasCifradasNoModulo(),
            '{{campos_em_claro}}' => fn () => CamposEmClaro::linhasEmClaro(),
        ];
        foreach ($listas as $marcador => $linhas) {
            if (str_contains($texto, $marcador)) {
                $texto = str_replace($marcador, implode("\n", array_map(fn (string $l) => '- '.$l, $linhas())), $texto);
            }
        }

        return $texto;
    }

    public static function sha256(string $chave): string
    {
        return hash('sha256', self::texto($chave));
    }

    /** @return list<array{chave: string, titulo: string, versao: string, url: string}> para a tela de cadastro */
    public static function paraTela(): array
    {
        return array_map(fn (string $c) => [
            'chave' => $c,
            'titulo' => (string) self::meta($c)['titulo'],
            'versao' => (string) self::meta($c)['versao'],
            'url' => 'https://vivafibro.com.br/documentos/'.$c,
        ], [...self::obrigatorios(), 'ripd']);
    }
}

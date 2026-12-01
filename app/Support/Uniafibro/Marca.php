<?php

declare(strict_types=1);

namespace App\Support\Uniafibro;

/**
 * Dois sites no mesmo app (decisão [W] 2026-12-01):
 * - uniafibro.com.br: institucional, a rede de associações (marca Uniafibro);
 * - vivafibro.com.br: comercial, a plataforma da WR Sistemas (marca do manual VivaFibro).
 *
 * As páginas geradas (direitos, rede, notícias) são escritas com a marca Uniafibro. No
 * vivafibro.com.br, aplicar() troca nome, logo, ícone, folha de estilo e cores pela marca do
 * manual. A página inicial é um arquivo para cada site (resources/<marca>/home.html).
 */
final class Marca
{
    public const UNIAFIBRO = 'uniafibro';

    public const VIVAFIBRO = 'vivafibro';

    /** Paleta Uniafibro => paleta do manual VivaFibro (as mesmas trocas de direitos-vivafibro.css). */
    private const PALETA = [
        '#6b3fa0' => '#42307D', '#4b2477' => '#2D2450', '#a78bdb' => '#6E56CF', '#efe8f9' => '#ECE7FA',
        '#faf7fd' => '#F7F5FB', '#2a2135' => '#1B1530', '#5d5270' => '#5A536E', '#e6ddf2' => '#E4DFF0',
        '#f1e9fb' => '#F1EDFB', '#c3a9ef' => '#B9A9F2', '#e3d6f7' => '#ECE7FA', '#2c2238' => '#2D2450',
        '#15111b' => '#1B1530', '#1f1828' => '#2D2450', '#f1ecf7' => '#F7F5FB', '#c3b8d3' => '#C9BFF5',
        '#3a2f48' => '#3A3160', '#1c1525' => '#221A3B', '#f3ecfc' => '#F7F5FB', '#f3eefa' => '#ECE7FA',
        'rgba(30, 10, 60,' => 'rgba(27, 21, 48,',
    ];

    /** Arquivos da marca Uniafibro => os da VivaFibro. */
    private const ARQUIVOS = [
        '/uniafibro/direitos.css' => '/uniafibro/direitos-vivafibro.css',
        '/uniafibro/simbolo-180.png' => '/uniafibro/vivafibro-simbolo.svg',
        '/uniafibro/favicon.png' => '/uniafibro/vivafibro-favicon.png',
        '/uniafibro/logomarca.png' => '/uniafibro/vivafibro-logomarca.png',
        '/uniafibro/logo.png' => '/uniafibro/vivafibro-app.png',
    ];

    /** @return array<string, string> domínio => marca */
    public static function sites(): array
    {
        return (array) config('uniafibro.sites', ['vivafibro.com.br' => self::VIVAFIBRO, 'uniafibro.com.br' => self::UNIAFIBRO]);
    }

    /** Domínio do site desta requisição, sem www (fora de requisição: config uniafibro.dominio). */
    public static function dominio(): string
    {
        $host = (string) preg_replace('/^www\./', '', strtolower((string) request()->getHost()));

        return array_key_exists($host, self::sites()) ? $host : (string) config('uniafibro.dominio', 'vivafibro.com.br');
    }

    public static function chave(): string
    {
        return self::sites()[self::dominio()] ?? self::VIVAFIBRO;
    }

    public static function viva(): bool
    {
        return self::chave() === self::VIVAFIBRO;
    }

    /** Endereço do site desta requisição, sem barra final. */
    public static function base(): string
    {
        return 'https://'.self::dominio();
    }

    /** Aplica a marca do domínio num HTML escrito com a marca Uniafibro. */
    public static function aplicar(string $html): string
    {
        $outro = self::viva() ? 'uniafibro.com.br' : 'vivafibro.com.br';
        $html = str_replace('https://'.$outro.'/', self::base().'/', $html);
        if (! self::viva()) {
            return $html;
        }
        $html = strtr($html, self::ARQUIVOS);
        // O nome, mas não em caminhos (/uniafibro/), arrobas, nomes de classe nem "Uniafibro-SC".
        $html = (string) preg_replace('/(?<![\/@\w\\\\-])Uniafibro(?![\w.\/\\\\-]|-SC)/u', 'VivaFibro', $html);

        return str_ireplace(array_keys(self::PALETA), array_values(self::PALETA), $html);
    }
}

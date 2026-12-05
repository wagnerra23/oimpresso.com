<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use App\Support\Uniafibro\Marca;

/**
 * Nome e ícones do app do paciente quando ele é instalado na tela inicial ([W] 2026-12-05:
 * "quero poder baixar com a logo do VivaFibro").
 *
 * A marca segue o ENDEREÇO aberto, não o paciente: o link que a associação manda é do
 * vivafibro.com.br, então o app instalado de lá chama "VivaFibro" e usa o símbolo dela. Em
 * qualquer outro endereço (o link da clínica no oimpresso.com) fica o nome neutro e os ícones
 * do portal do Fisio. Nada disto leva dado do paciente: o manifesto é público, antes do PIN.
 */
final class MarcaDoApp
{
    /**
     * @return array{nome: string, curto: string, descricao: string, tema: string, fundo: string,
     *     apple: string, icones: list<array{src: string, sizes: string, type: string, purpose: string}>}
     */
    public static function atual(?string $host = null): array
    {
        $host = (string) preg_replace('/^www\./', '', strtolower($host ?? (string) request()->getHost()));

        if ((Marca::sites()[$host] ?? null) === Marca::VIVAFIBRO) {
            return [
                'nome' => 'VivaFibro',
                'curto' => 'VivaFibro',
                'descricao' => 'Seu dia com a fibromialgia: diário, exercícios, documentos e a carteira da associação.',
                // #42307D é o roxo do manual VivaFibro (Marca::PALETA) e o fundo do próprio ícone.
                'tema' => '#42307D',
                'fundo' => '#ffffff',
                'apple' => '/uniafibro/vivafibro-app-apple-180.png',
                'icones' => [
                    ['src' => '/uniafibro/vivafibro-app-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/uniafibro/vivafibro-app.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/uniafibro/vivafibro-app-512-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ],
            ];
        }

        return [
            'nome' => 'Meu app de saúde',
            'curto' => 'Minha saúde',
            'descricao' => 'Suas consultas, exercícios e documentos de saúde.',
            'tema' => '#795bbf',
            'fundo' => '#ffffff',
            'apple' => '/img/fisio-portal-apple-180.png',
            'icones' => [
                ['src' => '/img/fisio-portal-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/img/fisio-portal-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/img/fisio-portal-512-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
    }

    /**
     * Token do app quando a página é uma tela do associado (`/paciente/{token}…` ou
     * `/associacoes/m/{token}…`): é o que liga a página ao manifesto. Null nas demais.
     */
    public static function tokenDaPagina(string $caminho): ?string
    {
        return preg_match('#^/?(?:paciente|associacoes/m)/([A-Za-z0-9_\-\.]{1,512})(?:/|$)#', $caminho, $m) === 1 ? $m[1] : null;
    }
}

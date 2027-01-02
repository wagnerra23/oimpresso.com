<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * Os arquivos (código, estilo e letra) que a tela da venda precisa para abrir sem internet (UC-VLOJ-821), lidos do
 * manifesto do build. Só os que ela carrega sempre: o que abre por clique (e precisa do servidor) fica de fora.
 */
final class ArquivosDaTela
{
    private const PASTA = 'build-inertia';

    private const ENTRADAS = ['resources/css/inertia.css', 'resources/js/app.tsx', 'resources/js/Pages/Sells/Create.tsx'];

    /** @return list<string> endereços, começando por /build-inertia/; vazio sem build */
    public function daVenda(?string $manifesto = null): array
    {
        $manifesto ??= public_path(self::PASTA.'/manifest.json');
        $m = is_file($manifesto) ? json_decode((string) file_get_contents($manifesto), true) : null;
        if (! is_array($m)) {
            return [];
        }
        $arquivos = [];
        $vistas = [];
        $fila = self::ENTRADAS;
        while (($chave = array_pop($fila)) !== null) {
            if (isset($vistas[$chave]) || ! isset($m[$chave]['file'])) {
                continue;
            }
            $vistas[$chave] = true;
            $parte = $m[$chave];
            foreach ([$parte['file'], ...($parte['css'] ?? []), ...($parte['assets'] ?? [])] as $a) {
                // A letra vem em dois formatos: todo navegador que guarda a tela lê o .woff2.
                if (! str_ends_with($a, '.woff')) {
                    $arquivos['/'.self::PASTA.'/'.$a] = true;
                }
            }
            array_push($fila, ...array_values($parte['imports'] ?? []));
        }
        // Faltou a tela: melhor não guardar nada do que guardar pela metade.
        return isset($vistas[self::ENTRADAS[2]], $vistas[self::ENTRADAS[1]]) ? array_keys($arquivos) : [];
    }

    /**
     * O cliente padrão na página: a cópia que fica no computador leva só o número e o nome, que é o que a tela mostra, e não
     * a ficha inteira (documento, endereço, limite). A página de sempre não muda.
     *
     * @param  array<string, mixed>|null  $cliente
     * @return array<string, mixed>|null
     */
    public static function clienteDaTela(?array $cliente): ?array
    {
        // UC-SIDX-48: o cliente padrão que nasceu em inglês aparece em português também aqui. O cadastro não muda.
        $cliente = $cliente === null ? null : ['name' => \App\Contact::nomeNaTela($cliente['name'] ?? null)] + $cliente;

        return $cliente !== null && request()->hasHeader('X-Copia-Da-Tela') ? array_intersect_key($cliente, ['id' => 1, 'name' => 1]) : $cliente;
    }
}

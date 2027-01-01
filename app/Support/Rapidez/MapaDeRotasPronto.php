<?php

declare(strict_types=1);

namespace App\Support\Rapidez;

use Illuminate\Support\Facades\Cache;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * O `@routes` (mapa de rotas que o JavaScript usa no `route()`) montado uma vez e guardado pronto.
 *
 * O texto é igual para todo mundo: sai das rotas, do endereço do pedido e da configuração, nunca de usuário nem de
 * empresa. Por isso a chave não leva `business_id`. Ela leva tudo de que o texto depende:
 *  - o endereço (o portal da marca responde com o próprio domínio) e os valores de `URL::defaults()`;
 *  - o grupo pedido, a configuração do Ziggy e o nonce;
 *  - as rotas, uma a uma: ligar um módulo muda o mapa sem publicação nenhuma;
 *  - a hora do `config:cache`, que toda publicação refaz: cobre o que só o código diz (o parâmetro do controller e a
 *    chave do model dele).
 *
 * Sem `config:cache` (desenvolvimento, testes) nada é guardado: o código muda sem publicação.
 */
final class MapaDeRotasPronto extends BladeRouteGenerator
{
    /** Só para a chave antiga sair do cache sozinha; quem renova o mapa é a própria chave. */
    private const DIAS = 7;

    public function generate(array|string|null $group = null, ?string $nonce = null, ?bool $json = false): string
    {
        // Sem o arquivo do `config:cache` não há como saber se o código mudou.
        $publicadoEm = (int) @filemtime(app()->getCachedConfigPath());

        // Da segunda vez na mesma página o Ziggy emite só um acréscimo, e o JSON é outro texto: seguem com ele.
        if ($json || self::$generated || $publicadoEm === 0) {
            return parent::generate($group, $nonce, $json);
        }

        $pronto = Cache::remember($this->chave($publicadoEm, $group, $nonce), now()->addDays(self::DIAS), fn () => parent::generate($group, $nonce));
        self::$generated = true;

        return $pronto;
    }

    private function chave(int $publicadoEm, array|string|null $group, ?string $nonce): string
    {
        $url = app('url');
        $partes = [$publicadoEm, $url->to('/'), $url->getDefaultParameters(), $group, $nonce, config('ziggy')];

        foreach (app('router')->getRoutes()->getRoutesByName() as $nome => $rota) {
            $partes[] = [
                $nome, $rota->uri, $rota->methods, $rota->wheres, $rota->isFallback, $rota->bindingFields(),
                $rota->action['domain'] ?? null, $rota->action['controller'] ?? null,
            ];
        }

        return 'rotas-do-js:'.hash('xxh128', serialize($partes));
    }
}

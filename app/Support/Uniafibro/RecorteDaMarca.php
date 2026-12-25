<?php

declare(strict_types=1);

namespace App\Support\Uniafibro;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Rotas;

/**
 * Recorte do sistema pelo endereço de entrada (config uniafibro.recortes · pedido [W] 2026-12-08).
 *
 * Quem entra por app.vivafibro.com.br vê só os módulos da VivaFibro (saúde e associação), mesmo que a
 * empresa tenha mais no pacote. O recorte só TIRA: o que sobra continua decidido pelo pacote da empresa
 * e pelas permissões (memory/proibicoes.md · habilitar módulo por business). Nenhum id de empresa aqui;
 * em oimpresso.com não há recorte e nada muda.
 *
 * O dono de cada endereço vem das rotas registradas (controller em `Modules\<X>\`), não de lista escrita
 * à mão: módulo novo nasce fora do recorte até entrar em `modulos`. As áreas do ERP que não são módulo
 * (Vendas, Fiscal, Estoque, Produção, Contatos) ficam de fora pela mesma lista do espaço da associação
 * (config/espacos.php), lida por `fora_como`.
 */
final class RecorteDaMarca
{
    /** @var array<string, list<string>>|null primeiro trecho do endereço => módulos donos */
    private static ?array $donos = null;

    /** Recorte do endereço (config uniafibro.recortes.<marca>) ou null quando ele vê o sistema inteiro. */
    public static function doHost(?string $host): ?array
    {
        $marca = MarcaDoApp::doHost($host);
        if ($marca === null) {
            return null;
        }
        $recorte = config("uniafibro.recortes.{$marca}");

        return is_array($recorte) ? ['marca' => $marca] + $recorte : null;
    }

    public static function daRequisicao(?Request $request = null): ?array
    {
        $request ??= app()->bound('request') ? request() : null;

        return $request === null ? null : self::doHost($request->getHost());
    }

    /**
     * O endereço (path ou URL) fica fora do recorte?
     *
     * Área do sistema base (sem módulo dono): as do ERP (`fora_como`) ficam sempre de fora; as outras
     * só entram como TELA se estiverem em `sistema` (lista de permitidas). Chamada JSON de uma tela
     * permitida (`$tela = false`) não passa pela lista: componente das telas da VivaFibro pode
     * buscar dado em endereço do sistema base sem que esse endereço vire tela no menu.
     */
    public static function foraDoEndereco(array $recorte, string $endereco, bool $tela = true): bool
    {
        $trecho = self::primeiroTrecho($endereco);
        if ($trecho === null) {
            return false;
        }
        $donos = self::donos()[$trecho] ?? [];
        if ($donos !== []) {
            return array_intersect($donos, self::permitidos($recorte)) === [];
        }

        return self::foraDoNucleo($recorte, $trecho, $tela);
    }

    /** Endereço do sistema base (sem módulo dono): ERP sempre fora; tela só se estiver em `sistema`. */
    private static function foraDoNucleo(array $recorte, string $trecho, bool $tela): bool
    {
        if (self::foraDoErp($recorte, $trecho)) {
            return true;
        }
        $sistema = $recorte['sistema'] ?? null;

        return $tela && is_array($sistema) && ! in_array($trecho, array_map('strval', $sistema), true);
    }

    /** A rota pedida fica fora do recorte? O módulo dono vem do controller da rota. */
    public static function foraDaRota(array $recorte, Request $request): bool
    {
        $rota = $request->route();
        $modulo = $rota instanceof Route ? self::moduloDaAcao($rota->getActionName()) : null;
        if ($modulo !== null) {
            return ! in_array($modulo, self::permitidos($recorte), true);
        }

        // Tela = navegação (GET de página ou visita Inertia); JSON e escrita são chamadas de componente.
        $tela = $request->isMethod('GET') && ! ($request->expectsJson() && ! $request->header('X-Inertia'));

        // Controller do núcleo (fora de Modules/) é do sistema base, mesmo num trecho que módulos também usam: o
        // POST /api/consent do banner de cookies dava 404 porque `api` tem rotas da Forja e do KB
        // (medido em produção 2026-12-08). Só rota sem controller (closure) cai no dono do trecho.
        $acao = $rota instanceof Route ? $rota->getActionName() : 'Closure';
        if ($acao !== 'Closure') {
            $trecho = self::primeiroTrecho('/'.ltrim($request->decodedPath(), '/'));

            return $trecho !== null && self::foraDoNucleo($recorte, $trecho, $tela);
        }

        return self::foraDoEndereco($recorte, '/'.ltrim($request->decodedPath(), '/'), $tela);
    }

    /**
     * Menu do shell sem o que está fora do recorte. Item com filhos sai quando nenhum filho sobra;
     * as abas (`ghosts`) seguem a mesma regra.
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return array<int, array<string, mixed>>
     */
    public static function filtrarMenu(array $recorte, array $menu): array
    {
        $saida = [];
        foreach ($menu as $item) {
            $filhos = (array) ($item['children'] ?? []);
            if ($filhos !== []) {
                $item['children'] = self::filtrarMenu($recorte, $filhos);
                if ($item['children'] === []) {
                    continue;
                }
            } elseif (self::foraDoEndereco($recorte, (string) ($item['href'] ?? ''))) {
                continue;
            }
            if (! empty($item['ghosts']) && is_array($item['ghosts'])) {
                $item['ghosts'] = array_values(array_filter(
                    $item['ghosts'],
                    fn ($g) => ! is_array($g) || ! self::foraDoEndereco($recorte, (string) ($g['href'] ?? '')),
                ));
            }
            $saida[] = $item;
        }

        return $saida;
    }

    /** @return list<string> */
    private static function permitidos(array $recorte): array
    {
        return array_values(array_map('strval', (array) ($recorte['modulos'] ?? [])));
    }

    private static function foraDoErp(array $recorte, string $trecho): bool
    {
        $como = (string) ($recorte['fora_como'] ?? '');
        foreach ((array) config("espacos.{$como}.fora", []) as $trechos) {
            if (in_array($trecho, (array) $trechos, true)) {
                return true;
            }
        }

        return false;
    }

    private static function primeiroTrecho(string $endereco): ?string
    {
        $caminho = (string) (parse_url($endereco, PHP_URL_PATH) ?? '');
        $trecho = strtolower(explode('/', trim($caminho, '/'))[0]);

        return $trecho === '' ? null : $trecho;
    }

    private static function moduloDaAcao(string $acao): ?string
    {
        return preg_match('/^Modules\\\\([A-Za-z0-9_]+)\\\\/', $acao, $m) === 1 ? $m[1] : null;
    }

    /** @return array<string, list<string>> */
    private static function donos(): array
    {
        if (self::$donos !== null) {
            return self::$donos;
        }
        $donos = [];
        foreach (Rotas::getRoutes()->getRoutes() as $rota) {
            $modulo = self::moduloDaAcao($rota->getActionName());
            $trecho = strtolower(explode('/', trim($rota->uri(), '/'))[0]);
            if ($modulo === null || $trecho === '' || str_starts_with($trecho, '{')) {
                continue;
            }
            $donos[$trecho][$modulo] = $modulo;
        }

        return self::$donos = array_map('array_values', $donos);
    }

    /** Testes registram rotas novas: a próxima leitura refaz o mapa. */
    public static function esquecer(): void
    {
        self::$donos = null;
    }
}

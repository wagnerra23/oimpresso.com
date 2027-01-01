<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\FeatureFlagService;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;

/**
 * Menu por ramo (ADR 0511): arruma o menu de hoje em lugares com abas, conforme `config/menu_novo.php`.
 *
 * Recebe o menu que os módulos já publicaram, filtrado por pacote e permissão, e usa os endereços dele como
 * prova: nenhuma tela aparece aqui sem estar lá, ou sem passar na permissão da própria rota (`pede`). E nada do
 * que está lá se perde: o endereço que a config não lista entra no mesmo lugar dos irmãos dele, em "Mais".
 *
 * @phpstan-type Tela array{nome: string, href: string, inertia: bool, mais?: true, fora?: true, tambem?: list<string>, antes?: list<string>, busca?: list<string>, propria?: string, dentro?: list<array<string, mixed>>}
 */
final class MenuPorRamo
{
    /** @var array<string, array{href: string, inertia: bool, nomes: list<string>, item: int, acao: bool, usada: bool}> */
    private array $publicadas = [];

    /** @var array<int, string> item do menu de hoje => primeiro lugar que ficou com uma tela dele */
    private array $lugarDoItem = [];

    /** @var array<string, true> endereço de `junto` que já tem lugar */
    private array $mostradas = [];

    /** @var array<string, bool> exigência já conferida nesta montagem: a mesma guarda várias telas */
    private array $conferidas = [];

    private User $pessoa;

    private int $empresa;

    public function __construct(
        private readonly FuncoesDaEmpresa $funcoes,
        private readonly FeatureFlagService $flags,
        private readonly EspacoDaEmpresa $espacos,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $bruto  o que os módulos publicaram
     * @param  array<int, array<string, mixed>>  $hoje  o que o menu de hoje mostra (no espaço da empresa é menos)
     * @return array{topo: list<array<string, mixed>>, grupos: list<array<string, mixed>>, conta: list<array<string, mixed>>}|null nulo = espaço sem desenho na config
     */
    public function montar(array $bruto, array $hoje, User $pessoa, int $empresa): ?array
    {
        $espaco = $this->espacos->doUsuario($pessoa)['chave'] ?? null;
        $desenho = $espaco === null ? config('menu_novo.geral') : config("menu_novo.espacos.{$espaco}");
        if (! is_array($desenho)) {
            return null;
        }
        $this->pessoa = $pessoa;
        $this->empresa = $empresa;
        $this->lugarDoItem = [];
        $this->mostradas = [];
        $this->conferidas = [];
        if ($espaco !== null) {
            // O menu do espaço tem tela própria que o módulo não publica (o Início da associação); a prova dela já foi feita lá.
            $bruto = [...$bruto, ...$hoje];
        }
        $this->ler($bruto);

        $grupos = array_values((array) $desenho['grupos']);
        $prontos = [];
        // Os ramos escolhem primeiro: na loja, a devolução fica em "Trocas e devoluções", não em "Vendas".
        foreach ($grupos as $g) {
            if (isset($g['ramo']) && $this->telasSoDoGrupo($g, $grupos) >= (int) $g['ramo']) {
                foreach ($g['lugares'] as $chave) {
                    $prontos[$chave] = $this->lugar($chave);
                }
            }
        }
        foreach ([...$desenho['topo'], ...array_merge(...array_map(fn ($g) => isset($g['ramo']) ? [] : $g['lugares'], $grupos))] as $chave) {
            $prontos[$chave] = $this->lugar($chave);
        }
        $conta = array_values(array_filter(array_map(fn ($t) => $this->tela($t), (array) ($desenho['conta'] ?? []))));
        // O número de pendentes e os endereços que também marcam o item seguem com o lugar.
        foreach ($this->lugarDoItem as $n => $chave) {
            if (isset($prontos[$chave])) {
                $prontos[$chave] += array_intersect_key($bruto[$n], ['pendentes' => 1, 'rotas' => 1]);
            }
        }
        // O lugar de um ramo que não entrou também sabe quem a rota barra: a tela dele não volta como sobra.
        foreach ((array) config('menu_novo.lugares') as $def) {
            array_map(fn (array $t) => $this->liberada($t), [...$def['telas'], ...($def['acoes'] ?? [])]);
        }
        $avulsos = $this->sobras($bruto, $hoje, $prontos, array_column($grupos, 'chave'));

        $escolhe = fn (array $chaves): array => array_values(array_filter(array_map(fn ($c) => $prontos[$c] ?? null, $chaves)));
        $saida = [];
        foreach ($grupos as $g) {
            $lugares = [...$escolhe($g['lugares']), ...($avulsos[$g['chave']] ?? [])];
            if ($lugares !== []) {
                $saida[] = ['chave' => $g['chave'], 'nome' => $g['nome'], 'icone' => $g['icone'], 'cor' => $g['cor'], 'lugares' => $lugares];
            }
        }

        return ['topo' => $escolhe($desenho['topo']), 'grupos' => $saida, 'conta' => $conta];
    }

    /**
     * O menu sem as telas que `$fora` recusa (recorte da marca do endereço). Lugar e grupo sem nenhuma tela saem.
     *
     * @param  array{topo: list<array<string, mixed>>, grupos: list<array<string, mixed>>, conta: list<array<string, mixed>>}  $menu
     * @param  callable(string): bool  $fora
     * @return array{topo: list<array<string, mixed>>, grupos: list<array<string, mixed>>, conta: list<array<string, mixed>>}
     */
    public static function semAsTelas(array $menu, callable $fora): array
    {
        $telas = function (array $lista) use (&$telas, $fora): array {
            $ficam = [];
            foreach ($lista as $t) {
                $dentro = $telas($t['dentro'] ?? []);
                if ($fora((string) $t['href'])) {
                    // A aba sai, e as telas de dentro que ficam tomam o lugar dela.
                    array_push($ficam, ...$dentro);

                    continue;
                }
                unset($t['dentro']);
                $ficam[] = $dentro === [] ? $t : $t + ['dentro' => $dentro];
            }

            return $ficam;
        };
        $lugares = function (array $lista) use ($telas): array {
            $ficam = [];
            foreach ($lista as $l) {
                $l = ['telas' => $telas($l['telas']), 'acoes' => $telas($l['acoes'])] + $l;
                if ($l['telas'] === []) {
                    [$l['telas'], $l['acoes']] = [$l['acoes'], []];
                }
                if ($l['telas'] !== []) {
                    $ficam[] = $l;
                }
            }

            return $ficam;
        };
        $grupos = array_map(fn (array $g) => ['lugares' => $lugares($g['lugares'])] + $g, $menu['grupos']);

        return [
            'topo' => $lugares($menu['topo']),
            'grupos' => array_values(array_filter($grupos, fn (array $g) => $g['lugares'] !== [])),
            'conta' => $telas($menu['conta']),
        ];
    }

    /** Tela atual para uma antiga, se esta pessoa a tem no menu. @param array{topo: list<array<string, mixed>>, grupos: list<array<string, mixed>>, conta: list<array<string, mixed>>} $menu */
    public static function atualDe(string $antiga, array $menu): ?string
    {
        $destino = config('menu_novo.antigas')[$antiga] ?? null;
        if ($destino === null) {
            return null;
        }
        foreach ([...$menu['topo'], ...array_merge(...array_column($menu['grupos'], 'lugares'))] as $lugar) {
            foreach ([...$lugar['telas'], ...$lugar['acoes']] as $t) {
                if (in_array($destino, [$t['href'], ...array_column($t['dentro'] ?? [], 'href')], true)) {
                    return $destino;
                }
            }
        }

        return null;
    }

    /** @param  array<int, array<string, mixed>>  $menu */
    private function ler(array $menu): void
    {
        $this->publicadas = [];
        foreach ($menu as $n => $item) {
            $this->publicar($item['href'] ?? null, (string) ($item['label'] ?? ''), (bool) ($item['inertia'] ?? false), $n);
            foreach ((array) ($item['children'] ?? []) as $filho) {
                $this->publicar($filho['href'] ?? null, (string) ($filho['label'] ?? ''), (bool) ($filho['inertia'] ?? false), $n);
            }
            foreach ((array) ($item['ghosts'] ?? []) as $aba) {
                $this->publicar($aba['href'] ?? null, (string) ($aba['label'] ?? ''), empty($aba['recarrega']), $n);
            }
            if (isset($item['primary']['href'])) {
                $this->publicar($item['primary']['href'], (string) ($item['primary']['label'] ?? ''), (bool) ($item['inertia'] ?? false), $n, true);
            }
        }
    }

    private function publicar(mixed $href, string $nome, bool $inertia, int $item, bool $acao = false): void
    {
        $href = (string) $href;
        if ($href === '' || preg_match('~^/?#$~', $href) === 1) {
            return;
        }
        $nome = trim($nome);
        $this->publicadas[$href] ??= ['href' => $href, 'inertia' => $inertia, 'nomes' => [], 'item' => $item, 'acao' => $acao, 'usada' => false];
        $this->publicadas[$href]['acao'] = $this->publicadas[$href]['acao'] && $acao;
        if ($nome !== '' && ! in_array($nome, $this->publicadas[$href]['nomes'], true)) {
            $this->publicadas[$href]['nomes'][] = $nome;
        }
    }

    /**
     * Endereço publicado que prova a tela: o mesmo. O caminho sem a consulta só vale quando a linha diz (`caminho`): as abas
     * de `/units` são a mesma tela, mas `/pos/create` não prova `/pos/create?sub_type=repair`, que é de outro módulo.
     *
     * @param  array<int|string, mixed>  $def
     */
    private function prova(array $def): ?string
    {
        $href = (string) ($def['prova'] ?? $def[1]);
        if (isset($this->publicadas[$href])) {
            return $href;
        }
        $caminho = (string) preg_replace('/[?#].*$/', '', $href);

        return ! empty($def['caminho']) && isset($this->publicadas[$caminho]) ? $caminho : null;
    }

    /** @param  array<int|string, mixed>  $def */
    private function liberada(array $def): bool
    {
        $propria = (string) ($def['prova'] ?? $def[1]);
        if ($this->prova($def) === null && array_intersect_key(array_flip((array) ($def['junto'] ?? [])), $this->publicadas) === []) {
            return false;
        }
        $publicada = isset($this->publicadas[$propria]);
        // O menu de hoje já mostra a tela: a chave e a função da empresa não a escondem, só a permissão.
        $passa = $this->passa(array_filter((array) ($def['pede'] ?? []), fn (string $p) => ! $publicada || ! str_contains($p, ':')));
        // Publicada no menu de hoje, mas a rota barra esta pessoa: sai da fila para não voltar em "Mais".
        if (! $passa && $publicada) {
            $this->publicadas[$propria]['usada'] = true;
        }

        return $passa;
    }

    /** @param  list<string>  $pede */
    private function passa(array $pede): bool
    {
        foreach ($pede as $p) {
            $ok = $this->conferidas[$p] ??= match (true) {
                $p === 'administrador' => $this->pessoa->hasRole('Admin#'.$this->empresa),
                str_starts_with($p, 'funcao:') => $this->funcaoLigada(substr($p, 7)),
                str_starts_with($p, 'chave:') => $this->flags->isOn(substr($p, 6), ['business_id' => $this->empresa]),
                $p === 'contas:todas' => ! ContasDaPessoa::limitada($this->empresa, $this->pessoa),
                default => $this->pessoa->canAny(explode('|', $p)),
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    private function funcaoLigada(string $nome): bool
    {
        [$area, $funcao] = explode('.', $nome, 2);

        return array_key_exists($funcao, FuncoesDaEmpresa::catalogo($area)) && $this->funcoes->ligada($this->empresa, $area, $funcao);
    }

    /**
     * Quantas telas do ramo esta pessoa abre sem contar as que o ramo divide com outro lugar.
     *
     * @param  array<string, mixed>  $grupo
     * @param  list<array<string, mixed>>  $grupos
     */
    private function telasSoDoGrupo(array $grupo, array $grupos): int
    {
        $enderecos = function (array $chaves): array {
            $saida = [];
            foreach ($chaves as $chave) {
                // Quem cria sem poder listar (a OS, por exemplo) só tem a ação, e ela também abre o ramo.
                foreach ([...(array) config("menu_novo.lugares.{$chave}.telas"), ...(array) config("menu_novo.lugares.{$chave}.acoes")] as $t) {
                    foreach ([$t, ...($t['dentro'] ?? [])] as $x) {
                        if ($x[1] !== null) {
                            $saida[$x[1]] = $x;
                        }
                    }
                }
            }

            return $saida;
        };
        $dosOutros = $enderecos(array_merge(...array_map(fn ($g) => isset($g['ramo']) ? [] : $g['lugares'], $grupos)));

        return count(array_filter(array_diff_key($enderecos($grupo['lugares']), $dosOutros), fn (array $t) => $this->liberada($t)));
    }

    /** @return array<string, mixed>|null */
    private function lugar(string $chave): ?array
    {
        $def = (array) config("menu_novo.lugares.{$chave}");
        $telas = array_values(array_filter(array_map(fn ($t) => $this->tela($t, $chave), (array) $def['telas'])));
        $acoes = array_values(array_filter(array_map(fn ($t) => $this->tela($t, $chave), (array) ($def['acoes'] ?? []))));
        if ($telas === []) {
            // Quem só lança (compra, por exemplo) tem a ação e nenhuma tela: o lugar abre nela, com o nome dela.
            return count($acoes) === 1 ? ['chave' => $chave, 'nome' => $acoes[0]['nome'], 'icone' => $def['icone'], 'telas' => $acoes, 'acoes' => []]
                : ($acoes === [] ? null : ['chave' => $chave, 'nome' => $def['nome'], 'icone' => $def['icone'], 'telas' => $acoes, 'acoes' => []]);
        }

        return ['chave' => $chave, 'nome' => $def['nome'], 'icone' => $def['icone'], 'telas' => $telas, 'acoes' => $acoes];
    }

    /**
     * @param  array<int|string, mixed>  $def
     * @return array<string, mixed>|null
     */
    private function tela(array $def, ?string $lugar = null): ?array
    {
        $dentro = array_values(array_filter(array_map(fn ($t) => $this->tela($t, $lugar), (array) ($def['dentro'] ?? []))));
        $propria = $def[1] !== null && $this->liberada($def) ? $this->usar($def, $lugar) : null;
        if ($propria === null && isset($def['ou'])) {
            return $this->tela([1 => $def['ou']] + array_intersect_key($def['ou_so'] ?? [], ['junto' => 1, 'pede' => 1]) + array_diff_key($def, ['ou' => 1, 'ou_so' => 1, 'junto' => 1, 'prova' => 1]), $lugar);
        }
        if ($propria === null && $dentro === []) {
            return null;
        }
        $saida = ['nome' => $def[0]] + ($propria ?? ['href' => $dentro[0]['href'], 'inertia' => $dentro[0]['inertia']]);
        if (! empty($def['mais'])) {
            $saida['mais'] = true;
        }
        if (! empty($def['fora'])) {
            $saida['fora'] = true;
        }
        if (! empty($def['busca'])) {
            $saida['busca'] = $def['busca'];
        }
        if (! empty($def['abre'])) {
            $saida['abre'] = $def['abre'];
        }
        if (! empty($def['tambem'])) {
            $saida['tambem'] = $def['tambem'];
        }
        if (! empty($def['propria'])) {
            $saida['propria'] = $def['propria'];
        }
        // Uma tela só na segunda linha é a própria aba.
        if (count($dentro) > 1 || ($dentro !== [] && $propria !== null)) {
            $saida['dentro'] = $dentro;
            if (! empty($def['abre_filha'])) {
                $saida['abre_filha'] = true;
            }
        }

        return $saida;
    }

    /**
     * Tira a tela da fila (a mesma não aparece em dois lugares) e guarda os nomes antigos, para a busca.
     *
     * @param  array<int|string, mixed>  $def
     * @return array{href: string, inertia: bool, antes?: list<string>}|null
     */
    private function usar(array $def, ?string $lugar): ?array
    {
        $href = (string) $def[1];
        $prova = $this->prova($def);
        if (isset($def['junto']) && $prova === null) {
            $repetida = isset($this->mostradas[$href]);
            $this->mostradas[$href] = true;

            return $repetida ? null : ['href' => $href, 'inertia' => false];
        }
        $p = &$this->publicadas[(string) $prova];
        $mesma = $prova === ($def['prova'] ?? $href);
        if ($mesma && $p['usada']) {
            return null;
        }
        if ($mesma) {
            $p['usada'] = true;
            if ($lugar !== null) {
                $this->lugarDoItem[$p['item']] ??= $lugar;
            }
        }
        $nomes = $mesma ? $p['nomes'] : [];
        if (isset($def['ou'], $this->publicadas[$def['ou']])) {
            $this->publicadas[$def['ou']]['usada'] = true;
            array_push($nomes, ...$this->publicadas[$def['ou']]['nomes']);
        }
        $antes = [...(array) ($def['antes'] ?? []), ...array_filter($nomes, fn (string $n) => mb_strtolower($n) !== mb_strtolower((string) $def[0]))];

        return ['href' => $href, 'inertia' => $p['inertia']] + ($antes === [] ? [] : ['antes' => $antes]);
    }

    /**
     * O que o menu de hoje mostra e a config não lista. Vai para o lugar dos irmãos; sem irmão, vira um lugar próprio.
     *
     * @param  array<int, array<string, mixed>>  $bruto
     * @param  array<int, array<string, mixed>>  $hoje
     * @param  array<string, array<string, mixed>|null>  $prontos
     * @param  list<string>  $grupos
     * @return array<string, list<array<string, mixed>>>
     */
    private function sobras(array $bruto, array $hoje, array &$prontos, array $grupos): array
    {
        $visiveis = [];
        foreach ($hoje as $item) {
            foreach ([[$item], (array) ($item['children'] ?? []), (array) ($item['ghosts'] ?? []), [$item['primary'] ?? []]] as $lista) {
                foreach ($lista as $x) {
                    $visiveis[(string) ($x['href'] ?? '')] = true;
                }
            }
        }
        $porItem = [];
        foreach ($this->publicadas as $href => $p) {
            if (! $p['usada'] && isset($visiveis[$href])) {
                $porItem[$p['item']][] = $p;
            }
        }

        $sobras = (array) config('menu_novo.sobras');
        $lugarNaLista = array_flip(array_keys($sobras));
        $avulsos = $ordem = [];
        foreach ($porItem as $n => $paginas) {
            $item = $bruto[$n];
            $telas = $acoes = [];
            foreach ($paginas as $p) {
                $t = ['nome' => $p['nomes'][count($p['nomes']) - 1] ?? (string) $item['label'], 'href' => $p['href'], 'inertia' => $p['inertia']];
                $p['acao'] ? $acoes[] = $t : $telas[] = $t;
            }
            $irmao = $this->lugarDoItem[$n] ?? null;
            if ($irmao !== null && ($prontos[$irmao] ?? null) !== null) {
                array_push($prontos[$irmao]['telas'], ...array_map(fn ($t) => $t + ['mais' => true], $telas));
                array_push($prontos[$irmao]['acoes'], ...$acoes);

                continue;
            }
            if ($telas === []) {
                // O item do módulo só tem o botão de criar: sem isto ele sumia inteiro.
                [$telas, $acoes] = [$acoes, []];
            }
            $partes = explode('/', trim((string) preg_replace('/[?#].*$/', '', $telas[0]['href']), '/'));
            $trecho = isset($partes[1], $sobras["{$partes[0]}/{$partes[1]}"]) ? "{$partes[0]}/{$partes[1]}" : $partes[0];
            $doItem = (string) ($item['group'] ?? '');
            [$grupo, $icone] = $sobras[$trecho] ?? [config('menu_novo.grupo_do_modulo')[$doItem] ?? $doItem, (string) ($item['icon'] ?? 'Circle')];
            $grupo = in_array($grupo, $grupos, true) ? $grupo : (in_array('sistema', $grupos, true) ? 'sistema' : $grupos[count($grupos) - 1]);
            $avulsos[$grupo][] = [
                'chave' => 'item_'.$n, 'nome' => (string) $item['label'], 'icone' => $icone, 'telas' => $telas, 'acoes' => $acoes,
            ] + array_intersect_key($item, ['pendentes' => 1, 'rotas' => 1]);
            $ordem['item_'.$n] = $lugarNaLista[$trecho] ?? PHP_INT_MAX;
        }

        // Na ordem da config, e não na que os módulos publicaram; quem não está nela fica no fim, como veio.
        return array_map(function (array $lugares) use ($ordem): array {
            usort($lugares, fn (array $a, array $b) => $ordem[$a['chave']] <=> $ordem[$b['chave']]);

            return $lugares;
        }, $avulsos);
    }
}

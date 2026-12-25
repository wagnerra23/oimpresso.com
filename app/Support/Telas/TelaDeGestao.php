<?php

declare(strict_types=1);

namespace App\Support\Telas;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Closure;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monta a tela `Gestao/Painel`: números, tabelas com ações, formulários e textos prontos. O servidor
 * decide o que aparece; ação que a pessoa não pode fazer não é mandada (e a rota recusa do mesmo jeito).
 */
final class TelaDeGestao
{
    /** @var array<string, mixed> */
    private array $tela;

    private ?Closure $abre = null;

    private function __construct(string $titulo, string $descricao)
    {
        $this->tela = ['titulo' => $titulo, 'descricao' => $descricao, 'abas' => [], 'voltar' => null, 'acoes' => [], 'blocos' => []];
    }

    public static function nova(string $titulo, string $descricao = ''): self
    {
        return new self($titulo, $descricao);
    }

    /** @param  list<array{0: string, 1: string}>  $abas  [rótulo, endereço] */
    public function abas(array $abas, string $ativa): self
    {
        $this->tela['abas'] = array_map(fn (array $a) => ['rotulo' => $a[0], 'href' => $a[1], 'ativa' => $a[1] === $ativa], $abas);

        return $this;
    }

    public function voltar(string $rotulo, string $href): self
    {
        $this->tela['voltar'] = compact('rotulo', 'href');

        return $this;
    }

    /** @param  array<string, mixed>  $acao */
    public function acao(array $acao): self
    {
        $this->tela['acoes'][] = $acao;

        return $this;
    }

    /** @param  list<array<string, mixed>>  $itens */
    public function numeros(array $itens, ?string $titulo = null): self
    {
        return $itens === [] ? $this : $this->bloco(['tipo' => 'numeros', 'titulo' => $titulo, 'itens' => $itens]);
    }

    /**
     * @param  array<string, string|array{0: string, 1: string}>  $colunas  campo → rótulo, ou [rótulo, tipo]
     * @param  iterable<array<string, mixed>>  $linhas
     * @param  array<string, mixed>  $extra  ajuda, acoes, novo, baixar, paginacao
     */
    public function tabela(string $id, string $titulo, array $colunas, iterable $linhas, string $vazio, array $extra = []): self
    {
        $cols = [];
        foreach ($colunas as $campo => $c) {
            $cols[] = ['campo' => $campo, 'rotulo' => is_array($c) ? $c[0] : $c, 'tipo' => is_array($c) ? $c[1] : 'texto'];
        }

        return $this->bloco(['tipo' => 'tabela', 'id' => $id, 'titulo' => $titulo, 'colunas' => $cols,
            'linhas' => array_values(is_array($linhas) ? $linhas : iterator_to_array($linhas, false)), 'vazio' => $vazio] + array_filter($extra, fn ($v) => $v !== null));
    }

    /** @param  list<array<string, mixed>>  $campos  @param  array<string, mixed>  $valores */
    public function filtros(array $campos, array $valores): self
    {
        return $this->bloco(['tipo' => 'filtros', 'campos' => $campos, 'valores' => (object) $valores]);
    }

    /** @param  array<string, mixed>  $acao */
    public function formulario(string $titulo, array $acao, ?string $ajuda = null): self
    {
        return $this->bloco(['tipo' => 'formulario', 'titulo' => $titulo, 'ajuda' => $ajuda, 'acao' => $acao]);
    }

    /**
     * Quadro em colunas. `$acao` é a mesma para todo cartão (mover); funciona pelo teclado, sem arrastar.
     *
     * @param  list<array{titulo: string, total: int, cartoes: list<array<string, mixed>>}>  $colunas  @param  array<string, mixed>|null  $acao
     */
    public function quadro(string $id, array $colunas, ?array $acao = null): self
    {
        return $this->bloco(['tipo' => 'quadro', 'id' => $id, 'colunas' => $colunas, 'acao' => $acao]);
    }

    /** @param  array{rotulo: string, href: string}|null  $link */
    public function texto(string $titulo, string $texto, bool $copiar = false, ?array $link = null): self
    {
        return $this->bloco(['tipo' => 'texto', 'titulo' => $titulo, 'texto' => $texto, 'copiar' => $copiar, 'link' => $link]);
    }

    /** O que a pessoa acabou de pedir: texto para copiar ou aviso. A tela vai até ele. */
    public function novidade(string $titulo, string $texto, ?string $tom = null): self
    {
        return $this->bloco(['tipo' => 'texto', 'titulo' => $titulo, 'texto' => $texto, 'copiar' => $tom === null, 'link' => null, 'tom' => $tom, 'novo' => true]);
    }

    /**
     * Tira da tela botão, baixa e link cujo endereço a pessoa não abre: o que aparece, funciona.
     *
     * @param  Closure(string): bool  $abre
     */
    public function so(Closure $abre): self
    {
        $this->abre = $abre;

        return $this;
    }

    public function resposta(): Response
    {
        return Inertia::render('Gestao/Painel', ['tela' => $this->abre === null ? $this->tela : $this->filtrada($this->abre)]);
    }

    /** @return array<string, mixed> */
    private function filtrada(Closure $abre): array
    {
        $ok = fn (mixed $x, string $campo) => ! is_array($x) || ! isset($x[$campo]) || ! str_starts_with((string) $x[$campo], '/') || $abre(str_replace('{id}', '1', (string) $x[$campo]));
        $tela = $this->tela;
        $tela['acoes'] = array_values(array_filter($tela['acoes'], fn ($a) => $ok($a, 'url')));
        foreach ($tela['blocos'] as $i => $b) {
            if (! $ok($b['acao'] ?? null, 'url')) {
                unset($tela['blocos'][$i]);

                continue;
            }
            foreach (['novo' => 'url', 'baixar' => 'href'] as $k => $campo) {
                if (! $ok($b[$k] ?? null, $campo)) {
                    unset($b[$k]);
                }
            }
            if (($b['tipo'] ?? '') === 'tabela') {
                $fora = array_column(array_filter($b['acoes'] ?? [], fn ($a) => ! $ok($a, 'url')), 'chave');
                $b['acoes'] = array_values(array_filter($b['acoes'] ?? [], fn ($a) => $ok($a, 'url')));
                $b['linhas'] = array_map(function (array $l) use ($fora, $ok) {
                    if (isset($l['_acoes'])) {
                        $l['_acoes'] = array_values(array_diff($l['_acoes'], $fora));
                    }

                    return array_map(fn ($v) => $ok($v, 'href') ? $v : ($v['texto'] ?? ''), $l);
                }, $b['linhas']);
            }
            $tela['blocos'][$i] = $b;
        }
        $tela['blocos'] = array_values($tela['blocos']);

        return $tela;
    }

    /** @param  array<string, mixed>  $extra */
    public static function campo(string $nome, string $rotulo, string $tipo = 'texto', bool $obrigatorio = false, array $extra = []): array
    {
        return ['nome' => $nome, 'rotulo' => $rotulo, 'tipo' => $tipo, 'obrigatorio' => $obrigatorio] + $extra;
    }

    /** @param  array<int|string, string>  $lista  @return array{opcoes: list<array{valor: string, rotulo: string}>} */
    public static function opcoes(array $lista): array
    {
        return ['opcoes' => array_map(fn ($v, $r) => ['valor' => (string) $v, 'rotulo' => $r], array_keys($lista), array_values($lista))];
    }

    /** @param  list<array<string, mixed>>  $campos  @param  array<string, mixed>  $extra */
    public static function fazer(string $chave, string $rotulo, string $url, array $campos = [], array $extra = []): array
    {
        return ['chave' => $chave, 'rotulo' => $rotulo, 'url' => $url, 'campos' => $campos] + $extra;
    }

    /** @return array{texto: string, tom: string} */
    public static function selo(string $texto, string $tom = 'neutral'): array
    {
        return compact('texto', 'tom');
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $p
     * @return array{pagina: int, paginas: int, total: int, parametro: string}
     */
    public static function paginacao(LengthAwarePaginator $p): array
    {
        return ['pagina' => $p->currentPage(), 'paginas' => $p->lastPage(), 'total' => $p->total(), 'parametro' => $p->getPageName()];
    }

    /**
     * Regra de negócio recusada (DomainException) vira erro no formulário, não erro 500.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function tentar(Closure $fn, string $campo = 'geral'): mixed
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            throw ValidationException::withMessages([$campo => $e->getMessage()]);
        }
    }

    /** A tela "Funções" de uma área: o que dá para ligar, com os ajustes de cada uma. */
    public static function funcoes(FuncoesDaEmpresa $funcoes, int $businessId, string $area, string $url, bool $podeEditar): self
    {
        $tela = self::nova('Funções', 'Ligue só o que a empresa vai usar. Tudo começa desligado e pode ser desligado de novo sem perder o que foi gravado.');
        foreach (collect($funcoes->lista($businessId, $area))->groupBy('grupo') as $grupo => $lista) {
            $linhas = $lista->map(fn (array $f) => [
                'id' => $f['chave'], 'rotulo' => $f['rotulo'], 'ajuda' => $f['ajuda'],
                'situacao' => $f['ligada'] ? self::selo('Ligada', 'success') : self::selo('Desligada'),
                'ajustes' => implode(' · ', array_map(fn (array $a) => $a['rotulo'].': '.self::mostrarAjuste($a), $f['ajustes'])) ?: '—',
                '_acoes' => $podeEditar ? ['definir-'.$f['chave']] : [],
            ])->all();
            $acoes = $lista->map(fn (array $f) => self::fazer('definir-'.$f['chave'], $f['ligada'] ? 'Ajustar' : 'Ligar', $url.'/'.$f['chave'], array_merge(
                [self::campo('ligada', 'Função ligada', 'sim_nao', false, ['padrao' => true])],
                array_map(fn (array $a) => self::campo($a['campo'], $a['rotulo'], match ($a['tipo']) {
                    'decimal' => 'moeda', 'texto' => 'texto', default => $a['tipo'],
                }, false, ['padrao' => $a['valor']] + ($a['opcoes'] !== null ? self::opcoes($a['opcoes']) : [])), $f['ajustes']),
            ), ['confirmar' => $f['ajuda']]))->all();
            $tela->tabela('funcoes-'.md5((string) $grupo), (string) $grupo, ['rotulo' => 'Função', 'ajuda' => 'O que faz', 'situacao' => 'Situação', 'ajustes' => 'Ajustes'], $linhas, 'Nenhuma função.', ['acoes' => $acoes]);
        }

        return $tela;
    }

    /** @param  array<string, mixed>  $a */
    private static function mostrarAjuste(array $a): string
    {
        return match ($a['tipo']) {
            'sim_nao' => $a['valor'] ? 'sim' : 'não',
            'opcao' => (string) ($a['opcoes'][$a['valor']] ?? $a['valor']),
            'decimal' => number_format((float) $a['valor'], 2, ',', '.'),
            default => (string) $a['valor'],
        };
    }

    /** @param  array<string, mixed>  $b */
    private function bloco(array $b): self
    {
        $this->tela['blocos'][] = $b;

        return $this;
    }
}

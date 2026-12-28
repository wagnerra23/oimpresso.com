<?php

declare(strict_types=1);

namespace App\Support\Telas;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** O que toda tela de gestão repete: período, volta com mensagem, texto pronto para copiar, função ligada. */
trait ComTelaDeGestao
{
    /** Área em `config('<area>.funcoes')`. */
    abstract protected function area(): string;

    protected function empresa(Request $r): int
    {
        return (int) $r->session()->get('user.business_id');
    }

    protected function pessoa(Request $r): User
    {
        /** @var User $u */
        $u = $r->user();

        return $u;
    }

    protected function ligada(Request $r, string $funcao): bool
    {
        return app(FuncoesDaEmpresa::class)->ligada($this->empresa($r), $this->area(), $funcao);
    }

    /** Função desligada não existe para a empresa: 404, nas telas e nas gravações. */
    protected function exigirLigada(Request $r, string $funcao): void
    {
        abort_unless($this->ligada($r, $funcao), 404);
    }

    protected function ajuste(Request $r, string $funcao, string $campo): mixed
    {
        return app(FuncoesDaEmpresa::class)->ajuste($this->empresa($r), $this->area(), $funcao, $campo);
    }

    /** @param  list<array{0: string, 1: string}>  $abas */
    protected function tela(Request $r, string $titulo, array $abas, string $ativa, string $descricao = ''): TelaDeGestao
    {
        $t = TelaDeGestao::nova($titulo, $descricao)->abas($abas, $ativa);
        foreach ((array) $r->session()->get($this->area().'_textos', []) as $x) {
            $t->novidade($x['titulo'], $x['texto'], $x['tom'] ?? null);
        }

        return $t;
    }

    protected function definirFuncao(Request $r, string $funcao): RedirectResponse
    {
        return $this->fazer(function () use ($r, $funcao) {
            app(FuncoesDaEmpresa::class)->definir($this->empresa($r), $this->area(), $funcao, $r->boolean('ligada'), $r->except(['ligada', '_chave', '_token']), (int) $this->pessoa($r)->id);

            return $r->boolean('ligada') ? 'Função ligada.' : 'Função desligada. O que foi gravado continua guardado.';
        });
    }

    /**
     * @param  Closure(): string  $fn  grava e devolve a mensagem de volta
     * @param  bool  $lancamento  lançamento sem outra trava: a cópia do mesmo pedido em segundos também não repete
     */
    protected function fazer(Closure $fn, bool $lancamento = false): RedirectResponse
    {
        $msg = EnvioRepetido::umaVez(request(), fn () => TelaDeGestao::tentar($fn), $lancamento) ?? EnvioRepetido::AVISO;

        return back()->with('status', ['success' => 1, 'msg' => $msg, 'id' => Str::random(8), 'aviso' => request()->attributes->getBoolean('tela_aviso')]);
    }

    /** Texto que a pessoa copia e envia. O sistema não envia nada. */
    protected function pronto(Request $r, string $titulo, string $texto): string
    {
        $this->guardarTexto($r, compact('titulo', 'texto'));

        return 'Texto pronto para copiar. O sistema não envia.';
    }

    /** Deu certo, mas pede atenção: a mensagem não sai em verde, e o texto fica na tela até a próxima ação. */
    protected function atencao(Request $r, string $titulo, string $texto): string
    {
        $r->attributes->set('tela_aviso', true);
        $this->guardarTexto($r, ['titulo' => $titulo, 'texto' => $texto, 'tom' => 'warning']);

        return $texto;
    }

    /** @param  array{titulo: string, texto: string, tom?: string}  $x */
    private function guardarTexto(Request $r, array $x): void
    {
        $k = $this->area().'_textos';
        $r->session()->flash($k, [...(array) $r->session()->get($k, []), $x]);
    }

    protected function com(string $mensagem, Closure $fn): string
    {
        $fn();

        return $mensagem;
    }

    /** @return array{0: Carbon, 1: Carbon} do começo do mês até hoje, ou o período pedido (até um ano) */
    protected function periodo(Request $r): array
    {
        $ate = $this->data($r->query('ate'), now());
        $de = $this->data($r->query('de'), $ate->copy()->startOfMonth());

        return $de->gt($ate) || $de->diffInDays($ate) > 366 ? [$ate->copy()->startOfMonth(), $ate] : [$de, $ate];
    }

    protected function data(mixed $v, Carbon $padrao): Carbon
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && Carbon::hasFormat($v, 'Y-m-d') ? Carbon::parse($v) : $padrao->copy()->startOfDay();
    }

    /** Texto do pedido. Lista no lugar de texto é pedido torto: vale vazio, e a regra do campo recusa sem erro 500. */
    protected function escrito(Request $r, string $campo): string
    {
        $v = $r->input($campo);

        return is_scalar($v) ? (string) $v : '';
    }

    protected function numero(mixed $v): ?int
    {
        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }

    protected function pertence(string $tabela, int $biz, int $id): void
    {
        abort_unless(DB::table($tabela)->where('business_id', $biz)->where('id', $id)->exists(), 404);
    }

    /** @param  array<string, mixed>  $d */
    protected function inserir(string $tabela, int $biz, array $d): int
    {
        return (int) DB::table($tabela)->insertGetId($d + ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Busca de contato da própria empresa para o campo de busca das telas. */
    protected function contatos(int $biz, string $q): \Illuminate\Http\JsonResponse
    {
        $q = trim($q);

        return response()->json(mb_strlen($q) < 2 ? [] : DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->where('type', '!=', 'supplier')->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orderBy('name')->limit(12)->get(['id', 'name', 'mobile'])
            ->map(fn ($p) => ['valor' => (string) $p->id, 'rotulo' => $p->name.($p->mobile ? ' · final '.substr((string) preg_replace('/\D/', '', $p->mobile), -4) : '')]));
    }
}

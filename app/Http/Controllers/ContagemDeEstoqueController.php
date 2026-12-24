<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Estoque\ContagemDaLoja;
use App\Services\Estoque\ContagemInventarioException;
use App\Services\Estoque\ContagemInventarioService;
use App\Services\Loja\EtiquetasRfid;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Contagem de estoque (UC-VLOJ-116 a 129): abrir por setor, contar com leitor, ver as diferenças e aprovar.
 *
 * Atrás da chave `contagem_de_estoque` da empresa (desligada: 404). Permissões: contar = `estoque.contar`; ver as
 * diferenças, mandar recontar e aprovar = `estoque.aprovar_contagem`. Quem só conta não vê o saldo do sistema.
 *
 * REGRA MESTRE: só `ContagemInventarioService::aprovar` mexe no saldo. Tier 0: a empresa vem da sessão, e contagem de
 * outra empresa ou de loja que não é do usuário responde 404.
 */
class ContagemDeEstoqueController extends Controller
{
    private const CONTAR = 'estoque.contar';

    private const APROVAR = 'estoque.aprovar_contagem';

    public function __construct(
        private readonly ContagemDaLoja $loja,
        private readonly ContagemInventarioService $contagem,
        private readonly RegrasDaLoja $regras,
        private readonly LojaDoUsuario $lojaDoUsuario,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $businessId = $this->empresa($request);

        return Inertia::render('Estoque/Contagem/Index', [
            'contagens' => fn () => $this->lista($businessId),
            'lojas' => fn () => $this->lojas($businessId),
            'categorias' => fn () => DB::table('categories as c')->leftJoin('categories as pai', 'pai.id', '=', 'c.parent_id')
                ->where('c.business_id', $businessId)->where('c.category_type', 'product')->whereNull('c.deleted_at')
                ->orderByRaw('COALESCE(pai.name, c.name), c.parent_id, c.name')->get(['c.id', 'c.name', 'pai.name as pai'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => $c->pai ? "{$c->pai} › {$c->name}" : (string) $c->name])->all(),
            'marcas' => fn () => DB::table('brands')->where('business_id', $businessId)->whereNull('deleted_at')->orderBy('name')
                ->get(['id', 'name'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->name])->all(),
            'colecoes' => fn () => $this->loja->colecoes($businessId),
            // UC-VLOJ-468: quanto falta contar por loja e classe (chave `contagem_rotativa`; desligada, a prop não vai).
            ...(($rotativa = app(\App\Services\Loja\ContagemRotativa::class))->ligada($businessId)
                ? ['rotativa' => fn () => array_map(fn ($l) => ['loja' => $l] + $rotativa->doDia($businessId, (int) $l['id']), $this->lojas($businessId))] : []),
            'permissions' => $this->permissoes(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir(self::CONTAR);
        $dados = $request->validate([
            'location_id' => ['required', 'integer'],
            'descricao' => ['nullable', 'string', 'max:191'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'colecao' => ['nullable', 'string', 'max:191'],
            'sugestao' => ['nullable', 'boolean'],
        ]);
        $loja = (int) $dados['location_id'];
        // Função nova: a loja fora da permissão é sempre recusada, sem depender da chave conferir_loja_ao_gravar.
        if (! $this->lojaDoUsuario->daEmpresa($businessId, [$loja]) || ! in_array($loja, array_column($this->lojas($businessId), 'id'), true)) {
            return response()->json(['mensagem' => LojaDoUsuario::MENSAGEM], 403);
        }

        return $this->tentar(fn () => ['contagem' => ['id' => $this->loja->abrir($businessId, $loja, (int) auth()->id(), $dados['descricao'] ?? null, $dados)]]);
    }

    public function show(Request $request, int $contagem): InertiaResponse
    {
        $businessId = $this->empresa($request);
        $c = $this->visivel($businessId, $contagem);
        $aprova = (bool) auth()->user()->can(self::APROVAR);
        $verDiferencas = $aprova && in_array($c->status, ['fechada', 'ajustada'], true);

        return Inertia::render('Estoque/Contagem/Show', [
            'contagem' => $this->resumo($businessId, $c),
            'contados' => fn () => $c->status === 'aberta' ? $this->loja->contados($businessId, (int) $c->id) : [],
            'totais' => fn () => $this->totais($businessId, $c),
            'faltantes' => fn () => $c->status === 'aberta' ? $this->loja->listaDeFaltantes($businessId, $c) : [],
            'diferencas' => fn () => $verDiferencas ? $this->diferencas($businessId, (int) $c->id) : null,
            'recusa_aprovar' => fn () => $aprova && $c->status === 'fechada' ? $this->loja->recusaDeAprovar($businessId, (int) $c->id, auth()->user()) : null,
            'permissions' => $this->permissoes(),
            // UC-VLOJ-566: leitura em lote da leitora de RFID (chave `inventario_rfid`; desligada, a prop não vai).
            ...($this->regras->ligada($businessId, EtiquetasRfid::CHAVE) ? ['rfid' => true] : []),
        ]);
    }

    /** A lista da leitora de RFID: soma uma peça por etiqueta nova e devolve as que ninguém ligou. */
    public function lerRfid(Request $request, int $contagem, EtiquetasRfid $rfid): JsonResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000000']]);

        return $this->agir($request, $contagem, [self::CONTAR], function (int $biz, object $c) use ($dados, $rfid) {
            $this->exigirRfid($biz);

            return ['leitura' => $rfid->ler($biz, $c, $dados['texto'], (int) auth()->id())];
        });
    }

    /** Diz de que peça são as etiquetas. */
    public function ligarRfid(Request $request, int $contagem, EtiquetasRfid $rfid): JsonResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000000'], 'codigo' => ['required', 'string', 'max:191'], 'trocar' => ['nullable', 'boolean']]);

        return $this->agir($request, $contagem, [self::CONTAR], function (int $biz) use ($dados, $rfid) {
            $this->exigirRfid($biz);

            return $rfid->ligar($biz, $dados['codigo'], $dados['texto'], (bool) ($dados['trocar'] ?? false), (int) auth()->id());
        });
    }

    private function exigirRfid(int $businessId): void
    {
        abort_unless($this->regras->ligada($businessId, EtiquetasRfid::CHAVE), 404);
    }

    public function ler(Request $request, int $contagem): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir(self::CONTAR);
        $c = $this->visivel($businessId, $contagem);
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:191'],
            'quantidade' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'chave' => ['nullable', 'string', 'max:64'],
        ]);

        return $this->tentar(fn () => [
            'item' => $this->loja->ler($businessId, $c, $dados['codigo'], (string) ($dados['quantidade'] ?? '1'), (int) auth()->id(), $dados['chave'] ?? null),
            'totais' => $this->totais($businessId, $c),
        ]);
    }

    public function corrigir(Request $request, int $contagem, int $variacao): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir(self::CONTAR);
        $c = $this->visivel($businessId, $contagem);
        $dados = $request->validate(['quantidade' => ['required', 'numeric', 'min:0', 'max:999999']]);
        if (! DB::table('estoque_contagem_itens')->where('contagem_id', $c->id)->where('variation_id', $variacao)->exists()) {
            abort(404);
        }

        return $this->tentar(fn () => [
            'item' => $this->loja->corrigir($businessId, $c, $variacao, (string) $dados['quantidade'], (int) auth()->id()),
            'totais' => $this->totais($businessId, $c),
        ]);
    }

    public function recontar(Request $request, int $contagem, int $variacao): JsonResponse
    {
        return $this->agir($request, $contagem, [self::CONTAR], function (int $biz, object $c) use ($variacao) {
            $this->loja->recontar($biz, (int) $c->id, [$variacao], (int) auth()->id());

            return [];
        });
    }

    public function zerarFaltantes(Request $request, int $contagem): JsonResponse
    {
        return $this->agir($request, $contagem, [self::CONTAR], fn (int $biz, object $c) => ['zeradas' => $this->loja->zerarFaltantes($biz, (int) $c->id, (int) auth()->id())]);
    }

    public function fechar(Request $request, int $contagem): JsonResponse
    {
        return $this->agir($request, $contagem, [self::CONTAR, self::APROVAR], function (int $biz, object $c) {
            if (! DB::table('estoque_contagem_itens')->where('contagem_id', $c->id)->exists()) {
                throw new ContagemInventarioException('vazia', 'Nada contado ainda. Leia ao menos uma peça ou cancele a contagem.');
            }
            $this->contagem->fechar($biz, (int) $c->id, (int) auth()->id());

            return [];
        });
    }

    public function reabrir(Request $request, int $contagem): JsonResponse
    {
        $variacoes = array_map('intval', (array) ($request->validate(['variacoes' => ['nullable', 'array', 'max:2000'], 'variacoes.*' => ['integer']])['variacoes'] ?? []));

        return $this->agir($request, $contagem, [self::APROVAR], function (int $biz, object $c) use ($variacoes) {
            $this->loja->reabrir($biz, (int) $c->id, array_values($variacoes), (int) auth()->id());

            return [];
        });
    }

    public function cancelar(Request $request, int $contagem): JsonResponse
    {
        return $this->agir($request, $contagem, [self::CONTAR, self::APROVAR], function (int $biz, object $c) {
            // Contagem fechada já espera a decisão de quem aprova.
            if ($c->status === 'fechada') {
                $this->exigir(self::APROVAR);
            }
            $this->loja->cancelar($biz, (int) $c->id);

            return [];
        });
    }

    public function aprovar(Request $request, int $contagem): JsonResponse
    {
        return $this->agir($request, $contagem, [self::APROVAR], fn (int $biz, object $c) => ['ajuste' => $this->loja->aprovar($biz, (int) $c->id, auth()->user())]);
    }

    // ── Peças ────────────────────────────────────────────────────────────────────────────────

    /**
     * Chave, permissão, contagem visível e a recusa em português, para as ações sem corpo.
     *
     * @param  list<string>  $permissoes  basta uma
     * @param  callable(int, object): array<string, mixed>  $acao
     */
    private function agir(Request $request, int $contagem, array $permissoes, callable $acao): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir(...$permissoes);
        $c = $this->visivel($businessId, $contagem);

        return $this->tentar(fn () => $acao($businessId, $c));
    }

    /** @param  callable(): array<string, mixed>  $acao */
    private function tentar(callable $acao): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $acao());
        } catch (ContagemInventarioException $e) {
            return response()->json(['mensagem' => $e->getMessage(), 'codigo' => $e->codigo], 422);
        }
    }

    /** @return list<array<string, mixed>> */
    private function lista(int $businessId): array
    {
        return DB::table('estoque_contagens as c')->join('business_locations as l', 'l.id', '=', 'c.location_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.aberta_por')
            ->where('c.business_id', $businessId)->whereIn('c.location_id', array_column($this->lojas($businessId), 'id') ?: [0])
            ->orderByRaw("FIELD(c.status, 'aberta', 'fechada', 'ajustada', 'cancelada')")->orderByDesc('c.id')->limit(100)
            ->select('c.*', 'l.name as loja', 'u.first_name as quem_abriu')
            ->selectRaw('(SELECT COUNT(*) FROM estoque_contagem_itens i WHERE i.contagem_id = c.id) as itens')
            ->get()->map(fn ($c) => $this->resumo($businessId, $c) + ['itens' => (int) $c->itens])->all();
    }

    /** @return array<string, mixed> */
    private function resumo(int $businessId, object $c): array
    {
        return [
            'id' => (int) $c->id,
            'loja' => (string) ($c->loja ?? DB::table('business_locations')->where('business_id', $businessId)->where('id', $c->location_id)->value('name')),
            'descricao' => $c->descricao,
            'setor' => $this->loja->nomeDoSetor($businessId, $c),
            'status' => (string) $c->status,
            'aberta_em' => $c->aberta_em,
            'fechada_em' => $c->fechada_em,
            'ajustada_em' => $c->ajustada_em,
            'quem_abriu' => (string) ($c->quem_abriu ?? DB::table('users')->where('id', $c->aberta_por)->value('first_name')),
        ];
    }

    /** @return array{itens:int, pecas:float, faltam:int} */
    private function totais(int $businessId, object $c): array
    {
        $contado = DB::table('estoque_contagem_itens')->where('business_id', $businessId)->where('contagem_id', $c->id)
            ->selectRaw('COUNT(*) as itens, COALESCE(SUM(qtd_contada), 0) as pecas')->first();

        return ['itens' => (int) $contado->itens, 'pecas' => round((float) $contado->pecas, 4),
            'faltam' => $c->status === 'aberta' ? $this->loja->faltantes($businessId, $c)->count() : 0];
    }

    /** @return list<array<string, mixed>> valores em reais só para quem vê custo */
    private function diferencas(int $businessId, int $contagemId): array
    {
        $verCusto = (bool) auth()->user()->can('view_purchase_price');

        return array_map(fn (array $d) => [
            'variation_id' => $d['variation_id'], 'produto' => $d['produto'], 'grade' => $d['grade'], 'sku' => (string) $d['sku'],
            'saldo' => (float) $d['saldo_no_momento'], 'contado' => (float) $d['qtd_contada'], 'diferenca' => (float) $d['diferenca'],
            'valor' => $verCusto ? (float) $d['valor_diferenca'] : null,
        ], $this->contagem->divergencias($businessId, $contagemId, true));
    }

    /** Contagem da empresa numa loja do usuário; fora disso, 404. */
    private function visivel(int $businessId, int $id): object
    {
        $c = $this->loja->buscar($businessId, $id);
        if ($c === null || ! in_array((int) $c->location_id, array_column($this->lojas($businessId), 'id'), true)) {
            abort(404);
        }

        return $c;
    }

    /** @return list<array{id:int, nome:string}> lojas ativas que o usuário pode usar */
    private function lojas(int $businessId): array
    {
        $permitidas = auth()->user()->permitted_locations($businessId);

        return DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)
            ->when($permitidas !== 'all', fn ($q) => $q->whereIn('id', array_map('intval', (array) $permitidas)))
            ->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->values()->all();
    }

    /** @return array{contar:bool, aprovar:bool} */
    private function permissoes(): array
    {
        return ['contar' => (bool) auth()->user()->can(self::CONTAR), 'aprovar' => (bool) auth()->user()->can(self::APROVAR)];
    }

    private function exigir(string ...$permissoes): void
    {
        if (! auth()->user()->canAny($permissoes)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /** Empresa da sessão, com a chave ligada (desligada: 404). */
    private function empresa(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        if (! $this->regras->ligada($businessId, 'contagem_de_estoque')) {
            abort(404);
        }
        $this->exigir(self::CONTAR, self::APROVAR);

        return $businessId;
    }
}

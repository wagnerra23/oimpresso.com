<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Brands;
use App\BusinessLocation;
use App\Category;
use App\Http\Controllers\Loja\CampoDeTexto;
use App\Services\Loja\DescontosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\CupomDaVenda;
use App\Utils\ProductUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Campanha "leve N, pague M" e cupom de desconto (UC-VLOJ-200 a 214): o cadastro (`/descontos/loja`) e a conta do carrinho
 * que a tela da venda pede (`POST /sells/descontos-da-loja`).
 *
 * Ver pede `discount.view`, gravar pede `discount.manage`, como em Descontos. Com as duas chaves desligadas, 404.
 * Campanha e cupom não se apagam, só desligam: as vendas que os usaram apontam para eles.
 * Tier 0: a empresa vem da sessão; loja, categoria, marca, peça e registro de outra empresa são recusados.
 */
class DescontosDaLojaController extends Controller
{
    use CampoDeTexto;

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** A conta do carrinho aberto. Não grava nada. */
    public function calcular(Request $request, DescontosDaLoja $descontos, ProductUtil $util): JsonResponse
    {
        abort_unless((bool) $request->user()?->canAny(['sell.create', 'direct_sell.access']), 403);
        $biz = $this->empresa($request);
        abort_if($descontos->props($biz) === null, 404);
        $input = $request->validate([
            'products' => ['present', 'array', 'max:300'],
            'products.*.variation_id' => ['nullable', 'integer'],
            'products.*.quantity' => ['required', 'numeric', 'min:0'],
            'products.*.unit_price' => ['required', 'numeric', 'min:0'],
            'products.*.line_discount_type' => ['nullable', 'in:fixed,percentage'],
            'products.*.line_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'location_id' => ['nullable', 'integer'], 'price_group' => ['nullable', 'integer'], 'contact_id' => ['nullable', 'integer'],
            'discount_type' => ['nullable', 'in:fixed,percentage'], 'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'cupom_codigo' => ['nullable', 'string', 'max:40'],
        ]);
        $r = $descontos->calcular($biz, $input, fn ($v) => (float) $util->num_uf($v ?? 0));
        // O número interno do cupom não sai: a tela só precisa do código que a pessoa digitou.
        $cupom = $r['cupom'] === null ? null : array_diff_key($r['cupom'], ['id' => 1]);

        return response()->json(['leve_pague' => $r['leve_pague'], 'cupom' => $cupom], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null && ($user->can('discount.view') || $user->can('discount.manage')), 403);
        $biz = $this->empresa($request);
        $levePague = $this->regras->ligada($biz, 'leve_pague');
        $cupom = $this->regras->ligada($biz, 'cupom');
        abort_unless($levePague || $cupom, 404);

        return Inertia::render('Discount/Loja', [
            'campanhas' => $levePague ? $this->campanhas($biz) : null,
            'cupons' => $cupom ? $this->cupons($biz) : null,
            'opcoes' => [
                'lojas' => BusinessLocation::where('business_id', $biz)->orderBy('name')->pluck('name', 'id'),
                'categorias' => Category::where('business_id', $biz)->where('category_type', 'product')->orderBy('name')->pluck('name', 'id'),
                'marcas' => Brands::where('business_id', $biz)->orderBy('name')->pluck('name', 'id'),
            ],
            'podeEditar' => $user->can('discount.manage'),
        ]);
    }

    /** Busca de peça para a campanha (a peça inteira, com todos os tamanhos). */
    public function pecas(Request $request): JsonResponse
    {
        $this->podeGravar($request, 'leve_pague');
        $termo = $this->texto($request, 'term');
        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        return response()->json(DB::table('products')->where('business_id', $this->empresa($request))->where('type', '!=', 'modifier')
            ->where(fn ($q) => $q->where('name', 'like', "%{$termo}%")->orWhere('sku', 'like', "%{$termo}%"))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'sku'])->map(fn ($p) => ['id' => (int) $p->id, 'nome' => "{$p->name} ({$p->sku})"]));
    }

    public function salvarCampanha(Request $request): JsonResponse
    {
        $this->podeGravar($request, 'leve_pague');
        $biz = $this->empresa($request);
        $this->semLista($request, ['tipo', 'inicio', 'fim', 'leva', 'paga']);
        $d = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('leve_pague_campanhas', 'id')->where('business_id', $biz)],
            'nome' => ['required', 'string', 'max:120'],
            'leva' => ['required', 'integer', 'min:2', 'max:50'],
            'paga' => ['required', 'integer', 'min:1', 'lt:leva'],
            'location_id' => ['nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $biz)],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date', 'after:inicio'],
            'tipo' => ['required', 'in:categoria,marca,peca'],
            'alvos' => ['required', 'array', 'min:1', 'max:200'],
            'alvos.*' => ['integer', 'distinct', Rule::exists(['categoria' => 'categories', 'marca' => 'brands', 'peca' => 'products'][$request->input('tipo')] ?? 'products', 'id')->where('business_id', $biz)],
        ], [
            'paga.lt' => 'O "pague" tem de ser menor que o "leve".',
            'fim.after' => 'O fim tem de ser depois do começo.',
            'alvos.required' => 'Escolha pelo menos uma categoria, marca ou peça.',
        ]);
        $id = DB::transaction(function () use ($d, $biz, $request) {
            $linha = ['nome' => trim($d['nome']), 'leva' => $d['leva'], 'paga' => $d['paga'], 'location_id' => $d['location_id'] ?? null,
                'inicio' => Carbon::parse($d['inicio']), 'fim' => Carbon::parse($d['fim']), 'updated_at' => now()];
            $id = (int) ($d['id'] ?? 0);
            if ($id > 0) {
                DB::table('leve_pague_campanhas')->where('business_id', $biz)->where('id', $id)->update($linha);
                DB::table('leve_pague_alvos')->where('campanha_id', $id)->delete();
            } else {
                $id = (int) DB::table('leve_pague_campanhas')->insertGetId($linha + ['business_id' => $biz, 'ativa' => 1, 'created_by' => $request->user()?->id, 'created_at' => now()]);
            }
            DB::table('leve_pague_alvos')->insert(array_map(fn ($a) => ['campanha_id' => $id, 'tipo' => $d['tipo'], 'alvo_id' => $a], $d['alvos']));

            return $id;
        });

        return response()->json(['id' => $id]);
    }

    public function salvarCupom(Request $request): JsonResponse
    {
        $this->podeGravar($request, 'cupom');
        $biz = $this->empresa($request);
        $this->semLista($request, ['id', 'codigo', 'tipo', 'valido_de', 'valido_ate']);
        $request->merge(['codigo' => CupomDaVenda::normalizar((string) $request->input('codigo'))]);
        $d = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('sell_coupons', 'id')->where('business_id', $biz)],
            'codigo' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('sell_coupons', 'codigo')->where('business_id', $biz)->ignore($request->integer('id') ?: null)],
            'tipo' => ['required', 'in:percentual,valor'],
            'valor' => ['required', 'numeric', 'gt:0', $request->input('tipo') === 'percentual' ? 'max:100' : 'max:999999'],
            'valor_minimo' => ['nullable', 'numeric', 'min:0'],
            'valido_de' => ['nullable', 'date'],
            'valido_ate' => ['nullable', 'date', 'after:valido_de'],
            'limite_usos' => ['nullable', 'integer', 'min:1'],
            'acumula_promocao' => ['required', 'boolean'],
        ], [
            'codigo.unique' => 'Já existe um cupom com este código.',
            'codigo.regex' => 'Use só letras sem acento, números, traço e sublinhado.',
            'valido_ate.after' => 'O fim tem de ser depois do começo.',
        ]);
        $linha = ['codigo' => $d['codigo'], 'tipo' => $d['tipo'], 'valor' => $d['valor'], 'valor_minimo' => $d['valor_minimo'] ?? null,
            'valido_de' => isset($d['valido_de']) ? Carbon::parse($d['valido_de']) : null,
            'valido_ate' => isset($d['valido_ate']) ? Carbon::parse($d['valido_ate']) : null,
            'limite_usos' => $d['limite_usos'] ?? null, 'acumula_promocao' => (bool) $d['acumula_promocao'], 'updated_at' => now()];
        $id = (int) ($d['id'] ?? 0);
        if ($id > 0) {
            DB::table('sell_coupons')->where('business_id', $biz)->where('id', $id)->update($linha);
        } else {
            $id = (int) DB::table('sell_coupons')->insertGetId($linha + ['business_id' => $biz, 'ativo' => 1, 'usos' => 0, 'created_by' => $request->user()?->id, 'created_at' => now()]);
        }

        return response()->json(['id' => $id]);
    }

    /** Liga ou desliga uma campanha ou um cupom. */
    public function alternar(Request $request, string $qual, int $id): JsonResponse
    {
        $this->podeGravar($request, $qual === 'cupom' ? 'cupom' : 'leve_pague');
        [$tabela, $coluna] = $qual === 'cupom' ? ['sell_coupons', 'ativo'] : ['leve_pague_campanhas', 'ativa'];
        $linha = DB::table($tabela)->where('business_id', $this->empresa($request))->where('id', $id);
        abort_unless($linha->exists(), 404);
        $ligar = $request->boolean('ligar');
        $linha->update([$coluna => $ligar, 'updated_at' => now()]);

        return response()->json(['ativo' => $ligar]);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeGravar(Request $request, string $chave): void
    {
        abort_unless((bool) $request->user()?->can('discount.manage'), 403);
        abort_unless($this->regras->ligada($this->empresa($request), $chave), 404);
    }

    /** @return list<array<string, mixed>> */
    private function campanhas(int $biz): array
    {
        $linhas = DB::table('leve_pague_campanhas as c')->leftJoin('business_locations as l', 'l.id', '=', 'c.location_id')
            ->where('c.business_id', $biz)->orderByDesc('c.ativa')->orderByDesc('c.id')->limit(200)->get(['c.*', 'l.name as loja']);
        $alvos = DB::table('leve_pague_alvos as a')->whereIn('a.campanha_id', $linhas->pluck('id'))
            ->leftJoin('categories as c', fn ($j) => $j->on('c.id', '=', 'a.alvo_id')->where('a.tipo', '=', 'categoria'))
            ->leftJoin('brands as b', fn ($j) => $j->on('b.id', '=', 'a.alvo_id')->where('a.tipo', '=', 'marca'))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'a.alvo_id')->where('a.tipo', '=', 'peca'))
            ->get(['a.campanha_id', 'a.tipo', 'a.alvo_id', DB::raw('COALESCE(c.name, b.name, p.name) as nome')])->groupBy('campanha_id');
        $usos = DB::table('leve_pague_vendas as u')->join('transactions as t', 't.id', '=', 'u.transaction_id')->where('u.business_id', $biz)
            ->where('t.status', 'final')->groupBy('u.campanha_id')->selectRaw('u.campanha_id, COUNT(*) as vendas, SUM(u.desconto) as desconto')->get()->keyBy('campanha_id');

        return $linhas->map(fn (object $c) => [
            'id' => (int) $c->id, 'nome' => (string) $c->nome, 'leva' => (int) $c->leva, 'paga' => (int) $c->paga,
            'loja_id' => $c->location_id === null ? null : (int) $c->location_id, 'loja' => $c->loja,
            'inicio' => substr((string) $c->inicio, 0, 16), 'fim' => substr((string) $c->fim, 0, 16), 'ativa' => (bool) $c->ativa,
            'tipo' => (string) ($alvos->get($c->id)?->first()->tipo ?? 'categoria'),
            'alvos' => $alvos->get($c->id, collect())->map(fn ($a) => ['id' => (int) $a->alvo_id, 'nome' => (string) $a->nome])->values()->all(),
            'vendas' => (int) ($usos->get($c->id)->vendas ?? 0), 'desconto' => round((float) ($usos->get($c->id)->desconto ?? 0), 2),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function cupons(int $biz): array
    {
        $descontos = DB::table('sell_coupon_usos')->where('business_id', $biz)->whereNull('devolvido_em')
            ->groupBy('sell_coupon_id')->selectRaw('sell_coupon_id, SUM(desconto) as desconto')->pluck('desconto', 'sell_coupon_id');

        return DB::table('sell_coupons')->where('business_id', $biz)->orderByDesc('ativo')->orderByDesc('id')->limit(200)->get()->map(fn (object $c) => [
            'id' => (int) $c->id, 'codigo' => (string) $c->codigo, 'tipo' => (string) $c->tipo, 'valor' => round((float) $c->valor, 2),
            'valor_minimo' => $c->valor_minimo === null ? null : round((float) $c->valor_minimo, 2),
            'valido_de' => $c->valido_de === null ? null : substr((string) $c->valido_de, 0, 16),
            'valido_ate' => $c->valido_ate === null ? null : substr((string) $c->valido_ate, 0, 16),
            'limite_usos' => $c->limite_usos === null ? null : (int) $c->limite_usos, 'usos' => (int) $c->usos,
            'acumula_promocao' => (bool) $c->acumula_promocao, 'ativo' => (bool) $c->ativo, 'desconto' => round((float) ($descontos[$c->id] ?? 0), 2),
        ])->values()->all();
    }
}

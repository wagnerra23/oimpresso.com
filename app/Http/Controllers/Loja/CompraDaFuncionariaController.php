<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\CompraDaFuncionaria;
use App\Services\Loja\LojaDoUsuario;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Compra da funcionária (/loja/compra-da-funcionaria), UC-VLOJ-363 a 367. Quem vende registra; desconto e limite, só quem altera usuário. */
class CompraDaFuncionariaController extends Controller
{
    use TelaDaLoja;

    private const VENDE = ['sell.create', 'direct_sell.access'];

    public function __construct(private readonly CompraDaFuncionaria $compras) {}

    public function index(Request $request, LojaDoUsuario $lojas): Response
    {
        $biz = $this->empresaCom($request, 'compra_da_funcionaria', self::VENDE);
        $define = (bool) $request->user()?->can('user.update');

        return Inertia::render('Loja/CompraDaFuncionaria/Index', [
            'funcionarias' => $this->compras->lista($biz),
            'usuarios' => $define ? collect(User::forDropdown($biz, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])->values()->all() : [],
            'lojas' => $lojas->lojas($biz),
            'formas' => CompraDaFuncionaria::FORMAS,
            'podeDefinir' => $define,
        ]);
    }

    public function definir(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'compra_da_funcionaria', ['user.update']);
        $d = $request->validate(['user_id' => ['required', 'integer'], 'desconto_pct' => ['required', 'numeric', 'min:0', 'max:100'], 'limite' => ['required', 'numeric', 'min:0', 'max:999999'],
            'contact_id' => ['nullable', 'integer']]);

        return $this->responder(function () use ($biz, $d, $request) {
            $this->compras->definir($biz, (int) $d['user_id'], round((float) $d['desconto_pct'], 2), round((float) $d['limite'], 2), isset($d['contact_id']) ? (int) $d['contact_id'] : null, (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    /** Clientes já cadastrados, para ligar a funcionária ao cadastro que ela já tem. */
    public function clientes(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'compra_da_funcionaria', ['user.update']);
        $q = '%'.addcslashes(mb_substr($this->texto($request, 'q'), 0, 60), '%_\\').'%';

        return response()->json(['revendedores' => DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')
            ->where(fn ($w) => $w->where('name', 'like', $q)->orWhere('contact_id', 'like', $q))->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn (object $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])]);
    }

    /** Peças da loja com o preço dela. */
    public function pecas(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'compra_da_funcionaria', self::VENDE);
        $d = $request->validate(['user_id' => ['required', 'integer'], 'local' => ['required', 'integer', Rule::in($this->minhasLojas($biz))], 'q' => ['required', 'string', 'max:60']]);
        $loja = (int) $d['local'];
        $q = '%'.addcslashes(trim($d['q']), '%_\\').'%';

        return $this->responder(function () use ($biz, $d, $loja, $q) {
            $f = $this->compras->funcionaria($biz, (int) $d['user_id']);
            $achadas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', $loja))
                ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $loja))->where('p.business_id', $biz)->where('p.is_inactive', 0)
                ->whereIn('p.type', ['single', 'variable'])->whereNull('v.deleted_at')->where(fn ($w) => $w->where('p.name', 'like', $q)->orWhere('v.sub_sku', 'like', $q)->orWhere('v.ean', 'like', $q))
                ->orderBy('p.name')->orderBy('v.id')->limit(20)->get(['v.id', 'v.name as grade', 'v.sub_sku', 'p.name', 'p.enable_stock', 's.qty_available']);
            $precos = $this->compras->precos($biz, $loja, $f, $achadas->pluck('id')->map(fn ($i) => (int) $i)->all());

            return ['pecas' => $achadas->map(fn (object $v) => ['variation_id' => (int) $v->id, 'nome' => $v->name.($v->grade === 'DUMMY' ? '' : ' — '.$v->grade), 'sku' => (string) $v->sub_sku,
                'estoque' => (int) $v->enable_stock === 1 ? round((float) $v->qty_available, 4) : null, 'cheio' => $precos[(int) $v->id]['cheio'], 'preco' => $precos[(int) $v->id]['dela']])->all()];
        });
    }

    public function comprar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'compra_da_funcionaria', self::VENDE);
        $d = $request->validate(['user_id' => ['required', 'integer'], 'location_id' => ['required', 'integer', Rule::in($this->minhasLojas($biz))], 'forma' => ['required', Rule::in(array_keys(CompraDaFuncionaria::FORMAS))],
            'chave' => ['required', 'string', 'max:64'], 'itens' => ['required', 'array', 'min:1', 'max:50'], 'itens.*.variation_id' => ['required', 'integer'], 'itens.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999']],
            ['itens.required' => 'Inclua ao menos uma peça.']);

        return $this->responder(fn () => $this->compras->comprar($biz, (int) $d['user_id'], (int) $d['location_id'],
            array_values(array_map(fn (array $i) => ['variation_id' => (int) $i['variation_id'], 'quantidade' => (float) $i['quantidade']], $d['itens'])), $d['forma'], $d['chave'], (int) $request->user()?->id));
    }
}

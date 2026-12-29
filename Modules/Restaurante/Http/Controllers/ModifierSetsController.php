<?php

namespace Modules\Restaurante\Http\Controllers;

use App\Product;
use App\Services\FeatureFlagService;
use App\Utils\ProductUtil;
use App\Variation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ModifierSetsController extends Controller
{
    /**
     * Flag do caminho React (thread restaurante/playbook/02, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista:
     * default OFF, a Blade segue servindo. Ligar é toggle no GrowthBook (flag:set --biz=1), não deploy.
     *
     * @see memory/requisitos/Restaurante/RUNBOOK-modificadores.md
     */
    private const FLAG_V2 = 'useV2RestauranteModificadores';

    /**
     * All Utils instance.
     */
    protected $productUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil)
    {
        $this->productUtil = $productUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function index()
    {
        // Mesmo predicado do `ProductController::index()` e do link no sidebar
        // (`AdminSidebarMenu` L906) — modificador É linha de `products` (`type = 'modifier'`),
        // e a lista principal desse mesmo dado já exige isto. Só `product.view` seria
        // MAIS ESTREITO que os dois: `product.view` e `product.create` são checkboxes
        // independentes na tela de papéis, e quem tem só `product.create` recebe o link
        // no menu, cria modificador (`create()`/`store()` L91/L107) e o botão Adicionar —
        // ficaria sem enxergar a lista que acabou de alimentar. É a classe A do `kb.ai`
        // (US-GOV-059): esconder de quem TEM a permissão o que o endpoint libera.
        if (! auth()->user()->can('product.view') && ! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // `?classico=1` mantém a Blade alcançável com a flag ligada. Cadastrar, editar e excluir também existem na tela
        // React (gaveta, UC-MODIF-05..07), pelos mesmos store/update/destroy; ligar produtos segue nos modais da Blade.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->inertia())
            && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return Inertia::render('Restaurante/Modificadores/Index', [
                'conjuntos' => Inertia::defer(fn () => $this->conjuntosDoNegocio((int) $business_id)),
                'pode_gerenciar' => auth()->user()->can('product.update') || auth()->user()->can('product.delete')
                    || auth()->user()->can('product.create'),
                // As mesmas permissões dos botões da DataTable: cada ação tem a sua.
                'pode_criar' => auth()->user()->can('product.create'),
                'pode_editar' => auth()->user()->can('product.update'),
                'pode_excluir' => auth()->user()->can('product.delete'),
            ]);
        }

        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o partial reload
        // da prop adiada caía no JSON da DataTable (§5 2026-09-08, molde AccountController::index).
        if (request()->ajax() && ! request()->inertia()) {
            $modifer_set = Product::where('business_id', $business_id)
                            ->where('type', 'modifier')
                            ->with(['variations', 'modifier_products']);

            return \Datatables::of($modifer_set)
                ->addColumn(
                    'action',
                    '
                    @can("product.update")
                        <button type="button" data-href="{{action(\'Modules\Restaurante\Http\Controllers\ModifierSetsController@edit\', [$id])}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary edit_modifier_button" data-container=".modifier_modal"><i class="glyphicon glyphicon-edit"></i> @lang("messages.edit")</button>
                        &nbsp;
                        <button type="button" data-href="{{action(\'App\Http\Controllers\Restaurant\ProductModifierSetController@edit\', [$id])}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info edit_modifier_button" data-container=".modifier_modal"><i class="fa fa-cubes"></i> @lang("restaurant.manage_products")</button>
                    &nbsp;
                    @endcan

                    @can("product.delete")
                        <button data-href="{{action(\'Modules\Restaurante\Http\Controllers\ModifierSetsController@destroy\', [$id])}}" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_modifier_button"><i class="glyphicon glyphicon-trash"></i> @lang("messages.delete")</button>
                    @endcan
                    '
                )
                ->editColumn('modifier_products', function ($row) {
                    $products = [];
                    foreach ($row->modifier_products as $product) {
                        $products[] = $product->name;
                    }

                    return implode(',  ', $products);
                })
                ->editColumn('variations', function ($row) {
                    $modifiers = [];
                    foreach ($row->variations as $modifier) {
                        $modifiers[] = $modifier->name;
                    }

                    return implode(', ', $modifiers);
                })
                ->removeColumn('id')
                ->escapeColumns(['action'])
                ->make(true);
        }

        return view('restaurant.modifier_sets.index');
    }

    /**
     * Conjuntos de modificadores do negócio para a tela React: as mesmas colunas da DataTable (conjunto, nomes dos
     * modificadores, produtos ligados). Sem preço — a Blade não mostra, e exibir valor é decisão [W].
     *
     * O pivô `res_product_modifier_sets` não tem `business_id`: os produtos ligados são filtrados pelo negócio.
     *
     * @return list<array<string, mixed>>
     */
    private function conjuntosDoNegocio(int $business_id): array
    {
        $conjuntos = Product::where('business_id', $business_id)
            ->where('type', 'modifier')
            ->orderBy('name')
            ->get(['id', 'name']);
        $ids = $conjuntos->pluck('id')->all();

        // Consultas diretas no lugar do eager-load das relações `variations`/`modifier_products`: mesmo resultado, e
        // o Larastan não resolve essas relações do Product.
        $modificadores = DB::table('variations')
            ->whereIn('product_id', $ids)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['product_id', 'name'])
            ->groupBy('product_id');
        $produtos = DB::table('res_product_modifier_sets as pms')
            ->join('products as p', 'p.id', '=', 'pms.product_id')
            ->whereIn('pms.modifier_set_id', $ids)
            ->where('p.business_id', $business_id)
            ->orderBy('p.name')
            ->get(['pms.modifier_set_id', 'p.name'])
            ->groupBy('modifier_set_id');

        return $conjuntos
            ->map(fn (Product $c) => [
                'id' => $c->id,
                'nome' => $c->name,
                'modificadores' => collect($modificadores->get($c->id, []))->pluck('name')->values()->all(),
                'produtos' => collect($produtos->get($c->id, []))->pluck('name')->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        return view('restaurant.modifier_sets.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        // O preço segue como TEXTO até o ProductUtil, que o lê com Util::num_uf — o mesmo caminho da Blade.
        $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'modifier_name' => ['required', 'array', 'min:1'],
            'modifier_name.*' => ['required', 'string', 'max:191'],
            'modifier_price' => ['required', 'array', 'size:'.count((array) $request->input('modifier_name', []))],
            'modifier_price.*' => ['required', 'regex:/\d/'],
        ], $this->mensagens());
        $insumos = $this->insumosDoPedido($request, 'modifier_insumo');

        try {

            $input = $request->all();
            $business_id = $request->session()->get('user.business_id');
            $user_id = $request->session()->get('user.id');

            $modifer_set_data = [
                'name' => $input['name'],
                'type' => 'modifier',
                'sku' => ' ',
                'tax_type' => 'inclusive',
                'business_id' => $business_id,
                'created_by' => $user_id,
            ];

            DB::beginTransaction();
            $modifer_set = Product::create($modifer_set_data);

            $sku = $this->productUtil->generateProductSku($modifer_set->id);
            $modifer_set->sku = $sku;
            $modifer_set->save();

            $modifers = [];
            foreach ($input['modifier_name'] as $key => $value) {
                $modifers[] = [
                    'value' => $value,
                    'default_purchase_price' => $input['modifier_price'][$key],
                    'dpp_inc_tax' => $input['modifier_price'][$key],
                    'profit_percent' => 0,
                    'default_sell_price' => $input['modifier_price'][$key],
                    'sell_price_inc_tax' => $input['modifier_price'][$key],
                ];
            }

            $modifiers_data = [];
            $modifiers_data[] = [
                'name' => 'DUMMY',
                'variations' => $modifers,
            ];
            // with_out_variation is sku type of variation
            $this->productUtil->createVariableProductVariations($modifer_set->id, $modifiers_data, "with_out_variation",);
            $this->ligarInsumosNovos($modifer_set, array_keys($input['modifier_name']), $insumos);

            DB::commit();

            $output = ['success' => 1, 'msg' => __('lang_v1.added_success')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /**
     * Show the specified resource.
     *
     * @return Response
     */
    public function show()
    {
        return view('restaurant.modifier_sets.show');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Contracts\View\View|null
     */
    public function edit($id, Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        // A gaveta React pede o conjunto em JSON (com o preço de cada modificador, como o modal da Blade mostra).
        if ($request->wantsJson() && ! $request->inertia()) {
            $conjunto = Product::where('business_id', $request->session()->get('user.business_id'))
                ->where('type', 'modifier')
                ->findOrFail($id);

            // Consulta direta no lugar do eager-load de `variations` (o Larastan não resolve essa relação do Product).
            $modificadores = DB::table('variations')
                ->where('product_id', $conjunto->id)
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->get(['id', 'name', 'sell_price_inc_tax']);
            $insumos = $this->insumosLigados($conjunto);

            return response()->json([
                'id' => $conjunto->id,
                'nome' => $conjunto->name,
                // Texto do banco (ex.: "2.5000"): a gaveta mostra em pt-BR sem arredondar, e reenvia como texto.
                'modificadores' => $modificadores->map(fn ($v) => [
                    'id' => (int) $v->id, 'nome' => $v->name, 'preco' => (string) $v->sell_price_inc_tax,
                    'insumo' => $insumos[(int) $v->id] ?? null,
                ])->values()->all(),
            ]);
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            $modifer_set = Product::where('business_id', $business_id)
                            ->where('id', $id)
                            ->with(['variations'])
                            ->first();

            $insumos = $modifer_set ? $this->insumosLigados($modifer_set) : [];

            return view('restaurant.modifier_sets.edit')
                ->with(compact('modifer_set', 'insumos'));
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return null;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function update($id, Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'modifier_name_edit' => ['nullable', 'array'],
            'modifier_name_edit.*' => ['required', 'string', 'max:191'],
            'modifier_price_edit.*' => ['required', 'regex:/\d/'],
            'modifier_name' => ['nullable', 'array'],
            'modifier_name.*' => ['required', 'string', 'max:191'],
            'modifier_price.*' => ['required', 'regex:/\d/'],
        ], $this->mensagens());
        $insumos = $this->insumosDoPedido($request, 'modifier_insumo');
        $insumos_edit = $this->insumosDoPedido($request, 'modifier_insumo_edit', (int) $id);

        try {
            DB::beginTransaction();

            $input = $request->all();
            $business_id = $request->session()->get('user.business_id');
            $user_id = $request->session()->get('user.id');

            // firstOrFail: conjunto de outro negócio volta `success: 0` (a exceção cai no catch), não 500.
            $modifer_set = Product::where('business_id', $business_id)
                    ->where('id', $id)
                    ->where('type', 'modifier')
                    ->firstOrFail();
            $modifer_set->update(['name' => $input['name']]);

            //Get the dummy product variation
            $product_variation = $modifer_set->product_variations()->first();

            $modifiers_data[$product_variation->id]['name'] = $product_variation->name;

            $variations_edit = [];
            $variations = [];

            //Set existing variations
            if (! empty($input['modifier_name_edit'])) {
                $modifier_name_edit = $input['modifier_name_edit'];
                $modifier_price_edit = $input['modifier_price_edit'];

                foreach ($modifier_name_edit as $key => $name) {
                    if (isset($modifier_price_edit[$key])) {
                        $variations_edit[$key]['value'] = $name;
                        $variations_edit[$key]['default_purchase_price'] = $modifier_price_edit[$key];
                        $variations_edit[$key]['dpp_inc_tax'] = $modifier_price_edit[$key];
                        $variations_edit[$key]['default_sell_price'] = $modifier_price_edit[$key];
                        $variations_edit[$key]['sell_price_inc_tax'] = $modifier_price_edit[$key];
                        $variations_edit[$key]['profit_percent'] = 0;
                    }
                }
            }
            //Set new variations
            if (! empty($input['modifier_name'])) {
                foreach ($input['modifier_name'] as $key => $value) {
                    $variations[] = [
                        'value' => $value,
                        'default_purchase_price' => $input['modifier_price'][$key],
                        'dpp_inc_tax' => $input['modifier_price'][$key],
                        'profit_percent' => 0,
                        'default_sell_price' => $input['modifier_price'][$key],
                        'sell_price_inc_tax' => $input['modifier_price'][$key],
                    ];
                }
            }

            //Update variations
            $modifiers_data[$product_variation->id]['variations_edit'] = $variations_edit;
            $modifiers_data[$product_variation->id]['variations'] = $variations;
            // O 3º argumento ($sku_type) é obrigatório no ProductUtil; sem ele o update estourava ArgumentCountError (um
            // Error, que o catch abaixo não pega) e a edição de modificador respondia 500. Mesmo valor do store().
            $this->productUtil->updateVariableProductVariations($modifer_set->id, $modifiers_data, 'with_out_variation');
            // Só muda a opção cujo insumo veio no pedido; a que não veio fica como está (UC-MODIF-13).
            foreach ($insumos_edit as $variation_id => $composicao) {
                Variation::where('product_id', $modifer_set->id)->where('id', $variation_id)->first()?->update(['combo_variations' => $composicao]);
            }
            if (! empty($input['modifier_name'])) {
                $this->ligarInsumosNovos($modifer_set, array_keys($input['modifier_name']), $insumos);
            }

            DB::commit();

            $output = ['success' => 1, 'msg' => __('lang_v1.updated_success')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy($id, Request $request)
    {
        if (! auth()->user()->can('product.delete')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            DB::beginTransaction();
            $business_id = $request->session()->get('user.business_id');

            Product::where('business_id', $business_id)
                ->where('type', 'modifier')
                ->where('id', $id)
                ->delete();

            DB::commit();

            $output = ['success' => 1, 'msg' => __('lang_v1.deleted_success')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /**
     * Busca do insumo que o adicional baixa: produtos desta empresa que controlam estoque, uma linha por variação, com as
     * unidades em que a quantidade pode ser informada.
     */
    public function insumos(Request $request): \Illuminate\Http\JsonResponse
    {
        if (! auth()->user()->can('product.create') && ! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $termo = trim((string) $request->query('term', ''));
        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        $achados = $this->insumosPermitidos((int) $request->session()->get('user.business_id'))
            ->where(fn ($q) => $q->where('variations.sub_sku', 'like', "%{$termo}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$termo}%")->orWhere('sku', 'like', "%{$termo}%")))
            ->whereHas('product', fn ($q) => $q->where('products.is_inactive', 0))
            ->orderBy('variations.id')->limit(12)->get();

        return response()->json($achados->map(fn (Variation $v) => $this->insumoParaTela($v))->values());
    }

    /**
     * O que pode ser insumo: variação de produto desta empresa que controla estoque (adicional e kit não têm saldo). O
     * que já estava ligado (`$gravado`) continua aceito se o produto deixou de controlar estoque depois.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Variation>
     */
    private function insumosPermitidos(int $business_id, ?int $gravado = null)
    {
        return Variation::whereHas('product', fn ($q) => $q->where('business_id', $business_id)
            ->where(fn ($p) => $p->where('enable_stock', 1)->when($gravado !== null, fn ($g) => $g->orWhere('variations.id', $gravado)))->whereNotIn('type', ['modifier', 'combo']))->with('product');
    }

    /** @return array{variation_id: int, text: string, unidades: list<array{id: int, nome: string}>} */
    private function insumoParaTela(Variation $v): array
    {
        $produto = $v->product;
        $nome = $produto->type === 'variable' ? "{$produto->name} ({$v->name})" : $produto->name;
        $unidades = $produto->unit_id ? $this->productUtil->getSubUnits($produto->business_id, $produto->unit_id, true) : [];

        return [
            'variation_id' => (int) $v->id,
            'text' => "{$nome} - {$v->sub_sku}",
            'unidades' => collect($unidades)->map(fn ($u, $id) => ['id' => (int) $id, 'nome' => $u['name']])->values()->all(),
        ];
    }

    /**
     * Insumo ligado a cada opção do conjunto, pronto para a tela; a quantidade em pt-BR, sem arredondar.
     *
     * @return array<int, array<string, mixed>>
     */
    private function insumosLigados(Product $conjunto): array
    {
        $ligados = Variation::where('product_id', $conjunto->id)->get()
            ->mapWithKeys(fn (Variation $v) => [(int) $v->id => is_array($v->combo_variations) ? ($v->combo_variations[0] ?? null) : null])->filter();
        // Sem exigir "controla estoque": se o produto deixou de controlar, a tela mostra o insumo, e salvar sem mexer o mantém.
        $achados = Variation::whereHas('product', fn ($q) => $q->where('business_id', $conjunto->business_id))->with('product')
            ->whereIn('id', $ligados->pluck('variation_id')->all())->get()->keyBy('id');

        return $ligados->filter(fn (array $c) => $achados->has($c['variation_id']))
            ->map(fn (array $c) => $this->insumoParaTela($achados[$c['variation_id']]) + [
                'unit_id' => $c['unit_id'] === null ? null : (int) $c['unit_id'],
                'quantidade' => rtrim(rtrim(number_format((float) $c['quantity'], 4, ',', ''), '0'), ','),
            ])->all();
    }

    /**
     * Lê o insumo de cada opção do pedido, no formato da composição do kit (`variations.combo_variations`). A opção que não
     * veio não entra no resultado; a que veio sem insumo volta como null, que desliga. A tela antiga reenvia o insumo
     * de toda opção: o que voltou igual ao gravado fica como está, sem conferir de novo o cadastro do produto.
     *
     * @param  int|null  $conjunto  conjunto em edição, quando `$campo` é indexado pelo id da opção
     * @return array<int|string, list<array{variation_id: int, quantity: float, unit_id: int|null}>|null>
     */
    private function insumosDoPedido(Request $request, string $campo, ?int $conjunto = null): array
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $gravados = $conjunto === null ? collect() : Variation::where('product_id', $conjunto)
            ->whereIn('product_id', Product::where('business_id', $business_id)->where('type', 'modifier')->select('id'))
            ->get()->mapWithKeys(fn (Variation $v) => [(int) $v->id => is_array($v->combo_variations) ? ($v->combo_variations[0] ?? null) : null]);
        $lidos = [];
        foreach ((array) $request->input($campo, []) as $chave => $insumo) {
            $recusar = fn (string $msg) => throw ValidationException::withMessages(["{$campo}.{$chave}" => $msg]);
            if (! is_array($insumo) || empty($insumo['variation_id'])) {
                $lidos[$chave] = null;
                continue;
            }
            // Só vírgula decimal: "0.030" seria lido como milhar em outras telas, e aqui o erro iria para o estoque.
            $texto = trim((string) ($insumo['quantity'] ?? ''));
            $quantidade = preg_match('/^\d{1,8}(,\d{1,4})?$/', $texto) ? (float) str_replace(',', '.', $texto) : 0.0;

            $gravado = $gravados->get((int) $chave);
            $mesmo_insumo = is_array($gravado) && (int) $gravado['variation_id'] === (int) $insumo['variation_id'];
            if ($mesmo_insumo && (int) ($gravado['unit_id'] ?? 0) === (int) ($insumo['unit_id'] ?? 0) && round((float) $gravado['quantity'], 4) === round($quantidade, 4)) {
                $lidos[$chave] = [$gravado];
                continue;
            }
            $variacao = $this->insumosPermitidos($business_id, $mesmo_insumo ? (int) $gravado['variation_id'] : null)->where('id', $insumo['variation_id'])->first()
                ?? $recusar('Escolha um insumo da sua empresa que controle estoque.');

            $unidades = array_column($this->insumoParaTela($variacao)['unidades'], 'id');
            $unit_id = (int) ($insumo['unit_id'] ?? 0) ?: $variacao->product->unit_id;
            if ($unit_id !== null && ! in_array((int) $unit_id, $unidades, true)) {
                $recusar('Escolha uma unidade deste insumo.');
            }

            if (round($quantidade * (float) $this->productUtil->getMultiplierOf2Units($variacao->product->unit_id, $unit_id), 4) <= 0) {
                $recusar('Informe a quantidade do insumo com vírgula, ex.: 0,030.');
            }

            $lidos[$chave] = [['variation_id' => (int) $variacao->id, 'quantity' => $quantidade, 'unit_id' => $unit_id === null ? null : (int) $unit_id]];
        }

        return $lidos;
    }

    /**
     * Liga o insumo às opções recém-criadas: elas nascem na ordem do pedido, então são as últimas do conjunto.
     *
     * @param  list<int|string>  $chaves  chaves de `modifier_name`, na ordem do pedido
     * @param  array<int|string, mixed>  $insumos
     */
    private function ligarInsumosNovos(Product $conjunto, array $chaves, array $insumos): void
    {
        if (array_filter($insumos) === []) {
            return;
        }
        $novas = Variation::where('product_id', $conjunto->id)->orderByDesc('id')->limit(count($chaves))->get()->reverse()->values();
        foreach ($chaves as $i => $chave) {
            if (! empty($insumos[$chave])) {
                $novas[$i]->update(['combo_variations' => $insumos[$chave]]);
            }
        }
    }

    /** Mensagens de validação em português, iguais para a Blade e para a gaveta React. */
    private function mensagens(): array
    {
        return [
            'name.required' => 'Informe o nome do conjunto.',
            'modifier_name.required' => 'Inclua ao menos um modificador.',
            'modifier_name.min' => 'Inclua ao menos um modificador.',
            'modifier_name.*.required' => 'Informe o nome do modificador.',
            'modifier_name_edit.*.required' => 'Informe o nome do modificador.',
            'modifier_price.size' => 'Cada modificador precisa de um preço.',
            'modifier_price.*.required' => 'Informe o preço.',
            'modifier_price.*.regex' => 'Informe o preço em número, ex.: 2,50.',
            'modifier_price_edit.*.required' => 'Informe o preço.',
            'modifier_price_edit.*.regex' => 'Informe o preço em número, ex.: 2,50.',
        ];
    }
}

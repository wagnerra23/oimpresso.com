<?php

namespace App\Http\Controllers;

use App\Brands;
use App\Category;
use App\Product;
use App\SellingPriceGroup;
use App\Unit;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use App\Variation;
use App\VariationTemplate;
use App\Warranty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class UnitController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $commonUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(Util $commonUtil)
    {
        $this->commonUtil = $commonUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return mixed Inertia (tela Produto/Cadastros) · JSON do DataTables · view clássica
     */
    public function index()
    {
        // Playbook Produto · thread 02: `/units` abre a tela Produto/Cadastros (abas). O Inertia
        // manda `X-Requested-With` junto do `X-Inertia`, então `ajax()` sozinho mandaria a visita
        // pro DataTables (§5 2026-09-08). `?classico=1` mantém a Blade, que hospeda os modais.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'))) {
            return $this->cadastros();
        }

        if (! auth()->user()->can('unit.view') && ! auth()->user()->can('unit.create')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $unit = Unit::where('business_id', $business_id)
                        ->with(['base_unit'])
                        ->select(['actual_name', 'short_name', 'allow_decimal', 'id',
                            'base_unit_id', 'base_unit_multiplier', ]);

            return Datatables::of($unit)
                ->addColumn(
                    'action',
                    '@can("unit.update")
                    <button data-href="{{action(\'App\Http\Controllers\UnitController@edit\', [$id])}}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary edit_unit_button"><i class="glyphicon glyphicon-edit"></i> @lang("messages.edit")</button>
                        &nbsp;
                    @endcan
                    @can("unit.delete")
                        <button data-href="{{action(\'App\Http\Controllers\UnitController@destroy\', [$id])}}" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_unit_button"><i class="glyphicon glyphicon-trash"></i> @lang("messages.delete")</button>
                    @endcan'
                )
                ->editColumn('allow_decimal', function ($row) {
                    if ($row->allow_decimal) {
                        return __('messages.yes');
                    } else {
                        return __('messages.no');
                    }
                })
                ->editColumn('actual_name', function ($row) {
                    if (! empty($row->base_unit_id)) {
                        return  $row->actual_name.' ('.(float) $row->base_unit_multiplier.$row->base_unit->short_name.')';
                    }

                    return  $row->actual_name;
                })
                ->removeColumn('id')
                ->rawColumns(['action'])
                ->make(true);
        }

        return view('unit.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('unit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $quick_add = false;
        if (! empty(request()->input('quick_add'))) {
            $quick_add = true;
        }

        $units = Unit::forDropdown($business_id);

        return view('unit.create')
                ->with(compact('quick_add', 'units'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('unit.create')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->only(['actual_name', 'short_name', 'allow_decimal']);
            $input['business_id'] = $request->session()->get('user.business_id');
            $input['created_by'] = $request->session()->get('user.id');

            if ($request->has('define_base_unit')) {
                if (! empty($request->input('base_unit_id')) && ! empty($request->input('base_unit_multiplier'))) {
                    if (! $this->baseDoNegocio($request->input('base_unit_id'), (int) $input['business_id'])) {
                        throw new \DomainException('A unidade base escolhida não existe neste negócio. Nada foi gravado.');
                    }
                    $base_unit_multiplier = $this->commonUtil->num_uf($request->input('base_unit_multiplier'));
                    if ($base_unit_multiplier != 0) {
                        $input['base_unit_id'] = $request->input('base_unit_id');
                        $input['base_unit_multiplier'] = $base_unit_multiplier;
                    }
                }
            }

            $unit = Unit::create($input);
            $output = ['success' => true,
                'data' => $unit,
                'msg' => __('unit.added_success'),
            ];
        } catch (\DomainException $e) {
            $output = ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('unit.update')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $unit = Unit::where('business_id', $business_id)->find($id);

            $units = Unit::forDropdown($business_id);

            return view('unit.edit')
                ->with(compact('unit', 'units'));
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('unit.update')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $input = $request->only(['actual_name', 'short_name', 'allow_decimal']);
                $business_id = $request->session()->get('user.business_id');

                $unit = Unit::where('business_id', $business_id)->findOrFail($id);
                $unit->actual_name = $input['actual_name'];
                $unit->short_name = $input['short_name'];
                $unit->allow_decimal = $input['allow_decimal'];
                // Unidade base (mexe em conversao de ESTOQUE — decisao [W] 2026-10-01 item 11).
                // Antes: AUSENCIA do campo `define_base_unit` zerava a base. Um form que nao
                // mandasse o checkbox (modal novo, API, POST parcial) apagava a conversao em
                // silencio. Agora so desmarcar EXPLICITO (`define_base_unit=0`, o hidden do
                // Blade) remove a base; ausencia preserva o que esta gravado.
                if ($request->boolean('define_base_unit')) {
                    if (! empty($request->input('base_unit_id')) && ! empty($request->input('base_unit_multiplier'))) {
                        // Tier 0: a base vem do form; só vale unidade do MEU negócio e nunca a própria unidade.
                        if (! $this->baseDoNegocio($request->input('base_unit_id'), (int) $business_id, (int) $unit->id)) {
                            throw new \DomainException('A unidade base escolhida não existe neste negócio. Nada foi gravado.');
                        }
                        $base_unit_multiplier = $this->commonUtil->num_uf($request->input('base_unit_multiplier'));
                        if ($base_unit_multiplier != 0) {
                            $unit->base_unit_id = $request->input('base_unit_id');
                            $unit->base_unit_multiplier = $base_unit_multiplier;
                        }
                    }
                } elseif ($request->has('define_base_unit')) {
                    $unit->base_unit_id = null;
                    $unit->base_unit_multiplier = null;
                }

                $unit->save();

                $output = ['success' => true,
                    'msg' => __('unit.updated_success'),
                ];
            } catch (\DomainException $e) {
                $output = ['success' => false, 'msg' => $e->getMessage()];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('unit.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->user()->business_id;

                $unit = Unit::where('business_id', $business_id)->findOrFail($id);

                //check if any product associated with the unit
                $exists = Product::where('unit_id', $unit->id)
                                ->exists();
                $composicao = $exists ? null : $this->composicaoQueUsa((int) $business_id, (int) $unit->id);
                if ($composicao !== null) {
                    $output = ['success' => false,
                        'msg' => "A unidade é usada na composição de {$composicao}. Troque a unidade lá antes de excluir.",
                    ];
                } elseif (! $exists) {
                    $unit->delete();
                    $output = ['success' => true,
                        'msg' => __('unit.deleted_success'),
                    ];
                } else {
                    $output = ['success' => false,
                        'msg' => __('lang_v1.unit_cannot_be_deleted'),
                    ];
                }
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => '__("messages.something_went_wrong")',
                ];
            }

            return $output;
        }
    }

    /**
     * Adicional ou kit da empresa cuja composição usa a unidade, ou null. Sem a unidade, a conversão vira 1 e a venda
     * baixaria 30 kg no lugar de 30 g (UC-MODIF-14).
     */
    private function composicaoQueUsa(int $business_id, int $unit_id): ?string
    {
        $produtos = Product::where('business_id', $business_id)->whereIn('type', ['modifier', 'combo'])->pluck('name', 'id');
        $variacoes = Variation::whereIn('product_id', $produtos->keys()->all())->whereNotNull('combo_variations')->get(['id', 'product_id', 'combo_variations']);
        foreach ($variacoes as $variacao) {
            if (in_array($unit_id, array_map('intval', array_column((array) $variacao->combo_variations, 'unit_id')), true)) {
                return (string) $produtos->get($variacao->product_id);
            }
        }

        return null;
    }

    /**
     * Tela Produto/Cadastros (playbook Produto · thread 02 — abas Unidades e Marcas). Cada aba
     * só recebe linhas se o usuário pode ver aquele cadastro (a mesma regra do index legado:
     * `view` ou `create`). `em_uso` conta os produtos, como a exclusão, então a tela avisa a
     * recusa antes de tentar. A unidade usada só em composição é recusada ao excluir, com o motivo.
     *
     * @return \Inertia\Response
     */
    private function cadastros()
    {
        return Inertia::render('Produto/Cadastros/Index', $this->propsCadastros('unidades'));
    }

    /**
     * Props da tela Produto/Cadastros. `/units`, `/variation-templates`, `/selling-price-group` e
     * `/warranties` abrem a mesma tela (thread 03); `$abaPadrao` é a aba de quem chamou, `?aba=` vence.
     *
     * @return array<string, mixed>
     */
    /** Unidade base aceita no múltiplo: existe, é do negócio da sessão e não é a própria unidade. */
    private function baseDoNegocio($baseId, int $business_id, int $propria = 0): bool
    {
        return (int) $baseId !== $propria
            && Unit::where('business_id', $business_id)->where('id', (int) $baseId)->exists();
    }

    public function propsCadastros(string $abaPadrao): array
    {
        $user = auth()->user();
        $business_id = (int) request()->session()->get('user.business_id');
        $pode = fn (string $base) => [
            'view' => $user->can("{$base}.view") || $user->can("{$base}.create"),
            'create' => $user->can("{$base}.create"),
            'update' => $user->can("{$base}.update"),
            'delete' => $user->can("{$base}.delete"),
        ];
        // Categorias: só a taxonomia de produto (`category_type = product`), pela `category.*`.
        $can = ['unidades' => $pode('unit'), 'categorias' => $pode('category'), 'marcas' => $pode('brand'),
            'variacoes' => $pode('variation'),
            // Grupos de preço seguem as permissões que o SellingPriceGroupController já cobra.
            'grupos' => ['view' => $user->can('product.create'), 'create' => $user->can('product.create'),
                'update' => $user->can('product.update'), 'delete' => $user->can('product.create')],
            // Excluir garantia existe desde 2026-11-30 (Grupo 5), com recusa quando está em uso.
            'garantias' => $pode('warranty'),
        ];

        $visiveis = array_keys(array_filter($can, fn ($p) => $p['view']));
        if (! $visiveis) {
            abort(403, 'Unauthorized action.');
        }
        $aba = in_array(request()->input('aba'), $visiveis, true) ? request()->input('aba')
            : (in_array($abaPadrao, $visiveis, true) ? $abaPadrao : $visiveis[0]);

        $emUso = fn (string $coluna, string $tabela) => DB::table('products')
            ->selectRaw('count(*)')
            ->whereColumn("products.{$coluna}", "{$tabela}.id")
            ->where('products.business_id', $business_id);

        return [
            'aba' => $aba,
            'can' => $can,
            // O BrandController só grava `use_for_repair` com o módulo Repair instalado: sem ele o drawer não oferece.
            'oficina' => app(ModuleUtil::class)->isModuleInstalled('Repair'),
            'unidades' => $can['unidades']['view'] ? Inertia::defer(fn () => Unit::where('units.business_id', $business_id)
                ->leftJoin('units as base', function ($j) use ($business_id) {
                    $j->on('base.id', '=', 'units.base_unit_id')->where('base.business_id', $business_id);
                })
                ->select('units.id', 'units.actual_name', 'units.short_name', 'units.allow_decimal', 'units.base_unit_multiplier', 'base.id as base_id', 'base.short_name as base_simbolo')
                ->selectSub($emUso('unit_id', 'units'), 'em_uso')
                ->orderBy('units.actual_name')
                ->get()
                ->map(fn ($u) => [
                    'id' => (int) $u->getAttribute('id'),
                    'nome' => (string) $u->getAttribute('actual_name'),
                    'simbolo' => (string) $u->getAttribute('short_name'),
                    'decimal' => (bool) $u->getAttribute('allow_decimal'),
                    'base' => $u->getAttribute('base_simbolo')
                        ? '1 '.$u->getAttribute('short_name').' = '.(float) $u->getAttribute('base_unit_multiplier').' '.$u->getAttribute('base_simbolo')
                        : null,
                    'em_uso' => (int) $u->getAttribute('em_uso'),
                    // Pro drawer de edição: base só se for do negócio (o join já filtra) e o múltiplo no
                    // formato que o num_uf lê de volta, igual ao modal clássico (`1000`, `0,5`).
                    'base_id' => $u->getAttribute('base_id') ? (int) $u->getAttribute('base_id') : null,
                    'multiplicador' => $u->getAttribute('base_id')
                        ? rtrim(rtrim(number_format((float) $u->getAttribute('base_unit_multiplier'), 4, ',', ''), '0'), ',')
                        : '',
                ])->values()->all()) : null,
            'categorias' => $can['categorias']['view'] ? Inertia::defer(fn () => $this->categoriasDeProduto($business_id)) : null,
            'marcas' => $can['marcas']['view'] ? Inertia::defer(fn () => Brands::where('brands.business_id', $business_id)
                ->select('brands.id', 'brands.name', 'brands.description', 'brands.use_for_repair')
                ->selectSub($emUso('brand_id', 'brands'), 'em_uso')
                ->orderBy('brands.name')
                ->get()
                ->map(fn ($b) => [
                    'id' => (int) $b->getAttribute('id'),
                    'nome' => (string) $b->getAttribute('name'),
                    'descricao' => (string) $b->getAttribute('description'),
                    'oficina' => (bool) $b->getAttribute('use_for_repair'),
                    'em_uso' => (int) $b->getAttribute('em_uso'),
                ])->values()->all()) : null,
            // Uso da variação = produtos do MEU negócio com variação daquele modelo (é o que a exclusão recusa).
            'variacoes' => $can['variacoes']['view'] ? Inertia::defer(fn () => VariationTemplate::where('variation_templates.business_id', $business_id)
                ->with('values:id,variation_template_id,name')
                ->select('variation_templates.id', 'variation_templates.name')
                ->selectSub(VariationTemplate::produtosQueUsam($business_id), 'em_uso')
                ->orderBy('variation_templates.name')
                ->get()
                ->map(fn ($v) => [
                    'id' => (int) $v->getAttribute('id'),
                    'nome' => (string) $v->getAttribute('name'),
                    'valores' => $v->values->pluck('name')->map(fn ($n) => (string) $n)->values()->all(),
                    // Pro drawer de edição: valor existente se edita pelo id (`edit_variation_values[id]`).
                    'valor_ids' => $v->values->pluck('id')->map(fn ($i) => (int) $i)->values()->all(),
                    'em_uso' => (int) $v->getAttribute('em_uso'),
                ])->values()->all()) : null,
            'grupos' => $can['grupos']['view'] ? Inertia::defer(fn () => SellingPriceGroup::where('business_id', $business_id)
                ->orderBy('name')
                ->get(['id', 'name', 'description', 'is_active'])
                ->map(fn ($g) => [
                    'id' => (int) $g->getAttribute('id'),
                    'nome' => (string) $g->getAttribute('name'),
                    'descricao' => (string) $g->getAttribute('description'),
                    'ativo' => (bool) $g->getAttribute('is_active'),
                ])->values()->all()) : null,
            'garantias' => $can['garantias']['view'] ? Inertia::defer(fn () => Warranty::where('business_id', $business_id)
                ->orderBy('name')
                ->get(['id', 'name', 'description', 'duration', 'duration_type'])
                ->map(fn ($w) => [
                    'id' => (int) $w->getAttribute('id'),
                    'nome' => (string) $w->getAttribute('name'),
                    'descricao' => (string) $w->getAttribute('description'),
                    'duracao_n' => (string) $w->getAttribute('duration'),
                    'duracao_tipo' => (string) $w->getAttribute('duration_type'),
                    'duracao' => $w->getAttribute('duration')
                        ? $w->getAttribute('duration').' '.(['days' => 'dias', 'months' => 'meses', 'years' => 'anos'][$w->getAttribute('duration_type')] ?? $w->getAttribute('duration_type'))
                        : null,
                ])->values()->all()) : null,
        ];
    }

    /**
     * Aba Categorias: pais em ordem de nome, cada um seguido das subcategorias (charter R7).
     * `em_uso` conta produto pela categoria OU pela subcategoria; `filhas`, as subcategorias vivas.
     * As duas contagens são as que o `TaxonomyController@destroy` usa para recusar a exclusão.
     *
     * @return array<int, array<string, mixed>>
     */
    private function categoriasDeProduto(int $business_id): array
    {
        $linhas = Category::where('categories.business_id', $business_id)
            ->where('categories.category_type', 'product')
            ->select('categories.id', 'categories.name', 'categories.short_code', 'categories.description', 'categories.parent_id')
            ->selectSub(DB::table('products')->selectRaw('count(*)')
                ->where('products.business_id', $business_id)
                ->where(fn ($q) => $q->whereColumn('products.category_id', 'categories.id')
                    ->orWhereColumn('products.sub_category_id', 'categories.id')), 'em_uso')
            ->selectSub(DB::table('categories as filha')->selectRaw('count(*)')
                ->whereColumn('filha.parent_id', 'categories.id')
                ->where('filha.business_id', $business_id)
                ->whereNull('filha.deleted_at'), 'filhas')
            ->orderBy('categories.name')
            ->get()
            ->map(fn ($c) => [
                'id' => (int) $c->getAttribute('id'),
                'nome' => (string) $c->getAttribute('name'),
                'codigo' => (string) $c->getAttribute('short_code'),
                'descricao' => (string) $c->getAttribute('description'),
                'pai_id' => (int) $c->getAttribute('parent_id') ?: null,
                'em_uso' => (int) $c->getAttribute('em_uso'),
                'filhas' => (int) $c->getAttribute('filhas'),
            ])->values();

        $nomes = $linhas->pluck('nome', 'id');
        $ordem = [];
        foreach ($linhas->whereNull('pai_id') as $pai) {
            $ordem[] = $pai + ['pai' => null];
            foreach ($linhas->where('pai_id', $pai['id']) as $filha) {
                $ordem[] = $filha + ['pai' => $pai['nome']];
            }
        }
        // Subcategoria cujo pai já foi excluído (o legado apagava só o pai): fica no fim, sem nome de pai.
        foreach ($linhas->whereNotNull('pai_id') as $orfa) {
            if (! $nomes->has($orfa['pai_id'])) {
                $ordem[] = $orfa + ['pai' => null];
            }
        }

        return $ordem;
    }
}

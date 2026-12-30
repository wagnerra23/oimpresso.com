<?php

namespace App\Http\Controllers;

use App\Brands;
use App\Business;
use App\BusinessLocation;
use App\Category;
use App\Domain\Produto\CodigoDeBarras;
use App\Exports\ProductsExport;
use App\Media;
use App\Product;
use App\ProductVariation;
use App\SellingPriceGroup;
use App\TaxRate;
use App\Unit;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Variation;
use App\VariationGroupPrice;
use App\VariationTemplate;
use App\Warranty;
use Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\Facades\DataTables;
use App\Events\ProductsCreatedOrModified;
use App\Services\Estoque\ProdutoSemCusto;
use App\Services\FeatureFlagService;
use App\Support\MesmaVersao;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Chave por empresa (GrowthBook, default OFF): com ela ligada, /products/create abre o cadastro
     * React em toda entrada, inclusive o "Novo produto" da /products. [F] 2026-10-16.
     */
    public const FLAG_CADASTRO_REACT = 'useV2ProdutoCadastro';

    /**
     * Novo e Editar abrem a tela React? Visita Inertia: sempre (ela não aceita HTML de volta). GET de
     * página inteira: só com a chave da empresa ligada e sem `?classico=1`. A empresa vem da sessão.
     *
     * UC-VLOJ-710: a grade pronta e a coleção só existem na tela React. A loja que ligou uma delas abre essa tela também.
     */
    private function abreCadastroReact(int $business_id): bool
    {
        // UC-EST-92: a tela antiga regrava o custo de todas as variações; quem não o vê fica sempre na nova.
        if (request()->header('X-Inertia') || app(ProdutoSemCusto::class)->esconde($business_id)) {
            return true;
        }
        $regras = app(\App\Services\Loja\RegrasDaLoja::class);

        return ! request()->boolean('classico')
            && (app(FeatureFlagService::class)->isOn(self::FLAG_CADASTRO_REACT, ['business_id' => $business_id])
                || $regras->ligada($business_id, 'grade_cruzada') || $regras->ligada($business_id, 'colecao'));
    }

    /** O estoque inicial pede o custo da mercadoria: some para quem não o vê (UC-EST-91). */
    private function podeEstoqueInicial(int $business_id): bool
    {
        return (bool) auth()->user()?->can('product.opening_stock') && ! app(ProdutoSemCusto::class)->esconde($business_id);
    }

    /** Peso líquido (kg) e dimensões da embalagem (cm) — UC-PCAD-16 e UC-PEDIT-13, CU-PROD-17. */
    private const PESO_E_DIMENSOES = ['peso_liquido', 'largura_cm', 'altura_cm', 'comprimento_cm'];

    /** Os cadastros a que o produto se liga: campo do envio => [tabela, mensagem quando é de outra empresa]. */
    private const VINCULOS_DA_EMPRESA = [
        'category_id' => ['categories', 'A categoria escolhida não é desta empresa.'],
        'sub_category_id' => ['categories', 'A subcategoria escolhida não é desta empresa.'],
        'brand_id' => ['brands', 'A marca escolhida não é desta empresa.'],
        'unit_id' => ['units', 'A unidade escolhida não é desta empresa.'],
        'secondary_unit_id' => ['units', 'A segunda unidade escolhida não é desta empresa.'],
        'warranty_id' => ['warranties', 'A garantia escolhida não é desta empresa.'],
        'tax' => ['tax_rates', 'O imposto escolhido não é desta empresa.'],
    ];

    private const MSG_LOCAL_DE_OUTRA_EMPRESA = 'Um dos locais escolhidos não é desta empresa.';

    /** Política de preço do produto (CU-PROD-21), nos nomes de Fluxos e da Fabricação. */
    protected const POLITICAS_DE_PRECO = ['fixo', 'acompanha', 'margem'];

    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $moduleUtil;

    private $barcode_types;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil, ModuleUtil $moduleUtil)
    {
        $this->productUtil = $productUtil;
        $this->moduleUtil = $moduleUtil;

        //barcode types
        $this->barcode_types = $this->productUtil->barcode_types();
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('product.view') && ! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $selling_price_group_count = SellingPriceGroup::countSellingPriceGroups($business_id);
        $is_woocommerce = $this->lojaVirtualLigada((int) $business_id);

        // O menu abre a Page React; `?classico=1` mantém o Blade (molde `UnitController@index`).
        // Histórico: em 2026-10-07 o cutover pelo menu · thread 01 (#9094, D1 [W]) ligou a Page de
        // cards; em 2026-10-09 voltou ao Blade (#9117) porque ela cortava em 200 produtos, buscava só
        // no que carregou e não seguia o protótipo. Em 2026-10-10 a lista foi refeita no desenho do
        // protótipo (`produto-blade.jsx`, vista `lista`) sobre a MESMA consulta e busca da lista
        // Blade, paginada no servidor (#9119/#9124), e o menu volta a abri-la ([F], autorizado [W]).
        // A decisão vem ANTES do ramo `ajax()`: o Inertia manda `X-Requested-With` junto do
        // `X-Inertia`, e com o `ajax()` primeiro a visita Inertia recebia o JSON do DataTable
        // (§5 2026-09-08).
        $telaReact = ! request()->boolean('classico') && (! request()->ajax() || request()->header('X-Inertia'));

        if (! $telaReact && request()->ajax()) {
            $products = $this->consultaListaProdutos($business_id, [
                'location_id' => request()->get('location_id', null),
                'type' => request()->get('type', null),
                'category_id' => request()->get('category_id', null),
                'brand_id' => request()->get('brand_id', null),
                'unit_id' => request()->get('unit_id', null),
                'tax_id' => request()->get('tax_id', null),
                'active_state' => request()->get('active_state', null),
                'not_for_selling' => request()->get('not_for_selling', null) == 'true',
                'woocommerce_enabled' => request()->get('woocommerce_enabled', 0) == 1,
                'repair_model_id' => request()->get('repair_model_id'),
            ], $is_woocommerce);

            return Datatables::of($products)
                ->addColumn(
                    'product_locations',
                    function ($row) {
                        return $row->product_locations->implode('name', ', ');
                    }
                )
                ->editColumn('category', '{{$category}} @if(!empty($sub_category))<br/> -- {{$sub_category}}@endif')
                ->addColumn(
                    'action',
                    function ($row) use ($selling_price_group_count) {
                        $html =
                        '<div class="btn-group"><button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info tw-w-max dropdown-toggle" data-toggle="dropdown" aria-expanded="false">'.__('messages.actions').'<span class="caret"></span><span class="sr-only">Toggle Dropdown</span></button><ul class="dropdown-menu dropdown-menu-left" role="menu"><li><a href="'.action([\App\Http\Controllers\LabelsController::class, 'show']).'?product_id='.$row->id.'" data-toggle="tooltip" title="'.__('lang_v1.label_help').'"><i class="fa fa-barcode"></i> '.__('barcode.labels').'</a></li>';

                        if (auth()->user()->can('product.view')) {
                            $html .=
                            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'view'], [$row->id]).'" class="view-product"><i class="fa fa-eye"></i> '.__('messages.view').'</a></li>';
                        }

                        if (auth()->user()->can('product.update')) {
                            $html .=
                            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'edit'], [$row->id]).'"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</a></li>';
                        }

                        if (auth()->user()->can('product.delete')) {
                            $html .=
                            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'destroy'], [$row->id]).'" class="delete-product"><i class="fa fa-trash"></i> '.__('messages.delete').'</a></li>';
                        }

                        if ($row->is_inactive == 1) {
                            $html .=
                            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'activate'], [$row->id]).'" class="activate-product"><i class="fas fa-check-circle"></i> '.__('lang_v1.reactivate').'</a></li>';
                        }

                        $html .= '<li class="divider"></li>';

                        if ($row->enable_stock == 1 && auth()->user()->can('product.opening_stock')) {
                            $html .=
                            '<li><a href="#" data-href="'.action([\App\Http\Controllers\OpeningStockController::class, 'add'], ['product_id' => $row->id]).'" class="add-opening-stock"><i class="fa fa-database"></i> '.__('lang_v1.add_edit_opening_stock').'</a></li>';
                        }

                        if (auth()->user()->can('product.view')) {
                            $html .=
                            '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'productStockHistory'], [$row->id]).'"><i class="fas fa-history"></i> '.__('lang_v1.product_stock_history').'</a></li>';
                        }

                        if (auth()->user()->can('product.create')) {
                            if ($selling_price_group_count > 0) {
                                $html .=
                                '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'addSellingPrices'], [$row->id]).'"><i class="fas fa-money-bill-alt"></i> '.__('lang_v1.add_selling_price_group_prices').'</a></li>';
                            }

                            $html .=
                                '<li><a href="'.action([\App\Http\Controllers\ProductController::class, 'create'], ['d' => $row->id]).'"><i class="fa fa-copy"></i> '.__('lang_v1.duplicate_product').'</a></li>';
                        }

                        if (! empty($row->media->first())) {
                            $html .=
                                '<li><a href="'.$row->media->first()->display_url.'" download="'.$row->media->first()->display_name.'"><i class="fas fa-download"></i> '.__('lang_v1.product_brochure').'</a></li>';
                        }

                        $html .= '</ul></div>';

                        return $html;
                    }
                )
                ->editColumn('product', function ($row) use ($is_woocommerce) {
                    $product = $row->is_inactive == 1 ? $row->product.' <span class="label bg-gray">'.__('lang_v1.inactive').'</span>' : $row->product;

                    $product = $row->not_for_selling == 1 ? $product.' <span class="label bg-gray">'.__('lang_v1.not_for_selling').
                        '</span>' : $product;

                    if ($is_woocommerce && ! $row->woocommerce_disable_sync) {
                        $product = $product.'<br><i class="fab fa-wordpress"></i>';
                    }

                    return $product;
                })
                ->editColumn('image', function ($row) {
                    return '<div style="display: flex;"><img src="'.$row->image_url.'" alt="Product image" class="product-thumbnail-small"></div>';
                })
                // Como na lista nova: sem ver preço de compra, ele não vai na resposta (UC-EST-94).
                ->removeColumn(...(auth()->user()->can('view_purchase_price') ? [] : ['purchase_price', 'min_purchase_price', 'max_purchase_price']))
                ->blacklist(auth()->user()->can('view_purchase_price') ? ['password'] : ['purchase_price', 'min_purchase_price', 'max_purchase_price'])
                ->editColumn('type', '@lang("lang_v1." . $type)')
                ->addColumn('mass_delete', function ($row) {
                    return  '<input type="checkbox" class="row-select" value="'.$row->id.'">';
                })
                ->editColumn('current_stock', function ($row) {
                    if ($row->enable_stock) {
                        $stock = $this->productUtil->num_f($row->current_stock, false, null, true);

                        return $stock.' '.$row->unit;
                    } else {
                        return '--';
                    }
                })
                ->addColumn(
                    'purchase_price',
                    '<div style="white-space: nowrap;">@format_currency($min_purchase_price) @if($max_purchase_price != $min_purchase_price && $type == "variable") -  @format_currency($max_purchase_price)@endif </div>'
                )
                ->addColumn(
                    'selling_price',
                    '<div style="white-space: nowrap;">@format_currency($min_price) @if($max_price != $min_price && $type == "variable") -  @format_currency($max_price)@endif </div>'
                )
                ->filterColumn('products.sku', function ($query, $keyword) {
                    $query->whereHas('variations', function ($q) use ($keyword) {
                        $q->where(fn ($w) => $w->where('sub_sku', 'like', "%{$keyword}%")->orWhere('ean', 'like', "%{$keyword}%"));
                    })
                    ->orWhere('products.sku', 'like', "%{$keyword}%");
                })
                ->setRowAttr([
                    'data-href' => function ($row) {
                        if (auth()->user()->can('product.view')) {
                            return  action([\App\Http\Controllers\ProductController::class, 'view'], [$row->id]);
                        } else {
                            return '';
                        }
                    }, ])
                ->rawColumns(['action', 'image', 'mass_delete', 'product', 'selling_price', 'purchase_price', 'category', 'current_stock'])
                ->make(true);
        }

        $rack_enabled = (request()->session()->get('business.enable_racks') || request()->session()->get('business.enable_row') || request()->session()->get('business.enable_position'));

        $categories = Category::forDropdown($business_id, 'product');

        $brands = Brands::forDropdown($business_id);

        $units = Unit::forDropdown($business_id);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, false);
        $taxes = $tax_dropdown['tax_rates'];

        $business_locations = BusinessLocation::forDropdown($business_id);
        $business_locations->prepend(__('lang_v1.none'), 'none');

        if ($this->moduleUtil->isModuleInstalled('Manufacturing') && (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module'))) {
            $show_manufacturing_data = true;
        } else {
            $show_manufacturing_data = false;
        }

        //list product screen filter from module
        $pos_module_data = $this->moduleUtil->getModuleData('get_filters_for_list_product_screen');

        $is_admin = $this->productUtil->is_admin(auth()->user());

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104).
        // Page React no GET comum (o menu) e na visita Inertia; `?classico=1` abre o Blade (ver acima).
        // Tier 0 multi-tenant (ADR 0093): business_id passado explicitamente a cada builder.
        if ($telaReact) {
            // UC-PIDX-03 — o MESMO gate que o outro branch deste método aplica na Blade
            // (`product/index.blade.php:287,294`): preço de compra e de venda não viajam pra
            // quem não tem o direito de vê-los. Resolvido AQUI (uma vez) e passado ao builder,
            // como a antiga Consulta de Produtos (`/products/unificado`, apagada em 2026-11-19) fazia.
            $podeVerCusto = (bool) auth()->user()->can('view_purchase_price');
            $podeVerPreco = (bool) auth()->user()->can('access_default_selling_price');

            // Lista no desenho do protótipo (`produto-blade.jsx`, vista `lista`): a MESMA consulta
            // do DataTable do Blade (`consultaListaProdutos`), paginada no servidor.
            $filtrosLista = $this->filtrosListaProdutos();

            // "Exportar filtrados" (rodapé da lista): download, não página.
            if (request()->input('exportar') === 'csv') {
                return $this->exportarListaCsv($business_id, $filtrosLista, $podeVerCusto, $podeVerPreco, $is_woocommerce, collect($taxes)->isNotEmpty());
            }

            return Inertia::render('Produto/Index', [
                'filtros' => $filtrosLista,
                'lista' => Inertia::defer(fn () => $this->buildProdutoListaPaginada($business_id, $filtrosLista, $podeVerCusto, $podeVerPreco, $is_woocommerce)),
                // Aba "Relatório de estoque": só com `stock_report.view` (a aba Blade era `@can`). Aberta pela URL
                // (`aba=estoque`) chega deferida; fechada, só vem se a tela pedir (partial reload).
                'estoque' => auth()->user()->can('stock_report.view')
                    ? ($filtrosLista['aba'] === 'estoque'
                        ? Inertia::defer(fn () => $this->buildRelatorioEstoqueDaLista($business_id, $filtrosLista, (int) $show_manufacturing_data, request()->header('X-Produto-Recalcular') === '1'), 'estoque')
                        : Inertia::optional(fn () => $this->buildRelatorioEstoqueDaLista($business_id, $filtrosLista, (int) $show_manufacturing_data, request()->header('X-Produto-Recalcular') === '1')))
                    : null,
                // Painel de detalhe do produto (`?ver={id}`): aberto pela URL chega deferido; fechado, só vem
                // se a tela pedir (partial reload com `ver`). Sem `product.view` não há painel.
                'detalhe' => auth()->user()->can('product.view') && (int) request()->input('ver', 0) > 0
                    ? Inertia::defer(fn () => $this->buildProdutoDetalhe($business_id, (int) request()->input('ver')), 'detalhe')
                    : Inertia::optional(fn () => null),
                // Grupo próprio: os indicadores não seguram a lista (e vice-versa).
                'kpis' => Inertia::defer(fn () => $this->buildProdutoListaKpis($business_id, $is_woocommerce, request()->header('X-Produto-Recalcular') === '1'), 'kpis'),
                'opcoes' => $this->buildProdutoListaOpcoes($categories, $brands, $units, $taxes, $business_locations, $pos_module_data),
                'contexto' => [
                    'empresa' => (string) (request()->session()->get('business.name') ?? ''),
                    'grupos_de_preco' => (int) $selling_price_group_count,
                    'woocommerce' => (bool) $is_woocommerce,
                    // Aba Fiscal e "Dados fiscais" só em empresa que emite nota (UC-PIDX-17 e 25).
                    'emite_nota' => $this->moduloFiscalNoPacote($business_id),
                    'rotulos_campos' => $this->rotulosCamposProduto(),
                    // UC-PIDX-31: o filtro "Natureza fiscal" só existe com o módulo Fiscal.
                    'natureza_fiscal' => app()->bound(\App\Contracts\Fiscal\NaturezaDoProduto::class),
                    // UC-PIDX-58: o filtro "A conferir" só aparece em empresa com aviso em aberto.
                    'a_conferir' => \App\Domain\Produto\Conferencias::temPendentes((int) $business_id),
                    // UC-PIDX-44 (CV1): as opções do filtro "Uso". "Material" só com a Fabricação (receitas) e
                    // "Serviço" só com o módulo Fiscal (natureza); com uma opção só, a tela não mostra o filtro.
                    'usos' => array_values(array_filter([
                        'vender',
                        app()->bound(\App\Contracts\Fabricacao\ProdutosDeReceita::class) ? 'material' : null,
                        app()->bound(\App\Contracts\Fiscal\NaturezaDoProduto::class) ? 'servico' : null,
                    ])),
                    // Papel do usuário, como a linha de contexto do protótipo ("papel: Administrador").
                    // O nome do role no UltimatePOS carrega o sufixo `#<business_id>` — sai da tela.
                    'papel' => ($papel = auth()->user()->roles->pluck('name')->first()) ? preg_replace('/#\d+$/', '', (string) $papel) : null,
                    // Com a chave ligada, Novo, Preços e Histórico abrem pela navegação Inertia (navegacao.ts).
                    'telas_react' => app(FeatureFlagService::class)->isOn(self::FLAG_CADASTRO_REACT, ['business_id' => $business_id]),
                ],
                'permissions' => [
                    'create' => auth()->user()->can('product.create'),
                    'update' => auth()->user()->can('product.update'),
                    // UC-PIDX-47 (#10765): só os locais de armazenagem; a lista mostra "Locais de
                    // armazenagem" para quem tem isto sem `product.update`.
                    'armazenagem' => auth()->user()->can('product.armazenagem'),
                    'delete' => auth()->user()->can('product.delete'),
                    'opening_stock' => $this->podeEstoqueInicial((int) $business_id),
                    'view' => auth()->user()->can('product.view'),
                    'stock_report' => auth()->user()->can('stock_report.view'),
                    // "Etiquetas" da barra de seleção abre a tela de etiquetas, que pede esta permissão.
                    'etiquetas' => auth()->user()->can('print_labels.access'),
                    // "Transferir entre locais" do menu da linha (UC-PIDX-52) abre a transferência
                    // de estoque, que pede esta permissão (StockTransferController::create).
                    'transferir' => auth()->user()->can('purchase.create'),
                    // Sem `comprar`: a consulta não oferece compra (decisão [F] 2026-10-26, UC-PIDX-11).
                    // EAGER (não defer): são 2 booleanos já resolvidos — o `.tsx` aplica default
                    // fail-closed, então ausência da prop nunca vira permissão.
                    'view_purchase_price' => $podeVerCusto,
                    'access_default_selling_price' => $podeVerPreco,
                ],
            ]);
        }

        return view('product.index')
            ->with(compact(
                'rack_enabled',
                'categories',
                'brands',
                'units',
                'taxes',
                'business_locations',
                'show_manufacturing_data',
                'pos_module_data',
                'is_woocommerce',
                'is_admin'
            ));
    }

    /** UC-PIDX-62: o módulo instalado não basta; sem o endereço da loja, ícone, coluna, filtro e ações da loja virtual não têm o que dizer. */
    private function lojaVirtualLigada(int $business_id): bool
    {
        return $this->moduleUtil->isModuleInstalled('Woocommerce')
            && trim((string) (json_decode((string) DB::table('business')->where('id', $business_id)->value('woocommerce_api_settings'), true)['woocommerce_app_url'] ?? '')) !== '';
    }

    /**
     * Consulta base da lista de produtos (`/products`) — a MESMA para o DataTable da lista
     * Blade e para a Page React `Produto/Index`. Extraída do ramo AJAX de `index()` sem mudar
     * nada: joins, locais permitidos do usuário, filtros e agregados (estoque somado nos locais
     * permitidos, preço de compra/venda mínimo e máximo das variações). Assim as duas telas
     * listam exatamente os mesmos produtos para os mesmos filtros.
     *
     * `$f` traz os filtros já normalizados: `not_for_selling` e `woocommerce_enabled` são
     * booleanos (o Blade manda `'true'` e `1`; a conversão fica em quem chama).
     * Tier 0 multi-tenant (ADR 0093): `business_id` explícito.
     */
    protected function consultaListaProdutos(int $business_id, array $f, bool $is_woocommerce)
    {
        $permitted_locations = auth()->user()->permitted_locations();
        //Filter by location
        $location_id = $f['location_id'] ?? null;

        $query = Product::with(['media'])
            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
            ->join('units', 'products.unit_id', '=', 'units.id')
            ->leftJoin('categories as c1', 'products.category_id', '=', 'c1.id')
            ->leftJoin('categories as c2', 'products.sub_category_id', '=', 'c2.id')
            ->leftJoin('tax_rates', 'products.tax', '=', 'tax_rates.id')
            ->join('variations as v', 'v.product_id', '=', 'products.id')
            ->leftJoin('variation_location_details as vld', function ($join) use ($permitted_locations) {
                $join->on('vld.variation_id', '=', 'v.id');
                if ($permitted_locations != 'all') {
                    $join->whereIn('vld.location_id', $permitted_locations);
                }
            })
            ->whereNull('v.deleted_at')
            ->where('products.business_id', $business_id)
            ->where('products.type', '!=', 'modifier');

        if (! empty($location_id) && $location_id != 'none') {
            if ($permitted_locations == 'all' || in_array($location_id, $permitted_locations)) {
                $query->whereHas('product_locations', function ($query) use ($location_id) {
                    $query->where('product_locations.location_id', '=', $location_id);
                });
            }
        } elseif ($location_id == 'none') {
            $query->doesntHave('product_locations');
        } else {
            if ($permitted_locations != 'all') {
                $query->whereHas('product_locations', function ($query) use ($permitted_locations) {
                    $query->whereIn('product_locations.location_id', $permitted_locations);
                });
            } else {
                $query->with('product_locations');
            }
        }

        $products = $query->select(
            'products.id',
            'products.name as product',
            'products.type',
            'c1.name as category',
            'c2.name as sub_category',
            'units.actual_name as unit',
            'brands.name as brand',
            'tax_rates.name as tax',
            'products.sku',
            'products.image',
            'products.enable_stock',
            'products.is_inactive',
            'products.not_for_selling',
            'products.deleted_at',
            'products.product_custom_field1', 'products.product_custom_field2', 'products.product_custom_field3', 'products.product_custom_field4', 'products.product_custom_field5', 'products.product_custom_field6',
            'products.product_custom_field7', 'products.product_custom_field8', 'products.product_custom_field9',
            'products.product_custom_field10', 'products.product_custom_field11', 'products.product_custom_field12',
            'products.product_custom_field13', 'products.product_custom_field14', 'products.product_custom_field15',
            'products.product_custom_field16', 'products.product_custom_field17', 'products.product_custom_field18', 
            'products.product_custom_field19', 'products.product_custom_field20',
            'products.alert_quantity',
            DB::raw('SUM(vld.qty_available) as current_stock'),
            DB::raw('MAX(v.sell_price_inc_tax) as max_price'),
            DB::raw('MIN(v.sell_price_inc_tax) as min_price'),
            DB::raw('MAX(v.dpp_inc_tax) as max_purchase_price'),
            DB::raw('MIN(v.dpp_inc_tax) as min_purchase_price')
            );

        //if woocomerce enabled add field to query
        if ($is_woocommerce) {
            $products->addSelect('woocommerce_disable_sync');
        }

        $products->groupBy('products.id');

        $type = $f['type'] ?? null;
        if (! empty($type)) {
            $products->where('products.type', $type);
        }

        $category_id = $f['category_id'] ?? null;
        if (! empty($category_id)) {
            $products->where('products.category_id', $category_id);
        }

        $brand_id = $f['brand_id'] ?? null;
        if (! empty($brand_id)) {
            $products->where('products.brand_id', $brand_id);
        }

        $unit_id = $f['unit_id'] ?? null;
        if (! empty($unit_id)) {
            $products->where('products.unit_id', $unit_id);
        }

        $tax_id = $f['tax_id'] ?? null;
        if (! empty($tax_id)) {
            $products->where('products.tax', $tax_id);
        }

        $active_state = $f['active_state'] ?? null;
        // UC-PIDX-45 (D13 · AR-PROD-022): o excluído some da lista e só aparece em "Situação: Excluídos".
        if ($active_state === 'excluido') {
            $products->whereNotNull('products.deleted_at');
        } else {
            $products->whereNull('products.deleted_at');
        }
        if ($active_state == 'active') {
            $products->Active();
        }
        if ($active_state == 'inactive') {
            $products->Inactive();
        }
        if (! empty($f['not_for_selling'])) {
            $products->ProductNotForSales();
        }

        if (! empty($f['woocommerce_enabled'])) {
            $products->where('products.woocommerce_disable_sync', 0);
        }

        if (! empty($f['repair_model_id'])) {
            $products->where('products.repair_model_id', $f['repair_model_id']);
        }

        // UC-PIDX-35: "Abaixo do alerta" — a MESMA regra do indicador (`buildProdutoListaKpis`) e da
        // linha (`abaixo_do_alerta` em `buildProdutoListaPaginada`): estoque gerenciado, alerta definido
        // e estoque somado nos locais permitidos ≤ alerta. HAVING porque o estoque é o SUM do grupo.
        // Só a lista React manda; o DataTable do Blade não.
        // UC-VLOJ-34: com a chave `alerta_por_tamanho`, basta um tamanho no alerta (a soma escondia o P zerado).
        if (! empty($f['abaixo_do_alerta']) && $this->alertaPorTamanho($business_id)) {
            $products->where('products.enable_stock', 1)->whereNotNull('products.alert_quantity')
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('variations as va')
                    ->leftJoin('variation_location_details as vl', function ($join) use ($permitted_locations) {
                        $join->on('vl.variation_id', '=', 'va.id');
                        if ($permitted_locations != 'all') {
                            $join->whereIn('vl.location_id', $permitted_locations);
                        }
                    })
                    ->whereColumn('va.product_id', 'products.id')->whereNull('va.deleted_at')
                    ->groupBy('va.id')->havingRaw('COALESCE(SUM(vl.qty_available), 0) <= products.alert_quantity'));
        } elseif (! empty($f['abaixo_do_alerta'])) {
            $products->havingRaw('products.enable_stock = 1 AND products.alert_quantity IS NOT NULL AND COALESCE(SUM(vld.qty_available), 0) <= products.alert_quantity');
        }

        // UC-PIDX-42: "Falta NCM" — a MESMA regra do card de Saúde fiscal (`SaudeFiscalService::semNcm`) e da
        // emissão: NCM válido tem 8 dígitos e não é 00000000; fora disso a nota sai com o NCM padrão da empresa.
        // A coluna é NOT NULL DEFAULT '0', então produto que nunca recebeu NCM cai aqui. Só a lista React manda.
        if (! empty($f['falta_ncm'])) {
            $products->where(fn ($w) => $w->whereRaw("products.ncm NOT REGEXP '^[0-9]{8}$'")->orWhere('products.ncm', '00000000'));
        }

        // UC-PIDX-58: só produtos com aviso "a conferir" em aberto (migração do Delphi).
        if (! empty($f['a_conferir']) && \App\Domain\Produto\Conferencias::disponivel()) {
            \App\Domain\Produto\Conferencias::filtrarPendentes($products);
        }

        // UC-PIDX-44 (CV1): "Uso". Material = o produto que entra como insumo em alguma receita da Fabricação;
        // Serviço = natureza fiscal "servico" decidida pelo contador (UC-PIDX-31); Para vender = nem um nem
        // outro. Sem o módulo de onde vem a lista, aquela opção não filtra nada (a tela nem a oferece).
        if (! empty($f['uso'])) {
            $receitas = \App\Contracts\Fabricacao\ProdutosDeReceita::class;
            $naturezas = \App\Contracts\Fiscal\NaturezaDoProduto::class;
            $materiais = app()->bound($receitas) ? app($receitas)->materiais($business_id) : [];
            $servicos = app()->bound($naturezas) ? app($naturezas)->produtosCom($business_id, 'servico') : [];
            if ($f['uso'] === 'material') {
                $products->whereIn('products.id', $materiais ?: [0]);
            } elseif ($f['uso'] === 'servico') {
                $products->whereIn('products.id', $servicos ?: [0]);
            } elseif (($fora = array_values(array_unique(array_merge($materiais, $servicos)))) !== []) {
                $products->whereNotIn('products.id', $fora);
            }
        }

        // UC-PIDX-31: natureza fiscal decidida pelo contador. Produto sem decisão é mercadoria (é o que a
        // emissão faz). Sem o módulo Fiscal o filtro não aparece na tela e aqui não filtra.
        if (! empty($f['natureza_fiscal']) && app()->bound(\App\Contracts\Fiscal\NaturezaDoProduto::class)) {
            $natureza = app(\App\Contracts\Fiscal\NaturezaDoProduto::class);
            if ($f['natureza_fiscal'] === 'mercadoria') {
                $fora = array_merge($natureza->produtosCom($business_id, 'servico'), $natureza->produtosCom($business_id, 'pendente'));
                if ($fora !== []) {
                    $products->whereNotIn('products.id', $fora);
                }
            } else {
                $products->whereIn('products.id', $natureza->produtosCom($business_id, (string) $f['natureza_fiscal']) ?: [0]);
            }
        }

        return $products;
    }

    /**
     * Filtros da lista React. Mesmos nomes que o DataTable do Blade manda pra `consultaListaProdutos`
     * (`type`, `category_id`, `brand_id`, `unit_id`, `tax_id`, `location_id`, `active_state`,
     * `not_for_selling`, `woocommerce_enabled`, `repair_model_id`), mais busca (`q`), ordenação
     * (`sort`/`dir`) e paginação (`page`/`per_page`) — os nomes que o `shared/DataTable` usa.
     *
     * `per_page` aceita as MESMAS opções do DataTable (`public/js/common.js` aLengthMenu:
     * 25/50/100/200/500/1000/todas = -1) e o padrão é o MESMO do Blade: a configuração da empresa
     * `common_settings.default_datatable_page_entries`, 25 se vazia
     * (`layouts/partials/javascripts.blade.php`).
     */
    protected function filtrosListaProdutos(): array
    {
        $opcoesPorPagina = [25, 50, 100, 200, 500, 1000, -1];
        $common = request()->session()->get('business.common_settings') ?: [];
        $padrao = ! empty($common['default_datatable_page_entries']) ? (int) $common['default_datatable_page_entries'] : 25;
        if (! in_array($padrao, $opcoesPorPagina, true)) {
            $padrao = 25;
        }
        $porPagina = request()->has('per_page') ? (int) request()->input('per_page') : $padrao;
        if (! in_array($porPagina, $opcoesPorPagina, true)) {
            $porPagina = $padrao;
        }
        // A aba "Relatório de estoque" tem o próprio tamanho de página, com as MESMAS opções e o MESMO
        // padrão: na lista Blade as duas abas eram DataTables com o mesmo menu (`common.js` aLengthMenu).
        $estoquePorPagina = request()->has('estoque_por_pagina') ? (int) request()->input('estoque_por_pagina') : $padrao;
        if (! in_array($estoquePorPagina, $opcoesPorPagina, true)) {
            $estoquePorPagina = $padrao;
        }

        $texto = function (string $k) {
            $v = request()->input($k);

            return ($v === null || $v === '') ? null : (string) $v;
        };
        $estado = request()->input('active_state');

        return [
            'type' => $texto('type'),
            'category_id' => $texto('category_id'),
            'brand_id' => $texto('brand_id'),
            'unit_id' => $texto('unit_id'),
            'tax_id' => $texto('tax_id'),
            'location_id' => $texto('location_id'),
            // UC-PIDX-45: "excluido" mostra só os excluídos (AR-PROD-022). Só a lista React manda.
            'active_state' => in_array($estado, ['active', 'inactive', 'excluido'], true) ? $estado : null,
            'not_for_selling' => request()->boolean('not_for_selling'),
            'woocommerce_enabled' => request()->boolean('woocommerce_enabled'),
            'repair_model_id' => $texto('repair_model_id'),
            // UC-PIDX-31: natureza fiscal (módulo Fiscal). Só existe na lista React; o DataTable do Blade não manda.
            'natureza_fiscal' => in_array(request()->input('natureza_fiscal'), ['mercadoria', 'servico', 'pendente'], true) ? (string) request()->input('natureza_fiscal') : null,
            // UC-PIDX-35: o clique no indicador "Abaixo do alerta". Só a lista React manda.
            'abaixo_do_alerta' => request()->boolean('abaixo_do_alerta'),
            // UC-PIDX-42: "Falta NCM", e o link do card de Saúde fiscal (produto_sem_ncm). Só a lista React manda.
            'falta_ncm' => request()->boolean('falta_ncm'),
            // UC-PIDX-58: só produtos com aviso "a conferir" em aberto. Só a lista React manda.
            'a_conferir' => request()->boolean('a_conferir'),
            // UC-PIDX-44 (CV1): "Uso" — Para vender, Material ou Serviço. Só a lista React manda.
            'uso' => in_array(request()->input('uso'), ['vender', 'material', 'servico'], true) ? (string) request()->input('uso') : null,
            // Aba ativa (protótipo: "Todos os produtos" | "Relatório de estoque") e a página da aba de estoque.
            'aba' => request()->input('aba') === 'estoque' ? 'estoque' : 'lista',
            'estoque_pagina' => max(1, (int) request()->input('estoque_pagina', 1)),
            'estoque_por_pagina' => $estoquePorPagina,
            'q' => trim((string) request()->input('q', '')),
            'sort' => (string) request()->input('sort', 'produto'),
            'dir' => request()->input('dir') === 'desc' ? 'desc' : 'asc',
            'per_page' => $porPagina,
            'page' => max(1, (int) request()->input('page', 1)),
        ];
    }

    /**
     * Busca da lista React com a MESMA regra da busca do DataTable do Blade (medida em produção
     * 2026-10-10 e lida em `config/datatables.php` + `product/index.blade.php`):
     *   · cada PALAVRA precisa aparecer em alguma coluna (`multi_term`); maiúscula = minúscula;
     *   · colunas pesquisáveis: nome, SKU do produto, SKU da variação (`filterColumn('products.sku')`),
     *     tipo (valor interno), categoria, marca e campos personalizados 1-7;
     *   · NÃO entram: imagem, locais, imposto, unidade, preços e estoque. Medido no DataTable vivo
     *     em 2026-10-10: `products.image` é `searchable: false`, e `product_locations` aparece como
     *     pesquisável mas é coluna montada — buscar o nome do local não filtra (os acertos vêm da
     *     marca de mesmo nome).
     * Porcentagem e sublinhado digitados viram literais (no Blade eram curinga).
     */
    protected function aplicarBuscaListaProdutos($query, string $busca): void
    {
        $termos = preg_split('/\s+/u', $busca, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($termos as $termo) {
            $like = '%' . addcslashes($termo, chr(92) . '%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhereHas('variations', function ($v) use ($like) {
                        $v->where(fn ($w) => $w->where('sub_sku', 'like', $like)->orWhere('ean', 'like', $like));
                    })
                    ->orWhere('products.type', 'like', $like)
                    ->orWhere('c1.name', 'like', $like)
                    ->orWhere('brands.name', 'like', $like);
                for ($i = 1; $i <= 7; $i++) {
                    $q->orWhere('products.product_custom_field' . $i, 'like', $like);
                }
            });
        }
    }

    /**
     * Painel de detalhe do produto (protótipo `produto-blade.jsx`, `DetalheDrawer`) com o conteúdo da
     * janela "Ver" da lista Blade (`ProductController::view` + `product/view-modal.blade.php`) e os
     * MESMOS gates dela:
     *   · preço de compra só com `view_purchase_price`; preço de venda só com
     *     `access_default_selling_price`; % de lucro só com as duas;
     *   · preço por grupo só dos grupos que o usuário pode ver (`selling_price_group.{id}`);
     *   · estoque por local só com `stock_report.view` (a Blade o carregava de `/reports/stock-report`,
     *     que pede isso) — linhas de `getProductStockDetails` + `linhaDoRelatorioEstoque`, as de
     *     Relatórios → Estoque; valores só com `view_product_stock_value`.
     *   · indicadores da aba Estoque (`estoque_totais`): a soma dessas linhas por
     *     `ProductUtil::somaDasLinhasDoEstoque`, a mesma do rodapé do relatório — nenhuma conta nova.
     * Divergência DELIBERADA, mais restrita: o total da composição pelo custo só vai com
     * `view_purchase_price` (a Blade mostrava a coluna a todos). A conta é a da Blade, sem mudança.
     * Cada item da composição traz as mesmas colunas de preço da Blade (`combo_product_details`), com
     * os mesmos gates das variações; `composicao_total_exc` é a soma dos totais dos itens (o
     * "Total líquido" do protótipo), só com `view_purchase_price`. Variações e itens trazem as
     * imagens da variação (`variation_images` da Blade), só as da própria empresa.
     * Dados fiscais: as colunas do próprio produto, inclusive a origem da mercadoria
     * (`products.origem_mercadoria`, por produto desde 2026-10-15).
     * Produto de outra empresa ⇒ null (Tier 0, ADR 0093).
     *
     * @return array<string, mixed>|null
     */
    /**
     * UC-PIDX-48 (D-29): a receita da Fabricação no painel, só leitura. Os números são os da tela de
     * Receitas (`ReceitaDoProduto` → `RecipeBomService::presentRecipe`): o painel não recalcula nada.
     * null = a empresa não tem a Fabricação; [] = tem, mas o produto não tem receita. Custo e margem só
     * para quem vê o preço de compra (o servidor nem envia); "Abrir receita" só para quem abre as receitas.
     *
     * @return list<array<string, mixed>>|null
     */
    protected function receitasDoProduto(int $business_id, int $id): ?array
    {
        // A mesma regra do Roteiro (UC-PIDX-29): o contrato ligado pelo módulo e o módulo no pacote da empresa.
        if (! app()->bound(\App\Contracts\Fabricacao\ReceitaDoProduto::class)
            || ! $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) {
            return null;
        }
        $verCusto = auth()->user()->can('view_purchase_price');
        $abrir = auth()->user()->can('manufacturing.access_recipe');

        return array_map(function (array $f) use ($verCusto, $abrir): array {
            $insumos = [];
            foreach ($f['grupos'] as $g) {
                foreach ($g['itens'] as $i) {
                    $insumos[] = ['nome' => (string) $i['nome'], 'sku' => (string) $i['sku'], 'quantidade' => (float) $i['quantidade'], 'unidade' => (string) $i['unidade']];
                }
            }

            return [
                'nome' => (string) $f['name'],
                'sku' => (string) $f['sku'],
                'rendimento' => (float) $f['qtd'],
                'unidade' => (string) $f['un'],
                'insumos' => $insumos,
                'custo_total' => $verCusto ? (float) $f['custos']['total'] : null,
                'custo_unitario' => $verCusto ? (float) $f['custos']['unit'] : null,
                'margem' => $verCusto ? (float) $f['custos']['margem'] : null,
                'link' => $abrir ? '/manufacturing/recipe?q=' . rawurlencode((string) $f['sku']) : null,
            ];
        }, app(\App\Contracts\Fabricacao\ReceitaDoProduto::class)->fichasDoProduto($id, $business_id));
    }

    /**
     * UC-PIDX-49 (CV3): os lotes do produto que ainda têm saldo (numa comunicação visual, cada rolo é um lote),
     * pela MESMA consulta do relatório de Lotes (ConsultaDeLotes): o painel não recalcula. O link abre o
     * relatório já filtrado no produto, onde ficam os lotes zerados e o rastreio do lote por OS (UC-RLT-06).
     * null = sem `stock_report.view` (a permissão do relatório) ou produto que não controla estoque.
     *
     * @return array{lotes: list<array<string, mixed>>, mais: bool, link: string}|null
     */
    protected function lotesDoProduto(int $business_id, int $id, bool $controlaEstoque): ?array
    {
        if (! $controlaEstoque || ! auth()->user()->can('stock_report.view')) {
            return null;
        }
        $limite = 50;
        $linhas = app(\App\Services\Estoque\ConsultaDeLotes::class)
            ->consulta($business_id, ['product_id' => $id])
            ->havingRaw('stock > 0')
            ->orderBy('sub_sku', 'asc')->orderBy('pl.lot_number', 'asc')
            ->limit($limite + 1)
            ->toBase()->get();

        return [
            'lotes' => $linhas->take($limite)->map(fn (\stdClass $r): array => [
                'lote' => (string) $r->lot_number,
                'variacao' => $r->variation_name !== 'DUMMY' ? (string) $r->variation_name : null,
                'validade' => ! empty($r->exp_date) ? (string) $this->productUtil->format_date($r->exp_date) : '',
                'vencido' => ! empty($r->exp_date) && \Carbon::now()->diffInDays(\Carbon::createFromFormat('Y-m-d', $r->exp_date), false) < 0,
                'estoque' => (float) $r->stock,
                'unidade' => (string) ($r->unit ?? ''),
            ])->values()->all(),
            'mais' => $linhas->count() > $limite,
            'link' => '/reports/lot-report?' . http_build_query(['tela' => 'nova', 'product_id' => $id]),
        ];
    }

    protected function buildProdutoDetalhe(int $business_id, int $id): ?array
    {
        $produto = Product::where('business_id', $business_id)->find($id);
        if ($produto === null) {
            return null;
        }
        // Relações lidas por getRelationValue: o Larastan não enxerga variations/product_locations/warranty
        // no App\Product (já estão no baseline em outros pontos deste arquivo e a catraca não deixa crescer).
        $modelosVariacao = collect($produto->getRelationValue('variations'));
        // `type` também por getAttribute: o Larastan deduz o enum da migration original, sem 'combo'
        // (que entrou depois), e conclui que `=== 'combo'` é sempre falso — o banco tem as 4 opções.
        $tipo = (string) $produto->getAttribute('type');
        $marca = $produto->getRelationValue('brand');
        $unidade = $produto->getRelationValue('unit');
        $categoria = $produto->getRelationValue('category');
        $subcategoria = $produto->getRelationValue('sub_category');
        $imposto = $produto->getRelationValue('product_tax');
        $controlaEstoque = (bool) $produto->getAttribute('enable_stock');
        $alertaBruto = $produto->getAttribute('alert_quantity');
        $preparo = $produto->getAttribute('preparation_time_in_minutes');
        $garantia = $produto->getRelationValue('warranty');

        $u = auth()->user();
        $verCusto = (bool) $u->can('view_purchase_price');
        $verPreco = (bool) $u->can('access_default_selling_price');
        $grupos = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id')
            ->filter(fn ($nome, $gid) => $u->can('selling_price_group.' . $gid));

        // Variações: os campos de `single_product_details` / `variable_product_details`. Sem a permissão
        // a CHAVE não existe — ausência não é zero.
        // UC-PIDX-32 (UC-FLX-38): o método de custo só vale quando a empresa gravou a regra "Atualizar o
        // custo dos insumos" e ela dispara no Recebido — sem isso o custo é o último preço digitado.
        $metodoDaRegra = $verCusto ? $this->metodoDeCustoDaEmpresa($business_id) : null;

        $variacoes = [];
        foreach ($modelosVariacao as $v) {
            $porGrupo = $v->group_prices->keyBy('price_group_id');
            $linha = [
                'nome' => $tipo === 'variable'
                    ? trim(($v->product_variation->name ?? '') . ' - ' . $v->name, ' -')
                    : (string) $v->name,
                'sku' => (string) $v->sub_sku,
                'imagens' => $this->imagensDaVariacao($v, $business_id),
            ];
            if ($verCusto) {
                $linha['compra_exc'] = (float) $v->default_purchase_price;
                $linha['compra_inc'] = (float) $v->dpp_inc_tax;
                if ($metodoDaRegra !== null) {
                    $linha['custo_metodo'] = $this->metodoDeCustoDaVariacao($business_id, (int) $v->id, $metodoDaRegra);
                }
            }
            if ($verPreco) {
                if ($verCusto) {
                    $linha['lucro_percentual'] = (float) $v->profit_percent;
                }
                $linha['venda_exc'] = (float) $v->default_sell_price;
                $linha['venda_inc'] = (float) $v->sell_price_inc_tax;
            }
            $linha['grupos'] = $grupos->map(fn ($nome, $gid) => [
                'grupo' => (string) $nome,
                'preco' => isset($porGrupo[$gid]) ? (float) $porGrupo[$gid]->calculated_price : null,
            ])->values();

            $variacoes[] = $linha;
        }

        // Composição: `combo_product_details`. O total pelo custo é a conta da Blade
        // (custo × quantidade × multiplicador da unidade), só com `view_purchase_price`.
        $composicao = [];
        if ($tipo === 'combo' && $modelosVariacao->first() !== null) {
            foreach ($this->productUtil->__getComboProductDetails($modelosVariacao->first()->combo_variations ?? [], $business_id) as $c) {
                $var = $c['variation'];
                if ($var === null) {
                    continue;
                }
                $item = [
                    'nome' => $var->product->name . ($var->product->type === 'variable' ? ' - ' . $var->name : ''),
                    'sku' => (string) $var->sub_sku,
                    'quantidade' => (float) $c['quantity'],
                    'unidade' => (string) ($c['unit_name'] ?? ''),
                    'imagens' => $this->imagensDaVariacao($var, $business_id),
                ];
                if ($verCusto) {
                    $item['compra_exc'] = (float) $var->default_purchase_price;
                    $item['compra_inc'] = (float) $var->dpp_inc_tax;
                    $item['total_exc'] = (float) ($var->default_purchase_price * $c['quantity'] * $c['multiplier']);
                }
                if ($verPreco) {
                    if ($verCusto) {
                        $item['lucro_percentual'] = (float) $var->profit_percent;
                    }
                    $item['venda_exc'] = (float) $var->default_sell_price;
                    $item['venda_inc'] = (float) $var->sell_price_inc_tax;
                }
                $composicao[] = $item;
            }
        }
        // UC-PIDX-40: quantos kits completos os componentes permitem em cada local, e quem limita.
        $kits = $tipo === 'combo' && $modelosVariacao->first() !== null
            ? $this->kitsPorLocal($business_id, $produto, $modelosVariacao->first()->combo_variations ?? [])
            : null;

        // "Total líquido" do protótipo: a soma dos totais dos itens, a mesma conta de cada linha.
        $composicaoTotalExc = $verCusto && $tipo === 'combo'
            ? (float) array_sum(array_column($composicao, 'total_exc'))
            : null;

        $estoque = null;
        // Indicadores da aba Estoque (protótipo: estoque atual · valor pelo custo · valor pela venda):
        // a soma das linhas acima, pela mesma função do rodapé do relatório de estoque.
        $estoqueTotais = null;
        if ($controlaEstoque && $u->can('stock_report.view')) {
            $verValor = (bool) app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque($u);
            $estoque = collect(
                $this->productUtil
                    ->getProductStockDetails($business_id, $this->productUtil->filtrosDoEstoque(['product_id' => $id], 0), 'datatables')
                    ->orderBy('variations.sub_sku', 'asc')->orderBy('vld.location_id', 'asc')
                    ->toBase()->get()
            )->map(fn (\stdClass $r): array => $this->productUtil->linhaDoRelatorioEstoque($r, $verPreco, $verValor))->values();
            $estoqueTotais = $this->productUtil->somaDasLinhasDoEstoque($estoque, $verValor);
        }
        // UC-PIDX-41 (D8): giro e últimas compras, na mesma aba e com o mesmo gate da tabela de locais.
        // As compras pedem também `purchase.view` (é a lista de compras que mostra fornecedor e data).
        $giro = $estoque !== null ? $this->vendidoNosUltimos90Dias($business_id, $id) : null;
        $ultimasCompras = $estoque !== null && $u->can('purchase.view') ? $this->ultimasComprasDoProduto($business_id, $id) : null;

        $rotulos = json_decode((string) request()->session()->get('business.custom_labels'), true);
        $rotulos = is_array($rotulos) && isset($rotulos['product']) && is_array($rotulos['product']) ? $rotulos['product'] : [];
        $campos = [];
        for ($i = 1; $i <= 20; $i++) {
            $valor = $produto->{'product_custom_field' . $i};
            if ($valor !== null && $valor !== '') {
                $campos[] = ['rotulo' => (string) ($rotulos['custom_field_' . $i] ?? ''), 'valor' => (string) $valor];
            }
        }

        // UC-PIDX-31: null sem o módulo Fiscal. Sem decisão registrada é mercadoria.
        $natureza = app()->bound(\App\Contracts\Fiscal\NaturezaDoProduto::class)
            ? (app(\App\Contracts\Fiscal\NaturezaDoProduto::class)->dosProdutos($business_id, [$id])[$id] ?? ['natureza' => 'mercadoria', 'codigo_servico' => null])
            : null;
        // UC-PIDX-46 (resto da CV1): o "O que é" do painel, pela mesma regra do filtro "Uso" (UC-PIDX-44).
        // Material = insumo de alguma receita da Fabricação; Serviço = natureza fiscal serviço; os dois podem
        // valer juntos; nenhum = Para vender.
        $uso = [];
        if (app()->bound(\App\Contracts\Fabricacao\ProdutosDeReceita::class)
            && in_array($id, app(\App\Contracts\Fabricacao\ProdutosDeReceita::class)->materiais($business_id), true)) {
            $uso[] = 'material';
        }
        if (($natureza['natureza'] ?? null) === 'servico') {
            $uso[] = 'servico';
        }

        return [
            'id' => (int) $produto->id,
            'nome' => (string) $produto->name,
            'sku' => (string) $produto->sku,
            'tipo' => $tipo,
            'receitas' => $this->receitasDoProduto($business_id, $id),
            'lotes' => $this->lotesDoProduto($business_id, $id, $controlaEstoque),
            'uso' => $uso === [] ? ['vender'] : $uso,
            'inativo' => (bool) $produto->is_inactive,
            // UC-PIDX-45: excluído (AR-PROD-022). O painel tira Editar e Preços por grupo, como o menu da linha.
            'excluido' => $produto->getAttribute('deleted_at') !== null,
            // Sem foto vai null (o painel desenha a caixa "Sem imagem" do protótipo): o acessor
            // `image_url` devolveria a imagem genérica /img/default.png — UC-PIDX-22.
            'imagem' => empty($produto->image) ? null : $produto->image_url,
            'dados' => [
                'codigo_de_barras' => (string) ($produto->barcode_type ?? ''),
                'unidade' => (string) ($unidade->actual_name ?? ''),
                'unidade_curta' => (string) ($unidade->short_name ?? ''),
                'marca' => (string) ($marca->name ?? ''),
                'categoria' => (string) ($categoria->name ?? ''),
                'subcategoria' => (string) ($subcategoria->name ?? ''),
                'imposto' => (string) ($imposto->name ?? ''),
                'tipo_imposto' => (string) ($produto->tax_type ?? ''),
                'peso' => (string) ($produto->weight ?? ''),
                'controla_estoque' => $controlaEstoque,
                'alerta' => $controlaEstoque && $alertaBruto !== null ? (float) $alertaBruto : null,
                'validade' => ! empty($produto->expiry_period) && ! empty($produto->expiry_period_type)
                    ? ['periodo' => (float) $produto->expiry_period, 'tipo' => (string) $produto->expiry_period_type]
                    : null,
                'locais' => collect($produto->getRelationValue('product_locations'))->pluck('name')->values(),
                'nao_para_venda' => (bool) $produto->not_for_selling,
                'garantia' => $garantia ? (string) $garantia->display_name : null,
                'tempo_preparo' => $preparo !== null ? (int) $preparo : null,
                // UC-PIDX-56: o tipo do item e como o tipo veio do Delphi (null quando não veio).
                'tipo_item' => \App\Domain\Produto\TipoDoItem::normalizar($produto->getAttribute('tipo_item')),
                'tipo_origem' => \App\Domain\Produto\TipoDoItem::origem($produto->getAttribute('tipo_origem_nome'), $produto->getAttribute('tipo_origem_modelo')),
                // UC-PIDX-58: os avisos "a conferir", em aberto primeiro e os conferidos como histórico.
                'conferencias' => \App\Domain\Produto\Conferencias::doProduto($business_id, $id),
                'descricao' => trim(strip_tags((string) ($produto->product_description ?? ''))),
                'campos' => $campos,
            ],
            'variacoes' => $variacoes,
            'composicao' => $composicao,
            'kits_por_local' => $kits,
            'composicao_total_exc' => $composicaoTotalExc,
            'estoque' => $estoque,
            'estoque_totais' => $estoqueTotais,
            'vendido_90_dias' => $giro,
            'ultimas_compras' => $ultimasCompras,
            'fiscal' => [
                'ncm' => (string) ($produto->ncm ?? ''),
                'cest' => (string) ($produto->cest ?? ''),
                // CFOP e CST de `products` não vão: a nota usa os da regra fiscal, e os da coluna são só o padrão do cadastro (UC-PIDX-25).
                // UC-PIDX-25. A origem do próprio produto (`products.origem_mercadoria`, tabela A da
                // NF-e), a mesma que as duas emissões usam no `orig` de cada item. Produto sem escolha
                // fica com o DEFAULT 0 da coluna.
                'origem' => (string) ($produto->origem_mercadoria ?? 0),
                'origem_por_produto' => true,
                'link_modulo' => $this->linkTributacaoDoProduto($business_id, $id),
                'natureza' => $natureza,
            ],
            'prateleiras' => [
                'colunas' => [
                    'prateleira' => (bool) request()->session()->get('business.enable_racks'),
                    'fileira' => (bool) request()->session()->get('business.enable_row'),
                    'posicao' => (bool) request()->session()->get('business.enable_position'),
                ],
                'linhas' => collect($this->productUtil->getRackDetails($business_id, $id, true))->map(fn ($r) => [
                    'local' => (string) $r->name, 'prateleira' => (string) ($r->rack ?? ''), 'fileira' => (string) ($r->row ?? ''), 'posicao' => (string) ($r->position ?? ''),
                ])->values(),
            ],
            // UC-PIDX-29 (UC-FLX-07 · UC-FLX-08): o roteiro ligado ao produto, com o posto e o setor
            // de cada etapa. null sem o módulo Produção ou sem roteiro. Só leitura.
            'roteiro' => app()->bound(\App\Contracts\Producao\RoteiroDoProduto::class)
                ? app(\App\Contracts\Producao\RoteiroDoProduto::class)->doProduto($business_id, $id)
                : null,
        ] + ($verPreco ? ['precos_propostos' => $this->precosPropostosDoProduto($business_id, $id)] : [])
          + (($requisicao = $this->requisicoesAbertasDosProdutos($business_id, [$id])) !== null ? ['requisicao' => $requisicao[$id] ?? null] : []);
    }

    /**
     * UC-PIDX-41 (D8): quanto o produto vendeu nos últimos 90 dias, contando de hoje. É a conta do
     * "Total vendido" do Relatório de estoque (`getProductStockDetails`: vendas finalizadas, menos o
     * devolvido de cada linha), só limitada pela data da venda e somada nos locais que o usuário pode
     * ver. Todas as variações do produto. Só leitura; Tier 0: só a empresa.
     */
    protected function vendidoNosUltimos90Dias(int $business_id, int $id): float
    {
        $permitidos = auth()->user()->permitted_locations($business_id);

        return round((float) DB::table('transaction_sell_lines as tsl')
            ->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->where('t.transaction_date', '>=', now()->subDays(90)->startOfDay())
            ->where('tsl.product_id', $id)
            ->when($permitidos != 'all', fn ($q) => $q->whereIn('t.location_id', $permitidos))
            ->sum(DB::raw('tsl.quantity - tsl.quantity_returned')), 4);
    }

    /**
     * UC-PIDX-41 (D8): as 3 últimas compras recebidas do produto (as que já entraram no estoque), da
     * mais nova para a mais antiga: fornecedor, data, local e a quantidade do produto na compra (todas
     * as variações, na unidade do cadastro). Pedido e compra pendente ficam fora. Só nos locais que o
     * usuário pode ver. Só leitura; Tier 0: só a empresa (e o fornecedor também da empresa).
     *
     * @return list<array{id:int, numero:string, data:string, fornecedor:?string, local:string, quantidade:float, url:string}>
     */
    protected function ultimasComprasDoProduto(int $business_id, int $id): array
    {
        $permitidos = auth()->user()->permitted_locations($business_id);

        return DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->where('c.business_id', $business_id))
            ->leftJoin('business_locations as bl', 'bl.id', '=', 't.location_id')
            ->where('t.business_id', $business_id)
            ->where('t.type', 'purchase')
            ->where('t.status', 'received')
            ->where('pl.product_id', $id)
            ->when($permitidos != 'all', fn ($q) => $q->whereIn('t.location_id', $permitidos))
            ->groupBy('t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'bl.name')
            ->orderByDesc('t.transaction_date')->orderByDesc('t.id')
            ->limit(3)
            ->get(['t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'bl.name as local', DB::raw('SUM(pl.quantity) as quantidade')])
            ->map(function ($r): array {
                $fornecedor = trim((string) ($r->supplier_business_name ?: $r->name));

                return [
                    'id' => (int) $r->id,
                    'numero' => (string) $r->ref_no,
                    'data' => substr((string) $r->transaction_date, 0, 10),
                    'fornecedor' => $fornecedor === '' ? null : $fornecedor,
                    'local' => (string) $r->local,
                    'quantidade' => round((float) $r->quantidade, 4),
                    'url' => '/purchases/' . (int) $r->id,
                ];
            })->values()->all();
    }

    /**
     * UC-PIDX-30 (UC-FLX-19): a requisição de compra aberta (`ordered` ou `partial`) mais recente de cada
     * produto — a que o estoque mínimo cria sozinho (US-COM-027) ou uma feita à mão. Mesmas permissões da
     * lista de requisições: `purchase_requisition.view_all` vê todas; `view_own`, só as que a pessoa criou;
     * sem nenhuma das duas, null (a chave não vai para a tela). Só leitura; Tier 0: só a empresa.
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: int, numero: string, data: string, fornecedor: ?string, url: string}>|null
     */
    /**
     * UC-PIDX-37 (D7): saldo de cada variação, por produto, numa consulta só para a página.
     * É a MESMA soma da coluna Estoque (`consultaListaProdutos`): `variation_location_details`
     * nos locais que o usuário pode ver, variações não excluídas. Por isso a soma das variações
     * de um produto é o saldo da linha. Os ids vêm da página, já restrita à empresa.
     *
     * @param  int[]  $ids
     * @return array<int, list<array{nome:string, sku:string, saldo:float}>>
     */
    protected function saldosDasVariacoes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $permitidos = auth()->user()->permitted_locations();

        $linhas = DB::table('variations as v')
            ->leftJoin('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
            ->leftJoin('variation_location_details as vld', function ($join) use ($permitidos) {
                $join->on('vld.variation_id', '=', 'v.id');
                if ($permitidos != 'all') {
                    $join->whereIn('vld.location_id', $permitidos);
                }
            })
            ->whereIn('v.product_id', $ids)
            ->whereNull('v.deleted_at')
            ->groupBy('v.id', 'v.product_id', 'pv.name', 'v.name', 'v.sub_sku')
            ->orderBy('v.product_id')
            ->orderBy('v.id')
            ->get(['v.product_id', 'pv.name as grupo', 'v.name', 'v.sub_sku', DB::raw('COALESCE(SUM(vld.qty_available), 0) as saldo')]);

        $out = [];
        foreach ($linhas as $l) {
            $out[(int) $l->product_id][] = [
                // Mesmo nome do painel (aba Variações): "Cor - Azul".
                'nome' => trim(($l->grupo ?? '') . ' - ' . $l->name, ' -'),
                'sku' => (string) $l->sub_sku,
                'saldo' => (float) $l->saldo,
            ];
        }

        return $out;
    }

    /**
     * UC-PIDX-38 (D5 · CV4): o que está separado por reserva ativa, por produto, numa consulta só para
     * a página. É o "comprometido" da necessidade de compra (`NecessidadeDeCompra`): `stock_reservations`
     * da empresa com `status = active`, somando `qty_reserved`. Para o livre bater com a coluna Estoque,
     * conta só os locais que o usuário pode ver e só variação não excluída, como o saldo da linha.
     * Quem grava a reserva: a reserva do material da OS (chave "Reservar material na venda", UC-FLX-14)
     * e a ação de reserva da venda no fluxo (FSM `ReservarEstoque`). As duas nascem na venda.
     *
     * @param  int[]  $ids
     * @return array<int, float>
     */
    protected function separadosDosProdutos(int $business_id, array $ids): array
    {
        if ($ids === [] || ! \Illuminate\Support\Facades\Schema::hasTable('stock_reservations')) {
            return [];
        }
        $permitidos = auth()->user()->permitted_locations();

        $q = DB::table('stock_reservations as r')
            ->join('variations as v', 'v.id', '=', 'r.variation_id')
            ->where('r.business_id', $business_id)
            ->where('r.status', 'active')
            ->whereIn('r.product_id', $ids)
            ->whereNull('v.deleted_at')
            ->groupBy('r.product_id');
        if ($permitidos != 'all') {
            $q->whereIn('r.location_id', $permitidos);
        }

        $out = [];
        foreach ($q->get(['r.product_id', DB::raw('SUM(r.qty_reserved) as q')]) as $l) {
            $out[(int) $l->product_id] = (float) $l->q;
        }

        return $out;
    }

    /**
     * UC-PIDX-39 (CV2): para cada produto da página, a maior unidade cadastrada como múltiplo da
     * unidade dele (Configurações › Unidades, "múltiplo de outra unidade"), ex.: Rolo = 80 m². É o
     * mesmo mecanismo das subunidades da venda e da compra (`Util::getSubUnits`): unidade com
     * `base_unit_id` = unidade do produto; se o produto restringe as subunidades (`sub_unit_ids`), só
     * as escolhidas valem. Só para empresa com subunidades ligadas (`business.enable_sub_units`), a
     * mesma chave que mostra o campo no cadastro. A tela faz a conta (rolos inteiros + resto) sobre
     * o saldo da linha; aqui só vai o nome e o fator.
     *
     * @param  \Illuminate\Support\Collection  $linhas  linhas da página (com unit_id e sub_unit_ids)
     * @return array<int, array{nome:string, fator:float}>
     */
    protected function embalagensDosProdutos(int $business_id, $linhas): array
    {
        if (! (bool) DB::table('business')->where('id', $business_id)->value('enable_sub_units')) {
            return [];
        }
        $unidades = $linhas->pluck('unit_id')->filter()->map(fn ($u) => (int) $u)->unique()->values()->all();
        if ($unidades === []) {
            return [];
        }
        $multiplos = DB::table('units')
            ->where('business_id', $business_id)
            ->whereIn('base_unit_id', $unidades)
            ->whereNull('deleted_at')
            ->where('base_unit_multiplier', '>', 1)
            ->get(['id', 'actual_name', 'base_unit_id', 'base_unit_multiplier'])
            ->groupBy('base_unit_id');

        $out = [];
        foreach ($linhas as $row) {
            $candidatas = $multiplos[(int) $row->unit_id] ?? collect();
            $restritas = is_array($row->sub_unit_ids) ? array_map('intval', $row->sub_unit_ids) : [];
            if ($restritas !== []) {
                $candidatas = $candidatas->filter(fn ($u) => in_array((int) $u->id, $restritas, true));
            }
            $maior = $candidatas->sortByDesc(fn ($u) => (float) $u->base_unit_multiplier)->first();
            if ($maior !== null) {
                $out[(int) $row->id] = ['nome' => (string) $maior->actual_name, 'fator' => (float) $maior->base_unit_multiplier];
            }
        }

        return $out;
    }

    /**
     * UC-PIDX-40: quantos kits completos dá para vender em cada local, pelo saldo dos componentes, e qual
     * componente limita. É a conta do núcleo para o combo na venda (`ProductUtil::calculateComboQuantity`):
     * por componente que controla estoque, saldo no local ÷ (quantidade no kit × multiplicador da unidade
     * do item); vale o menor, arredondado para baixo. Componente que não controla estoque não limita.
     * Até 2026-11-12 havia uma diferença: lá um componente com saldo zero tinha a conta sobrescrita pelo
     * seguinte (o `0` fazia as vezes de "ainda não calculado"). Corrigido lá pela D-30; aqui zero sempre foi
     * zero, em qualquer ordem. Contas em 4 casas, como a quantidade do estoque.
     *
     * Locais: os do kit (`product_locations`) que o usuário pode ver; kit sem local, todos os que ele vê.
     * null quando nenhum componente controla estoque (não há o que limitar).
     *
     * @param  array<int, array{variation_id:int|string, quantity:int|float|string, unit_id:int|string|null}>  $combo
     * @return list<array{local:string, kits:int, limita:string}>|null
     */
    protected function kitsPorLocal(int $business_id, Product $kit, array $combo): ?array
    {
        $itens = [];
        foreach ($this->productUtil->__getComboProductDetails($combo, $business_id) as $c) {
            $var = $c['variation'];
            if ($var === null || (int) $var->product->enable_stock !== 1) {
                continue;
            }
            $porKit = (int) round((float) $c['quantity'] * (float) $c['multiplier'] * 10000);
            if ($porKit <= 0) {
                continue;
            }
            $itens[] = [
                'variation_id' => (int) $var->id,
                'nome' => $var->product->name . ($var->product->type === 'variable' ? ' - ' . $var->name : ''),
                'por_kit' => $porKit,
            ];
        }
        if ($itens === []) {
            return null;
        }

        $permitidos = auth()->user()->permitted_locations($business_id);
        $doKit = DB::table('product_locations')->where('product_id', $kit->id)->pluck('location_id')->map(fn ($l) => (int) $l)->all();
        $locais = DB::table('business_locations')->where('business_id', $business_id)
            ->when($doKit !== [], fn ($q) => $q->whereIn('id', $doKit))
            ->when($permitidos != 'all', fn ($q) => $q->whereIn('id', $permitidos))
            ->orderBy('name')->get(['id', 'name']);

        $saldos = DB::table('variation_location_details')
            ->whereIn('variation_id', array_column($itens, 'variation_id'))
            ->whereIn('location_id', $locais->pluck('id')->all())
            ->get(['variation_id', 'location_id', 'qty_available'])
            ->mapWithKeys(fn ($r) => [$r->variation_id . ':' . $r->location_id => (int) round((float) $r->qty_available * 10000)]);

        $out = [];
        foreach ($locais as $local) {
            $menor = null;
            $limita = '';
            foreach ($itens as $i) {
                $saldo = max(0, $saldos[$i['variation_id'] . ':' . $local->id] ?? 0);
                $kits = intdiv($saldo, $i['por_kit']);
                if ($menor === null || $kits < $menor) {
                    $menor = $kits;
                    $limita = $i['nome'];
                }
            }
            $out[] = ['local' => (string) $local->name, 'kits' => (int) $menor, 'limita' => $limita];
        }

        return $out;
    }

    protected function requisicoesAbertasDosProdutos(int $business_id, array $ids): ?array
    {
        $u = auth()->user();
        $todas = (bool) $u->can('purchase_requisition.view_all');
        if (! $todas && ! $u->can('purchase_requisition.view_own')) {
            return null;
        }
        if ($ids === []) {
            return [];
        }
        $consulta = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->where('c.business_id', $business_id))
            ->where('t.business_id', $business_id)
            ->where('t.type', 'purchase_requisition')
            ->whereIn('t.status', ['ordered', 'partial'])
            ->whereIn('pl.product_id', $ids);
        if (! $todas) {
            $consulta->where('t.created_by', $u->id);
        }
        $porProduto = [];
        // Ordem crescente: a mais recente de cada produto fica por último e vence.
        foreach ($consulta->orderBy('t.transaction_date')->orderBy('t.id')
            ->get(['pl.product_id', 't.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name']) as $r) {
            $fornecedor = trim((string) ($r->supplier_business_name ?: $r->name));
            $porProduto[(int) $r->product_id] = [
                'id' => (int) $r->id,
                'numero' => (string) $r->ref_no,
                'data' => substr((string) $r->transaction_date, 0, 10),
                'fornecedor' => $fornecedor === '' ? null : $fornecedor,
                'url' => '/purchase-requisition/' . (int) $r->id,
            ];
        }

        return $porProduto;
    }

    /**
     * Margem mínima do orçamento da empresa, em % (UC-FLX-35, Fluxos → regras da venda). O cadastro do
     * produto só avisa quando a % de lucro fica abaixo dela; quem barra é a venda (MargemAbaixoDoMinimo).
     * Null = a empresa não ligou a regra, e o cadastro não avisa nada.
     */
    protected function margemMinimaDaEmpresa(int $business_id): ?float
    {
        return app(\App\Domain\Fsm\Modelos\RegrasDaEmpresa::class)->margemMinima($business_id);
    }

    /**
     * Método da regra de custo da empresa (`medio`, `ultimo` ou `por_insumo`), só quando a regra está
     * gravada, ligada e dispara no Recebido — as mesmas condições em que o recebimento a aplica
     * (AplicarCustoDoRecebimento). Sem o módulo Compras, null.
     */
    protected function metodoDeCustoDaEmpresa(int $business_id): ?string
    {
        if (! app()->bound(\App\Contracts\Compras\CustoDoInsumo::class)) {
            return null;
        }
        $regra = app(\App\Domain\Fsm\Modelos\RegrasDaEmpresa::class)->custoGravado($business_id);
        if ($regra === null || empty($regra['ativo']) || ($regra['params']['etapa'] ?? null) !== 'recebido') {
            return null;
        }

        return (string) ($regra['params']['metodo'] ?? 'medio');
    }

    /**
     * UC-PIDX-32: o método que vale para a variação (o do insumo, quando a regra é "por insumo") e a data
     * da última compra recebida, que é quando o custo mudou pela última vez.
     *
     * @return array{metodo: ?string, ultima_compra_em: ?string}
     */
    protected function metodoDeCustoDaVariacao(int $business_id, int $variationId, string $metodoDaRegra): array
    {
        $custo = app(\App\Contracts\Compras\CustoDoInsumo::class);
        $metodo = $metodoDaRegra === 'por_insumo' ? $custo->metodoDoInsumo($business_id, $variationId) : $metodoDaRegra;
        if ($metodo === null) {
            return ['metodo' => null, 'ultima_compra_em' => null];
        }
        $r = $custo->naData($business_id, $variationId, now(), $metodo);

        return ['metodo' => $metodo, 'ultima_compra_em' => $r['ultima_compra_em'] === null ? null : substr((string) $r['ultima_compra_em'], 0, 10)];
    }

    /**
     * UC-PIDX-28 (UC-FLX-17): preços propostos pela compra recebida que aguardam aprovação. A chave só
     * vai para quem vê o preço de venda (gate da UC-PIDX-03). Só leitura: aprovar e recusar ficam no
     * detalhe da compra (US-COM-028) — a consulta não altera preço (charter, Automation Anti-hooks).
     * O link da compra só vai para quem pode abri-la (`purchase.view`).
     *
     * @return list<array<string, mixed>>
     */
    protected function precosPropostosDoProduto(int $business_id, int $id): array
    {
        if (! app()->bound(\App\Contracts\Compras\PropostasDePreco::class)) {
            return [];
        }
        $abreCompra = (bool) auth()->user()->can('purchase.view');
        $itens = app(\App\Contracts\Compras\PropostasDePreco::class)->pendentesDosProdutos($business_id, [$id])[$id] ?? [];

        return array_map(fn (array $p): array => $p + ['compra_url' => $abreCompra ? '/purchases/' . $p['compra_id'] : null], $itens);
    }

    /**
     * "Abrir no módulo Fiscal" da aba Fiscal (UC-PIDX-25): a Tributação do NfeBrasil, com este produto
     * já escolhido no simulador. Regra decidida por [F] em 2026-10-16: o botão aparece só com o
     * módulo Fiscal no pacote da empresa E para quem tem a permissão de acessar o módulo
     * (`fiscal.access`) — as mesmas duas checagens do menu Fiscal (Modules/Fiscal
     * DataController::modifyAdminMenu), incluindo o atalho do superadmin. Exige também
     * `nfe.tributacao.manage`, a permissão que o simulador cobra: sem ela a tela abriria e
     * recusaria a simulação. null quando qualquer uma falta, ou a rota não existe.
     */
    /**
     * Natureza fiscal do produto (mercadoria · serviço · pendente), decidida pelo contador na
     * Tributação — UC-PEDIT-14 · CU-PROD-19. Vem do módulo fiscal pelo gancho `getModuleData`,
     * sem importar o módulo (app/ não depende de Modules/). Sem o módulo ou sem decisão: null.
     *
     * @return array{natureza: string, codigoServico: string|null, link: string|null}|null
     */
    /** Partes do endereço no estoque que a empresa liga em Configurações (CU-PROD-20, CU-PROD-14). */
    private function enderecoNoEstoque(): array
    {
        return [
            'prateleira' => (bool) session('business.enable_racks'),
            'fileira' => (bool) session('business.enable_row'),
            'posicao' => (bool) session('business.enable_position'),
        ];
    }

    /**
     * Card "Produção" do Editar (CU-PROD-22, decisão [W] opção A): o roteiro que o produto segue, só
     * para ler. `null` quando o card não aparece: empresa sem o módulo Produção no pacote, composição
     * (a OS nasce dos itens) ou serviço decidido pelo contador, como no protótipo.
     *
     * Sem roteiro o produto não vira OS (UC-PCROT-02); a tela diz isso em vez do texto do protótipo,
     * que vale só quando a ADR 0436 item 3 existir. Tier 0: o roteiro é lido só da `$business_id`.
     *
     * @param  array{natureza: string}|null  $naturezaFiscal
     * @return array{roteiro: array{nome: string, etapas: int, ativo: bool}|null, linkRoteiros: ?string}|null
     */
    private function producaoDoProduto(int $business_id, Product $product, ?array $naturezaFiscal): ?array
    {
        if ($product->type === 'combo' || ($naturezaFiscal['natureza'] ?? null) === 'servico') {
            return null;
        }
        if (! app()->bound(\App\Contracts\Producao\RoteiroDoProduto::class)
            || ! $this->moduleUtil->hasThePermissionInSubscription($business_id, 'producao_module')) {
            return null;
        }

        $roteiro = app(\App\Contracts\Producao\RoteiroDoProduto::class)->doProduto($business_id, (int) $product->id);
        $podeAbrir = auth()->user()?->can('producao.access') && \Illuminate\Support\Facades\Route::has('producao.roteiros.index');

        return [
            'roteiro' => $roteiro === null ? null : [
                'nome' => $roteiro['nome'],
                'etapas' => count($roteiro['etapas']),
                'ativo' => $roteiro['ativo'],
            ],
            'linkRoteiros' => $podeAbrir ? route('producao.roteiros.index', [], false) : null,
        ];
    }

    /** UC-PEDIT-44: como os kits desta empresa saem na nota, sem escolha no cadastro. Null = sem o módulo Fiscal. */
    private function kitNaNotaDaEmpresa(int $business_id): ?string
    {
        return app()->bound(\App\Contracts\Fiscal\KitsDaNota::class)
            ? app(\App\Contracts\Fiscal\KitsDaNota::class)->daEmpresa($business_id)
            : null;
    }

    private function naturezaFiscalDoProduto(int $business_id, int $id): ?array
    {
        $respostas = $this->moduleUtil->getModuleData('produto_natureza_fiscal', ['business_id' => $business_id, 'product_id' => $id]);
        // Sem o módulo Fiscal instalado, o gancho nem responde: a natureza não aparece.
        if (! is_array($respostas) || ! array_key_exists('NfeBrasil', $respostas)) {
            return null;
        }
        $dado = $respostas['NfeBrasil'];
        if (! is_array($dado) || empty($dado['natureza'])) {
            // UC-PEDIT-14 (decisão [W] 2026-11-25, "Mercadoria · padrão"): sem decisão do contador o produto
            // é mercadoria, como a emissão faz e a lista mostra (NaturezaFiscalService::naturezas, "sem linha
            // = mercadoria"). O Editar mostra isso marcado como padrão, em vez de não mostrar nada.
            return [
                'natureza' => 'mercadoria',
                'codigoServico' => null,
                'padrao' => true,
                'link' => $this->linkTributacaoDoProduto($business_id, $id),
            ];
        }

        return [
            'natureza' => (string) $dado['natureza'],
            'codigoServico' => isset($dado['codigo_servico']) ? (string) $dado['codigo_servico'] : null,
            'link' => $this->linkTributacaoDoProduto($business_id, $id),
        ];
    }

    /**
     * A empresa emite nota? O teste é ter o módulo Fiscal no pacote, o mesmo que já decidia o botão
     * "Abrir no módulo Fiscal"; o superadmin vale pelo módulo instalado. Decide a aba Fiscal do painel e o "Dados fiscais" do menu
     * da linha (decisão [F] 2026-10-26: muitas empresas vendem sem nota, e aí a aba só atrapalha).
     */
    /**
     * "Método de custo" do formulário React (US-COM-024 · UC-FLX-38): os mesmos dados que o módulo
     * Compras entrega ao formulário Blade pelo gancho `product_form_part`. `null` quando o gancho não
     * devolveu o campo (Compras fora do pacote ou não instalado): a tela não mostra o campo e não o envia.
     * Quem grava é o `after_product_saved` do Compras, igual ao Blade.
     *
     * @param  array<string, mixed>  $module_form_parts
     * @return array{atual: string, empresa: string, editavel: bool}|null
     */
    private function metodoCustoDoFormulario(array $module_form_parts): ?array
    {
        $dados = $module_form_parts['Compras']['template_data'] ?? null;
        if (! is_array($dados) || ! array_key_exists('compras_metodo_custo_atual', $dados)) {
            return null;
        }

        return [
            'atual' => (string) $dados['compras_metodo_custo_atual'],
            'empresa' => (string) ($dados['compras_metodo_custo_empresa'] ?? ''),
            'editavel' => (bool) ($dados['compras_metodo_custo_editavel'] ?? false),
        ];
    }

    /**
     * UC-PCAD-42 · UC-PEDIT-40: os campos do cadastro que dependem da empresa ou de um módulo, nas mesmas
     * condições do Blade: segunda unidade, imagem obrigatória, "não sincronizar com a loja" (WooCommerce no
     * pacote) e modelo do aparelho (Reparos no pacote).
     *
     * @param  array<string, mixed>|null  $ajustes
     * @param  array<string, mixed>  $partes  de `product_form_part`
     * @param  array<string, mixed>  $topo  de `get_product_screen_top_view`
     * @return array{segundaUnidade: bool, imagemObrigatoria: bool, lojaVirtual: bool, modelosDeAparelho: array<int, string>|object|null}
     */
    private function camposOpcionaisDaTela(?array $ajustes, array $partes, array $topo): array
    {
        $modelos = $topo['Repair']['view_data']['device_models'] ?? null;

        return [
            'segundaUnidade' => ! empty($ajustes['enable_secondary_unit']),
            'imagemObrigatoria' => ! empty($ajustes['is_product_image_required']),
            'lojaVirtual' => ! empty($partes['Woocommerce']),
            'modelosDeAparelho' => $modelos !== null ? (object) collect($modelos)->all() : null,
        ];
    }

    private function moduloFiscalNoPacote(int $business_id): bool
    {
        return auth()->user()?->can('superadmin')
            ? (bool) $this->moduleUtil->isModuleInstalled('Fiscal')
            : (bool) $this->moduleUtil->hasThePermissionInSubscription($business_id, 'fiscal_module', 'superadmin_package');
    }

    private function linkTributacaoDoProduto(int $business_id, int $id): ?string
    {
        $usuario = auth()->user();
        if (! $usuario || ! \Illuminate\Support\Facades\Route::has('nfe-brasil.tributacao.index')) {
            return null;
        }
        $superadmin = $usuario->can('superadmin');
        $acessaModulo = $superadmin || $usuario->can('fiscal.access');
        if (! $this->moduloFiscalNoPacote($business_id) || ! $acessaModulo || ! $usuario->can('nfe.tributacao.manage')) {
            return null;
        }

        return route('nfe-brasil.tributacao.index', ['produto' => $id]).'#simulador';
    }

    /**
     * URLs das imagens da variação — `variation_images` da janela "Ver" da Blade
     * (`$variation->media`). Só as da própria empresa (ADR 0093).
     *
     * @return list<string>
     */
    private function imagensDaVariacao(Variation $variacao, int $business_id): array
    {
        return collect($variacao->getRelationValue('media'))
            ->filter(fn ($m) => (int) $m->business_id === $business_id)
            ->map(fn ($m): string => (string) $m->display_url)
            ->values()
            ->all();
    }

    /**
     * Aba "Relatório de estoque" da lista (protótipo `produto-blade.jsx`, vista `lista`,
     * `RelatorioEstoque`; a aba `#product_stock_report` da lista Blade). As linhas são as de
     * Relatórios → Estoque — `ProductUtil::getProductStockDetails` + `linhaDoRelatorioEstoque` —
     * com os filtros que a aba Blade mandava (`product/index.blade.php`, `stock_report_table`):
     * local, categoria, marca, unidade, tipo, situação, "não para venda" e modelo. Tamanho da página
     * em `estoque_por_pagina` (as opções da lista; -1 = todas as linhas), na ordem SKU e local (a da
     * tela de estoque). Os totais não dependem da página. A busca da lista não entra: a aba Blade
     * também não a usava.
     *
     * @param  array<string, mixed>  $f  `filtrosListaProdutos()`
     * @return array<string, mixed>
     */
    protected function buildRelatorioEstoqueDaLista(int $business_id, array $f, int $mfg, bool $recalcular): array
    {
        $entrada = array_filter([
            'location_id' => $f['location_id'],
            'category_id' => $f['category_id'],
            'brand_id' => $f['brand_id'],
            'unit_id' => $f['unit_id'],
            'type' => $f['type'],
            'active_state' => $f['active_state'],
            'repair_model_id' => $f['repair_model_id'],
            // `filtrosDoEstoque` espera a string 'true', como o DataTable mandava.
            'not_for_selling' => $f['not_for_selling'] ? 'true' : null,
        ], fn ($v) => $v !== null && $v !== '');
        $filtros = $this->productUtil->filtrosDoEstoque($entrada, $mfg);
        $verPreco = (bool) auth()->user()->can('access_default_selling_price');
        $verValor = (bool) app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque();

        $consulta = $this->productUtil->getProductStockDetails($business_id, $filtros, 'datatables')
            ->orderBy('variations.sub_sku', 'asc')->orderBy('vld.location_id', 'asc')
            ->toBase();
        // -1 = "Todos": uma página só, do tamanho do relatório (como `buildProdutoListaPaginada`).
        $porPagina = $f['estoque_por_pagina'] === -1
            ? max(1, (clone $consulta)->getCountForPagination())
            : $f['estoque_por_pagina'];
        $pagina = $consulta->paginate($porPagina, ['*'], 'estoque_pagina', $f['estoque_pagina']);

        return [
            'linhas' => collect($pagina->items())
                ->map(fn (\stdClass $r): array => $this->productUtil->linhaDoRelatorioEstoque($r, $verPreco, $verValor))
                ->values(),
            'totais' => $this->totaisDoRelatorioEstoque($business_id, $filtros, $verValor, $recalcular),
            'mostra_preco' => $verPreco,
            'mostra_valor' => $verValor,
            'paginacao' => [
                'atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(),
                'por_pagina' => $f['estoque_por_pagina'],
            ],
        ];
    }

    /**
     * Rodapé da aba: totais de TODAS as linhas do relatório com os filtros da tela (protótipo:
     * "Totais (todas as N linhas)"; a Blade somava só a página). Soma, linha a linha, o que
     * `linhaDoRelatorioEstoque` devolve — as MESMAS contas da tela de estoque, nenhuma nova. Sem
     * filtro, o "valor pelo custo" daqui é o indicador "Valor em estoque (custo)" do topo
     * (`valorDoEstoquePeloCusto`, decisão [F] 2026-10-10, opção B). Cache de 10 min por empresa,
     * locais permitidos, filtros e permissão de valor; o "Atualizado" refaz a conta.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function totaisDoRelatorioEstoque(int $business_id, array $filtros, bool $verValor, bool $recalcular): array
    {
        $chave = 'produto:lista:estoque-totais:biz:' . $business_id
            . ':loc:' . md5((string) json_encode(auth()->user()->permitted_locations()))
            . ':f:' . md5((string) json_encode($filtros)) . ':v:' . (int) $verValor;
        if ($recalcular) {
            \Illuminate\Support\Facades\Cache::forget($chave);
        }

        return \Illuminate\Support\Facades\Cache::remember($chave, now()->addMinutes(10), function () use ($business_id, $filtros, $verValor) {
            // A soma mora em `ProductUtil::somaDasLinhasDoEstoque` (a mesma dos indicadores do painel de detalhe).
            $t = $this->productUtil->somaDasLinhasDoEstoque(
                $this->productUtil->getProductStockDetails($business_id, $filtros, 'datatables')->toBase()->cursor()
                    ->map(fn (\stdClass $r): array => $this->productUtil->linhaDoRelatorioEstoque($r, false, $verValor)),
                $verValor
            );
            $t['em'] = now()->toIso8601String();

            return $t;
        });
    }

    /** O aviso de estoque baixo olha cada variação, e não a soma do produto (chave `alerta_por_tamanho`, UC-VLOJ-34). */
    private function alertaPorTamanho(int $business_id): bool
    {
        return app(\App\Services\Loja\RegrasDaLoja::class)->ligada($business_id, 'alerta_por_tamanho');
    }

    /**
     * Indicadores do topo da lista (protótipo `produto-blade.jsx`, vista `lista`, `kpi`) sobre o
     * catálogo INTEIRO — como no protótipo, não seguem os filtros da tela.
     *   · contagens: a MESMA consulta da lista (`consultaListaProdutos`) sem filtro — o total é o
     *     mesmo que a lista mostra sem filtro; "abaixo do alerta" é a regra da linha
     *     (`abaixo_do_alerta` em `buildProdutoListaPaginada`): estoque gerenciado, alerta definido e
     *     estoque ≤ alerta;
     *   · valor: ver `valorDoEstoquePeloCusto`. Só para quem pode ver o relatório E o valor do
     *     estoque (`stock_report.view` + `view_product_stock_value`, o gate do `getStockValue`).
     */
    protected function buildProdutoListaKpis(int $business_id, bool $is_woocommerce, bool $recalcular): array
    {
        $contagem = DB::query()
            ->fromSub($this->consultaListaProdutos($business_id, [], $is_woocommerce)->toBase(), 'l')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(l.type = 'variable') as variaveis")
            ->selectRaw("SUM(l.type = 'combo') as composicoes")
            ->selectRaw('SUM(l.is_inactive = 1) as inativos')
            ->selectRaw('SUM(l.enable_stock = 1 AND l.alert_quantity IS NOT NULL AND COALESCE(l.current_stock, 0) <= l.alert_quantity) as abaixo_do_alerta')
            ->first();

        // UC-VLOJ-34: por tamanho, o número é o das linhas que o filtro devolve (a mesma consulta).
        $abaixo = $this->alertaPorTamanho($business_id)
            ? DB::query()->fromSub($this->consultaListaProdutos($business_id, ['abaixo_do_alerta' => true], $is_woocommerce)->toBase(), 'a')->count()
            : (int) ($contagem->abaixo_do_alerta ?? 0);

        $podeVerValor = auth()->user()->can('stock_report.view') && app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veValorDoEstoque();
        $valor = $podeVerValor ? $this->valorDoEstoquePeloCusto($business_id, $recalcular) : null;

        return [
            'total' => (int) ($contagem->total ?? 0),
            'variaveis' => (int) ($contagem->variaveis ?? 0),
            'composicoes' => (int) ($contagem->composicoes ?? 0),
            'abaixo_do_alerta' => $abaixo,
            'inativos' => (int) ($contagem->inativos ?? 0),
            'valor_custo' => $valor === null ? null : $valor['valor'],
            'valor_calculado_em' => $valor === null ? null : $valor['em'],
        ];
    }

    /**
     * "Valor em estoque (custo)" = o total da coluna `stock_price` ("valor pelo preço de compra")
     * do relatório de estoque (`ProductUtil::getProductStockDetails`), todas as linhas e sem
     * filtros — o mesmo número que a aba "Relatório de estoque" soma. Decisão [F] 2026-10-10
     * (opção "B"; a opção "A" seria o `getOpeningClosingStock` do topo de Relatórios → Estoque,
     * que conta outro conjunto de compras e dá ~0,1% de diferença).
     *
     * A expressão NÃO é reescrita: usa-se a própria coluna `stock_price` da consulta do relatório,
     * só sem as outras subconsultas (vendido/transferido/ajustado), e soma-se no banco. Prova em
     * produção (biz 1, 2026-10-10): igual à soma linha a linha da consulta completa, diferença 0.
     * Cache de 10 minutos por empresa + locais permitidos (a consulta do relatório já filtra pelos
     * locais do usuário): numa empresa com ~12 mil linhas a conta é cara. O botão "Atualizado"
     * da tela manda `X-Produto-Recalcular: 1` e refaz a conta.
     */
    protected function valorDoEstoquePeloCusto(int $business_id, bool $recalcular): array
    {
        $chave = 'produto:lista:valor-estoque-custo:biz:' . $business_id
            . ':loc:' . md5((string) json_encode(auth()->user()->permitted_locations()));
        if ($recalcular) {
            \Illuminate\Support\Facades\Cache::forget($chave);
        }

        return \Illuminate\Support\Facades\Cache::remember($chave, now()->addMinutes(10), function () use ($business_id) {
            $base = $this->productUtil
                ->getProductStockDetails($business_id, ['not_for_selling' => 0, 'show_manufacturing_data' => 0], 'datatables')
                ->toBase();
            $gramatica = DB::getQueryGrammar();
            $coluna = collect($base->columns)->first(function ($c) use ($gramatica) {
                return $c instanceof \Illuminate\Database\Query\Expression
                    && preg_match('/\bas stock_price\s*$/', (string) $c->getValue($gramatica)) === 1;
            });
            if ($coluna === null) {
                throw new \LogicException('A coluna stock_price saiu do relatório de estoque (ProductUtil::getProductStockDetails).');
            }
            $base->columns = [$coluna];

            return [
                'valor' => (float) DB::query()->fromSub($base, 'e')->sum('e.stock_price'),
                'em' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * "Exportar filtrados" da lista (protótipo `produto-blade.jsx`, rodapé, `exportarCsv`): as MESMAS
     * linhas da lista — `buildProdutoListaPaginada` com os filtros, a busca e a ordem da tela, todas
     * as páginas — em CSV para o Excel brasileiro (`;`, vírgula decimal, UTF-8 com BOM). Preço de
     * compra e de venda só com a permissão: sem ela a COLUNA não existe, como na lista. Nenhuma conta
     * nova — sai o que a linha da lista já traz.
     *
     * @param  array<string, mixed>  $f  `filtrosListaProdutos()`
     */
    protected function exportarListaCsv(int $business_id, array $f, bool $podeVerCusto, bool $podeVerPreco, bool $is_woocommerce, bool $temAliquota = true): \Illuminate\Http\Response
    {
        $linhas = $this->buildProdutoListaPaginada($business_id, array_merge($f, ['per_page' => -1, 'page' => 1]), $podeVerCusto, $podeVerPreco, $is_woocommerce)['data'];
        $rotulos = array_filter($this->rotulosCamposProduto());
        $tipos = ['single' => 'Único', 'variable' => 'Variável', 'combo' => 'Composição'];
        $dinheiro = fn ($v) => $v === null ? '' : number_format((float) $v, 2, ',', '');
        $quantidade = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, ',', ''), '0'), ',');

        // A coluna Imposto segue a da lista: só em empresa com alíquota cadastrada (decisão [F]
        // 2026-10-26). Sem ela a coluna sairia vazia em todas as linhas.
        $cabecalho = array_merge(['Produto', 'SKU', 'Tipo', 'Categoria', 'Subcategoria', 'Marca', 'Unidade'],
            $temAliquota ? ['Imposto'] : [],
            ['Locais', 'Estoque atual', 'Quantidade de alerta', 'Situação', 'Não para venda']);
        if ($podeVerCusto) {
            array_push($cabecalho, 'Preço de compra (mín.)', 'Preço de compra (máx.)');
        }
        if ($podeVerPreco) {
            array_push($cabecalho, 'Preço de venda (mín.)', 'Preço de venda (máx.)');
        }
        foreach ($rotulos as $rotulo) {
            $cabecalho[] = (string) $rotulo;
        }

        // Montado em memória (e não em stream): `index()` declara Illuminate\Http\Response.
        $saida = fopen('php://temp', 'r+');
        if ($saida === false) {
            abort(500, 'Não foi possível montar o arquivo.');
        }
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, $cabecalho, ';', '"', '');
        foreach ($linhas as $l) {
            $linha = array_merge([
                (string) $l['nome'], (string) $l['sku'], $tipos[$l['tipo']] ?? (string) $l['tipo'],
                (string) ($l['categoria'] ?? ''), (string) ($l['subcategoria'] ?? ''), (string) ($l['marca'] ?? ''),
                (string) ($l['unidade'] ?? ''),
            ], $temAliquota ? [(string) ($l['imposto'] ?? '')] : [], [
                implode(', ', $l['locais']),
                $l['controla_estoque'] ? $quantidade($l['estoque']) : '', $quantidade($l['alerta']),
                $l['inativo'] ? 'Inativo' : 'Ativo', $l['nao_para_venda'] ? 'Sim' : 'Não',
            ]);
            if ($podeVerCusto) {
                array_push($linha, $dinheiro($l['compra_min'] ?? null), $dinheiro($l['compra_max'] ?? null));
            }
            if ($podeVerPreco) {
                array_push($linha, $dinheiro($l['venda_min'] ?? null), $dinheiro($l['venda_max'] ?? null));
            }
            foreach (array_keys($rotulos) as $i) {
                $linha[] = (string) ($l['campos'][$i] ?? '');
            }
            fputcsv($saida, $linha, ';', '"', '');
        }
        rewind($saida);
        $conteudo = (string) stream_get_contents($saida);
        fclose($saida);

        return response($conteudo, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="produtos-' . now()->format('Y-m-d-His') . '.csv"',
        ]);
    }

    /**
     * Página da lista React: `consultaListaProdutos` + busca + ordenação + paginação no servidor,
     * no formato do paginador do Laravel.
     * Preço de compra/venda só viaja para quem pode vê-los (mesmo gate do Blade e do UC-PIDX-03):
     * sem a permissão a CHAVE não existe na linha, e a coluna também não ordena.
     */
    protected function buildProdutoListaPaginada(int $business_id, array $f, bool $podeVerCusto, bool $podeVerPreco, bool $is_woocommerce): array
    {
        $query = $this->consultaListaProdutos($business_id, $f, $is_woocommerce)
            ->with('product_locations')
            ->withCount('variations')
            ->addSelect('units.short_name as unidade_curta', 'products.enable_sr_no', 'products.unit_id', 'products.sub_unit_ids');
        $this->aplicarBuscaListaProdutos($query, $f['q']);

        $ordenaveis = [
            'produto' => 'products.name',
            'estoque' => 'current_stock',
            'tipo' => 'products.type',
            'categoria' => 'c1.name',
            'marca' => 'brands.name',
            'imposto' => 'tax_rates.name',
            'sku' => 'products.sku',
        ];
        if ($podeVerCusto) {
            $ordenaveis['compra'] = 'max_purchase_price';
        }
        if ($podeVerPreco) {
            $ordenaveis['venda'] = 'max_price';
        }
        $coluna = $ordenaveis[$f['sort']] ?? 'products.name';
        $query->orderBy($coluna, $f['dir']);
        if ($coluna !== 'products.name') {
            $query->orderBy('products.name');
        }
        $query->orderBy('products.id');

        $porPagina = $f['per_page'] === -1
            ? max(1, (clone $query)->toBase()->getCountForPagination())
            : $f['per_page'];
        // Conta só os produtos: sem os preços e o saldo de cada um, a contagem de 50 mil itens cai de 1,4 s para 0,4 s.
        // O filtro que compara o saldo (HAVING) precisa das somas, e aí a contagem é a inteira.
        $contagem = (clone $query)->toBase();
        $total = (empty($contagem->havings) ? $contagem->select('products.id') : $contagem)->getCountForPagination();
        $pagina = $query->paginate($porPagina, ['*'], 'page', $f['page'], $total)->withQueryString();

        // UC-PIDX-28 (UC-FLX-17): preços propostos pela compra recebida, aguardando aprovação, numa
        // consulta só para a página. Só para quem vê o preço de venda; sem o módulo Compras, nada.
        $propostas = $podeVerPreco && app()->bound(\App\Contracts\Compras\PropostasDePreco::class)
            ? app(\App\Contracts\Compras\PropostasDePreco::class)->pendentesDosProdutos(
                $business_id,
                array_values(array_map('intval', $pagina->getCollection()->pluck('id')->all()))
            )
            : [];

        $idsDaPagina = array_values(array_map('intval', $pagina->getCollection()->pluck('id')->all()));
        // UC-PIDX-58: quantos avisos "a conferir" em aberto cada produto da página tem.
        $aConferir = \App\Domain\Produto\Conferencias::pendentesPorProduto($business_id, $idsDaPagina);
        // UC-PIDX-30: requisição de compra aberta (sem permissão de ver requisições a chave não vem).
        $requisicoes = $this->requisicoesAbertasDosProdutos($business_id, $idsDaPagina);

        // UC-PIDX-31: natureza fiscal (sem o módulo Fiscal a chave não vem).
        $naturezas = app()->bound(\App\Contracts\Fiscal\NaturezaDoProduto::class)
            ? app(\App\Contracts\Fiscal\NaturezaDoProduto::class)->dosProdutos($business_id, $idsDaPagina)
            : null;

        // UC-PIDX-37 (D7): saldo de cada variação dos produtos variáveis que controlam estoque.
        $saldosDasVariacoes = $this->saldosDasVariacoes(
            array_values(array_map('intval', $pagina->getCollection()
                ->filter(fn ($r) => $r->type === 'variable' && (bool) $r->enable_stock)
                ->pluck('id')->all()))
        );

        // UC-PIDX-38 (D5 · CV4): quanto do saldo está separado por reserva ativa.
        $separados = $this->separadosDosProdutos(
            $business_id,
            array_values(array_map('intval', $pagina->getCollection()
                ->filter(fn ($r) => (bool) $r->enable_stock)
                ->pluck('id')->all()))
        );

        // UC-PIDX-39 (CV2): a unidade maior em que o material também é contado (ex.: Rolo = 80 m²).
        $embalagens = $this->embalagensDosProdutos($business_id, $pagina->getCollection());

        $porTamanho = $this->alertaPorTamanho($business_id); // UC-VLOJ-34
        $pagina->through(function ($row) use ($porTamanho, $podeVerCusto, $podeVerPreco, $is_woocommerce, $propostas, $requisicoes, $naturezas, $saldosDasVariacoes, $separados, $embalagens, $aConferir) {
            $controla = (bool) $row->enable_stock;
            $estoque = $controla ? (float) ($row->current_stock ?? 0) : null;
            $alerta = $row->alert_quantity === null ? null : (float) $row->alert_quantity;
            $anexo = $row->media->first();

            $linha = [
                'id' => (int) $row->id,
                'nome' => (string) $row->product,
                'sku' => (string) ($row->sku ?? ''),
                'tipo' => (string) $row->type,
                'categoria' => $row->category,
                'subcategoria' => $row->sub_category,
                'unidade' => $row->unit,
                'unidade_curta' => $row->unidade_curta,
                'marca' => $row->brand,
                'imposto' => $row->tax,
                // Sem foto vai null (a coluna mostra o marcador "IMG" do protótipo), não a imagem
                // genérica do acessor `image_url` — UC-PIDX-22.
                'imagem' => empty($row->image) ? null : $row->image_url,
                'controla_estoque' => $controla,
                'estoque' => $estoque,
                'alerta' => $alerta,
                'abaixo_do_alerta' => $estoque !== null && $alerta !== null && $estoque <= $alerta,
                'inativo' => (bool) $row->is_inactive,
                // UC-PIDX-45: excluído (AR-PROD-022) — a linha oferece "Restaurar".
                'excluido' => $row->deleted_at !== null,
                'nao_para_venda' => (bool) $row->not_for_selling,
                'serie' => (bool) $row->enable_sr_no,
                'locais' => $row->product_locations->pluck('name')->values()->all(),
                'variacoes' => (int) $row->variations_count,
                'campos' => [
                    1 => $row->product_custom_field1, 2 => $row->product_custom_field2,
                    3 => $row->product_custom_field3, 4 => $row->product_custom_field4,
                    5 => $row->product_custom_field5, 6 => $row->product_custom_field6,
                    7 => $row->product_custom_field7,
                ],
                'anexo' => $anexo ? ['url' => $anexo->display_url, 'nome' => $anexo->display_name] : null,
            ];
            if ($is_woocommerce) {
                $linha['woocommerce_sync'] = ! $row->woocommerce_disable_sync;
            }
            if (isset($saldosDasVariacoes[(int) $row->id])) {
                $linha['saldo_variacoes'] = $saldosDasVariacoes[(int) $row->id];
                if ($porTamanho && $alerta !== null) {
                    $linha['tamanhos_no_alerta'] = array_values(array_filter($linha['saldo_variacoes'], fn (array $v): bool => $v['saldo'] <= $alerta));
                    $linha['abaixo_do_alerta'] = $linha['tamanhos_no_alerta'] !== [];
                }
            }
            if ($estoque !== null && isset($embalagens[(int) $row->id])) {
                $linha['embalagem'] = $embalagens[(int) $row->id];
            }
            if ($estoque !== null && ($separados[(int) $row->id] ?? 0.0) > 0) {
                $linha['separado'] = $separados[(int) $row->id];
                $linha['livre'] = $estoque - $separados[(int) $row->id];
            }
            if ($requisicoes !== null) {
                $linha['requisicao'] = $requisicoes[(int) $row->id] ?? null;
            }
            if ($naturezas !== null) {
                $linha['natureza_fiscal'] = $naturezas[(int) $row->id]['natureza'] ?? 'mercadoria';
            }
            if (isset($aConferir[(int) $row->id])) {
                $linha['a_conferir'] = $aConferir[(int) $row->id];
            }
            if ($podeVerCusto) {
                $linha['compra_min'] = (float) $row->min_purchase_price;
                $linha['compra_max'] = (float) $row->max_purchase_price;
            }
            if ($podeVerPreco) {
                $linha['venda_min'] = (float) $row->min_price;
                $linha['venda_max'] = (float) $row->max_price;
                $pendentes = $propostas[(int) $row->id] ?? [];
                $linha['preco_proposto'] = $pendentes === []
                    ? null
                    : ['quantidade' => count($pendentes), 'preco' => count($pendentes) === 1 ? $pendentes[0]['preco_proposto'] : null];
            }

            return $linha;
        });

        // Formato do paginador do Laravel (data, total, current_page, last_page, from, to, links)
        // — o `PaginatorShape` que o `shared/DataTable` consome. `per_page` devolve o que foi
        // pedido (-1 = todas), não o tamanho interno usado pra trazer tudo numa página.
        return array_merge($pagina->toArray(), ['per_page' => $f['per_page']]);
    }

    /**
     * Opções dos filtros — as MESMAS listas que o `index()` já monta para o Blade (categorias,
     * marcas, unidades, impostos, locais com "Nenhum") e o filtro de módulo "Modelo do
     * dispositivo", que só existe quando a assistência técnica está ligada na empresa
     * (`Repair\DataController::get_filters_for_list_product_screen`).
     */
    protected function buildProdutoListaOpcoes($categories, $brands, $units, $taxes, $business_locations, $pos_module_data): array
    {
        $lista = function ($fonte) {
            $out = [];
            foreach (collect($fonte)->all() as $id => $nome) {
                $out[] = ['id' => (string) $id, 'nome' => (string) $nome];
            }

            return $out;
        };

        $modelos = null;
        foreach ((array) $pos_module_data as $dado) {
            if (is_array($dado) && isset($dado['view_data']['device_models'])) {
                $modelos = $lista($dado['view_data']['device_models']);
            }
        }

        return [
            'categorias' => $lista($categories),
            'marcas' => $lista($brands),
            'unidades' => $lista($units),
            'impostos' => $lista($taxes),
            'locais' => $lista($business_locations),
            'modelos_dispositivo' => $modelos,
        ];
    }

    /**
     * Rótulos dos campos personalizados de produto definidos pela empresa
     * (Configurações → rótulos). No Blade a coluna só aparece quando o rótulo existe.
     */
    protected function rotulosCamposProduto(): array
    {
        $rotulos = json_decode((string) request()->session()->get('business.custom_labels'), true);
        $produto = is_array($rotulos) && isset($rotulos['product']) && is_array($rotulos['product']) ? $rotulos['product'] : [];
        $out = [];
        for ($i = 1; $i <= 7; $i++) {
            $out[$i] = ! empty($produto['custom_field_' . $i]) ? (string) $produto['custom_field_' . $i] : null;
        }

        return $out;
    }

    /**
     * UC-PCAD-25 · UC-PEDIT-25: as subcategorias de cada categoria da empresa, para a tela trocar a
     * lista quando a categoria muda (o Blade pede uma a uma em `/products/get_sub_categories`). Vazio
     * quando a empresa não usa categoria ou subcategoria, como o Blade esconde o campo.
     *
     * @return object  categoria => {subcategoria => nome}
     */
    protected function subcategoriasPorCategoria(int $business_id): object
    {
        if (! (session('business.enable_category') && session('business.enable_sub_category'))) {
            return (object) [];
        }
        $mapa = [];
        $subs = Category::where('business_id', $business_id)
            ->whereNotNull('parent_id')->where('parent_id', '!=', 0)
            ->orderBy('name')->get(['id', 'name', 'parent_id']);
        foreach ($subs as $c) {
            $mapa[(int) $c->parent_id][(int) $c->id] = (string) $c->name;
        }

        return (object) array_map(fn (array $l) => (object) $l, $mapa);
    }

    /**
     * UC-PCAD-32: os modelos de variação da empresa (Cadastros → Variações), cada um com os valores,
     * em ordem de nome. É a lista que a grade do Novo produto oferece; o Blade lê a mesma tabela.
     *
     * @return list<array{id: int, nome: string, valores: list<array{id: int, nome: string}>}>
     */
    protected function modelosDeVariacao(int $business_id): array
    {
        return VariationTemplate::where('business_id', $business_id)
            ->with(['values' => fn ($q) => $q->orderBy('id')])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($m) => [
                'id' => (int) $m->id,
                'nome' => (string) $m->name,
                'valores' => $m->values->map(fn ($v) => ['id' => (int) $v->id, 'nome' => (string) $v->name])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * UC-PCAD-35 · UC-PEDIT-38 · UC-PQCK-02 [T0] (ADR 0093): o produto só se liga a cadastro da empresa
     * da sessão. Chamado ANTES do `try` de store(), update() e saveQuickProduct(): o `catch (\Exception)`
     * deles engoliria a ValidationException. Vazio é "sem vínculo" e passa. No Editar (`$atual`) só se
     * confere o que mudou, como no SKU: vínculo antigo já gravado não impede de editar o resto.
     */
    private function recusarVinculoDeOutraEmpresa(Request $request, int $business_id, ?Product $atual = null): void
    {
        $erros = [];
        foreach (self::VINCULOS_DA_EMPRESA as $campo => [$tabela, $mensagem]) {
            $valor = $request->input($campo);
            $id = is_scalar($valor) ? (int) $valor : 0;
            // Texto no lugar do id ("abc") não é "sem vínculo": o id 0 não existe, então é recusado.
            if (! empty($valor) && ($id === 0 || $id !== (int) $atual?->getAttribute($campo)) && $this->temIdDeOutraEmpresa($tabela, [$id], $business_id)) {
                $erros[$campo] = $mensagem;
            }
        }

        $locais = $this->idsNovos($request->input('product_locations'), $atual?->product_locations()->pluck('business_locations.id')->all());
        if ($this->temIdDeOutraEmpresa('business_locations', $locais, $business_id)) {
            $erros['product_locations'] = self::MSG_LOCAL_DE_OUTRA_EMPRESA;
        }
        $subUnidades = $this->idsNovos($request->input('sub_unit_ids'), $atual?->sub_unit_ids);
        if ($this->temIdDeOutraEmpresa('units', $subUnidades, $business_id)) {
            $erros['sub_unit_ids'] = 'Uma das sub-unidades escolhidas não é desta empresa.';
        }

        if (($atual->type ?? $request->input('type')) === 'combo') {
            $variacaoDoKit = $atual === null ? null : Variation::where('product_id', $atual->id)->find((int) $request->input('combo_variation_id'));
            if ($atual !== null && $request->filled('combo_variation_id') && $variacaoDoKit === null) {
                $erros['combo_variation_id'] = 'Os preços enviados não são deste kit. Abra o produto de novo e salve outra vez.';
            }
            $itens = $this->idsNovos($request->input('composition_variation_id'), array_column($variacaoDoKit->combo_variations ?? [], 'variation_id'));
            $daEmpresa = Variation::join('products', 'variations.product_id', '=', 'products.id')
                ->where('products.business_id', $business_id)->whereIn('variations.id', $itens)->count();
            if ($daEmpresa !== count($itens)) {
                $erros['composition_variation_id'] = 'Um dos itens do kit não é desta empresa.';
            }
            $unidades = array_filter($this->idsNovos($request->input('unit'), array_column($variacaoDoKit->combo_variations ?? [], 'unit_id')));
            if ($this->temIdDeOutraEmpresa('units', array_values($unidades), $business_id)) {
                $erros['unit'] = 'A unidade de um dos itens do kit não é desta empresa.';
            }
        }
        if (($atual->type ?? $request->input('type')) === 'variable' && ($erroDaGrade = $this->erroDeModeloDeVariacao($request, $business_id)) !== null) {
            $erros['product_variation'] = $erroDaGrade;
        }

        if ($erros !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }
    }

    /** UC-PCAD-31 · UC-PEDIT-39: nome e unidade são obrigatórios no Novo e no Editar, com a mesma mensagem. */
    private function exigirNomeEUnidade(Request $request): void
    {
        $faltando = array_filter([
            'name' => trim((string) $request->input('name')) === '' ? 'Informe o nome do produto.' : null,
            'unit_id' => (int) $request->input('unit_id') <= 0 ? 'Escolha a unidade.' : null,
        ]);
        if ($faltando !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($faltando);
        }
    }

    /**
     * UC-PCAD-36 · UC-PEDIT-39: o que não cabe na coluna. A conexão não é estrita, então o banco cortaria
     * o nome e trocaria 100 dias por 99,99 sem avisar (`varchar(191)` e `decimal(4,2)`).
     */
    private function validarTamanhos(Request $request): void
    {
        $request->validate(
            ['name' => ['nullable', 'max:191'], 'sku' => ['nullable', 'max:191']],
            ['name.max' => 'O nome do produto vai até 191 letras.', 'sku.max' => 'O SKU vai até 191 letras.'],
        );
        if (! $request->filled('expiry_period') || ! $request->filled('expiry_period_type')) {
            return;
        }
        $validade = $this->productUtil->num_uf($request->input('expiry_period'));
        if ($validade < 0 || $validade > 99.99) {
            throw \Illuminate\Validation\ValidationException::withMessages(['expiry_period' => $request->input('expiry_period_type') === 'days'
                ? 'A validade em dias vai de 0 a 99,99. Para um prazo maior, use meses.'
                : 'A validade em meses vai de 0 a 99,99.']);
        }
    }

    /**
     * UC-PCAD-36 · UC-PEDIT-39 [V0]: preço de compra e de venda não é negativo, no simples, no kit e em
     * cada linha da grade (Novo, Editar React e Blade). O lucro % pode ser: é a venda abaixo do custo.
     */
    private function recusarPrecoNegativo(Request $request): void
    {
        $compra = ['single_dpp', 'single_dpp_inc_tax', 'item_level_purchase_price_total', 'purchase_price_inc_tax'];
        $venda = ['single_dsp', 'single_dsp_inc_tax', 'selling_price', 'selling_price_inc_tax'];
        $negativo = fn (mixed $valor): bool => is_scalar($valor) && $this->productUtil->num_uf($valor) < 0;
        $erros = [];
        foreach ([...$compra, ...$venda] as $campo) {
            if ($negativo($request->input($campo))) {
                $erros[$campo] = in_array($campo, $compra, true) ? 'O preço de compra não pode ser negativo.' : 'O preço de venda não pode ser negativo.';
            }
        }
        $naGrade = ['dpp', 'dpp_inc_tax', 'dsp', 'dsp_inc_tax', 'default_purchase_price', 'default_sell_price', 'sell_price_inc_tax'];
        $grade = \Illuminate\Support\Arr::dot($request->only(['product_variation', 'product_variation_edit', 'variacoes_editadas']));
        foreach ($grade as $caminho => $valor) {
            if (in_array(\Illuminate\Support\Str::afterLast((string) $caminho, '.'), $naGrade, true) && $negativo($valor)) {
                $erros['product_variation'] = 'Os preços das variações não podem ser negativos.';
            }
            if (str_contains((string) $caminho, '.group_prices.') && $negativo($valor)) {
                $erros['group_prices'] = 'O preço da tabela de preço não pode ser negativo.';
            }
        }
        if ($erros !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }
    }

    /**
     * UC-PBULK-07 [T0] · UC-PBULK-08 [V0]: confere o lote inteiro antes de gravar, com as mesmas regras do
     * Editar. Devolve a primeira recusa com o nome do produto, ou null. Produto de outra empresa ou excluído
     * não é conferido aqui: o bulkUpdate já trata os dois.
     */
    private function recusaDoLote(mixed $lote, int $business_id): ?string
    {
        $lote = is_array($lote) ? $lote : [];
        $produtos = Product::where('business_id', $business_id)->whereIn('id', array_keys($lote))->whereNull('deleted_at')->get();
        foreach ($produtos as $produto) {
            $dados = (array) $lote[$produto->id];
            $linha = new Request(['variacoes_editadas' => $dados['variations'] ?? []] + $dados + ['product_locations' => $dados['locais_novos'] ?? []]);
            try {
                $this->recusarVinculoDeOutraEmpresa($linha, $business_id, $produto);
                $this->recusarPrecoNegativo($linha);
            } catch (\Illuminate\Validation\ValidationException $e) {
                return $produto->name . ': ' . $e->validator->errors()->first();
            }
            foreach ((array) ($dados['variations'] ?? []) as $precos) {
                // Só a margem veio: abaixo de -100% a venda calculada por ela seria negativa.
                if (is_array($precos) && isset($precos['profit_percent']) && ! isset($precos['default_sell_price']) && $this->productUtil->num_uf($precos['profit_percent']) < -100) {
                    return $produto->name . ': O preço de venda não pode ser negativo.';
                }
            }
            // O imposto entra na conta do preço: aqui nem o antigo de outra empresa passa.
            $imposto = (int) $linha->input('tax');
            if ($imposto > 0 && $this->temIdDeOutraEmpresa('tax_rates', [$imposto], $business_id)) {
                return $produto->name . ': ' . self::VINCULOS_DA_EMPRESA['tax'][1];
            }
        }

        return null;
    }

    /**
     * UC-PBULK-10 [V0]: a edição em massa Blade mostra o preço arredondado e devolve todos os campos. O que
     * volta igual ao que foi mostrado não foi mexido: fica o gravado, com as quatro casas.
     */
    private function precoDaTela(mixed $enviado, mixed $gravado): float
    {
        $preco = (float) $this->productUtil->num_uf($enviado);
        $mostrado = round((float) $gravado, (int) session('business.currency_precision', 2));

        return abs($preco - $mostrado) < 0.00001 ? (float) $gravado : $preco;
    }

    /**
     * UC-PBULK-09 · UC-PBULK-13 [V0]: os preços da edição em massa React. Só vem no envio o que a pessoa mexeu; o que
     * não veio fica como está. Da compra vem um dos dois (sem ou com imposto); da venda vem um dos três (% de lucro,
     * sem ou com imposto) e os outros são refeitos a partir dele. Mudar só a compra mantém a venda e refaz a margem.
     * Trocar só o imposto mantém os preços sem imposto e refaz os com imposto, como no Blade e no Editar.
     */
    private function aplicarPrecosMexidos(Variation $variation, array $mexidos, mixed $imposto, bool $imposto_mudou, int $business_id): void
    {
        $veio = fn (string $campo): ?float => isset($mexidos[$campo]) && $mexidos[$campo] !== '' ? (float) $this->productUtil->num_uf($mexidos[$campo]) : null;
        $aliquota = empty($imposto) ? 0 : (float) (TaxRate::where('business_id', $business_id)->find($imposto)->amount ?? 0);
        $comImposto = fn (float $valor): float => (float) $this->productUtil->calc_percentage($valor, $aliquota, $valor);
        $semImposto = fn (float $valor): float => round((float) $this->productUtil->calc_percentage_base($valor, $aliquota), 4);

        [$compra, $compra_com] = [$veio('default_purchase_price'), $veio('dpp_inc_tax')];
        if ($compra_com !== null) {
            $variation->dpp_inc_tax = $compra_com;
            $variation->default_purchase_price = $semImposto($compra_com);
        } elseif ($compra !== null) {
            $variation->default_purchase_price = $compra;
            $variation->dpp_inc_tax = $comImposto($compra);
        } elseif ($imposto_mudou) {
            $variation->dpp_inc_tax = $comImposto((float) $variation->default_purchase_price);
        }

        [$margem, $venda, $venda_com] = [$veio('profit_percent'), $veio('default_sell_price'), $veio('sell_price_inc_tax')];
        if ($venda_com !== null) {
            $variation->sell_price_inc_tax = $venda_com;
            $variation->default_sell_price = $semImposto($venda_com);
        } elseif ($venda !== null || $margem !== null) {
            $custo = (float) $variation->default_purchase_price;
            $variation->default_sell_price = $venda ?? round((float) $this->productUtil->calc_percentage($custo, $margem, $custo), 4);
            $variation->sell_price_inc_tax = $comImposto((float) $variation->default_sell_price);
        } elseif ($imposto_mudou) {
            $variation->sell_price_inc_tax = $comImposto((float) $variation->default_sell_price);
        }

        if ($margem !== null && $venda === null && $venda_com === null) {
            $variation->profit_percent = $margem;
        } elseif (array_filter([$compra, $compra_com, $venda, $venda_com], fn ($v) => $v !== null) !== []) {
            $variation->profit_percent = $this->productUtil->get_percent((float) $variation->default_purchase_price, (float) $variation->default_sell_price);
        }
    }

    /**
     * UC-PBULK-12: o que a edição em massa React mostra de um produto. Os preços vão como estão gravados; quem arredonda
     * é a tela, que só devolve o que a pessoa mexeu.
     */
    private function produtoDoLote(Product $p): array
    {
        $semCusto = app(ProdutoSemCusto::class); // UC-EST-92
        $esconde = $semCusto->esconde((int) $p->business_id);

        return [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'sku' => (string) ($p->sku ?? ''),
            'type' => (string) $p->type,
            'categoryId' => $p->category_id,
            'subCategoryId' => $p->sub_category_id,
            'brandId' => $p->brand_id,
            'tax' => $p->tax,
            'productLocations' => $p->product_locations->pluck('id')->all(),
            'variations' => $p->variations->map(fn ($v) => ($esconde ? $semCusto->semCusto(...) : fn (array $l) => $l)([
                'id' => (int) $v->id,
                'name' => $p->type === 'variable' ? trim(($v->product_variation->name ?? '').' - '.$v->name, ' -') : (string) $v->name,
                'subSku' => (string) ($v->sub_sku ?? ''),
                'defaultPurchasePrice' => (float) ($v->default_purchase_price ?? 0),
                'purchasePriceIncTax' => (float) ($v->dpp_inc_tax ?? 0),
                'profitPercent' => (float) ($v->profit_percent ?? 0),
                'defaultSellPrice' => (float) ($v->sell_price_inc_tax ?? 0),
                'sellPriceExcTax' => (float) ($v->default_sell_price ?? 0),
                // Tabela sem preço não vem: na tela o campo fica vazio, e não 0.
                'groupPrices' => (object) $v->group_prices->mapWithKeys(fn ($g) => [(int) $g->price_group_id => ['valor' => (float) $g->price_inc_tax, 'tipo' => (string) ($g->price_type ?? 'fixed')]])->all(),
            ]))->values()->all(),
        ];
    }

    /**
     * UC-PEDIT-39: o sub-SKU mudado na grade do Editar não pode se repetir na grade nem ser de outro
     * produto da empresa. Compara a grade como ela vai ficar, então trocar o SKU de duas linhas passa.
     * O sub-SKU que não mudou não é conferido, como no SKU do produto.
     */
    private function validarSubSkusDaGradeEditada(Request $request, int $business_id, Product $produto): void
    {
        $linhas = $request->input('variacoes_editadas');
        if (! is_array($linhas) || $produto->type !== 'variable') {
            return;
        }
        $gravados = Variation::where('product_id', $produto->id)->pluck('sub_sku', 'id')->map(fn ($sku) => trim((string) $sku))->all();
        $enviados = array_filter(array_map(fn ($linha) => is_array($linha) ? trim((string) ($linha['sub_sku'] ?? '')) : '', array_intersect_key($linhas, $gravados)), fn ($sku) => $sku !== '');
        // Sem diferença de maiúscula, como o banco compara.
        $vezes = array_count_values(array_map('mb_strtolower', array_replace($gravados, $enviados)));
        foreach ($enviados as $id => $sku) {
            if ($sku === $gravados[$id]) {
                continue;
            }
            $erro = match (true) {
                mb_strlen($sku) > 191 => 'O SKU da variação vai até 191 letras.',
                $vezes[mb_strtolower($sku)] > 1 => "O SKU {$sku} aparece em mais de um valor da variação.",
                $this->skuEmUsoNaEmpresa($business_id, $sku, (int) $produto->id) => "O SKU {$sku} já existe em outro produto.",
                default => null,
            };
            if ($erro !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_variation' => $erro]);
            }
        }
    }

    /** UC-PCAD-36: só o SKU em branco é gerado pelo servidor. "0" foi digitado e fica. */
    private function skuEmBranco(mixed $sku): bool
    {
        return trim((string) $sku) === '';
    }

    /**
     * Os ids do envio, sem repetição e sem os que o produto já tem.
     *
     * @return list<int>
     */
    private function idsNovos(mixed $enviados, mixed $gravados): array
    {
        $ids = fn (mixed $lista): array => array_map('intval', array_filter(is_array($lista) ? $lista : [], 'is_scalar'));

        return array_values(array_diff(array_unique($ids($enviados)), $ids($gravados)));
    }

    /** @param  list<int>  $ids */
    private function temIdDeOutraEmpresa(string $tabela, array $ids, int $business_id): bool
    {
        return $ids !== [] && DB::table($tabela)->where('business_id', $business_id)->whereIn('id', $ids)->count() !== count($ids);
    }

    /**
     * UC-PCAD-32 · UC-PEDIT-38 [T0] (ADR 0093): nas variações novas do envio (`product_variation`), o
     * modelo escolhido tem de ser desta empresa e o valor escolhido, desse modelo. Sem modelo passa aqui.
     */
    private function erroDeModeloDeVariacao(Request $request, int $business_id): ?string
    {
        $linhas = $request->input('product_variation');
        foreach (array_filter(is_array($linhas) ? $linhas : [], 'is_array') as $linha) {
            $modelo = (int) ($linha['variation_template_id'] ?? 0);
            if ($modelo <= 0) {
                continue;
            }
            if ($this->temIdDeOutraEmpresa('variation_templates', [$modelo], $business_id)) {
                return 'O modelo de variação não pertence a este negócio.';
            }
            $valores = is_array($linha['variations'] ?? null) ? $linha['variations'] : [];
            foreach (array_filter($valores, 'is_array') as $valor) {
                $idValor = (int) ($valor['variation_value_id'] ?? 0);
                if ($idValor > 0 && ! \App\VariationValueTemplate::where('id', $idValor)->where('variation_template_id', $modelo)->exists()) {
                    return 'O valor escolhido não é deste modelo de variação.';
                }
            }
        }

        return null;
    }

    /**
     * UC-PCAD-32: a grade do produto variável no Novo precisa de um modelo em cada linha e de ao menos
     * um valor com nome. De quem é o modelo, {@see erroDeModeloDeVariacao} já conferiu.
     */
    protected function validarGradeDeVariacao(Request $request, int $business_id): void
    {
        $linhas = $request->input('product_variation');
        $linhas = is_array($linhas) ? $linhas : [];
        $temValor = false;
        foreach ($linhas as $linha) {
            $modelo = is_array($linha) ? (int) ($linha['variation_template_id'] ?? 0) : 0;
            // UC-VLOJ-170: a grade gerada pode vir só com o nome do modelo "Tamanho e cor".
            if ($modelo <= 0 && ! app(\App\Services\Loja\GradeCruzada::class)->aceitaSemModelo($business_id, $linha)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_variation' => 'Escolha o modelo da variação.']);
            }
            $valores = is_array($linha['variations'] ?? null) ? $linha['variations'] : [];
            foreach ($valores as $valor) {
                $temValor = $temValor || (is_array($valor) && trim((string) ($valor['value'] ?? '')) !== '');
            }
        }
        if (! $temValor) {
            throw \Illuminate\Validation\ValidationException::withMessages(['product_variation' => 'Adicione ao menos um valor da variação.']);
        }
        $this->validarSubSkusDigitados($linhas, $business_id);
    }

    /**
     * UC-PCAD-33: sub-SKU digitado na grade. O Blade confere antes de enviar (`product.js` chama
     * `validateVaritionSkus`) e o `store()` não confere; aqui o servidor recusa o sub-SKU que se repete
     * na grade ou que já é SKU ou sub-SKU de outro produto da empresa. Sub-SKU em branco o servidor gera.
     */
    protected function validarSubSkusDigitados(array $linhas, int $business_id): void
    {
        $digitados = [];
        foreach ($linhas as $linha) {
            foreach ((is_array($linha['variations'] ?? null) ? $linha['variations'] : []) as $valor) {
                $sku = is_array($valor) ? trim((string) ($valor['sub_sku'] ?? '')) : '';
                if ($sku === '') {
                    continue;
                }
                if (in_array($sku, $digitados, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['product_variation' => "O SKU {$sku} aparece em mais de um valor da variação."]);
                }
                $digitados[] = $sku;
            }
        }
        if ($digitados === []) {
            return;
        }
        $daEmpresa = fn () => Variation::join('products', 'variations.product_id', '=', 'products.id')
            ->where('products.business_id', $business_id);
        $existente = Product::where('business_id', $business_id)->whereIn('sku', $digitados)->value('sku')
            ?? $daEmpresa()->whereIn('variations.sub_sku', $digitados)->value('variations.sub_sku')
            ?? $daEmpresa()->whereIn('variations.ean', $digitados)->value('variations.ean');
        if ($existente !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['product_variation' => "O SKU {$existente} já existe em outro produto."]);
        }
    }

    /**
     * UC-PCAD-34: SKU digitado no produto. O Blade confere antes de enviar (`checkProductSku`, chamado
     * pelo `product.js`) e o `store()`/`update()` não conferiam; a tela React mandava o SKU repetido e o
     * produto nascia com ele. Recusa o SKU que já é SKU ou sub-SKU de outro produto da empresa, sem
     * olhar outras empresas (ADR 0093). SKU em branco o servidor gera.
     */
    protected function validarSkuDigitado(Request $request, int $business_id, ?int $produtoId = null): void
    {
        $sku = trim((string) $request->input('sku'));
        if ($sku !== '' && $this->skuEmUsoNaEmpresa($business_id, $sku, $produtoId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sku' => "O SKU {$sku} já existe em outro produto."]);
        }
    }

    /**
     * UC-PCAD-44 · UC-PEDIT-45: o EAN do produto (`ean`) e o de cada valor da grade. Recusa o código que não
     * é um EAN, porque a nota sairia "SEM GTIN" sem ninguém saber, e o que já é código de outro produto da
     * empresa, porque o leitor acharia dois. No Editar só confere o que mudou, como no SKU. Vazio passa.
     */
    private function validarEans(Request $request, int $business_id, ?Product $produto = null): void
    {
        $texto = fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '';
        $lista = fn (mixed $v): array => is_array($v) ? $v : [];
        $variavel = ($produto->type ?? $request->input('type')) === 'variable';
        $gravados = $produto === null ? [] : Variation::where('product_id', $produto->id)->orderBy('id')->pluck('ean', 'id')->map($texto)->all();
        $enviados = [];
        if (! $variavel && $request->has('ean')) {
            $enviados[array_key_first($gravados) ?? 'novo'] = $texto($request->input('ean'));
        }
        if ($variavel) {
            foreach (array_intersect_key($lista($request->input('variacoes_editadas')), $gravados) as $id => $linha) {
                if (array_key_exists('ean', $lista($linha))) {
                    $enviados[$id] = $texto($linha['ean']);
                }
            }
            foreach ($lista($request->input('product_variation')) as $i => $grupo) {
                foreach ($lista($lista($grupo)['variations'] ?? null) as $j => $linha) {
                    $enviados["{$i}.{$j}"] = $texto($lista($linha)['ean'] ?? null);
                }
            }
        }
        // A grade como ela vai ficar: trocar o EAN de duas linhas passa.
        $vezes = array_count_values(array_replace($gravados, $enviados));
        foreach ($enviados as $id => $ean) {
            if ($ean === '' || $ean === ($gravados[$id] ?? '')) {
                continue;
            }
            $erro = match (true) {
                CodigoDeBarras::valido($ean) === null => "O EAN {$ean} não é válido. Confira os números do código de barras; código interno vai no SKU.",
                $vezes[$ean] > 1 => "O EAN {$ean} aparece em mais de um valor da variação.",
                $this->skuEmUsoNaEmpresa($business_id, $ean, $produto?->id) => "O EAN {$ean} já é o código de outro produto.",
                default => null,
            };
            if ($erro !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages([$variavel ? 'product_variation' : 'ean' => $erro]);
            }
        }
    }

    /** A mesma checagem de `checkProductSku`: SKU de produto, sub-SKU ou EAN de variação, só desta empresa. */
    protected function skuEmUsoNaEmpresa(int $business_id, string $sku, ?int $ignorarProdutoId = null): bool
    {
        $produto = Product::where('business_id', $business_id)->where('sku', $sku);
        $variacao = Variation::where(fn ($q) => $q->where('variations.sub_sku', $sku)->orWhere('variations.ean', $sku))
            ->join('products', 'variations.product_id', '=', 'products.id')
            ->where('products.business_id', $business_id);
        if ($ignorarProdutoId !== null) {
            $produto->where('id', '!=', $ignorarProdutoId);
            $variacao->where('variations.product_id', '!=', $ignorarProdutoId);
        }

        return $produto->exists() || $variacao->exists();
    }

    /**
     * UC-PCAD-26 · UC-PEDIT-26: as sub-unidades de cada unidade da empresa, com o multiplicador do
     * cadastro de unidades, como o Blade lista em `/products/get_sub_units` (a unidade principal e as
     * que derivam dela). Vazio quando a empresa não usa sub-unidades (`enable_sub_units`).
     *
     * @return object  unidade => list<{id, nome, multiplicador}>
     */
    protected function subUnidadesPorUnidade(int $business_id): object
    {
        if (! session('business.enable_sub_units')) {
            return (object) [];
        }
        $mapa = [];
        $unidades = Unit::where('business_id', $business_id)->orderBy('id')->get(['id', 'actual_name', 'base_unit_id', 'base_unit_multiplier']);
        foreach ($unidades as $u) {
            if ($u->base_unit_id === null) {
                $mapa[(int) $u->id] = [['id' => (int) $u->id, 'nome' => (string) $u->actual_name, 'multiplicador' => 1.0]];
            }
        }
        foreach ($unidades as $u) {
            // Só a derivada de uma principal desta empresa entra (a principal veio do mesmo filtro).
            if ($u->base_unit_id !== null && isset($mapa[(int) $u->base_unit_id])) {
                $mapa[(int) $u->base_unit_id][] = ['id' => (int) $u->id, 'nome' => (string) $u->actual_name, 'multiplicador' => (float) $u->base_unit_multiplier];
            }
        }

        return (object) $mapa;
    }

    /**
     * UC-PCAD-24 · UC-PEDIT-24: os campos personalizados que a empresa nomeou em Configurações →
     * Rótulos (`custom_labels.product.custom_field_N`), com o tipo de cada um
     * (`custom_labels.product_cf_details.N`: texto, data ou lista). Como no Blade
     * (product/create.blade.php), campo sem nome não aparece; a lista sem opções vira texto.
     *
     * @return list<array{numero:int, rotulo:string, tipo:string, opcoes:list<string>}>
     */
    protected function camposPersonalizadosDaEmpresa(): array
    {
        $labels = json_decode((string) request()->session()->get('business.custom_labels'), true);
        $labels = is_array($labels) ? $labels : [];
        $rotulos = is_array($labels['product'] ?? null) ? $labels['product'] : [];
        $detalhes = is_array($labels['product_cf_details'] ?? null) ? $labels['product_cf_details'] : [];
        $campos = [];
        for ($i = 1; $i <= 20; $i++) {
            $rotulo = trim((string) ($rotulos['custom_field_' . $i] ?? ''));
            if ($rotulo === '') {
                continue;
            }
            $d = is_array($detalhes[$i] ?? null) ? $detalhes[$i] : [];
            $tipo = in_array($d['type'] ?? null, ['text', 'date', 'dropdown'], true) ? $d['type'] : 'text';
            $opcoes = [];
            if ($tipo === 'dropdown') {
                $linhas = preg_split('/\R/', (string) ($d['dropdown_options'] ?? '')) ?: [];
                $opcoes = array_values(array_unique(array_filter(array_map('trim', $linhas), fn ($o) => $o !== '')));
                if ($opcoes === []) {
                    $tipo = 'text';
                }
            }
            $campos[] = ['numero' => $i, 'rotulo' => $rotulo, 'tipo' => $tipo, 'opcoes' => $opcoes];
        }

        return $campos;
    }

    /**
     * O valor gravado dos 20 campos personalizados do produto (1 → 20). O Editar React devolve
     * todos no envio, porque o update() grava '' em quem não vem no request (UC-PEDIT-10).
     *
     * @return array<int, string>
     */
    protected function valoresCamposPersonalizados(Product $produto): array
    {
        $valores = [];
        for ($i = 1; $i <= 20; $i++) {
            $valores[$i] = (string) ($produto->{'product_custom_field' . $i} ?? '');
        }

        return $valores;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not, then check for products quota
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        } elseif (! $this->moduleUtil->isQuotaAvailable('products', $business_id)) {
            return $this->moduleUtil->quotaExpiredResponse('products', $business_id, action([\App\Http\Controllers\ProductController::class, 'index']));
        }

        $categories = Category::forDropdown($business_id, 'product');

        $brands = Brands::forDropdown($business_id);
        $units = Unit::forDropdown($business_id, true);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);
        $taxes = $tax_dropdown['tax_rates'];
        $tax_attributes = $tax_dropdown['attributes'];

        $barcode_types = $this->barcode_types;
        $barcode_default = $this->productUtil->barcode_default();

        $default_profit_percent = request()->session()->get('business.default_profit_percent');

        //Get all business locations
        $business_locations = BusinessLocation::forDropdown($business_id);

        //Duplicate product
        $duplicate_product = null;
        $rack_details = null;

        $sub_categories = [];
        if (! empty(request()->input('d'))) {
            // Tier 0 (ADR 0093): duplicar produto de outro business → 404, não 500.
            // `find()` devolvia null pro id alheio e a linha seguinte acessava ->name (500).
            $duplicate_product = Product::where('business_id', $business_id)->findOrFail(request()->input('d'));
            $duplicate_product->name .= ' (copy)';

            if (! empty($duplicate_product->category_id)) {
                $sub_categories = Category::where('business_id', $business_id)
                        ->where('parent_id', $duplicate_product->category_id)
                        ->pluck('name', 'id')
                        ->toArray();
            }

            //Rack details
            if (! empty($duplicate_product->id)) {
                $rack_details = $this->productUtil->getRackDetails($business_id, $duplicate_product->id);
            }
        }

        $selling_price_group_count = SellingPriceGroup::countSellingPriceGroups($business_id);

        $module_form_parts = $this->moduleUtil->getModuleData('product_form_part');
        $product_types = $this->product_types();

        $common_settings = session()->get('business.common_settings');
        $warranties = Warranty::forDropdown($business_id);

        //product screen view from module
        $pos_module_data = $this->moduleUtil->getModuleData('get_product_screen_top_view');

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104)
        // Visita Inertia abre sempre o React (uma visita Inertia não aceita HTML de volta).
        // GET de página inteira (o "Novo produto" da /products navega assim) abre o React só com a
        // chave useV2ProdutoCadastro ligada para a empresa; `?classico=1` mantém o Blade.
        // Chave desligada (o default): o Blade segue sendo o cadastro, como antes. [F] 2026-10-16.
        // Em 2026-07-17 a tela React não mandava preço; o preço entrou em 2026-10-16 (Create.casos.md
        // UC-PCAD-09). Variável e composto seguem no Blade (UC-PCAD-11).
        if ($this->abreCadastroReact((int) $business_id)) {
            return Inertia::render('Produto/Create', [
                // UC-PCAD-30: a chave do rascunho no navegador, por empresa e usuário. A tela não monta a
                // chave sozinha: a empresa vem da sessão, nunca do cliente (ADR 0093).
                'rascunho' => $business_id . '.' . auth()->id(),
                // UC-PCAD-24: os campos personalizados com o nome que a empresa deu.
                'camposDaEmpresa' => $this->camposPersonalizadosDaEmpresa(),
                // UC-PCAD-28: o "+" de unidade e de marca, com a permissão de cada cadastro (como o Blade).
                'podeCriarUnidade' => auth()->user()->can('unit.create'),
                'podeCriarMarca' => auth()->user()->can('brand.create'),
                // UC-PCAD-25 · UC-PCAD-26: subcategorias e sub-unidades, só se a empresa as usa.
                'subcategoriasPorCategoria' => $this->subcategoriasPorCategoria((int) $business_id),
                'subUnidadesPorUnidade' => $this->subUnidadesPorUnidade((int) $business_id),
                ...$this->camposOpcionaisDaTela($common_settings, $module_form_parts, $pos_module_data),
                // UC-PCAD-42: a unidade que a empresa escolheu como padrão, como o Blade.
                'unidadePadrao' => (int) session('business.default_unit') ?: null,
                // UC-PCAD-32: os modelos de variação da empresa (Cadastros → Variações), com os valores.
                'modelosVariacao' => $this->modelosDeVariacao((int) $business_id),
                'categories' => $categories,
                'brands' => $brands,
                'units' => $units,
                'taxes' => $taxes,
                'taxAttributes' => $tax_attributes,
                'barcodeTypes' => $barcode_types,
                'barcodeDefault' => $barcode_default,
                'defaultProfitPercent' => $default_profit_percent,
                'businessLocations' => $business_locations,
                'duplicateProduct' => $duplicate_product ? [
                    'id' => (int) $duplicate_product->id,
                    'name' => (string) $duplicate_product->name,
                    'brand_id' => $duplicate_product->brand_id,
                    'unit_id' => $duplicate_product->unit_id,
                    'category_id' => $duplicate_product->category_id,
                    'sub_category_id' => $duplicate_product->sub_category_id,
                    'tax' => $duplicate_product->tax,
                    'tax_type' => $duplicate_product->tax_type,
                    'origem_mercadoria' => (int) ($duplicate_product->origem_mercadoria ?? 0),
                    'ncm' => (string) ($duplicate_product->ncm ?? ''),
                    'cest' => (string) ($duplicate_product->cest ?? ''),
                    'peso_liquido' => $duplicate_product->peso_liquido ?? null,
                    'largura_cm' => $duplicate_product->largura_cm ?? null,
                    'altura_cm' => $duplicate_product->altura_cm ?? null,
                    'comprimento_cm' => $duplicate_product->comprimento_cm ?? null,
                    'barcode_type' => $duplicate_product->barcode_type,
                    'sku' => (string) ($duplicate_product->sku ?? ''),
                    'alert_quantity' => $duplicate_product->alert_quantity,
                    'weight' => $duplicate_product->weight,
                    'product_description' => $duplicate_product->product_description,
                    // UC-PCAD-41: duplicar o simples leva os preços, como o Blade (null nos outros tipos).
                    'preco' => $this->precoSimplesDoProduto($duplicate_product),
                    'type' => $duplicate_product->type,
                    // UC-PCAD-26 · UC-PCAD-27: duplicar leva as sub-unidades e o IMEI, como o Blade.
                    'sub_unit_ids' => array_map('intval', (array) ($duplicate_product->sub_unit_ids ?? [])),
                    'enable_sr_no' => (int) $duplicate_product->enable_sr_no,
                    // UC-PCAD-42: o resto do que a cópia do Blade leva.
                    'enable_stock' => (int) $duplicate_product->enable_stock,
                    'not_for_selling' => (int) $duplicate_product->not_for_selling,
                    'secondary_unit_id' => $duplicate_product->secondary_unit_id,
                    'preparation_time_in_minutes' => $duplicate_product->preparation_time_in_minutes,
                    'woocommerce_disable_sync' => (int) $duplicate_product->getAttribute('woocommerce_disable_sync'),
                    'expiry_period' => $duplicate_product->expiry_period !== null ? (float) $duplicate_product->expiry_period : null,
                    'expiry_period_type' => $duplicate_product->expiry_period_type,
                    'campos_personalizados' => $this->valoresCamposPersonalizados($duplicate_product),
                    // UC-PCAD-40: duplicar o variável leva a grade, como o Blade.
                    'grade' => $this->gradeParaDuplicar($duplicate_product),
                ] : null,
                'subCategories' => $sub_categories,
                'rackDetails' => $rack_details,
                'sellingPriceGroupCount' => (int) $selling_price_group_count,
                'productTypes' => $product_types,
                'warranties' => $warranties,
                'commonSettings' => $common_settings ?? [],
                'enableExpiry' => session('business.enable_product_expiry') == 1,
                // UC-PCAD-12: `add_expiry` (padrão da coluna) = a validade é lançada na compra; o Blade
                // esconde o campo e manda 12 meses. `add_manufacturing` = o campo aparece, vazio.
                'expiryType' => (string) session('business.expiry_type'),
                'enableLot' => (bool) ($common_settings['enable_lot_number'] ?? false),
                'enableRacks' => (bool) session('business.enable_racks'),
                // CU-PROD-20: quais partes do endereço no estoque a empresa usa.
                'enderecoNoEstoque' => $this->enderecoNoEstoque(),
                'metodoCusto' => $this->metodoCustoDoFormulario($module_form_parts),
                'margemMinima' => $this->margemMinimaDaEmpresa((int) $business_id),
                // O botão "Salvar e adicionar estoque inicial" do rodapé, como o @can do create.blade.php.
                'podeEstoqueInicial' => $this->podeEstoqueInicial((int) $business_id),
                // UC-VLOJ-160: coleção e estação da peça (chave `colecao`; desligada, a prop não vai).
                ...app(\App\Services\Loja\ColecaoDaPeca::class)->paraOCadastro((int) $business_id, $duplicate_product),
                // UC-VLOJ-170: gerador de grade cor × tamanho (chave `grade_cruzada`; desligada, a prop não vai).
                ...app(\App\Services\Loja\GradeCruzada::class)->paraOCadastro((int) $business_id),
                // UC-VLOJ-457: a IA sugere pela foto (chave `peca_pela_foto`; desligada, a prop não vai).
                ...(app(\App\Services\Loja\RegrasDaLoja::class)->ligada((int) $business_id, 'peca_pela_foto') ? ['pecaPelaFoto' => true] : []),
            ]);
        }

        return view('product.create')
            ->with(compact('categories', 'brands', 'units', 'taxes', 'barcode_types', 'default_profit_percent', 'tax_attributes', 'barcode_default', 'business_locations', 'duplicate_product', 'sub_categories', 'rack_details', 'selling_price_group_count', 'module_form_parts', 'product_types', 'common_settings', 'warranties', 'pos_module_data'));
    }

    private function product_types()
    {
        //Product types also includes modifier.
        return ['single' => __('lang_v1.single'),
            'variable' => __('lang_v1.variable'),
            'combo' => __('lang_v1.combo'),
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    /**
     * Origem da mercadoria — tabela A da NF-e, códigos 0 a 8 (AR-PROD-128).
     *
     * Fora do `try` de store()/update(): o `catch (\Exception)` deles engoliria a
     * ValidationException num redirect genérico. Ausente ou vazia ⇒ não valida e não grava.
     */
    /**
     * Tipo do item (`products.tipo_item`). Só a tela React manda o campo, e só quando a pessoa mexe
     * nele: vazio é "não informado"; fora da lista é recusado. Fora do `try`, como a origem.
     */
    protected function validarTipoDoItem(Request $request): void
    {
        $request->validate(
            ['tipo_item' => ['sometimes', 'nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Domain\Produto\TipoDoItem::OPCOES))]],
            ['tipo_item.in' => 'Escolha um tipo do item da lista.'],
        );
    }

    /** R-NFE-052 · UC-PEDIT-44: como o kit sai na nota. Vazio = segue a empresa. */
    protected function validarKitNaNota(Request $request): void
    {
        $request->validate(
            ['kit_na_nota' => ['sometimes', 'nullable', 'string', 'in:kit,pecas']],
            ['kit_na_nota.in' => 'Escolha como o kit sai na nota: só o kit ou as peças.'],
        );
    }

    protected function validarOrigemMercadoria(Request $request): void
    {
        $request->validate(
            ['origem_mercadoria' => ['sometimes', 'nullable', 'integer', 'between:0,8']],
            [
                'origem_mercadoria.integer' => 'A origem da mercadoria tem que ser um código de 0 a 8.',
                'origem_mercadoria.between' => 'A origem da mercadoria tem que ser um código de 0 a 8.',
            ],
        );
    }

    /**
     * NCM do produto — 8 dígitos, só números (UC-PCAD-13 e UC-PEDIT-11, CU-PROD-16).
     *
     * Fora do `try` de store() e de update(), pelo mesmo motivo da origem. Ausente ou vazio não valida e não
     * grava: o produto nasce com o DEFAULT '0' da coluna. Produto de serviço não tem NCM, então
     * o cadastro não pode exigi-lo (decisão [M] 2026-10-20).
     */
    protected function validarNcm(Request $request): void
    {
        $request->validate(
            ['ncm' => ['sometimes', 'nullable', 'digits:8', 'not_in:00000000']],
            ['ncm.digits' => 'O NCM tem 8 dígitos, só números.', 'ncm.not_in' => 'O NCM tem 8 dígitos e não pode ser 0000.00.00.'],
        );
    }

    /**
     * CEST do produto — 7 dígitos, só números (Convênio ICMS 142/2018, cláusula sexta).
     * UC-PCAD-15 e UC-PEDIT-12, CU-PROD-16.
     *
     * Fora do `try`, como o NCM. Só a mercadoria com substituição tributária precisa do CEST, então
     * o cadastro não o exige: ausente ou vazio não valida.
     */
    protected function validarCest(Request $request): void
    {
        $request->validate(
            ['cest' => ['sometimes', 'nullable', 'digits:7']],
            ['cest.digits' => 'O CEST tem 7 dígitos, só números.'],
        );
    }

    /**
     * Locais de armazenagem (CU-PROD-20): o endereço por local (`product_racks` e
     * `product_racks_update`, as chaves são o id do local) e o local padrão (`local_padrao_id`).
     *
     * Tier 0 (ADR 0093): todo local citado tem de ser do negócio da sessão. O `addRackDetails`
     * gravava o id que viesse; agora um local de outra empresa é recusado com 422, antes do `try`.
     * O padrão, quando vem preenchido, tem de ser um dos locais de armazenagem do produto: os do
     * envio e, no Editar, os que ele já tem. O Blade não manda `local_padrao_id` e não muda nada.
     */
    protected function validarLocaisDeArmazenagem(Request $request, int $business_id, ?int $product_id = null): void
    {
        $request->validate(
            [
                'local_padrao_id' => ['sometimes', 'nullable', 'integer'],
                'product_racks_remover' => ['sometimes', 'array'],
                'product_racks_remover.*' => ['integer'],
            ],
            [
                'local_padrao_id.integer' => 'O local padrão não é válido.',
                'product_racks_remover.*' => 'Um dos locais a tirar não é válido.',
            ],
        );
        $remover = $product_id === null ? collect() : $this->locaisARemover($request);

        $doEnvio = collect(['product_racks', 'product_racks_update'])
            ->flatMap(fn ($chave) => is_array($request->input($chave)) ? array_keys($request->input($chave)) : [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $padrao = $request->filled('local_padrao_id') ? (int) $request->input('local_padrao_id') : null;
        $citados = $padrao === null ? $doEnvio : $doEnvio->concat([$padrao])->unique();
        $erros = [];
        if ($remover->isNotEmpty()) {
            // Tirar um local só apaga o endereço dele, e só quando o produto não tem saldo ali: o
            // saldo muda por compra, venda, ajuste ou transferência, nunca pelo cadastro ([M]
            // 2026-10-22). Só sai local que já é de armazenagem deste produto, neste negócio.
            $doProdutoAgora = DB::table('product_racks')->where('business_id', $business_id)
                ->where('product_id', $product_id)->pluck('location_id')->map(fn ($id) => (int) $id);
            $saldos = $this->saldoPorLocal($business_id, (int) $product_id);
            if ($remover->diff($doProdutoAgora)->isNotEmpty()) {
                $erros['product_racks_remover'] = 'Só dá para tirar o endereço de um local que o produto já tem.';
            } elseif ($remover->contains(fn ($id) => abs($saldos[$id] ?? 0.0) > 0.00001)) {
                $erros['product_racks_remover'] = 'Este local tem saldo do produto. O endereço só sai depois de transferir ou ajustar o estoque.';
            }
        }
        if ($citados->isEmpty()) {
            if ($erros !== []) {
                throw \Illuminate\Validation\ValidationException::withMessages($erros);
            }

            return;
        }

        $doNegocio = DB::table('business_locations')->where('business_id', $business_id)
            ->whereIn('id', $citados->all())->pluck('id')->map(fn ($id) => (int) $id);
        if ($doEnvio->diff($doNegocio)->isNotEmpty()) {
            $erros['product_racks'] = 'Um dos locais de armazenagem não pertence a este negócio.';
        }
        if ($padrao !== null) {
            $doProduto = $product_id === null ? collect() : DB::table('product_racks')
                ->where('business_id', $business_id)->where('product_id', $product_id)
                ->pluck('location_id')->map(fn ($id) => (int) $id);
            if (! $doNegocio->contains($padrao)) {
                $erros['local_padrao_id'] = 'O local padrão não pertence a este negócio.';
            } elseif (! $doEnvio->merge($doProduto->diff($remover))->contains($padrao)) {
                $erros['local_padrao_id'] = 'O local padrão tem de ser um dos locais de armazenagem do produto.';
            }
        }
        if ($erros !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }
    }

    /** Os locais que o Editar pede para tirar (`product_racks_remover`), sem repetição. */
    protected function locaisARemover(Request $request): \Illuminate\Support\Collection
    {
        $remover = $request->input('product_racks_remover');

        return collect(is_array($remover) ? $remover : [])->map(fn ($id) => (int) $id)->unique()->values();
    }

    /**
     * Saldo do produto por local (soma das variações), só nos locais do negócio. É o "Em estoque" do
     * bloco "Locais de armazenagem" no Editar e o que impede tirar um local com saldo (CU-PROD-20).
     *
     * @return array<int, float> id do local => saldo
     */
    protected function saldoPorLocal(int $business_id, int $product_id): array
    {
        return DB::table('variation_location_details as vld')
            ->join('business_locations as bl', 'bl.id', '=', 'vld.location_id')
            ->where('bl.business_id', $business_id)
            ->where('vld.product_id', $product_id)
            ->groupBy('vld.location_id')
            ->selectRaw('vld.location_id, SUM(vld.qty_available) as saldo')
            ->pluck('saldo', 'location_id')
            ->mapWithKeys(fn ($saldo, $local) => [(int) $local => (float) $saldo])
            ->all();
    }

    /**
     * UC-PSHOW-03 e UC-PSHOW-10: os locais da ficha, com o endereço (prateleira/fileira/posição) e o saldo.
     * O saldo é a mesma soma da coluna Estoque da lista: `variation_location_details` nos locais que o
     * usuário pode ver, sem variação excluída. Só leitura. Local com endereço que o usuário não pode ver
     * vem com saldo nulo, assim como o produto sem controle de estoque: a tela mostra "—", nunca zero.
     *
     * @return list<array{location_name: string, rack: ?string, row: ?string, position: ?string, current_stock: ?float}>
     */
    protected function locaisDaFicha(int $business_id, Product $product): array
    {
        $permitidos = auth()->user()->permitted_locations($business_id);
        $saldos = ! $product->enable_stock ? collect() : DB::table('variation_location_details as vld')
            ->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->where('vld.product_id', $product->id)
            ->whereNull('v.deleted_at')
            ->when($permitidos != 'all', fn ($q) => $q->whereIn('vld.location_id', $permitidos))
            ->groupBy('vld.location_id')
            ->selectRaw('vld.location_id, SUM(vld.qty_available) as saldo')
            ->pluck('saldo', 'location_id');
        $enderecos = $this->armazenagemAtual($business_id, (int) $product->id)['enderecos'];

        return DB::table('business_locations')
            ->where('business_id', $business_id)
            ->whereIn('id', $saldos->keys()->merge(array_keys($enderecos))->unique()->all())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($local) => [
                'location_name' => (string) $local->name,
                'rack' => $enderecos[$local->id]['prateleira'] ?? null,
                'row' => $enderecos[$local->id]['fileira'] ?? null,
                'position' => $enderecos[$local->id]['posicao'] ?? null,
                'current_stock' => $saldos->has($local->id) ? (float) $saldos[$local->id] : null,
            ])
            ->all();
    }

    /**
     * Grava os locais de armazenagem do envio (CU-PROD-20): cria o endereço dos locais novos
     * (`product_racks`), muda o dos gravados (`product_racks_update`) e tira os sem saldo
     * (`product_racks_remover`). Se um local tirado era o padrão e o envio não trouxe outro, o padrão
     * fica vazio. Chamado pelo update() e pela rota só de locais; a validação vem antes.
     */
    protected function gravarEnderecos(Request $request, int $business_id, Product $product): void
    {
        $novos = $request->get('product_racks', null);
        if (! empty($novos)) {
            $this->productUtil->addRackDetails($business_id, $product->id, $novos);
        }
        $gravados = $request->get('product_racks_update', null);
        if (! empty($gravados)) {
            $this->productUtil->updateRackDetails($business_id, $product->id, $gravados);
        }
        $remover = $this->locaisARemover($request);
        if ($remover->isNotEmpty()) {
            DB::table('product_racks')->where('business_id', $business_id)
                ->where('product_id', $product->id)->whereIn('location_id', $remover->all())->delete();
            if (! $request->has('local_padrao_id') && $remover->contains((int) $product->local_padrao_id)) {
                DB::table('products')->where('business_id', $business_id)->where('id', $product->id)
                    ->update(['local_padrao_id' => null]);
            }
        }
    }

    /**
     * O retrato dos locais de armazenagem de um produto: o padrão e o endereço de cada local.
     *
     * @return array{local_padrao_id: int|null, enderecos: array<int, array{prateleira: ?string, fileira: ?string, posicao: ?string}>}
     */
    protected function armazenagemAtual(int $business_id, int $product_id): array
    {
        $padrao = DB::table('products')->where('business_id', $business_id)->where('id', $product_id)->value('local_padrao_id');
        $enderecos = DB::table('product_racks')->where('business_id', $business_id)->where('product_id', $product_id)
            ->orderBy('location_id')->get(['location_id', 'rack', 'row', 'position'])
            ->mapWithKeys(fn ($r) => [(int) $r->location_id => ['prateleira' => $r->rack, 'fileira' => $r->row, 'posicao' => $r->position]])
            ->all();

        return ['local_padrao_id' => $padrao !== null ? (int) $padrao : null, 'enderecos' => $enderecos];
    }

    /**
     * Histórico de quem mudou os locais de armazenagem (#10765): o log do produto não guarda o local
     * padrão, e o endereço fica em `product_racks`, sem log. Registra só quando algo mudou, com o
     * antes e o depois.
     */
    protected function registrarArmazenagem(Product $product, array $antes): void
    {
        $depois = $this->armazenagemAtual((int) $product->business_id, (int) $product->id);
        if ($depois === $antes) {
            return;
        }
        $this->productUtil->activityLog($product, 'armazenagem_alterada', null, ['old' => $antes, 'attributes' => $depois], false, (int) $product->business_id);
    }

    /**
     * UC-PEDIT-29: troca a imagem e o folheto do produto pelo Editar React, na hora em que a pessoa
     * escolhe o arquivo. Rota própria para o resto do formulário continuar indo como JSON: mandar o
     * Editar inteiro como multipart muda como listas vazias chegam ao update() (somem do pedido).
     * O que grava é o mesmo trecho do update(): `uploadFile` da imagem (apaga a anterior e zera a
     * mídia do WooCommerce) e `Media::uploadMedia` do folheto, que substitui o anterior.
     */
    public function atualizarMidia(Request $request, $id)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');
        $product = Product::where('business_id', $business_id)->findOrFail($id);

        $limiteKb = (int) floor(((int) config('constants.document_size_limit')) / 1024);
        $request->validate([
            'image' => ['nullable', 'file', 'image', 'max:' . $limiteKb],
            'product_brochure' => ['nullable', 'file', 'max:' . $limiteKb],
        ], [
            'image.image' => 'A imagem precisa ser um arquivo de imagem (JPG, PNG, WEBP).',
            'image.max' => 'A imagem passa do limite de 5 MB.',
            'product_brochure.max' => 'O folheto passa do limite de 5 MB.',
        ]);
        if (! $request->hasFile('image') && ! $request->hasFile('product_brochure')) {
            return response()->json(['success' => false, 'msg' => 'Escolha uma imagem ou um folheto.'], 422);
        }

        try {
            DB::beginTransaction();
            $file_name = $this->productUtil->uploadFile($request, 'image', config('constants.product_img_path'), 'image');
            if (! empty($file_name)) {
                if (! empty($product->image_path) && file_exists($product->image_path)) {
                    unlink($product->image_path);
                }
                $product->image = $file_name;
                if (! empty($product->woocommerce_media_id)) {
                    $product->woocommerce_media_id = null;
                }
                $product->save();
            }
            Media::uploadMedia($product->business_id, $product, $request, 'product_brochure', true);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::warning('Produto: falha ao gravar imagem/folheto', ['product_id' => $product->id, 'erro' => $e->getMessage()]);

            return response()->json(['success' => false, 'msg' => 'Não foi possível gravar o arquivo. Confira o tipo e o tamanho.'], 422);
        }

        event(new ProductsCreatedOrModified($product, 'updated'));
        $product->refresh();

        return response()->json(['success' => true, 'imagem' => $product->image_url, 'folheto' => $this->folhetoDoProduto($product)]);
    }

    /** UC-PEDIT-29: o folheto gravado do produto (nome e link), ou null. */
    protected function folhetoDoProduto(Product $product): ?array
    {
        $m = $product->media()->first();

        return $m ? ['nome' => (string) $m->display_name, 'url' => (string) $m->display_url] : null;
    }

    /**
     * Só os locais de armazenagem do produto (CU-PROD-20, proposta #10765, autorizada pelo [F] em
     * 2026-11-12). Quem tem `product.update` ou `product.armazenagem` grava aqui os locais, o endereço
     * e o local padrão; qualquer outro campo do envio é ignorado. Valem as mesmas regras do update():
     * local de outro negócio, padrão fora dos locais e local com saldo são recusados. O saldo não muda.
     */
    public function atualizarArmazenagem(Request $request, $id)
    {
        $user = auth()->user();
        if (! $user->can('product.update') && ! $user->can('product.armazenagem')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');
        $product = Product::where('business_id', $business_id)->where('id', $id)->firstOrFail();
        abort_if($product->estaExcluido(), 409, Product::MSG_EXCLUIDO);
        if (! $product->enable_stock) {
            throw \Illuminate\Validation\ValidationException::withMessages(['product_racks' => 'Este produto não controla estoque, então não tem locais de armazenagem.']);
        }
        $this->validarLocaisDeArmazenagem($request, $business_id, (int) $product->id);

        $antes = $this->armazenagemAtual($business_id, (int) $product->id);
        DB::transaction(function () use ($request, $business_id, $product) {
            if ($request->has('local_padrao_id')) {
                $padrao = $request->filled('local_padrao_id') ? (int) $request->input('local_padrao_id') : null;
                DB::table('products')->where('business_id', $business_id)->where('id', $product->id)
                    ->update(['local_padrao_id' => $padrao]);
                $product->local_padrao_id = $padrao;
            }
            $this->gravarEnderecos($request, $business_id, $product);
        });
        $this->registrarArmazenagem($product, $antes);

        return back()->with('status', ['success' => 1, 'msg' => 'Locais de armazenagem salvos.']);
    }

    /**
     * UC-PIDX-58: marca um aviso "a conferir" do produto como conferido (quem e quando). Só
     * `product.update`; aviso de outro produto ou de outra empresa: 404 (Tier 0). O aviso fica como
     * histórico, e conferir de novo não muda quem conferiu.
     */
    public function conferirAviso(Request $request, $id, $conferencia)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');
        $product = Product::where('business_id', $business_id)->where('id', $id)->firstOrFail();
        $ok = \App\Domain\Produto\Conferencias::conferir($business_id, (int) $product->id, (int) $conferencia, (int) auth()->id());
        abort_unless($ok, 404);

        return back()->with('status', ['success' => 1, 'msg' => 'Aviso marcado como conferido.']);
    }

    /**
     * O Editar de quem tem `product.armazenagem` sem `product.update` (UC-PEDIT-23, proposta #10765).
     * Manda só o que o bloco "Locais de armazenagem" precisa: nome, código, local padrão, endereço por
     * local, saldo por local e os locais do negócio. Preço, imposto e o resto do produto não saem do
     * servidor, nem para leitura. Produto sem estoque controlado não tem locais: 403.
     */
    protected function editSoArmazenagem(int $business_id, int $id)
    {
        $product = Product::where('business_id', $business_id)->where('id', $id)->firstOrFail();
        abort_if($product->estaExcluido(), 409, Product::MSG_EXCLUIDO);
        if (! $product->enable_stock) {
            abort(403, 'Este produto não controla estoque, então não tem locais de armazenagem.');
        }

        return Inertia::render('Produto/Edit', [
            'somenteArmazenagem' => true,
            'product' => [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'sku' => (string) $product->sku,
                'localPadraoId' => $product->local_padrao_id !== null ? (int) $product->local_padrao_id : null,
            ],
            'rackDetails' => $this->productUtil->getRackDetails($business_id, $product->id),
            'businessLocations' => BusinessLocation::forDropdown($business_id),
            'enderecoNoEstoque' => $this->enderecoNoEstoque(),
            'saldoPorLocal' => (object) $this->saldoPorLocal($business_id, (int) $product->id),
        ]);
    }

    /**
     * Política de preço (CU-PROD-21): `fixo`, `acompanha` ou `margem`. Com `margem`, a margem alvo é
     * obrigatória e fica de 0,01 a 99,99: ela é sobre o preço de venda, então 100% não existe, e
     * 99,995 viraria 100 nas duas casas da coluna (UC-PCAD-36). O Blade não manda nenhum dos dois e não muda nada. Fora do `try`, como os outros.
     */
    protected function validarPoliticaDePreco(Request $request): void
    {
        $request->validate(
            [
                'politica_preco' => ['sometimes', 'string', 'in:'.implode(',', self::POLITICAS_DE_PRECO)],
                'margem_alvo_pct' => ['nullable', 'required_if:politica_preco,margem', 'numeric', 'between:0.01,99.99'],
            ],
            [
                'politica_preco.*' => 'A política de preço não é válida.',
                'margem_alvo_pct.required_if' => 'Informe a margem alvo.',
                'margem_alvo_pct.*' => 'A margem alvo vai de 0,01 a 99,99.',
            ],
        );
    }

    /**
     * Preços e alerta de estoque que o store() e o update() passam ao `num_uf`.
     *
     * @var array<string, string>
     */
    protected const NUMEROS_DO_PRODUTO = [
        'single_dpp' => 'preço de compra',
        'single_dpp_inc_tax' => 'preço de compra com imposto',
        'profit_percent' => '% de lucro',
        'single_dsp' => 'preço de venda',
        'single_dsp_inc_tax' => 'preço de venda com imposto',
        'item_level_purchase_price_total' => 'preço de compra',
        'purchase_price_inc_tax' => 'preço de compra com imposto',
        'selling_price' => 'preço de venda',
        'selling_price_inc_tax' => 'preço de venda com imposto',
        'alert_quantity' => 'alerta de estoque',
    ];

    /**
     * UC-PCAD-39: recusa número mal formado nos preços e no alerta de estoque, em vez de gravar só
     * um pedaço dele. O `num_uf` lê "12,3,4" como 12 e "1,234.56" como 1,23456 sem avisar.
     *
     * Aceita o que a tela e o Blade mandam: vírgula decimal com ou sem milhar ("1.234,56", "1234,56"),
     * ponto decimal ("50.0000", "204.99605"), inteiro, "R$" e espaços na frente, e o número do JSON.
     * Vazio não valida, como antes. O sinal de menos continua aceito aqui: o negativo é recusado pelo
     * `recusarPrecoNegativo`. Fora do `try`, como os outros. Não muda o `num_uf`, que serve o sistema todo.
     *
     * Vale também nos preços da grade do variável (`product_variation`, `product_variation_edit` e
     * `variacoes_editadas`), que o `ProductUtil` passa ao mesmo `num_uf`: as mesmas chaves que o
     * `recusarPrecoNegativo` percorre, mais o % de lucro da linha.
     */
    protected function recusarNumeroMalFormado(Request $request): void
    {
        $malFormado = function (mixed $valor): bool {
            if ($valor === null || is_int($valor) || is_float($valor) || is_array($valor) || is_bool($valor)) {
                return false;
            }
            $texto = preg_replace('/^R\$|\s+/u', '', trim((string) $valor));
            if ($texto === '') {
                return false;
            }
            $ptBr = '/^-?(\d{1,3}(\.\d{3})+|\d+)?(,\d*)?$/';
            $pontoDecimal = '/^-?\d*\.\d+$/';
            $temDigito = preg_match('/\d/', $texto) === 1;

            return ! $temDigito || (! preg_match($ptBr, $texto) && ! preg_match($pontoDecimal, $texto));
        };
        $erros = [];
        foreach (self::NUMEROS_DO_PRODUTO as $campo => $rotulo) {
            if ($malFormado($request->input($campo))) {
                $erros[$campo] = "O {$rotulo} não é um número válido. Use vírgula para os centavos, como 12,34.";
            }
        }
        $naGrade = ['dpp', 'dpp_inc_tax', 'dsp', 'dsp_inc_tax', 'default_purchase_price', 'default_sell_price', 'sell_price_inc_tax', 'profit_percent'];
        $grade = \Illuminate\Support\Arr::dot($request->only(['product_variation', 'product_variation_edit', 'variacoes_editadas']));
        foreach ($grade as $caminho => $valor) {
            if (in_array(\Illuminate\Support\Str::afterLast((string) $caminho, '.'), $naGrade, true) && $malFormado($valor)) {
                $erros['product_variation'] = 'Um preço da variação não é um número válido. Use vírgula para os centavos, como 12,34.';
            }
        }
        if ($erros !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($erros);
        }
    }

    /**
     * O que o store() e o update() gravam da política de preço. A margem alvo só fica com a política
     * `margem`; nas outras volta a nula, porque a tela nem mostra o campo.
     *
     * @return array{politica_preco: string, margem_alvo_pct: float|null}
     */
    protected function politicaDePrecoDoEnvio(Request $request): array
    {
        $politica = (string) $request->input('politica_preco');

        return [
            'politica_preco' => $politica,
            'margem_alvo_pct' => $politica === 'margem' ? round((float) $request->input('margem_alvo_pct'), 2) : null,
        ];
    }

    /**
     * Peso líquido e dimensões: número de 0 a 99999, com ponto decimal (a tela manda assim).
     * Fora do `try`, como a origem. Ausente ou vazio não valida: os quatro são opcionais.
     */
    protected function validarPesoEDimensoes(Request $request): void
    {
        $regra = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999'];
        $request->validate(
            array_fill_keys(self::PESO_E_DIMENSOES, $regra),
            [
                'peso_liquido.*' => 'O peso líquido tem que ser um número de 0 a 99999 kg.',
                'largura_cm.*' => 'A largura tem que ser um número de 0 a 99999 cm.',
                'altura_cm.*' => 'A altura tem que ser um número de 0 a 99999 cm.',
                'comprimento_cm.*' => 'O comprimento tem que ser um número de 0 a 99999 cm.',
            ],
        );
    }

    public function store(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-PCAD-05 · UC-PCAD-35 [T0]: categoria, marca, unidade, garantia, imposto, locais e itens do kit.
        $business_id = (int) $request->session()->get('user.business_id');
        $this->recusarVinculoDeOutraEmpresa($request, $business_id);

        // UC-PCAD-31: nome e unidade são obrigatórios também aqui, como no cadastro rápido. O Blade
        // barrava na tela; a tela React deixava passar e o produto nascia sem unidade, invisível na
        // lista (a consulta faz `join units`). Medido no navegador em 2026-11-16.
        $this->exigirNomeEUnidade($request);
        $this->validarTamanhos($request);
        $this->recusarPrecoNegativo($request);

        // UC-PCAD-32: produto variável só com modelo e valores desta empresa, e ao menos um valor.
        if ($request->input('type') === 'variable') {
            $this->validarGradeDeVariacao($request, $business_id);
        }

        $this->validarOrigemMercadoria($request);
        $this->validarNcm($request);
        $this->validarCest($request);
        $this->validarPesoEDimensoes($request);
        $this->validarLocaisDeArmazenagem($request, $business_id);
        $this->validarPoliticaDePreco($request);
        $this->recusarNumeroMalFormado($request);
        $this->validarSkuDigitado($request, $business_id);
        $this->validarEans($request, $business_id);
        app(\App\Services\Loja\ColecaoDaPeca::class)->validar($request, $business_id); // UC-VLOJ-160

        try {
            $business_id = $request->session()->get('user.business_id');
            $form_fields = ['name', 'brand_id', 'unit_id', 'category_id', 'tax', 'type', 'barcode_type', 'sku', 'alert_quantity', 'tax_type', 'weight', 'product_description', 'sub_unit_ids', 'preparation_time_in_minutes', 'product_custom_field1', 'product_custom_field2', 'product_custom_field3', 'product_custom_field4', 'product_custom_field5', 'product_custom_field6', 'product_custom_field7', 'product_custom_field8', 'product_custom_field9', 'product_custom_field10', 'product_custom_field11', 'product_custom_field12', 'product_custom_field13', 'product_custom_field14', 'product_custom_field15', 'product_custom_field16', 'product_custom_field17', 'product_custom_field18', 'product_custom_field19', 'product_custom_field20',];

            $module_form_fields = $this->moduleUtil->getModuleFormField('product_form_fields');
            if (! empty($module_form_fields)) {
                $form_fields = array_merge($form_fields, $module_form_fields);
            }

            $product_details = $request->only($form_fields);
            $product_details['business_id'] = $business_id;
            $product_details['created_by'] = $request->session()->get('user.id');

            $product_details['enable_stock'] = (! empty($request->input('enable_stock')) && $request->input('enable_stock') == 1) ? 1 : 0;
            $product_details['not_for_selling'] = (! empty($request->input('not_for_selling')) && $request->input('not_for_selling') == 1) ? 1 : 0;

            // Origem da mercadoria: só grava quando o formulário manda. O Blade não manda, e o
            // produto nasce com o DEFAULT 0 da coluna — a mesma origem que a nota usava antes.
            if ($request->filled('origem_mercadoria')) {
                $product_details['origem_mercadoria'] = (int) $request->input('origem_mercadoria');
            }

            // NCM (UC-PCAD-13): só grava quando o formulário manda. O Blade não manda, e vazio
            // deixa o DEFAULT '0' da coluna.
            if ($request->filled('ncm')) {
                $product_details['ncm'] = (string) $request->input('ncm');
            }

            // CEST (UC-PCAD-15): só grava quando vem cheio; vazio deixa a coluna nula.
            if ($request->filled('cest')) {
                $product_details['cest'] = (string) $request->input('cest');
            }

            // Peso líquido e dimensões (UC-PCAD-16): só grava o que vem preenchido; o resto fica nulo.
            foreach (self::PESO_E_DIMENSOES as $campo) {
                if ($request->filled($campo)) {
                    $product_details[$campo] = $request->input($campo);
                }
            }
            // Local padrão de armazenagem (CU-PROD-20): já validado contra os locais do envio.
            if ($request->filled('local_padrao_id')) {
                $product_details['local_padrao_id'] = (int) $request->input('local_padrao_id');
            }
            // Política de preço (CU-PROD-21): sem ela no envio (Blade), vale o padrão da coluna, `fixo`.
            if ($request->filled('politica_preco')) {
                $product_details = array_merge($product_details, $this->politicaDePrecoDoEnvio($request));
            }
            // UC-VLOJ-160: coleção e estação, só com a chave ligada e só o que veio.
            $product_details = array_merge($product_details, app(\App\Services\Loja\ColecaoDaPeca::class)->doPedido($request, (int) $business_id));

            if (! empty($request->input('sub_category_id'))) {
                $product_details['sub_category_id'] = $request->input('sub_category_id');
            }

            if (! empty($request->input('secondary_unit_id'))) {
                $product_details['secondary_unit_id'] = $request->input('secondary_unit_id');
            }

            if ($this->skuEmBranco($product_details['sku'] ?? null)) {
                $product_details['sku'] = ' ';
            }

            if (! empty($product_details['alert_quantity'])) {
                $product_details['alert_quantity'] = $this->productUtil->num_uf($product_details['alert_quantity']);
            }

            $expiry_enabled = $request->session()->get('business.enable_product_expiry');
            if (! empty($request->input('expiry_period_type')) && ! empty($request->input('expiry_period')) && ! empty($expiry_enabled) && ($product_details['enable_stock'] == 1)) {
                $product_details['expiry_period_type'] = $request->input('expiry_period_type');
                $product_details['expiry_period'] = $this->productUtil->num_uf($request->input('expiry_period'));
            }

            if (! empty($request->input('enable_sr_no')) && $request->input('enable_sr_no') == 1) {
                $product_details['enable_sr_no'] = 1;
            }

            //upload document
            $product_details['image'] = $this->productUtil->uploadFile($request, 'image', config('constants.product_img_path'), 'image');
            $common_settings = session()->get('business.common_settings');

            $product_details['warranty_id'] = ! empty($request->input('warranty_id')) ? $request->input('warranty_id') : null;

            DB::beginTransaction();

            $product = Product::create($product_details);

            event(new ProductsCreatedOrModified($product_details, 'added'));

            if ($this->skuEmBranco($request->input('sku'))) {
                $sku = $this->productUtil->generateProductSku($product->id);
                $product->sku = $sku;
                $product->save();
            }

            //Add product locations
            $product_locations = $request->input('product_locations');
            if (! empty($product_locations)) {
                $product->product_locations()->sync($product_locations);
            }

            if ($product->type == 'single') {
                $this->productUtil->createSingleProductVariation($product->id, $product->sku, $request->input('single_dpp'), $request->input('single_dpp_inc_tax'), $request->input('profit_percent'), $request->input('single_dsp'), $request->input('single_dsp_inc_tax'), [], $request->input('ean'));
            } elseif ($product->type == 'variable') {
                if (! empty($request->input('product_variation'))) {
                    $input_variations = $request->input('product_variation');
                    
                    $this->productUtil->createVariableProductVariations($product->id, $input_variations, $request->input('sku_type'));
                }
            } elseif ($product->type == 'combo') {

                //Create combo_variations array by combining variation_id and quantity.
                $combo_variations = [];
                if (! empty($request->input('composition_variation_id'))) {
                    $composition_variation_id = $request->input('composition_variation_id');
                    $quantity = $request->input('quantity');
                    $unit = $request->input('unit');

                    foreach ($composition_variation_id as $key => $value) {
                        $combo_variations[] = [
                            'variation_id' => $value,
                            'quantity' => $this->productUtil->num_uf($quantity[$key]),
                            'unit_id' => $unit[$key],
                        ];
                    }
                }

                $this->productUtil->createSingleProductVariation($product->id, $product->sku, $request->input('item_level_purchase_price_total'), $request->input('purchase_price_inc_tax'), $request->input('profit_percent'), $request->input('selling_price'), $request->input('selling_price_inc_tax'), $combo_variations, $request->input('ean'));
            }

            //Add product racks details.
            $product_racks = $request->get('product_racks', null);
            if (! empty($product_racks)) {
                $this->productUtil->addRackDetails($business_id, $product->id, $product_racks);
            }

            //Set Module fields
            if (! empty($request->input('has_module_data'))) {
                $this->moduleUtil->getModuleData('after_product_saved', ['product' => $product, 'request' => $request]);
            }

            Media::uploadMedia($product->business_id, $product, $request, 'product_brochure', true);

            DB::commit();
            $output = ['success' => 1,
                'msg' => __('product.product_added_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];

            return redirect('products')->with('status', $output);
        }

        if ($request->input('submit_type') == 'submit_n_add_opening_stock') {
            // A tela de estoque inicial é Blade. Num envio pela tela React (visita Inertia), o 302 traria
            // o HTML dela para dentro da página; Inertia::location faz o navegador abrir a página inteira.
            // O envio pelo Blade segue com o mesmo redirect de sempre (Create.charter.md, exceção 2026-11-06).
            if ($request->header('X-Inertia')) {
                return Inertia::location(action([\App\Http\Controllers\OpeningStockController::class, 'add'], ['product_id' => $product->id]));
            }

            return redirect()->action([\App\Http\Controllers\OpeningStockController::class, 'add'],
                ['product_id' => $product->id]
            );
        } elseif ($request->input('submit_type') == 'submit_n_add_selling_prices') {
            return redirect()->action([\App\Http\Controllers\ProductController::class, 'addSellingPrices'],
                [$product->id]
            );
        } elseif ($request->input('submit_type') == 'save_n_add_another') {
            return redirect()->action([\App\Http\Controllers\ProductController::class, 'create']
            )->with('status', $output);
        }

        return redirect('products')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('product.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104).
        // React padrão (2026-12-17): o GET de página inteira (link aberto numa aba nova) também abre a
        // ficha React. Antes ele recebia o fragmento `view-modal`, sem layout. O fragmento continua só
        // para o XHR legado (`public/js/product.js` → linha de detalhe da lista Blade).
        if (request()->header('X-Inertia') || ! request()->ajax()) {
            $product = Product::where('business_id', $business_id)
                ->with(['variations', 'variations.product_variation', 'category', 'sub_category', 'brand', 'unit'])
                ->findOrFail($id);

            // Resolvido uma vez, fora da closure deferida (a permissão não muda entre variações).
            $podeVerCusto = (bool) auth()->user()->can('view_purchase_price');
            $podeVerPreco = (bool) auth()->user()->can('access_default_selling_price');

            return Inertia::render('Produto/Show', [
                'product' => [
                    'id' => (int) $product->id,
                    'name' => (string) $product->name,
                    'sku' => (string) ($product->sku ?? ''),
                    'type' => (string) $product->type,
                    'category' => $product->category?->name,
                    'subCategory' => $product->sub_category?->name,
                    'brand' => $product->brand?->name,
                    'unit' => $product->unit?->actual_name,
                    'enableStock' => (bool) $product->enable_stock,
                    'alertQuantity' => $product->alert_quantity ? (string) $product->alert_quantity : null,
                    // O cadastro antigo grava HTML do editor; a ficha mostra texto.
                    'productDescription' => trim(html_entity_decode(strip_tags((string) preg_replace('#<br\s*/?>|</(p|div|li)>#i', "\n", (string) $product->product_description)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: null,
                    // Sem foto cadastrada vem nulo: `image_url` devolveria a imagem genérica do sistema.
                    'image' => $product->image ? $product->image_url : null,
                ],
                'rackDetails' => Inertia::defer(fn () => $this->locaisDaFicha($business_id, $product)),
                // UC-PSHOW-01 — a ficha Blade que o operador realmente abre (`view-modal.blade.php`
                // + os 3 partials de detalhe) envolve preço de compra e de venda em
                // `@can('view_purchase_price')` / `@can('access_default_selling_price')`, e o
                // Delphi faz o campo SUMIR (`AR-PROD-015`, `liedtCusto.Visible := GetPodeVerCustos`).
                // A chave NÃO é emitida: `0`/`null` afirmaria um valor que o usuário não pode ver.
                'variations' => Inertia::defer(function () use ($product, $podeVerCusto, $podeVerPreco) {
                    return $product->variations->map(function ($v) use ($podeVerCusto, $podeVerPreco) {
                        $variacao = [
                            'id' => (int) $v->id,
                            // UC-PSHOW-04: o eixo vai junto ("Cor - Azul"), como na lista.
                            'name' => $v->name === 'DUMMY'
                                ? 'Única'
                                : trim(($v->product_variation?->name ?? '') . ' - ' . $v->name, ' -'),
                            'sku' => (string) ($v->sub_sku ?? ''),
                        ];

                        if ($podeVerCusto) {
                            $variacao['defaultPurchasePrice'] = (float) ($v->default_purchase_price ?? 0);
                        }
                        if ($podeVerPreco) {
                            $variacao['defaultSellPrice'] = (float) ($v->sell_price_inc_tax ?? 0);
                        }

                        return $variacao;
                    })->all();
                }),
                'permissions' => [
                    'update' => auth()->user()->can('product.update'),
                    'delete' => auth()->user()->can('product.delete'),
                    // UC-PSHOW-08 (#10765): "Locais de armazenagem" para quem só tem `product.armazenagem`.
                    'armazenagem' => auth()->user()->can('product.armazenagem'),
                    // EAGER: 2 booleanos já resolvidos. O `.tsx` aplica default fail-closed,
                    // então ausência da prop nunca vira permissão.
                    'view_purchase_price' => $podeVerCusto,
                    'access_default_selling_price' => $podeVerPreco,
                ],
            ]);
        }

        $details = $this->productUtil->getRackDetails($business_id, $id, true);

        return view('product.show')->with(compact('details'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    /**
     * UC-PEDIT-16 — preço gravado do produto simples para a tela Editar React: a variação única,
     * com os valores sem imposto (os "com imposto" a tela deriva da alíquota, como no cadastro).
     * Também é o preço com que a cópia do simples abre no Novo produto (UC-PCAD-41).
     *
     * @return array{variacaoId: int, compra: float, margem: float, venda: float}|null
     */
    private function precoSimplesDoProduto(Product $product): ?array
    {
        if ($product->type !== 'single') {
            return null;
        }
        $variacao = Variation::where('product_id', $product->id)->orderBy('id')->first();
        if ($variacao === null) {
            return null;
        }

        $preco = [
            'variacaoId' => (int) $variacao->id,
            'compra' => (float) $variacao->default_purchase_price,
            'margem' => (float) $variacao->profit_percent,
            'venda' => (float) $variacao->default_sell_price,
        ];
        $semCusto = app(ProdutoSemCusto::class); // UC-EST-92

        return $semCusto->esconde((int) $product->business_id) ? $semCusto->semCusto($preco) : $preco;
    }

    /**
     * UC-PEDIT-32: a grade do produto variável para a tela Editar React. Uma linha por variação, na
     * ordem de cadastro, com os três valores sem imposto (os "com imposto" a tela deriva da alíquota,
     * como no produto simples). Produto simples e composição: null.
     *
     * @return array{modelo: string, linhas: list<array{variacaoId: int, valor: string, subSku: string, ean: string, compra: float, margem: float, venda: float}>}|null
     */
    /**
     * UC-PCAD-40: a grade do variável para a cópia, como o `getProductVariationFormPart` com
     * `action=duplicate` monta no Blade (`edit_product_variation_row.blade.php`): o mesmo modelo,
     * os mesmos valores e os preços sem imposto de cada um, e o sub-SKU em branco para o servidor
     * gerar um novo (o do original já é de outro produto). Só variações do produto duplicado, que
     * já veio da empresa da sessão [T0].
     */
    private function gradeParaDuplicar(Product $product): ?array
    {
        if ($product->type !== 'variable') {
            return null;
        }
        $modeloId = ProductVariation::where('product_id', $product->id)->orderBy('id')->value('variation_template_id');
        $valores = Variation::where('product_id', $product->id)
            ->orderBy('product_variation_id')->orderBy('id')
            ->get(['name', 'default_purchase_price', 'profit_percent', 'default_sell_price'])
            ->map(fn (Variation $v) => [
                'nome' => (string) $v->name,
                'compra' => (float) $v->default_purchase_price,
                'margem' => (float) $v->profit_percent,
                'venda' => (float) $v->default_sell_price,
            ])->values()->all();
        if ($valores === []) {
            return null;
        }

        return ['modeloId' => $modeloId !== null ? (int) $modeloId : null, 'valores' => $valores];
    }

    private function gradeDoProdutoVariavel(Product $product): ?array
    {
        if ($product->type !== 'variable') {
            return null;
        }
        $linhas = Variation::where('product_id', $product->id)
            ->orderBy('product_variation_id')->orderBy('id')
            ->get(['id', 'name', 'sub_sku', 'ean', 'default_purchase_price', 'profit_percent', 'default_sell_price'])
            ->map(fn (Variation $v) => [
                'variacaoId' => (int) $v->id,
                'valor' => (string) $v->name,
                'subSku' => (string) $v->sub_sku,
                'ean' => (string) $v->ean,
                'compra' => (float) $v->default_purchase_price,
                'margem' => (float) $v->profit_percent,
                'venda' => (float) $v->default_sell_price,
            ])->values()->all();
        $semCusto = app(ProdutoSemCusto::class); // UC-EST-92
        if ($semCusto->esconde((int) $product->business_id)) {
            $linhas = array_map($semCusto->semCusto(...), $linhas);
        }
        $modelo = (string) (ProductVariation::where('product_id', $product->id)->orderBy('id')->value('name') ?? '');

        return ['modelo' => $modelo, 'linhas' => $linhas];
    }

    /**
     * UC-PEDIT-32: grava as linhas da grade que a tela Editar React mandou (`variacoes_editadas`,
     * chave = id da variação). Só vêm as linhas mexidas: a que não vem fica como está, nada é apagado
     * e o nome do valor não muda. O caminho do Blade (`product_variation_edit`) é outro: reescreve a
     * grade inteira e apaga a variação que falta. A variação tem que ser DESTE produto [T0]: id alheio
     * -> ModelNotFoundException -> rollback do update inteiro.
     */
    private function gravarGradeEditada(Product $product, mixed $linhas): void
    {
        if (! is_array($linhas)) {
            return;
        }
        $colunas = [
            'default_purchase_price' => 'dpp',
            'dpp_inc_tax' => 'dpp_inc_tax',
            'profit_percent' => 'profit_percent',
            'default_sell_price' => 'dsp',
            'sell_price_inc_tax' => 'dsp_inc_tax',
        ];
        foreach ($linhas as $variacaoId => $linha) {
            $variacao = Variation::where('product_id', $product->id)->findOrFail((int) $variacaoId);
            if (! is_array($linha)) {
                continue;
            }
            // Ausência = a tela não declarou -> preserva (REGRA MESTRE: ausente não vira num_uf(null) = 0).
            foreach ($colunas as $coluna => $chave) {
                if (array_key_exists($chave, $linha)) {
                    $variacao->{$coluna} = $this->productUtil->num_uf($linha[$chave]);
                }
            }
            $subSku = trim((string) ($linha['sub_sku'] ?? ''));
            if ($subSku !== '') {
                $variacao->sub_sku = $subSku;
            }
            if (array_key_exists('ean', $linha)) {
                $variacao->ean = CodigoDeBarras::valido($linha['ean']);
            }
            $variacao->save();
        }
    }

    public function edit($id)
    {
        $user = auth()->user();
        if (! $user->can('product.update')) {
            // UC-PEDIT-23 (#10765): só com `product.armazenagem`, o Editar abre só com os locais.
            if (! $user->can('product.armazenagem')) {
                abort(403, 'Unauthorized action.');
            }

            return $this->editSoArmazenagem((int) request()->session()->get('user.business_id'), (int) $id);
        }

        $business_id = request()->session()->get('user.business_id');
        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);
        $taxes = $tax_dropdown['tax_rates'];
        $tax_attributes = $tax_dropdown['attributes'];

        $barcode_types = $this->barcode_types;

        $product = Product::where('business_id', $business_id)
                            ->with(['product_locations'])
                            ->where('id', $id)
                            ->firstOrFail();
        abort_if($product->estaExcluido(), 409, Product::MSG_EXCLUIDO);

        //Sub-category
        $sub_categories = [];
        $sub_categories = Category::where('business_id', $business_id)
                        ->where('parent_id', $product->category_id)
                        ->pluck('name', 'id')
                        ->toArray();
        $sub_categories = ['' => 'None'] + $sub_categories;

        $default_profit_percent = request()->session()->get('business.default_profit_percent');

        //Get units.
        $units = Unit::forDropdown($business_id, true);
        $sub_units = $this->productUtil->getSubUnits($business_id, $product->unit_id, true);

        //Get all business locations
        $business_locations = BusinessLocation::forDropdown($business_id);
        //Rack details
        $rack_details = $this->productUtil->getRackDetails($business_id, $id);

        $selling_price_group_count = SellingPriceGroup::countSellingPriceGroups($business_id);

        $module_form_parts = $this->moduleUtil->getModuleData('product_form_part');
        $product_types = $this->product_types();
        $common_settings = session()->get('business.common_settings');
        $warranties = Warranty::forDropdown($business_id);

        //product screen view from module
        $pos_module_data = $this->moduleUtil->getModuleData('get_product_screen_top_view');

        $alert_quantity = ! is_null($product->alert_quantity) ? $this->productUtil->num_f($product->alert_quantity, false, null, true) : null;

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104)
        // Mesma regra do Novo (abreCadastroReact): visita Inertia sempre abre o React; GET de página
        // inteira (F5, link direto) abre o React só com a chave da empresa ligada; `?classico=1` volta
        // ao Blade. Até 2026-11-25 o GET de página inteira servia sempre o Blade.
        if ($this->abreCadastroReact((int) $business_id)) {
            $naturezaFiscal = $this->naturezaFiscalDoProduto((int) $business_id, (int) $id);

            return Inertia::render('Produto/Edit', [
                'versao' => MesmaVersao::de($product, MesmaVersao::precos((int) $product->id)),
                'product' => [
                    'id' => (int) $product->id,
                    'name' => (string) $product->name,
                    'sku' => (string) ($product->sku ?? ''),
                    // UC-PEDIT-45: o EAN do simples e do kit; o variável tem um por linha da grade.
                    'ean' => $product->type === 'variable' ? '' : (string) (Variation::where('product_id', $product->id)->orderBy('id')->value('ean') ?? ''),
                    'type' => (string) $product->type,
                    'brandId' => $product->brand_id,
                    'unitId' => $product->unit_id,
                    'subUnitIds' => $product->sub_unit_ids,
                    // UC-PEDIT-27: o IMEI / nº de série volta no envio; sem ele o update() mantém o gravado.
                    'enableSrNo' => (bool) $product->enable_sr_no,
                    'categoryId' => $product->category_id,
                    'subCategoryId' => $product->sub_category_id,
                    'tax' => $product->tax,
                    'taxType' => $product->tax_type ?? 'exclusive',
                    'origemMercadoria' => (int) ($product->origem_mercadoria ?? 0),
                    // UC-PEDIT-37: o tipo do item (null = não informado) e, só leitura, como o tipo
                    // veio do Delphi (null quando o produto não veio de lá).
                    'tipoItem' => \App\Domain\Produto\TipoDoItem::normalizar($product->getAttribute('tipo_item')),
                    'tipoOrigem' => \App\Domain\Produto\TipoDoItem::origem($product->getAttribute('tipo_origem_nome'), $product->getAttribute('tipo_origem_modelo')),
                    // UC-PEDIT-44: como o kit sai na nota (null = segue a empresa) e o que a empresa escolheu.
                    'kitNaNota' => $product->getAttribute('kit_na_nota'),
                    'kitNaNotaDaEmpresa' => $product->getAttribute('type') === 'combo' ? $this->kitNaNotaDaEmpresa((int) $business_id) : null,
                    'ncm' => (string) ($product->ncm ?? ''),
                    'cest' => (string) ($product->cest ?? ''),
                    'pesoLiquido' => $product->peso_liquido ?? null,
                    // CU-PROD-20: o local padrão de armazenagem (null = sem padrão).
                    'localPadraoId' => $product->local_padrao_id !== null ? (int) $product->local_padrao_id : null,
                    // CU-PROD-21: a política de preço e a margem alvo (só com `margem`).
                    'politicaPreco' => (string) ($product->politica_preco ?? 'fixo'),
                    'margemAlvoPct' => $product->margem_alvo_pct !== null ? (float) $product->margem_alvo_pct : null,
                    'larguraCm' => $product->largura_cm ?? null,
                    'alturaCm' => $product->altura_cm ?? null,
                    'comprimentoCm' => $product->comprimento_cm ?? null,
                    // UC-PEDIT-14: natureza fiscal decidida pelo contador (null = sem decisão registrada).
                    'naturezaFiscal' => $naturezaFiscal,
                    'barcodeType' => (string) ($product->barcode_type ?? 'C128'),
                    'enableStock' => (bool) $product->enable_stock,
                    // UC-PEDIT-36 (AR-PROD-004, paridade Delphi): "Última alteração", só leitura. O
                    // updated_at é gravado no fuso da empresa (middleware Timezone) e lido no mesmo fuso,
                    // então sai como está, sem o +3h do format_date. Formato pt-BR fixo.
                    'ultimaAlteracao' => $product->updated_at ? $product->updated_at->format('d/m/Y H:i') : null,
                    // Número, e não o texto formatado: a caixa é numérica e "10,00" abria vazia (UC-PEDIT-40).
                    'alertQuantity' => $product->getAttribute('alert_quantity') !== null ? (float) $product->getAttribute('alert_quantity') : null,
                    // UC-PEDIT-40: campos do Blade que só vão no envio quando a pessoa mexe.
                    'notForSelling' => (bool) $product->not_for_selling,
                    'secondaryUnitId' => $product->secondary_unit_id,
                    'preparationTime' => $product->preparation_time_in_minutes,
                    'woocommerceDisableSync' => (bool) $product->getAttribute('woocommerce_disable_sync'),
                    'repairModelId' => $product->getAttribute('repair_model_id'),
                    'weight' => $product->weight,
                    'productDescription' => $product->product_description,
                    'productLocations' => $product->product_locations->pluck('id')->all(),
                    'image' => $product->image_url,
                    // UC-PEDIT-29: o folheto gravado, para a tela mostrar e trocar.
                    'folheto' => $this->folhetoDoProduto($product),
                    'warrantyId' => $product->warranty_id,
                    // UC-PEDIT-10: o update() grava '' em todo campo personalizado que não vem no
                    // request e, com a empresa usando validade, zera a validade que não vem. A tela
                    // recebe o valor gravado dos 20 campos e da validade para devolvê-los no envio.
                    'camposPersonalizados' => $this->valoresCamposPersonalizados($product),
                    'expiryPeriod' => $product->expiry_period !== null ? (float) $product->expiry_period : null,
                    'expiryPeriodType' => $product->expiry_period_type,
                    // UC-PEDIT-16: o preço gravado do produto simples (a variação única), como o
                    // edit_single_product_form_part.blade.php mostra. Variável e composto: null.
                    'precoSimples' => $this->precoSimplesDoProduto($product),
                    // UC-PEDIT-32: a grade do produto variável (uma linha por variação, preço sem imposto).
                    'gradeVariavel' => $this->gradeDoProdutoVariavel($product),
                ],
                // UC-PEDIT-24: os campos personalizados com o nome que a empresa deu.
                'camposDaEmpresa' => $this->camposPersonalizadosDaEmpresa(),
                // UC-PEDIT-28: o "+" de unidade e de marca, com a permissão de cada cadastro (como o Blade).
                'podeCriarUnidade' => auth()->user()->can('unit.create'),
                'podeCriarMarca' => auth()->user()->can('brand.create'),
                ...$this->camposOpcionaisDaTela($common_settings, $module_form_parts, $pos_module_data),
                // UC-PEDIT-40: a validade, nas mesmas condições do Blade (escondida com a validade lançada na compra).
                'enableExpiry' => session('business.enable_product_expiry') == 1,
                'expiryType' => (string) session('business.expiry_type'),
                // UC-PEDIT-25 · UC-PEDIT-26: subcategorias e sub-unidades, só se a empresa as usa.
                'subcategoriasPorCategoria' => $this->subcategoriasPorCategoria((int) $business_id),
                'subUnidadesPorUnidade' => $this->subUnidadesPorUnidade((int) $business_id),
                'categories' => $categories,
                'brands' => $brands,
                'units' => $units,
                'subUnits' => $sub_units,
                'taxes' => $taxes,
                'taxAttributes' => $tax_attributes,
                'barcodeTypes' => $barcode_types,
                'subCategories' => $sub_categories,
                'businessLocations' => $business_locations,
                'rackDetails' => $rack_details,
                // CU-PROD-20: o "Em estoque" de cada local, só leitura. Um SUM agrupado de um produto
                // (rápido como os outros dados do Editar), por isso vem junto e não deferido.
                'saldoPorLocal' => $product->enable_stock ? (object) $this->saldoPorLocal((int) $business_id, (int) $product->id) : (object) [],
                'enderecoNoEstoque' => $this->enderecoNoEstoque(),
                'productTypes' => $product_types,
                'warranties' => $warranties,
                'permissions' => [
                    'opening_stock' => $this->podeEstoqueInicial((int) $business_id),
                    'delete' => auth()->user()->can('product.delete'),
                ],
                // UC-PEDIT-35: "Salvar e adicionar preços por grupo" só aparece com grupo cadastrado, como no Blade.
                'sellingPriceGroupCount' => (int) $selling_price_group_count,
                'metodoCusto' => $this->metodoCustoDoFormulario($module_form_parts),
                'margemMinima' => app(ProdutoSemCusto::class)->esconde((int) $business_id) ? null : $this->margemMinimaDaEmpresa((int) $business_id),
                // CU-PROD-22 (opção A): card "Produção", só leitura. Lê o banco, então vem depois.
                'producao' => Inertia::defer(fn () => $this->producaoDoProduto((int) $business_id, $product, $naturezaFiscal)),
                // UC-VLOJ-160: coleção e estação da peça (chave `colecao`; desligada, a prop não vai).
                ...app(\App\Services\Loja\ColecaoDaPeca::class)->paraOCadastro((int) $business_id, $product),
            ]);
        }

        return view('product.edit')
                ->with(compact('categories', 'brands', 'units', 'sub_units', 'taxes', 'tax_attributes', 'barcode_types', 'product', 'sub_categories', 'default_profit_percent', 'business_locations', 'rack_details', 'selling_price_group_count', 'module_form_parts', 'product_types', 'common_settings', 'warranties', 'pos_module_data', 'alert_quantity'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\Response
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        // Multi-tenant Tier 0 (ADR 0093 · UC-PEDIT-03): guard de 404 FORA do try. Um 404 lançado
        // DENTRO do try seria engolido pelo catch (\Exception) abaixo → redirect success:0 = 302 (o
        // mesmo buraco cross-tenant do #4300, SellingPrices). Este firstOrFail propaga a
        // ModelNotFoundException pro handler → 404 REAL quando o id é de outro business. O edit()
        // (GET) já fazia isso (:872-875); só o update() ficou pra trás com first() → atribuição de
        // propriedade em null → 500 (ver resources/js/Pages/Produto/Edit.casos.md · UC-PEDIT-03).
        // Query separada DE PROPÓSITO — não atribui a $product pra NÃO narrowar o Product|null do
        // `$product = ...->first()` de baixo (preserva o phpstan-baseline; custo = 1 SELECT indexado
        // por (business_id, id) num fluxo raro de edição).
        $alvo = Product::where('business_id', $business_id)
                ->where('id', $id)
                ->firstOrFail();
        // UC-PIDX-45: o excluído só se edita depois de restaurar.
        abort_if($alvo->estaExcluido(), 409, Product::MSG_EXCLUIDO);
        if ($request->filled('_versao')) {
            MesmaVersao::conferir($request, $alvo, MesmaVersao::precos((int) $alvo->id)); // UC-PEDIT-43
        }
        // UC-EST-92: de quem não vê o custo, nem o custo nem a % de lucro são aceitos; o gravado fica.
        $semCusto = app(ProdutoSemCusto::class);
        $escondeCusto = $semCusto->esconde((int) $business_id);
        if ($escondeCusto && ! $semCusto->limpar($request)) {
            return back()->with('status', ['success' => 0, 'msg' => \App\Http\Middleware\PrecoDeCompraSoParaQuemVe::AVISO]);
        }
        $vendasAntes = $escondeCusto ? $semCusto->vendas((int) $alvo->id) : [];

        $this->recusarVinculoDeOutraEmpresa($request, (int) $business_id, $alvo);
        $this->exigirNomeEUnidade($request);
        $this->validarTamanhos($request);
        $this->recusarPrecoNegativo($request);
        $this->validarSubSkusDaGradeEditada($request, (int) $business_id, $alvo);
        $this->validarOrigemMercadoria($request);
        $this->validarTipoDoItem($request);
        $this->validarKitNaNota($request);
        $this->validarNcm($request);
        $this->validarCest($request);
        $this->validarPesoEDimensoes($request);
        $this->validarLocaisDeArmazenagem($request, (int) $business_id, (int) $id);
        $this->validarPoliticaDePreco($request);
        $this->recusarNumeroMalFormado($request);
        // UC-PCAD-34: só confere o SKU que mudou. Um SKU repetido que já estava gravado não impede
        // de editar o resto do produto.
        if (trim((string) $request->input('sku')) !== trim((string) $alvo->sku)) {
            $this->validarSkuDigitado($request, (int) $business_id, (int) $id);
        }
        $this->validarEans($request, (int) $business_id, $alvo);
        app(\App\Services\Loja\ColecaoDaPeca::class)->validar($request, (int) $business_id); // UC-VLOJ-160
        // CU-PROD-20 (#10765): o retrato dos locais antes da edição, para o histórico.
        $armazenagemAntes = $this->armazenagemAtual((int) $business_id, (int) $id);

        try {
            $product_details = $request->only(['name', 'brand_id', 'unit_id', 'category_id', 'tax', 'barcode_type', 'sku', 'alert_quantity', 'tax_type', 'weight', 'product_description', 'sub_unit_ids', 'preparation_time_in_minutes', 'product_custom_field1', 'product_custom_field2', 'product_custom_field3', 'product_custom_field4', 'product_custom_field5', 'product_custom_field6', 'product_custom_field7', 'product_custom_field8', 'product_custom_field9', 'product_custom_field10', 'product_custom_field11', 'product_custom_field12', 'product_custom_field13', 'product_custom_field14', 'product_custom_field15', 'product_custom_field16', 'product_custom_field17', 'product_custom_field18', 'product_custom_field19', 'product_custom_field20',]);

            DB::beginTransaction();

            $product = Product::where('business_id', $business_id)
                                ->where('id', $id)
                                ->with(['product_variations'])
                                ->first();

            $module_form_fields = $this->moduleUtil->getModuleFormField('product_form_fields');
            if (! empty($module_form_fields)) {
                // UC-PEDIT-40: ausência preserva, como nas outras chaves. A caixa do Blade declara o desligamento
                // com o hidden 0; a tela React só manda quando a pessoa mexe.
                foreach ($module_form_fields as $column) {
                    if ($request->has($column)) {
                        $product->$column = $request->input($column);
                    }
                }
            }

            $product->name = $product_details['name'];
            $product->brand_id = $product_details['brand_id'];
            $product->unit_id = $product_details['unit_id'];
            $product->category_id = $product_details['category_id'];
            $product->tax = $product_details['tax'];
            $product->barcode_type = $product_details['barcode_type'];
            $product->sku = $product_details['sku'];
            if ($request->has('alert_quantity')) { // UC-PEDIT-42: ausência preserva; vazio tira o mínimo
                $product->alert_quantity = ! empty($product_details['alert_quantity']) ? $this->productUtil->num_uf($product_details['alert_quantity']) : $product_details['alert_quantity'];
            }
            $product->tax_type = $product_details['tax_type'];
            $product->weight = $product_details['weight'];
            // Origem da mercadoria: só muda quando o formulário manda (o Blade não manda e não
            // pode zerar a origem que alguém escolheu na tela React).
            if ($request->filled('origem_mercadoria')) {
                $product->origem_mercadoria = (int) $request->input('origem_mercadoria');
            }
            // UC-PEDIT-44: só muda quando o campo vem, e só na composição. Vazio = segue a empresa.
            if ($request->has('kit_na_nota') && $product->getAttribute('type') === 'combo') {
                $product->setAttribute('kit_na_nota', $request->input('kit_na_nota') ?: null);
            }
            // Tipo do item: só muda quando o campo vem (o Blade não manda). Vazio = não informado.
            if ($request->has('tipo_item')) {
                $product->setAttribute('tipo_item', \App\Domain\Produto\TipoDoItem::normalizar($request->input('tipo_item')));
            }
            // NCM (UC-PEDIT-11): só muda quando o campo vem. O Blade não manda, e a tela React só
            // manda quando a pessoa mexeu no NCM. Vazio é "sem NCM": volta ao '0' da coluna.
            // setAttribute: a coluna `ncm` só existe no dump do schema, não numa migration, e o
            // Larastan (que lê as migrations) não a enxerga como propriedade do model.
            if ($request->has('ncm')) {
                $product->setAttribute('ncm', $request->filled('ncm') ? (string) $request->input('ncm') : '0');
            }
            // CEST (UC-PEDIT-12): mesma regra do NCM. Vazio é "sem CEST": a coluna volta a nula.
            if ($request->has('cest')) {
                $product->setAttribute('cest', $request->filled('cest') ? (string) $request->input('cest') : null);
            }
            // Peso líquido e dimensões (UC-PEDIT-13): só mexe no campo que vem; vazio volta a nulo.
            // O Blade não manda nenhum dos quatro e não muda nada.
            foreach (self::PESO_E_DIMENSOES as $campo) {
                if ($request->has($campo)) {
                    $product->setAttribute($campo, $request->filled($campo) ? $request->input($campo) : null);
                }
            }
            // Local padrão (CU-PROD-20): só mexe quando a chave vem; vazio volta a nulo. O Blade não manda.
            if ($request->has('local_padrao_id')) {
                $product->setAttribute('local_padrao_id', $request->filled('local_padrao_id') ? (int) $request->input('local_padrao_id') : null);
            }
            // Política de preço (CU-PROD-21): só mexe quando vem. O Blade não manda e não muda nada.
            if ($request->filled('politica_preco')) {
                foreach ($this->politicaDePrecoDoEnvio($request) as $coluna => $valor) {
                    $product->setAttribute($coluna, $valor);
                }
            }
            // UC-VLOJ-160: coleção e estação só mudam quando vêm (e com a chave ligada).
            foreach (app(\App\Services\Loja\ColecaoDaPeca::class)->doPedido($request, (int) $business_id) as $coluna => $valor) {
                $product->setAttribute($coluna, $valor);
            }
            $product->product_custom_field1 = $product_details['product_custom_field1'] ?? '';
            $product->product_custom_field2 = $product_details['product_custom_field2'] ?? '';
            $product->product_custom_field3 = $product_details['product_custom_field3'] ?? '';
            $product->product_custom_field4 = $product_details['product_custom_field4'] ?? '';
            $product->product_custom_field5 = $product_details['product_custom_field5'] ?? '';
            $product->product_custom_field6 = $product_details['product_custom_field6'] ?? '';
            $product->product_custom_field7 = $product_details['product_custom_field7'] ?? '';
            $product->product_custom_field8 = $product_details['product_custom_field8'] ?? '';
            $product->product_custom_field9 = $product_details['product_custom_field9'] ?? '';
            $product->product_custom_field10 = $product_details['product_custom_field10'] ?? '';
            $product->product_custom_field11 = $product_details['product_custom_field11'] ?? '';
            $product->product_custom_field12 = $product_details['product_custom_field12'] ?? '';
            $product->product_custom_field13 = $product_details['product_custom_field13'] ?? '';
            $product->product_custom_field14 = $product_details['product_custom_field14'] ?? '';
            $product->product_custom_field15 = $product_details['product_custom_field15'] ?? '';
            $product->product_custom_field16 = $product_details['product_custom_field16'] ?? '';
            $product->product_custom_field17 = $product_details['product_custom_field17'] ?? '';
            $product->product_custom_field18 = $product_details['product_custom_field18'] ?? '';
            $product->product_custom_field19 = $product_details['product_custom_field19'] ?? '';
            $product->product_custom_field20 = $product_details['product_custom_field20'] ?? '';

            $product->product_description = $product_details['product_description'];
            $product->sub_unit_ids = ! empty($product_details['sub_unit_ids']) ? $product_details['sub_unit_ids'] : null;
            // UC-PEDIT-06: a chave pode NÃO vir no payload — o `only()` acima só devolve o que o
            // request mandou, e a tela React envia 18 das 33+ chaves que este writer lê. O acesso
            // cru gerava `Undefined array key` → ErrorException → engolida pelo `catch (\Exception)`
            // do fim do método → redirect SEM gravar nada (falha silenciosa, pior que 500).
            // Ver resources/js/Pages/Produto/Edit.casos.md · UC-PEDIT-06.
            if (array_key_exists('preparation_time_in_minutes', $product_details)) {
                $product->preparation_time_in_minutes = $product_details['preparation_time_in_minutes'];
            }
            // UC-PEDIT-46: com a garantia desligada na empresa, a tela antiga não manda o campo, e a do produto fica.
            if ($request->has('warranty_id')) {
                $product->warranty_id = ! empty($request->input('warranty_id')) ? $request->input('warranty_id') : null;
            }
            // UC-PEDIT-40: ausência preserva. O Blade também não manda o campo quando a empresa não usa a segunda unidade.
            if ($request->has('secondary_unit_id')) {
                $product->secondary_unit_id = ! empty($request->input('secondary_unit_id')) ? $request->input('secondary_unit_id') : null;
            }

            // UC-PEDIT-05 `[V0]` — AR-PROD-051/056 + REGRA MESTRE (memory/proibicoes.md, eixo
            // ESTOQUE): editar a ficha do produto NÃO é o gesto que liga/desliga o controle de
            // estoque. Ausência da chave = "o formulário não declarou nada sobre isto" → PRESERVA.
            // O desligar continua possível porque o form DECLARA o valor: o Blade manda
            // `<input type="hidden" name="enable_stock" value="0">` antes do checkbox
            // (resources/views/product/edit.blade.php), então desmarcar envia 0 explícito.
            if ($request->has('enable_stock')) {
                $product->enable_stock = $request->input('enable_stock') == 1 ? 1 : 0;
            }

            // UC-PEDIT-07 — AR-PROD-003/042: ausência não é "desmarcar". Mesmo contrato do
            // enable_stock acima (hidden 0 no Blade declara o desligamento).
            if ($request->has('not_for_selling')) {
                $product->not_for_selling = $request->input('not_for_selling') == 1 ? 1 : 0;
            }

            if (! empty($request->input('sub_category_id'))) {
                $product->sub_category_id = $request->input('sub_category_id');
            } else {
                $product->sub_category_id = null;
            }

            $expiry_enabled = $request->session()->get('business.enable_product_expiry');
            if (! empty($expiry_enabled)) {
                if (! empty($request->input('expiry_period_type')) && ! empty($request->input('expiry_period')) && ($product->enable_stock == 1)) {
                    $product->expiry_period_type = $request->input('expiry_period_type');
                    $product->expiry_period = $this->productUtil->num_uf($request->input('expiry_period'));
                } else {
                    $product->expiry_period_type = null;
                    $product->expiry_period = null;
                }
            }

            // UC-PEDIT-07 — mesmo contrato do enable_stock/not_for_selling: ausência preserva,
            // hidden 0 do Blade declara o desligamento.
            if ($request->has('enable_sr_no')) {
                $product->enable_sr_no = $request->input('enable_sr_no') == 1 ? 1 : 0;
            }

            //upload document
            $file_name = $this->productUtil->uploadFile($request, 'image', config('constants.product_img_path'), 'image');
            if (! empty($file_name)) {

                //If previous image found then remove
                if (! empty($product->image_path) && file_exists($product->image_path)) {
                    unlink($product->image_path);
                }

                $product->image = $file_name;
                //If product image is updated update woocommerce media id
                if (! empty($product->woocommerce_media_id)) {
                    $product->woocommerce_media_id = null;
                }
            }

            $product->save();
            $product->touch();

            event(new ProductsCreatedOrModified($product, 'updated'));

            //Add product locations
            $product_locations = ! empty($request->input('product_locations')) ?
                                $request->input('product_locations') : [];

            $permitted_locations = auth()->user()->permitted_locations();
            //If not assigned location exists don't remove it
            if ($permitted_locations != 'all') {
                $existing_product_locations = $product->product_locations()->pluck('id');

                foreach ($existing_product_locations as $pl) {
                    if (! in_array($pl, $permitted_locations)) {
                        $product_locations[] = $pl;
                    }
                }
            }

            $product->product_locations()->sync($product_locations);

            if ($product->type == 'single') {
                $single_data = $request->only(['single_variation_id', 'single_dpp', 'single_dpp_inc_tax', 'single_dsp_inc_tax', 'profit_percent', 'single_dsp']);

                // UC-PEDIT-06 — 2ª instância da mesma classe do `preparation_time_in_minutes`:
                // o payload da tela React não manda `single_variation_id` nem os `single_*`, e o
                // acesso cru estourava `Undefined array key` -> ErrorException -> `catch (\Exception)`
                // -> `DB::rollBack()`: a edição INTEIRA sumia (inclusive o nome já gravado acima).
                // ⚠️ Estes campos são PREÇO/custo (REGRA MESTRE, eixo VALOR) — ausência NÃO pode
                // virar `num_uf(null)` = 0. Ausência = "o formulário não declarou" -> PRESERVA.
                // O Blade (product/edit.blade.php) manda os 6, então nada muda pra ele.
                if (array_key_exists('single_variation_id', $single_data)) {
                    // UC-PEDIT-16 [T0]: a variação tem que ser DESTE produto (o produto já é da empresa).
                    // `Variation::find` cru aceitava o id de uma variação de outra empresa e regravava
                    // o preço dela. Id alheio -> ModelNotFoundException -> rollback, nada grava.
                    $variation = Variation::where('product_id', $product->id)->findOrFail($single_data['single_variation_id']);

                    $variation->sub_sku = $product->sku;
                    if (array_key_exists('single_dpp', $single_data)) {
                        $variation->default_purchase_price = $this->productUtil->num_uf($single_data['single_dpp']);
                    }
                    if (array_key_exists('single_dpp_inc_tax', $single_data)) {
                        $variation->dpp_inc_tax = $this->productUtil->num_uf($single_data['single_dpp_inc_tax']);
                    }
                    if (array_key_exists('profit_percent', $single_data)) {
                        $variation->profit_percent = $this->productUtil->num_uf($single_data['profit_percent']);
                    }
                    if (array_key_exists('single_dsp', $single_data)) {
                        $variation->default_sell_price = $this->productUtil->num_uf($single_data['single_dsp']);
                    }
                    if (array_key_exists('single_dsp_inc_tax', $single_data)) {
                        $variation->sell_price_inc_tax = $this->productUtil->num_uf($single_data['single_dsp_inc_tax']);
                    }
                    $variation->save();

                    Media::uploadMedia($product->business_id, $variation, $request, 'variation_images');
                }
            } elseif ($product->type == 'variable') {
                // UC-PEDIT-32: as linhas que a tela Editar React mexeu.
                $this->gravarGradeEditada($product, $request->input('variacoes_editadas'));

                //Update existing variations
                $input_variations_edit = $request->get('product_variation_edit');
                if (! empty($input_variations_edit)) {
                    $this->productUtil->updateVariableProductVariations($product->id, $input_variations_edit,$request->input('sku_type'));
                }

                //Add new variations created.
                $input_variations = $request->input('product_variation');
                if (! empty($input_variations)) {
                    $this->productUtil->createVariableProductVariations($product->id, $input_variations, $request->input('sku_type'));
                }
            } elseif ($product->type == 'combo' && $request->filled('combo_variation_id')) {
                // UC-PEDIT-38 [T0] [V0]: a variação tem que ser DESTE kit. Sem ela no envio (a tela Editar
                // React não manda o kit), a composição e os preços ficam como estão.

                //Create combo_variations array by combining variation_id and quantity.
                $combo_variations = [];
                if (! empty($request->input('composition_variation_id'))) {
                    $composition_variation_id = $request->input('composition_variation_id');
                    $quantity = $request->input('quantity');
                    $unit = $request->input('unit');

                    foreach ($composition_variation_id as $key => $value) {
                        $combo_variations[] = [
                            'variation_id' => $value,
                            'quantity' => $this->productUtil->num_uf($quantity[$key]),
                            'unit_id' => $unit[$key],
                        ];
                    }
                }

                $variation = Variation::where('product_id', $product->id)->findOrFail((int) $request->input('combo_variation_id'));
                $variation->sub_sku = $product->sku;
                $variation->default_purchase_price = $this->productUtil->num_uf($request->input('item_level_purchase_price_total'));
                $variation->dpp_inc_tax = $this->productUtil->num_uf($request->input('purchase_price_inc_tax'));
                $variation->profit_percent = $this->productUtil->num_uf($request->input('profit_percent'));
                $variation->default_sell_price = $this->productUtil->num_uf($request->input('selling_price'));
                $variation->sell_price_inc_tax = $this->productUtil->num_uf($request->input('selling_price_inc_tax'));
                $variation->combo_variations = $combo_variations;
                $variation->save();
            }

            if ($escondeCusto) {
                $semCusto->refazer($product, $vendasAntes, (int) $alvo->tax !== (int) $product->tax);
            }

            // UC-PEDIT-41: o SKU do simples e do kit mora também na variação, que é onde a venda procura. A tela
            // React só manda a variação quando o preço muda; trocar só o SKU deixava a venda achando o antigo.
            if (in_array($product->type, ['single', 'combo'], true) && $product->sku !== $alvo->sku) {
                Variation::where('product_id', $product->id)->update(['sub_sku' => $product->sku]);
            }
            // UC-PEDIT-45: o EAN do simples e do kit mora na variação. Ausência preserva (o Blade não manda); vazio tira.
            if (in_array($product->type, ['single', 'combo'], true) && $request->has('ean')) {
                Variation::where('product_id', $product->id)->orderBy('id')->first()?->update(['ean' => CodigoDeBarras::valido($request->input('ean'))]);
            }

            // Endereço por local, locais novos e locais tirados (CU-PROD-20), já validados.
            $this->gravarEnderecos($request, (int) $business_id, $product);

            //Set Module fields
            if (! empty($request->input('has_module_data'))) {
                $this->moduleUtil->getModuleData('after_product_saved', ['product' => $product, 'request' => $request]);
            }

            Media::uploadMedia($product->business_id, $product, $request, 'product_brochure', true);

            DB::commit();
            $this->registrarArmazenagem($product, $armazenagemAntes);
            $output = ['success' => 1,
                'msg' => __('product.product_updated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        if ($request->input('submit_type') == 'update_n_edit_opening_stock') {
            // UC-PEDIT-35: a tela de estoque inicial é Blade. Num envio pelo Editar React (visita Inertia),
            // o 302 traria o HTML dela para dentro da página; Inertia::location abre a página inteira,
            // como o store() já faz no Novo (UC-PCAD-21). O envio pelo Blade segue com o redirect de sempre.
            if ($request->header('X-Inertia')) {
                return Inertia::location(action([\App\Http\Controllers\OpeningStockController::class, 'add'], ['product_id' => (int) $id]));
            }

            return redirect()->action([\App\Http\Controllers\OpeningStockController::class, 'add'],
                ['product_id' => $product->id]
            );
        } elseif ($request->input('submit_type') == 'submit_n_add_selling_prices') {
            return redirect()->action([\App\Http\Controllers\ProductController::class, 'addSellingPrices'],
                [$product->id]
            );
        } elseif ($request->input('submit_type') == 'save_n_add_another') {
            return redirect()->action([\App\Http\Controllers\ProductController::class, 'create']
            )->with('status', $output);
        }

        return redirect('products')->with('status', $output);
    }

    /**
     * UC-PIDX-45 (D13 · AR-PROD-022): "Excluir" não apaga. Com `product.delete`, qualquer produto pode ser
     * excluído; o cadastro vira inativo e fica marcado em `deleted_at`, some da lista e da busca da venda e da
     * compra (as duas só trazem produto ativo) e aparece em "Situação: Excluídos", de onde "Restaurar" o
     * devolve (`restaurar`). Variações, preços, estoque e histórico ficam guardados — nunca hard-delete
     * ("preserva consulta futura", [W] 2026-07-13). Antes desta mudança o produto e o estoque eram apagados,
     * e o produto com compra ou ajuste não podia ser excluído.
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('product.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = (int) request()->session()->get('user.business_id');
            $excluidos = $this->excluirProdutos($business_id, [(int) $id]);

            return $excluidos > 0
                ? ['success' => true, 'msg' => 'Produto excluído. Ele fica em "Situação: Excluídos" e pode ser restaurado.']
                : ['success' => false, 'msg' => 'Produto não encontrado.'];
        }
    }

    /**
     * UC-PIDX-45: marca os produtos da empresa como excluídos (inativos + `deleted_at`). Devolve quantos mudou.
     * Tier 0 (ADR 0093): só os ids da empresa do usuário; o de outra empresa não muda.
     */
    protected function excluirProdutos(int $business_id, array $ids): int
    {
        $produtos = Product::where('business_id', $business_id)->whereIn('id', $ids)->whereNull('deleted_at')->get();
        foreach ($produtos as $produto) {
            $produto->forceFill(['is_inactive' => 1, 'deleted_at' => now()])->save();
            event(new ProductsCreatedOrModified($produto, 'deleted'));
        }

        return $produtos->count();
    }

    /**
     * UC-PIDX-45: "Restaurar" devolve o produto excluído a Ativo, com tudo o que ele tinha. Mesma permissão do
     * Excluir. Tier 0: só produto da empresa do usuário.
     */
    public function restaurar($id)
    {
        if (! auth()->user()->can('product.delete')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');
        $produto = Product::where('business_id', $business_id)->where('id', (int) $id)->whereNotNull('deleted_at')->first();
        if ($produto === null) {
            return response()->json(['success' => false, 'msg' => 'Produto excluído não encontrado.'], 404);
        }
        $produto->forceFill(['is_inactive' => 0, 'deleted_at' => null])->save();

        return response()->json(['success' => true, 'msg' => 'Produto restaurado e ativo de novo.']);
    }

    /**
     * Get subcategories list for a category.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getSubCategories(Request $request)
    {
        if (! empty($request->input('cat_id'))) {
            $category_id = $request->input('cat_id');
            $business_id = $request->session()->get('user.business_id');
            $sub_categories = Category::where('business_id', $business_id)
                        ->where('parent_id', $category_id)
                        ->select(['name', 'id'])
                        ->get();
            $html = '<option value="">None</option>';
            if (! empty($sub_categories)) {
                foreach ($sub_categories as $sub_category) {
                    $html .= '<option value="'.$sub_category->id.'">'.$sub_category->name.'</option>';
                }
            }
            echo $html;
            exit;
        }
    }

    /**
     * Get product form parts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getProductVariationFormPart(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $business = Business::findorfail($business_id);
        $profit_percent = $business->default_profit_percent;

        $action = $request->input('action');
        if ($request->input('action') == 'add') {
            if ($request->input('type') == 'single') {
                return view('product.partials.single_product_form_part')
                        ->with(['profit_percent' => $profit_percent]);
            } elseif ($request->input('type') == 'variable') {
                $variation_templates = VariationTemplate::where('business_id', $business_id)->pluck('name', 'id')->toArray();
                $variation_templates = ['' => __('messages.please_select')] + $variation_templates;

                return view('product.partials.variable_product_form_part')
                        ->with(compact('variation_templates', 'profit_percent', 'action'));
            } elseif ($request->input('type') == 'combo') {
                return view('product.partials.combo_product_form_part')
                ->with(compact('profit_percent', 'action'));
            }
        } elseif ($request->input('action') == 'edit' || $request->input('action') == 'duplicate') {
            $product_id = $request->input('product_id');
            $action = $request->input('action');
            if ($request->input('type') == 'single') {
                $product_deatails = ProductVariation::where('product_id', $product_id)
                    ->with(['variations', 'variations.media'])
                    ->first();

                return view('product.partials.edit_single_product_form_part')
                            ->with(compact('product_deatails', 'action'));
            } elseif ($request->input('type') == 'variable') {
                $product_variations = ProductVariation::where('product_id', $product_id)
                        ->with(['variations', 'variations.media'])
                        ->get();

                return view('product.partials.variable_product_form_part')
                        ->with(compact('product_variations', 'profit_percent', 'action'));
            } elseif ($request->input('type') == 'combo') {
                $product_deatails = ProductVariation::where('product_id', $product_id)
                    ->with(['variations', 'variations.media'])
                    ->first();
                $combo_variations = $this->productUtil->__getComboProductDetails($product_deatails['variations'][0]->combo_variations, $business_id);

                $variation_id = $product_deatails['variations'][0]->id;
                $profit_percent = $product_deatails['variations'][0]->profit_percent;

                return view('product.partials.combo_product_form_part')
                ->with(compact('combo_variations', 'profit_percent', 'action', 'variation_id'));
            }
        }
    }

    /**
     * Get product form parts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getVariationValueRow(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $business = Business::findorfail($business_id);
        $profit_percent = $business->default_profit_percent;

        $variation_index = $request->input('variation_row_index');
        $value_index = $request->input('value_index') + 1;

        $row_type = $request->input('row_type', 'add');

        return view('product.partials.variation_value_row')
                ->with(compact('profit_percent', 'variation_index', 'value_index', 'row_type'));
    }

    /**
     * Get product form parts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getProductVariationRow(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $business = Business::findorfail($business_id);
        $profit_percent = $business->default_profit_percent;

        $variation_templates = VariationTemplate::where('business_id', $business_id)
                                                ->pluck('name', 'id')->toArray();
        $variation_templates = ['' => __('messages.please_select')] + $variation_templates;

        $row_index = $request->input('row_index', 0);
        $action = $request->input('action');

        return view('product.partials.product_variation_row')
                    ->with(compact('variation_templates', 'row_index', 'action', 'profit_percent'));
    }

    /**
     * Get product form parts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array<string, mixed> HTML da linha de variação + valores do modelo
     */
    public function getVariationTemplate(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $business = Business::findorfail($business_id);
        $profit_percent = $business->default_profit_percent;

        // Tier 0 (ADR 0093): modelo de variação de outro negócio = 404, nunca nome/valores alheios.
        $template = VariationTemplate::where('business_id', $business_id)
                                                ->where('id', $request->input('template_id'))
                                                ->with(['values'])
                                                ->firstOrFail();
        $row_index = $request->input('row_index');

        $values = [];
        foreach ($template->values as $v) {
            $values[] = [
                'id' => $v->id,
                'text' => $v->name,
            ];
        }

        return [
            'html' => view('product.partials.product_variation_template')
                    ->with(compact('template', 'row_index', 'profit_percent'))->render(),
            'values' => $values,
        ];
    }

    /**
     * Return the view for combo product row
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getComboProductEntryRow(Request $request)
    {
        if (request()->ajax()) {
            $product_id = $request->input('product_id');
            $variation_id = $request->input('variation_id');
            $business_id = $request->session()->get('user.business_id');

            if (! empty($product_id)) {
                $product = Product::where('id', $product_id)
                        ->with(['unit'])
                        ->first();

                $query = Variation::where('product_id', $product_id)
                        ->with(['product_variation']);

                if ($variation_id !== '0') {
                    $query->where('id', $variation_id);
                }
                $variations = $query->get();

                $sub_units = $this->productUtil->getSubUnits($business_id, $product['unit']->id);

                return view('product.partials.combo_product_entry_row')
                ->with(compact('product', 'variations', 'sub_units'));
            }
        }
    }

    /**
     * Retrieves products list.
     *
     * @param  string  $q
     * @param  bool  $check_qty
     * @return JSON
     */
    public function getProducts()
    {
        if (request()->ajax()) {
            $search_term = request()->input('term', '');
            $location_id = request()->input('location_id', null);
            $check_qty = request()->input('check_qty', false);
            $price_group_id = request()->input('price_group', null);
            $business_id = request()->session()->get('user.business_id');
            $not_for_selling = request()->get('not_for_selling', null);
            $price_group_id = request()->input('price_group', '');
            $product_types = request()->get('product_types', []);

            $search_fields = request()->get('search_fields', ['name', 'sku']);
            if (in_array('sku', $search_fields)) {
                $search_fields[] = 'sub_sku';
            }

            // Categoria e limite: só a consulta F3 da Venda V3 manda (UC-V455). Sem eles, a busca é a de sempre.
            $filtros = ['categoria_id' => (int) request()->input('categoria_id', 0), 'limite' => (int) request()->input('limite', 0)];

            $result = $this->productUtil->filterProduct($business_id, $search_term, $location_id, $not_for_selling, $price_group_id, $product_types, $search_fields, $check_qty, 'like', $filtros);

            // Promoção de Descontos no preço do caixa (regra da loja `promocao_no_caixa`; desligada, nada muda).
            app(\App\Services\Loja\PromocaoNoCaixa::class)->naBusca(
                (int) $business_id, $result, (int) $location_id, (int) $price_group_id, (int) request()->input('contact_id'));
            app(\App\Services\Suprimentos\SeriesDaVenda::class)->naBusca((int) $business_id, $result);

            return json_encode($result);
        }
    }

    /**
     * Retrieves products list without variation list
     *
     * @param  string  $q
     * @param  bool  $check_qty
     * @return JSON
     */
    public function getProductsWithoutVariations()
    {
        if (request()->ajax()) {
            $term = request()->input('term', '');
            //$location_id = request()->input('location_id', '');

            //$check_qty = request()->input('check_qty', false);

            $business_id = request()->session()->get('user.business_id');

            $products = Product::join('variations', 'products.id', '=', 'variations.product_id')
                ->where('products.business_id', $business_id)
                ->where('products.type', '!=', 'modifier');

            //Include search
            if (! empty($term)) {
                $products->where(function ($query) use ($term) {
                    $query->where('products.name', 'like', '%'.$term.'%');
                    $query->orWhere('sku', 'like', '%'.$term.'%');
                    $query->orWhere('sub_sku', 'like', '%'.$term.'%');
                    $query->orWhere('variations.ean', 'like', '%'.$term.'%');
                });
            }

            //Include check for quantity
            // if($check_qty){
            //     $products->where('VLD.qty_available', '>', 0);
            // }

            $products = $products->groupBy('products.id')
                ->select(
                    'products.id as product_id',
                    'products.name',
                    'products.type',
                    'products.enable_stock',
                    'products.sku',
                    'products.id as id',
                    DB::raw('CONCAT(products.name, " - ", products.sku) as text')
                )
                    ->orderBy('products.name')
                    ->get();

            return json_encode($products);
        }
    }

    /**
     * Checks if product sku already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function checkProductSku(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $sku = $request->input('sku');
        $product_id = $request->input('product_id');

        //check in products table
        $query = Product::where('business_id', $business_id)
                        ->where('sku', $sku);
        if (! empty($product_id)) {
            $query->where('id', '!=', $product_id);
        }
        $count = $query->count();

        //check in variation table if $count = 0
        if ($count == 0) {
            $query2 = Variation::where('sub_sku', $sku)
                            ->join('products', 'variations.product_id', '=', 'products.id')
                            ->where('business_id', $business_id);

            if (! empty($product_id)) {
                $query2->where('product_id', '!=', $product_id);
            }

            if (! empty($request->input('variation_id'))) {
                $query2->where('variations.id', '!=', $request->input('variation_id'));
            }
            $count = $query2->count();
        }
        if ($count == 0) {
            echo 'true';
            exit;
        } else {
            echo 'false';
            exit;
        }
    }

    /**
     * Validates multiple variation skus
     */
    public function validateVaritionSkus(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $all_skus = $request->input('skus');

        $skus = [];
        foreach ($all_skus as $key => $value) {
            $skus[] = $value['sku'];
        }

        //check product table is sku present
        $product = Product::where('business_id', $business_id)
                        ->whereIn('sku', $skus)
                        ->first();

        if (! empty($product)) {
            return ['success' => 0, 'sku' => $product->sku];
        }

        foreach ($all_skus as $key => $value) {
            $query = Variation::where('sub_sku', $value['sku'])
                            ->join('products', 'variations.product_id', '=', 'products.id')
                            ->where('business_id', $business_id);

            if (! empty($value['variation_id'])) {
                $query->where('variations.id', '!=', $value['variation_id']);
            }
            $variation = $query->first();

            if (! empty($variation)) {
                return ['success' => 0, 'sku' => $variation->sub_sku];
            }
        }

        return ['success' => 1];
    }

    /**
     * Loads quick add product modal.
     *
     * @return \Illuminate\Http\Response
     */
    public function quickAdd()
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        $product_name = ! empty(request()->input('product_name')) ? request()->input('product_name') : '';

        $product_for = ! empty(request()->input('product_for')) ? request()->input('product_for') : null;

        $business_id = request()->session()->get('user.business_id');
        $categories = Category::forDropdown($business_id, 'product');
        $brands = Brands::forDropdown($business_id);
        $units = Unit::forDropdown($business_id, true);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);
        $taxes = $tax_dropdown['tax_rates'];
        $tax_attributes = $tax_dropdown['attributes'];

        $barcode_types = $this->barcode_types;

        $default_profit_percent = Business::where('id', $business_id)->value('default_profit_percent');

        $locations = BusinessLocation::forDropdown($business_id);

        $enable_expiry = request()->session()->get('business.enable_product_expiry');
        $enable_lot = request()->session()->get('business.enable_lot_number');

        $module_form_parts = $this->moduleUtil->getModuleData('product_form_part');

        //Get all business locations
        $business_locations = BusinessLocation::forDropdown($business_id);

        $common_settings = session()->get('business.common_settings');
        $warranties = Warranty::forDropdown($business_id);

        return view('product.partials.quick_add_product')
                ->with(compact('categories', 'brands', 'units', 'taxes', 'barcode_types', 'default_profit_percent', 'tax_attributes', 'product_name', 'locations', 'product_for', 'enable_expiry', 'enable_lot', 'module_form_parts', 'business_locations', 'common_settings', 'warranties'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function saveQuickProduct(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-PQCK-02 · UC-PCAD-35 [T0]: a mesma conferência do store(). Este caminho é chamado de 10 Blades
        // (compra, pedido, PDV, venda) + 1 JS direto: quem cadastra produto no meio de uma venda passa por AQUI.
        $this->recusarVinculoDeOutraEmpresa($request, (int) $request->session()->get('user.business_id'));
        $this->validarTamanhos($request);
        $this->recusarPrecoNegativo($request);

        try {
            $business_id = $request->session()->get('user.business_id');
            $form_fields = ['name', 'brand_id', 'unit_id', 'category_id', 'tax', 'barcode_type', 'tax_type', 'sku',
                'alert_quantity', 'type', 'sub_unit_ids', 'sub_category_id', 'weight', 'product_description', 'product_custom_field1', 'product_custom_field2', 'product_custom_field3', 'product_custom_field4', 'product_custom_field5', 'product_custom_field6', 'product_custom_field7', 'product_custom_field8', 'product_custom_field9', 'product_custom_field10', 'product_custom_field11', 'product_custom_field12', 'product_custom_field13', 'product_custom_field14', 'product_custom_field15', 'product_custom_field16', 'product_custom_field17', 'product_custom_field18', 'product_custom_field19', 'product_custom_field20'];

            $module_form_fields = $this->moduleUtil->getModuleData('product_form_fields');
            if (! empty($module_form_fields)) {
                foreach ($module_form_fields as $key => $value) {
                    if (! empty($value) && is_array($value)) {
                        $form_fields = array_merge($form_fields, $value);
                    }
                }
            }
            $product_details = $request->only($form_fields);

            $product_details['type'] = empty($product_details['type']) ? 'single' : $product_details['type'];
            $product_details['business_id'] = $business_id;
            $product_details['created_by'] = $request->session()->get('user.id');
            if (! empty($request->input('enable_stock')) && $request->input('enable_stock') == 1) {
                $product_details['enable_stock'] = 1;
                //TODO: Save total qty
                //$product_details['total_qty_available'] = 0;
            }
            if (! empty($request->input('not_for_selling')) && $request->input('not_for_selling') == 1) {
                $product_details['not_for_selling'] = 1;
            }
            if ($this->skuEmBranco($product_details['sku'] ?? null)) {
                $product_details['sku'] = ' ';
            }

            if (! empty($product_details['alert_quantity'])) {
                $product_details['alert_quantity'] = $this->productUtil->num_uf($product_details['alert_quantity']);
            }

            $expiry_enabled = $request->session()->get('business.enable_product_expiry');
            if (! empty($request->input('expiry_period_type')) && ! empty($request->input('expiry_period')) && ! empty($expiry_enabled)) {
                $product_details['expiry_period_type'] = $request->input('expiry_period_type');
                $product_details['expiry_period'] = $this->productUtil->num_uf($request->input('expiry_period'));
            }

            if (! empty($request->input('enable_sr_no')) && $request->input('enable_sr_no') == 1) {
                $product_details['enable_sr_no'] = 1;
            }

            $product_details['warranty_id'] = ! empty($request->input('warranty_id')) ? $request->input('warranty_id') : null;

            DB::beginTransaction();

            $product = Product::create($product_details);
            event(new ProductsCreatedOrModified($product_details, 'added'));

            if ($this->skuEmBranco($request->input('sku'))) {
                $sku = $this->productUtil->generateProductSku($product->id);
                $product->sku = $sku;
                $product->save();
            }

            $this->productUtil->createSingleProductVariation(
                $product->id,
                $product->sku,
                $request->input('single_dpp'),
                $request->input('single_dpp_inc_tax'),
                $request->input('profit_percent'),
                $request->input('single_dsp'),
                $request->input('single_dsp_inc_tax')
            );

            if ($product->enable_stock == 1 && ! empty($request->input('opening_stock'))) {
                $user_id = $request->session()->get('user.id');

                $transaction_date = $request->session()->get('financial_year.start');
                $transaction_date = \Carbon::createFromFormat('Y-m-d', $transaction_date)->toDateTimeString();

                $this->productUtil->addSingleProductOpeningStock($business_id, $product, $request->input('opening_stock'), $transaction_date, $user_id);
            }

            //Add product locations
            $product_locations = $request->input('product_locations');
            if (! empty($product_locations)) {
                $product->product_locations()->sync($product_locations);
            }

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('product.product_added_success'),
                'product' => $product,
                'variation' => $product->variations->first(),
                'locations' => $product_locations,
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Cadastro rápido da lista de produtos (protótipo `produto-blade.jsx`, `ModalCadastroRapido`):
     * nome, SKU, unidade, categoria, preço de compra e de venda sem imposto — mais "Gerenciar
     * estoque" e os locais, por decisão [F] de 2026-10-12.
     *
     * NÃO grava nada por conta própria: monta o MESMO pedido que o formulário Blade
     * (`quick_add_product.blade.php`) mandaria e entrega ao `saveQuickProduct`, que é quem grava.
     * O que a tela Blade preenchia sozinha, este método preenche igual:
     *   · tipo `single`, código de barras `C128`, imposto de venda `exclusive`, sem imposto
     *     aplicável — os padrões do formulário Blade;
     *   · sem imposto, o preço com imposto é o próprio preço (o `__add_percent(preço, 0)` do Blade);
     *   · a margem é `Util::get_percent(compra, venda)` — a conta do `__get_rate` do Blade, com
     *     custo zero dando margem zero. Vai com 4 casas, que é o que a coluna guarda.
     * Locais: empresa com um local permitido vai para ele (o `$default_location` do Blade); com
     * mais de um, quem cadastra escolhe e ao menos um é obrigatório.
     *
     * Preços chegam como texto com vírgula decimal e SEM separador de milhar ("1234,56") — a tela
     * manda assim (`paraNumUf`). Qualquer outro formato é recusado antes de virar número: é o que
     * impede "12.125" de ser lido como doze mil.
     *
     * Só os campos desta janela seguem adiante: o pedido é trocado por uma lista fechada, para
     * ninguém enfiar por aqui `opening_stock`, `tax` ou outro campo que o `saveQuickProduct` lê.
     */
    public function cadastroRapido(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');

        $preco = ['required', 'string', 'regex:/^\d{1,13}(,\d{1,4})?$/'];
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'sku' => ['nullable', 'string', 'max:191'],
            'unit_id' => ['required', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'compra' => $preco,
            'venda' => $preco,
            'enable_stock' => ['required', 'boolean'],
            'product_locations' => ['nullable', 'array'],
            'product_locations.*' => ['integer'],
        ], [
            'name.required' => 'Informe o nome do produto.',
            'name.max' => 'O nome do produto vai até 191 letras.',
            'sku.max' => 'O SKU vai até 191 letras.',
            'unit_id.required' => 'Escolha a unidade.',
            'compra.required' => 'Informe o preço de compra.',
            'venda.required' => 'Informe o preço de venda.',
            'compra.regex' => 'Preço de compra inválido.',
            'venda.regex' => 'Preço de venda inválido.',
        ]);

        $sku = trim((string) ($dados['sku'] ?? ''));
        if ($sku !== '') {
            // A mesma checagem de `checkProductSku`, que o formulário Blade fazia antes de enviar.
            if ($this->skuEmUsoNaEmpresa($business_id, $sku)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['sku' => 'Este SKU já está em uso.']);
            }
        }

        $permitidos = collect(BusinessLocation::forDropdown($business_id))->keys()->map(fn ($id): int => (int) $id)->values();
        if ($permitidos->count() === 1) {
            $locais = $permitidos->all();
        } else {
            $locais = collect($dados['product_locations'] ?? [])->map(fn ($id): int => (int) $id)->unique()
                ->filter(fn (int $id): bool => $permitidos->contains($id))->values()->all();
            if ($permitidos->count() > 1 && $locais === []) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_locations' => 'Escolha ao menos um local do negócio.']);
            }
        }

        $compra = (float) $this->productUtil->num_uf($dados['compra']);
        $venda = (float) $this->productUtil->num_uf($dados['venda']);
        $margem = (float) $this->productUtil->get_percent($compra, $venda);
        // Vírgula decimal e sem milhar: o `num_uf` do `createSingleProductVariation` lê sem ambiguidade.
        $texto = fn (float $n): string => number_format($n, 4, ',', '');

        $request->query->replace([]);
        $request->replace([
            'name' => $dados['name'],
            'sku' => $sku,
            'unit_id' => (int) $dados['unit_id'],
            'category_id' => $dados['category_id'] ?? null,
            'type' => 'single',
            'barcode_type' => 'C128',
            'tax_type' => 'exclusive',
            'enable_stock' => $dados['enable_stock'] ? 1 : 0,
            'single_dpp' => $texto($compra),
            'single_dpp_inc_tax' => $texto($compra),
            'profit_percent' => $texto($margem),
            'single_dsp' => $texto($venda),
            'single_dsp_inc_tax' => $texto($venda),
            'product_locations' => $locais,
        ]);

        $saida = $this->saveQuickProduct($request);
        if (empty($saida['success'])) {
            return response()->json(['success' => false, 'msg' => (string) ($saida['msg'] ?? __('messages.something_went_wrong'))], 500);
        }
        $produto = $saida['product'];

        return response()->json([
            'success' => true,
            'msg' => 'Produto criado pelo cadastro rápido.',
            'produto' => ['id' => (int) $produto->id, 'nome' => (string) $produto->name, 'sku' => (string) $produto->sku],
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function view($id)
    {
        if (! auth()->user()->can('product.view')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $product = Product::where('business_id', $business_id)
                        ->with(['brand', 'unit', 'category', 'sub_category', 'product_tax', 'variations', 'variations.product_variation', 'variations.group_prices', 'variations.media', 'product_locations', 'warranty', 'media'])
                        ->findOrFail($id);

            $price_groups = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id');

            $allowed_group_prices = [];
            foreach ($price_groups as $key => $value) {
                if (auth()->user()->can('selling_price_group.'.$key)) {
                    $allowed_group_prices[$key] = $value;
                }
            }

            $group_price_details = [];

            foreach ($product->variations as $variation) {
                foreach ($variation->group_prices as $group_price) {
                    $group_price_details[$variation->id][$group_price->price_group_id] = ['price' => $group_price->price_inc_tax, 'price_type' => $group_price->price_type, 'calculated_price' => $group_price->calculated_price];
                }
            }

            $rack_details = $this->productUtil->getRackDetails($business_id, $id, true);

            $combo_variations = [];
            if ($product->type == 'combo') {
                $combo_variations = $this->productUtil->__getComboProductDetails($product['variations'][0]->combo_variations, $business_id);
            }

            return view('product.view-modal')->with(compact(
                'product',
                'rack_details',
                'allowed_group_prices',
                'group_price_details',
                'combo_variations'
            ));
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
        }
    }

    /**
     * Excluir selecionados (UC-PIDX-45 · AR-PROD-022): marca como excluídos, sem apagar nada — o mesmo do
     * Excluir de um produto (`excluirProdutos`).
     */
    public function massDestroy(Request $request)
    {
        if (! auth()->user()->can('product.delete')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('selected_rows')))));
        $excluidos = $ids === [] ? 0 : $this->excluirProdutos($business_id, $ids);
        $output = $excluidos > 0
            ? ['success' => 1, 'msg' => $excluidos . ' produto(s) excluído(s). Eles ficam em "Situação: Excluídos" e podem ser restaurados.']
            : ['success' => 0, 'msg' => 'Nenhum produto excluído.'];

        return redirect()->back()->with(['status' => $output]);
    }

    /**
     * Shows form to add selling price group prices for a product.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function addSellingPrices($id)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $product = Product::where('business_id', $business_id)
                    ->with(['variations', 'variations.group_prices', 'variations.product_variation'])
                            ->findOrFail($id);
        abort_if($product->estaExcluido(), 409, Product::MSG_EXCLUIDO);

        $price_groups = SellingPriceGroup::where('business_id', $business_id)
                                            ->active()
                                            ->get();
        $variation_prices = [];
        foreach ($product->variations as $variation) {
            foreach ($variation->group_prices as $group_price) {
                $variation_prices[$variation->id][$group_price->price_group_id] = ['price' => $group_price->price_inc_tax, 'price_type' => $group_price->price_type];
            }
        }

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104).
        // React padrão (2026-12-17): o GET de página inteira também abre o React; a Blade fica só com
        // `?classico=1`. A gravação é a mesma (`saveSellingPrices`): o React manda o número como
        // número JSON (o `num_uf` devolve como veio) ou a string do banco com 4 casas (decimal).
        if (request()->header('X-Inertia') || ! request()->has('classico')) {
            return Inertia::render('Produto/SellingPrices', [
                'product' => [
                    'id' => (int) $product->id,
                    'name' => (string) $product->name,
                    'sku' => (string) ($product->sku ?? ''),
                    'type' => (string) $product->type,
                    // "Salvar e adicionar estoque inicial" desligado sem controle de estoque, como no Blade.
                    'enableStock' => (int) $product->enable_stock === 1,
                ],
                'variations' => $product->variations->map(fn ($v) => [
                    'id' => (int) $v->id,
                    'name' => (string) $v->name,
                    'subSku' => (string) ($v->sub_sku ?? ''),
                    'defaultSellPrice' => (float) ($v->sell_price_inc_tax ?? 0),
                ])->all(),
                'priceGroups' => $price_groups->map(fn ($pg) => [
                    'id' => (int) $pg->id,
                    'name' => (string) $pg->name,
                    'description' => $pg->description,
                ])->all(),
                'variationPrices' => $variation_prices,
                'permissions' => [
                    'save' => auth()->user()->can('product.create'),
                ],
                // Linha de contexto do cabeçalho do módulo, como a lista (index): empresa e papel.
                'contexto' => [
                    'empresa' => (string) (request()->session()->get('business.name') ?? ''),
                    'papel' => ($papel = auth()->user()->roles->pluck('name')->first()) ? preg_replace('/#\d+$/', '', (string) $papel) : null,
                ],
            ]);
        }

        return view('product.add-selling-prices')->with(compact('product', 'price_groups', 'variation_prices'));
    }

    /**
     * Saves selling price group prices for a product.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Symfony\Component\HttpFoundation\Response redirect, ou Inertia::location numa visita Inertia (UC-PTAB-05)
     */
    public function saveSellingPrices(Request $request)
    {
        if (! auth()->user()->can('product.create')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-PIDX-45: o excluído só tem preço alterado depois de restaurar. Fora do try: o catch
        // genérico abaixo engoliria o abort e devolveria "algo deu errado".
        $alvo = Product::where('business_id', $request->session()->get('user.business_id'))
            ->where('id', (int) $request->input('product_id'))->first();
        abort_if($alvo !== null && $alvo->estaExcluido(), 409, Product::MSG_EXCLUIDO);

        try {
            $business_id = $request->session()->get('user.business_id');
            $product = Product::where('business_id', $business_id)
                            ->with(['variations'])
                            ->findOrFail($request->input('product_id'));
            // Tier 0 — ADR 0093 / CU-PROD-10.1 ("business_id scope em TODA query").
            // O $key do laço abaixo é o price_group_id e vem CRU da chave do array do request:
            // sem isto, produto MEU (que passa no findOrFail escopado) + price_group ALHEIO grava
            // linha cross-tenant em variation_group_prices — que não tem global scope próprio
            // ($guarded = ['id']) e cujo FK só exige que o grupo EXISTA, não que seja seu.
            // Provado por UC-PTAB-04 (SellingPrices.casos.md) — falhou em CI antes deste guard.
            $allowedPriceGroupIds = SellingPriceGroup::where('business_id', $business_id)
                ->pluck('id')
                ->all();

            DB::beginTransaction();
            foreach ($product->variations as $variation) {
                $variation_group_prices = [];
                foreach ($request->input('group_prices') as $key => $value) {
                    if (! in_array((int) $key, $allowedPriceGroupIds, true)) {
                        // Tabela de preço de outro business — não grava. Log pra a tentativa não
                        // ficar invisível (abort() aqui seria engolido pelo catch genérico abaixo).
                        \Log::warning('saveSellingPrices: price_group_id fora do business — ignorado', [
                            'business_id' => $business_id,
                            'price_group_id' => $key,
                            'product_id' => $product->id,
                        ]);

                        continue;
                    }

                    if (isset($value[$variation->id])) {
                        $variation_group_price =
                        VariationGroupPrice::where('variation_id', $variation->id)
                                            ->where('price_group_id', $key)
                                            ->first();
                        if (empty($variation_group_price)) {
                            $variation_group_price = new VariationGroupPrice([
                                'variation_id' => $variation->id,
                                'price_group_id' => $key,
                            ]);
                        }

                        $variation_group_price->price_inc_tax = $this->productUtil->num_uf($value[$variation->id]['price']);
                        $variation_group_price->price_type = $value[$variation->id]['price_type'];
                        $variation_group_prices[] = $variation_group_price;
                    }
                }

                if (! empty($variation_group_prices)) {
                    $variation->group_prices()->saveMany($variation_group_prices);
                }
            }
            //Update product updated_at timestamp
            $product->touch();

            DB::commit();
            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        if ($request->input('submit_type') == 'submit_n_add_opening_stock') {
            // UC-PTAB-05: a tela de estoque inicial é Blade. Num envio pela tela React (visita Inertia), o
            // 302 traria o HTML dela para dentro da página; Inertia::location abre a página inteira, como o
            // store() (UC-PCAD-21) e o update() (UC-PEDIT-35). O envio pelo Blade segue com o redirect.
            if ($request->header('X-Inertia')) {
                return Inertia::location(action([\App\Http\Controllers\OpeningStockController::class, 'add'], ['product_id' => (int) $request->input('product_id')]));
            }

            return redirect()->action([\App\Http\Controllers\OpeningStockController::class, 'add'],
                ['product_id' => $product->id]
            );
        } elseif ($request->input('submit_type') == 'save_n_add_another') {
            // UC-PTAB-05: o cadastro novo é Blade ou React conforme a empresa (abreCadastroReact). Uma visita
            // Inertia abriria sempre o React; Inertia::location faz a página inteira respeitar a escolha.
            if ($request->header('X-Inertia')) {
                session()->flash('status', $output);

                return Inertia::location(action([\App\Http\Controllers\ProductController::class, 'create']));
            }

            return redirect()->action([\App\Http\Controllers\ProductController::class, 'create']
            )->with('status', $output);
        }

        return redirect('products')->with('status', $output);
    }

    public function viewGroupPrice($id)
    {
        if (! auth()->user()->can('product.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $product = Product::where('business_id', $business_id)
                            ->where('id', $id)
                            ->with(['variations', 'variations.product_variation', 'variations.group_prices'])
                            ->first();

        $price_groups = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id');

        $allowed_group_prices = [];
        foreach ($price_groups as $key => $value) {
            if (auth()->user()->can('selling_price_group.'.$key)) {
                $allowed_group_prices[$key] = $value;
            }
        }

        $group_price_details = [];

        foreach ($product->variations as $variation) {
            foreach ($variation->group_prices as $group_price) {
                $group_price_details[$variation->id][$group_price->price_group_id] = $group_price->price_inc_tax;
            }
        }

        return view('product.view-product-group-prices')->with(compact('product', 'allowed_group_prices', 'group_price_details'));
    }

    /**
     * Mass deactivates products.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function massDeactivate(Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }
        try {
            if (! empty($request->input('selected_products'))) {
                $business_id = $request->session()->get('user.business_id');

                $selected_products = explode(',', $request->input('selected_products'));

                DB::beginTransaction();

                $products = Product::where('business_id', $business_id)
                                    ->whereIn('id', $selected_products)
                                    ->update(['is_inactive' => 1]);

                DB::commit();
            }

            $output = ['success' => 1,
                'msg' => __('lang_v1.products_deactivated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Activates the specified resource from storage.
     *
     * @param  \App\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function activate($id)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');
                // UC-PIDX-45: produto excluído volta por "Restaurar", não por "Ativar".
                $product = Product::where('id', $id)
                                ->where('business_id', $business_id)
                                ->whereNull('deleted_at')
                                ->update(['is_inactive' => 0]);

                $output = ['success' => true,
                    'msg' => __('lang_v1.updated_success'),
                ];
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
     * Deletes a media file from storage and database.
     *
     * @param  int  $media_id
     * @return json
     */
    public function deleteMedia($media_id)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');

                Media::deleteMedia($business_id, $media_id);

                $output = ['success' => true,
                    'msg' => __('lang_v1.file_deleted_successfully'),
                ];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    public function getProductsApi($id = null)
    {
        try {
            $api_token = request()->header('API-TOKEN');
            $filter_string = request()->header('FILTERS');
            $order_by = request()->header('ORDER-BY');

            parse_str($filter_string, $filters);

            $api_settings = $this->moduleUtil->getApiSettings($api_token);

            $limit = ! empty(request()->input('limit')) ? request()->input('limit') : 10;

            $location_id = $api_settings->location_id;

            $query = Product::where('business_id', $api_settings->business_id)
                            ->active()
                            ->with(['brand', 'unit', 'category', 'sub_category',
                                'product_variations', 'product_variations.variations', 'product_variations.variations.media',
                                'product_variations.variations.variation_location_details' => function ($q) use ($location_id) {
                                    $q->where('location_id', $location_id);
                                }, ]);

            if (! empty($filters['categories'])) {
                $query->whereIn('category_id', $filters['categories']);
            }

            if (! empty($filters['brands'])) {
                $query->whereIn('brand_id', $filters['brands']);
            }

            if (! empty($filters['category'])) {
                $query->where('category_id', $filters['category']);
            }

            if (! empty($filters['sub_category'])) {
                $query->where('sub_category_id', $filters['sub_category']);
            }

            if ($order_by == 'name') {
                $query->orderBy('name', 'asc');
            } elseif ($order_by == 'date') {
                $query->orderBy('created_at', 'desc');
            }

            if (empty($id)) {
                $products = $query->paginate($limit);
            } else {
                $products = $query->find($id);
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->respondWentWrong($e);
        }

        return $this->respond($products);
    }

    public function getVariationsApi()
    {
        try {
            $api_token = request()->header('API-TOKEN');
            $variations_string = request()->header('VARIATIONS');

            if (is_numeric($variations_string)) {
                $variation_ids = intval($variations_string);
            } else {
                parse_str($variations_string, $variation_ids);
            }

            $api_settings = $this->moduleUtil->getApiSettings($api_token);
            $location_id = $api_settings->location_id;
            $business_id = $api_settings->business_id;

            $query = Variation::with([
                'product_variation',
                'product' => function ($q) use ($business_id) {
                    $q->where('business_id', $business_id);
                },
                'product.unit',
                'variation_location_details' => function ($q) use ($location_id) {
                    $q->where('location_id', $location_id);
                },
            ]);

            $variations = is_array($variation_ids) ? $query->whereIn('id', $variation_ids)->get() : $query->where('id', $variation_ids)->first();
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->respondWentWrong($e);
        }

        return $this->respond($variations);
    }

    /**
     * Shows form to edit multiple products at once.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function bulkEdit(Request $request, ?string $recusa = null)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $selected_products_string = $request->input('selected_products');
        if (empty($selected_products_string)) {
            return redirect('products'); // recarregar a página perde a seleção: volta para a lista, e não para um 404
        }

        $selected_products = explode(',', $selected_products_string);
        $business_id = (int) $request->session()->get('user.business_id');

        $products = Product::where('business_id', $business_id)
                            ->whereIn('id', $selected_products)
                            ->whereNull('deleted_at') // UC-PIDX-45: excluído fica fora do lote até ser restaurado
                            ->with(['variations', 'variations.product_variation', 'variations.group_prices', 'product_locations'])
                            ->get();

        $all_categories = Category::catAndSubCategories($business_id);

        $categories = [];
        $sub_categories = [];
        foreach ($all_categories as $category) {
            $categories[$category['id']] = $category['name'];

            if (! empty($category['sub_categories'])) {
                foreach ($category['sub_categories'] as $sub_category) {
                    $sub_categories[$category['id']][$sub_category['id']] = $sub_category['name'];
                }
            }
        }

        $brands = Brands::forDropdown($business_id);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);
        $taxes = $tax_dropdown['tax_rates'];
        $tax_attributes = $tax_dropdown['attributes'];

        $price_groups = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id);

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104). Com a chave do cadastro
        // ligada na empresa, a página inteira também abre o React; `?classico=1` volta à antiga (UC-PBULK-14).
        if ($this->abreCadastroReact($business_id)) {
            return Inertia::render('Produto/BulkEdit', [
                'products' => $products->map(fn ($p) => $this->produtoDoLote($p))->values()->all(),
                'categories' => $categories,
                'subCategories' => $sub_categories,
                'brands' => $brands,
                'taxes' => $taxes,
                'taxAttributes' => $tax_attributes,
                'priceGroups' => $price_groups,
                'businessLocations' => $business_locations,
                // A recusa do lote volta para a própria tela, com o que a pessoa digitou (UC-PBULK-15).
                'recusa' => $recusa,
            ]);
        }

        return view('product.bulk-edit')->with(compact(
            'products',
            'categories',
            'brands',
            'taxes',
            'tax_attributes',
            'sub_categories',
            'price_groups',
            'business_locations'
        ));
    }

    /**
     * Updates multiple products at once.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function bulkUpdate(Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-EST-92: de quem não vê o custo, só o que não é custo nem % de lucro.
        $semCusto = app(ProdutoSemCusto::class);
        if ($semCusto->esconde((int) $request->session()->get('user.business_id'))) {
            $semCusto->limpar($request);
            $request->merge(['so_mexidos' => true]);
        }

        // A tela do lote só abre por POST, então a recusa volta para a lista, como os outros erros do lote.
        $recusa = $this->recusaDoLote($request->input('products'), (int) $request->session()->get('user.business_id'));
        if ($recusa !== null) {
            return $this->devolverOLote($request, $recusa . ' Nada foi gravado.');
        }

        try {
            $products = $request->input('products');
            $business_id = $request->session()->get('user.business_id');

            // Tier 0 — ADR 0093 / CU-PROD-10.1. Mesmo guard do `saveSellingPrices` (#4300): a
            // chave do array `group_prices` é o price_group_id e vem CRUA do request. O produto e
            // a variação são escopados abaixo, mas o GRUPO não — e `VariationGroupPrice` não tem
            // global scope ($guarded = ['id']), com FK que só exige que o grupo EXISTA, não que
            // seja seu. Sem isto, produto MEU + tabela ALHEIA grava linha cross-tenant.
            // Provado por UC-PBULK-03 (BulkEdit.casos.md) — vermelho em CI antes deste guard.
            $allowedPriceGroupIds = SellingPriceGroup::where('business_id', $business_id)
                ->pluck('id')
                ->all();

            $locais_da_tela = collect(BusinessLocation::forDropdown($business_id))->keys();
            $so_mexidos = $request->boolean('so_mexidos'); // a tela React de hoje; a Blade manda sempre os cinco preços

            DB::beginTransaction();
            foreach ($products as $id => $product_data) {
                // UC-PBULK-18: a tela React manda só o que a pessoa mexeu. Campo ausente fica como está no banco agora, e
                // não como estava quando a tela abriu: outra pessoa pode ter mudado nesse meio-tempo.
                $update_data = $so_mexidos ? array_intersect_key($product_data, array_flip(['category_id', 'sub_category_id', 'brand_id', 'tax'])) : [
                    'category_id' => $product_data['category_id'],
                    'sub_category_id' => $product_data['sub_category_id'],
                    'brand_id' => $product_data['brand_id'],
                    'tax' => $product_data['tax'],
                ];

                //Update product
                $product = Product::where('business_id', $business_id)
                                ->findOrFail($id);
                if ($product->estaExcluido()) {
                    continue; // UC-PIDX-45: excluído fica fora do lote até ser restaurado
                }

                $imposto = array_key_exists('tax', $update_data) ? $update_data['tax'] : $product->tax;
                $imposto_mudou = (int) $product->tax !== (int) $imposto;
                $product->update($update_data);

                if (! $so_mexidos || array_key_exists('product_locations', $product_data)) {
                    //Add product locations
                    $product_locations = ! empty($product_data['product_locations']) ?
                                        $product_data['product_locations'] : [];
                    // UC-PBULK-16: a tela só lista os locais ativos que a pessoa vê. O que ela não mostrou fica no produto.
                    $fora_da_tela = $product->product_locations()->pluck('business_locations.id')->diff($locais_da_tela);
                    $product->product_locations()->sync($fora_da_tela->merge($product_locations)->map(fn ($id) => (int) $id)->unique()->values()->all());
                } else {
                    // UC-PBULK-18: só o local marcado ou desmarcado, entre os que a tela lista.
                    $product->product_locations()->syncWithoutDetaching($locais_da_tela->intersect((array) ($product_data['locais_novos'] ?? []))->values()->all());
                    $tirados = $locais_da_tela->intersect((array) ($product_data['locais_tirados'] ?? []))->values()->all();
                    if ($tirados !== []) { // detach() com lista vazia não tira nada, mas com null tira todos
                        $product->product_locations()->detach($tirados);
                    }
                }

                $variations_data = [];

                $variacoes = (array) ($product_data['variations'] ?? []);
                if ($so_mexidos && $imposto_mudou) { // trocar o imposto refaz o preço com imposto de todas, também das que não vieram
                    $variacoes += array_fill_keys(Variation::where('product_id', $product->id)->pluck('id')->all(), []);
                }

                //Format variations data
                foreach ($variacoes as $key => $value) {
                    $variation = Variation::where('product_id', $product->id)->findOrFail($key);

                    // UC-PBULK-09: a tela React manda só o preço mexido; a Blade manda sempre os cinco.
                    if ($so_mexidos || ! array_key_exists('default_sell_price', $value)) {
                        $this->aplicarPrecosMexidos($variation, $value, $imposto, $imposto_mudou, (int) $business_id);
                    } else {
                        // UC-PBULK-05 — a Blade manda os 5 campos (o JS do browser ja derivou).
                        // Ausencia nao pode virar zero (REGRA MESTRE: valor mudando sem ninguem ver)
                        // nem ErrorException engolida pelo catch generico. Quando a chave vem, ela
                        // manda; quando falta, deriva pelos MESMOS helpers que o resto do sistema
                        // usa (ProductUtil:911 para o imposto; Util::get_percent = AR-PROD-007).
                        $purchase = $this->precoDaTela($value['default_purchase_price'], $variation->default_purchase_price);
                        $sell = $this->precoDaTela($value['default_sell_price'], $variation->default_sell_price);
                        $tax_rate = 0;
                        if (! empty($product_data['tax'])) {
                            $tax_obj = TaxRate::where('business_id', $business_id)->find($product_data['tax']);
                            $tax_rate = $tax_obj ? $tax_obj->amount : 0;
                        }

                        $variation->default_purchase_price = $purchase;
                        $variation->default_sell_price = $sell;
                        $variation->dpp_inc_tax = isset($value['dpp_inc_tax'])
                            ? $this->precoDaTela($value['dpp_inc_tax'], $variation->dpp_inc_tax)
                            : $this->productUtil->calc_percentage($purchase, $tax_rate, $purchase);
                        $variation->sell_price_inc_tax = isset($value['sell_price_inc_tax'])
                            ? $this->precoDaTela($value['sell_price_inc_tax'], $variation->sell_price_inc_tax)
                            : $this->productUtil->calc_percentage($sell, $tax_rate, $sell);
                        $variation->profit_percent = isset($value['profit_percent'])
                            ? $this->precoDaTela($value['profit_percent'], $variation->profit_percent)
                            : $this->productUtil->get_percent($purchase, $sell);
                    }
                    $variations_data[] = $variation;

                    //Update price groups
                    if (! empty($value['group_prices'])) {
                        foreach ($value['group_prices'] as $k => $v) {
                            if (! in_array((int) $k, $allowedPriceGroupIds, true)) {
                                // Tabela de preço de outro business — não grava. Log pra a
                                // tentativa não ficar invisível (abort() aqui seria engolido
                                // pelo catch genérico abaixo, virando "algo deu errado" mudo).
                                \Log::warning('bulkUpdate: price_group_id fora do business — ignorado', [
                                    'business_id' => $business_id,
                                    'price_group_id' => $k,
                                    'product_id' => $product->id,
                                ]);

                                continue;
                            }

                            $na_tabela = VariationGroupPrice::firstOrNew(['price_group_id' => $k, 'variation_id' => $variation->id]);
                            $preco = $this->precoDaTela($v, $na_tabela->price_inc_tax);
                            if (! $na_tabela->exists && $preco === 0.0) {
                                continue; // UC-PBULK-11: a tela mostra 0 em tabela sem preço; gravar faria a venda sair por zero
                            }
                            $na_tabela->price_inc_tax = $preco;
                            $na_tabela->save();
                        }
                    }
                }
                $product->variations()->saveMany($variations_data);
            }
            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];
        } catch (\ErrorException $e) {
            // UC-PBULK-05 — erro de PROGRAMACAO (ex.: chave ausente no payload) NAO se engole.
            // Era exatamente isto que transformava um bug em bug invisivel: a ErrorException
            // caia no catch generico abaixo, revertia o lote inteiro e devolvia "algo deu
            // errado" ao operador, com os valores intactos e ninguem sabendo por que.
            // Reverte (a transacao tem que fechar) e RELANCA, para o erro aparecer.
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->devolverOLote($request, __('messages.something_went_wrong'));
        }

        return redirect('products')->with('status', $output);
    }

    /**
     * UC-PBULK-15: o lote que não gravou. Na tela React a pessoa continua nela, com o que digitou e o motivo; na Blade,
     * que só abre por POST da lista, a recusa volta para a lista, como sempre.
     */
    private function devolverOLote(Request $request, string $motivo): mixed
    {
        if ($request->header('X-Inertia') && $request->boolean('so_mexidos')) {
            // `lote`: todos os produtos abertos, porque `products` só traz os mexidos.
            $request->merge(['selected_products' => $request->input('lote') ?: implode(',', array_keys((array) $request->input('products')))]);

            return $this->bulkEdit($request, $motivo);
        }

        return redirect('products')->with('status', ['success' => 0, 'msg' => $motivo]);
    }

    /**
     * Adds product row to edit in bulk edit product form
     *
     * @param  int  $product_id
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\JsonResponse
     */
    public function getProductToEdit($product_id)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');

        $product = Product::where('business_id', $business_id)
                            ->with(['variations', 'variations.product_variation', 'variations.group_prices'])
                            ->findOrFail($product_id);
        if (request()->wantsJson() || app(ProdutoSemCusto::class)->esconde((int) $business_id)) { // UC-PBULK-17: a tela React acrescenta o produto à lista aberta
            abort_if($product->estaExcluido(), 404);

            return response()->json($this->produtoDoLote($product));
        }
        $all_categories = Category::catAndSubCategories($business_id);

        $categories = [];
        $sub_categories = [];
        foreach ($all_categories as $category) {
            $categories[$category['id']] = $category['name'];

            if (! empty($category['sub_categories'])) {
                foreach ($category['sub_categories'] as $sub_category) {
                    $sub_categories[$category['id']][$sub_category['id']] = $sub_category['name'];
                }
            }
        }

        $brands = Brands::forDropdown($business_id);

        $tax_dropdown = TaxRate::forBusinessDropdown($business_id, true, true);
        $taxes = $tax_dropdown['tax_rates'];
        $tax_attributes = $tax_dropdown['attributes'];

        $price_groups = SellingPriceGroup::where('business_id', $business_id)->active()->pluck('name', 'id');
        $business_locations = BusinessLocation::forDropdown($business_id);

        return view('product.partials.bulk_edit_product_row')->with(compact(
            'product',
            'categories',
            'brands',
            'taxes',
            'tax_attributes',
            'sub_categories',
            'price_groups',
            'business_locations'
        ));
    }

    /**
     * Gets the sub units for the given unit.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $unit_id
     * @return \Illuminate\Http\Response
     */
    public function getSubUnits(Request $request)
    {
        if (! empty($request->input('unit_id'))) {
            $unit_id = $request->input('unit_id');
            $business_id = $request->session()->get('user.business_id');
            $sub_units = $this->productUtil->getSubUnits($business_id, $unit_id, true);

            //$html = '<option value="">' . __('lang_v1.all') . '</option>';
            $html = '';
            if (! empty($sub_units)) {
                foreach ($sub_units as $id => $sub_unit) {
                    $html .= '<option value="'.$id.'">'.$sub_unit['name'].'</option>';
                }
            }

            return $html;
        }
    }

    /**
     * UC-PIDX-43: o mesmo NCM em vários produtos de uma vez, a partir da seleção na consulta de produto
     * (pedido da PraMoto, 2026-10-27). Mesmo gate da edição do produto (`product.update`). O NCM vale
     * com 8 dígitos e diferente de 00000000 (a regra da emissão e do card de Saúde fiscal); pontos são
     * ignorados. Só os produtos da empresa do usuário (ADR 0093): id de outra empresa não é alterado.
     * Não recalcula nada: a próxima nota usa o NCM novo, como se fosse editado produto a produto.
     */
    public function bulkUpdateNcm(Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');
        $ncm = preg_replace('/[^0-9]/', '', (string) $request->input('ncm'));
        if (strlen($ncm) !== 8 || $ncm === '00000000') {
            return response()->json(['success' => 0, 'msg' => 'Informe um NCM com 8 dígitos.'], 422);
        }
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('products')))));
        if ($ids === []) {
            return response()->json(['success' => 0, 'msg' => 'Nenhum produto selecionado.'], 422);
        }

        // UC-PIDX-45: o excluído fica fora do lote até ser restaurado (a contagem diz quantos mudaram de fato).
        $alterados = Product::where('business_id', $business_id)->whereIn('id', $ids)->whereNull('deleted_at')->update(['ncm' => $ncm]);

        return response()->json(['success' => 1, 'msg' => $alterados . ' produto(s) com o NCM ' . $ncm . '.']);
    }

    public function updateProductLocation(Request $request)
    {
        if (! auth()->user()->can('product.update')) {
            abort(403, 'Unauthorized action.');
        }

        // UC-PIDX-59 [T0] (ADR 0093): só entra local da própria empresa.
        if ($request->input('update_type') === 'add'
            && $this->temIdDeOutraEmpresa('business_locations', $this->idsNovos($request->input('product_location'), []), (int) $request->session()->get('user.business_id'))) {
            return ['success' => 0, 'msg' => self::MSG_LOCAL_DE_OUTRA_EMPRESA];
        }

        try {
            $selected_products = $request->input('products');
            $update_type = $request->input('update_type');
            $location_ids = $request->input('product_location');

            $business_id = $request->session()->get('user.business_id');

            $product_ids = explode(',', $selected_products);

            $products = Product::where('business_id', $business_id)
                                ->whereIn('id', $product_ids)
                                ->whereNull('deleted_at') // UC-PIDX-45: excluído fica fora do lote até ser restaurado
                                ->with(['product_locations'])
                                ->get();
            DB::beginTransaction();
            foreach ($products as $product) {
                $product_locations = $product->product_locations->pluck('id')->toArray();

                if ($update_type == 'add') {
                    $product_locations = array_unique(array_merge($location_ids, $product_locations));
                    $product->product_locations()->sync($product_locations);
                } elseif ($update_type == 'remove') {
                    foreach ($product_locations as $key => $value) {
                        if (in_array($value, $location_ids)) {
                            unset($product_locations[$key]);
                        }
                    }
                    $product->product_locations()->sync($product_locations);
                }
            }
            DB::commit();
            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    public function productStockHistory($id)
    {
        if (! auth()->user()->can('product.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // XHR LEGACY (Blade stock_history_details, aberto pelo legacyHref target="_blank")
        // — EXCLUI o Inertia partial reload, que TAMBÉM seta X-Requested-With: XMLHttpRequest
        // (axios). Sem o `! X-Inertia`, o defer de `movements` cairia aqui e devolveria Blade cru
        // em vez de resolver a prop → Kardex fica fachada em prod. Fix canônico PR #1299 (2026-05-21).
        if (request()->ajax() && ! request()->header('X-Inertia')) {

            //for ajax call $id is variation id else it is product id
            // Escopo da empresa (ADR 0093).
            Variation::whereIn('product_id', Product::where('business_id', $business_id)->select('id'))->findOrFail($id);
            BusinessLocation::where('business_id', $business_id)->findOrFail(request()->input('location_id'));

            $stock_details = $this->productUtil->getVariationStockDetails($business_id, $id, request()->input('location_id'));
            $stock_history = $this->productUtil->getVariationStockHistory($business_id, $id, request()->input('location_id'));

            // Consultar não grava (UC-EST-26). Aqui o saldo era regravado pela conta do histórico, sem
            // trilha; a diferença se corrige no relatório de estoque (stock.adjust_mismatch).

            return view('product.stock_history_details')
                ->with(compact('stock_details', 'stock_history'));
        }

        $product = Product::where('business_id', $business_id)
                            ->with(['variations', 'variations.product_variation', 'unit'])
                            ->findOrFail($id);

        //Get all business locations
        $business_locations = BusinessLocation::forDropdown($business_id);

        // Wave 2 B4 Produto (Agent W2-C 2026-05-15) — branch dual Inertia MWART (ADR 0104).
        // React padrão (2026-12-17): o GET de página inteira também abre o React. A Blade fica só com
        // `?classico=1`, enquanto o React não cobre o saldo corrente (link "relatório completo").
        if (request()->header('X-Inertia') || ! request()->has('classico')) {
            // CU-PROD-11.1 — resolve variação/local selecionados. O front usa a 1ª variação e o 1º
            // local quando nada vem na query; o controller espelha esse default pra o defer bater.
            // Mapeia as variações UMA vez e reusa (payload + default) — evita 2º acesso a ->variations.
            $variationsPayload = $product->variations->map(fn ($v) => [
                'id' => (int) $v->id,
                'name' => $v->name === 'DUMMY' ? 'Única' : (string) $v->name,
                'subSku' => (string) ($v->sub_sku ?? ''),
            ])->all();
            $selectedVariationId = (int) (request()->input('variation_id')
                ?: ($variationsPayload[0]['id'] ?? 0));
            // forDropdown() pode devolver array OU Collection (keyed por id); collect()->toArray() normaliza.
            $locationOptions = collect($business_locations)->toArray();
            $selectedLocationId = request()->input('location_id')
                ?: array_key_first($locationOptions);

            return Inertia::render('Produto/StockHistory', [
                'product' => [
                    'id' => (int) $product->id,
                    'name' => (string) $product->name,
                    'sku' => (string) ($product->sku ?? ''),
                    'type' => (string) $product->type,
                    'unit' => $product->unit?->actual_name,
                ],
                'variations' => $variationsPayload,
                'businessLocations' => $business_locations,
                'filters' => [
                    'variationId' => (string) ($selectedVariationId ?: ''),
                    'locationId' => (string) ($selectedLocationId ?? ''),
                ],
                'permissions' => [
                    'view' => true,
                ],
                // CU-PROD-11.1 `[must][reg]` — timeline real do Kardex via Inertia::defer (`[perf]` <600ms;
                // não vem no render inicial). Read-only: ao contrário do branch ajax() legado, NÃO faz
                // UPDATE em VariationLocationDetails — GET é append-only (CU-PROD-11.2 + charter anti-pattern).
                'movements' => Inertia::defer(function () use ($business_id, $selectedVariationId, $selectedLocationId) {
                    if (! $selectedVariationId || ! $selectedLocationId) {
                        return [];
                    }

                    // Isolamento Tier 0: o Product já passou pelo findOrFail escopado por business_id;
                    // getVariationStockHistory recebe o mesmo $business_id (só transações do tenant).
                    $history = $this->productUtil->getVariationStockHistory(
                        $business_id,
                        $selectedVariationId,
                        $selectedLocationId
                    );

                    return collect($history)->values()->map(function ($row, $i) {
                        $qty = (float) ($row['quantity_change'] ?? 0);
                        $type = (string) ($row['type'] ?? '');
                        $kind = $type === 'stock_adjustment'
                            ? 'ajuste'
                            : ($qty < 0 ? 'saida' : 'entrada');

                        $sign = $qty > 0 ? '+' : ($qty < 0 ? '-' : '');

                        return [
                            'id' => (string) ($row['transaction_id'] ?? $i).'-'.$i,
                            'kind' => $kind,
                            'dateLabel' => ! empty($row['date'])
                                ? \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y H:i')
                                : '',
                            'quantity' => $qty,
                            'quantityLabel' => $sign.number_format(abs($qty), 2, ',', '.'),
                            'balanceLabel' => number_format((float) ($row['stock'] ?? 0), 2, ',', '.'),
                            'origin' => (string) ($row['type_label'] ?? $type),
                            'refNo' => (string) ($row['ref_no'] ?? ''),
                        ];
                    })->all();
                }),
            ]);
        }

        return view('product.stock_history')
                ->with(compact('product', 'business_locations'));
    }

    /**
     * Toggle WooComerce sync
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function toggleWooCommerceSync(Request $request)
    {
        try {
            $selected_products = $request->input('woocommerce_products_sync');
            $woocommerce_disable_sync = $request->input('woocommerce_disable_sync');

            $business_id = $request->session()->get('user.business_id');
            $product_ids = explode(',', $selected_products);

            DB::beginTransaction();
            if ($this->moduleUtil->isModuleInstalled('Woocommerce')) {
                Product::where('business_id', $business_id)
                        ->whereIn('id', $product_ids)
                        ->update(['woocommerce_disable_sync' => $woocommerce_disable_sync]);
            }
            DB::commit();
            $output = [
                'success' => 1,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = [
                'success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Function to download all products in xlsx format
     */
    public function downloadExcel()
    {
        $is_admin = $this->productUtil->is_admin(auth()->user());
        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        $filename = 'products-export-'.\Carbon::now()->format('Y-m-d').'.xlsx';

        return Excel::download(new ProductsExport, $filename);
    }
}

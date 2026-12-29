<?php

namespace App\Http\Controllers;

use App\Barcode;
use App\Product;
use App\SellingPriceGroup;
use App\Services\Estoque\ValidadeDoPreparo;
use App\Support\FiliaisDoUsuario;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LabelsController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $transactionUtil;

    protected $productUtil;

    /**
     * Constructor
     *
     * @param  TransactionUtil  $TransactionUtil
     * @return void
     */
    public function __construct(TransactionUtil $transactionUtil, ProductUtil $productUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->productUtil = $productUtil;
    }

    /**
     * Display labels (Inertia Produto/Etiquetas/Index). A Blade `labels.show` foi apagada no cutover
     * de 2026-10-27; a folha impressa continua saindo de preview() (Blade, decisão [W] 2026-10-27).
     *
     * @return \Inertia\Response
     */
    public function show(Request $request)
    {
        if (! auth()->user()->can('print_labels.access')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $purchase_id = $request->get('purchase_id', false);
        $product_id = $request->get('product_id', false);
        // Etiquetas em massa da lista de produtos (protótipo `produto-blade.jsx`, barra da seleção):
        // `product_ids=1,2,3`. Até 500 ids, sem repetir, na ordem pedida.
        $product_ids = collect(explode(',', (string) $request->get('product_ids', '')))
            ->map(fn ($v) => (int) trim($v))->filter(fn ($v) => $v > 0)->unique()->take(500)->values();

        //Get products for the business
        $products = [];
        // US-ESTOQUE-050: o preparo de uma ordem finalizada. Sem a regra da empresa, vem nulo e nada muda.
        $preparo = $this->preparo((int) $business_id, $request->query('ordem_id'));
        if ($preparo !== null) {
            $products = [(object) ['variation_id' => $preparo['variation_id'], 'quantity' => 1]];
        } elseif ($purchase_id) {
            $products = $this->transactionUtil->getPurchaseProducts($business_id, $purchase_id);
        } elseif ($product_id) {
            $products = $this->productUtil->getDetailsFromProduct($business_id, $product_id);
        } elseif ($product_ids->isNotEmpty()) {
            // O MESMO getDetailsFromProduct de um produto só, um por id. Ele filtra pela empresa
            // (`products.business_id`): id de outra empresa não vem (ADR 0093).
            $products = $product_ids->flatMap(fn (int $id) => $this->productUtil->getDetailsFromProduct($business_id, $id))->values();
        }

        $grupos = SellingPriceGroup::where('business_id', $business_id)->active()->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Produto/Etiquetas/Index', [
            'linhas' => collect($products)->filter(fn ($p) => ! empty(data_get($p, 'variation_id')))->map(fn ($p) => $this->linhaEtiqueta((int) $business_id, (int) data_get($p, 'variation_id'), $grupos->pluck('id')) + [
                'qtd' => max(1, (int) (data_get($p, 'quantity') ?? 1)),
                'lote' => (string) (data_get($p, 'lot_number') ?? ''),
                'validade' => empty(data_get($p, 'exp_date')) ? '' : (string) $this->productUtil->format_date(data_get($p, 'exp_date')),
            ] + ($preparo === null ? [] : ['preparo' => $preparo]))->values(),
            'grupos' => $grupos->map(fn ($g) => ['id' => (int) $g->id, 'nome' => (string) $g->name])->values(),
            // Mesmo recorte do select da Blade e do preview(): do negócio ou do sistema (business_id NULL).
            'modelos' => Barcode::where(fn ($q) => $q->where('business_id', $business_id)->orWhereNull('business_id'))
                ->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn ($b) => [
                    'id' => (int) $b->id,
                    'nome' => trim($b->name.($b->description ? ', '.$b->description : '')),
                    'colunas' => max(1, (int) $b->stickers_in_one_row),
                    // preview(): no contínuo, uma "folha" é uma fileira.
                    'por_folha' => max(1, (int) ($b->is_continuous ? $b->stickers_in_one_row : $b->stickers_in_one_sheet)),
                    'largura' => (float) $b->width,
                    'altura' => (float) $b->height,
                    'padrao' => (bool) $b->is_default,
                ])->values(),
            // UC-VLOJ-711: sem modelo nenhum, quem pode cadastrar cria os prontos daqui mesmo.
            'podeCriarModelo' => (bool) $request->user()?->can('barcode_settings.access'),
            'negocio' => (string) $request->session()->get('business.name', ''),
            'usa_lote' => (int) $request->session()->get('business.enable_lot_number') === 1,
            'usa_validade' => (int) $request->session()->get('business.enable_product_expiry') === 1,
        ]);
    }

    /**
     * A linha de um produto para a tela de etiquetas, em JSON (playbook Produto thread 04).
     *
     * @return \Illuminate\Http\JsonResponse|null
     */
    public function addProductRow(Request $request)
    {
        if (! auth()->user()->can('print_labels.access')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            $product_id = $request->input('product_id');
            $variation_id = $request->input('variation_id');
            $business_id = $request->session()->get('user.business_id');

            if (! empty($product_id)) {
                $products = $this->productUtil->getDetailsFromProduct($business_id, $product_id, $variation_id);

                $price_groups = SellingPriceGroup::where('business_id', $business_id)
                                            ->active()
                                            ->pluck('name', 'id');

                // A tela Inertia pede a linha em JSON, com o preço que a impressão sairia por grupo e
                // por tipo. O HTML da Blade (`show_table_rows`) saiu com ela no cutover de 2026-10-27.
                return response()->json(['linhas' => $products
                    ->map(fn ($p) => $this->linhaEtiqueta((int) $business_id, (int) $p->variation_id, $price_groups->keys()))
                    ->values()]);
            }
        }

        // Sem ajax ou sem produto: resposta vazia, como sempre foi (agora explícito).
        return null;
    }

    /**
     * Returns the html for labels preview
     *
     * @return \Illuminate\Http\Response
     */
    public function preview(Request $request)
    {
        if (! auth()->user()->can('print_labels.access')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0 (ADR 0093): a configuracao de etiqueta e do negocio ou do sistema
        // (business_id NULL — o mesmo recorte que show() oferece no select). `find()` cru
        // aceitava o id de uma configuracao de OUTRO negocio. Fora do try: o catch abaixo
        // engoliria o 404.
        $business_id = $request->session()->get('user.business_id');
        $barcode_details = Barcode::where(function ($q) use ($business_id) {
            $q->where('business_id', $business_id)->orWhereNull('business_id');
        })->find($request->get('barcode_setting'));

        if (! $barcode_details) {
            abort(404);
        }

        // Também fora do try: o que sai na etiqueta do preparo vem do servidor, nunca do endereço.
        $preparos = [];
        foreach ((array) $request->get('products') as $n => $value) {
            // Número de ordem que veio mas não vale (0, texto) é recusado, para não sair uma etiqueta comum no lugar.
            if (! is_array($value) || ($value['ordem_id'] ?? '') === '') {
                continue;
            }
            $preparo = $this->preparo((int) $business_id, $value['ordem_id']);
            abort_if($preparo === null || $preparo['variation_id'] !== (int) ($value['variation_id'] ?? 0), 404);
            abort_if($preparo['validade'] === null, 422, 'Este preparo está sem validade. Preencha o prazo no cadastro do produto ou a data na ordem.');
            $preparos[$n] = $preparo;
        }

        try {
            $products = $request->get('products');
            $print = $request->get('print');
            $barcode_details->stickers_in_one_sheet = $barcode_details->is_continuous ? $barcode_details->stickers_in_one_row : $barcode_details->stickers_in_one_sheet;
            $barcode_details->paper_height = $barcode_details->is_continuous ? $barcode_details->height : $barcode_details->paper_height;
            if ($barcode_details->stickers_in_one_row == 1) {
                $barcode_details->col_distance = 0;
                $barcode_details->row_distance = 0;
            }
            // if($barcode_details->is_continuous){
            //     $barcode_details->row_distance = 0;
            // }

            $business_name = $request->session()->get('business.name');

            $product_details_page_wise = [];
            $total_qty = 0;
            foreach ($products as $n => $value) {
                $details = $this->productUtil->getDetailsFromVariation($value['variation_id'], $business_id, null, false);
                if (array_key_exists($n, $preparos)) {
                    $details->preparo = $preparos[$n];
                }

                if (! empty($value['exp_date'])) {
                    $details->exp_date = $value['exp_date'];
                }
                if (! empty($value['packing_date'])) {
                    $details->packing_date = $value['packing_date'];
                }
                if (! empty($value['lot_number'])) {
                    $details->lot_number = $value['lot_number'];
                }

                if (! empty($value['price_group_id'])) {
                    $tax_id = $print['price_type'] == 'inclusive' ?: $details->tax_id;

                    $group_prices = $this->productUtil->getVariationGroupPrice($value['variation_id'], $value['price_group_id'], $tax_id);

                    $details->sell_price_inc_tax = $group_prices['price_inc_tax'];
                    $details->default_sell_price = $group_prices['price_exc_tax'];
                }

                for ($i = 0; $i < $value['quantity']; $i++) {
                    $page = intdiv($total_qty, $barcode_details->stickers_in_one_sheet);

                    if ($total_qty % $barcode_details->stickers_in_one_sheet == 0) {
                        $product_details_page_wise[$page] = [];
                    }

                    $product_details_page_wise[$page][] = $details;
                    $total_qty++;
                }
            }

            $margin_top = $barcode_details->is_continuous ? 0 : $barcode_details->top_margin * 1;
            $margin_left = $barcode_details->is_continuous ? 0 : $barcode_details->left_margin * 1;
            $paper_width = $barcode_details->paper_width * 1;
            $paper_height = $barcode_details->paper_height * 1;

            // print_r($paper_height);
            // echo "==";
            // print_r($margin_left);exit;

            // $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8',
            //             'format' => [$paper_width, $paper_height],
            //             'margin_top' => $margin_top,
            //             'margin_bottom' => $margin_top,
            //             'margin_left' => $margin_left,
            //             'margin_right' => $margin_left,
            //             'autoScriptToLang' => true,
            //             // 'disablePrintCSS' => true,
            // 'autoLangToFont' => true,
            // 'autoVietnamese' => true,
            // 'autoArabic' => true
            //             ]
            //         );
            //print_r($mpdf);exit;

            $i = 0;
            $len = count($product_details_page_wise);
            $is_first = false;
            $is_last = false;

            //$original_aspect_ratio = 4;//(w/h)
            $factor = (($barcode_details->width / $barcode_details->height)) / ($barcode_details->is_continuous ? 2 : 4);
            $html = '';
            foreach ($product_details_page_wise as $page => $page_products) {
                if ($i == 0) {
                    $is_first = true;
                }

                if ($i == $len - 1) {
                    $is_last = true;
                }

                $output = view('labels.partials.preview_2')
                            ->with(compact('print', 'page_products', 'business_name', 'barcode_details', 'margin_top', 'margin_left', 'paper_width', 'paper_height', 'is_first', 'is_last', 'factor'))->render();
                print_r($output);
                //$mpdf->WriteHTML($output);

                // if($i < $len - 1){
                //     // '', '', '', '', '', '', $margin_left, $margin_left, $margin_top, $margin_top, '', '', '', '', '', '', 0, 0, 0, 0, '', [$barcode_details->paper_width*1, $barcode_details->paper_height*1]
                //     $mpdf->AddPage();
                // }

                $i++;
            }

            print_r('<script>window.print()</script>');
            exit;
            //return $output;

            //$mpdf->Output();

            // $page_height = null;
            // if ($barcode_details->is_continuous) {
            //     $rows = ceil($total_qty/$barcode_details->stickers_in_one_row) + 0.4;
            //     $barcode_details->paper_height = $barcode_details->top_margin + ($rows*$barcode_details->height) + ($rows*$barcode_details->row_distance);
            // }

            // $output = view('labels.partials.preview')
            //     ->with(compact('print', 'product_details', 'business_name', 'barcode_details', 'product_details_page_wise'))->render();

            // $output = ['html' => $html,
            //                 'success' => true,
            //                 'msg' => ''
            //             ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = __('lang_v1.barcode_label_error');
        }

        //return $output;
    }

    /**
     * Uma linha da folha de etiquetas, com o preço que preview() imprimiria.
     *
     * ⛔ Regra mestre de valor: isto NÃO calcula preço. São as MESMAS duas chamadas de preview():
     * getDetailsFromVariation() (preço sem grupo) e getVariationGroupPrice() (preço do grupo), com
     * o mesmo tax_id que preview() passa no tipo "Sem imposto". No tipo "Com imposto" preview() passa
     * `true` como tax_id, mas o price_inc_tax não depende dele. A impressão continua em preview().
     *
     * @param  iterable<int>  $grupoIds  grupos de preço ATIVOS do negócio
     */
    private function linhaEtiqueta(int $business_id, int $variation_id, iterable $grupoIds): array
    {
        $d = $this->productUtil->getDetailsFromVariation($variation_id, $business_id, null, false);

        $precos = ['0' => [
            'inclusive' => $this->precoImpresso($d->sell_price_inc_tax),
            'exclusive' => $this->precoImpresso($d->default_sell_price),
        ]];
        foreach ($grupoIds as $gid) {
            $g = $this->productUtil->getVariationGroupPrice($variation_id, $gid, $d->tax_id);
            $precos[(string) $gid] = [
                'inclusive' => $this->precoImpresso($g['price_inc_tax']),
                'exclusive' => $this->precoImpresso($g['price_exc_tax']),
            ];
        }

        return [
            'product_id' => (int) $d->product_id,
            'variation_id' => (int) $d->variation_id,
            'nome' => (string) $d->product_actual_name,
            'variacao' => $d->is_dummy == 1 ? null : $d->product_variation_name.': '.$d->variation_name,
            'sku' => (string) $d->sub_sku,
            'precos' => $precos,
        ];
    }

    /** @return array{ordem_id: int, variation_id: int, lote: string, preparo: string, validade: string|null, por: string}|null */
    private function preparo(int $business_id, mixed $ordem): ?array
    {
        return is_scalar($ordem) && (int) $ordem > 0
            ? app(ValidadeDoPreparo::class)->daOrdem($business_id, FiliaisDoUsuario::lista($business_id), (int) $ordem)
            : null;
    }

    /**
     * O texto do preço como preview_2.blade.php imprime: símbolo da moeda + @num_format.
     * Grupo sem preço cadastrado volta '' de getVariationGroupPrice(): aqui vira null ("sem preço").
     */
    private function precoImpresso($valor): ?string
    {
        if ($valor === '' || $valor === null) {
            return null;
        }
        $moeda = session('currency') ?? [];

        return trim(($moeda['symbol'] ?? '').' '.number_format(
            (float) $valor,
            (int) session('business.currency_precision', 2),
            $moeda['decimal_separator'] ?? ',',
            $moeda['thousand_separator'] ?? '.'
        ));
    }
}

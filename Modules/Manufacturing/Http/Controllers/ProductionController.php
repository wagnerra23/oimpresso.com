<?php

namespace Modules\Manufacturing\Http\Controllers;

use App\BusinessLocation;
use App\Exceptions\PurchaseSellMismatch;
use App\Media;
use App\Services\Estoque\AcertoETiragem;
use App\Services\Estoque\InsumoEquivalente;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Services\Suprimentos\RetalhosComMedida;
use App\Transaction;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use DB;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Manufacturing\Concerns\LogsWithPiiRedactor;
use Modules\Manufacturing\Support\OcultaCusto;
use Modules\Manufacturing\Entities\MfgIngredientGroup;
use Modules\Manufacturing\Entities\MfgRecipe;
use Modules\Manufacturing\Http\Requests\StoreProductionRequest;
use Modules\Manufacturing\Http\Requests\UpdateProductionRequest;
use Modules\Manufacturing\Services\CustoPeloLoteConsumido;
use Modules\Manufacturing\Services\LiberacaoDaOrdem;
use Modules\Manufacturing\Services\ProductionService;
use Modules\Manufacturing\Services\ReaberturaDaOrdem;
use Modules\Manufacturing\Services\RecipeBomService;
use Modules\Manufacturing\Services\VersaoDaReceita;
use Modules\Manufacturing\Utils\ManufacturingUtil;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Yajra\DataTables\Facades\DataTables;

class ProductionController extends Controller
{
    use LogsWithPiiRedactor; // D7.a Wave 17 — wrap Log::emergency com PiiRedactor
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    protected $productUtil;

    protected $transactionUtil;

    protected $mfgUtil;

    protected $businessUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil, ProductUtil $productUtil, TransactionUtil $transactionUtil, ManufacturingUtil $mfgUtil, BusinessUtil $businessUtil)
    {
        $this->moduleUtil = $moduleUtil;
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->mfgUtil = $mfgUtil;
        $this->businessUtil = $businessUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index(ProductionService $productionService, RecipeBomService $bomService)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        // O ramo AJAX abaixo alimenta o DataTables da tela Blade e SEGUE INTACTO — é ele
        // que faz `?legacy=1` continuar funcionando de verdade, não só renderizar.
        // ⚠️ `! request()->header('X-Inertia')` é OBRIGATÓRIO aqui (bug em prod 2026-09-04).
        // O cliente do Inertia manda `X-Requested-With: XMLHttpRequest`, então
        // `request()->ajax()` é TRUE numa navegação SPA — sem este guarda o controller
        // devolvia o JSON do DataTables e o Inertia estourava "All Inertia requests must
        // receive a valid Inertia response". Quebrou ao clicar nas abas depois do cutover.
        // Mesmo idioma do middleware AdminSidebarMenu (ver CoworkSidebarController §PEGADINHA).
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $productions = Transaction::join(
                'business_locations AS bl',
                'transactions.location_id',
                '=',
                'bl.id'
                )->join('purchase_lines as pl', 'pl.transaction_id', '=', 'transactions.id')
                ->leftJoin('units as su', 'pl.sub_unit_id', '=', 'su.id')
                ->join('variations as v', 'v.id', '=', 'pl.variation_id')
                ->join('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')
                ->join('products as p', 'p.id', '=', 'v.product_id')
                ->join('units as u', 'p.unit_id', '=', 'u.id')
                ->where('transactions.business_id', $business_id)
                ->where('transactions.type', 'production_purchase')
                ->select(
                    'transactions.id',
                    'transaction_date',
                    'ref_no',
                    'bl.name as location_name',
                    DB::raw('IF(p.type="variable", 
                            CONCAT(p.name, " - ", pv.name, " - ", v.name, " (", v.sub_sku, ")"), 
                            CONCAT(p.name, " (", v.sub_sku, ")") 
                            ) as product_name'),
                    'pl.quantity',
                    'final_total',
                    'su.short_name as sub_unit_name',
                    'su.base_unit_multiplier',
                    'u.short_name as unit_name',
                    'mfg_is_final'
                )->groupBy('transactions.id');

            if (! empty(request()->start_date) && ! empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $productions->whereDate('transactions.transaction_date', '>=', $start)
                            ->whereDate('transactions.transaction_date', '<=', $end);
            }

            if (request()->has('location_id')) {
                $location_id = request()->get('location_id');
                if (! empty($location_id)) {
                    $productions->where('transactions.location_id', $location_id);
                }
            }

            if (request()->has('is_final')) {
                $productions->where('transactions.mfg_is_final', 1);
            }

            return Datatables::of($productions)
                ->blacklist(OcultaCusto::podeVer() ? ['password'] : ['final_total'])
                ->addColumn('action', function ($row) {
                    $html = '<button data-href="'.action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'show'], $row->id).'" class="btn btn-info btn-xs btn-modal" data-container=".view_modal"><i class="fa fa-eye"></i> '.__('messages.view').'</button>';
                    if ($row->mfg_is_final == 0) {
                        $html .= ' <a href="'.action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'edit'], $row->id).'" class="btn btn-primary btn-xs"><i class="fa fa-edit"></i> '.__('messages.edit').'</a>';

                        $html .= ' <button data-href="'.action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'destroy'], [$row->id]).'" class="delete-production btn btn-xs btn-danger"><i class="fa fa-trash"></i> '.__('messages.delete').'</button>';
                    }

                    return $html;
                })
                ->editColumn(
                    'final_total',
                    OcultaCusto::podeVer() ? '<span class="display_currency final_total" data-currency_symbol="true" data-orig-value="{{$final_total}}">{{$final_total}}</span>' : '—'
                )
                ->editColumn(
                    'quantity',
                    function ($row) {
                        $qty = empty($row->base_unit_multiplier) ? $row->quantity : $row->quantity / $row->base_unit_multiplier;
                        $unit = empty($row->sub_unit_name) ? $row->unit_name : $row->sub_unit_name;

                        return "<span class='display_currency' data-currency_symbol='false' data-orig-value='$qty' data-is_quantity='true'>$qty</span> $unit";
                    }
                )
                ->editColumn('transaction_date', fn ($row) => \App\Services\Suprimentos\DataDoDocumento::mostrar($row->transaction_date))
                ->rawColumns(['final_total', 'action', 'quantity'])
                ->filterColumn('product_name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(p.name, ' - ', pv.name, ' - ', v.name, ' (', v.sub_sku, ')') like ?", ["%{$keyword}%"]);
                })
                ->make(true);
        }

        // CUTOVER 2026-09-04 — ver a nota em SettingsController@index. `?legacy=1` devolve
        // o Blade no MESMO endereço; nenhuma rota removida.
        if (request()->boolean('legacy')) {
            $business_locations = BusinessLocation::forDropdown($business_id);

            return view('manufacturing::production.index')->with(compact('business_locations'));
        }

        return $this->indexV2($productionService, $bomService);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $recipe_dropdown = MfgRecipe::forDropdown($business_id);

        return view('manufacturing::production.create')
                ->with(compact('business_locations', 'recipe_dropdown'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * D8.c Security — Wave S: type-hint StoreProductionRequest (FormRequest).
     * Authorize/rules movidos pra Modules\Manufacturing\Http\Requests\StoreProductionRequest.
     * Permission check legacy mantido como defense-in-depth.
     *
     * @return Response
     */
    public function store(StoreProductionRequest $request)
    {
        $business_id = $request->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        $this->garantirProdutoELocalDaEmpresa($request, $business_id);

        try {
            $nivelTransacao = DB::transactionLevel();

            // Rules originais já validadas pelo FormRequest — bloco removido. Preservado payload original.

            //Create Production purchase
            $manufacturing_settings = $this->mfgUtil->getSettings($business_id);
            $user_id = $request->session()->get('user.id');

            $transaction_data = $request->only(['ref_no', 'transaction_date', 'location_id']);

            $is_final = ! empty($request->input('finalize')) ? 1 : 0;
            $transaction_data['business_id'] = $business_id;
            $transaction_data['created_by'] = $user_id;
            $transaction_data['type'] = 'production_purchase';
            $transaction_data['status'] = $is_final ? 'received' : 'pending';
            $transaction_data['payment_status'] = 'due';
            $transaction_data['transaction_date'] = $this->productUtil->uf_date($transaction_data['transaction_date'], true);

            if ($is_final) {
                app(LiberacaoDaOrdem::class)->exigir((int) $business_id, null, (int) $request->input('variation_id')); // US-ESTOQUE-012
            }

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount($transaction_data['type']);
            //Generate reference number
            if (empty($transaction_data['ref_no'])) {
                $prefix = ! empty($manufacturing_settings['ref_no_prefix']) ? $manufacturing_settings['ref_no_prefix'] : null;
                $transaction_data['ref_no'] = $this->productUtil->generateReferenceNumber($transaction_data['type'], $ref_count, null, $prefix);
            }
            $variation_id = $request->input('variation_id');
            $variation = Variation::where('id', $variation_id)
                                ->with(['product'])
                                ->first();
            // Linhas de consumo montadas ANTES do total: o total da ordem sai delas, no servidor (UC-OP-19).
            $sell_lines = [];
            $ingredient_quantities = ! empty($request->input('ingredients')) ? $request->input('ingredients') : [];

            //Get ingredient details to create sell lines
            $recipe = MfgRecipe::where('variation_id', $variation_id)->first();

            $all_variation_details = $this->mfgUtil->getIngredientDetails($recipe, $business_id);

            foreach ($all_variation_details as $variation_details) {
                $insumo = $variation_details['variation'];

                $line_sub_unit_id = ! empty($ingredient_quantities[$variation_details['id']]['sub_unit_id']) ?
                                $ingredient_quantities[$variation_details['id']]['sub_unit_id'] : null;
                $line_multiplier = ! empty($line_sub_unit_id) ? $variation_details['sub_units'][$line_sub_unit_id]['multiplier'] : 1;

                $mfg_waste_percent = ! empty($ingredient_quantities[$variation_details['id']]['mfg_waste_percent']) ? $this->productUtil->num_uf($ingredient_quantities[$variation_details['id']]['mfg_waste_percent']) : 0;

                $mfg_ingredient_group_id = ! empty($ingredient_quantities[$variation_details['id']]['mfg_ingredient_group_id']) ? $ingredient_quantities[$variation_details['id']]['mfg_ingredient_group_id'] : null;

                $sell_lines[] = [
                    'product_id' => $insumo->product_id,
                    'variation_id' => $insumo->id,
                    'quantity' => $this->productUtil->num_uf($ingredient_quantities[$variation_details['id']]['quantity']),
                    'item_tax' => 0,
                    'tax_id' => null,
                    'unit_price' => $insumo->dpp_inc_tax * $line_multiplier,
                    'unit_price_inc_tax' => $insumo->dpp_inc_tax * $line_multiplier,
                    'enable_stock' => $variation_details['enable_stock'],
                    'product_unit_id' => $insumo->product->unit_id,
                    'sub_unit_id' => $line_sub_unit_id,
                    'base_unit_multiplier' => $line_multiplier,
                    'mfg_waste_percent' => $mfg_waste_percent,
                    'mfg_ingredient_group_id' => $mfg_ingredient_group_id,
                ];
            }

            $quantity = $request->input('quantity');
            $waste_units = $this->productUtil->num_uf($request->input('mfg_wasted_units'));
            $uf_qty = $this->productUtil->num_uf($quantity);
            // SDD §4 / handoff §9: o cliente nunca é fonte de `final_total` (UC-OP-19).
            $final_total = $this->totalDaOrdem($sell_lines, $uf_qty, $this->productUtil->num_uf($request->input('production_cost')), $request->input('mfg_production_cost_type'));
            $transaction_data['final_total'] = $final_total;
            if (! empty($waste_units)) {
                $new_qty = $uf_qty - $waste_units;
                $uf_qty = $new_qty;
                $quantity = $this->numeroParaCore($new_qty);
            }

            $final_total_uf = $final_total;

            $unit_purchase_line_total = $final_total_uf / $uf_qty;

            $unit_purchase_line_total_f = $this->numeroParaCore($unit_purchase_line_total);

            $transaction_data['mfg_wasted_units'] = $waste_units;
            $transaction_data['mfg_production_cost'] = $this->productUtil->num_uf($request->input('production_cost'));
            $transaction_data['mfg_production_cost_type'] = $request->input('mfg_production_cost_type');
            $transaction_data['mfg_is_final'] = $is_final;
            $purchase_line_data = [
                'variation_id' => $variation_id,
                'quantity' => $quantity,
                'product_id' => $variation->product_id,
                'product_unit_id' => $variation->product->unit_id,
                'pp_without_discount' => $unit_purchase_line_total_f,
                'discount_percent' => 0,
                'purchase_price' => $unit_purchase_line_total_f,
                'purchase_price_inc_tax' => $unit_purchase_line_total_f,
                'item_tax' => 0,
                'purchase_line_tax_id' => null,
                'mfg_date' => $this->transactionUtil->format_date_no_shift($transaction_data['transaction_date']),
            ];
            if (request()->session()->get('business.enable_lot_number') == 1) {
                $purchase_line_data['lot_number'] = $request->input('lot_number');
            }

            if (request()->session()->get('business.enable_product_expiry') == 1) {
                $purchase_line_data['exp_date'] = $request->input('exp_date');
            }

            if (! empty($request->input('sub_unit_id'))) {
                $purchase_line_data['sub_unit_id'] = $request->input('sub_unit_id');
            }

            DB::beginTransaction();
            if ($is_final) {
                $this->conferirReserva((int) $business_id, (int) $transaction_data['location_id'], $sell_lines, null, (int) $variation_id);
            }

            $transaction = Transaction::create($transaction_data);
            if ($recipe !== null) {
                app(VersaoDaReceita::class)->daOrdem((int) $business_id, (int) $transaction->id, (int) $recipe->id); // US-ESTOQUE-010
            }

            Media::uploadMedia($business_id, $transaction, $request, 'documents', false);

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            $update_product_price = ! empty($manufacturing_settings['enable_updating_product_price']) && $is_final ? true : false;

            $this->productUtil->createOrUpdatePurchaseLines($transaction, [$purchase_line_data], $currency_details, $update_product_price);

            //Adjust stock over selling if found
            $this->productUtil->adjustStockOverSelling($transaction);
            if ($is_final) {
                app(\App\Services\Estoque\ValidadeDoPreparo::class)->aplicar((int) $business_id, (int) $transaction->id); // US-ESTOQUE-050
            }

            //Create production sell
            $transaction_sell_data = [
                'business_id' => $business_id,
                'location_id' => $transaction->location_id,
                'transaction_date' => $transaction->transaction_date,
                'created_by' => $transaction->created_by,
                'status' => $is_final ? 'final' : 'draft',
                'type' => 'production_sell',
                'mfg_parent_production_purchase_id' => $transaction->id,
                'payment_status' => 'due',
                'final_total' => $transaction->final_total,
            ];


            //Create Sell Transfer transaction
            $production_sell = Transaction::create($transaction_sell_data);

            if (! empty($sell_lines)) {
                // As linhas já vêm em número (num_uf acima): sem uf_data=false o core relê e 0,125 vira 125 (UC-OP-20).
                $this->transactionUtil->createOrUpdateSellLines($production_sell, $sell_lines, $transaction_sell_data['location_id'], null, null, ['mfg_waste_percent' => 'mfg_waste_percent', 'mfg_ingredient_group_id' => 'mfg_ingredient_group_id'], false);
            }

            if ($production_sell->status == 'final') {
                foreach ($sell_lines as $sell_line) {
                    if ($sell_line['enable_stock']) {
                        $line_qty = $sell_line['quantity'] * $sell_line['base_unit_multiplier'];
                        $this->productUtil->decreaseProductQuantity(
                            $sell_line['product_id'],
                            $sell_line['variation_id'],
                            $production_sell->location_id,
                            $line_qty
                        );
                    }
                }

                $business_details = $this->businessUtil->getDetails($business_id);
                $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $production_sell->location_id,
                    'pos_settings' => $pos_settings,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $production_sell->sell_lines, 'production_purchase');
                if (app(RegrasDeSuprimentos::class)->ligada((int) $business_id, 'custo_pelo_lote_consumido')) {
                    app(CustoPeloLoteConsumido::class)->aplicar((int) $business_id, $transaction);
                }
            }

            app(ReservaDoInsumoDaOrdem::class)->acertar((int) $business_id, (int) $transaction->id); // US-ESTOQUE-030
            $avisoDaOrdem = $is_final ? '' : app(ReservaDoInsumoDaOrdem::class)->aviso((int) $business_id, (int) $transaction->id)
                .app(InsumoEquivalente::class)->aviso((int) $business_id, (int) $transaction->id)
                .app(RetalhosComMedida::class)->aviso((int) $business_id, (int) $transaction->id);

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.added_success').$avisoDaOrdem,
            ];
        } catch (ModelNotFoundException|ValidationException|HttpExceptionInterface $e) {
            // 404, validação e abort não são falha da ordem: seguem para o handler (UC-OP-15).
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            throw $e;
        } catch (PurchaseSellMismatch|\DomainException $e) {
            // Falta de insumo: a mensagem do núcleo diz qual é (UC-EST-42).
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            $output = ['success' => 0, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            $this->logSafeEmergency('production', $e); // D7.a Wave 17 LGPD

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'index'])->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @return Response
     */
    public function show($id)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        $production_purchase = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_purchase')
                                    ->with(['purchase_lines', 'purchase_lines.variations', 'purchase_lines.variations.product_variation', 'purchase_lines.variations.product',
                                        'purchase_lines.sub_unit', 'purchase_lines.variations.product.unit', 'media', ])
                                    ->findOrFail($id);
        // UC-OP-22 (lote 2.5 da auditoria): ordem de local que o usuário não pode é 403.
        $this->exigirLocalPermitido($production_purchase->location_id);

        $production_sell = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_sell')
                                    ->where('mfg_parent_production_purchase_id', $production_purchase->id)
                                    ->with([
                                        'sell_lines',
                                        'sell_lines.variations',
                                        'sell_lines.variations.product_variation',
                                        'sell_lines.variations.product',
                                        'sell_lines.sub_unit',
                                        'sell_lines.sell_line_purchase_lines',
                                        'sell_lines.sell_line_purchase_lines.purchase_line',
                                    ])
                                    ->first();

        $purchase_line = $production_purchase->purchase_lines[0];
        $base_unit_multiplier = ! empty($purchase_line->sub_unit) ? $purchase_line->sub_unit->base_unit_multiplier : 1;
        $quantity = $purchase_line->quantity / $base_unit_multiplier;
        $quantity_wasted = 0;
        $unit_name = ! empty($purchase_line->sub_unit) ? $purchase_line->sub_unit->short_name : $purchase_line->variations->product->unit->short_name;
        if (! empty($production_purchase->mfg_wasted_units)) {
            $quantity_wasted = $production_purchase->mfg_wasted_units;
            $quantity += $quantity_wasted;
        }

        $actual_quantity = $quantity * $base_unit_multiplier;

        $ingredients = [];
        $ingredient_groups = [];
        $total_ingredients_price = 0;
        //Format sell lines
        foreach ($production_sell->sell_lines as $sell_line) {
            $variation = $sell_line->variations;
            $sell_line_qty = empty($sell_line->sub_unit) ? $sell_line->quantity : $sell_line->quantity / $sell_line->sub_unit->base_unit_multiplier;
            $unit = empty($sell_line->sub_unit) ? $variation->product->unit->short_name : $sell_line->sub_unit->short_name;

            $line_total_price = $variation->dpp_inc_tax * $sell_line->quantity;
            $total_ingredients_price += $line_total_price;

            $waste_percent = ! empty($sell_line->mfg_waste_percent) ? $sell_line->mfg_waste_percent : 0;
            $wasted_qty = $this->moduleUtil->calc_percentage($sell_line_qty, $waste_percent);
            $final_quantity = $sell_line_qty - $wasted_qty;

            $lot_numbers = [];

            foreach ($sell_line->sell_line_purchase_lines as $slpl) {
                $lot_number = ! empty($slpl->purchase_line->lot_number) ? $slpl->purchase_line->lot_number : '';
                if (! empty($slpl->purchase_line->exp_date)) {
                    $lot_number .= ' - '.$this->moduleUtil->format_date($slpl->purchase_line->exp_date);
                }

                if ($lot_number != '') {
                    $lot_numbers[] = $lot_number;
                }
            }

            if (empty($sell_line->mfg_ingredient_group_id)) {
                $ingredients[] = [
                    'dpp_inc_tax' => $variation->dpp_inc_tax,
                    'quantity' => $sell_line_qty,
                    'full_name' => $variation->full_name,
                    'id' => $variation->id,
                    'unit' => $unit,
                    'allow_decimal' => $variation->product->unit->allow_decimal,
                    'variation' => $variation,
                    'enable_stock' => $variation->product->enable_stock,
                    'total_price' => $line_total_price,
                    'waste_percent' => $waste_percent,
                    'final_quantity' => $final_quantity,
                    'lot_numbers' => implode(', ', $lot_numbers),
                ];
            } else {
                if (! isset($ingredient_groups[$sell_line->mfg_ingredient_group_id]['ig_name'])) {
                    $i_group = MfgIngredientGroup::find($sell_line->mfg_ingredient_group_id);
                    $ingredient_groups[$sell_line->mfg_ingredient_group_id]['ig_name'] = $i_group->name;
                    $ingredient_groups[$sell_line->mfg_ingredient_group_id]['ig_description'] = $i_group->description;
                }
                $ingredient_groups[$sell_line->mfg_ingredient_group_id]['ig_ingredients'][] = [
                    'dpp_inc_tax' => $variation->dpp_inc_tax,
                    'quantity' => $sell_line_qty,
                    'full_name' => $variation->full_name,
                    'id' => $variation->id,
                    'unit' => $unit,
                    'allow_decimal' => $variation->product->unit->allow_decimal,
                    'variation' => $variation,
                    'enable_stock' => $variation->product->enable_stock,
                    'total_price' => $line_total_price,
                    'waste_percent' => $waste_percent,
                    'final_quantity' => $final_quantity,
                    'lot_numbers' => implode(', ', $lot_numbers),
                ];
            }
        }

        $total_production_cost = 0;
        if (! empty($production_purchase->mfg_production_cost)) {
            $total_production_cost = $production_purchase->mfg_production_cost;
            if ($production_purchase->mfg_production_cost_type == 'percentage') {
                $total_production_cost = $this->transactionUtil->calc_percentage($total_ingredients_price, $production_purchase->mfg_production_cost);
            } elseif ($production_purchase->mfg_production_cost_type == 'per_unit') {
                $total_production_cost = $production_purchase->mfg_production_cost * $quantity;
            }
        }

        return view('manufacturing::production.show')->with(compact('production_purchase', 'production_sell', 'purchase_line', 'ingredients', 'unit_name', 'quantity', 'quantity_wasted', 'actual_quantity', 'total_production_cost', 'ingredient_groups'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        $production_purchase = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_purchase')
                                    ->with(['purchase_lines', 'purchase_lines.variations', 'purchase_lines.variations.product_variation', 'purchase_lines.variations.product', 'media'])
                                    ->findOrFail($id);
        // UC-OP-22 (lote 2.5 da auditoria): ordem de local que o usuário não pode é 403.
        $this->exigirLocalPermitido($production_purchase->location_id);

        //Finalized production should not be editable
        if ($production_purchase->mfg_is_final == 1) {
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];

            return redirect()->action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'index'])->with('status', $output);
        }

        $production_sell = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_sell')
                                    ->where('mfg_parent_production_purchase_id', $production_purchase->id)
                                    ->with(['sell_lines', 'sell_lines.variations', 'sell_lines.variations.product_variation', 'sell_lines.variations.product', 'sell_lines.variations.product.unit'])
                                    ->first();
        $purchase_line = $production_purchase->purchase_lines[0];

        $recipe = MfgRecipe::where('variation_id', $purchase_line->variation_id)
                        ->first();

        $base_unit_multiplier = ! empty($purchase_line->sub_unit) ? $purchase_line->sub_unit->base_unit_multiplier : 1;
        $quantity = $purchase_line->quantity / $base_unit_multiplier;
        $quantity_wasted = 0;

        if (! empty($production_purchase->mfg_wasted_units)) {
            $quantity_wasted = $production_purchase->mfg_wasted_units;
            $quantity += $quantity_wasted;
        }

        $actual_quantity = $quantity * $base_unit_multiplier;

        $sub_units = $this->moduleUtil->getSubUnits($business_id, $purchase_line->variations->product->unit->id);
        $unit_name = $purchase_line->variations->product->unit->short_name;
        $sub_unit_id = $purchase_line->sub_unit_id;

        $ingredients = [];
        $total_ingredients_price = 0;
        foreach ($production_sell->sell_lines as $sell_line) {
            $variation = $sell_line->variations;

            $line_sub_units = $this->moduleUtil->getSubUnits($business_id, $variation->product->unit->id);
            $is_line_sub_unit = false;
            $line_sub_unit_id = null;
            $multiplier = 1;
            $line_unit_name = $variation->product->unit->short_name;
            $allow_decimal = $variation->product->unit->allow_decimal;
            if (! empty($line_sub_units)) {
                foreach ($line_sub_units as $key => $value) {
                    if (! empty($sell_line->sub_unit_id) && $sell_line->sub_unit_id == $key) {
                        $line_sub_unit_id = $sell_line->sub_unit_id;
                        $multiplier = $value['multiplier'];
                        $allow_decimal = $value['allow_decimal'];
                        $line_unit_name = $value['name'];
                    }
                }
                $is_line_sub_unit = true;
            }

            $unit_quantity = $sell_line->quantity / $actual_quantity;

            $line_total_price = $variation->dpp_inc_tax * $sell_line->quantity;
            $total_ingredients_price += $line_total_price;

            $waste_percent = ! empty($sell_line->mfg_waste_percent) ? $sell_line->mfg_waste_percent : 0;
            $wasted_qty = $this->moduleUtil->calc_percentage($sell_line->quantity, $waste_percent);
            $final_quantity = ($sell_line->quantity - $wasted_qty) / $multiplier;
            $ig_name = '';
            if (! empty($sell_line->mfg_ingredient_group_id)) {
                $i_group = MfgIngredientGroup::find($sell_line->mfg_ingredient_group_id);
                $ig_name = ! empty($i_group->name) ? $i_group->name : '';
            }
            $ingredients[] = [
                'dpp_inc_tax' => $variation->dpp_inc_tax,
                'quantity' => $sell_line->quantity / $multiplier,
                'full_name' => $variation->full_name,
                'variation_id' => $variation->id,
                'unit' => $line_unit_name,
                'allow_decimal' => $allow_decimal,
                'variation' => $variation,
                'enable_stock' => $variation->product->enable_stock,
                'is_sub_unit' => $is_line_sub_unit,
                'sub_units' => $line_sub_units,
                'sub_unit_id' => $line_sub_unit_id,
                'multiplier' => $multiplier,
                'unit_quantity' => $unit_quantity,
                'total_price' => $line_total_price,
                'waste_percent' => $waste_percent,
                'final_quantity' => $final_quantity,
                'id' => $sell_line->id,
                'mfg_ingredient_group_id' => $sell_line->mfg_ingredient_group_id,
                'ingredient_group_name' => $ig_name,
            ];
        }

        $total_production_cost = 0;
        if (! empty($recipe->extra_cost)) {
            $total_production_cost = $this->transactionUtil->calc_percentage($total_ingredients_price, $recipe->extra_cost);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $variation_name = $purchase_line->variations->product->name;
        if ($purchase_line->variations->product->type == 'variable') {
            $variation_name .= ' - '.
            $purchase_line->variations->product_variation->name.
            ' - '.$purchase_line->variations->name;
        }
        $variation_name .= ' ('.$purchase_line->variations->sub_sku.')';
        $recipe_dropdown = [$purchase_line->variation_id => $variation_name];

        $business_details = $this->businessUtil->getDetails($business_id);
        $pos_settings = empty($business_details->pos_settings) ? $this->businessUtil->defaultPosSettings() : json_decode($business_details->pos_settings, true);

        $manufacturing_settings = $this->mfgUtil->getSettings($business_id);

        return view('manufacturing::production.edit')->with(compact('production_purchase', 'production_sell', 'business_locations', 'recipe_dropdown', 'ingredients', 'business_details', 'pos_settings', 'sub_units', 'quantity', 'quantity_wasted', 'actual_quantity', 'recipe', 'unit_name', 'sub_unit_id', 'total_production_cost', 'manufacturing_settings'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  UpdateProductionRequest  $request
     * @return Response
     */
    public function update(UpdateProductionRequest $request, $id)
    {
        $business_id = $request->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        $this->garantirProdutoELocalDaEmpresa($request, $business_id);

        try {
            $nivelTransacao = DB::transactionLevel();

            // Data, local, total e os números da ordem: `UpdateProductionRequest` (UC-OP-15, UC-OP-21).

            //Create Production purchase
            $transaction_data = $request->only(['ref_no', 'transaction_date', 'location_id']);

            $is_final = ! empty($request->input('finalize')) ? 1 : 0;

            $manufacturing_settings = $this->mfgUtil->getSettings($business_id);

            $transaction_data['status'] = $is_final ? 'received' : 'pending';
            $transaction_data['payment_status'] = 'due';
            $transaction_data['transaction_date'] = $this->productUtil->uf_date($transaction_data['transaction_date'], true);

            $variation_id = $request->input('variation_id');
            $variation = Variation::where('id', $variation_id)
                                ->with(['product'])
                                ->first();
            $transaction = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_purchase')
                                    ->findOrFail($id);
            // UC-OP-22: a ordem gravada também tem de estar num local permitido (o novo é conferido antes do `try`).
            $this->exigirLocalPermitido($transaction->location_id);

            //Finalized production should not be editable
            if ($transaction->mfg_is_final == 1) {
                $output = ['success' => 0,
                    'msg' => __('messages.something_went_wrong'),
                ];

                return redirect()->action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'index'])->with('status', $output);
            }

            if ($is_final) {
                app(LiberacaoDaOrdem::class)->exigir((int) $business_id, (int) $transaction->id, (int) $transaction->purchase_lines()->value('variation_id')); // US-ESTOQUE-012
            }

            //Create Sell Transfer transaction
            $production_sell = Transaction::where('business_id', $business_id)
                                    ->where('type', 'production_sell')
                                    ->with('sell_lines', 'sell_lines.product', 'sell_lines.variations')
                                    ->where('mfg_parent_production_purchase_id', $transaction->id)
                                    ->first();

            // Linhas de consumo montadas ANTES do total: o total da ordem sai delas, no servidor (UC-OP-19).
            $sell_lines = [];
            $ingredient_quantities = $request->input('ingredients');

            foreach ($production_sell->sell_lines as $sell_line) {
                $insumo = $sell_line->variations;

                $line_sub_unit_id = ! empty($ingredient_quantities[$sell_line->id]['sub_unit_id']) ?
                                $ingredient_quantities[$sell_line->id]['sub_unit_id'] : null;
                $line_multiplier = 1;
                if (! empty($line_sub_unit_id)) {
                    $sub_units = $this->productUtil->getSubUnits($business_id, $sell_line->product->unit_id);
                    $line_multiplier = ! empty($sub_units[$line_sub_unit_id]['multiplier']) ? $sub_units[$line_sub_unit_id]['multiplier'] : 1;
                }

                $mfg_waste_percent = ! empty($ingredient_quantities[$sell_line->id]['mfg_waste_percent']) ? $this->productUtil->num_uf($ingredient_quantities[$sell_line->id]['mfg_waste_percent']) : 0;

                $mfg_ingredient_group_id = ! empty($ingredient_quantities[$sell_line->id]['mfg_ingredient_group_id']) ? $ingredient_quantities[$sell_line->id]['mfg_ingredient_group_id'] : null;

                $sell_lines[] = [
                    'product_id' => $insumo->product_id,
                    'variation_id' => $insumo->id,
                    'quantity' => $this->productUtil->num_uf($ingredient_quantities[$sell_line->id]['quantity']),
                    'item_tax' => 0,
                    'tax_id' => null,
                    'unit_price' => $insumo->dpp_inc_tax * $line_multiplier,
                    'unit_price_inc_tax' => $insumo->dpp_inc_tax * $line_multiplier,
                    'enable_stock' => $sell_line->product->enable_stock,
                    'product_unit_id' => $insumo->product->unit_id,
                    'sub_unit_id' => $line_sub_unit_id,
                    'base_unit_multiplier' => $line_multiplier,
                    'mfg_waste_percent' => $mfg_waste_percent,
                    'mfg_ingredient_group_id' => $mfg_ingredient_group_id,
                ];
            }

            $quantity = $request->input('quantity');
            $waste_units = $this->productUtil->num_uf($request->input('mfg_wasted_units'));
            $uf_qty = $this->productUtil->num_uf($quantity);
            // SDD §4 / handoff §9: o cliente nunca é fonte de `final_total` (UC-OP-19).
            $final_total = $this->totalDaOrdem($sell_lines, $uf_qty, $this->productUtil->num_uf($request->input('production_cost')), $request->input('mfg_production_cost_type'));
            $transaction_data['final_total'] = $final_total;
            if (! empty($waste_units)) {
                $new_qty = $uf_qty - $waste_units;
                $uf_qty = $new_qty;
                $quantity = $this->numeroParaCore($new_qty);
            }

            $final_total_uf = $final_total;

            $unit_purchase_line_total = $final_total_uf / $uf_qty;

            $unit_purchase_line_total_f = $this->numeroParaCore($unit_purchase_line_total);

            $transaction_data['mfg_wasted_units'] = $waste_units;
            $transaction_data['mfg_production_cost'] = $this->productUtil->num_uf($request->input('production_cost'));
            $transaction_data['mfg_production_cost_type'] = $request->input('mfg_production_cost_type');
            $transaction_data['mfg_is_final'] = $is_final;
            $purchase_line_data = [
                'variation_id' => $variation_id,
                'quantity' => $quantity,
                'product_id' => $variation->product_id,
                'product_unit_id' => $variation->product->unit_id,
                'pp_without_discount' => $unit_purchase_line_total_f,
                'discount_percent' => 0,
                'purchase_price' => $unit_purchase_line_total_f,
                'purchase_price_inc_tax' => $unit_purchase_line_total_f,
                'item_tax' => 0,
                'purchase_line_tax_id' => null,
                'mfg_date' => $this->transactionUtil->format_date_no_shift($transaction_data['transaction_date']),
            ];

            if (request()->session()->get('business.enable_lot_number') == 1) {
                $purchase_line_data['lot_number'] = $request->input('lot_number');
            }

            if (request()->session()->get('business.enable_product_expiry') == 1) {
                $purchase_line_data['exp_date'] = $request->input('exp_date');
            }

            if (! empty($request->input('sub_unit_id'))) {
                $purchase_line_data['sub_unit_id'] = $request->input('sub_unit_id');
            }

            DB::beginTransaction();
            if ($is_final) {
                $this->conferirReserva((int) $business_id, (int) ($transaction_data['location_id'] ?? $transaction->location_id), $sell_lines, (int) $transaction->id, (int) $variation_id);
            }

            $transaction->update($transaction_data);

            Media::uploadMedia($business_id, $transaction, $request, 'documents', false);

            $currency_details = $this->transactionUtil->purchaseCurrencyDetails($business_id);

            $update_product_price = ! empty($manufacturing_settings['enable_updating_product_price']) && $is_final ? true : false;

            $this->productUtil->createOrUpdatePurchaseLines($transaction, [$purchase_line_data], $currency_details, $update_product_price);

            //Adjust stock over selling if found
            $this->productUtil->adjustStockOverSelling($transaction);
            if ($is_final) {
                app(\App\Services\Estoque\ValidadeDoPreparo::class)->aplicar((int) $business_id, (int) $transaction->id); // US-ESTOQUE-050
            }

            // O local acompanha a ordem: sem ele, o acabado entrava no local novo e o insumo saía do antigo (UC-OP-18).
            $transaction_sell_data = [
                'location_id' => $transaction->location_id,
                'transaction_date' => $transaction->transaction_date,
                'status' => $is_final ? 'final' : 'draft',
                'payment_status' => 'due',
                'final_total' => $transaction->final_total,
            ];

            $production_sell->update($transaction_sell_data);

            if (! empty($sell_lines)) {
                // As linhas já vêm em número (num_uf acima): sem uf_data=false o core relê e 0,125 vira 125 (UC-OP-20).
                $this->transactionUtil->createOrUpdateSellLines($production_sell, $sell_lines, $transaction->location_id, false, 'draft', ['mfg_waste_percent' => 'mfg_waste_percent', 'mfg_ingredient_group_id' => 'mfg_ingredient_group_id'], false);
            }

            if ($transaction_sell_data['status'] == 'final') {
                foreach ($sell_lines as $sell_line) {
                    if ($sell_line['enable_stock']) {
                        $line_qty = $sell_line['quantity'] * $sell_line['base_unit_multiplier'];
                        $this->productUtil->decreaseProductQuantity(
                            $sell_line['product_id'],
                            $sell_line['variation_id'],
                            $production_sell->location_id,
                            $line_qty
                        );
                    }
                }

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $production_sell->location_id,
                    'pos_settings' => $request->session()->get('business.pos_settings'),
                ];
                // As linhas foram lidas antes da edição: sem reler, o lote baixava a quantidade antiga (UC-EST-48).
                $consumidas = \App\TransactionSellLine::where('transaction_id', $production_sell->id)->get();
                $this->transactionUtil->mapPurchaseSell($business, $consumidas, 'production_purchase');
                if (app(RegrasDeSuprimentos::class)->ligada((int) $business_id, 'custo_pelo_lote_consumido')) {
                    app(CustoPeloLoteConsumido::class)->aplicar((int) $business_id, $transaction);
                }
            }

            app(AcertoETiragem::class)->acertar((int) $business_id, (int) $transaction->id); // US-ESTOQUE-041
            app(ReservaDoInsumoDaOrdem::class)->acertar((int) $business_id, (int) $transaction->id); // US-ESTOQUE-030
            $avisoDaOrdem = $is_final ? '' : app(ReservaDoInsumoDaOrdem::class)->aviso((int) $business_id, (int) $transaction->id)
                .app(InsumoEquivalente::class)->aviso((int) $business_id, (int) $transaction->id);

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_success').$avisoDaOrdem,
            ];
        } catch (ModelNotFoundException|ValidationException|HttpExceptionInterface $e) {
            // 404, validação e abort não são falha da ordem: seguem para o handler (UC-OP-15).
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            throw $e;
        } catch (PurchaseSellMismatch|\DomainException $e) {
            // Falta de insumo: a mensagem do núcleo diz qual é (UC-EST-42).
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            $output = ['success' => 0, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            $this->desfazerTransacaoDaOrdem($nivelTransacao);
            $this->logSafeEmergency('production', $e); // D7.a Wave 17 LGPD

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->action([\Modules\Manufacturing\Http\Controllers\ProductionController::class, 'index'])->with('status', $output);
    }

    /**
     * Total da ordem calculado no servidor (SDD §4, handoff §9, UC-OP-19): o `final_total` do navegador não
     * entra. Mesma conta do formulário da tela antiga e do painel (`ProductionService::detalheOrdem`):
     * ingredientes = Σ consumo × custo do insumo × multiplicador da sub-unidade (o `unit_price_inc_tax` da linha
     * já vem multiplicado); custo extra = % sobre os ingredientes, valor × quantidade produzida (com as
     * perdidas) ou valor fixo.
     *
     * @param  array<int, array<string, mixed>>  $linhas
     */
    private function totalDaOrdem(array $linhas, float $quantidadeProduzida, float $custoExtra, ?string $tipo): float
    {
        $ingredientes = 0.0;
        foreach ($linhas as $linha) {
            $ingredientes += (float) $linha['quantity'] * (float) $linha['unit_price_inc_tax'];
        }

        $extra = $custoExtra;
        if ($tipo === 'percentage') {
            $extra = $ingredientes * $custoExtra / 100;
        } elseif ($tipo === 'per_unit') {
            $extra = $custoExtra * $quantidadeProduzida;
        }

        return $ingredientes + $extra;
    }

    /**
     * Número para os utilitários do core que relêem o valor com `num_uf` (`createOrUpdatePurchaseLines`).
     * Vírgula decimal e sem separador de milhar: o `num_uf` lê sem ambiguidade. O `num_f` que estava aqui
     * arredondava a 2 casas (custo unitário 0,005 virava 0,01) e, com milhar em vírgula, devolvia "1,500.00",
     * que o `num_uf` lê como 1,5. Nada é arredondado no meio da conta (handoff §7 ponto 6, UC-OP-20).
     * São 10 casas porque a NF-e aceita até 10 no valor unitário (vUnCom e vUnTrib), como a coluna de
     * `purchase_lines` (UC-V424). Regra da nota fiscal, não reduzir ([W] 2026-12-14).
     */
    private function numeroParaCore(float $valor): string
    {
        return number_format($valor, 10, ',', '');
    }

    /**
     * US-ESTOQUE-030: finalizar não gasta o insumo guardado para outro pedido. Sem a regra ligada, não faz nada.
     *
     * @param  array<int, array<string, mixed>>  $linhas
     */
    private function conferirReserva(int $empresa, int $local, array $linhas, ?int $ordemId, int $pronto): void
    {
        $precisa = [];
        foreach ($linhas as $linha) {
            if (! empty($linha['enable_stock'])) {
                $precisa[(int) $linha['variation_id']] = ($precisa[(int) $linha['variation_id']] ?? 0.0) + (float) $linha['quantity'] * (float) $linha['base_unit_multiplier'];
            }
        }
        app(ReservaDoInsumoDaOrdem::class)->conferir($empresa, $local, $precisa, $ordemId, $pronto);
    }

    /**
     * Desfaz só o que esta requisição abriu. O nível vem do início do `try`: o erro pode nascer
     * antes do `DB::beginTransaction()`, e aí não há nada desta ordem a desfazer.
     */
    private function desfazerTransacaoDaOrdem(int $nivelTransacao): void
    {
        while (DB::transactionLevel() > $nivelTransacao) {
            DB::rollBack();
        }
    }

    /**
     * Reabre a ordem finalizada: o produto sai, os insumos voltam e ela vira rascunho (US-ESTOQUE-007, UC-EST-45).
     * Só na empresa que ligou `reabrir_ordem_finalizada`.
     */
    public function reabrir(int $id, ReaberturaDaOrdem $reabertura, RegrasDeSuprimentos $regras): array
    {
        $business_id = (int) request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }
        abort_unless($regras->ligada($business_id, 'reabrir_ordem_finalizada'), 404);
        abort_unless($this->ordemEmLocalPermitido($business_id, $id), 404);

        try {
            $ordem = $reabertura->reabrir($business_id, $id);

            return ['success' => true, 'msg' => "Ordem {$ordem->ref_no} reaberta: o produto saiu do estoque e os insumos voltaram."];
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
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
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            // UC-OP-23 (lote 2.7 da auditoria): o rascunho é a compra de produção mais a venda de produção
            // que consome os insumos. Antes só a compra saía, por Builder (sem registro na trilha), e a venda
            // ficava órfã; e o "excluído" vinha mesmo quando nada era apagado (ordem finalizada ou id que não
            // existe). Rascunho não movimenta estoque (compra `pending`, venda `draft`).
            $nivelTransacao = DB::transactionLevel();
            try {
                $ordem = Transaction::where('id', $id)
                            ->where('business_id', $business_id)
                            ->where('type', 'production_purchase')
                            ->where('mfg_is_final', 0)
                            ->first();
                if ($ordem === null) {
                    // Finalizada ou id que não existe: nada foi apagado, a resposta não diz que foi.
                    throw new ModelNotFoundException();
                }
                $lojaAlheia = app(\App\Services\Loja\LojaDoUsuario::class)->recusa((int) $business_id, 'excluir ordem', $ordem->location_id);
                if ($lojaAlheia !== null) {
                    return ['success' => false, 'msg' => $lojaAlheia]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
                }

                $motivo = app(LiberacaoDaOrdem::class)->recusaDeExcluir((int) $business_id, (int) $ordem->id);
                if ($motivo !== null) {
                    return ['success' => false, 'msg' => $motivo]; // @phpstan-ignore return.type (mesmo formato das outras respostas desta ação)
                }

                DB::beginTransaction();
                // Model a model (não Builder): o `LogsActivity` registra cada exclusão.
                $vendas = Transaction::where('business_id', $business_id)
                            ->where('type', 'production_sell')
                            ->where('mfg_parent_production_purchase_id', $ordem->id)
                            ->get();
                foreach ($vendas as $venda) {
                    $venda->delete();
                }
                $ordem->delete();
                app(ReservaDoInsumoDaOrdem::class)->soltar((int) $business_id, (int) $id); // US-ESTOQUE-030
                DB::commit();

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.deleted_success'),
                ];
            } catch (ModelNotFoundException $e) {
                $output = ['success' => false, 'msg' => trans('messages.something_went_wrong')];
            } catch (\Exception $e) {
                $this->desfazerTransacaoDaOrdem($nivelTransacao);
                $this->logSafeEmergency('production', $e); // D7.a Wave 17 LGPD

                $output['success'] = false;
                $output['msg'] = trans('messages.something_went_wrong');
            }

            return $output;
        }
    }

    /**
     * MWART Wave J — Index Inertia v2 (coexiste com index() Blade legacy).
     *
     * Rota nova `/manufacturing/v2/production` retorna Inertia render minimal
     * via ProductionService (thin). Preserva rota legacy intacta.
     *
     * @return \Inertia\Response|Response
     */
    public function indexV2(ProductionService $productionService, RecipeBomService $bomService)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        // Snapshot filters/biz pra closures defer (request() não funciona dentro de fn).
        $filters = [
            'location_id' => request()->get('location_id'),
            'start_date' => request()->get('start_date'),
            'end_date' => request()->get('end_date'),
            'is_final' => request()->has('is_final'),
            // UC-OP-22 (lote 2.5 da auditoria): a lista só traz ordem de local que o usuário pode.
            'locais_permitidos' => $this->locaisPermitidos(),
        ];
        $ordemId = (int) request()->get('ordem');

        // Lote 2.6 (decisão B3 de [W], UC-OP-24): sem `view_purchase_price` o custo da lista, dos
        // indicadores e do painel vem nulo.
        $podeVerCusto = \Modules\Manufacturing\Support\OcultaCusto::podeVer();
        $lista = $productionService->paginarProductions($business_id, $filters, (int) request()->get('page', 1));
        // Só os filtros entram no endereço das páginas: `ordem` abriria o painel de outra página.
        $pagina = $lista['pagina']->appends(request()->only(['location_id', 'start_date', 'end_date', 'is_final']));
        $ordensDaLista = $productionService->enrichProductionRows(collect($pagina->items()), $business_id);
        $resumo = $productionService->summary($business_id);
        $kpis = $productionService->summary($business_id, [
            'location_id' => $filters['location_id'],
            'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'],
        ]);

        // ROLLBACK Wave L/W7 PR #963: Inertia::defer quebrava Pages (initial render undefined).
        return Inertia::render('Manufacturing/Index', [
            // US-MANU-004 — as 8 colunas do §4.5. O enriquecimento (produto, nº de
            // ingredientes, quem lançou, qtd, custo unit.) é feito em LOTE no Service.
            'productions' => $podeVerCusto ? $ordensDaLista : \Modules\Manufacturing\Support\OcultaCusto::ordens($ordensDaLista),
            // UC-OP-25: a lista vem em páginas, e o rodapé soma o filtro inteiro.
            'paginacao' => \Illuminate\Support\Arr::except($pagina->toArray(), 'data'),
            'custo_da_lista' => $podeVerCusto ? $lista['total_value'] : null,
            // Todas as ordens da empresa: alimenta o contador da barra de abas e o subtítulo, que
            // as 5 telas do módulo mostram igual (as outras 4 não têm filtro de ordens).
            'summary' => $podeVerCusto ? $resumo : \Modules\Manufacturing\Support\OcultaCusto::resumo($resumo),
            // UC-OP-10 (decisão [W] 2026-10-06): os 4 indicadores seguem local + período, como
            // no protótipo. "Só finalizadas" fica de fora de propósito — ver ProductionService::summary().
            'kpis' => $podeVerCusto ? $kpis : \Modules\Manufacturing\Support\OcultaCusto::resumo($kpis),
            // Opções do filtro de local + estado dos filtros pra re-render (board uplift 50->70).
            // closure D-14: dropdown por business, não muda com filtro — pula no partial reload
            'business_locations' => fn () => BusinessLocation::forDropdown($business_id),
            'filters' => [
                'location_id' => $filters['location_id'] !== null ? (int) $filters['location_id'] : null,
                'start_date' => $filters['start_date'],
                'end_date' => $filters['end_date'],
                'is_final' => (bool) $filters['is_final'],
            ],
            // Contador da aba "Receitas" — mesmo payload que Report/Settings/Insumos já
            // mandam. Esta tela nasceu na Wave J SEM a barra de abas (era a única do módulo
            // na época) e ficou sem os dados dela; virou beco sem saída depois do cutover.
            'recipes_count' => $bomService->countRecipes($business_id),
            // A barra de abas lê as duas (UC-RECIPE-24); esta tela já exige `access_production`.
            'permissions' => [
                'prod' => true,
                'receita' => auth()->user()->can('manufacturing.access_recipe'),
            ],
            // US-ESTOQUE-007 e 010: as ações da ordem em andamento, só na empresa que ligou cada regra.
            'acoes_da_ordem' => [
                'andamento' => app(RegrasDeSuprimentos::class)->ligada((int) $business_id, 'andamento_da_ordem'),
                'reabrir' => app(RegrasDeSuprimentos::class)->ligada((int) $business_id, 'reabrir_ordem_finalizada'),
                'etiqueta' => app(RegrasDeSuprimentos::class)->ligada((int) $business_id, \App\Services\Estoque\ValidadeDoPreparo::REGRA) && auth()->user()->can('print_labels.access'),
            ],
            // Painel lateral da ordem (`?ordem=ID`). Optional: só calcula no partial reload que
            // o pede — a carga da lista não paga o detalhe. Ordem de outra empresa vem null.
            'ordem_detalhe' => Inertia::optional(function () use ($ordemId, $productionService, $business_id, $podeVerCusto) {
                $detalhe = $ordemId > 0 && $this->ordemEmLocalPermitido($business_id, $ordemId)
                    ? $productionService->detalheOrdem($business_id, $ordemId)
                    : null;

                return $podeVerCusto ? $detalhe : \Modules\Manufacturing\Support\OcultaCusto::detalheOrdem($detalhe);
            }),
        ]);
    }

    /**
     * Retrives data for manufacturing report.
     *
     * @return Response
     */
    public function getManufacturingReport(ProductionService $productionService, RecipeBomService $bomService)
    {
        $business_id = request()->session()->get('user.business_id');

        // Gate ANTES dos três ramos (lote 2.1 da auditoria, UC-REPORT-06): o JSON de totais e o
        // `?legacy=1` não passavam por gate nenhum. Decisão B3 de [W] (2026-11-09): o relatório usa
        // `access_production`, sem permissão nova.
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        // ⚠️ `! request()->header('X-Inertia')` é OBRIGATÓRIO aqui (bug em prod 2026-09-04).
        // O cliente do Inertia manda `X-Requested-With: XMLHttpRequest`, então
        // `request()->ajax()` é TRUE numa navegação SPA — sem este guarda o controller
        // devolvia o JSON do DataTables e o Inertia estourava "All Inertia requests must
        // receive a valid Inertia response". Quebrou ao clicar nas abas depois do cutover.
        // Mesmo idioma do middleware AdminSidebarMenu (ver CoworkSidebarController §PEGADINHA).
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $start_date = request()->get('start_date');
            $end_date = request()->get('end_date');
            $location_id = request()->get('location_id');

            $production_totals = $this->mfgUtil->getProductionTotals($business_id, $location_id, $start_date, $end_date);

            $total_sold = $this->mfgUtil->getTotalSold($business_id, $location_id, $start_date, $end_date);

            // Lote 2.6 (UC-REPORT-07): sem `view_purchase_price` o custo do período vem nulo. `total_production` é a soma do custo das ordens.
            $output['total_production'] = OcultaCusto::podeVer() ? $production_totals['total_production'] : null;
            $output['total_production_cost'] = OcultaCusto::podeVer() ? $production_totals['total_production_cost'] : null;
            $output['total_sold'] = $total_sold;

            return $output;
        }

        // CUTOVER 2026-09-04 — ver a nota em SettingsController@index.
        if (request()->boolean('legacy')) {
            $business_locations = BusinessLocation::forDropdown($business_id, true);

            return view('manufacturing::production.report')->with(compact('business_locations'));
        }

        return $this->reportV2($productionService, $bomService);
    }

    /**
     * MWART US-MANU-002 (SPEC.md) — porte Inertia do relatório de produção do período,
     * agrupado por produto. Rota ADITIVA `/manufacturing/v2/report`: `/manufacturing/report`
     * (Blade, acima) segue intocado — mesmo padrão da Onda 1 de Ordens de produção (Wave J
     * `indexV2`), não o cutover-no-mesmo-endereço que a tela de Receitas usou (aquele foi
     * decisão [W] explícita — {@see RUNBOOK-report.md}).
     *
     * Gate: pacote `manufacturing_module` + `manufacturing.access_production` desde o lote 2.1 da
     * auditoria (decisão B3 de [W], 2026-11-09; UC-REPORT-06). Até ali era só o pacote.
     */
    public function reportV2(ProductionService $productionService, RecipeBomService $bomService)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module')) || ! auth()->user()->can('manufacturing.access_production')) {
            abort(403, 'Unauthorized action.');
        }

        // Sem Inertia::defer aqui, de propósito: `indexV2()` acima documenta o rollback do
        // Wave L/W7 (PR #963) — defer quebrava o initial render desta mesma tela (props
        // undefined). `relatorio`/`recipes_count` seguem eager, igual ao resto do módulo v2.
        // UC-REPORT-08 (Pendências da Fabricação P-01, 2026-11-25): sem nenhuma das duas datas na
        // URL, o relatório abre no mês corrente, como o protótipo. Data vazia enviada pela tela
        // (`start_date=`) é escolha de ver tudo e continua sem filtro: o padrão só vale na ausência.
        $semPeriodo = ! request()->has('start_date') && ! request()->has('end_date');
        $filters = [
            'start_date' => $semPeriodo ? now()->startOfMonth()->toDateString() : request()->get('start_date'),
            'end_date'   => $semPeriodo ? now()->endOfMonth()->toDateString() : request()->get('end_date'),
            // R-DoD "Só finalizadas com default LIGADO" — ausência do param = true, não false.
            'is_final'   => ! request()->has('is_final') || request()->boolean('is_final'),
        ];

        $ordens = $productionService->summary($business_id);

        // Lote 2.6 (decisão B3 de [W], UC-REPORT-07): sem `view_purchase_price` o custo vem nulo.
        $relatorio = $productionService->reportByProduct($business_id, $filters);

        return Inertia::render('Manufacturing/Report', [
            'relatorio' => \Modules\Manufacturing\Support\OcultaCusto::podeVer() ? $relatorio : \Modules\Manufacturing\Support\OcultaCusto::relatorio($relatorio),
            'filters'   => [
                'start_date' => $filters['start_date'],
                'end_date'   => $filters['end_date'],
                'is_final'   => $filters['is_final'],
            ],
            'permissions' => [
                'prod' => auth()->user()->can('manufacturing.access_production'),
                // A barra de abas esconde Receitas e Insumos sem esta (UC-RECIPE-24).
                'receita' => auth()->user()->can('manufacturing.access_recipe'),
            ],
            'producao' => [
                'total'     => (int) $ordens['total_count'],
                'rascunhos' => (int) $ordens['pending_count'],
            ],
            'recipes_count' => $bomService->countRecipes($business_id),
        ]);
    }

    /**
     * Tier 0 (ADR 0093, US-MANU-008 H1): o produto e o local da ordem têm de ser da empresa da
     * sessão; senão é 404, antes de qualquer escrita. O FormRequest só confere `exists:variations,id`
     * e o `location_id` é só `required`. Com `finalize=1` a ordem movimenta estoque, então um id
     * alheio mexeria no estoque de outra empresa. OrdemReceitaEmpresaTest + OrdemProdutoLocalEmpresaTest.
     *
     * Roda ANTES do `try`, para o `catch` não transformar o 404 em redirect de erro. Local ausente
     * não é recusado aqui: quem responde por ele é a validação de `required`.
     */
    private function garantirProdutoELocalDaEmpresa(Request $request, $business_id): void
    {
        $produtoDaEmpresa = Variation::query()
                                ->join('products', 'products.id', '=', 'variations.product_id')
                                ->where('products.business_id', $business_id)
                                ->where('variations.id', $request->input('variation_id'))
                                ->exists();
        if (! $produtoDaEmpresa) {
            abort(404);
        }

        if ($request->filled('location_id')
            && ! BusinessLocation::where('business_id', $business_id)->where('id', $request->input('location_id'))->exists()) {
            abort(404);
        }

        // UC-OP-22 (lote 2.5 da auditoria): o local tem de ser um que o usuário pode. O dropdown já escondia
        // os outros; o servidor não conferia.
        if ($request->filled('location_id')) {
            $this->exigirLocalPermitido($request->input('location_id'));
        }
    }

    /**
     * UC-OP-22: regra de local do sistema (`User::permitted_locations()`), a mesma do dropdown de local e do
     * total de produção do módulo (`ManufacturingUtil::getProductionTotals`). Fora dela, 403.
     */
    private function exigirLocalPermitido($locationId): void
    {
        $permitidos = $this->locaisPermitidos();
        if ($permitidos !== 'all' && ! in_array((int) $locationId, array_map('intval', (array) $permitidos), true)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * `User::permitted_locations()`, com uma exceção: o superadmin da plataforma alcança todos os locais,
     * como o papel `Admin#` da empresa já alcança pelo `Gate::before` (e como ele vê custo, lote 2.6).
     * Devolve 'all' ou a lista de ids, como o `permitted_locations()` do núcleo.
     */
    private function locaisPermitidos()
    {
        $user = auth()->user();

        return $user->can('superadmin') ? 'all' : $user->permitted_locations();
    }

    /** O painel lateral (`?ordem=`) não mostra ordem de local que o usuário não pode (UC-OP-22). */
    private function ordemEmLocalPermitido(int $businessId, int $ordemId): bool
    {
        $permitidos = $this->locaisPermitidos();
        if ($permitidos === 'all') {
            return true;
        }
        $local = Transaction::where('business_id', $businessId)->where('id', $ordemId)->value('location_id');

        return $local !== null && in_array((int) $local, array_map('intval', (array) $permitidos), true);
    }
}

<?php

namespace App\Http\Controllers;

use App\Account;
use App\BusinessLocation;
use App\InvoiceLayout;
use App\InvoiceScheme;
use App\SellingPriceGroup;
use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Yajra\DataTables\Facades\DataTables;

class BusinessLocationController extends Controller
{
    /**
     * Flag do caminho React (thread sistema/playbook/04, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista:
     * default OFF, a Blade segue servindo. Ligar é toggle no GrowthBook (flag:set --biz=1), não deploy.
     *
     * @see memory/requisitos/Configuracoes/RUNBOOK-locais.md
     */

    protected $moduleUtil;

    protected $commonUtil;

    /**
     * Constructor
     *
     * @param  ModuleUtil  $moduleUtil
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil, Util $commonUtil)
    {
        $this->moduleUtil = $moduleUtil;
        $this->commonUtil = $commonUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\View\View|\Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        return Inertia::render('Configuracoes/Locais/Index', [
            'locais' => Inertia::defer(fn () => $this->locaisDoNegocio((int) $business_id)),
            'opcoes' => Inertia::defer(fn () => $this->opcoesDoFormulario((int) $business_id), 'formulario'),
        ]);
    }

    /**
     * Locais do negócio da sessão no shape da tela React — mesmo recorte da DataTable, inclusive o
     * `permitted_locations()` (sem `access_all_locations`, só os locais com permissão direta).
     */
    private function locaisDoNegocio(int $business_id): array
    {
        $query = BusinessLocation::where('business_locations.business_id', $business_id)
            ->leftJoin('invoice_schemes as ic', 'business_locations.invoice_scheme_id', '=', 'ic.id')
            ->leftJoin('invoice_layouts as il', 'business_locations.invoice_layout_id', '=', 'il.id')
            ->leftJoin('invoice_layouts as sil', 'business_locations.sale_invoice_layout_id', '=', 'sil.id')
            ->leftJoin('selling_price_groups as spg', 'business_locations.selling_price_group_id', '=', 'spg.id')
            ->select(array_merge(
                array_map(fn ($c) => 'business_locations.'.$c, array_merge(['id', 'is_active'], self::CAMPOS_FORMULARIO, ['default_payment_accounts', 'featured_products'])),
                ['spg.name as tabela', 'ic.name as esquema', 'il.name as layout_pdv', 'sil.name as layout_venda']
            ))
            ->orderByDesc('business_locations.is_active')->orderBy('business_locations.name');

        $permitidos = auth()->user()->permitted_locations();
        if ($permitidos != 'all') {
            $query->whereIn('business_locations.id', $permitidos);
        }

        return $query->toBase()->get()->map(fn (object $l) => [
            'id' => $l->id, 'nome' => $l->name, 'referencia' => (string) $l->location_id,
            'cidade' => trim(implode(' / ', array_filter([$l->city, $l->state]))), 'cnpj' => (string) $l->cnpj,
            'ativo' => (bool) $l->is_active, 'tabela' => $l->tabela, 'esquema' => $l->esquema,
            'layout_pdv' => $l->layout_pdv, 'layout_venda' => $l->layout_venda,
            // O drawer devolve TUDO no update(): formas de pagamento e produtos em destaque ausentes do corpo
            // viram null no banco (`! empty(...) ? json_encode : null`). Por isso vão crus, para voltar intactos.
            'dados' => array_merge(
                collect(self::CAMPOS_FORMULARIO)->mapWithKeys(fn ($c) => [$c => $l->{$c} === null ? '' : (string) $l->{$c}])->all(),
                [
                    'default_payment_accounts' => (object) (json_decode((string) $l->default_payment_accounts, true) ?: []),
                    'featured_products' => array_values(array_map('strval', json_decode((string) $l->featured_products, true) ?: [])),
                ]
            ),
        ])->all();
    }

    /** Campos de texto/seleção do formulário da Blade (`business_location/{create,edit}`), na ordem dela. */
    private const CAMPOS_FORMULARIO = ['name', 'cnpj', 'inscricao_estadual', 'inscricao_municipal', 'razao_social', 'nome_fantasia',
        'location_id', 'landmark', 'city', 'zip_code', 'state', 'country', 'mobile', 'alternate_number', 'email', 'website',
        'invoice_scheme_id', 'sale_invoice_scheme_id', 'invoice_layout_id', 'sale_invoice_layout_id', 'selling_price_group_id',
        'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4'];

    /** Opções dos selects do drawer — as mesmas que o create()/edit() da Blade montam, do negócio da sessão. */
    private function opcoesDoFormulario(int $business_id): array
    {
        $rotulos = json_decode((string) session('business.custom_labels'), true)['location'] ?? [];

        return [
            'esquemas' => InvoiceScheme::where('business_id', $business_id)->pluck('name', 'id'),
            'layouts' => InvoiceLayout::where('business_id', $business_id)->pluck('name', 'id'),
            'tabelas' => SellingPriceGroup::forDropdown($business_id),
            'formas' => $this->commonUtil->payment_types(null, false, $business_id),
            'contas' => $this->commonUtil->isModuleEnabled('account') ? Account::forDropdown($business_id, true, false) : [],
            'rotulos' => collect([1, 2, 3, 4])->mapWithKeys(fn ($i) => ["custom_field{$i}" => $rotulos["custom_field_{$i}"] ?? __("lang_v1.location_custom_field{$i}")]),
        ];
    }


    /**
     * Store a newly created resource in storage.
     *
     * Devolve um array AJAX (`['success' => bool, 'msg' => string]`) no caminho
     * normal/validação e um Response (quota/expirado) nos guards de assinatura.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|array
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not, then check for location quota
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse();
            } elseif (! $this->moduleUtil->isQuotaAvailable('locations', $business_id)) {
                return $this->moduleUtil->quotaExpiredResponse('locations', $business_id);
            }

            $input = $request->only(['name', 'landmark', 'city', 'state', 'country', 'zip_code', 'invoice_scheme_id',
                'invoice_layout_id', 'mobile', 'alternate_number', 'email', 'website', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'location_id', 'selling_price_group_id', 'default_payment_accounts', 'featured_products', 'sale_invoice_layout_id', 'sale_invoice_scheme_id',
                'cnpj', 'razao_social', 'nome_fantasia', 'inscricao_estadual', 'inscricao_municipal']);

            $input['business_id'] = $business_id;

            //Esquema/layout de fatura sao NOT NULL + FK; se o select vier vazio o
            //INSERT estoura constraint e cai no catch generico. Validar antes.
            $fiscalError = $this->validateInvoiceRefs($input, (int) $business_id);
            if ($fiscalError !== null) {
                return ['success' => false, 'msg' => $fiscalError];
            }

            $input['default_payment_accounts'] = ! empty($input['default_payment_accounts']) ? json_encode($input['default_payment_accounts']) : null;

            //Update reference count
            $ref_count = $this->moduleUtil->setAndGetReferenceCount('business_location');

            if (empty($input['location_id'])) {
                $input['location_id'] = $this->moduleUtil->generateReferenceNumber('business_location', $ref_count);
            }

            $location = BusinessLocation::create($input);

            //Create a new permission related to the created location
            Permission::create(['name' => 'location.'.$location->id]);

            $output = ['success' => true,
                'msg' => __('business.business_location_added_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Valida os campos de esquema/layout de fatura do formulario de filial.
     *
     * `invoice_scheme_id` e `invoice_layout_id` sao NOT NULL com FK em
     * `business_locations`. Quando o select vai vazio o valor vira 0 e o
     * INSERT/UPDATE estoura `foreign key constraint fails`, que o catch
     * generico transforma em "Algo deu errado" — sem dizer o que faltou.
     * Validar aqui devolve uma mensagem clara pro usuario.
     *
     * @param  array  $input         dados ja filtrados via $request->only()
     * @param  int    $business_id   tenant atual (escopo das FKs)
     * @return string|null           mensagem de erro, ou null se ok
     */
    private function validateInvoiceRefs(array $input, int $business_id): ?string
    {
        // O campo tem 10 caracteres: 88700-000 ou 88700000. Antes o banco cortava o que passasse (UC-VLOJ-737).
        if (mb_strlen(trim((string) ($input['zip_code'] ?? ''))) > 10) {
            return 'O CEP tem 8 números. Escreva como 88700-000 ou 88700000.';
        }

        //Obrigatorios (NOT NULL + FK)
        $required = [
            'invoice_scheme_id' => InvoiceScheme::class,
            'invoice_layout_id' => InvoiceLayout::class,
        ];
        foreach ($required as $field => $model) {
            $value = $input[$field] ?? null;
            if (empty($value)
                || ! $model::where('business_id', $business_id)->where('id', $value)->exists()) {
                return __('business.select_invoice_scheme_and_layout');
            }
        }

        //Opcionais (nullable) — so valida se enviados
        $optional = [
            'sale_invoice_scheme_id' => InvoiceScheme::class,
            'sale_invoice_layout_id' => InvoiceLayout::class,
        ];
        foreach ($optional as $field => $model) {
            $value = $input[$field] ?? null;
            if (! empty($value)
                && ! $model::where('business_id', $business_id)->where('id', $value)->exists()) {
                return __('business.select_invoice_scheme_and_layout');
            }
        }

        return null;
    }



    /**
     * Update the specified resource in storage.
     *
     * Devolve um array AJAX (`['success' => bool, 'msg' => string]`) no caminho
     * normal/validação e um Response (quota/expirado) nos guards de assinatura.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\StoreFront  $storeFront
     * @return \Illuminate\Http\Response|array
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        // Tier 0: fora do try, para o id de outro negócio responder 404. Antes o update() filtrado
        // não alterava nada e mesmo assim respondia success: true.
        $business_id = $request->session()->get('user.business_id');
        $location = BusinessLocation::where('business_id', $business_id)->findOrFail($id);

        try {
            $input = $request->only(['name', 'landmark', 'city', 'state', 'country',
                'zip_code', 'invoice_scheme_id',
                'invoice_layout_id', 'mobile', 'alternate_number', 'email', 'website', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'location_id', 'selling_price_group_id', 'default_payment_accounts', 'featured_products', 'sale_invoice_layout_id', 'sale_invoice_scheme_id',
                'cnpj', 'razao_social', 'nome_fantasia', 'inscricao_estadual', 'inscricao_municipal' ]);

            //Mesma validacao do store(): invoice_scheme_id/invoice_layout_id sao
            //NOT NULL + FK; bloquear update com select vazio antes de estourar FK.
            $fiscalError = $this->validateInvoiceRefs($input, (int) $business_id);
            if ($fiscalError !== null) {
                return ['success' => false, 'msg' => $fiscalError];
            }

            $input['default_payment_accounts'] = ! empty($input['default_payment_accounts']) ? json_encode($input['default_payment_accounts']) : null;

            $input['featured_products'] = ! empty($input['featured_products']) ? json_encode($input['featured_products']) : null;

            BusinessLocation::where('business_id', $business_id)
                            ->where('id', $location->id)
                            ->update($input);

            $output = ['success' => true,
                'msg' => __('business.business_location_updated_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\StoreFront  $storeFront
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    /**
     * Checks if the given location id already exist for the current business.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function checkLocationId(Request $request)
    {
        $location_id = $request->input('location_id');

        $valid = 'true';
        if (! empty($location_id)) {
            $business_id = $request->session()->get('user.business_id');
            $hidden_id = $request->input('hidden_id');

            $query = BusinessLocation::where('business_id', $business_id)
                            ->where('location_id', $location_id);
            if (! empty($hidden_id)) {
                $query->where('id', '!=', $hidden_id);
            }
            $count = $query->count();
            if ($count > 0) {
                $valid = 'false';
            }
        }
        echo $valid;
        exit;
    }

    /**
     * Function to activate or deactivate a location.
     *
     * @param  int  $location_id
     * @return json
     */
    public function activateDeactivateLocation($location_id)
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $business_location = BusinessLocation::where('business_id', $business_id)
                            ->findOrFail($location_id);

            $business_location->is_active = ! $business_location->is_active;
            $business_location->save();

            $msg = $business_location->is_active ? __('lang_v1.business_location_activated_successfully') : __('lang_v1.business_location_deactivated_successfully');

            $output = ['success' => true,
                'msg' => $msg,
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

<?php

namespace Modules\Repair\Http\Controllers;

use Modules\Repair\Concerns\TelaReactPorEmpresa;
use App\Brands;
use App\Category;
use App\Transaction;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Modules\Repair\Concerns\LogsWithPiiRedactor;
use Modules\Repair\Entities\DeviceModel;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Utils\RepairUtil;
use Yajra\DataTables\Facades\DataTables;

class DeviceModelController extends Controller
{
    use TelaReactPorEmpresa;
    use LogsWithPiiRedactor; // D7.a Wave 17 — wrap Log::emergency com PiiRedactor
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    protected $repairUtil;

    /**
     * Constructor
     */
    /**
     * Permissões dos modelos de aparelho (auditoria 2026-12-22, M4). O catálogo do Repair
     * (DataController::user_permissions) não tem permissão própria de modelo, então:
     * LER = quem usa OS ou venda de reparo (o formulário da OS e o PDV de reparo leem a lista);
     * GRAVAR = quem cria/edita OS ou venda de reparo; APAGAR = quem apaga OS ou venda de reparo.
     * Antes bastava o repair_module na assinatura, sem permissão nenhuma.
     */
    private const LER = ['repair.view', 'repair.view_own', 'repair.create', 'repair.update', 'job_sheet.view_assigned', 'job_sheet.view_all', 'job_sheet.create', 'job_sheet.edit'];

    private const GRAVAR = ['repair.create', 'repair.update', 'job_sheet.create', 'job_sheet.edit'];

    private const APAGAR = ['repair.delete', 'job_sheet.delete'];

    public function __construct(ModuleUtil $moduleUtil, RepairUtil $repairUtil)
    {
        $this->moduleUtil = $moduleUtil;
        $this->repairUtil = $repairUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::LER)))) {
            abort(403, 'Unauthorized action.');
        }

        // `! $request->inertia()`: o cliente Inertia v3 manda `X-Requested-With` em TODA
        // visita (@inertiajs/core getHeaders), e é o header que `ajax()` lê. Sem esta
        // perna, o partial reload das props adiadas caía no JSON do DataTables e a lista
        // ficava no skeleton para sempre (medido no staging em 2026-09-23). O DataTables
        // do Blade legado não manda `X-Inertia`, então segue neste ramo.
        if ($request->ajax() && ! $request->inertia()) {
            $models = DeviceModel::with('Device', 'Brand')
                        ->where('business_id', $business_id)
                        ->select('*');

            if (! empty($request->get('brand_id'))) {
                $models->where('brand_id', $request->get('brand_id'));
            }

            if (! empty($request->get('device_id'))) {
                $models->where('device_id', $request->get('device_id'));
            }

            return Datatables::of($models)
                    ->addColumn('action', function ($row) {
                        $html = '<div class="btn-group">
                                    <button class="btn btn-info dropdown-toggle btn-xs" type="button"  data-toggle="dropdown" aria-expanded="false">
                                        '.__('messages.action').'
                                        <span class="caret"></span>
                                        <span class="sr-only">
                                        '.__('messages.action').'
                                        </span>
                                    </button>
                                    ';

                        $html .= '<ul class="dropdown-menu dropdown-menu-left" role="menu">
                                <li>
                                    <a data-href="'.action([\Modules\Repair\Http\Controllers\DeviceModelController::class, 'edit'], [$row->id]).'" class="cursor-pointer edit_device_model">
                                        <i class="fa fa-edit"></i>
                                        '.__('messages.edit').'
                                    </a>
                                </li>
                                <li>
                                    <a data-href="'.action([\Modules\Repair\Http\Controllers\DeviceModelController::class, 'destroy'], [$row->id]).'"  id="delete_a_model" class="cursor-pointer">
                                        <i class="fas fa-trash"></i>
                                        '.__('messages.delete').'
                                    </a>
                                </li>
                                </ul>';

                        $html .= '
                                </div>';

                        return $html;
                    })
                ->editColumn('repair_checklist', function ($row) {
                    $checklist = '';
                    if (! empty($row->repair_checklist)) {
                        $checklist = explode('|', $row->repair_checklist);
                    }

                    return $checklist;
                })
                ->editColumn('device_id', function ($row) {
                    return $row->Device?->name;
                })
                ->editColumn('brand_id', function ($row) {
                    return $row->Brand?->name;
                })
                ->removeColumn('id')
                ->rawColumns(['action', 'repair_checklist', 'device_id', 'brand_id'])
                ->make(true);
        }

        // MWART-0002 (Sprint 2.5) — branch Inertia/React quando flag ativa.
        // Blade T1 Migration C (2026-05-17) — expandida com filtros brand_id/device_id + KPIs.
        if ($this->mwartEnabled('repair_device_models_index', (int) $business_id)) {
            return Inertia::render('Repair/DeviceModels/Index', [
                'filters' => [
                    'brand_id'  => $request->filled('brand_id')  ? (int) $request->get('brand_id')  : null,
                    'device_id' => $request->filled('device_id') ? (int) $request->get('device_id') : null,
                ],
                'models' => Inertia::defer(fn () => $this->buildDeviceModelsInertiaPayload($request, (int) $business_id)),
                'kpis'   => Inertia::defer(fn () => $this->buildDeviceModelsInertiaKpis((int) $business_id)),
                // closure D-14: por business, não muda com filtro — pula no partial reload
                'devices' => fn () => \App\Category::forDropdown($business_id, 'device'),
                'brands'  => fn () => \App\Brands::forDropdown($business_id, false),
            ]);
        }
    }

    /**
     * Blade T1 Migration C — payload listagem DeviceModel (defer).
     * Multi-tenant: business_id scoped (ADR 0093 Tier 0 IRREVOGÁVEL).
     */
    private function buildDeviceModelsInertiaPayload(Request $request, int $business_id): array
    {
        $query = DeviceModel::with('Device', 'Brand')
            ->where('business_id', $business_id);

        if ($request->filled('brand_id')) {
            $query->where('brand_id', (int) $request->get('brand_id'));
        }
        if ($request->filled('device_id')) {
            $query->where('device_id', (int) $request->get('device_id'));
        }

        $modelos = $query->orderBy('id', 'desc')
            ->get(['id', 'name', 'device_id', 'brand_id', 'repair_checklist']);

        // Quantas folhas cada modelo já gerou. O protótipo (repair-page.jsx, região
        // `Modelos`) tem a coluna "Folhas": é o que separa o catálogo que a oficina usa
        // do que alguém cadastrou e nunca voltou a tocar. Agregada única, não N+1.
        $usoPorModelo = JobSheet::where('business_id', $business_id)
            ->whereIn('device_model_id', $modelos->pluck('id'))
            ->selectRaw('device_model_id, COUNT(*) as total')
            ->groupBy('device_model_id')
            ->pluck('total', 'device_model_id');

        return $modelos
            ->map(fn ($m) => [
                'id'            => $m->id,
                'name'          => $m->name,
                'device_id'     => $m->device_id,
                'brand_id'      => $m->brand_id,
                'device_name'   => $m->Device?->name,
                'brand_name'    => $m->Brand?->name,
                'has_checklist' => ! empty($m->repair_checklist),
                // No legado o checklist é uma string separada por "|". A tela mostra os
                // itens; quem edita continua vendo a string crua no formulário.
                'checklist_items' => array_values(array_filter(
                    array_map('trim', explode('|', (string) $m->repair_checklist)),
                    fn ($item) => $item !== '',
                )),
                'job_sheets_count' => (int) ($usoPorModelo[$m->id] ?? 0),
            ])
            ->toArray();
    }

    /**
     * Blade T1 Migration C — KPIs catálogo (defer).
     */
    private function buildDeviceModelsInertiaKpis(int $business_id): array
    {
        $total = DeviceModel::where('business_id', $business_id)->count();
        $brands = DeviceModel::where('business_id', $business_id)
            ->whereNotNull('brand_id')
            ->distinct('brand_id')
            ->count('brand_id');
        $categories = DeviceModel::where('business_id', $business_id)
            ->whereNotNull('device_id')
            ->distinct('device_id')
            ->count('device_id');

        return [
            'total'      => $total,
            'brands'     => $brands,
            'categories' => $categories,
        ];
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::GRAVAR)))) {
            abort(403, 'Unauthorized action.');
        }

        $brands = Brands::forDropdown($business_id, false, true);
        $devices = Category::forDropdown($business_id, 'device');

        // Blade T1 Migration C — branch Inertia opt-in.
        if ($this->mwartEnabled('repair_device_models_create', (int) $business_id)) {
            return Inertia::render('Repair/DeviceModels/Create', [
                'brands'  => $brands,
                'devices' => $devices,
            ]);
        }

        return view('repair::device_model.create')
            ->with(compact('devices', 'brands'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::GRAVAR)))) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->only('name', 'brand_id', 'device_id', 'repair_checklist');
            $input['business_id'] = $business_id;
            $input['created_by'] = $request->user()->id;

            $device_model = DeviceModel::create($input);

            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
                'data' => $device_model,
            ];
        } catch (Exception $e) {
            $this->logSafeEmergency('device_model', $e); // D7.a Wave 17 LGPD

            $output = [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        return view('repair::show');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::GRAVAR)))) {
            abort(403, 'Unauthorized action.');
        }

        $model = DeviceModel::where('business_id', $business_id)
                    ->findOrFail($id);

        $brands = Brands::forDropdown($business_id, false, true);
        $devices = Category::forDropdown($business_id, 'device');

        // Blade T1 Migration C — branch Inertia opt-in.
        if ($this->mwartEnabled('repair_device_models_edit', (int) $business_id)) {
            return Inertia::render('Repair/DeviceModels/Edit', [
                'model' => [
                    'id'               => $model->id,
                    'name'             => $model->name,
                    'brand_id'         => $model->brand_id,
                    'device_id'        => $model->device_id,
                    'repair_checklist' => $model->repair_checklist ?? '',
                ],
                'brands'  => $brands,
                'devices' => $devices,
            ]);
        }

        return view('repair::device_model.edit')
            ->with(compact('devices', 'brands', 'model'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @param  int  $id
     * @return Response
     */
    public function update(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::GRAVAR)))) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->only('name', 'brand_id', 'device_id', 'repair_checklist');

            $model = DeviceModel::where('business_id', $business_id)
                            ->findOrFail($id);

            $model->update($input);

            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (Exception $e) {
            DB::rollBack();

            $this->logSafeEmergency('device_model', $e); // D7.a Wave 17 LGPD

            $output = [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::APAGAR)))) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $model = DeviceModel::where('business_id', $business_id)
                            ->findOrFail($id);

                $model->delete();

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (Exception $e) {
                $this->logSafeEmergency('device_model', $e); // D7.a Wave 17 LGPD

                $output = [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * get models for particular device
     *
     * @param $request
     * @return Response
     */
    public function getDeviceModels(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::LER)))) {
            abort(403, 'Unauthorized action.');
        }
        $device_id = $request->get('device_id');
        $brand_id = $request->get('brand_id');

        $query = DeviceModel::where('business_id', $business_id)
                    ->where('device_id', $device_id);

        if (! empty($brand_id)) {
            $query->where('brand_id', $brand_id);
        }

        $models = $query->pluck('name', 'id');

        //dynamically generate dropdown
        $model_html = view('repair::device_model.partials.device_model_drodown')
                        ->with(compact('models'))
                        ->render();

        return $model_html;
    }

    /**
     * get repair checklist for particular models
     *
     * @param $request
     * @return Response
     */
    public function getRepairChecklists(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $this->podeModelos(self::LER)))) {
            abort(403, 'Unauthorized action.');
        }
        $model_id = $request->get('model_id');
        $transaction_id = $request->get('transaction_id');
        $job_sheet_id = $request->get('job_sheet_id');

        $device_model = DeviceModel::where('business_id', $business_id)
                            ->find($model_id);

        $selected_checklist = [];
        //used while editing and creating invoivce
        if (! empty($transaction_id)) {
            $transaction = Transaction::where('business_id', $business_id)
                            ->where('type', 'sell')
                            ->find($transaction_id);

            $selected_checklist = ! empty($transaction->repair_checklist) ? json_decode($transaction->repair_checklist, true) : [];
        }

        //used while adding/editing/creating job sheet and its invoivce
        if (! empty($job_sheet_id)) {
            $job_sheet = JobSheet::where('business_id', $business_id)
                            ->find($job_sheet_id);

            $selected_checklist = ! empty($job_sheet->checklist) ? $job_sheet->checklist : [];
        }

        $checklists = [];
        if (! empty($device_model) && ! empty($device_model->repair_checklist)) {
            $checklists = explode('|', $device_model->repair_checklist);
        }

        //merge default checklist
        $repair_settings = $this->repairUtil->getRepairSettings($business_id);
        if (! empty($repair_settings['default_repair_checklist'])) {
            $checklists = array_merge(explode('|', $repair_settings['default_repair_checklist']), $checklists);
        }

        //dynamically generate dropdown
        $checklists_html = view('repair::repair.partials.checklists')
                            ->with(compact('checklists', 'selected_checklist'))
                            ->render();

        return $checklists_html;
    }

    /** @param array<int, string> $permissoes */
    private function podeModelos(array $permissoes): bool
    {
        $user = auth()->user();

        return collect($permissoes)->contains(fn ($p) => $user->can($p));
    }
}

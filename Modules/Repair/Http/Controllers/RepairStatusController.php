<?php

namespace Modules\Repair\Http\Controllers;

use Modules\Repair\Concerns\TelaReactPorEmpresa;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\Repair\Concerns\LogsWithPiiRedactor;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Entities\RepairStatus;
use Modules\Repair\Utils\RepairUtil;
use Yajra\DataTables\Facades\DataTables;

class RepairStatusController extends Controller
{
    use TelaReactPorEmpresa;
    use LogsWithPiiRedactor; // D7.a Wave 17 — wrap Log::emergency com PiiRedactor
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    protected RepairUtil $repairUtil;

    /** Cor sugerida para um status novo. Sai daqui, e não da tela: é dado do status, não estilo. */
    private const COR_PADRAO = '#2563eb';

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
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
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair_status.access')))) {
            abort(403, 'Unauthorized action.');
        }

        // `! X-Inertia`: o Inertia manda `X-Requested-With` em toda visita, e é o que `ajax()` lê.
        // Sem esta perna a aba do topo recebia o JSON do DataTables (medido em produção 2026-11-27).
        if (request()->ajax() && ! request()->header('X-Inertia')) {
            $statuses = RepairStatus::where('business_id', $business_id)
                        ->select(['name', 'color', 'id', 'sort_order', 'is_completed_status']);

            return Datatables::of($statuses)
                ->editColumn('name', '
                    {{$name}}
                    @if($is_completed_status)
                        &nbsp;
                        <span data-toggle="tooltip" title="@lang(\'repair::lang.marked_as_completed\')">
                            <i class="fa fas fa-check-circle"></i>
                        </span>
                    @endif
                ')
                ->editColumn('color', '{{$color}} <b><span style="color: {{$color}};" >&bull;</span></b>')
                ->addColumn(
                    'action',
                    '<button data-href="{{action(\'\Modules\Repair\Http\Controllers\RepairStatusController@edit\', [$id])}}" class="btn btn-xs btn-primary btn-modal" data-container=".view_modal"><i class="glyphicon glyphicon-edit"></i> @lang("messages.edit")</button>'
                )
                ->removeColumn(['id', 'is_completed_status'])
                ->rawColumns([0, 1, 3])
                ->make(false);
        }

        // MWART-0002 (Sprint 2.5) — branch Inertia/React quando flag ativa.
        // Caminho Blade legacy continua intacto (Settings page inclui status/index.blade.php).
        if ($this->mwartEnabled('repair_status_index', (int) $business_id)) {
            // Quantas folhas usam cada status. O protótipo (repair-page.jsx, região `Status`)
            // mostra "N folha(s)" na linha: é o que diz se dá pra excluir o status sem deixar
            // folha órfã — status_id é FK em job_sheets, não tem ON DELETE SET NULL.
            $usoPorStatus = JobSheet::where('business_id', $business_id)
                ->selectRaw('status_id, COUNT(*) as total')
                ->groupBy('status_id')
                ->pluck('total', 'status_id');

            // Array puro, nao o Model mutado: atribuir propriedade dinamica num Eloquent
            // (`$s->job_sheets_count = ...`) faz o Eloquent tratar o nome como atributo
            // PERSISTIVEL, e um save() futuro levaria a coluna inexistente pro SET
            // (proibicoes.md §FSM). O PHPStan pega isso como propriedade indefinida, e
            // esta certo. O payload da tela e um contrato, entao vale ser explicito.
            $statuses = RepairStatus::where('business_id', $business_id)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'color', 'sort_order', 'is_completed_status', 'sms_template', 'whatsapp_template_aviso'])
                ->map(fn ($s) => [
                    'id' => (int) $s->id,
                    'name' => $s->name,
                    'color' => $s->color,
                    'sort_order' => (int) $s->sort_order,
                    'is_completed_status' => (int) $s->is_completed_status,
                    'sms_template' => $s->sms_template,
                    'whatsapp_template_aviso' => $s->whatsapp_template_aviso,
                    'job_sheets_count' => (int) ($usoPorStatus[$s->id] ?? 0),
                ])
                ->values();

            return Inertia::render('Repair/Status/Index', [
                'statuses' => $statuses,
            ]);
        }

        // Default: caminho null — view é renderizada por settings (includeIf).
    }

    /**
     * Mensagem de WhatsApp que o status manda ao cliente quando a OS entra nele (UC-FLX-24).
     * Só os dois templates que o número de WhatsApp tem; qualquer outro valor vira "não avisa".
     */
    private function avisoTemplate(Request $request): ?string
    {
        $valor = (string) $request->input('whatsapp_template_aviso', '');

        return in_array($valor, ['ready', 'waiting_parts'], true) ? $valor : null;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\View\View|\Inertia\Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair_status.access')))) {
            abort(403, 'Unauthorized action.');
        }

        $status_template_tags = $this->repairUtil->getRepairStatusTemplateTags();

        // O botão "Adicionar status" da tela React faz visita Inertia; antes ela recebia o
        // fragmento de modal Blade abaixo e abria a janela de erro (auditoria 2026-12-22).
        // O modal Blade da tela de configurações legada não manda `X-Inertia` e segue igual.
        if (request()->header('X-Inertia')) {
            return Inertia::render('Repair/Status/Form', $this->propsDoFormulario(null, $status_template_tags));
        }

        return view('repair::status.create')
            ->with(compact('status_template_tags'));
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

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair_status.access')))) {
            abort(403, 'Unauthorized action.');
        }

        $inertia = (bool) $request->header('X-Inertia');
        if ($inertia) {
            $request->validate($this->regrasDoFormulario());
        }

        try {
            $input = $request->only(['name', 'color', 'sort_order',
                'sms_template', 'email_subject', 'email_body', ]);
            $input['is_completed_status'] = ! empty($request->get('is_completed_status')) ? 1 : 0;
            $input['whatsapp_template_aviso'] = $this->avisoTemplate($request);
            $input['business_id'] = $business_id;

            $status = RepairStatus::create($input);

            $output = ['success' => true,
                'msg' => __('lang_v1.added_success'),
            ];
        } catch (\Exception $e) {
            $this->logSafeEmergency('repair_status', $e); // D7.a Wave 17 LGPD

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $inertia ? $this->respostaInertia($output) : $output;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\View\View|\Inertia\Response|void
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair_status.access')))) {
            abort(403, 'Unauthorized action.');
        }

        // `X-Inertia` primeiro: o Inertia também manda `X-Requested-With`, e o `ajax()` abaixo
        // devolvia o fragmento de modal Blade para o botão "Editar" da tela React.
        if (request()->header('X-Inertia')) {
            $status = RepairStatus::where('business_id', $business_id)->findOrFail($id);

            return Inertia::render('Repair/Status/Form', $this->propsDoFormulario(
                $status,
                $this->repairUtil->getRepairStatusTemplateTags()
            ));
        }

        if (request()->ajax()) {
            $status = RepairStatus::where('business_id', $business_id)->find($id);
            $status_template_tags = $this->repairUtil->getRepairStatusTemplateTags();

            return view('repair::status.edit')
                ->with(compact('status', 'status_template_tags'));
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function update(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && auth()->user()->can('repair_status.access')))) {
            abort(403, 'Unauthorized action.');
        }

        $inertia = (bool) $request->header('X-Inertia');
        if ($inertia) {
            $request->validate($this->regrasDoFormulario());
        }

        if ($inertia || request()->ajax()) {
            try {
                $input = $request->only(['name', 'color', 'sort_order',
                    'sms_template', 'email_subject', 'email_body', ]);
                $input['is_completed_status'] = ! empty($request->get('is_completed_status')) ? 1 : 0;
                $input['whatsapp_template_aviso'] = $this->avisoTemplate($request);
                $status = RepairStatus::where('business_id', $business_id)->findOrFail($id);
                $status->update($input);

                $output = ['success' => true,
                    'msg' => __('lang_v1.updated_success'),
                ];
            } catch (\Exception $e) {
                $this->logSafeEmergency('repair_status', $e); // D7.a Wave 17 LGPD

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $inertia ? $this->respostaInertia($output) : $output;
        }
    }

    /** Regras do formulário React. O modal Blade legado valida no navegador e não passa aqui. */
    private function regrasDoFormulario(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'color' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'sms_template' => ['nullable', 'string'],
            'email_subject' => ['nullable', 'string'],
            'email_body' => ['nullable', 'string'],
        ];
    }

    /** Volta para a lista com o aviso; em erro fica no formulário com o que foi digitado. */
    private function respostaInertia(array $output)
    {
        $status = ['success' => $output['success'] ? 1 : 0, 'msg' => $output['msg']];

        return $output['success']
            ? redirect('/repair/status')->with('status', $status)
            : back()->withInput()->with('status', $status);
    }

    /** Props da página `Repair/Status/Form` (novo quando `$status` é null). */
    private function propsDoFormulario(?RepairStatus $status, array $tags): array
    {
        return [
            'status' => $status === null ? null : [
                'id' => (int) $status->id,
                'name' => (string) $status->name,
                'color' => $status->color,
                'sort_order' => $status->sort_order === null ? null : (int) $status->sort_order,
                'is_completed_status' => (int) $status->is_completed_status,
                'whatsapp_template_aviso' => $status->whatsapp_template_aviso,
                'sms_template' => $status->sms_template,
                'email_subject' => $status->email_subject,
                'email_body' => $status->email_body,
            ],
            // Folhas neste status agora: mudar nome ou cor muda o que elas mostram.
            // `defer`: é um count (RUNBOOK-inertia-defer-pattern); o formulário abre sem esperar.
            'job_sheets_count' => Inertia::defer(fn () => $status === null ? 0 : (int) JobSheet::where('business_id', $status->business_id)
                ->where('status_id', $status->id)
                ->count()),
            'tags' => array_values($tags['tags'] ?? []),
            'cor_padrao' => self::COR_PADRAO,
        ];
    }
}

<?php

namespace Modules\Crm\Http\Controllers;

use App\Category;
use App\Contact;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Modules\Crm\Entities\CrmContact;
use Modules\Crm\Http\Requests\StoreLeadRequest;
use Modules\Crm\Http\Requests\UpdateLeadRequest;
use Modules\Crm\Services\LeadAssignmentService;
use Modules\Crm\Utils\CrmUtil;
use App\Support\Privacy\PiiRedactor;
use Yajra\DataTables\Facades\DataTables;

class LeadController extends Controller
{
    protected $commonUtil;

    protected $moduleUtil;

    protected $crmUtil;

    protected LeadAssignmentService $leadAssignment;

    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @return void
     */
    public function __construct(Util $commonUtil, ModuleUtil $moduleUtil, CrmUtil $crmUtil, ?LeadAssignmentService $leadAssignment = null)
    {
        $this->commonUtil = $commonUtil;
        $this->moduleUtil = $moduleUtil;
        $this->crmUtil = $crmUtil;
        // Wave Massive D4.a — thin service injetado opcional pra preservar back-compat
        // se outro caller instanciar manualmente sem container. Default = via app().
        $this->leadAssignment = $leadAssignment ?? app(LeadAssignmentService::class);
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');
        $can_access_all_leads = auth()->user()->can('crm.access_all_leads');
        $can_access_own_leads = auth()->user()->can('crm.access_own_leads');

        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! ($can_access_all_leads || $can_access_own_leads)) {
            abort(403, 'Unauthorized action.');
        }

        $life_stages = Category::forDropdown($business_id, 'life_stage');

        if (is_null(request()->get('lead_view'))) {
            $lead_view = 'list_view';
        } else {
            $lead_view = request()->get('lead_view');
        }

        // Thread Crm/02: a lista abre em Inertia. O Inertia manda `X-Requested-With` junto do
        // `X-Inertia`, então `ajax()` sozinho mandaria a visita pro DataTables (§5 2026-09-08).
        // `?classico=1` e o kanban (`lead_view=kanban`) mantêm a tela Blade, que ainda hospeda
        // o formulário, a conversão e o "local" do contato.
        $inertia = ! request()->boolean('classico') && $lead_view != 'kanban'
            && (! request()->ajax() || request()->header('X-Inertia'));

        if (request()->ajax() || $inertia) {
            $leads = $this->crmUtil->getLeadsListQuery($business_id);

            if (! $can_access_all_leads && $can_access_own_leads) {
                $leads->OnlyOwnLeads();
            }

            if (! empty(request()->get('source'))) {
                $leads->where('crm_source', request()->get('source'));
            }

            if (! empty(request()->get('life_stage'))) {
                $leads->where('crm_life_stage', request()->get('life_stage'));
            }

            if (! empty(request()->get('user_id'))) {
                $user_id = request()->get('user_id');
                $leads->where(function ($query) use ($user_id) {
                    $query->whereHas('leadUsers', function ($q) use ($user_id) {
                        $q->where('user_id', $user_id);
                    });
                });
            }

            if ($inertia) {
                return $this->leadsInertia($business_id, $leads);
            }

            if ($lead_view == 'list_view') {
                return Datatables::of($leads)
                    ->addColumn('address', '{{implode(", ", array_filter([$address_line_1, $address_line_2, $city, $state, $country, $zip_code]))}}')
                    ->addColumn('action', function ($row) {
                        $html = '<div class="btn-group">
                                    <button class="btn btn-info dropdown-toggle btn-xs" type="button"  data-toggle="dropdown" aria-expanded="false">
                                        '.__('messages.action').'
                                        <span class="caret"></span>
                                        <span class="sr-only">'
                                           .__('messages.action').'
                                        </span>
                                    </button>
                                      <ul class="dropdown-menu dropdown-menu-left" role="menu">
                                       <li>
                                            <a href="'.action([\Modules\Crm\Http\Controllers\LeadController::class, 'show'], ['lead' => $row->id]).'" class="cursor-pointer view_lead">
                                                <i class="fa fa-eye"></i>
                                                '.__('messages.view').'
                                            </a>
                                        </li>
                                        <li>
                                            <a href="'.action([\Modules\Crm\Http\Controllers\LeadController::class, 'edit'], ['lead' => $row->id]).'" class="cursor-pointer">
                                                <i class="fa fa-edit"></i>
                                                '.__('messages.edit').'
                                            </a>
                                        </li>
                                        <li>
                                            <a data-href="'.action([\Modules\Crm\Http\Controllers\LeadController::class, 'convertToCustomer'], ['id' => $row->id]).'" class="cursor-pointer convert_to_customer">
                                                <i class="fas fa-redo"></i>
                                                '.__('crm::lang.convert_to_customer').'
                                            </a>
                                        </li>
                                        <li>
                                            <a data-href="'.action([\Modules\Crm\Http\Controllers\LeadController::class, 'destroy'], ['lead' => $row->id]).'" class="cursor-pointer delete_a_lead">
                                                <i class="fas fa-trash"></i>
                                                '.__('messages.delete').'
                                            </a>
                                        </li>';

                        $html .= '</ul>
                                </div>';

                        return $html;
                    })
                    ->addColumn('last_follow_up', function ($row) {
                        $html = '';

                        if (! empty($row->last_follow_up)) {
                            $html .= $this->commonUtil->format_date($row->last_follow_up, true);
                            $html .= '<br><a href="#" target="_blank" title="'.__('crm::lang.view_follow_up').'" data-toggle="tooltip">
                                <i class="fas fa-external-link-alt"></i>
                            </a><br>';
                        }

                        $infos = json_decode($row->last_follow_up_additional_info, true);

                        if (! empty($infos)) {
                            foreach ($infos as $key => $value) {
                                $html .= $key.' : '.$value.'<br>';
                            }
                        }

                        return $html;
                    })
                    ->orderColumn('last_follow_up', function ($query, $order) {
                        $query->orderBy('last_follow_up', $order);
                    })
                    ->addColumn('upcoming_follow_up', function ($row) {
                        $html = '';

                        if (! empty($row->upcoming_follow_up)) {
                            $html .= $this->commonUtil->format_date($row->upcoming_follow_up, true);
                            $html .= '<br><a href="#" target="_blank" title="'.__('crm::lang.view_follow_up').'" data-toggle="tooltip">
                                <i class="fas fa-external-link-alt"></i>
                            </a><br>';
                        }

                        $html .= '<a href="#" data-href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'create'], ['schedule_for' => 'lead', 'contact_id' => $row->id]).'" class="btn-modal btn btn-xs btn-primary" data-container=".schedule">
                            <i class="fas fa-plus"></i>'.
                            __('crm::lang.add_schedule').'
                        </a><br>';

                        $infos = json_decode($row->upcoming_follow_up_additional_info, true);

                        if (! empty($infos)) {
                            foreach ($infos as $key => $value) {
                                $html .= $key.' : '.$value.'<br>';
                            }
                        }

                        return $html;
                    })
                    ->orderColumn('upcoming_follow_up', function ($query, $order) {
                        $query->orderBy('upcoming_follow_up', $order);
                    })
                    ->editColumn('created_at', '
                        {{@format_date($created_at)}}
                    ')
                    ->editColumn('crm_source', function ($row) {
                        return $row->Source?->name;
                    })
                    ->editColumn('crm_life_stage', function ($row) {
                        return $row->lifeStage?->name;
                    })
                    ->editColumn('name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}},<br>@endif {{$name}}')
                    ->editColumn('leadUsers', function ($row) {
                        $html = '&nbsp;';
                        foreach ($row->leadUsers as $leadUser) {
                            if (isset($leadUser->media->display_url)) {
                                $html .= '<img class="user_avatar" src="'.$leadUser->media->display_url.'" data-toggle="tooltip" title="'.$leadUser->user_full_name.'">';
                            } else {
                                $html .= '<img class="user_avatar" src="https://ui-avatars.com/api/?name='.$leadUser->first_name.'" data-toggle="tooltip" title="'.$leadUser->user_full_name.'">';
                            }
                        }

                        return $html;
                    })
                    ->removeColumn('id')
                    ->filterColumn('address', function ($query, $keyword) {
                        $query->where(function ($q) use ($keyword) {
                            $q->where('address_line_1', 'like', "%{$keyword}%")
                            ->orWhere('address_line_2', 'like', "%{$keyword}%")
                            ->orWhere('city', 'like', "%{$keyword}%")
                            ->orWhere('state', 'like', "%{$keyword}%")
                            ->orWhere('country', 'like', "%{$keyword}%")
                            ->orWhere('zip_code', 'like', "%{$keyword}%")
                            ->orWhereRaw("CONCAT(COALESCE(address_line_1, ''), ', ', COALESCE(address_line_2, ''), ', ', COALESCE(city, ''), ', ', COALESCE(state, ''), ', ', COALESCE(country, '') ) like ?", ["%{$keyword}%"]);
                        });
                    })
                    ->rawColumns(['action', 'crm_source', 'crm_life_stage', 'leadUsers', 'last_follow_up', 'upcoming_follow_up', 'created_at', 'name'])
                    ->make(true);
            } elseif ($lead_view == 'kanban') {
                $leads = $leads->get()->groupBy('crm_life_stage');
                //sort leads based on life stage
                $crm_leads = [];
                $board_draggable_to = [];
                foreach ($life_stages as $key => $value) {
                    $board_draggable_to[] = strval($key);
                    if (! isset($leads[$key])) {
                        $crm_leads[strval($key)] = [];
                    } else {
                        $crm_leads[strval($key)] = $leads[$key];
                    }
                }

                $leads_html = [];
                foreach ($crm_leads as $key => $leads) {
                    //get all the leads for particular board(life stage)
                    $cards = [];
                    foreach ($leads as $lead) {
                        $edit = action([\Modules\Crm\Http\Controllers\LeadController::class, 'edit'], ['lead' => $lead->id]);

                        $delete = action([\Modules\Crm\Http\Controllers\LeadController::class, 'destroy'], ['lead' => $lead->id]);

                        $view = action([\Modules\Crm\Http\Controllers\LeadController::class, 'show'], ['lead' => $lead->id]);

                        //if member then get their avatar
                        if ($lead->leadUsers->count() > 0) {
                            $assigned_to = [];
                            foreach ($lead->leadUsers as $member) {
                                if (isset($member->media->display_url)) {
                                    $assigned_to[$member->user_full_name] = $member->media->display_url;
                                } else {
                                    $assigned_to[$member->user_full_name] = 'https://ui-avatars.com/api/?name='.$member->first_name;
                                }
                            }
                        }

                        $cards[] = [
                            'id' => $lead->id,
                            'title' => $lead->full_name_with_business,
                            'viewUrl' => $view,
                            'editUrl' => $edit,
                            'deleteUrl' => $delete,
                            'deleteUrlClass' => 'delete_a_lead',
                            'assigned_to' => $assigned_to,
                            'hasDescription' => false,
                            'tags' => [$lead->Source->name ?? ''],
                            'dragTo' => $board_draggable_to,
                        ];
                    }

                    //get all the card & board title for particular board(life stage)
                    $leads_html[] = [
                        'id' => strval($key),
                        'title' => $life_stages[$key],
                        'cards' => $cards,
                    ];
                }

                $output = [
                    'success' => true,
                    'leads_html' => $leads_html,
                    'msg' => __('lang_v1.success'),
                ];

                return $output;
            }
        }

        $sources = Category::forDropdown($business_id, 'source');

        $users = User::forDropdown($business_id, false, false, false, true);

        return view('crm::lead.index')
            ->with(compact('sources', 'life_stages', 'lead_view', 'users'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Inertia\Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');
        if (app(\Modules\Crm\Services\Vendas\RecursosDeVendas::class)->ligado((int) $business_id, 'permissao_de_vendas')) {
            $this->autorizarLeads($business_id);
        } elseif (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Crm/06 (D2 [W] 2026-10-01): o formulário de lead é o `Cliente/Create`
        // parametrizado — destino, títulos e os campos de lead (fonte, estágio, atribuído)
        // chegam por props. As opções saem de consultas por business_id; ficam deferidas.
        $lista = fn ($mapa) => collect($mapa)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values();

        return Inertia::render('Cliente/Create', [
            'types' => ['lead' => __('crm::lang.lead')],
            'customer_groups' => [],
            'selected_type' => 'lead',
            'prefill_name' => '',
            'permissions' => ['create_customer' => false, 'create_supplier' => false],
            'destino' => [
                'url' => action([\Modules\Crm\Http\Controllers\LeadController::class, 'store']),
                'voltar_href' => action([\Modules\Crm\Http\Controllers\LeadController::class, 'index']),
                'voltar_label' => 'Voltar para leads',
                'titulo' => 'Novo lead',
                'subtitulo' => 'Preencha os dados do lead. Campos com * são obrigatórios.',
                'salvar' => 'Salvar lead',
            ],
            'lead_opcoes' => Inertia::defer(fn () => [
                'fontes' => $lista(Category::forDropdown($business_id, 'source')),
                'estagios' => $lista(Category::forDropdown($business_id, 'life_stage')),
                'usuarios' => $lista(User::forDropdown($business_id, false)),
            ]),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse
     */
    public function store(StoreLeadRequest $request)
    {
        // Wave 15 D8 Security — authorize() + validate() centralizados em StoreLeadRequest.
        $business_id = request()->session()->get('user.business_id');

        // Quem ligou "Não repetir contato" nem chega aqui: o pedido recusa. Os outros criam e leem o aviso.
        $repetido = \Modules\Crm\Rules\ContatoNaoRepetido::aviso($request);

        try {
            $input = $request->only(['type', 'prefix', 'first_name', 'middle_name', 'last_name', 'tax_number', 'mobile', 'landline', 'alternate_number', 'city', 'state', 'country', 'landmark', 'contact_id', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7', 'custom_field8', 'custom_field9', 'custom_field10', 'email', 'crm_source', 'crm_life_stage', 'dob', 'address_line_1', 'address_line_2', 'neighborhood', 'zip_code', 'supplier_business_name', 'shipping_custom_field_details']);

            // As partes do nome não são colunas de `contacts` (saíram do schema; o
            // ContactController@store já faz o mesmo): montam o `name` e saem do insert. Sem isso
            // o create caía em "Unknown column 'prefix'" e a resposta era "algo deu errado".
            $input['name'] = trim(implode(' ', array_filter([$input['prefix'] ?? null, $input['first_name'] ?? null, $input['middle_name'] ?? null, $input['last_name'] ?? null])));
            unset($input['prefix'], $input['first_name'], $input['middle_name'], $input['last_name']);
            // Esta rota só cria lead — o tipo não vem do formulário.
            $input['type'] = 'lead';

            if (! empty($request->input('is_export'))) {
                $input['is_export'] = true;
                $input['export_custom_field_1'] = $request->input('export_custom_field_1');
                $input['export_custom_field_2'] = $request->input('export_custom_field_2');
                $input['export_custom_field_3'] = $request->input('export_custom_field_3');
                $input['export_custom_field_4'] = $request->input('export_custom_field_4');
                $input['export_custom_field_5'] = $request->input('export_custom_field_5');
                $input['export_custom_field_6'] = $request->input('export_custom_field_6');
            }

            if (! empty($input['dob'])) {
                $input['dob'] = $this->commonUtil->uf_date($input['dob']);
            }

            $input['business_id'] = $business_id;
            $input['created_by'] = $request->session()->get('user.id');

            // Tier 0: atribuído, fonte e estágio só valem se forem DESTE negócio. O request aceita
            // qualquer inteiro; sem este filtro um id de outro business entrava no lead.
            $assigned_to = User::where('business_id', $business_id)
                ->whereIn('id', array_map('intval', (array) $request->input('user_id', [])))
                ->pluck('id')->all();
            foreach (['crm_source' => 'source', 'crm_life_stage' => 'life_stage'] as $campo => $tipo) {
                if (! empty($input[$campo]) && ! Category::where('business_id', $business_id)->where('category_type', $tipo)->whereKey($input[$campo])->exists()) {
                    $input[$campo] = null;
                }
            }

            // Wave Massive D4.a — delegação ao Service thin (zero regressão; mesma chamada CrmContact)
            $contact = $this->leadAssignment->createLead($input, $assigned_to);

            if (! empty($contact)) {
                $this->moduleUtil->getModuleData('after_contact_saved', ['contact' => $contact, 'input' => $request->input()]);
            }

            $output = ['success' => true,
                'msg' => trim(__('contact.added_success').' '.($repetido !== null ? 'Atenção: '.$repetido : '')),
            ];
        } catch (\Exception $e) {
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        // O formulário Inertia (thread Crm/06) espera redirect, não JSON — o mesmo desvio do
        // ContactController@store. O modal Blade (ajax sem X-Inertia) segue recebendo o JSON.
        if ($request->header('X-Inertia')) {
            if (! empty($output['success'])) {
                // `status` vai como [success, msg]: só o texto não chega ao `flash`. Com contato
                // repetido, `aviso` tira a mensagem do verde e a mostra como atenção.
                return redirect()
                    ->action([\Modules\Crm\Http\Controllers\LeadController::class, 'index'])
                    ->with('status', $output + ['aviso' => $repetido !== null]);
            }

            return back()->withInput()->withErrors(['msg' => $output['msg']]);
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
        $business_id = request()->session()->get('user.business_id');
        $can_access_all_leads = auth()->user()->can('crm.access_all_leads');
        $can_access_own_leads = auth()->user()->can('crm.access_own_leads');

        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! ($can_access_all_leads || $can_access_own_leads)) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Crm/08: sem `type = lead` a ficha abria qualquer contato do negócio pelo id
        // (um cliente, um fornecedor). Fora do tipo é 404, como fora do negócio. Os links para
        // cá (lista, kanban, agenda) já só apontam lead; contato convertido vai pro ContactController.
        $query = CrmContact::with('leadUsers', 'Source', 'lifeStage')
                    ->where('business_id', $business_id)
                    ->where('type', 'lead');

        if (! $can_access_all_leads && $can_access_own_leads) {
            $query->OnlyOwnLeads();
        }
        $contact = $query->findOrFail($id);

        $leads = CrmContact::leadsDropdown($business_id, false);

        $contact_view_tabs = $this->moduleUtil->getModuleData('get_contact_view_tabs');

        return view('crm::lead.show')
            ->with(compact('contact', 'leads', 'contact_view_tabs'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Inertia\Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $can_access_all_leads = auth()->user()->can('crm.access_all_leads');
        $can_access_own_leads = auth()->user()->can('crm.access_own_leads');

        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! ($can_access_all_leads || $can_access_own_leads)) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Crm/09 (mesmo molde da 06): a edição é o `Cliente/Edit` parametrizado.
        // Só abre `type = lead` (fora do tipo é 404, como fora do negócio — o mesmo filtro do show).
        $contact = $this->leadQuery($business_id)->with('leadUsers')->findOrFail($id);

        $lista = fn ($mapa) => collect($mapa)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values();

        return Inertia::render('Cliente/Edit', [
            'contact' => [
                'id' => (int) $contact->id,
                'type' => 'lead',
                'contact_type' => $contact->contact_type ?? null,
                'name' => (string) $contact->name,
                'prefix' => null,
                // As partes do nome não são mais colunas de `contacts`: o nome inteiro vai no 1º campo.
                'first_name' => (string) $contact->name,
                'middle_name' => null,
                'last_name' => null,
                'supplier_business_name' => $contact->supplier_business_name ?? null,
                'tax_number' => $contact->tax_number ?? null,
                'mobile' => $contact->mobile ?? null,
                'landline' => $contact->landline ?? null,
                'email' => $contact->email ?? null,
                'address_line_1' => $contact->address_line_1 ?? null,
                'neighborhood' => $contact->neighborhood ?? null,
                'city' => $contact->city ?? null,
                'state' => $contact->state ?? null,
                'country' => $contact->country ?? null,
                'zip_code' => $contact->zip_code ?? null,
                'shipping_address' => $contact->shipping_address ?? null,
                'customer_group_id' => null,
                'credit_limit' => null,
                'crm_source' => $contact->crm_source ? (int) $contact->crm_source : null,
                'crm_life_stage' => $contact->crm_life_stage ? (int) $contact->crm_life_stage : null,
                'user_id' => $contact->leadUsers->pluck('id')->map(fn ($uid) => (int) $uid)->values()->all(),
            ],
            'types' => ['lead' => __('crm::lang.lead')],
            'customer_groups' => [],
            'opening_balance' => '0',
            'destino' => [
                'url' => action([\Modules\Crm\Http\Controllers\LeadController::class, 'update'], ['lead' => $contact->id]),
                'voltar_href' => action([\Modules\Crm\Http\Controllers\LeadController::class, 'show'], ['lead' => $contact->id]),
                'voltar_label' => 'Voltar para o lead',
                'titulo' => 'Editar lead',
                'salvar' => 'Salvar lead',
            ],
            'lead_opcoes' => Inertia::defer(fn () => [
                'fontes' => $lista(Category::forDropdown($business_id, 'source')),
                'estagios' => $lista(Category::forDropdown($business_id, 'life_stage')),
                'usuarios' => $lista(User::forDropdown($business_id, false)),
            ]),
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @param  int  $id
     * @return array<string, mixed>|\Symfony\Component\HttpFoundation\Response
     */
    public function update(UpdateLeadRequest $request, $id)
    {
        // Wave 15 D8 Security — authorize() (incl. crm.access_*_leads) + validate() centralizados em UpdateLeadRequest.
        $business_id = request()->session()->get('user.business_id');

        // Thread Crm/09: só `type = lead` deste negócio (e "só os meus" quando for o caso). Fora
        // disso é 404 — antes caía no catch e respondia "algo deu errado".
        $this->leadQuery($business_id)->findOrFail($id);

        try {
            $input = $request->only(['type', 'prefix', 'first_name', 'middle_name', 'last_name', 'tax_number', 'mobile', 'landline', 'alternate_number', 'city', 'state', 'country', 'landmark', 'contact_id', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7', 'custom_field8', 'custom_field9', 'custom_field10', 'email', 'crm_source', 'crm_life_stage', 'dob', 'address_line_1', 'address_line_2', 'neighborhood', 'zip_code', 'supplier_business_name', 'shipping_custom_field_details', 'export_custom_field_1', 'export_custom_field_2', 'export_custom_field_3', 'export_custom_field_4', 'export_custom_field_5', 'export_custom_field_6']);

            // As partes do nome não são colunas de `contacts` (o mesmo conserto do store, thread
            // Crm/06): montam o `name` e saem do update. Sem isso caía em "Unknown column 'prefix'".
            $input['name'] = trim(implode(' ', array_filter([$input['prefix'] ?? null, $input['first_name'] ?? null, $input['middle_name'] ?? null, $input['last_name'] ?? null])));
            unset($input['prefix'], $input['first_name'], $input['middle_name'], $input['last_name']);
            // Esta rota só edita lead — o tipo não vem do formulário (converter tem a sua ação).
            $input['type'] = 'lead';

            $input['is_export'] = ! empty($request->input('is_export')) ? 1 : 0;

            if (! $input['is_export']) {
                unset($input['export_custom_field_1'], $input['export_custom_field_2'], $input['export_custom_field_3'], $input['export_custom_field_4'], $input['export_custom_field_5'], $input['export_custom_field_6']);
            }

            // UC-CEDI-06: a tela não mostra "exportação"; sem a chave, fica como está.
            if ($request->header('X-Inertia') && ! $request->has('is_export')) {
                unset($input['is_export']);
            }

            if (! empty($input['dob'])) {
                $input['dob'] = $this->commonUtil->uf_date($input['dob']);
            }

            // Tier 0: atribuído, fonte e estágio só valem se forem DESTE negócio (o mesmo filtro do store).
            $assigned_to = User::where('business_id', $business_id)
                ->whereIn('id', array_map('intval', (array) $request->input('user_id', [])))
                ->pluck('id')->all();
            foreach (['crm_source' => 'source', 'crm_life_stage' => 'life_stage'] as $campo => $tipo) {
                if (! empty($input[$campo]) && ! Category::where('business_id', $business_id)->where('category_type', $tipo)->whereKey($input[$campo])->exists()) {
                    $input[$campo] = null;
                }
            }

            // Wave Massive D4.a — delegação ao Service thin (zero regressão; mesma chamada CrmContact)
            $contact = $this->leadAssignment->updateLead((int) $id, $input, $assigned_to);

            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Exception $e) {
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        // O formulário Inertia (thread Crm/09) espera redirect, não JSON — o mesmo desvio do store.
        if ($request->header('X-Inertia')) {
            if (! empty($output['success'])) {
                // A ficha ainda é Blade: um redirect faria o Inertia abri-la dentro de uma janela.
                // `Inertia::location` manda o navegador abrir a página inteira.
                $request->session()->flash('status', $output);

                return Inertia::location(action([\Modules\Crm\Http\Controllers\LeadController::class, 'show'], ['lead' => $id]));
            }

            return back()->withInput()->withErrors(['msg' => $output['msg']]);
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * A lista nova (Inertia) recebe redirect; o modal da tela clássica (ajax), o JSON; fora
     * de ajax/Inertia, null (como antes).
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse|array<string, mixed>|null
     */
    public function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $can_access_all_leads = auth()->user()->can('crm.access_all_leads');
        $can_access_own_leads = auth()->user()->can('crm.access_own_leads');

        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! ($can_access_all_leads || $can_access_own_leads)) {
            abort(403, 'Unauthorized action.');
        }

        // A lista nova (Inertia) e o modal da tela clássica (ajax sem X-Inertia) batem nesta mesma
        // rota: a nova espera um redirect, a clássica o JSON. Fora de ajax/Inertia segue sem corpo,
        // como antes (só respondia a request()->ajax()). Mesmo desvio do @store (thread Crm/06).
        if (request()->header('X-Inertia')) {
            try {
                // leadQuery escopa por business_id e, para quem só vê os próprios, por dono: lead de
                // outro negócio ou que não vejo não é alcançado (findOrFail). Contact usa SoftDeletes
                // → vai para a lixeira; os follow-ups e as propostas ligados NÃO caem junto.
                $contact = $this->leadQuery($business_id)->findOrFail($id);

                $contact->delete();

                // Volta para a lista (no navegador o Referer preserva os filtros); o toast de
                // sucesso é disparado no cliente pelo router.delete, não pelo flash.
                return back()->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
            } catch (\Exception $e) {
                // Inclui o lead que um colega já excluiu (ModelNotFoundException) e qualquer falha:
                // volta com erro de validação, que é o que o `onError` do Inertia escuta — o cliente
                // mostra o toast e a lista recarrega (o lead some). Um `abort(404)` abriria a tela
                // de erro do Inertia no lugar do toast. Caso real: duas pessoas excluindo o mesmo lead.
                if (! $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                    // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
                    \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));
                }

                return back()->withErrors(['msg' => __('messages.something_went_wrong')]);
            }
        }

        if (request()->ajax()) {
            try {
                // Thread Crm/09: só apaga `type = lead` (um cliente pelo id não sai por aqui).
                $contact = $this->leadQuery($business_id)->findOrFail($id);

                $contact->delete();

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }

        // Nem Inertia nem ajax (ex.: acesso direto): sem corpo, como a rota sempre respondeu.
        return null;
    }

    public function convertToCustomer($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->autorizarLeads($business_id);

        if (request()->ajax()) {
            // CRM-25: só lead deste negócio que o usuário vê na lista. Antes valia qualquer
            // contato do negócio, inclusive cliente e lead de colega para quem só vê os próprios.
            $this->leadQuery($business_id)->findOrFail($id);

            try {
                $contact = CrmContact::where('business_id', $business_id)->findOrFail($id);

                $contact->type = 'customer';
                $contact->converted_by = auth()->user()->id;
                $contact->converted_on = \Carbon::now();
                $contact->save();

                $customer = Contact::find($contact->id);

                $this->commonUtil->activityLog($customer, 'converted', null, ['update_note' => __('crm::lang.converted_from_leads')]);

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    public function postLifeStage($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->autorizarLeads($business_id);

        if (request()->ajax()) {
            // CRM-23: o arrasto no kanban só move lead que o usuário vê, e só para um estágio
            // deste negócio. Antes valia qualquer contato e qualquer id de categoria.
            $this->leadQuery($business_id)->findOrFail($id);
            $estagio = request()->input('crm_life_stage');
            if (! empty($estagio) && ! collect(Category::forDropdown($business_id, 'life_stage'))->has((int) $estagio)) {
                return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong')], 422);
            }

            try {
                $contact = CrmContact::where('business_id', $business_id)->findOrFail($id);

                $contact->crm_life_stage = empty($estagio) ? null : (int) $estagio;
                $contact->save();

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                // D7 LGPD: redaciona PII em mensagens de erro antes de logar (CPF/email/telefone em queries).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Lista de leads em Inertia (thread Crm/02). Recebe a MESMA consulta do DataTables —
     * business_id, `type = lead`, filtros e a restrição "só os meus" já aplicados —, então a
     * tela nova não tem como ver mais do que a Blade via. O drawer de detalhe (`?lead=ID`)
     * sai da mesma consulta, por isso herda o mesmo escopo.
     */
    /**
     * Leads deste negócio que o usuário pode ver: `business_id` + `type = lead` + "só os meus"
     * quando ele não tem `crm.access_all_leads`. Base de edit/update/destroy (thread Crm/09).
     */
    /** Mesma barreira da lista: módulo CRM na assinatura e permissão de ver leads (todos ou os próprios). */
    private function autorizarLeads($business_id): void
    {
        $user = auth()->user();
        if ($user->can('superadmin')) {
            return;
        }
        if (! $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')
            || ! ($user->can('crm.access_all_leads') || $user->can('crm.access_own_leads'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function leadQuery($business_id)
    {
        $query = CrmContact::where('business_id', $business_id)->where('type', 'lead');

        if (! auth()->user()->can('crm.access_all_leads') && auth()->user()->can('crm.access_own_leads')) {
            $query->OnlyOwnLeads();
        }

        return $query;
    }

    private function leadsInertia($business_id, $leads)
    {
        $busca = trim((string) request()->input('q', ''));
        if ($busca !== '') {
            $leads->where(function ($w) use ($busca) {
                $w->where('contacts.name', 'like', "%{$busca}%")
                    ->orWhere('contacts.supplier_business_name', 'like', "%{$busca}%")
                    ->orWhere('contacts.contact_id', 'like', "%{$busca}%")
                    ->orWhere('contacts.mobile', 'like', "%{$busca}%");
            });
        }

        $lista = fn ($mapa) => collect($mapa)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values();
        $data = fn ($d) => empty($d) ? null : Carbon::parse($d)->format('d/m/Y H:i');
        $linha = fn ($l) => [
            'id' => $l->id,
            'codigo' => $l->contact_id,
            'nome' => trim(($l->supplier_business_name ? $l->supplier_business_name.', ' : '').$l->name),
            'celular' => $l->mobile,
            'email' => $l->email,
            'documento' => $l->tax_number,
            'fonte' => $l->Source?->name,
            'estagio' => $l->lifeStage?->name,
            'estagio_id' => $l->crm_life_stage ? (string) $l->crm_life_stage : null,
            'atribuidos' => $l->leadUsers->pluck('user_full_name')->values(),
            'endereco' => implode(', ', array_filter([$l->address_line_1, $l->address_line_2, $l->city, $l->state, $l->country, $l->zip_code])),
            'ultimo' => $data($l->last_follow_up),
            'proximo' => $data($l->upcoming_follow_up),
            'adicionado_em' => $data($l->created_at),
            // CRM-22/26: "Tipo" e os dois primeiros campos personalizados do contato — as
            // colunas que a Blade já mostrava, com o rótulo que o negócio configurou.
            'tipo' => match ($l->contact_type) { 'business' => 'PJ', 'individual' => 'PF', default => null },
            'campo1' => $l->custom_field1,
            'campo2' => $l->custom_field2,
        ];

        // `contact_type` (PJ/PF) não está no select do `getLeadsListQuery`, que serve também a API
        // do Connector; entra só aqui.
        $leads->addSelect('contacts.contact_type');
        $leadId = (int) request()->input('lead');
        $rotulosDoNegocio = (array) (json_decode((string) session('business.custom_labels'), true)['contact'] ?? []);

        // Mesmo gate do @destroy: quem chega aqui já passou (o @index exige o módulo + ver leads),
        // então na prática é sempre true — mas a prop é a fonte única de "a tela mostra Excluir?"
        // e o botão não aparece nem é oferecido sem ela. A recusa de verdade é na rota (@destroy).
        $podeExcluir = (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))
            && (auth()->user()->can('crm.access_all_leads') || auth()->user()->can('crm.access_own_leads'));

        return Inertia::render('Crm/Leads/Index', [
            'podeExcluir' => $podeExcluir,
            'filtros' => request()->only(['source', 'life_stage', 'user_id', 'q', 'vista']),
            'rotulos' => [
                'campo1' => $rotulosDoNegocio['custom_field_1'] ?? __('lang_v1.contact_custom_field1'),
                'campo2' => $rotulosDoNegocio['custom_field_2'] ?? __('lang_v1.contact_custom_field2'),
            ],
            'opcoes' => Inertia::defer(fn () => [
                'fontes' => $lista(Category::forDropdown($business_id, 'source')),
                'estagios' => $lista(Category::forDropdown($business_id, 'life_stage')),
                'usuarios' => $lista(User::forDropdown($business_id, false, false, false, true)),
            ]),
            'leads' => Inertia::defer(fn () => (clone $leads)
                ->orderByDesc('contacts.created_at')
                ->paginate(25)
                ->withQueryString()
                ->through($linha)),
            // CRM-23: o kanban traz todos os leads da consulta (sem página), como a Blade fazia
            // no `lead_view=kanban`. Só é calculado quando a vista pedida é o kanban.
            'kanban' => request()->input('vista') === 'kanban'
                ? Inertia::defer(fn () => (clone $leads)->orderByDesc('contacts.created_at')->get()->map($linha)->values())
                : null,
            // Drawer de detalhe: a MESMA consulta da lista, filtrada pelo id. Lead de outro
            // negócio, cliente (type ≠ lead) ou lead de colega, para quem só vê os próprios,
            // dá `null` — o drawer não abre.
            'lead' => fn () => $leadId > 0
                ? optional((clone $leads)->where('contacts.id', $leadId)->first(), $linha)
                : null,
        ]);
    }
}

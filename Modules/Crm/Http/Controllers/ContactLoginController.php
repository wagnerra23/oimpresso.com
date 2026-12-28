<?php

namespace Modules\Crm\Http\Controllers;

use App\BusinessLocation;
use App\Http\Controllers\Controller;
use App\Services\FeatureFlagService;
use App\Services\Acesso\TrocaDeSenha;
use App\User;
use App\Utils\ModuleUtil;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Modules\Crm\Entities\CrmContact;
use Modules\Crm\Entities\CrmContactPersonCommission;
use Modules\Crm\Utils\CrmUtil;
use App\Support\Privacy\PiiRedactor;
use Yajra\DataTables\Facades\DataTables;

class ContactLoginController extends Controller
{
    /**
     * Flag do caminho React (thread crm/playbook/16, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista:
     * default OFF, a Blade segue servindo. Ligar é toggle (flag:set --biz=1), não deploy.
     *
     * @see memory/requisitos/Crm/RUNBOOK-logins.md
     */
    private const FLAG_V2 = 'useV2CrmLogins';

    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    protected $crmUtil;

    /**
     * Constructor
     *
     * @param CommonUtil
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil, CrmUtil $crmUtil)
    {
        $this->moduleUtil = $moduleUtil;
        $this->crmUtil = $crmUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            $query = User::with('contact')
                    ->where('business_id', $business_id)
                    ->whereHas('contact', function ($q) {
                        $q->whereNotNull('id');
                    });

            if (! empty($request->get('contact_id'))) {
                $query->where('crm_contact_id', $request->get('contact_id'));
            }

            if (! empty($request->get('crm_contact_id'))) {
                $query->where('crm_contact_id', $request->get('crm_contact_id'));
            }

            $users = $query->select('username', 'email', 'id', 'crm_contact_id', 'surname', 'first_name', 'last_name', 'crm_department', 'crm_designation');

            return Datatables::of($users)
                    ->addColumn('action', function ($row) {
                        $html = '<div class="btn-group">
                                    <button class="btn btn-info dropdown-toggle btn-xs" type="button"  data-toggle="dropdown" aria-expanded="false">
                                        '.__('messages.action').'
                                        <span class="caret"></span>
                                        <span class="sr-only">
                                        '.__('messages.action').'
                                        </span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-left" role="menu">
                                        <li>
                                            <a data-href="'.action([\Modules\Crm\Http\Controllers\ContactLoginController::class, 'edit'], [$row->id, 'crm_contact_id' => $row->crm_contact_id]).'" class="cursor-pointer edit_contact_login">
                                                <i class="fa fa-edit"></i>
                                                '.__('messages.edit').'
                                            </a>
                                        </li>
                                        <li>
                                            <a data-href="'.action([\Modules\Crm\Http\Controllers\ContactLoginController::class, 'destroy'], [$row->id, 'crm_contact_id' => $row->crm_contact_id]).'"  id="delete_contact_login" class="cursor-pointer">
                                                <i class="fas fa-trash"></i>
                                                '.__('messages.delete').'
                                            </a>
                                        </li>
                                    </ul>
                                </div>';

                        return $html;
                    })
                ->editColumn('name', function ($row) {
                    return $row->surname.' '.$row->first_name.' '.$row->last_name;
                })
                ->editColumn('contact', function ($row) {
                    return $row['contact']->prefix.' '.$row['contact']->first_name.' '.$row['contact']->last_name;
                })
                ->removeColumn('id')
                ->rawColumns(['action', 'contact', 'name'])
                ->make(true);
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $crm_contact_id = request()->get('contact_id');
            $crud_type = request()->get('crud_type');
            $contacts = [];
            if (! empty($crud_type)) {
                $contacts = CrmContact::contactsDropdownForLogin($business_id);
            }

            return view('crm::contact_login.create')
                ->with(compact('crm_contact_id', 'contacts'));
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response|array<string, string|bool>
     */
    public function store(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        // O login nasce preso a um contato DESTE negócio (thread Crm/16 · Tier 0).
        $this->contatoDoNegocio((int) $business_id, $request->input('crm_contact_id'));
        $novo = (new User)->forceFill(['business_id' => $business_id, 'username' => $request->input('username'), 'email' => $request->input('email')]);
        if ($request->filled('password') && $motivo = app(TrocaDeSenha::class)->recusaPara($novo, $request->input('password'))) {
            return ['success' => false, 'msg' => $motivo];
        }

        try {
            $input = $request->only('crm_contact_id', 'surname', 'first_name', 'last_name', 'email', 'username', 'password', 'contact_no', 'alt_number', 'family_number', 'crm_department', 'crm_designation', 'cmmsn_percent');

            $input['status'] = ! empty($request->input('is_active')) ? 'active' : 'inactive';
            $input['business_id'] = $business_id;

            $input['allow_login'] = ! empty($request->input('allow_login')) ? 1 : 0;

            $user = $this->crmUtil->creatContactPerson($input);

            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (Exception $e) {
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (login carrega credenciais).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = [
                'success' => false,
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
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $crm_contact_id = request()->get('crm_contact_id');
            $crud_type = request()->get('crud_type');

            $contacts = [];
            if (! empty($crud_type)) {
                $contacts = CrmContact::contactsDropdownForLogin($business_id);
            }

            $user = User::where('business_id', $business_id)
                        ->where('crm_contact_id', $crm_contact_id)
                        ->findOrFail($id);

            return view('crm::contact_login.edit')
                ->with(compact('user', 'contacts'));
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response|array<string, string|bool>
     */
    public function update(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        // Só login de contato (usuário com crm_contact_id) é editável aqui, e só para contato deste
        // negócio. Sem isto, o id de um usuário da equipe trocava e-mail e senha dele (thread Crm/16 · Tier 0).
        $this->contatoDoNegocio((int) $business_id, $request->get('crm_contact_id'));
        $alvo = User::where('business_id', $business_id)->whereNotNull('crm_contact_id')->findOrFail($id);
        if ($request->filled('password') && $motivo = app(TrocaDeSenha::class)->recusaPara($alvo, $request->input('password'))) {
            return ['success' => false, 'msg' => $motivo];
        }

        try {
            $input = $request->only('surname', 'first_name', 'last_name', 'email', 'username', 'contact_no', 'alt_number', 'family_number', 'crm_department', 'crm_designation', 'cmmsn_percent');

            $input['status'] = ! empty($request->input('is_active')) ? 'active' : 'inactive';

            if (! empty($request->input('password'))) {
                $input['password'] = Hash::make($request->input('password'));
            }

            $input['crm_contact_id'] = $request->get('crm_contact_id');

            $user = User::where('business_id', $business_id)
                        ->whereNotNull('crm_contact_id')
                        ->where('id', $id)
                        ->update($input);

            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (Exception $e) {
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (login carrega credenciais).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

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
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $crm_contact_id = request()->get('crm_contact_id');

                $user = User::where('business_id', $business_id)
                            ->where('crm_contact_id', $crm_contact_id)
                            ->findOrFail($id);

                $user->delete();

                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (Exception $e) {
                // D7 LGPD: redaciona PII em mensagens de erro antes de logar (login carrega credenciais).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

                $output = [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Gaveta de edição do login na tela React (onda F-backend, UC-CRMLOG-07). Lê só os campos que a
     * gaveta mostra — nunca `password`/`remember_token`. Login de outro negócio, ou usuário da equipe
     * (sem `crm_contact_id`), dá 404 (Tier 0, ADR 0093).
     */
    public function dados($id)
    {
        $business_id = (int) request()->session()->get('user.business_id');
        $this->exigeAcessoAoLogin($business_id);

        $u = $this->loginDeContato($business_id, (int) $id);

        return response()->json([
            'id' => (int) $u->id,
            'crm_contact_id' => (int) $u->crm_contact_id,
            'surname' => $u->surname,
            'first_name' => $u->first_name,
            'last_name' => $u->last_name,
            'email' => $u->email,
            'username' => $u->username,
            'contact_no' => $u->contact_no,
            'crm_department' => $u->getAttribute('crm_department'),
            'crm_designation' => $u->getAttribute('crm_designation'),
            'ativo' => $u->status === 'active',
        ]);
    }

    /**
     * Grava a gaveta (UC-CRMLOG-07). Mesmo escopo do `update()` da Blade (login de contato deste
     * negócio), com validação de verdade. Não mexe em comissão (`cmmsn_percent`): percentual de
     * comissão é valor e segue só no modal da Blade. Senha só troca se vier preenchida.
     */
    public function salvarDados(Request $request, $id)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $this->exigeAcessoAoLogin($business_id);

        $u = $this->loginDeContato($business_id, (int) $id);

        $dados = $request->validate([
            'surname' => ['nullable', 'string', 'max:10'],
            'first_name' => ['required', 'string', 'max:191'],
            'last_name' => ['nullable', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191'],
            'username' => ['required', 'string', 'min:4', 'max:191', \Illuminate\Validation\Rule::unique('users', 'username')->ignore($u->id)],
            'contact_no' => ['nullable', 'string', 'max:15'],
            'crm_department' => ['nullable', 'string', 'max:191'],
            'crm_designation' => ['nullable', 'string', 'max:191'],
            'ativo' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'max:191', 'confirmed', function (string $campo, mixed $senha, \Closure $recusar) use ($u): void {
                if ($motivo = app(TrocaDeSenha::class)->recusaPara($u, $senha)) {
                    $recusar($motivo);
                }
            }],
        ], [], [
            'first_name' => 'nome', 'username' => 'nome de usuário', 'email' => 'e-mail', 'password' => 'senha',
        ]);

        $grava = collect($dados)->only(['surname', 'first_name', 'last_name', 'email', 'username', 'contact_no', 'crm_department', 'crm_designation'])->all();
        $grava['status'] = $dados['ativo'] ? 'active' : 'inactive';
        if (! empty($dados['password'])) {
            $grava['password'] = Hash::make($dados['password']);
        }

        User::where('business_id', $business_id)->whereNotNull('crm_contact_id')->where('id', $u->id)->update($grava);

        return response()->json(['success' => true, 'msg' => 'Login atualizado.']);
    }

    private function exigeAcessoAoLogin(int $business_id): void
    {
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }
    }

    /** Login de contato (usuário com `crm_contact_id` de contato vivo) deste negócio, ou 404. */
    private function loginDeContato(int $business_id, int $id): User
    {
        $u = User::where('business_id', $business_id)->whereNotNull('crm_contact_id')->findOrFail($id);
        $this->contatoDoNegocio($business_id, $u->crm_contact_id);

        return $u;
    }

    /** 404 se o contato não existe no negócio da sessão (inclui vazio). */
    private function contatoDoNegocio(int $business_id, $crm_contact_id): void
    {
        abort_unless(
            ! empty($crm_contact_id) && CrmContact::where('business_id', $business_id)->whereKey((int) $crm_contact_id)->exists(),
            404
        );
    }

    public function allContactsLoginList()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');

        // `?classico=1` mantém a Blade alcançável com a flag ligada: adicionar, editar e excluir seguem nos modais dela.
        if (! request()->boolean('classico') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            $filtros = array_filter(request()->only('contact_id', 'q'), fn ($v) => $v !== null && $v !== '');

            return Inertia::render('Crm/Logins/Index', [
                'filtros' => $filtros,
                'opcoes' => Inertia::defer(fn () => [
                    'contatos' => collect(CrmContact::contactsDropdownForLogin($business_id, true))
                        ->map(fn ($label, $id) => ['value' => (string) $id, 'label' => (string) $label])->values(),
                ]),
                'logins' => Inertia::defer(fn () => $this->loginsDoNegocio($business_id, $filtros)),
            ]);
        }

        $contacts = CrmContact::contactsDropdownForLogin($business_id, true);

        return view('crm::contact_login.all_contacts_login')
            ->with(compact('contacts'));
    }

    /**
     * Logins de contato do negócio — mesma regra do `index()` ajax (usuário do negócio com contato
     * vinculado), mais o contato preso ao mesmo negócio. NUNCA seleciona `password`/`remember_token`:
     * a lista vai inteira para as props.
     */
    private function loginsDoNegocio(int $business_id, array $filtros)
    {
        // Join explícito (e não `whereHas('contact')`): mesma regra, contato vivo e do mesmo negócio.
        // `contacts` só tem `name` neste schema: `prefix/first_name/last_name` não existem (medido no CI).
        $query = DB::table('users')
            ->join('contacts as c', 'c.id', '=', 'users.crm_contact_id')
            ->where('users.business_id', $business_id)
            ->whereNull('users.deleted_at') // o SoftDeletes do User, que o Query Builder não aplica
            ->where('c.business_id', $business_id)
            ->whereNull('c.deleted_at')
            ->select('users.id', 'users.username', 'users.email', 'users.surname', 'users.first_name', 'users.last_name',
                'users.crm_department', 'users.crm_designation', 'c.name as contato_nome')
            ->orderBy('users.username');

        if (! empty($filtros['contact_id'])) {
            $query->where('users.crm_contact_id', (int) $filtros['contact_id']);
        }
        if (! empty($filtros['q'])) {
            $termo = '%'.$filtros['q'].'%';
            $query->where(fn ($q) => $q->where('users.username', 'like', $termo)
                ->orWhereRaw("CONCAT_WS(' ', users.surname, users.first_name, users.last_name) like ?", [$termo]));
        }

        // Query Builder (não o model User): a lista é leitura pura e as colunas crm_* não estão
        // declaradas no model, o que o Larastan acusa.
        return $query->paginate(25)->withQueryString()->through(fn ($u) => [
            'id' => (int) $u->id,
            'contato' => (string) ($u->contato_nome ?? ''),
            'usuario' => (string) ($u->username ?? ''),
            'nome' => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name]))),
            'email' => (string) ($u->email ?? ''),
            'departamento' => $u->crm_department,
            'designacao' => $u->crm_designation,
        ]);
    }

    /**
     * Display a listing of sales commissions of contact persons.
     */
    public function commissions(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module')) || ! auth()->user()->can('crm.access_contact_login')) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            $query = CrmContactPersonCommission::join('users as u', 'u.id', 'crm_contact_person_commissions.contact_person_id')
                    ->where('u.business_id', $business_id)
                    ->join('contacts as c', 'u.crm_contact_id', '=', 'c.id')
                    ->join('transactions as t', 't.id', '=', 'crm_contact_person_commissions.transaction_id')
                    ->join('business_locations as bl', 't.location_id', '=', 'bl.id');

            if (! empty($request->get('crm_contact_id'))) {
                $query->where('u.id', $request->get('crm_contact_id'));
            }

            if (! empty($request->get('contact_id'))) {
                $query->where('u.crm_contact_id', $request->get('contact_id'));
            }

            if (! empty($request->get('location_id'))) {
                $query->where('t.location_id', $request->get('location_id'));
            }

            if (! empty(request()->input('start_date_time')) && ! empty(request()->input('end_date_time'))) {
                $start_date = request()->input('start_date_time');
                $end_date = request()->input('end_date_time');
                $query->whereBetween(DB::raw('date(t.transaction_date)'), [$start_date, $end_date]);
            }

            $commissions = $query->select('t.transaction_date', 'u.username', 't.invoice_no', 'bl.name as location', 'commission_amount',
                DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as full_name"), 'u.contact_no', 'c.name as contact_name', 'c.supplier_business_name');

            return Datatables::of($commissions)
                ->editColumn('commission_amount', function ($row) {
                    return $this->moduleUtil->num_f($row->commission_amount, true);
                })
                ->addColumn('commission_amount_uf', '{{$commission_amount}}')
                ->editColumn('transaction_date', function ($row) {
                    return $this->moduleUtil->format_date($row->transaction_date, true);
                })
                ->addColumn('contact', function ($row) {
                    $contact_name = $row->contact_name;

                    if (! empty($row->supplier_business_name)) {
                        $contact_name .= ' - '.$row->supplier_business_name;
                    }

                    return $contact_name;
                })
                ->removeColumn('id')
                ->filterColumn('full_name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->filterColumn('contact', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(c.name, ''), ' - ', COALESCE(c.supplier_business_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->make(true);
        }

        $crm_contact_persons = User::where('business_id', $business_id)
                    ->whereNotNull('crm_contact_id')
                    ->pluck('username', 'id');

        $business_locations = BusinessLocation::forDropdown($business_id);

        $contacts = CrmContact::contactsDropdownForLogin($business_id, true);

        return view('crm::contact_login.commissions')->with(compact('crm_contact_persons', 'business_locations', 'contacts'));
    }
}

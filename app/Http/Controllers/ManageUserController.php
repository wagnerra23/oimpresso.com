<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Services\Acesso\NomeReservado;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\TrocaDeSenha;
use App\User;
use App\Utils\ModuleUtil;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use App\Events\UserCreatedOrModified;

class ManageUserController extends Controller
{
    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Tela React `Usuarios/Index` (thread sistema/playbook/11). A Blade e a DataTable saíram:
     * lista, ficha, cadastro e edição vivem no drawer da tela.
     *
     * @return \Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('user.view') && ! auth()->user()->can('user.create')) {
            abort(403, 'Unauthorized action.');
        }

        return $this->telaInertia();
    }

    /**
     * Props da tela `Usuarios/Index`. A lista vai em `Inertia::defer` (usuários + funções).
     * Recorte: negócio da sessão, `user_type = user`, sem os comissionados (eles têm tela própria).
     * `abrir` repassa o `?novo=1`, `?editar=ID` e `?usuario=ID` das URLs antigas (create/edit/show).
     */
    private function telaInertia()
    {
        $business_id = (int) request()->session()->get('user.business_id');
        $eu = (int) auth()->id();
        $user = auth()->user();

        return \Inertia\Inertia::render('Usuarios/Index', [
            'usuarios' => \Inertia\Inertia::defer(fn () => $this->usuariosDoNegocio($business_id, $eu)),
            'pode' => [
                'criar' => $user->can('user.create'),
                'ver' => $user->can('user.view'),
                'editar' => $user->can('user.update'),
                'excluir' => $user->can('user.delete'),
            ],
            'abrir' => [
                'novo' => request()->boolean('novo'),
                'editar' => request()->integer('editar') ?: null,
                'usuario' => request()->integer('usuario') ?: null,
            ],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function usuariosDoNegocio(int $business_id, int $eu): array
    {
        return User::where('business_id', $business_id)
            ->user()
            ->where('is_cmmsn_agnt', 0)
            ->with('roles:id,name')
            ->orderBy('first_name')
            ->get(['id', 'username', 'surname', 'first_name', 'last_name', 'email', 'allow_login', 'status'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'usuario' => $u->username,
                'nome' => trim(implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name]))),
                'email' => $u->email,
                'login' => (bool) $u->allow_login,
                'ativo' => $u->status === 'active',
                // "Caixa#98" → "Caixa", como o getUserRoleName() da Blade.
                'funcao' => ($r = $u->getRoleNames()->first()) ? explode('#', (string) $r, 2)[0] : null,
                'voce' => (int) $u->id === $eu,
            ])
            ->values()
            ->all();
    }

    /**
     * JSON: opções do formulário do drawer (funções, lojas, rótulos, RH). Sem JSON: a URL antiga
     * abre a tela com o drawer de cadastro.
     */
    public function create()
    {
        if (! auth()->user()->can('user.create')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->wantsJson()) {
            return redirect('/users?novo=1');
        }

        $business_id = (int) request()->session()->get('user.business_id');

        return response()->json(['opcoes' => $this->opcoesDoFormulario($business_id)]);
    }

    /**
     * Grava um usuário novo. Com JSON (drawer) valida antes e responde {success, msg, id};
     * sem JSON segue o contrato antigo (redirect para /users com `status`).
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('user.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');
        $json = $request->wantsJson();
        if ($json && ($erro = $this->erroDeValidacao($request, null))) {
            return response()->json(['success' => false, 'msg' => $erro], 422);
        }
        if ($motivo = $this->recusaDaSenha($request, null, $business_id)) {
            return $this->recusar($json, $motivo);
        }
        $this->recusarFuncaoDeFora($business_id, $request->input('role'));
        if ($motivo = $this->protecao()->darFuncao(auth()->user(), null, (int) $request->input('role'), $business_id)) {
            return $this->recusar($json, $motivo);
        }
        $this->filtrarContatosDoNegocio($business_id, $request);
        $this->moduleUtil->recusarIdDeFora($business_id, 'business_locations', $request->input('location_permissions'));

        if ($json) {
            if (! $this->moduleUtil->isSubscribed($business_id) || ! $this->moduleUtil->isQuotaAvailable('users', $business_id)) {
                return response()->json(['success' => false, 'msg' => 'O plano da empresa não permite mais usuários.'], 422);
            }
        }

        $user = null;
        try {
            if (! empty($request->input('dob'))) {
                $request['dob'] = $this->paraData($request->input('dob'));
            }

            $request['cmmsn_percent'] = $this->paraNumero($request->input('cmmsn_percent')) ?? 0;
            $request['max_sales_discount_percent'] = $this->paraNumero($request->input('max_sales_discount_percent'));
            if ($request->exists('is_active')) {
                $request['is_active'] = $this->ligado($request->input('is_active')) ? 'active' : 'inactive';
            }

            $user = $this->moduleUtil->createUser($request);
            if (! $user instanceof User) {
                throw new \Exception('Assinatura ou cota de usuários esgotada.');
            }

            event(new UserCreatedOrModified($user, 'added'));

            $output = ['success' => 1,
                'msg' => __('user.user_added'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $user = null;

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        if ($json) {
            return response()->json([
                'success' => (bool) $output['success'],
                'msg' => $output['success'] ? 'Usuário cadastrado.' : 'Não foi possível cadastrar o usuário.',
                'id' => $user ? (int) $user->id : null,
            ], $output['success'] ? 200 : 500);
        }

        return redirect('users')->with('status', $output);
    }

    /**
     * JSON: a ficha do usuário (o que o drawer de detalhe mostra além da linha da lista).
     * Sem JSON: a URL antiga abre a tela com o drawer do usuário.
     */
    public function show($id)
    {
        if (! auth()->user()->can('user.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');

        $user = User::where('business_id', $business_id)->findOrFail($id);

        if (! request()->wantsJson()) {
            return redirect('/users?usuario='.(int) $user->id);
        }

        [$vendas, $os] = $this->contagemNoNome($business_id, (int) $user->id);
        /** @var string|array<int, int|string> $locais o docblock do User diz string; vem array quando não é 'all' */
        $locais = $user->permitted_locations($business_id);
        $nomesLojas = is_array($locais)
            ? BusinessLocation::where('business_id', $business_id)->whereIn('id', $locais)->pluck('name')->all()
            : [];

        $atividade = Activity::forSubject($user)
            ->with('causer')
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (Activity $a) => [
                'quando' => optional($a->created_at)->format('d/m/Y H:i'),
                'acao' => self::ACOES[$a->description] ?? $a->description,
                'por' => optional($a->causer)->user_full_name,
            ])
            ->values()
            ->all();

        return response()->json([
            'desde' => optional($user->created_at)->format('d/m/Y'),
            'lojas' => $locais === 'all' ? 'Todas as lojas' : (empty($nomesLojas) ? 'Nenhuma loja' : implode(', ', $nomesLojas)),
            'contato' => $user->contact_number,
            'comissao' => $user->getAttribute('cmmsn_percent') !== null ? (float) $user->getAttribute('cmmsn_percent') : null,
            'vendas' => $vendas,
            'os' => $os,
            'atividade' => $atividade,
        ]);
    }

    private const ACOES = [
        'added' => 'Cadastrado', 'edited' => 'Editado', 'deleted' => 'Excluído',
        'login' => 'Entrou no sistema', 'logout' => 'Saiu do sistema',
    ];

    /**
     * JSON: dados + opções do formulário de edição. Sem JSON: a URL antiga abre o drawer de edição.
     */
    public function edit($id)
    {
        if (! auth()->user()->can('user.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');
        $user = User::where('business_id', $business_id)
                    ->with(['contactAccess', 'roles'])
                    ->findOrFail($id);

        if (! request()->wantsJson()) {
            return redirect('/users?editar='.(int) $user->id);
        }

        // Com a Ficha das pessoas ligada, quem abre o salário de outra pessoa fica anotado.
        if ($this->anotaSalario($business_id) && ! $this->escondeSalario($business_id) && $this->rhAtivo($business_id) && (int) $user->id !== (int) auth()->id()) {
            app(\App\Services\Gestao\Pessoas::class)->anotarLeitura(auth()->user(), (int) $user->id, 'salario');
        }

        return response()->json([
            'usuario' => $this->dadosDoFormulario($business_id, $user),
            'opcoes' => $this->opcoesDoFormulario($business_id, $user),
        ]);
    }

    /**
     * Atualiza SÓ o que veio no corpo (thread sistema/playbook/11). O update antigo zerava todo
     * campo que não chegasse — login, contatos, PIN, comissão — e o afterModelSaved do Essentials
     * zerava o RH. Campo ausente agora fica como está; para tirar o login, mande allow_login=0.
     */
    public function update(Request $request, $id)
    {
        //Disable in demo
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        if (! auth()->user()->can('user.update')) {
            abort(403, 'Unauthorized action.');
        }

        $negocio = (int) request()->session()->get('user.business_id');
        $editado = User::where('business_id', $negocio)->findOrFail($id);
        $json = $request->wantsJson();
        if ($this->foraDoFormato($request)) {
            return $this->recusar($json, 'Os dados vieram fora do formato.');
        }
        if ($json && ($erro = $this->erroDeValidacao($request, $editado))) {
            return response()->json(['success' => false, 'msg' => $erro], 422);
        }
        if ($motivo = $this->recusaDaSenha($request, $editado, $negocio)) {
            return $this->recusar($json, $motivo);
        }
        if ($request->exists('role')) {
            $this->recusarFuncaoDeFora($negocio, $request->input('role'), $editado);
        }
        $ganhaLogin = ! $editado->allow_login && $request->exists('allow_login') && $this->ligado($request->input('allow_login'));
        if ($ganhaLogin && ! $this->moduleUtil->isQuotaAvailable('users', $negocio)) {
            return $this->recusar($json, 'O plano da empresa não permite mais usuários.');
        }
        if ($motivo = $this->motivoParaNaoSalvar($request, $editado, $negocio)) {
            return $this->recusar($json, $motivo);
        }
        $this->filtrarContatosDoNegocio($negocio, $request);
        $this->moduleUtil->recusarIdDeFora($negocio, 'business_locations', $request->input('location_permissions'));

        try {
            $user_data = [];
            foreach (self::CAMPOS_TEXTO as $campo) {
                if ($request->exists($campo)) {
                    $user_data[$campo] = $request->input($campo);
                }
            }

            if ($request->exists('is_active')) {
                $user_data['status'] = $this->ligado($request->input('is_active')) ? 'active' : 'inactive';
            }
            if ($request->exists('is_enable_service_staff_pin')) {
                $user_data['is_enable_service_staff_pin'] = $this->ligado($request->input('is_enable_service_staff_pin'));
            }
            if ($request->exists('selected_contacts')) {
                $user_data['selected_contacts'] = $this->ligado($request->input('selected_contacts')) ? 1 : 0;
            }

            $login = (int) $editado->allow_login;
            if ($request->exists('allow_login')) {
                $login = $this->ligado($request->input('allow_login')) ? 1 : 0;
                $user_data['allow_login'] = $login;
                if (! $login) {
                    $user_data['username'] = null;
                    $user_data['password'] = null;
                }
            }

            if (! empty($request->input('password')) && $login) {
                $user_data['password'] = Hash::make($request->input('password'));
            }

            if (! empty($request->input('service_staff_pin'))) {
                $user_data['service_staff_pin'] = $request->input('service_staff_pin');
            }

            if ($request->exists('cmmsn_percent')) {
                $user_data['cmmsn_percent'] = $this->paraNumero($request->input('cmmsn_percent')) ?? 0;
            }
            if ($request->exists('max_sales_discount_percent')) {
                $user_data['max_sales_discount_percent'] = $this->paraNumero($request->input('max_sales_discount_percent'));
            }
            if ($request->exists('dob')) {
                $user_data['dob'] = ! empty($request->input('dob')) ? $this->paraData($request->input('dob')) : null;
            }
            if ($request->exists('bank_details')) {
                $user_data['bank_details'] = ! empty($request->input('bank_details')) ? json_encode($request->input('bank_details')) : null;
            }

            DB::beginTransaction();

            if ($login && $request->exists('username')) {
                $user_data['username'] = $request->input('username');
                if (blank($user_data['username'])) {
                    $ref_count = $this->moduleUtil->setAndGetReferenceCount('username');
                    $user_data['username'] = $this->moduleUtil->generateReferenceNumber('username', $ref_count);
                }

                $username_ext = $this->moduleUtil->getUsernameExtension();
                if (! empty($username_ext) && ! str_ends_with($user_data['username'], $username_ext)) {
                    $user_data['username'] .= $username_ext;
                }
            }

            $user = User::where('business_id', $negocio)->findOrFail($id);
            $perdeOAcesso = ($user_data['status'] ?? 'active') !== 'active'
                || ! ($user_data['allow_login'] ?? 1)
                || ($request->exists('role') && (int) $request->input('role') !== (int) optional($user->roles->first())->id);
            if ($perdeOAcesso && ($motivo = $this->protecao()->ultimoAdministrador($user, $negocio))) {
                throw new \Exception($motivo);
            }
            $registro = app(RegistroDeAcesso::class);
            $acessoAntes = $registro->daPessoa($user);
            $user->update($user_data);
            if (! empty($user_data['password'])) {
                app(TrocaDeSenha::class)->depois($user);
            }

            if ($request->exists('role')) {
                $role_id = $request->input('role');
                $user_role = $user->roles->first();
                $previous_role = ! empty($user_role->id) ? $user_role->id : 0;
                if ($previous_role != $role_id) {
                    $is_admin = $this->moduleUtil->is_admin($user);
                    $all_admins = $this->getAdmins();
                    //If only one admin then can not change role
                    if ($is_admin && count($all_admins) <= 1) {
                        throw new \Exception(__('lang_v1.cannot_change_role'));
                    }
                    if (! empty($previous_role)) {
                        $user->removeRole($user_role->name);
                    }

                    $role = Role::findOrFail($role_id);
                    $user->assignRole($role->name);
                }
            }

            if ($request->exists('access_all_locations') || $request->exists('location_permissions')) {
                /** @var string|array<int, int|string> $antes */
                $antes = $user->permitted_locations($negocio);
                $this->moduleUtil->giveLocationPermissions($user, $request);
                // O giveLocationPermissions não revoga nada quando a lista nova vem vazia.
                if (is_array($antes) && empty($request->input('location_permissions'))
                    && $request->input('access_all_locations') !== 'access_all_locations') {
                    $user->revokePermissionTo(array_map(fn ($l) => 'location.'.$l, $antes));
                }
            }

            if ($request->exists('selected_contacts')) {
                $contact_ids = $user_data['selected_contacts'] == 1 ? (array) $request->get('selected_contact_ids', []) : [];
                $user->contactAccess()->sync($contact_ids);
            }

            $this->preservarCamposDeModulo($user, $request);
            $salario = $editado->getAttribute('essentials_salary');
            $this->moduleUtil->getModuleData('afterModelSaved', ['event' => 'user_saved', 'model_instance' => $user]);
            if ($this->anotaSalario($negocio)) {
                app(\App\Services\Gestao\Pessoas::class)->salarioMudou(auth()->user(), (int) $user->id, (float) $salario, (float) DB::table('users')->where('business_id', $negocio)->where('id', $user->id)->value('essentials_salary'));
            }

            $this->moduleUtil->activityLog($user, 'edited', null, ['name' => $user->user_full_name]);
            $registro->mudou($user, 'acesso_alterado', $acessoAntes, $registro->daPessoa($user), $negocio);

            event(new UserCreatedOrModified($user, 'updated'));

            $output = ['success' => 1,
                'msg' => __('user.user_update_success'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        if ($json) {
            return response()->json([
                'success' => (bool) $output['success'],
                'msg' => $output['success'] ? 'Usuário salvo.' : $output['msg'],
                'id' => (int) $id,
            ], $output['success'] ? 200 : 422);
        }

        return redirect('users')->with('status', $output);
    }

    private function protecao(): ProtecaoDeConta
    {
        return app(ProtecaoDeConta::class);
    }

    /** Campo de texto que chega como lista, ou lista de lojas e contatos com lista dentro. */
    private function foraDoFormato(Request $request): bool
    {
        foreach ([...self::CAMPOS_TEXTO, 'username', 'password', 'role', 'dob', 'service_staff_pin', 'cmmsn_percent', 'max_sales_discount_percent', 'is_active', 'allow_login'] as $campo) {
            if (is_array($request->input($campo))) {
                return true;
            }
        }
        foreach (['location_permissions', 'selected_contact_ids'] as $lista) {
            if ($request->filled($lista) && (! is_array($request->input($lista)) || array_filter($request->input($lista), 'is_array') !== [])) {
                return true;
            }
        }

        return false;
    }

    private function recusar(bool $json, string $motivo)
    {
        return $json
            ? response()->json(['success' => false, 'msg' => $motivo], 422)
            : redirect('users')->with('status', ['success' => 0, 'msg' => $motivo]);
    }

    /**
     * O que mexe no acesso (senha, e-mail, usuário, login, situação, PIN, função e lojas) passa pela
     * ProtecaoDeConta. O resto do cadastro segue livre para quem edita usuários, e o formulário
     * inteiro pode voltar igual: só conta o que mudou.
     */
    private function motivoParaNaoSalvar(Request $request, User $editado, int $negocio): ?string
    {
        $autor = auth()->user();
        $protecao = $this->protecao();

        $mudou = $request->filled('password') || $request->filled('service_staff_pin')
            || ($request->exists('email') && (string) $request->input('email') !== (string) $editado->email)
            || ($request->exists('username') && $editado->allow_login && ! $this->mesmoUsuario($editado, $request->input('username')))
            || ($request->exists('is_active') && $this->ligado($request->input('is_active')) !== ($editado->status === 'active'))
            || ($request->exists('allow_login') && $this->ligado($request->input('allow_login')) !== (bool) $editado->allow_login)
            || ($request->exists('role') && (int) $request->input('role') !== (int) optional($editado->roles->first())->id);
        if ($mudou && ($motivo = $protecao->mexerNoAcesso($autor, $editado, $negocio))) {
            return $motivo;
        }

        if ((int) $autor->id === (int) $editado->id && ! $protecao->administra($autor, $negocio)
            && app(RegrasDaEmpresa::class)->vale('proprio_limite', $negocio) && $this->aumentaOProprioLimite($request, $editado)) {
            return 'Peça a um administrador da empresa para aumentar o seu limite de desconto ou a sua comissão.';
        }

        if ($request->exists('role') && ($motivo = $protecao->darFuncao($autor, $editado, (int) $request->input('role'), $negocio))) {
            return $motivo;
        }

        $lojas = in_array($request->input('access_all_locations'), ['access_all_locations', 1, '1', true], true)
            ? ['access_all_locations']
            : array_map(fn ($l) => is_numeric($l) ? 'location.'.$l : (string) $l, (array) $request->input('location_permissions', []));

        return $protecao->ampliarLojas($autor, $editado, $lojas, $negocio);
    }

    /** O formulário pode mandar o usuário inteiro ou sem o final da empresa. */
    private function mesmoUsuario(User $editado, mixed $enviado): bool
    {
        $enviado = mb_strtolower((string) $enviado);

        return $enviado !== '' && in_array(mb_strtolower((string) $editado->username), [$enviado, $enviado.mb_strtolower((string) $this->moduleUtil->getUsernameExtension())], true);
    }

    private function aumentaOProprioLimite(Request $request, User $editado): bool
    {
        $teto = $editado->getAttribute('max_sales_discount_percent');
        $novo = $this->paraNumero($request->input('max_sales_discount_percent'));

        return ($request->exists('max_sales_discount_percent') && $teto !== null && ($novo === null || (float) $novo > (float) $teto))
            || ($request->exists('cmmsn_percent') && (float) ($this->paraNumero($request->input('cmmsn_percent')) ?? 0) > (float) $editado->getAttribute('cmmsn_percent'));
    }

    /** Campos de texto que o update grava como vierem. */
    private const CAMPOS_TEXTO = ['surname', 'first_name', 'last_name', 'email', 'marital_status',
        'blood_group', 'contact_number', 'fb_link', 'twitter_link', 'social_media_1',
        'social_media_2', 'permanent_address', 'current_address',
        'guardian_name', 'custom_field_1', 'custom_field_2',
        'custom_field_3', 'custom_field_4', 'id_proof_name', 'id_proof_number', 'gender', 'family_number', 'alt_number'];

    /** Campos que o afterModelSaved do Essentials sobrescreve com o que vier (ou null). */
    private const CAMPOS_RH = ['essentials_department_id', 'essentials_designation_id', 'essentials_salary',
        'essentials_pay_period', 'essentials_pay_cycle', 'location_id'];

    /**
     * O afterModelSaved do Essentials grava request()->input() direto: campo de RH que não veio
     * no corpo vira null e os componentes de pagamento somem. Completa o corpo com o valor atual.
     */
    private function preservarCamposDeModulo(User $user, Request $request): void
    {
        if (! Schema::hasColumn('users', 'essentials_department_id')) {
            return;
        }

        $faltando = [];
        foreach (self::CAMPOS_RH as $campo) {
            if (! $request->exists($campo) || ($campo === 'essentials_salary' && $this->escondeSalario((int) $user->business_id))) {
                $faltando[$campo] = $user->getAttribute($campo);
            }
        }
        if (! $request->exists('pay_components') && class_exists(\Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction::class)) {
            $faltando['pay_components'] = \Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction::where('user_id', $user->id)
                ->pluck('allowance_deduction_id')->all();
        }
        if ($faltando) {
            $request->merge($faltando);
            request()->merge($faltando);
        }
    }

    /** "active", "1", 1, true, "on", "true" → ligado. */
    private function ligado($valor): bool
    {
        return in_array($valor, ['active', '1', 1, true, 'on', 'true'], true);
    }

    /** "2,50" (pt-BR, num_uf) ou "2.5"/2.5 (JSON do drawer) → 2.5. Vazio → null. */
    private function paraNumero($valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_int($valor) || is_float($valor) || preg_match('/^-?\d+(\.\d+)?$/', (string) $valor)) {
            return (float) $valor;
        }

        return (float) $this->moduleUtil->num_uf($valor);
    }

    /** "2026-12-01" (input date do drawer) passa direto; o formato da empresa vai pelo uf_date. */
    private function paraData(string $valor): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : $this->moduleUtil->uf_date($valor);
    }

    /** Senha escolhida por quem cuida dos usuários segue a mesma regra da que a pessoa escolhe. */
    private function recusaDaSenha(Request $request, ?User $editado, int $negocio): ?string
    {
        $login = $request->exists('allow_login') ? $this->ligado($request->input('allow_login')) : (bool) $editado?->allow_login;
        if (! $login || ! $request->filled('password')) {
            return null;
        }
        $pessoa = $editado ?? (new User)->forceFill(['business_id' => $negocio, 'username' => $request->input('username'), 'email' => $request->input('email')]);

        return app(TrocaDeSenha::class)->recusaPara($pessoa, $request->input('password'));
    }

    /**
     * Validação do drawer (só nos pedidos JSON). Devolve a primeira mensagem ou null.
     * No update cada regra só vale para o campo que veio.
     */
    private function erroDeValidacao(Request $request, ?User $editado): ?string
    {
        $novo = $editado === null;
        $req = $novo ? 'required' : 'sometimes|required';
        $loginLigado = $request->exists('allow_login') ? $this->ligado($request->input('allow_login')) : (bool) optional($editado)->allow_login;
        $ganhaLogin = $loginLigado && ($novo || ! $editado->allow_login);

        $v = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'first_name' => $req.'|string|max:255',
            'email' => $req.'|email|max:255',
            'role' => $req,
            'password' => ($ganhaLogin ? 'required' : 'nullable').'|string|min:'.TrocaDeSenha::MINIMO.'|confirmed',
            'username' => 'nullable|string|min:5|max:100',
            'cmmsn_percent' => 'nullable',
        ], [
            'first_name.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'O e-mail não é válido.',
            'role.required' => 'Escolha a função.',
            'password.required' => 'Defina a senha de quem vai entrar no sistema.',
            'password.min' => TrocaDeSenha::recusa(),
            'password.confirmed' => 'A confirmação não bate com a senha.',
            'username.min' => 'O usuário precisa de pelo menos 5 caracteres.',
        ]);
        if ($v->fails()) {
            return $v->errors()->first();
        }

        if ($request->filled('email')) {
            $existe = User::where('email', $request->input('email'))
                ->when($editado, fn ($q) => $q->where('id', '!=', $editado->id))
                ->exists();
            if ($existe) {
                return 'Já existe um usuário com este e-mail.';
            }
        }

        if ($loginLigado && $request->filled('username')) {
            $usuario = $request->input('username');
            $ext = (string) $this->moduleUtil->getUsernameExtension();
            if ($ext !== '' && ! str_ends_with($usuario, $ext)) {
                $usuario .= $ext;
            }
            $existe = NomeReservado::e($usuario) && $usuario !== optional($editado)->username
                || User::where('username', $usuario)
                    ->when($editado, fn ($q) => $q->where('id', '!=', $editado->id))
                    ->exists();
            if ($existe) {
                return NomeReservado::recusa();
            }
        }

        if ($editado && (int) $editado->id === (int) auth()->id() && $request->exists('is_active') && ! $this->ligado($request->input('is_active'))) {
            return 'Você não pode desativar a sua própria conta.';
        }

        return null;
    }

    /**
     * O que o formulário do drawer precisa para montar os campos.
     *
     * @return array<string, mixed>
     */
    private function opcoesDoFormulario(int $business_id, ?User $user = null): array
    {
        $rotulos = json_decode((string) session('business.custom_labels'), true)['user'] ?? [];
        $paraLista = fn ($itens) => collect($itens)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()->all();

        $rh = null;
        if ($this->rhAtivo($business_id)) {
            $rh = [
                'departamentos' => $paraLista(\App\Category::forDropdown($business_id, 'hrm_department')),
                'cargos' => $paraLista(\App\Category::forDropdown($business_id, 'hrm_designation')),
                'locais' => $paraLista(BusinessLocation::forDropdown($business_id, false, [], true, false)),
                'componentes' => $paraLista(\Modules\Essentials\Entities\EssentialsAllowanceAndDeduction::forDropdown($business_id)),
                'salario_oculto' => $this->escondeSalario($business_id),
            ];
        }

        return [
            'funcoes' => $paraLista($this->getRolesArray($business_id)),
            'lojas' => BusinessLocation::where('business_id', $business_id)
                ->orderBy('name')
                ->get(['id', 'name', 'location_id'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => $l->name.($l->location_id ? " ({$l->location_id})" : '')])
                ->values()
                ->all(),
            'sufixo_usuario' => (string) $this->moduleUtil->getUsernameExtension(),
            'rotulos' => [
                'custom_field_1' => $rotulos['custom_field_1'] ?? 'Campo personalizado 1',
                'custom_field_2' => $rotulos['custom_field_2'] ?? 'Campo personalizado 2',
                'custom_field_3' => $rotulos['custom_field_3'] ?? 'Campo personalizado 3',
                'custom_field_4' => $rotulos['custom_field_4'] ?? 'Campo personalizado 4',
            ],
            'rh' => $rh,
        ];
    }

    /**
     * Com a Ficha das pessoas ligada, o salário só aparece e só muda por quem vê a folha. Nas outras
     * empresas o cadastro continua como está.
     */
    private function escondeSalario(int $business_id): bool
    {
        return ! auth()->user()->can('essentials.view_all_payroll') && $this->anotaSalario($business_id);
    }

    /** A empresa ligou a Ficha das pessoas: o salário tem dono, histórico e registro de quem viu. */
    private function anotaSalario(int $business_id): bool
    {
        return Schema::hasColumn('users', 'essentials_salary') && app(\App\Services\Gestao\FuncoesDaGestao::class)->ligada($business_id, 'pessoas');
    }

    private function rhAtivo(int $business_id): bool
    {
        return $this->moduleUtil->isModuleInstalled('Essentials')
            && class_exists(\Modules\Essentials\Entities\EssentialsAllowanceAndDeduction::class)
            && (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'essentials_module'));
    }

    /**
     * O usuário no formato do formulário do drawer. Os textos levam o nome do campo do corpo
     * (`campos`), para o drawer devolver igual.
     *
     * @return array<string, mixed>
     */
    private function dadosDoFormulario(int $business_id, User $u): array
    {
        $campos = [];
        foreach (self::CAMPOS_TEXTO as $c) {
            $campos[$c] = (string) ($u->{$c} ?? '');
        }
        $campos['dob'] = $u->dob ? \Carbon\Carbon::parse($u->dob)->format('Y-m-d') : '';
        $comissao = $u->getAttribute('cmmsn_percent');
        $campos['cmmsn_percent'] = $comissao !== null ? rtrim(rtrim(number_format((float) $comissao, 2, '.', ''), '0'), '.') : '';
        $desconto = $u->getAttribute('max_sales_discount_percent');
        $campos['max_sales_discount_percent'] = $desconto !== null ? rtrim(rtrim(number_format((float) $desconto, 2, '.', ''), '0'), '.') : '';

        $banco = json_decode((string) $u->bank_details, true) ?: [];
        foreach (['account_holder_name', 'account_number', 'bank_name', 'bank_code', 'branch', 'tax_payer_id'] as $c) {
            $campos['bank_details.'.$c] = (string) ($banco[$c] ?? '');
        }

        $rh = null;
        if ($this->rhAtivo($business_id)) {
            $rh = [
                'essentials_department_id' => (string) ($u->getAttribute('essentials_department_id') ?? ''),
                'essentials_designation_id' => (string) ($u->getAttribute('essentials_designation_id') ?? ''),
                'location_id' => (string) ($u->getAttribute('location_id') ?? ''),
                'essentials_salary' => $u->getAttribute('essentials_salary') !== null && ! $this->escondeSalario($business_id) ? (string) (float) $u->getAttribute('essentials_salary') : '',
                'essentials_pay_period' => (string) ($u->getAttribute('essentials_pay_period') ?? ''),
                'pay_components' => \Modules\Essentials\Entities\EssentialsUserAllowancesAndDeduction::where('user_id', $u->id)
                    ->pluck('allowance_deduction_id')->map(fn ($i) => (int) $i)->all(),
            ];
        }

        /** @var string|array<int, int|string> $locais */
        $locais = $u->permitted_locations($business_id);

        return [
            'id' => (int) $u->id,
            'campos' => $campos,
            'ativo' => $u->status === 'active',
            'login' => (bool) $u->allow_login,
            'usuario' => $u->username,
            'funcao_id' => ($papel = $u->roles->first()) ? (int) $papel->getKey() : null,
            'todas_lojas' => $locais === 'all',
            'lojas' => is_array($locais) ? array_map('intval', $locais) : [],
            'pin_ativo' => (bool) $u->is_enable_service_staff_pin,
            'contatos_selecionados' => (bool) $u->selected_contacts,
            'contatos' => $u->contactAccess->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) ($c->name ?: $c->supplier_business_name)])->values()->all(),
            'rh' => $rh,
            'voce' => (int) $u->id === (int) auth()->id(),
        ];
    }
    private function getAdmins()
    {
        $business_id = request()->session()->get('user.business_id');
        $admins = User::role('Admin#'.$business_id)->get();

        return $admins;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response|\Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        //Disable in demo
        $notAllowed = $this->moduleUtil->notAllowedInDemo();
        if (! empty($notAllowed)) {
            return $notAllowed;
        }

        if (! auth()->user()->can('user.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');

                $user = User::where('business_id', $business_id)
                    ->findOrFail($id);

                $motivo = $this->motivoVinculoQueImpedeExclusao((int) $business_id, (int) $user->id);
                if ($motivo !== null) {
                    return response()->json(['success' => false, 'msg' => $motivo], 422);
                }

                $motivo = $this->protecao()->mexerNoAcesso(auth()->user(), $user, (int) $business_id)
                    ?? DB::transaction(function () use ($user, $business_id) {
                        if ($motivo = $this->protecao()->ultimoAdministrador($user, (int) $business_id)) {
                            return $motivo;
                        }
                        $this->moduleUtil->activityLog($user, 'deleted', null, ['name' => $user->user_full_name, 'id' => $user->id]);
                        $user->delete();

                        return null;
                    });
                if ($motivo !== null) {
                    return response()->json(['success' => false, 'msg' => $motivo], 422);
                }
                event(new UserCreatedOrModified($user, 'deleted'));

                $output = ['success' => true,
                    'msg' => __('user.user_delete_success'),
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
     * Vendas e OS "no nome" do usuário (criador, vendedor ou comissionado), só do negócio da sessão.
     *
     * @return array{0: int, 1: int}
     */
    private function contagemNoNome(int $business_id, int $user_id): array
    {
        $vendas = DB::table('transactions')
            ->where('business_id', $business_id)
            ->where('type', 'sell')
            ->where(function ($q) use ($user_id) {
                $q->where('created_by', $user_id)
                    ->orWhere('res_waiter_id', $user_id)
                    ->orWhere('commission_agent', $user_id);
            })
            ->count();

        // A OS só existe com o módulo Repair instalado.
        $os = Schema::hasTable('repair_job_sheets')
            ? DB::table('repair_job_sheets')
                ->where('business_id', $business_id)
                ->where('created_by', $user_id)
                ->count()
            : 0;

        return [$vendas, $os];
    }

    /**
     * Thread sistema/playbook/10 — decisão [W] 2026-10-07 (D-USU-NOME): conta como venda/OS
     * "no nome" do usuário quem CRIOU a venda ou a OS (`transactions.created_by`,
     * `repair_job_sheets.created_by`), o VENDEDOR da venda (`transactions.res_waiter_id`) e o
     * COMISSIONADO (`transactions.commission_agent`). Havendo qualquer um, a exclusão é recusada
     * com o motivo em PT-BR. Tier 0: só conta registros do negócio da sessão.
     * Devolve null quando não há vínculo.
     */
    private function motivoVinculoQueImpedeExclusao(int $business_id, int $user_id): ?string
    {
        [$vendas, $os] = $this->contagemNoNome($business_id, $user_id);

        if ($vendas === 0 && $os === 0) {
            return null;
        }

        $partes = [];
        if ($vendas > 0) {
            $partes[] = $vendas === 1 ? '1 venda' : "{$vendas} vendas";
        }
        if ($os > 0) {
            $partes[] = $os === 1 ? '1 OS' : "{$os} OS";
        }

        return 'Não é possível excluir: este usuário tem '.implode(' e ', $partes)
            .' no nome (criador, vendedor ou comissionado). Desative o usuário em vez de excluir.';
    }

    /**
     * Tier 0: a função escolhida tem de ser uma das que a tela oferece a quem está logado
     * (`getRolesArray`: só do negócio da sessão, sem o Admin para quem não é admin).
     * Manter a função atual do usuário editado continua permitido — é o caso de quem não é
     * admin salvar um usuário Admin sem mexer na função.
     * Recusa ANTES de gravar: o createUser() cria o usuário e só depois busca a função.
     */
    private function recusarFuncaoDeFora(int $business_id, $role_id, ?User $editado = null): void
    {
        $permitidas = array_map('intval', array_keys($this->getRolesArray($business_id)));
        $atual = $editado ? (int) optional($editado->roles->first())->id : 0;

        if (! in_array((int) $role_id, $permitidas, true) && ! ($atual && (int) $role_id === $atual)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Tier 0: "contatos permitidos" só aceita contato do negócio da sessão; id de outra empresa sai
     * do corpo antes do sync() do store/update.
     */
    private function filtrarContatosDoNegocio(int $business_id, Request $request): void
    {
        $ids = (array) $request->input('selected_contact_ids', []);
        if (empty($ids)) {
            return;
        }

        $request->merge(['selected_contact_ids' => \App\Contact::where('business_id', $business_id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all()]);
    }

    /**
     * Retrives roles array (Hides admin role from non admin users)
     *
     * @param  int  $business_id
     * @return array $roles
     */
    private function getRolesArray($business_id)
    {
        $roles_array = Role::where('business_id', $business_id)->get()->pluck('name', 'id');
        $roles = [];

        $is_admin = $this->moduleUtil->is_admin(auth()->user(), $business_id);

        foreach ($roles_array as $key => $value) {
            if (! $is_admin && $value == 'Admin#'.$business_id) {
                continue;
            }
            $roles[$key] = str_replace('#'.$business_id, '', $value);
        }

        return $roles;
    }

    /**
     * Signes in from user id
     *
     * @param  int  $id
     */
    public function signInAsUser($id)
    {
        if (! auth()->user()->can('superadmin')) {
            // Quem não é superadmin só usa esta rota para VOLTAR à conta de origem (previous_user_id):
            // qualquer outro id seria entrar como um terceiro sem ser superadmin.
            if (empty(session('previous_user_id')) || (int) $id !== (int) session('previous_user_id')) {
                abort(403, 'Unauthorized action.');
            }
        }

        $user_id = auth()->user()->id;
        $username = auth()->user()->username;

        // C1-10 (ADR 0305/0308): superadmin entrando como usuário de OUTRA empresa deixa registro no
        // painel de acessos (/suporte/log). Só a volta para a conta de origem (previous_user_id) não conta.
        $alvo = User::find($id);
        if ($alvo !== null && auth()->user()->can('superadmin') && (int) $id !== (int) session('previous_user_id')
            && (int) $alvo->business_id !== (int) auth()->user()->business_id) {
            if (app(\App\Services\Acesso\LiberacaoDoSuporte::class)->fechada((int) $alvo->business_id)) {
                abort(403, 'Esta empresa autoriza cada entrada do suporte. Peça ao administrador dela que libere em Segurança, na aba Suporte.');
            }
            $motivo = request()->validate(['motivo' => 'required|string|min:3|max:200'], ['motivo.*' => 'Escreva o motivo do acesso.'])['motivo'];
            app(\App\Services\Support\SupportAuditService::class)->recordImpersonation(
                auth()->user(), (int) $alvo->business_id, (int) $alvo->id,
                request()->path(), request()->ip(), substr((string) request()->userAgent(), 0, 255), $motivo,
            );
        }

        $eraSuperadmin = auth()->user()->can('superadmin');
        session()->flush();

        if (request()->has('save_current')) {
            session(['previous_user_id' => $user_id, 'previous_username' => $username]);
        }
        // Marca SEMPRE que a conta foi aberta pela plataforma (com ou sem save_current): troca de
        // associação/empresa e aceite de convite ficam barrados nesta sessão (EmpresasDoProfissional).
        if ($eraSuperadmin && (int) $id !== (int) $user_id) {
            session(['acesso_plataforma_por' => (int) $user_id, 'acesso_plataforma_desde' => now()->getTimestamp()]);
        }

        Auth::loginUsingId($id);

        return redirect()->route('home');
    }
}

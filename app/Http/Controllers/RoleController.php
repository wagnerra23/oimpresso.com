<?php

namespace App\Http\Controllers;

use App\SellingPriceGroup;
use App\Services\Acesso\ConflitosDeFuncao;
use App\Services\Acesso\ModelosDeFuncao;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegistroDeAcesso;
use App\User;
use App\Utils\FormularioDeFuncao;
use App\Utils\ModuleUtil;
use App\Utils\PermissionCatalog;
use DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\View\View|\Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('roles.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o
        // partial reload da prop adiada caía no JSON do DataTables (RUNBOOK-funcoes §9).
        if (request()->ajax() && ! request()->inertia()) {

            $roles = Role::where('business_id', $business_id)
                        ->select(['name', 'id', 'is_default', 'business_id']);

            return DataTables::of($roles)
                ->addColumn('action', function ($row) {
                    if (! $row->is_default || $row->name == 'Cashier#'.$row->business_id) {
                        $action = '';
                        if (auth()->user()->can('roles.update')) {
                            $action .= '<a href="'.action([\App\Http\Controllers\RoleController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</a>';
                        }
                        if (auth()->user()->can('roles.delete')) {
                            $action .= '&nbsp
                                <button data-href="'.action([\App\Http\Controllers\RoleController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_role_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';
                        }

                        return $action;
                    } else {
                        return '';
                    }
                })
                ->editColumn('name', function ($row) use ($business_id) {
                    $role_name = str_replace('#'.$business_id, '', $row->name);
                    if (in_array($role_name, ['Admin', 'Cashier'])) {
                        $role_name = __('lang_v1.'.$role_name);
                    }

                    return $role_name;
                })
                ->removeColumn('id')
                ->removeColumn('is_default')
                ->removeColumn('business_id')
                ->rawColumns([1])
                ->make(false);
        }

        // F5 (2026-12-17): a Blade `role.index` saiu; a lista é só React para todas as empresas.
        $user = auth()->user();

        return Inertia::render('Funcoes/Index', [
            'funcoes' => Inertia::defer(fn () => $this->funcoesDoNegocio((int) $business_id)),
            // Drawer de cadastrar/editar (F3-2): só vem no partial reload que o abre, com
            // `?funcao=<id>` ou `?funcao=nova`. Fora dele nem é calculado.
            'editor' => Inertia::optional(fn () => $this->editorDaFuncao((int) $business_id, (string) request('funcao', ''))),
            'pode' => [
                'criar' => $user->can('roles.create'),
                'editar' => $user->can('roles.update'),
                'excluir' => $user->can('roles.delete'),
            ],
        ]);
    }

    /**
     * Papéis do negócio da sessão, no shape da tela React — mesmo nome e mesma regra de
     * "padrão sem editar/excluir" do ramo DataTable acima. `usuarios` conta pela pivot do Spatie,
     * restrita aos ids deste negócio (o Role não tem global scope).
     *
     * @return array<int, array<string, mixed>>
     */
    private function funcoesDoNegocio(int $business_id): array
    {
        $papeis = Role::where('business_id', $business_id)->orderBy('name')->get(['id', 'name', 'is_default']);

        $usuarios = DB::table('model_has_roles')
            ->whereIn('role_id', $papeis->pluck('id'))
            ->where('model_type', User::class)
            ->groupBy('role_id')
            ->selectRaw('role_id, COUNT(*) as total')
            ->pluck('total', 'role_id');

        return $papeis->map(function (Role $r) use ($business_id, $usuarios) {
            $nome = str_replace('#'.$business_id, '', $r->name);

            return [
                'id' => $r->id,
                'nome' => in_array($nome, ['Admin', 'Cashier']) ? __('lang_v1.'.$nome) : $nome,
                'padrao' => (bool) $r->is_default,
                'editavel' => ! $r->is_default || $r->name == 'Cashier#'.$business_id,
                'usuarios' => (int) ($usuarios[$r->id] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * O que o drawer de Funções desenha: os controles que a Blade `role/create|edit` renderiza para
     * este negócio, em blocos (ver App\Utils\FormularioDeFuncao). Mesmas permissões e mesmo filtro
     * de negócio de `create()`/`edit()`; a diferença é que papel de outro negócio dá 404 aqui, em
     * vez do erro do `find()` nulo que o `edit()` ainda tem (achado 1 da _saida-02, PR próprio).
     *
     * @return array<string, mixed>
     */
    private function editorDaFuncao(int $business_id, string $funcao): array
    {
        if ($funcao === 'nova') {
            if (! auth()->user()->can('roles.create')) {
                abort(403, 'Unauthorized action.');
            }

            $html = $this->create()->render();

            return ['id' => null, 'modelos' => ModelosDeFuncao::todos()] + FormularioDeFuncao::extrair($html, 'role_add_form');
        }

        // Copiar: formulário de função nova com as caixas da original marcadas. Só grava ao salvar.
        if (preg_match('/^copia-(\d+)$/', $funcao, $m) === 1) {
            if (! auth()->user()->can('roles.create')) {
                abort(403, 'Unauthorized action.');
            }
            $original = Role::where('business_id', $business_id)->with('permissions')->findOrFail((int) $m[1]);
            abort_if($original->name === 'Admin#'.$business_id, 403, 'A função de administrador não se copia.');
            $editor = FormularioDeFuncao::extrair($this->create()->render(), 'role_add_form');
            $tem = $original->permissions->pluck('name')->all();
            foreach ($editor['grupos'] as &$grupo) {
                foreach ($grupo['itens'] as &$item) {
                    $item['marcado'] = $item['campo'] === 'is_service_staff'
                        ? (bool) $original->getAttribute('is_service_staff')
                        : in_array($item['valor'], $tem, true);
                }
                unset($item);
            }
            unset($grupo);
            $editor['nome'] = str_replace('#'.$business_id, '', $original->name).' (cópia)';

            return ['id' => null] + $editor;
        }

        if (! auth()->user()->can('roles.update')) {
            abort(403, 'Unauthorized action.');
        }

        $role = Role::where('business_id', $business_id)->findOrFail((int) $funcao);

        // Mesma regra da lista e do update(): papel padrão (fora o Cashier) não se edita.
        if ($role->is_default && $role->name != 'Cashier#'.$business_id) {
            abort(403, 'Unauthorized action.');
        }

        $html = $this->edit($role->id)->render();

        return ['id' => $role->id] + FormularioDeFuncao::extrair($html, 'role_form');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        if (! auth()->user()->can('roles.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $selling_price_groups = SellingPriceGroup::where('business_id', $business_id)
                                    ->active()
                                    ->get();

        $module_permissions = $this->moduleUtil->getModuleData('user_permissions');

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        return view('role.create')
                ->with(compact('selling_price_groups', 'module_permissions', 'common_settings'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('roles.create')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $role_name = $request->input('name');
            $permissions = $request->input('permissions');
            $business_id = $request->session()->get('user.business_id');

            $count = Role::where('name', $role_name.'#'.$business_id)
                        ->where('business_id', $business_id)
                        ->count();
            if ($count == 0) {
                $is_service_staff = 0;
                if ($request->input('is_service_staff') == 1) {
                    $is_service_staff = 1;
                }

                $role = Role::create([
                    'name' => $role_name.'#'.$business_id,
                    'business_id' => $business_id,
                    'is_service_staff' => $is_service_staff,
                ]);

                // Grupo de preco chega em spg_permissions[] (checkbox gerado em LOOP pela view,
                // valor 'selling_price_group.<id>') e as opcoes exclusivas em radio_option[]
                // (escopo de visao). Varredura das views em 2026-08-19: 122 permissions[] + 29
                // radio_option[] estaticos + 1 spg_permissions[] dinamico.
                //
                // ANTES, so aqui no store(): radio_option era lido DUAS vezes (duplicando todo
                // radio no array) e spg_permissions NUNCA era lido — ou seja, ao CRIAR um papel o
                // grupo de preco marcado era simplesmente PERDIDO. O update() sempre leu as duas
                // chaves certas; era o create que estava torto.
                foreach (['spg_permissions', 'radio_option'] as $campo) {
                    $valores = $request->input($campo);
                    if (! empty($valores) && is_array($valores)) {
                        foreach ($valores as $valor) {
                            $permissions[] = $valor;
                        }
                    }
                }

                $permissions = $this->__somenteDoCatalogo($permissions);

                $motivo = app(ProtecaoDeConta::class)->mudarPermissoes(auth()->user(), null, $permissions, (int) $business_id)
                    ?? app(ConflitosDeFuncao::class)->recusa((int) $business_id, $permissions);
                if ($motivo === null) {
                    $this->__createPermissionIfNotExists($permissions);

                    if (! empty($permissions)) {
                        $role->syncPermissions($permissions);
                    }
                    $registro = app(RegistroDeAcesso::class);
                    $registro->mudou($role, 'funcao_criada', [], $registro->daFuncao($role), (int) $business_id);
                } else {
                    $role->delete();
                }
                $output = ['success' => $motivo === null ? 1 : 0,
                    'msg' => $motivo ?? __('user.role_added').app(ConflitosDeFuncao::class)->aviso($role),
                ];
            } else {
                $output = ['success' => 0,
                    'msg' => __('user.role_already_exists'),
                ];
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('roles')->with('status', $output);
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
     * @return \Illuminate\View\View
     */
    public function edit($id)
    {
        if (! auth()->user()->can('roles.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $role = Role::where('business_id', $business_id)
                    ->with(['permissions'])
                    ->findOrFail($id);
        $role_permissions = [];
        foreach ($role->permissions as $role_perm) {
            $role_permissions[] = $role_perm->name;
        }

        $selling_price_groups = SellingPriceGroup::where('business_id', $business_id)
                                    ->active()
                                    ->get();

        $module_permissions = $this->moduleUtil->getModuleData('user_permissions');

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        return view('role.edit')
            ->with(compact('role', 'role_permissions', 'selling_price_groups', 'module_permissions', 'common_settings'));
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
        if (! auth()->user()->can('roles.update')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $role_name = $request->input('name');
            $permissions = $request->input('permissions');
            $business_id = $request->session()->get('user.business_id');

            $count = Role::where('name', $role_name.'#'.$business_id)
                        ->where('id', '!=', $id)
                        ->where('business_id', $business_id)
                        ->count();
            if ($count == 0) {
                // Tier 0 multi-tenant (ADR 0093): sem o filtro por business_id, um usuário com
                // roles.update do negócio A renomeava e re-permissionava papel do negócio B — o
                // Role é o Spatie puro (config/permission.php:27), que NÃO tem global scope.
                // Medido 2026-08-19: dos 7 acessos a Role neste controller, este era o ÚNICO sem
                // o filtro; index/edit/destroy já filtravam. Fora do padrão, não decisão.
                $role = Role::where('business_id', $business_id)->findOrFail($id);

                $registro = app(RegistroDeAcesso::class);
                $antes = $registro->daFuncao($role);

                if (! $role->is_default || $role->name == 'Cashier#'.$business_id) {
                    if ($role->name == 'Cashier#'.$business_id) {
                        $role->is_default = 0;
                    }

                    $is_service_staff = 0;
                    if ($request->input('is_service_staff') == 1) {
                        $is_service_staff = 1;
                    }
                    $role->is_service_staff = $is_service_staff;
                    $role->name = $role_name.'#'.$business_id;
                    $role->save();

                    //Include selling price group permissions
                    $spg_permissions = $request->input('spg_permissions');
                    if (! empty($spg_permissions)) {
                        foreach ($spg_permissions as $spg_permission) {
                            $permissions[] = $spg_permission;
                        }
                    }

                    $radio_options = $request->input('radio_option');
                    if (! empty($radio_options)) {
                        foreach ($radio_options as $value) {
                            $permissions[] = $value;
                        }
                    }

                    $permissions = $this->__somenteDoCatalogo($permissions);
                    $permissions = $this->__preservaNaoOfertadas($permissions, $role);

                    $motivo = app(ProtecaoDeConta::class)->mudarPermissoes(auth()->user(), $role, $permissions, (int) $business_id)
                        ?? app(ConflitosDeFuncao::class)->recusa((int) $business_id, $permissions, $role->permissions->pluck('name')->all());
                    if ($motivo === null) {
                        $this->__createPermissionIfNotExists($permissions);

                        // Vazio também grava: desmarcar tudo tira tudo.
                        $role->syncPermissions($permissions);
                        $registro->mudou($role, 'funcao_alterada', $antes, $registro->daFuncao($role), (int) $business_id);
                    }

                    $output = ['success' => $motivo === null ? 1 : 0,
                        'msg' => $motivo ?? __('user.role_updated').app(ConflitosDeFuncao::class)->aviso($role),
                    ];
                } else {
                    $output = ['success' => 0,
                        'msg' => __('user.role_is_default'),
                    ];
                }
            } else {
                $output = ['success' => 0,
                    'msg' => __('user.role_already_exists'),
                ];
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('roles')->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Retorno heterogeneo por heranca do UltimatePOS: a rota e consumida por ajax e o
     * caminho feliz devolve o array `$output` cru (o front le success/msg). A guarda de
     * papel-em-uso precisa de STATUS pra ser distinguivel de um no-op, entao devolve
     * JsonResponse 422. O tipo declarado passa a dizer a verdade em vez de mentir um
     * Response que este metodo nunca retornou.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse|array<string, mixed>|null
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('roles.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->user()->business_id;

                $role = Role::where('business_id', $business_id)->find($id);

                if (empty($role)) {
                    return ['success' => false,
                        'msg' => __('messages.something_went_wrong'),
                    ];
                }

                // GUARDA POR VINCULO: apagar um papel em uso deixa N usuarios sem as permissoes
                // que ele carrega, de uma vez e sem aviso. A pivot do Spatie nao tem restricao que
                // impeca — a decisao tem de ser explicita de quem administra.
                // Contagem pela pivot (padrao vivo em Modules/Forja/Services/UserScopeService.php)
                // em vez de $role->users(): o vendor nao esta montado neste worktree, e eu nao
                // afirmo API que nao pude verificar.
                $usuariosComOPapel = DB::table('model_has_roles')
                    ->where('role_id', $role->id)
                    ->where('model_type', User::class)
                    ->count();

                if ($usuariosComOPapel > 0) {
                    return response()->json([
                        'success' => false,
                        'msg' => __('user.role_in_use', ['count' => $usuariosComOPapel]),
                    ], 422);
                }

                if (! $role->is_default || $role->name == 'Cashier#'.$business_id) {
                    $registro = app(RegistroDeAcesso::class);
                    $registro->mudou($role, 'funcao_excluida', $registro->daFuncao($role), [], (int) $business_id);
                    $role->delete();
                    $output = ['success' => true,
                        'msg' => __('user.role_deleted'),
                    ];
                } else {
                    $output = ['success' => 0,
                        'msg' => __('user.role_is_default'),
                    ];
                }
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }

        // Requisicao nao-ajax nao tem resposta neste fluxo (a tela so chama por ajax).
        // O return explicito existe porque o tipo declarado exige um em todo caminho.
        return null;
    }

    /**
     * Descarta o que NAO pertence ao catalogo fechado (nucleo + modulos ativos).
     *
     * POR QUE: __createPermissionIfNotExists() criava QUALQUER nome que chegasse no POST, e a
     * tabela `permissions` do Spatie e GLOBAL (nao tem business_id). Um POST forjado poluia o
     * catalogo de TODOS os tenants, sem sinal em lugar nenhum da UI.
     *
     * Descarta em vez de recusar o salvamento inteiro: um papel legado pode carregar permissao
     * de modulo hoje desativado, e recusar travaria a edicao de um papel legitimo. O intruso vai
     * pro log com quem tentou — auditavel sem quebrar quem nao tem culpa.
     *
     * @param  mixed  $permissions
     */
    private function __somenteDoCatalogo($permissions): array
    {
        $permissions = is_array($permissions) ? $permissions : [];

        if (empty($permissions)) {
            return [];
        }

        $intrusas = PermissionCatalog::intrusas(
            $permissions,
            $this->moduleUtil->getModuleData('user_permissions')
        );

        if (! empty($intrusas)) {
            \Log::warning('RoleController: permissao fora do catalogo DESCARTADA', [
                'business_id' => request()->session()->get('user.business_id'),
                'user_id' => auth()->id(),
                'descartadas' => $intrusas,
            ]);

            $permissions = array_values(array_diff($permissions, $intrusas));
        }

        return $permissions;
    }

    /**
     * Reune ao POST as permissoes que o papel JA TEM e que o formulario nao oferece.
     *
     * POR QUE: `syncPermissions()` e destrutivo — apaga toda permissao ausente do POST. Isso so
     * seria correto se o formulario fosse COMPLETO, e ele nunca foi: ele renderiza o nucleo mais
     * o que os modulos declaram em `user_permissions()`. Tudo o que fica de fora some no primeiro
     * save de qualquer papel, sem sinal em lugar nenhum — ausencia no POST vira revogacao sem
     * ninguem ter pedido.
     *
     * Foi assim que, em 2026-07-29, um save no papel `Operacional#1` (biz=1) zerou os 17 scopes
     * `jana.mcp.*` e derrubou o MCP dos 4 usuarios do time: token valido devolvendo
     * `403 no_permission` no gate `jana.mcp.use`. Na epoca o conserto foi expor a familia no
     * formulario; isto conserta a CLASSE, e nao aquela instancia.
     *
     * O predicado nao e uma lista: e o mesmo `PermissionCatalog::intrusas()` que
     * `__somenteDoCatalogo()` usa, aplicado ao estado ATUAL do papel. "Intrusa" ali significa
     * "o formulario nao oferece"; entao o conjunto preservado e, por construcao, exatamente o
     * que o POST nunca teve como expressar. Uma fonte so, sem nome de modulo no nucleo.
     *
     * Consequencia deliberada: permissao nao ofertada tambem nao pode ser REVOGADA por aqui.
     * E o que se quer de um scope `admin_only` (concessao e ato de superadmin, via
     * `Role::findByName(...)->givePermissionTo(...)`) e de permissao de modulo hoje desativado —
     * quem nao pode conceder tambem nao deveria poder revogar por omissao.
     *
     * Nao se aplica ao `store()`: papel recem-criado nao tem estado anterior a preservar.
     *
     * @param  array<int,string>  $permissions  o que sobreviveu ao filtro de catalogo
     * @return array<int,string>
     */
    private function __preservaNaoOfertadas(array $permissions, Role $role): array
    {
        $atuais = $role->permissions->pluck('name')->all();

        if (empty($atuais)) {
            return $permissions;
        }

        $naoOfertadas = PermissionCatalog::intrusas(
            $atuais,
            $this->moduleUtil->getModuleData('user_permissions')
        );

        if (empty($naoOfertadas)) {
            return $permissions;
        }

        \Log::info('RoleController: permissao fora do formulario PRESERVADA no save', [
            'business_id' => request()->session()->get('user.business_id'),
            'user_id' => auth()->id(),
            'role_id' => $role->id,
            'preservadas' => $naoOfertadas,
        ]);

        return array_values(array_unique(array_merge($permissions, $naoOfertadas)));
    }

    /**
     * Creates new permission if doesn't exist
     *
     * @param  array  $permissions
     * @return void
     */
    private function __createPermissionIfNotExists($permissions)
    {
        $exising_permissions = Permission::whereIn('name', $permissions)
                                    ->pluck('name')
                                    ->toArray();

        $non_existing_permissions = array_diff($permissions, $exising_permissions);

        if (! empty($non_existing_permissions)) {
            foreach ($non_existing_permissions as $new_permission) {
                $time_stamp = \Carbon::now()->toDateTimeString();
                Permission::create([
                    'name' => $new_permission,
                    'guard_name' => 'web',
                ]);
            }
        }
    }
}

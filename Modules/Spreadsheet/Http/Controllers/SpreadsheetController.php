<?php

namespace Modules\Spreadsheet\Http\Controllers;

use App\Category;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Spreadsheet\Entities\Spreadsheet;
use Modules\Spreadsheet\Entities\SpreadsheetShare;
use Modules\Spreadsheet\Http\Requests\MoveToFolderRequest;
use Modules\Spreadsheet\Http\Requests\ShareSpreadsheetRequest;
use Modules\Spreadsheet\Http\Requests\StoreFolderRequest;
use Modules\Spreadsheet\Http\Requests\StoreSpreadsheetRequest;
use Modules\Spreadsheet\Http\Requests\UpdateSpreadsheetRequest;
use Modules\Spreadsheet\Notifications\SpreadsheetShared;
use Modules\Spreadsheet\Services\SpreadsheetService;
use Notification;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class SpreadsheetController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    /**
     * Service layer canônico (D4 architecture — Wave 16 governance v3).
     * Concentra criação/atualização/remoção de spreadsheets fora do Controller.
     */
    protected SpreadsheetService $service;

    /**
     * Constructor
     *
     * @param  ModuleUtil  $moduleUtil
     * @param  SpreadsheetService  $service  injetado via container Laravel (DI)
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil, SpreadsheetService $service)
    {
        $this->moduleUtil = $moduleUtil;
        $this->service    = $service;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module') && auth()->user()->can('access.spreadsheet')))) {
            abort(403, 'Unauthorized action.');
        }

        // F5 (2026-12-17): a Blade da lista saiu; `?legacy=1` volta para a tela React.
        if (request()->has('legacy')) {
            return redirect(request()->fullUrlWithoutQuery('legacy'));
        }

        return Inertia::render('Spreadsheet/Index', [
            'podeCriar' => auth()->user()->can('superadmin') || auth()->user()->can('create.spreadsheet'),
            'planilhas' => Inertia::defer(fn () => $this->buildPlanilhasPayload($business_id)),
            'pastas'    => Inertia::defer(fn () => $this->buildPastasPayload($business_id)),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module') && auth()->user()->can('create.spreadsheet')))) {
            abort(403, 'Unauthorized action.');
        }
        $folder_id = request()->input('folder_id', null);

        // Editor em React (thread telas-soltas/04b, RUNBOOK-editor). F5 (2026-12-17): a Blade saiu;
        // `?legacy=1` volta para o editor React.
        if (request()->has('legacy')) {
            return redirect(request()->fullUrlWithoutQuery('legacy'));
        }

        return Inertia::render('Spreadsheet/Editor', [
            'planilha'    => null,
            'pasta_id'    => $folder_id !== null && $folder_id !== '' ? (int) $folder_id : null,
            'pode_gravar' => true,
            'voltar'      => action([self::class, 'index']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  StoreSpreadsheetRequest  $request  tamanho de `sheet_data` e pasta do negócio (lote 1.3)
     * @return Response
     */
    public function store(StoreSpreadsheetRequest $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module') && auth()->user()->can('create.spreadsheet')))) {
            abort(403, 'Unauthorized action.');
        }

        // D4 architecture: delega criação ao Service (multi-tenant Tier 0 explícito)
        $input = [
            'name'       => $request->input('name'),
            'sheet_data' => $request->input('sheet_data'),
            // Pasta conferida no negócio e no tipo: o id ia cru para `folder_id` (lote 1.1 da auditoria).
            'folder_id'  => $this->pastaDoNegocio((int) $business_id, $request->input('folder_id'), 'folder_id'),
        ];

        $sheet = $this->service->createSpreadsheet($input, $business_id, auth()->user()->id);

        $output = $sheet !== null
            ? ['success' => true,  'msg' => __('lang_v1.success')]
            : ['success' => false, 'msg' => __('messages.something_went_wrong')];

        return redirect()
            ->action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function show($id)
    {
        $business_id = request()->session()->get('user.business_id');

        // O pacote vale aqui também: o menu escondia, a rota abria (auditoria Spreadsheet, lote 1.2).
        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module') && (auth()->user()->can('create.spreadsheet') || auth()->user()->can('access.spreadsheet'))))) {
            abort(403, 'Unauthorized action.');
        }

        $spreadsheet = $this->planilhaAcessivel((int) $business_id, (int) $id)
            ->select('sheet_spreadsheets.business_id', 'sheet_spreadsheets.id', 'sheet_spreadsheets.name', 'sheet_spreadsheets.sheet_data', 'sheet_spreadsheets.created_by')
            ->firstOrFail();

        // F5 (2026-12-17): a Blade saiu; `?legacy=1` volta para o editor React.
        if (request()->has('legacy')) {
            return redirect(request()->fullUrlWithoutQuery('legacy'));
        }

        return Inertia::render('Spreadsheet/Editor', $this->propsDoEditor($spreadsheet));
    }

    /**
     * Update the specified resource in storage.
     *
     * D8.c Security Wave 17 — validação via UpdateSpreadsheetRequest (name maxlen +
     * sheet_data type) preserva regras RBAC granulares (`create.spreadsheet`)
     * checadas abaixo.
     *
     * @param  UpdateSpreadsheetRequest  $request
     * @param  int  $id
     * @return Response
     */
    public function update(UpdateSpreadsheetRequest $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->exigePodeCriar((int) $business_id);

        try {
            $validated = $request->validated();
            $input['name'] = ! empty($validated['name']) ? $validated['name'] : 'My Spreasheet';
            $input['sheet_data'] = json_encode($validated['sheet_data'] ?? $request->input('sheet_data'));

            DB::beginTransaction();
            $spreadsheet = $this->planilhaAcessivel((int) $business_id, (int) $id)
                                ->select('sheet_spreadsheets.business_id', 'sheet_spreadsheets.id', 'sheet_spreadsheets.name', 'sheet_spreadsheets.sheet_data')
                                ->firstOrFail();

            if (! empty($spreadsheet)) {
                // Pelo Model, não por `->update()` em massa, para o histórico registrar a edição (decisão [W]
                // 2026-12-29: quem e quando, sem o conteúdo). O `sheet_data` vai cru, já em JSON, como antes:
                // pelo cast `array` um conteúdo nulo viraria NULL em vez de "null".
                // A trava faz a segunda gravação simultânea esperar a primeira e comparar com o que ela deixou.
                $planilha = Spreadsheet::where('business_id', $business_id)->where('id', $id)->lockForUpdate()->firstOrFail();
                $atual = $this->versaoDaPlanilha($planilha);
                $planilha->setRawAttributes(array_merge($planilha->getAttributes(), $input));
                // Quem abriu uma versão que já não é a do banco não grava por cima. Mandar o que já está gravado
                // (clique duplo) passa. Sem `versao`, aba aberta antes desta regra, grava como antes.
                if (! empty($validated['versao']) && ! hash_equals($atual, $validated['versao']) && $planilha->isDirty(['name', 'sheet_data'])) {
                    throw ValidationException::withMessages([
                        'versao' => 'Outra gravação mudou esta planilha depois que você a abriu. Nada foi gravado, e as suas alterações continuam nesta tela.',
                    ]);
                }
                $planilha->save();
                // A tela segue com a versão que ela gravou, não com a de quem gravar logo depois.
                session()->flash('spreadsheet_versao', ['id' => (int) $planilha->id, 'versao' => $this->versaoDaPlanilha($planilha)]);
            }

            DB::commit();
            $output = [
                'success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Throwable $e) {
            // `Exception` sem `use` resolvia para uma classe inexistente deste namespace: o catch nunca
            // pegava nada e a transação ficava aberta segurando lock (lane spreadsheet-pest, erro 1205).
            DB::rollBack();
            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException || $e instanceof ValidationException) {
                throw $e; // fora do alcance segue 404; versão antiga volta com o aviso
            }

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            // Como erro, não como `status`: a tela só diz "salva" quando gravou mesmo.
            throw ValidationException::withMessages(['gravar' => __('messages.something_went_wrong')]);
        }

        return redirect()
            ->action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'show'], [$id])
            ->with('status', $output);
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

        $this->exigePodeCriar((int) $business_id);

        if (request()->ajax()) {
            try {
                DB::beginTransaction();

                // Pelo Model, para o histórico registrar a exclusão. Os compartilhamentos saem antes, um a um,
                // e cada um deixa o seu registro; a cascata do banco fica como rede.
                $planilha = Spreadsheet::where('business_id', $business_id)
                    ->where('created_by', auth()->user()->id)
                    ->where('id', $id)
                    ->first();
                if ($planilha !== null) {
                    SpreadsheetShare::where('sheet_spreadsheet_id', $planilha->id)->get()->each->delete();
                    $planilha->delete();
                }

                DB::commit();
                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Throwable $e) {
                DB::rollBack();

                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }
        }

        return $output;
    }

    public function getShareSpreadsheet(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module')))) {
            abort(403, 'Unauthorized action.');
        }

        // Só quem criou a planilha (ou superadmin) mexe no compartilhamento, e só de planilha do negócio da sessão.
        $this->planilhaDoDono((int) $business_id, (int) $id);

        if ($request->ajax()) {
            $module_data = $this->moduleUtil->getModuleData('getTodosDropdown', $business_id);

            $todos = [];
            if (! empty($module_data['Essentials'])) {
                $todos = $module_data['Essentials'];
            }

            $users = User::forDropdown($business_id, false);
            $roles = $this->moduleUtil->getDropdownForRoles($business_id);

            $shared_spreadsheets = SpreadsheetShare::where('sheet_spreadsheet_id', $id)
                                    ->get()
                                    ->groupBy('shared_with');

            $shared_todos = [];
            $shared_roles = [];
            $shared_users = [];
            if (! empty($shared_spreadsheets['todo'])) {
                $shared_todos = $shared_spreadsheets['todo']->pluck('shared_id')->toArray();
            }

            if (! empty($shared_spreadsheets['role'])) {
                $shared_roles = $shared_spreadsheets['role']->pluck('shared_id')->toArray();
            }

            if (! empty($shared_spreadsheets['user'])) {
                $shared_users = $shared_spreadsheets['user']->pluck('shared_id')->toArray();
            }

            // Tela React (lista): as listas em JSON. O partial da Blade saiu no F5 (2026-12-17).
            $opcoes = fn ($lista) => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])
                ->filter(fn ($o) => $o['id'] > 0)->values();

            return response()->json([
                'usuarios' => $opcoes($users),
                'funcoes' => $opcoes($roles),
                'tarefas' => $opcoes($todos),
                'selecionados' => [
                    'user' => array_map('intval', $shared_users),
                    'role' => array_map('intval', $shared_roles),
                    'todo' => array_map('intval', $shared_todos),
                ],
            ]);
        }
    }

    public function postShareSpreadsheet(ShareSpreadsheetRequest $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module')))) {
            abort(403, 'Unauthorized action.');
        }

        if ($request->ajax()) {
            // Antes de 2026-10-27 não havia conferência nenhuma do sheet_id: qualquer usuário com o módulo criava ou
            // apagava compartilhamento de qualquer planilha pelo id, inclusive de outro negócio. Agora só o dono, no
            // negócio da sessão, e só para usuário, função ou tarefa deste negócio.
            $sheet_id = (int) $this->planilhaDoDono((int) $business_id, (int) $request->input('sheet_id'))->id;
            $shares = $this->compartilhamentosDoNegocio((int) $business_id, (array) $request->input('share', []));

            try {
                DB::beginTransaction();

                //Update shared spreadsheets based on selected data
                    $notify_to_shared_ids = []; //send notification to users
                    if (! empty($shares)) {
                        foreach ($shares as $shared_with => $shared_ids) {
                            $existing_shared_ids = [];
                            foreach ($shared_ids as $id) {
                                $existing_shared_ids[] = $id;
                                $data = [
                                    'sheet_spreadsheet_id' => $sheet_id,
                                    'shared_with' => $shared_with,
                                    'shared_id' => $id,
                                ];

                                $sheet = SpreadsheetShare::firstOrCreate($data, $data);

                                if ($sheet->shared_with == 'user' && $sheet->wasRecentlyCreated) {
                                    $notify_to_shared_ids[] = $sheet->shared_id;
                                }

                                //get users of the role to notify
                                if ($sheet->shared_with == 'role' && $sheet->wasRecentlyCreated) {
                                    $role = Role::where('business_id', $business_id)
                                        ->find($sheet->shared_id);
                                    $users = User::role($role->name)->get()->pluck('id')->toArray();
                                    $notify_to_shared_ids = array_unique(array_merge($notify_to_shared_ids, $users));
                                }
                            }
                            // `->get()->each->delete()`: um a um, para cada remoção ficar no histórico.
                            SpreadsheetShare::where('sheet_spreadsheet_id', $sheet_id)
                                ->where('shared_with', $shared_with)
                                ->whereNotIn('shared_id', $existing_shared_ids)
                                ->get()->each->delete();
                        }
                    }

                //if shared with is empty then delete whole rows of given sheet & shared with
                if (empty($shares['todo'])) {
                    SpreadsheetShare::where('sheet_spreadsheet_id', $sheet_id)
                            ->where('shared_with', 'todo')
                            ->get()->each->delete();
                }

                if (empty($shares['user'])) {
                    SpreadsheetShare::where('sheet_spreadsheet_id', $sheet_id)
                            ->where('shared_with', 'user')
                            ->get()->each->delete();
                }

                if (empty($shares['role'])) {
                    SpreadsheetShare::where('sheet_spreadsheet_id', $sheet_id)
                            ->where('shared_with', 'role')
                            ->get()->each->delete();
                }

                if (! empty($notify_to_shared_ids)) {
                    $this->notifyUsersOfSharedSheets($business_id, $sheet_id, $notify_to_shared_ids);
                }
                DB::commit();
                $output = [
                    'success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Throwable $e) {
                DB::rollBack();

                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    public function notifyUsersOfSharedSheets($business_id, $sheet_id, $shared_ids)
    {
        $users = User::where('business_id', $business_id)
                    ->find($shared_ids);

        Notification::send($users, new SpreadsheetShared($sheet_id));
    }

    public function addFolder(StoreFolderRequest $request)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $this->exigePodeCriar($business_id);

        // Renomear: a pasta tem que ser deste negócio e do tipo planilha (senão 422, não "sucesso" sem efeito).
        $folder_id = $this->pastaDoNegocio($business_id, $request->input('folder_id'), 'folder_id');

        try {
            $input = $request->only(['name']);
            if ($folder_id !== null) {
                // Pelo Model, para o histórico registrar quem renomeou (update em massa não dispara evento).
                Category::where('business_id', $business_id)
                        ->where('category_type', 'spreadsheet')
                        ->findOrFail($folder_id)
                        ->update($input);
            } else {
                $input['parent_id'] = 0;
                $input['business_id'] = $business_id;
                $input['created_by'] = $request->session()->get('user.id');
                $input['category_type'] = 'spreadsheet';

                Category::create($input);
            }

            $output = ['success' => true,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Throwable $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
                ->action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'index'])
                ->with('status', $output);
    }

    public function moveToFolder(MoveToFolderRequest $request)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $this->exigePodeCriar($business_id);

        // `move_to_folder = 0` é "Sem pasta". Antes o 0 caía fora do `if` e a resposta saía vazia.
        $destino = $this->pastaDoNegocio($business_id, $request->input('move_to_folder'), 'move_to_folder');

        // Só quem criou move (superadmin: qualquer uma do negócio); de outro negócio ou de colega dá 404.
        $planilha = $this->planilhaDoDono($business_id, (int) $request->input('spreadsheet_id'));
        // Pelo Model, para o histórico registrar a troca de pasta.
        $planilha->folder_id = $destino;
        $planilha->save();

        $output = ['success' => true,
            'msg' => __('lang_v1.success'),
        ];

        return redirect()
            ->action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'index'])
            ->with('status', $output);
    }

    /** Mesma regra do `create`/`store`: superadmin, ou pacote com o módulo e `create.spreadsheet`. */
    private function exigePodeCriar(int $business_id): void
    {
        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'spreadsheet_module') && auth()->user()->can('create.spreadsheet')))) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Id de pasta de planilha deste negócio, ou null para "Sem pasta" (vazio ou 0).
     * Pasta de outro negócio, de outro tipo de categoria ou inexistente vira erro de validação no campo.
     */
    private function pastaDoNegocio(int $business_id, $folder_id, string $campo): ?int
    {
        if ($folder_id === null || $folder_id === '' || (int) $folder_id === 0) {
            return null;
        }

        $existe = Category::where('business_id', $business_id)
            ->where('category_type', 'spreadsheet')
            ->where('id', (int) $folder_id)
            ->exists();

        if (! $existe) {
            throw \Illuminate\Validation\ValidationException::withMessages([$campo => 'Pasta não encontrada.']);
        }

        return (int) $folder_id;
    }

    /**
     * Planilha do negócio da sessão criada pelo usuário (superadmin: qualquer uma do negócio). 404 se não for.
     */
    private function planilhaDoDono(int $business_id, int $id): Spreadsheet
    {
        $query = Spreadsheet::where('business_id', $business_id)->where('id', $id);
        if (! auth()->user()->can('superadmin')) {
            $query->where('created_by', auth()->user()->id);
        }

        return $query->firstOrFail();
    }

    /**
     * Mantém só destinatários deste negócio: usuários e funções dos dropdowns do negócio e tarefas do Essentials dele.
     * Um id de fora some do pedido em vez de virar compartilhamento.
     */
    private function compartilhamentosDoNegocio(int $business_id, array $shares): array
    {
        $permitidos = [
            'user' => collect(User::forDropdown($business_id, false))->keys()->map(fn ($k) => (int) $k)->all(),
            'role' => collect($this->moduleUtil->getDropdownForRoles($business_id))->keys()->map(fn ($k) => (int) $k)->all(),
            'todo' => collect($this->moduleUtil->getModuleData('getTodosDropdown', $business_id)['Essentials'] ?? [])->keys()->map(fn ($k) => (int) $k)->all(),
        ];

        $filtrado = [];
        foreach ($permitidos as $tipo => $ids) {
            if (! empty($shares[$tipo])) {
                $filtrado[$tipo] = array_values(array_filter((array) $shares[$tipo], fn ($v) => in_array((int) $v, $ids, true)));
            }
        }

        return $filtrado;
    }

    /** Impressão do nome e do conteúdo gravados. `updated_at` não serve: tem precisão de segundo e muda ao mover de pasta. */
    private function versaoDaPlanilha(Spreadsheet $planilha): string
    {
        return hash('sha256', $planilha->getRawOriginal('name')."\0".$planilha->getRawOriginal('sheet_data'));
    }

    /**
     * Props do editor React. DTO explícito: nada de business_id nem created_by cru.
     *
     * `sheet_data` é gravado como string JSON dentro de JSON (o cast `array` do Model codifica a string
     * que a tela manda), então a leitura devolve a string; linha antiga com array de verdade também vale.
     */
    private function propsDoEditor(Spreadsheet $spreadsheet): array
    {
        $minha = (int) $spreadsheet->created_by === (int) auth()->user()->id;
        // Valor cru do banco: o cast `array` devolve a string interna, e o Model declara array. Decodifica até
        // duas vezes (string JSON dentro de JSON, como a tela grava; ou array de verdade, linha antiga).
        $dados = json_decode((string) $spreadsheet->getRawOriginal('sheet_data'), true);
        if (is_string($dados)) {
            $dados = json_decode($dados, true);
        }

        $gravada = session('spreadsheet_versao');
        $versao = is_array($gravada) && ($gravada['id'] ?? null) === (int) $spreadsheet->id
            ? (string) $gravada['versao']
            : $this->versaoDaPlanilha($spreadsheet);

        $voltar = action([self::class, 'index']);
        if (! $minha) {
            // Mesmo destino da Blade para quem recebeu: as tarefas do Essentials, quando o módulo existe.
            try {
                $voltar = action([\Modules\Essentials\Http\Controllers\ToDoController::class, 'index']);
            } catch (\Throwable $e) {
                $voltar = action([self::class, 'index']);
            }
        }

        return [
            'planilha' => [
                'id'    => (int) $spreadsheet->id,
                'nome'  => (string) $spreadsheet->name,
                'dados' => is_array($dados) ? array_values($dados) : null,
                'minha' => $minha,
                'versao' => $versao,
            ],
            'pasta_id'    => null,
            'pode_gravar' => auth()->user()->can('superadmin') || auth()->user()->can('create.spreadsheet'),
            'voltar'      => $voltar,
        ];
    }

    /**
     * Uma planilha do negócio que o usuário pode abrir: criou, ou recebeu por usuário, função ou tarefa.
     *
     * Antes de 2026-10-27 show() e update() montavam esta consulta à mão com `->where(created_by)
     * ->orWhere(...)` sem agrupar: o OR escapava do `business_id` e do `id`. No update() o join não
     * filtrava a planilha, então qualquer planilha compartilhada com o usuário fazia o `firstOrFail`
     * passar e o UPDATE (que filtra só business e id) gravava por cima de planilha de colega.
     * Agora o OR fica dentro de um grupo, como em planilhasVisiveis().
     */
    private function planilhaAcessivel(int $business_id, int $id)
    {
        $user_id = (int) request()->session()->get('user.id');
        // Todos os papéis: com `->first()` quem tinha dois só via o compartilhado com o primeiro (lote 1.5).
        $role_ids = $this->papeisDoUsuario($user_id);
        $todo_ids = $this->moduleUtil->getModuleData('getAssignedTaskForUser', $user_id)['Essentials'] ?? [];

        $query = Spreadsheet::where('sheet_spreadsheets.business_id', $business_id)
            ->where('sheet_spreadsheets.id', $id)
            ->leftJoin('sheet_spreadsheet_shares as SSS', function ($join) use ($id) {
                $join->on('sheet_spreadsheets.id', '=', 'SSS.sheet_spreadsheet_id')
                    ->where('SSS.sheet_spreadsheet_id', '=', $id);
            });

        if (! auth()->user()->can('superadmin')) {
            $query->where(function ($q) use ($user_id, $role_ids, $todo_ids) {
                $q->where('sheet_spreadsheets.created_by', $user_id)
                    ->orWhere(fn ($q) => $q->where('SSS.shared_id', $user_id)->where('SSS.shared_with', 'user'));
                if (! empty($role_ids)) {
                    $q->orWhere(fn ($q) => $q->whereIn('SSS.shared_id', $role_ids)->where('SSS.shared_with', 'role'));
                }
                if (! empty($todo_ids)) {
                    $q->orWhere(fn ($q) => $q->whereIn('SSS.shared_id', $todo_ids)->where('SSS.shared_with', 'todo'));
                }
            });
        }

        return $query;
    }

    /** Ids de todos os papéis do usuário. */
    private function papeisDoUsuario(int $user_id): array
    {
        return User::find($user_id)?->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all() ?? [];
    }

    /**
     * Planilhas que o usuário da sessão vê no business: as que criou e as compartilhadas com ele
     * (usuário, função ou tarefa). Superadmin vê todas do business.
     *
     * Tier 0 (ADR 0093): o filtro de compartilhamento fica DENTRO de um grupo. A versão anterior
     * encadeava `orWhere` sem agrupar, e os ramos de compartilhamento escapavam do
     * `business_id`.
     */
    private function planilhasVisiveis(int $business_id)
    {
        $user_id = (int) request()->session()->get('user.id');
        // Todos os papéis: com `->first()` quem tinha dois só via o compartilhado com o primeiro (lote 1.5).
        $role_ids = $this->papeisDoUsuario($user_id);
        $todo_ids = $this->moduleUtil->getModuleData('getAssignedTaskForUser', $user_id)['Essentials'] ?? [];

        $query = Spreadsheet::with(['createdBy', 'shares'])
            ->where('sheet_spreadsheets.business_id', $business_id)
            ->leftJoin('sheet_spreadsheet_shares as SSS', 'sheet_spreadsheets.id', '=', 'SSS.sheet_spreadsheet_id');

        if (! auth()->user()->can('superadmin')) {
            $query->where(function ($q) use ($user_id, $role_ids, $todo_ids) {
                $q->where('sheet_spreadsheets.created_by', $user_id)
                    ->orWhere(fn ($q) => $q->where('SSS.shared_id', $user_id)->where('SSS.shared_with', 'user'));
                if (! empty($role_ids)) {
                    $q->orWhere(fn ($q) => $q->whereIn('SSS.shared_id', $role_ids)->where('SSS.shared_with', 'role'));
                }
                if (! empty($todo_ids)) {
                    $q->orWhere(fn ($q) => $q->whereIn('SSS.shared_id', $todo_ids)->where('SSS.shared_with', 'todo'));
                }
            });
        }

        return $query->select('sheet_spreadsheets.id', 'name', 'sheet_spreadsheets.updated_at', 'created_by', 'folder_id')
            ->orderByDesc('sheet_spreadsheets.updated_at')
            ->groupBy('sheet_spreadsheets.id')
            ->get();
    }

    /** DTO da linha — sem `sheet_data`; compartilhamento como contagem, como a linha mostra. */
    private function buildPlanilhasPayload(int $business_id): array
    {
        $eu = (int) auth()->user()->id;

        return $this->planilhasVisiveis($business_id)->map(function ($s) use ($eu) {
            $conta = fn (string $tipo) => $s->shares->where('shared_with', $tipo)->count();

            return [
                'id'            => (int) $s->id,
                'nome'          => (string) $s->name,
                'pasta_id'      => $s->folder_id !== null ? (int) $s->folder_id : null,
                'atualizada_em' => optional($s->updated_at)->toIso8601String(),
                'criada_por'    => $s->createdBy?->user_full_name,
                'minha'         => (int) $s->created_by === $eu,
                'compartilhada' => ['usuarios' => $conta('user'), 'funcoes' => $conta('role'), 'tarefas' => $conta('todo')],
            ];
        })->values()->all();
    }

    private function buildPastasPayload(int $business_id): array
    {
        return Category::where('business_id', $business_id)
            ->where('category_type', 'spreadsheet')
            ->orderBy('name', 'asc')
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])
            ->all();
    }
}

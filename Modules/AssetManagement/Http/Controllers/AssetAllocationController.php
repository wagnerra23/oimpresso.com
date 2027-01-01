<?php

namespace Modules\AssetManagement\Http\Controllers;

use App\User;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\AssetManagement\Entities\Asset;
use Modules\AssetManagement\Entities\AssetTransaction;
use Modules\AssetManagement\Exceptions\SaldoInsuficienteException;
use Modules\AssetManagement\Services\AssetAllocationService;
use Modules\AssetManagement\Utils\AssetUtil;
use Yajra\DataTables\Facades\DataTables;

/**
 * Wave 16 governance D4 Architecture: Controller magro — regras de
 * persistencia delegadas a AssetAllocationService.
 */
class AssetAllocationController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    protected $commonUtil;

    protected $assetUtil;

    protected $allocationService;

    /**
     * Constructor — DI Service + Utils legacy mantidos.
     */
    public function __construct(
        ModuleUtil $moduleUtil,
        Util $commonUtil,
        AssetUtil $assetUtil,
        AssetAllocationService $allocationService,
    ) {
        $this->moduleUtil = $moduleUtil;
        $this->commonUtil = $commonUtil;
        $this->assetUtil = $assetUtil;
        $this->allocationService = $allocationService;
    }

    /**
     * Permissão do patrimônio ([W] 2026-12-31): ver pede `asset.view`, alocar `asset.create`, editar e
     * devolver `asset.update`, excluir `asset.delete`. Até essa data só a exclusão da alocação pedia, e
     * qualquer usuário da empresa mexia no resto pela URL. O administrador passa (Gate::before).
     * Quem abre um drawer recebe a lista junto, por isso a tela pede também `asset.view`.
     */
    public static function exigir(string ...$permissoes): void
    {
        foreach ($permissoes as $permissao) {
            abort_unless(auth()->user()->can($permissao), 403, 'Unauthorized action.');
        }
    }

    /**
     * Display a listing of the resource.
     *
     * O `@return` deixou de ser `Response` em 2026-09-08: o metodo passou a ter DOIS retornos
     * reais e o docblock antigo nao descrevia nenhum dos dois. O ramo `$request->ajax()`
     * devolve o JSON do DataTables e o caminho da tela devolve `Inertia\Response`. Nao e
     * detalhe de estilo — foi o que o PHPStan pegou na tela irma (Bens) apos a mesma migracao.
     *
     * @return \Inertia\Response|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.view');

        // `! inertia()` NAO e zelo: sem ele a tela Inertia NUNCA recebe a tabela.
        // `Request::ajax()` le `X-Requested-With`, e o cliente Inertia manda esse header
        // INCONDICIONALMENTE junto com `X-Inertia` (@inertiajs/core, `getHeaders()`). Como a
        // prop `alocacoes` e DEFERIDA (:159), ela so chega por partial reload — e todo
        // partial caia aqui, no ramo do DataTables, devolvendo JSON nao-Inertia que o
        // cliente descarta. Efeito: header e filtros pintam, o skeleton fica pra sempre.
        //
        // Mesmo defeito que a tela de Bens teve, medido e corrigido no PR #7047. Aqui ele
        // chegou porque este `index()` foi migrado em paralelo, antes daquele hotfix
        // existir. Padrao da casa, ja em producao: `EssentialsLeaveController:95`.
        if ($request->ajax() && ! $request->inertia()) {
            $asset_allocated = $this->baseAllocationsQuery($business_id);

            return Datatables::of($asset_allocated)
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
                                    ';

                    if ($row->revoked_quantity != $row->quantity && auth()->user()->can('asset.update')) {
                        $html .= '<li>
                                    <a data-href="'.action([\Modules\AssetManagement\Http\Controllers\AssetAllocationController::class, 'edit'], [$row->id]).'" class="cursor-pointer edit_allocated_asset">
                                        <i class="fa fa-edit"></i>
                                            '.__('messages.edit').'
                                        </a>
                                    </li>';
                    }

                    if (auth()->user()->can('asset.delete')) {
                        $html .= '<li>
                                <a data-href="'.action([\Modules\AssetManagement\Http\Controllers\AssetAllocationController::class, 'destroy'], [$row->id]).'"  id="delete_allocated_asset" class="cursor-pointer">
                                    <i class="fas fa-trash"></i>
                                    '.__('messages.delete').'
                                </a>
                            </li>';
                    }

                    if ($row->revoked_quantity != $row->quantity && auth()->user()->can('asset.update')) {
                        $html .= '<li>
                                <a data-href="'.action([\Modules\AssetManagement\Http\Controllers\RevokeAllocatedAssetController::class, 'create'], ['id' => $row->id]).'" class="cursor-pointer revoke_allocated_asset">
                                    <i class="fas fa-history"></i>
                                    '.__('assetmanagement::lang.revoke').'
                                </a>
                            </li>';
                    }

                    $html .= '</ul>
                            </div>';

                    return $html;
                })
                ->editColumn('allocated_at', '
                    @if(!empty($allocated_at))
                        {{@format_datetime($allocated_at)}}
                    @endif
                ')
                ->editColumn('allocated_upto', '
                    @if(!empty($allocated_upto))
                        {{@format_date($allocated_upto)}}
                    @endif
                ')
                ->editColumn('quantity', '
                    @if(!empty($quantity))
                        {{@format_quantity($quantity)}}
                    @endif
                ')
                ->editColumn('revoked_quantity', '
                    @if(!empty($revoked_quantity))
                        {{@format_quantity($revoked_quantity)}}
                    @endif
                ')
                ->removeColumn('id')
                ->rawColumns(['action', 'allocated_at', 'quantity', 'revoked_quantity'])
                ->make(true);
        }

        return $this->renderAlocacoes($request, (int) $business_id);
    }

    /**
     * A tela de Alocacoes (Inertia) — dona UNICA do render, usada por `index`, `create` e `edit`
     * daqui e pelo `create` do `RevokeAllocatedAssetController` (thread 18, [W] 2026-09-30).
     * Mesmo desenho da tela irma Bens (thread 17): `$extra` e o que muda entre elas — nada
     * (index) ou a prop `formulario`, que diz qual drawer nasce aberto e com que dados.
     *
     * Publico porque o controller de devolucao renderiza ESTA Page: duas copias do render
     * seriam duas listas de props pra divergir.
     *
     * @return \Inertia\Response
     */
    public function renderAlocacoes(Request $request, int $business_id, array $extra = [])
    {
        return Inertia::render('Patrimonio/Alocacoes', array_merge([
            // Formato de data/hora da empresa: o drawer converte a data antes do POST, porque
            // o `AssetAllocationService` (nao_toca) le com `Util::uf_date($x, true)`, que e
            // `createFromFormat(business.date_format + hora)`. Mesma ponte da tela Bens.
            'formato_data' => (string) session('business.date_format', 'd/m/Y'),
            'hora_12' => (int) session('business.time_format') === 12,
            'filtros' => [
                'q' => $request->input('q'),
                'situacao' => $this->situacaoFiltro($request),
            ],
            'permissoes' => [
                // O botao some para quem a rota recusa — a trava e o `exigir()` de cada metodo.
                'alocar' => auth()->user()->can('asset.create'),
                'editar' => auth()->user()->can('asset.update'),
                'excluir' => auth()->user()->can('asset.delete'),
                'devolver' => auth()->user()->can('asset.update'),
            ],
            // Inertia::defer — a prop cara da tela (4 join + agregacao + groupBy + paginate).
            // Regra default do projeto pra prop com paginate/subquery:
            // RUNBOOK-inertia-defer-pattern.md
            'alocacoes' => Inertia::defer(fn () => $this->buildAlocacoesPayload($request, $business_id)),
        ], $extra));
    }

    /**
     * Query base da listagem de alocacoes — UM dono so, lido pelos DOIS ramos do index()
     * (DataTables legado e Inertia). Antes deste PR a expressao existia uma vez, inline no
     * ramo ajax; extrai-la evita que a proxima correcao pouse em so um dos caminhos.
     *
     * O leftJoin de `asset_transactions as PT` filtra `PT.business_id` desde o lote 0.4
     * (2026-11-05) — era o residuo Tier 0 catalogado em `_saida-01.md §9(a)`. Prova por dois
     * caminhos no PR: teste (4 alocado, 1 devolvido, 2 de outra empresa → 1) e dry-run em
     * producao (0 linhas filhas de outra empresa, 0 alocacoes mudam).
     */
    private function baseAllocationsQuery($business_id)
    {
        // Lote 0.1 (auditoria 2026-11-05, A1): os joins de bem, receptor e categoria passaram
        // a exigir a MESMA empresa da alocacao. Antes, uma linha com `asset_id`/`receiver` de
        // outra empresa mostrava nome do bem e da pessoa alheios. Continua `join` (nao
        // `leftJoin`): para dado legitimo o conjunto de linhas nao muda; linha corrompida
        // some da lista em vez de vazar. `provider` (quem criou) fica sem o predicado: e
        // `created_by` gravado pela sessao, e o superadmin pode atuar em outra empresa.
        return AssetTransaction::join('assets', function ($join) {
                                $join->on('asset_transactions.asset_id', '=', 'assets.id')
                                    ->on('assets.business_id', '=', 'asset_transactions.business_id');
                            })
                            ->join('users as receiver', function ($join) {
                                $join->on('asset_transactions.receiver', '=', 'receiver.id')
                                    ->on('receiver.business_id', '=', 'asset_transactions.business_id');
                            })
                            ->join('users as provider', 'asset_transactions.created_by', '=', 'provider.id')
                            ->leftJoin('categories as CAT', function ($join) {
                                $join->on('assets.category_id', '=', 'CAT.id')
                                    ->on('CAT.business_id', '=', 'assets.business_id');
                            })
                            // Lote 0.4 (auditoria 2026-11-05): a devolucao so conta se for da MESMA
                            // empresa da alocacao. Sem o predicado, linha filha de outro tenant
                            // inflava `revoked_quantity` e mudava a situacao da linha e os recortes.
                            ->leftJoin('asset_transactions as PT', function ($join) {
                                $join->on('asset_transactions.id', '=', 'PT.parent_id')
                                    ->on('PT.business_id', '=', 'asset_transactions.business_id');
                            })
                            ->where('asset_transactions.business_id', $business_id)
                            ->where('asset_transactions.transaction_type', 'allocate')
                            ->select('asset_transactions.ref_no as ref_no',
                            'asset_transactions.quantity as quantity',
                            'asset_transactions.transaction_datetime as allocated_at', 'asset_transactions.id as id',
                            'assets.name as asset', 'assets.model as model',
                            'CAT.name as category', DB::raw("CONCAT(COALESCE(receiver.surname, ''),' ',COALESCE(receiver.first_name, ''),' ',COALESCE(receiver.last_name,'')) as receiver_name"),
                            DB::raw("CONCAT(COALESCE(provider.surname, ''),' ',COALESCE(provider.first_name, ''),' ',COALESCE(provider.last_name,'')) as provider_name"),
                            DB::raw('SUM(COALESCE(PT.quantity, 0)) as revoked_quantity'),
                            'asset_transactions.reason as reason',
                            'asset_transactions.allocated_upto'
                            )
                            ->groupBy('asset_transactions.id');
    }

    /**
     * Normaliza o recorte de situacao. Whitelist: valor fora dela vira o default, entao a
     * query string nao escolhe SQL.
     */
    private function situacaoFiltro(Request $request): string
    {
        $situacao = (string) $request->input('situacao', 'ativas');

        return in_array($situacao, ['ativas', 'devolvidas', 'todas'], true) ? $situacao : 'ativas';
    }

    /**
     * Payload da listagem — o que a tela recebe no partial reload.
     */
    private function buildAlocacoesPayload(Request $request, $business_id)
    {
        $alocacoes = $this->baseAllocationsQuery($business_id);

        // Busca — os campos que identificam a LINHA: o codigo da alocacao, o bem (nome e
        // modelo) e quem recebeu. Server-side de proposito: busca no cliente so enxerga as
        // 25 linhas que ja chegaram, entao parece funcionar com pouco dado e mente com muito.
        $q = trim((string) $request->input('q', ''));
        if ($q !== '') {
            $alocacoes->where(function ($query) use ($q) {
                $termo = '%'.$q.'%';
                $query->where('asset_transactions.ref_no', 'like', $termo)
                    ->orWhere('assets.name', 'like', $termo)
                    ->orWhere('assets.model', 'like', $termo)
                    ->orWhere('receiver.first_name', 'like', $termo)
                    ->orWhere('receiver.last_name', 'like', $termo)
                    ->orWhere('receiver.surname', 'like', $termo);
            });
        }

        // Recorte por situacao no SERVIDOR. Sobre a agregacao (`HAVING`, nao `WHERE`),
        // porque `revoked_quantity` e SUM de linhas filhas. Recortar no cliente faria a
        // aba mentir: ela julgaria 25 linhas de N.
        $situacao = $this->situacaoFiltro($request);
        if ($situacao === 'ativas') {
            $alocacoes->havingRaw('SUM(COALESCE(PT.quantity, 0)) < asset_transactions.quantity');
        } elseif ($situacao === 'devolvidas') {
            $alocacoes->havingRaw('SUM(COALESCE(PT.quantity, 0)) >= asset_transactions.quantity');
        }

        // Mesmo default do Blade legado (`aaSorting:[[7,'desc']]` = allocated_at desc): a
        // alocacao mais recente e a que se procura.
        $alocacoes->orderBy('asset_transactions.transaction_datetime', 'desc');

        $hoje = \Carbon::now()->startOfDay();

        return $alocacoes->paginate(25)->withQueryString()->through(function ($row) use ($hoje) {
            $quantidade = (float) $row->quantity;
            // So devolucao da propria empresa (lote 0.4) — o residuo do §9 do RUNBOOK fechou.
            $devolvido = (float) $row->revoked_quantity;

            $prazo = $row->allocated_upto ? \Carbon::parse($row->allocated_upto)->startOfDay() : null;

            // "vencido" e decidido AQUI, com o relogio do servidor. Derivar no browser faria
            // o veredito depender do fuso da maquina de quem olha.
            $vencido = $prazo !== null && $devolvido < $quantidade && $prazo->lt($hoje);

            if ($devolvido >= $quantidade) {
                $situacaoLinha = 'devolvida';
            } elseif ($devolvido > 0) {
                $situacaoLinha = 'parcial';
            } else {
                $situacaoLinha = 'em_uso';
            }

            return [
                'id' => $row->id,
                'ref_no' => $row->ref_no,
                'bem' => $row->asset,
                'modelo' => $row->model,
                'categoria' => $row->category,
                'recebido_por' => trim((string) $row->receiver_name),
                'alocado_por' => trim((string) $row->provider_name),
                'quantidade' => $quantidade,
                'devolvido' => $devolvido,
                'alocado_em' => $row->allocated_at
                    ? $this->commonUtil->format_date($row->allocated_at, true)
                    : null,
                'prazo' => $row->allocated_upto
                    ? $this->commonUtil->format_date($row->allocated_upto)
                    : null,
                'motivo' => $row->reason,
                'situacao' => $situacaoLinha,
                'vencido' => $vencido,
            ];
        });
    }

    /**
     * Alocar: a tela de Alocacoes com o drawer "Alocar recurso" aberto (thread 18).
     *
     * Ate 2026-09-30 devolvia o fragmento de modal `asset_allocation.create` so sob `ajax()`.
     * Esse ramo nao convive com a tela React: o cliente Inertia manda `X-Requested-With`
     * SEMPRE, entao toda visita cairia nele. `?asset_id=` pre-seleciona o bem, como antes.
     *
     * @return \Inertia\Response
     */
    public function create(Request $request)
    {
        $business_id = (int) request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.create', 'asset.view');

        return $this->renderAlocacoes($request, $business_id, ['formulario' => [
            'modo' => 'alocar',
            'bens' => $this->bensParaAlocar($business_id),
            'pessoas' => $this->pessoas($business_id),
            'asset_id' => $request->filled('asset_id') ? (int) $request->input('asset_id') : null,
        ]]);
    }

    /**
     * Bens atribuiveis do business, com o saldo livre que o `Asset::forDropdown` calcula —
     * o MESMO numero que o Blade mostrava entre parenteses. Informativo: quem recusa e a
     * trava do `AssetAllocationService` (thread 02), no servidor. O drawer nao recalcula.
     */
    private function bensParaAlocar(int $business_id): array
    {
        $dropdown = Asset::forDropdown($business_id, true, false);
        $saida = [];
        foreach ($dropdown['assets'] as $id => $rotulo) {
            $saida[] = [
                'id' => (int) $id,
                // O rotulo vem como "Nome(3)" — o saldo vai em campo proprio.
                'nome' => (string) preg_replace('/\(-?\d+\)$/', '', (string) $rotulo),
                'saldo' => (float) ($dropdown['asset_quantity'][$id]['data-quantity'] ?? 0),
            ];
        }

        return $saida;
    }

    /** Quem pode receber o bem: usuarios do business (mesmo `User::forDropdown` do Blade). */
    private function pessoas(int $business_id): array
    {
        return collect(User::forDropdown($business_id, false))
            ->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => trim((string) $nome)])
            ->values()
            ->all();
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.create');

        try {
            // Wave 16 D4 — criacao delegada a AssetAllocationService.
            $this->allocationService->criar(
                $request,
                (int) $business_id,
                (int) request()->session()->get('user.id')
            );

            return redirect()
                ->action([\Modules\AssetManagement\Http\Controllers\AssetAllocationController::class, 'index'])
                ->with('status', ['success' => true,
                    'msg' => __('lang_v1.success'), ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Lote 0.1: bem/pessoa de outra empresa ou quantidade vazia/0 — erro por campo.
            throw $e;
        } catch (SaldoInsuficienteException $e) {
            // A recusa da trava (thread 02) chega ao DRAWER como erro do campo quantidade — ate
            // 2026-09-30 caia no `catch` generico e virava "algo deu errado", com a mensagem
            // PT-BR so no log (limite declarado no docblock da propria excecao). O Service ja
            // fez o rollback; aqui so se traduz. Nenhuma linha e gravada.
            return redirect()->back()->withErrors(['quantity' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(\App\Support\Privacy\PiiRedactor::class)->redact($e->getMessage()));

            return redirect()->back()
                ->with('status', ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ]);
        }
    }

    /**
     * Editar alocacao: a tela de Alocacoes com o drawer aberto em modo editar (thread 18).
     *
     * Mesmo motivo do `create()`. A alocacao entra ja escopada por business E por tipo —
     * id de outra empresa, ou de uma DEVOLUCAO, da 404. O `update()` e o de sempre.
     *
     * @param  int  $id
     * @return \Inertia\Response
     */
    public function edit(Request $request, $id)
    {
        $business_id = (int) request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.update', 'asset.view');

        $alocacao = AssetTransaction::where('business_id', $business_id)
            ->where('transaction_type', 'allocate')
            ->findOrFail($id);

        return $this->renderAlocacoes($request, $business_id, ['formulario' => [
            'modo' => 'editar',
            'bens' => $this->bensParaAlocar($business_id),
            'pessoas' => $this->pessoas($business_id),
            'asset_id' => (int) $alocacao->asset_id,
            'alocacao' => [
                'id' => (int) $alocacao->id,
                'ref_no' => (string) $alocacao->ref_no,
                'receiver' => (int) $alocacao->receiver,
                // NUMERO, nao string formatada: quem formata pro envio e o `paraNumUf` do front.
                'quantidade' => (float) $alocacao->quantity,
                'alocado_em' => $alocacao->transaction_datetime ? \Carbon::parse($alocacao->transaction_datetime)->format('Y-m-d\\TH:i') : '',
                'prazo' => $alocacao->allocated_upto ? \Carbon::parse($alocacao->allocated_upto)->format('Y-m-d') : '',
                'motivo' => (string) ($alocacao->reason ?? ''),
            ],
        ]]);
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

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.update');

        try {
            // Wave 16 D4 — atualizacao delegada a AssetAllocationService.
            $this->allocationService->atualizar($request, (int) $id, (int) $business_id);

            return redirect()
                ->action([\Modules\AssetManagement\Http\Controllers\AssetAllocationController::class, 'index'])
                ->with('status', ['success' => true,
                    'msg' => __('lang_v1.success'), ]);
        } catch (\Illuminate\Validation\ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            // Lote 0.1: erro por campo (bem/pessoa de outra empresa, quantidade 0) chega ao
            // drawer; alocacao de outra empresa ou devolucao no lugar de alocacao vira 404.
            throw $e;
        } catch (SaldoInsuficienteException $e) {
            // Mesma traducao do `store()` (erro no campo quantidade); o Service ja fez o rollback,
            // nada e gravado. Por excecao, nao por `return`: o metodo declara `Response`.
            throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(\App\Support\Privacy\PiiRedactor::class)->redact($e->getMessage()));

            return redirect()->back()
                ->with('status', ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ]);
        }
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

        if (! (auth()->user()->can('superadmin') || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'assetmanagement_module')))) {
            abort(403, 'Unauthorized action.');
        }
        self::exigir('asset.delete');

        if (request()->ajax()) {
            try {
                // Wave 16 D4 — remocao delegada a AssetAllocationService.
                $this->allocationService->remover((int) $id, (int) $business_id);
                $output = ['success' => true, 'msg' => __('lang_v1.success')];
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(\App\Support\Privacy\PiiRedactor::class)->redact($e->getMessage()));
                $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
            }

            return $output;
        }
    }
}

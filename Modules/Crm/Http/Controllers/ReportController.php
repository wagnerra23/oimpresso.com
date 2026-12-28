<?php

namespace Modules\Crm\Http\Controllers;

use App\Category;
use App\Contact;
use App\Services\FeatureFlagService;
use App\User;
use App\Utils\Util;
use DB;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\Crm\Entities\Schedule;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    /** Tela React dos Relatórios (thread Crm/13). Default OFF: ligar é o cutover do [W]. */
    private const FLAG_RELATORIOS = 'useV2CrmRelatorios';

    /**
     * All Utils instance.
     */
    protected $commonUtil;

    public function __construct(Util $commonUtil)
    {
        $this->commonUtil = $commonUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $is_admin = $this->commonUtil->is_admin(auth()->user(), $business_id);

        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        $statuses = Schedule::statusDropdown();

        // Thread Crm/13: com a flag ligada a tela abre em Inertia, depois do mesmo portão is_admin.
        // `?classico=1` mantém a Blade e os 4 endpoints ajax dela seguem iguais.
        if (! request()->boolean('classico')
            && app(FeatureFlagService::class)->isOn(self::FLAG_RELATORIOS, ['business_id' => $business_id])) {
            return $this->relatoriosInertia($business_id, $statuses);
        }

        return view('crm::reports.index')->with(compact('statuses'));
    }

    /**
     * Mesmo portão da tela (`index`): os dados dos relatórios só para o admin do negócio da
     * sessão. Antes os 4 endpoints ajax não checavam nada (achado C1, thread Crm/13).
     */
    private function abortSeNaoForAdmin(): void
    {
        $business_id = request()->session()->get('user.business_id');

        if (! $this->commonUtil->is_admin(auth()->user(), $business_id)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Lists follow ups count assigned to users.
     *
     * @return Response
     */
    public function followUpsByUser()
    {
        $this->abortSeNaoForAdmin();

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $statuses = Schedule::statusDropdown();
            $start_date = request()->get('start_date');
            $end_date = request()->get('end_date');
            // S-16: vira parte do HTML do link das colunas, então só número passa.
            $followup_category_id = ((int) request()->get('followup_category_id')) ?: null;

            $formatted_start_date = $this->commonUtil->format_date($start_date);
            $formatted_end_date = $this->commonUtil->format_date($end_date);

            $query = $this->consultaPorUsuario($business_id, $statuses, $start_date, $end_date, $followup_category_id);

            return Datatables::of($query)
                    ->filterColumn('full_name', function ($query, $keyword) {
                        $query->whereRaw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) like ?", ["%{$keyword}%"]);
                    })
                    ->editColumn('count_scheduled', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->count_scheduled.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?status=scheduled&start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->editColumn('count_open', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->count_open.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?status=open&start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->editColumn('count_cancelled', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->count_cancelled.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?status=cancelled&start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->editColumn('count_completed', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->count_completed.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?status=completed&start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->editColumn('count_nulled', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->count_nulled.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?status=none&start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->editColumn('total_follow_ups', function ($row) use ($formatted_start_date, $formatted_end_date, $followup_category_id) {
                        $html = $row->total_follow_ups.'<br/>';

                        $html .= '<a target="_blank" href="'.action([\Modules\Crm\Http\Controllers\ScheduleController::class, 'index'])."?start_date=$formatted_start_date&end_date=$formatted_end_date&assigned_to=$row->user_id&followup_category_id=$followup_category_id".'" >'.__('crm::lang.view').'</a>';

                        return $html;
                    })
                    ->rawColumns(['count_scheduled', 'count_open', 'count_cancelled', 'count_completed',
                        'count_nulled', 'total_follow_ups', ])
                    ->make(true);
        }
    }

    /**
     * Lists follow ups count assigned to contacts
     *
     * @return Response
     */
    public function followUpsContact()
    {
        $this->abortSeNaoForAdmin();

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $statuses = Schedule::statusDropdown();

            $query = $this->consultaPorContato($business_id, $statuses);

            return Datatables::of($query)
                    ->addColumn('contact_name', '@if(!empty($supplier_business_name)) {{$supplier_business_name}} <br> @endif {{$name}}')
                    ->rawColumns(['contact_name'])
                    ->filterColumn('contact_name', function ($query, $keyword) {
                        $query->where(function ($q) use ($keyword) {
                            $q->where('contacts.name', 'like', "%{$keyword}%")
                                ->orWhere('contacts.supplier_business_name', 'like', "%{$keyword}%");
                        });
                    })
                    ->make(true);
        }
    }

    /**
     * Lists leads to customer conversion count
     *
     * @return Response
     */
    public function leadToCustomerConversion()
    {
        $this->abortSeNaoForAdmin();

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $query = $this->consultaConversao($business_id);

            return Datatables::of($query)
                    ->filterColumn('full_name', function ($query, $keyword) {
                        $query->whereRaw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) like ?", ["%{$keyword}%"]);
                    })
                    ->make(true);
        }
    }

    /**
     * Lists leads to customer conversion details by a users
     *
     * @return Response
     */
    public function showLeadToCustomerConversionDetails($user_id)
    {
        $this->abortSeNaoForAdmin();

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $contacts = Contact::where('business_id', $business_id)
                            ->where('converted_by', $user_id)
                            ->orderBy('converted_on', 'desc')
                            ->get();

            return view('crm::reports.leads_to_customer_details')
                    ->with(compact('contacts'));
        }
    }

    /** Matriz por usuário — a mesma consulta que alimentava o DataTables da Blade. */
    private function consultaPorUsuario($business_id, $statuses, $start_date, $end_date, $followup_category_id)
    {
        $query = User::where('users.business_id', $business_id)
                    ->user()
                    ->where('is_cmmsn_agnt', 0)
                    ->join('crm_schedule_users as su', 'su.user_id', '=', 'users.id')
                    ->join('crm_schedules as follow_ups', 'follow_ups.id', '=', 'su.schedule_id')
                    ->select(
                        DB::raw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) as full_name"),
                        DB::raw('COUNT(su.id) as total_follow_ups'),
                        DB::raw('SUM( IF(follow_ups.status IS NULL AND follow_ups.id IS NOT NULL, 1, 0) ) as count_nulled'), 'users.id as user_id')
                    ->groupBy('users.id');

        //category filter
        if (! empty($followup_category_id)) {
            $query->where('followup_category_id', '=', $followup_category_id);
        }

        //date check.
        if (! empty($start_date) && ! empty($end_date)) {
            $query->whereDate('follow_ups.start_datetime', '>=', "$start_date")
                ->whereDate('follow_ups.start_datetime', '<=', "$end_date");
        }

        foreach ($statuses as $key => $value) {
            $query->addSelect(DB::raw("SUM(IF(follow_ups.status='$key', 1, 0)) as count_$key"));
        }

        return $query;
    }

    /** Matriz por contato — a mesma consulta que alimentava o DataTables da Blade. */
    private function consultaPorContato($business_id, $statuses)
    {
        $query = Contact::where('contacts.business_id', $business_id)
                    ->join('crm_schedules as follow_ups', 'follow_ups.contact_id', '=', 'contacts.id')
                    ->select(
                        'contacts.name',
                        'contacts.supplier_business_name',
                        DB::raw('COUNT(follow_ups.id) as total_follow_ups'),
                        DB::raw('SUM( IF(follow_ups.status IS NULL AND follow_ups.id IS NOT NULL, 1, 0) ) as count_nulled')
                    )->groupBy('contacts.id');

        foreach ($statuses as $key => $value) {
            $query->addSelect(DB::raw("SUM(IF(follow_ups.status='$key', 1, 0)) as count_$key"));
        }

        return $query;
    }

    /** Conversões por usuário — a mesma consulta que alimentava o DataTables da Blade. */
    private function consultaConversao($business_id)
    {
        $query = User::where('users.business_id', $business_id)
                    ->user()
                    ->where('is_cmmsn_agnt', 0)
                    ->join('contacts as c', 'c.converted_by', '=', 'users.id')
                    ->select(
                        DB::raw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) as full_name"),
                        DB::raw('COUNT(c.id) as total_conversions'),
                        'users.id as DT_RowId'
                    )->groupBy('users.id');

        return $query;
    }

    /**
     * Payload da tela React (thread Crm/13). As três matrizes saem das mesmas consultas dos endpoints
     * da Blade; o detalhe da conversão (`?convertido_por=ID`) sai da consulta do modal antigo.
     */
    private function relatoriosInertia($business_id, $statuses)
    {
        $inicio = request()->input('start_date');
        $fim = request()->input('end_date');
        $categoria = request()->input('followup_category_id');
        $contagens = fn ($r) => collect($statuses)->mapWithKeys(fn ($rotulo, $chave) => [$chave => (int) $r->{"count_{$chave}"}])
            ->put('outros', (int) $r->count_nulled)->put('total', (int) $r->total_follow_ups)->all();
        $nome = fn ($r) => trim(($r->supplier_business_name ? $r->supplier_business_name.', ' : '').$r->name);
        $convertidoPor = (int) request()->input('convertido_por');

        return Inertia::render('Crm/Relatorios/Index', [
            'filtros' => request()->only(['start_date', 'end_date', 'followup_category_id']),
            'status' => collect($statuses)->map(fn ($rotulo, $chave) => ['value' => (string) $chave, 'label' => (string) $rotulo])->values(),
            'categorias' => Inertia::defer(fn () => collect(Category::forDropdown($business_id, 'followup_category'))
                ->map(fn ($rotulo, $id) => ['value' => (string) $id, 'label' => (string) $rotulo])->values()),
            'por_usuario' => Inertia::defer(fn () => $this->consultaPorUsuario($business_id, $statuses, $inicio, $fim, $categoria)
                ->get()->map(fn ($r) => ['id' => (int) $r->user_id, 'nome' => trim((string) $r->full_name)] + $contagens($r))->values()),
            'por_contato' => Inertia::defer(fn () => $this->consultaPorContato($business_id, $statuses)
                ->orderByDesc('total_follow_ups')->limit(100)->get()
                ->map(fn ($r) => ['nome' => $nome($r)] + $contagens($r))->values()),
            'conversao' => Inertia::defer(fn () => $this->consultaConversao($business_id)->get()
                ->map(fn ($r) => ['id' => (int) $r->DT_RowId, 'nome' => trim((string) $r->full_name), 'total' => (int) $r->total_conversions])->values()),
            // Detalhe: contatos do negócio da sessão convertidos pelo usuário, mais recente primeiro.
            'convertidos' => fn () => $convertidoPor > 0 ? $this->convertidosPor($business_id, $convertidoPor) : null,
        ]);
    }

    /**
     * Detalhe da conversão: contatos do negócio da sessão convertidos pelo usuário, mais recente
     * primeiro — a mesma consulta do modal antigo (showLeadToCustomerConversionDetails).
     *
     * @return array<int, array{nome: string, convertido_em: string|null}>
     */
    private function convertidosPor($business_id, int $userId): array
    {
        return Contact::where('business_id', $business_id)->where('converted_by', $userId)
            ->orderBy('converted_on', 'desc')->get(['name', 'supplier_business_name', 'converted_on'])
            ->map(fn ($c) => [
                'nome' => trim(($c->supplier_business_name ? $c->supplier_business_name.', ' : '').$c->name),
                'convertido_em' => empty($c->converted_on) ? null : \Carbon\Carbon::parse($c->converted_on)->format('d/m/Y H:i'),
            ])->values()->all();
    }
}

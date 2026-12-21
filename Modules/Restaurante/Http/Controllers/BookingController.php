<?php

namespace Modules\Restaurante\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\CustomerGroup;
use App\Restaurant\Booking;
use App\Restaurant\ResTable;
use App\Services\FeatureFlagService;
use App\User;
use App\Utils\RestaurantUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class BookingController extends Controller
{
    /**
     * Flag do caminho React (thread restaurante/playbook/03, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF,
     * a Blade segue servindo. Ligar é toggle no GrowthBook (flag:set --biz=1), não deploy.
     *
     * @see memory/requisitos/Restaurante/RUNBOOK-reservas.md
     */
    private const FLAG_V2 = 'useV2RestauranteReservas';

    /** As situações que a reserva aceita (o enum da coluna). */
    private const SITUACOES = ['waiting', 'booked', 'completed', 'cancelled'];

    /**
     * All Utils instance.
     */
    protected $commonUtil;

    protected $restUtil;

    public function __construct(Util $commonUtil, RestaurantUtil $restUtil)
    {
        $this->commonUtil = $commonUtil;
        $this->restUtil = $restUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\View\View|\Inertia\Response|array<int, mixed>
     */
    public function index()
    {
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');

        $user_id = request()->has('user_id') ? request()->user_id : null;
        if (! auth()->user()->hasPermissionTo('crud_all_bookings') && ! $this->restUtil->is_admin(auth()->user(), $business_id)) {
            $user_id = request()->session()->get('user.id');
        }

        // `?classico=1` mantém a Blade alcançável com a flag ligada: criar, ver, mudar situação e excluir seguem nela.
        if (! request()->boolean('classico') && (! request()->ajax() || request()->inertia())
            && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return Inertia::render('Restaurante/Reservas/Index', [
                'reservas' => Inertia::defer(fn () => $this->reservasDoNegocio((int) $business_id, $user_id)),
                'locais' => BusinessLocation::forDropdown($business_id),
            ]);
        }

        // `! inertia()`: o Inertia v3 manda `X-Requested-With` em toda visita; sem esta perna o partial reload
        // da prop adiada caía no JSON do calendário (§5 2026-09-08, molde AccountController::index).
        if (request()->ajax() && ! request()->inertia()) {
            $filters = [
                'start_date' => request()->start,
                'end_date' => request()->end,
                'user_id' => $user_id,
                'location_id' => ! empty(request()->location_id) ? request()->location_id : null,
                'business_id' => $business_id,
            ];

            $events = $this->restUtil->getBookingsForCalendar($filters);

            return $events;
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $customers = Contact::customersDropdown($business_id, false);

        $correspondents = User::forDropdown($business_id, false);

        $types = Contact::getContactTypes();
        $customer_groups = CustomerGroup::forDropdown($business_id);

        return view('restaurant.booking.index', compact('business_locations', 'customers', 'correspondents', 'types', 'customer_groups'));
    }

    /**
     * Reservas do negócio para a tela React, do primeiro dia do mês corrente em diante.
     *
     * Mesmos filtros do calendário (RestaurantUtil::getBookingsForCalendar): negócio da sessão, reserva sem cliente
     * fica de fora e, com $user_id, só as que o usuário criou — a query de lá aplica `created_by` antes do OR de
     * correspondente/atendente, então o OR não amplia nada (RUNBOOK-reservas §10).
     *
     * @return list<array<string, mixed>>
     */
    private function reservasDoNegocio(int $business_id, $user_id): array
    {
        // Joins explícitos em vez das relações do Booking: `customer` vira INNER JOIN com contato não excluído (o
        // calendário pula reserva sem cliente) e `table` não é lido como propriedade — colide com Model::$table.
        $query = Booking::query()
            ->join('contacts as c', 'c.id', '=', 'bookings.contact_id')
            ->leftJoin('res_tables as rt', 'rt.id', '=', 'bookings.table_id')
            ->leftJoin('business_locations as bl', 'bl.id', '=', 'bookings.location_id')
            ->leftJoin('users as w', 'w.id', '=', 'bookings.waiter_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'bookings.correspondent_id')
            ->where('bookings.business_id', $business_id)
            ->whereNull('c.deleted_at')
            ->where('bookings.booking_start', '>=', now()->startOfMonth())
            ->orderBy('bookings.booking_start');

        if (! empty($user_id)) {
            $query->where('bookings.created_by', $user_id);
        }

        return $query->toBase()->get([
            'bookings.id', 'bookings.booking_start', 'bookings.booking_end', 'bookings.location_id', 'bookings.booking_status',
            'c.name as cliente', 'rt.name as mesa', 'bl.name as local',
            'w.surname as w_surname', 'w.first_name as w_first', 'w.last_name as w_last', 'w.id as w_id',
            'cu.first_name as cu_first', 'cu.last_name as cu_last', 'cu.id as cu_id', 'bookings.booking_note',
        ])->map(fn ($b) => [
            'id' => (int) $b->id,
            'inicio' => (string) $b->booking_start,
            'fim' => (string) $b->booking_end,
            'cliente' => $b->cliente,
            'mesa' => $b->mesa,
            'local_id' => (int) $b->location_id,
            'local' => $b->local,
            'atendente' => $b->w_id ? trim($b->w_surname.' '.$b->w_first.' '.$b->w_last) : null,
            'situacao' => $b->booking_status,
            'correspondente' => $b->cu_id ? trim($b->cu_first.' '.$b->cu_last) : null,
            'nota' => $b->booking_note,
        ])->values()->all();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function create()
    {
        // As opções da gaveta "Nova reserva" (UC-RESV-05), as mesmas que a Blade monta: clientes, usuários e, por
        // local, mesas e garçons. Tudo do negócio da sessão; o store confere cada id de novo.
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) request()->session()->get('user.business_id');
        $mesasLigadas = $this->commonUtil->isModuleEnabled('tables');
        $garconsLigados = $this->commonUtil->isModuleEnabled('service_staff');

        $porLocal = [];
        foreach (collect(BusinessLocation::forDropdown($business_id))->keys()->all() as $local) {
            $porLocal[$local] = [
                'mesas' => $mesasLigadas ? ResTable::where('business_id', $business_id)->where('location_id', $local)->pluck('name', 'id') : [],
                'garcons' => $garconsLigados ? $this->commonUtil->getServiceStaff($business_id, $local, true) : [],
            ];
        }

        return response()->json([
            'clientes' => Contact::customersDropdown($business_id, false),
            'correspondentes' => User::forDropdown($business_id, false),
            'por_local' => $porLocal,
        ]);
    }

    /** Quem não tem crud_all_bookings nem é Admin só mexe nas reservas que criou — a mesma regra do index. */
    private function minhasReservas(int $business_id)
    {
        $query = Booking::where('business_id', $business_id);
        if (! auth()->user()->hasPermissionTo('crud_all_bookings') && ! $this->restUtil->is_admin(auth()->user(), $business_id)) {
            $query->where('created_by', request()->session()->get('user.id'));
        }

        return $query;
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }
        // Tier 0 (UC-RESV-05): local, cliente, mesa, garçom e correspondente têm de ser do negócio da sessão. O store
        // legado gravava qualquer id que chegasse.
        $business_id = (int) $request->session()->get('user.business_id');
        $request->validate([
            'location_id' => ['required', Rule::in(collect(BusinessLocation::forDropdown($business_id))->keys()->all())],
            'contact_id' => ['required', Rule::exists('contacts', 'id')->where('business_id', $business_id)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')],
            'res_table_id' => ['nullable', Rule::exists('res_tables', 'id')->where('business_id', $business_id)->where('location_id', $request->input('location_id'))->whereNull('deleted_at')],
            'res_waiter_id' => ['nullable', Rule::exists('users', 'id')->where('business_id', $business_id)],
            'correspondent' => ['nullable', Rule::exists('users', 'id')->where('business_id', $business_id)],
            'booking_start' => ['required', 'string'],
            'booking_end' => ['required', 'string'],
            'booking_note' => ['nullable', 'string', 'max:2000'],
        ], $this->mensagens());

        // A gaveta manda ISO (datetime-local); a Blade, o formato da empresa. uf_datetime_input aceita os dois.
        // Fica FORA do try abaixo: o catch (\Exception) engolia a ValidationException e devolvia 200 success=0
        // em vez de 422 (UC-RESV-05, fim antes do início).
        try {
            $booking_start = $this->commonUtil->uf_datetime_input($request->input('booking_start'));
            $booking_end = $this->commonUtil->uf_datetime_input($request->input('booking_end'));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['booking_start' => 'Data ou hora inválida.']);
        }
        if ($booking_end < $booking_start) {
            throw ValidationException::withMessages(['booking_end' => 'O fim precisa ser depois do início.']);
        }

        try {
            if ($request->ajax()) {
                $user_id = request()->session()->get('user.id');

                $input = $request->input();
                $input['booking_note'] = $request->input('booking_note');
                $date_range = [$booking_start, $booking_end];

                //Check if booking is available for the required input
                $query = Booking::where('business_id', $business_id)
                                ->where('location_id', $input['location_id'])
                                ->where('contact_id', $input['contact_id'])
                                ->where(function ($q) use ($date_range) {
                                    $q->whereBetween('booking_start', $date_range)
                                    ->orWhereBetween('booking_end', $date_range);
                                });

                if (isset($input['res_table_id'])) {
                    $query->where('table_id', $input['res_table_id']);
                }

                $existing_booking = $query->first();
                if (empty($existing_booking)) {
                    $input['business_id'] = $business_id;
                    $input['created_by'] = $user_id;
                    $input['booking_start'] = $booking_start;
                    $input['booking_end'] = $booking_end;
                    $booking = Booking::createBooking($input);

                    $output = ['success' => 1,
                        'msg' => trans('lang_v1.added_success'),
                    ];

                    //Send notification to customer
                    if (isset($input['send_notification']) && $input['send_notification'] == 1) {
                        $output['send_notification'] = 1;
                        $output['notification_url'] = action([\App\Http\Controllers\NotificationController::class, 'getTemplate'], ['transaction_id' => $booking->id, 'template_for' => 'new_booking']);
                    }
                } else {
                    $time_range = $this->commonUtil->format_date($existing_booking->booking_start, true).' ~ '.
                                    $this->commonUtil->format_date($existing_booking->booking_end, true);

                    $output = ['success' => 0,
                        'msg' => trans(
                            'restaurant.booking_not_available',
                            ['customer_name' => $existing_booking->customer->name,
                                'booking_time_range' => $time_range, ]
                        ),
                    ];
                }
            } else {
                exit(__('messages.something_went_wrong'));
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  \int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $booking = Booking::where('business_id', $business_id)
                                ->where('id', $id)
                                ->with(['table', 'customer', 'correspondent', 'waiter', 'location'])
                                ->first();
            if (! empty($booking)) {
                $booking_start = $this->commonUtil->format_date($booking->booking_start, true);
                $booking_end = $this->commonUtil->format_date($booking->booking_end, true);

                $booking_statuses = [
                    'waiting' => __('lang_v1.waiting'),
                    'booked' => __('restaurant.booked'),
                    'completed' => __('restaurant.completed'),
                    'cancelled' => __('restaurant.cancelled'),
                ];

                return view('restaurant.booking.show', compact('booking', 'booking_start', 'booking_end', 'booking_statuses'));
            }
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Booking  $booking
     * @return \Illuminate\Http\Response
     */
    public function edit(Booking $booking)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Booking  $booking
     * @return array<string, mixed>
     */
    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }
        $request->validate(['booking_status' => ['required', Rule::in(self::SITUACOES)]], ['booking_status.in' => 'Situação inválida.']);
        try {
            $booking = $this->minhasReservas((int) $request->session()->get('user.business_id'))->find($id);
            if (empty($booking)) {
                return ['success' => 0, 'msg' => __('messages.something_went_wrong')];
            }
            $booking->booking_status = $request->booking_status;
            $booking->save();

            $output = ['success' => 1,
                'msg' => trans('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Booking  $booking
     * @return array<string, mixed>
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }
        try {
            $apagadas = $this->minhasReservas((int) request()->session()->get('user.business_id'))->where('id', $id)->delete();
            if ($apagadas === 0) {
                return ['success' => 0, 'msg' => __('messages.something_went_wrong')];
            }
            $output = ['success' => 1,
                'msg' => trans('lang_v1.deleted_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Retrieves todays bookings
     *
     * @param  \App\Booking  $booking
     * @return \Illuminate\Http\Response
     */
    public function getTodaysBookings()
    {
        if (! auth()->user()->can('crud_all_bookings') && ! auth()->user()->can('crud_own_bookings')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $user_id = request()->session()->get('user.id');
            $today = \Carbon::now()->format('Y-m-d');
            $query = Booking::where('business_id', $business_id)
                        ->where('booking_status', 'booked')
                        ->whereDate('booking_start', $today)
                        ->with(['table', 'customer', 'correspondent', 'waiter', 'location']);

            if (! empty(request()->location_id)) {
                $query->where('location_id', request()->location_id);
            }

            if (! auth()->user()->hasPermissionTo('crud_all_bookings') && ! $this->commonUtil->is_admin(auth()->user(), $business_id)) {
                $query->where(function ($query) use ($user_id) {
                    $query->where('created_by', $user_id)
                        ->orWhere('correspondent_id', $user_id)
                        ->orWhere('waiter_id', $user_id);
                });

                //$query->where('created_by', $user_id);
            }

            return Datatables::of($query)
                ->editColumn('table', function ($row) {
                    return ! empty($row->table->name) ? $row->table->name : '--';
                })
                ->editColumn('customer', function ($row) {
                    return ! empty($row->customer->name) ? $row->customer->name : '--';
                })
                ->editColumn('correspondent', function ($row) {
                    return ! empty($row->correspondent->user_full_name) ? $row->correspondent->user_full_name : '--';
                })
                ->editColumn('waiter', function ($row) {
                    return ! empty($row->waiter->user_full_name) ? $row->waiter->user_full_name : '--';
                })
                ->editColumn('location', function ($row) {
                    return ! empty($row->location->name) ? $row->location->name : '--';
                })
                ->editColumn('booking_start', function ($row) {
                    return $this->commonUtil->format_date($row->booking_start, true);
                })
                ->editColumn('booking_end', function ($row) {
                    return $this->commonUtil->format_date($row->booking_end, true);
                })
               ->removeColumn('id')
                ->make(true);
        }
    }

    /** Mensagens em PT para a gaveta mostrar no campo. */
    private function mensagens(): array
    {
        return [
            'location_id.required' => 'Escolha o local.',
            'location_id.in' => 'Escolha um local da sua empresa.',
            'contact_id.required' => 'Escolha o cliente.',
            'contact_id.exists' => 'Escolha um cliente da sua empresa.',
            'res_table_id.exists' => 'Escolha uma mesa deste local.',
            'res_waiter_id.exists' => 'Escolha um garçom da sua empresa.',
            'correspondent.exists' => 'Escolha um usuário da sua empresa.',
            'booking_start.required' => 'Informe o início.',
            'booking_end.required' => 'Informe o fim.',
        ];
    }
}

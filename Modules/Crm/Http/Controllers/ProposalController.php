<?php

namespace Modules\Crm\Http\Controllers;

use App\Media;
use App\Utils\ModuleUtil;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Crm\Entities\CrmContact;
use Modules\Crm\Entities\Proposal;
use Modules\Crm\Entities\ProposalTemplate;
use Modules\Crm\Http\Requests\StoreProposalRequest;
use Modules\Crm\Notifications\SendProposalNotification;
use App\Services\FeatureFlagService;
use App\Support\Privacy\PiiRedactor;
use Carbon\Carbon;
use Inertia\Inertia;
use Yajra\DataTables\Facades\DataTables;

class ProposalController extends Controller
{
    /**
     * Flag do caminho React (thread crm/playbook/14, F3). Convenção `useV2<Modulo><Tela>`.
     * Sem a chave no GrowthBook o FeatureFlagService cai no fallbackDefaults, que não a lista:
     * default OFF, a Blade segue servindo. Ligar é toggle no GrowthBook (flag:set), não deploy.
     *
     * @see memory/requisitos/Crm/RUNBOOK-propostas.md
     */
    private const FLAG_V2 = 'useV2CrmPropostas';

    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function index(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        $is_admin = $this->moduleUtil->is_admin(auth()->user(), $business_id);

        // O Inertia manda `X-Requested-With` junto do `X-Inertia`: `ajax()` sozinho mandaria a
        // visita da tela nova pro DataTables (§5 2026-09-08).
        if ($request->ajax() && ! $request->header('X-Inertia')) {
            $proposal = $this->propostasQuery((int) $business_id, $is_admin);

            return Datatables::of($proposal)
                ->addColumn(
                    'action',
                    function ($row) {
                        $html = '<a href="#" data-href="'.action([\Modules\Crm\Http\Controllers\ProposalController::class, 'show'], [$row->id]).'" data-container=".view_modal" class="btn-modal btn-info btn btn-sm">
                            <i class="fa fa-eye" aria-hidden="true"></i> '
                            .__('messages.view').
                            '</a>';

                        return $html;
                    }
                )
                ->editColumn('created_at', '{{@format_datetime($created_at)}}')
                ->filterColumn('sent_by_full_name', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->removeColumn('id')
                ->rawColumns(['action', 'created_at', 'sent_by_full_name'])
                ->make(true);
        }

        $proposal_template = ProposalTemplate::with(['media'])
                            ->where('business_id', $business_id)
                            ->first();

        // `?classico=1` mantém a Blade alcançável com a flag ligada (thread 14, F3).
        if (! $request->boolean('classico') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => $business_id])) {
            return $this->propostasInertia((int) $business_id, $is_admin, ! empty($proposal_template));
        }

        return view('crm::proposal.index')
            ->with(compact('proposal_template'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        return view('crm::create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(StoreProposalRequest $request)
    {
        // Wave 15 D8 Security — authorize() + validate() centralizados em StoreProposalRequest.
        $business_id = request()->session()->get('user.business_id');

        // Sem e-mail configurado a proposta ficava gravada como enviada e a tela dizia "erro":
        // quem tentava de novo gravava outra. Agora nada é gravado e a tela diz onde configurar.
        if (empty($request->session()->get('business.email_settings'))) {
            return $this->voltaDaProposta(0, 'O e-mail da empresa não está configurado. Configure em Configurações › Empresa › E-mail e envie de novo.');
        }

        $destino = CrmContact::where('business_id', $business_id)->find($request->input('contact_id'));
        if ($destino && ! $destino->canReceiveEmailNotification()) {
            return $this->voltaDaProposta(0, self::RECUSOU_EMAIL);
        }

        try {
            $input = $request->only(['subject', 'body', 'contact_id', 'cc', 'bcc']);
            $input['business_id'] = $business_id;
            $input['sent_by'] = request()->session()->get('user.id');

            DB::beginTransaction();
            // Clique duplo: o segundo espera o primeiro e reconhece a proposta igual do último minuto.
            DB::table('contacts')->where('business_id', $business_id)->where('id', $input['contact_id'])->lockForUpdate()->value('id');
            $repetida = Proposal::where('business_id', $business_id)
                ->where('contact_id', $input['contact_id'])
                ->where('sent_by', $input['sent_by'])
                ->where('subject', $input['subject'])
                ->where('body', $input['body'])
                ->where('created_at', '>=', now()->subMinute())
                ->exists();
            if ($repetida) {
                DB::commit();

                return $this->voltaDaProposta(1, 'Esta proposta já foi enviada agora há pouco.');
            }
            $proposal = Proposal::create($input);

            //if template media available make a copy of it for proposal
            $proposal_template = ProposalTemplate::with(['media'])
                                    ->where('business_id', $business_id)
                                    ->first();

            if ($proposal_template && $proposal_template->media->count() > 0) {
                $file_names = [];
                foreach ($proposal_template->media as $media) {
                    $doc_name = time().'_'.$media->display_name;
                    $file_names[] = $doc_name;
                    copy(public_path('uploads/media/').basename((string) $media->file_name), public_path('uploads/media/').$doc_name);
                }

                Media::attachMediaToModel($proposal, $business_id, $file_names);
            }

            if (! empty($proposal)) {
                $contact = CrmContact::where('business_id', $business_id)
                            ->find($proposal->contact_id);

                $proposal_with_media = Proposal::with(['media'])
                                        ->where('business_id', $business_id)
                                        ->find($proposal->id);

                $contact->notify(new SendProposalNotification($proposal_with_media));
            }

            // Só grava depois que o e-mail saiu: envio que falha não deixa proposta "enviada" na lista.
            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (proposal toca contato + valores).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $this->voltaDaProposta($output['success'], $output['msg']);
    }

    /** LGPD: a mesma regra da campanha. Só o "não" gravado na ficha barra; sem resposta, segue. */
    private const RECUSOU_EMAIL = 'Este contato pediu para não receber e-mail. A proposta não foi enviada.';

    private function voltaDaProposta(int $sucesso, string $msg)
    {
        return redirect()
            ->action([\Modules\Crm\Http\Controllers\ProposalController::class, 'index'])
            ->with('status', ['success' => $sucesso, 'msg' => $msg]);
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
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $proposal = Proposal::with(['media'])
                        ->join('contacts', function ($j) {
                            // S-01: o contato da proposta só entra se for do mesmo negócio.
                            $j->on('crm_proposals.contact_id', '=', 'contacts.id')
                                ->on('contacts.business_id', '=', 'crm_proposals.business_id');
                        })
                        ->join('users', 'crm_proposals.sent_by', '=', 'users.id')
                        ->where('crm_proposals.business_id', $business_id)
                        ->where('crm_proposals.id', $id)
                        // S-06: a mesma regra da lista; quem não é Admin abre só as que enviou.
                        ->when(! $this->moduleUtil->is_admin(auth()->user(), $business_id), fn ($q) => $q->where('crm_proposals.sent_by', auth()->user()->id))
                        ->select('contacts.name as contact', 'crm_proposals.subject as subject', 'crm_proposals.created_at as created_at', DB::raw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) as sent_by_full_name"), 'crm_proposals.body as body', 'crm_proposals.id', 'crm_proposals.cc', 'crm_proposals.bcc')
                        ->first();
            abort_if(empty($proposal), 404);

            return view('crm::proposal.show')
                ->with(compact('proposal'));
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        return view('crm::edit');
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
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        //
    }

    /**
     * Reenviar a proposta pela gaveta da tela React (onda F-backend, UC-CRMPRO-09). Mesmo canal do
     * envio original (`SendProposalNotification` ao contato), mesmo escopo da lista (negócio da sessão
     * e "só as que enviei" para quem não é Admin#) e a permissão de mandar (`crm.access_proposal`).
     * Proposta de outro negócio ou de colega dá 404; contato de outro negócio nunca é notificado.
     */
    public function reenviar($id)
    {
        $business_id = (int) request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))
            || ! auth()->user()->can('crm.access_proposal')) {
            abort(403, 'Unauthorized action.');
        }

        $is_admin = $this->moduleUtil->is_admin(auth()->user(), $business_id);
        $visivel = $this->propostasQuery($business_id, $is_admin)->where('crm_proposals.id', (int) $id)->exists();
        abort_unless($visivel, 404);

        $proposta = Proposal::with(['media'])->where('business_id', $business_id)->findOrFail((int) $id);
        $contato = CrmContact::where('business_id', $business_id)->find($proposta->contact_id);
        abort_if(empty($contato), 404);

        if (! $contato->canReceiveEmailNotification()) {
            return response()->json(['success' => false, 'msg' => self::RECUSOU_EMAIL], 422);
        }

        // A SendProposalNotification configura o e-mail da empresa no construtor e cai com 500 se
        // ele não existe; aqui a falta vira um aviso que diz onde configurar.
        if (empty(request()->session()->get('business.email_settings'))) {
            return response()->json(['success' => false, 'msg' => 'O e-mail da empresa não está configurado. Configure em Configurações › Empresa › E-mail e reenvie.'], 422);
        }

        try {
            $contato->notify(new SendProposalNotification($proposta));
        } catch (\Throwable $e) {
            \Log::warning('crm.propostas.reenviar falhou', ['business_id' => $business_id, 'proposal_id' => $proposta->id, 'erro' => $e->getMessage()]);

            return response()->json(['success' => false, 'msg' => 'Não foi possível reenviar a proposta. Confira o e-mail da empresa e tente de novo.'], 500);
        }

        return response()->json(['success' => true, 'msg' => 'Proposta reenviada para '.$contato->name.'.']);
    }

    /**
     * Propostas que o usuário pode ver: `business_id` da sessão + "só as que enviei" para quem
     * não é `Admin#` — a MESMA consulta da DataTable da Blade e da tela React (thread 14, F3).
     */
    private function propostasQuery(int $business_id, bool $is_admin)
    {
        $proposal = Proposal::join('contacts', function ($j) {
                            // S-01: proposta cujo contato é de outro negócio não aparece (nem o nome dele).
                            $j->on('crm_proposals.contact_id', '=', 'contacts.id')
                                ->on('contacts.business_id', '=', 'crm_proposals.business_id');
                        })
                        ->join('users', 'crm_proposals.sent_by', '=', 'users.id')
                        ->where('crm_proposals.business_id', $business_id)
                        ->select('contacts.name', 'crm_proposals.subject', 'crm_proposals.created_at',
                            'crm_proposals.id', DB::raw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) as sent_by_full_name"));

        if (! $is_admin) {
            $proposal->where('crm_proposals.sent_by', auth()->user()->id);
        }

        return $proposal;
    }

    /**
     * Lista de propostas em Inertia. A lista e o drawer (`?proposta=ID`) saem da MESMA consulta,
     * então o detalhe herda o escopo da lista — diferente do `show()` da Blade, que não filtra
     * por quem enviou (RUNBOOK-propostas §10).
     *
     * @return \Inertia\Response
     */
    private function propostasInertia(int $business_id, bool $is_admin, bool $tem_modelo)
    {
        $busca = trim((string) request()->input('q', ''));
        $base = $this->propostasQuery($business_id, $is_admin)->withCount('media');
        if ($busca !== '') {
            $base->where(function ($w) use ($busca) {
                $w->where('contacts.name', 'like', "%{$busca}%")
                    ->orWhere('crm_proposals.subject', 'like', "%{$busca}%")
                    ->orWhereRaw("CONCAT(COALESCE(users.surname, ''), ' ', COALESCE(users.first_name, ''), ' ', COALESCE(users.last_name, '')) like ?", ["%{$busca}%"]);
            });
        }

        $data = fn ($d) => empty($d) ? null : Carbon::parse($d)->format('d/m/Y H:i');
        $linha = fn ($p) => [
            'id' => $p->id,
            'contato' => $p->name,
            'assunto' => $p->subject,
            'enviado_por' => trim((string) $p->sent_by_full_name),
            'data' => $data($p->created_at),
            'anexos' => (int) $p->media_count,
        ];

        $propostaId = (int) request()->input('proposta');

        return Inertia::render('Crm/Propostas/Index', [
            'filtros' => request()->only(['q']),
            'pode_enviar' => $tem_modelo && auth()->user()->can('crm.access_proposal'),
            // Reenviar a proposta da gaveta (UC-CRMPRO-09) não depende do modelo: reusa o corpo já enviado.
            'pode_reenviar' => (bool) auth()->user()->can('crm.access_proposal'),
            'propostas' => Inertia::defer(fn () => (clone $base)
                ->orderByDesc('crm_proposals.created_at')
                ->paginate(25)
                ->withQueryString()
                ->through($linha)),
            // Drawer: a consulta da lista filtrada pelo id. Proposta de outro negócio, ou de
            // colega para quem não é Admin#, dá `null` — o drawer não abre.
            'proposta' => fn () => $propostaId > 0
                ? $this->detalheProposta($this->propostasQuery($business_id, $is_admin)
                    ->addSelect('crm_proposals.body', 'crm_proposals.cc', 'crm_proposals.bcc')
                    ->with('media')
                    ->where('crm_proposals.id', $propostaId)
                    ->first(), $linha)
                : null,
        ]);
    }

    /**
     * Detalhe do drawer. O corpo vem do editor do modelo como HTML; a tela recebe só o texto
     * (fim de bloco vira quebra de linha) — o drawer não injeta HTML cru, ao contrário do
     * `{!! !!}` da Blade.
     */
    private function detalheProposta($p, callable $linha): ?array
    {
        if (! $p) {
            return null;
        }
        $p->media_count = $p->media->count();
        $html = preg_replace('#<\s*(br|/p|/div|/li|/h[1-6])[^>]*>#i', PHP_EOL, (string) $p->body);
        $texto = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $linha($p) + [
            'cc' => $p->cc,
            'bcc' => $p->bcc,
            'corpo' => trim($texto),
            'arquivos' => $p->media->map(fn ($m) => ['nome' => $m->display_name, 'url' => $m->display_url])->values()->all(),
        ];
    }
}

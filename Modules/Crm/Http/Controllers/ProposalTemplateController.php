<?php

namespace Modules\Crm\Http\Controllers;

use App\Media;
use App\Utils\ModuleUtil;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Crm\Entities\CrmContact;
use Modules\Crm\Entities\ProposalTemplate;
use App\Support\Privacy\PiiRedactor;
use App\Services\FeatureFlagService;
use Inertia\Inertia;

class ProposalTemplateController extends Controller
{
    /** Tela React do Modelo de proposta (RUNBOOK-modelo-proposta). `?classico=1` mantém a Blade. */
    private const FLAG_V2 = 'useV2CrmModeloProposta';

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
     * @return \Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        $proposal_template = $this->__getProposalTemplate($business_id);

        if (! request()->boolean('classico') && app(FeatureFlagService::class)->isOn(self::FLAG_V2, ['business_id' => (int) $business_id])) {
            $user = auth()->user();

            return Inertia::render('Crm/ModeloProposta/Index', [
                'modelo' => $this->modeloParaTela($proposal_template),
                'pode_editar' => (bool) $user->can('crm.add_proposal_template'),
                'pode_mandar' => (bool) $user->can('crm.access_proposal'),
            ]);
        }

        return view('crm::proposal_template.index')
            ->with(compact('proposal_template'));
    }

    /**
     * Modelo da empresa para a tela React. O corpo vem do editor como HTML; a tela recebe só o
     * texto (fim de bloco vira quebra de linha), como o drawer de Propostas — nada de HTML cru.
     */
    private function modeloParaTela(?ProposalTemplate $t): ?array
    {
        if (! $t) {
            return null;
        }
        $html = preg_replace('#<\s*(br|/p|/div|/li|/h[1-6])[^>]*>#i', PHP_EOL, (string) $t->body);
        $texto = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return [
            'assunto' => (string) $t->subject,
            'cc' => $t->cc ?: null,
            'bcc' => $t->bcc ?: null,
            'corpo' => trim($texto),
            'atualizado_em' => $t->updated_at ? $t->updated_at->format('d/m/Y H:i') : null,
            // `media` já vem carregada por __getProposalTemplate (with(['media'])).
            'anexos' => collect($t->getRelation('media'))->map(fn ($m) => ['nome' => $m->display_name, 'url' => $m->display_url])->values()->all(),
        ];
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('crm.add_proposal_template'))) {
            abort(403, 'Unauthorized action.');
        }

        if (! empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'index'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.template_is_already_created'),
                ]);
        }

        return view('crm::proposal_template.create');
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
        if (! (auth()->user()->can('crm.add_proposal_template'))) {
            abort(403, 'Unauthorized action.');
        }

        if (! empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'index'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.template_is_already_created'),
                ]);
        }

        $request->validate([
            'subject' => 'required',
            'body' => 'required',
        ]);

        try {
            $input = $request->only(['subject', 'body']);
            $input['business_id'] = $business_id;
            $input['created_by'] = request()->session()->get('user.id');

            $attachments = $request->file('attachments');

            DB::beginTransaction();
            $proposal_template = ProposalTemplate::create($input);
            if (! empty($attachments)) {
                Media::uploadMedia($business_id, $proposal_template, request(), 'attachments');
            }
            DB::commit();
            $output = ['success' => 1,
                'msg' => __('lang_v1.success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (template tem placeholder PII).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        return view('crm::show');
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
     * Gaveta do modelo de proposta na tela React (onda F-backend, UC-CRMMOD-07). Devolve o que a
     * gaveta edita, com o corpo já em texto (como a tela mostra). Só o modelo da empresa da sessão.
     */
    public function dados()
    {
        abort_unless(auth()->user()->can('crm.add_proposal_template'), 403);
        $business_id = (int) request()->session()->get('user.business_id');
        $modelo = $this->__getProposalTemplate($business_id);
        abort_if(empty($modelo), 404);

        $tela = $this->modeloParaTela($modelo);

        return response()->json([
            'assunto' => $tela['assunto'],
            'cc' => $tela['cc'],
            'bcc' => $tela['bcc'],
            'corpo' => $tela['corpo'],
        ]);
    }

    /**
     * Grava a gaveta (UC-CRMMOD-07). O corpo chega como texto e é guardado como HTML escapado
     * (um parágrafo por bloco, quebra de linha vira `<br>`): nada do que o usuário digita vira tag.
     * Anexos seguem no editor completo (`/crm/edit-proposal-template`).
     */
    public function salvarDados(Request $request)
    {
        abort_unless(auth()->user()->can('crm.add_proposal_template'), 403);
        $business_id = (int) $request->session()->get('user.business_id');
        $modelo = ProposalTemplate::where('business_id', $business_id)->first();
        abort_if(empty($modelo), 404);

        $dados = $request->validate([
            'assunto' => ['required', 'string', 'max:191'],
            'cc' => ['nullable', 'string', 'max:191'],
            'bcc' => ['nullable', 'string', 'max:191'],
            'corpo' => ['required', 'string', 'max:65000'],
        ], [], ['assunto' => 'assunto', 'corpo' => 'corpo', 'cc' => 'cópia', 'bcc' => 'cópia oculta']);

        $modelo->subject = $dados['assunto'];
        $modelo->cc = $dados['cc'] ?? null;
        $modelo->bcc = $dados['bcc'] ?? null;
        $modelo->body = self::textoParaHtml($dados['corpo']);
        $modelo->save();

        return response()->json(['success' => true, 'msg' => 'Modelo de proposta salvo.']);
    }

    /** Texto da gaveta → HTML seguro: blocos separados por linha em branco viram `<p>`, o resto `<br>`. */
    public static function textoParaHtml(string $texto): string
    {
        $blocos = preg_split('/\R{2,}/', trim(str_replace("\r\n", "\n", $texto)));

        return collect($blocos)
            // `<br>` sem o "\n" que o nl2br deixa, e `\n` entre parágrafos: a leitura (`modeloParaTela`)
            // devolve exatamente o texto digitado — ida e volta sem dobrar linha.
            ->map(fn ($b) => '<p>'.str_replace("\n", '', nl2br(e(trim($b)), false)).'</p>')
            ->implode("\n");
    }

    private function __getProposalTemplate($business_id)
    {
        $proposal_template = ProposalTemplate::with(['media'])
                                ->where('business_id', $business_id)
                                ->first();

        return $proposal_template;
    }

    public function getEdit()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('crm.add_proposal_template'))) {
            abort(403, 'Unauthorized action.');
        }

        if (empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'create'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.please_add_template'),
                ]);
        }

        $proposal_template = $this->__getProposalTemplate($business_id);

        return view('crm::proposal_template.edit')
            ->with(compact('proposal_template'));
    }

    public function postEdit(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('crm.add_proposal_template'))) {
            abort(403, 'Unauthorized action.');
        }

        if (empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'create'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.please_add_template'),
                ]);
        }

        $request->validate([
            'subject' => 'required',
            'body' => 'required',
        ]);

        try {
            $input = $request->only(['subject', 'body', 'cc', 'bcc']);

            $attachments = $request->file('attachments');

            DB::beginTransaction();
            $proposal_template = ProposalTemplate::where('business_id', $business_id)
                                        ->first();

            $proposal_template->subject = $input['subject'];
            $proposal_template->body = $input['body'];
            $proposal_template->cc = $input['cc'];
            $proposal_template->bcc = $input['bcc'];
            $proposal_template->save();

            if (! empty($attachments)) {
                Media::uploadMedia($business_id, $proposal_template, request(), 'attachments');
            }
            DB::commit();
            $output = ['success' => 1,
                'msg' => __('lang_v1.updated'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            // D7 LGPD: redaciona PII em mensagens de erro antes de logar (template tem placeholder PII).
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.app(PiiRedactor::class)->redact($e->getMessage()));

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'index'])
            ->with('status', $output);
    }

    public function getView()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        if (empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'create'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.please_add_template'),
                ]);
        }

        $proposal_template = $this->__getProposalTemplate($business_id);

        return view('crm::proposal_template.view')
            ->with(compact('proposal_template'));
    }

    public function send()
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        if (empty($this->__getProposalTemplate($business_id))) {
            return redirect()
                ->action([\Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'create'])
                ->with('status', ['success' => 0,
                    'msg' => __('crm::lang.please_add_template'),
                ]);
        }

        $proposal_template = $this->__getProposalTemplate($business_id);

        $contacts = CrmContact::getCustomerAndLeadsDropdown($business_id);

        return view('crm::proposal_template.send')
            ->with(compact('proposal_template', 'contacts'));
    }

    public function deleteProposalMedia(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');
        if (! (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'crm_module'))) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                Media::deleteMedia($business_id, $id);

                $output = ['success' => true,
                    'msg' => __('lang_v1.success'),
                ];
            } catch (\Exception $e) {
                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }
}

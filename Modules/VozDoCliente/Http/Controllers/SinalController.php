<?php

namespace Modules\VozDoCliente\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Scopes\ScopeByBusiness;
use Inertia\Inertia;
use Inertia\Response;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Http\Requests\StoreSinalRequest;
use Modules\Whatsapp\Entities\ClientFeedback;

/**
 * SinalController — grava o sinal e mostra a caixa de triagem.
 *
 * Tier 0 ({@see ADR 0093}): o `business_id` é resolvido AQUI, explicitamente, a
 * partir da sessão — nunca aceito do request. Cliente não escolhe de que
 * business é o sinal que está mandando.
 */
class SinalController extends Controller
{
    /** Situações aceitas em `?situacao=` (ausente = todas). */
    private const SITUACOES = [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO, Sinal::STATUS_FECHADO];

    /**
     * Caixa de triagem — os sinais deste business, pendentes primeiro, na Page
     * `VozDoCliente/Caixa`.
     *
     * Cutover (F5 do MWART, 2026-10-27): a Blade `vozdocliente::caixa`, a flag
     * `useV2VozDoClienteCaixa` e o `?legacy=1` saíram. A flag valia `true` para
     * todas as empresas desde o cutover [W] de 2026-10-13 (14 dias de canário).
     *
     * A permissão é checada antes de qualquer consulta: quem não pode ver não lê nada.
     */
    public function index(): Response
    {
        abort_unless(
            auth()->user()->can('superadmin') || auth()->user()->can('vozdocliente.triar'),
            403
        );

        // Superadmin vê a caixa única de todas as empresas (decisão [W] 2026-12-11, "juntar
        // empresas"); quem só tem `vozdocliente.triar` continua vendo só o negócio da sessão.
        if (auth()->user()->can('superadmin')) {
            return $this->caixaInertia(null);
        }

        $businessId = session('user.business_id') ?? session('business.id');

        return $this->caixaInertia((int) $businessId);
    }

    /**
     * Ponto de partida de toda consulta da caixa.
     *
     * Com negócio: o global scope de Sinal filtra (provado por SinalCrossTenantTest) e o
     * `where` explícito é redundante de propósito — defesa em profundidade se o scope sumir.
     * Sem negócio (`null`): só o superadmin chega aqui, pelo `index()`.
     */
    private function base(?int $businessId)
    {
        if ($businessId === null) {
            // SUPERADMIN: caixa única de todas as empresas — decisão [W] 2026-12-11. Só o
            // index() passa null, e só depois de conferir can('superadmin').
            return Sinal::withoutGlobalScope('business_id');
        }

        return Sinal::query()->where('voz_sinais.business_id', $businessId);
    }

    /**
     * A caixa também lê o feedback do WhatsApp e do formulário por link (`clients_feedbacks`,
     * módulo Whatsapp) — decisão [W] 2026-12-11, "juntar". Só leitura: a triagem desses
     * relatos segue em /atendimento/feedback. Sem o módulo ou sem a tabela, a caixa mostra
     * só os relatos do botão.
     */
    private function feedbackDisponivel(): bool
    {
        return class_exists(ClientFeedback::class) && Schema::hasTable('clients_feedbacks');
    }

    /** Mesma regra de negócio de base(), para `clients_feedbacks` (SoftDeletes segue valendo). */
    private function baseFeedback(?int $businessId)
    {
        if ($businessId === null) {
            // SUPERADMIN: caixa única de todas as empresas — decisão [W] 2026-12-11. Só o
            // index() passa null, e só depois de conferir can('superadmin').
            return ClientFeedback::withoutGlobalScope(ScopeByBusiness::class);
        }

        return ClientFeedback::query()->where('clients_feedbacks.business_id', $businessId);
    }

    /**
     * As 6 situações do feedback (novo · triaged · backlog · in_progress · resolved · closed)
     * nas 3 da caixa: novo = pendente; resolvido/fechado = fechado; o resto = triado.
     */
    private const SITUACAO_FEEDBACK = "CASE WHEN clients_feedbacks.status = 'novo' THEN 'pending'"
        . " WHEN clients_feedbacks.status IN ('resolved', 'closed') THEN 'closed' ELSE 'triaged' END";

    /**
     * O que a caixa mostra e em que ordem: relatos do botão + feedback do WhatsApp/formulário,
     * num UNION ALL com as mesmas colunas, depois o nome da empresa. Ordenação por CASE e não
     * `FIELD()`, que é MySQL-only e quebraria o SQLite.
     */
    private function consultaDaCaixa(?int $businessId, ?string $situacao)
    {
        $relatos = $this->base($businessId)->select([
            'voz_sinais.id', 'voz_sinais.business_id', 'voz_sinais.canal as origem',
            'voz_sinais.created_at as quando', 'voz_sinais.autor_nome as autor', 'voz_sinais.texto',
            'voz_sinais.url_vista as onde', 'voz_sinais.tela', 'voz_sinais.tipo',
            'voz_sinais.severidade', 'voz_sinais.status', 'voz_sinais.triado_para_us as us',
        ])->toBase();

        if ($this->feedbackDisponivel()) {
            $relatos->unionAll($this->baseFeedback($businessId)->select([
                'clients_feedbacks.id', 'clients_feedbacks.business_id', 'clients_feedbacks.canal as origem',
                'clients_feedbacks.created_at as quando', 'clients_feedbacks.reporter_name as autor',
                'clients_feedbacks.literal as texto', 'clients_feedbacks.url_seen as onde',
                'clients_feedbacks.tela_afetada as tela', DB::raw('NULL as tipo'),
                'clients_feedbacks.severity_nng as severidade', DB::raw(self::SITUACAO_FEEDBACK . ' as status'),
                'clients_feedbacks.mcp_task_id as us',
            ])->toBase());
        }

        return DB::query()->fromSub($relatos, 'r')
            ->leftJoin('business', 'business.id', '=', 'r.business_id')
            ->select('r.*', 'business.name as empresa')
            ->when($situacao, fn ($q) => $q->where('r.status', $situacao))
            ->orderByRaw("CASE r.status WHEN 'pending' THEN 0 WHEN 'triaged' THEN 1 ELSE 2 END")
            ->orderByDesc('r.quando')
            ->orderByDesc('r.id');
    }

    /**
     * Page React da caixa. `contagem` é eager (um GROUP BY indexado em
     * business_id+status); a lista paginada é adiada (Inertia::defer) e é o que o
     * chip de situação recarrega. `$businessId` nulo = superadmin, todas as empresas.
     */
    private function caixaInertia(?int $businessId): Response
    {
        $todas = $businessId === null;
        $situacao = request()->query('situacao');
        $situacao = in_array($situacao, self::SITUACOES, true) ? $situacao : null;
        $limiar = (int) config('vozdocliente.severidade_que_exige_triagem', 3);

        $porStatus = $this->base($businessId)
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $alta = $this->base($businessId)
            ->where('severidade', '>=', $limiar)->count();

        if ($this->feedbackDisponivel()) {
            $doFeedback = $this->baseFeedback($businessId)->toBase()
                ->selectRaw(self::SITUACAO_FEEDBACK . ' AS situacao, COUNT(*) AS n')
                ->groupByRaw(self::SITUACAO_FEEDBACK)->pluck('n', 'situacao');
            $porStatus = collect(self::SITUACOES)->mapWithKeys(fn ($st) => [
                $st => (int) ($porStatus[$st] ?? 0) + (int) ($doFeedback[$st] ?? 0),
            ]);
            $alta += $this->baseFeedback($businessId)->where('severity_nng', '>=', $limiar)->count();
        }

        return Inertia::render('VozDoCliente/Caixa', [
            'filtro' => $situacao,
            'todas_empresas' => $todas,
            'limiar_alta' => $limiar,
            'contagem' => [
                'total' => (int) $porStatus->sum(),
                'pending' => (int) ($porStatus[Sinal::STATUS_PENDENTE] ?? 0),
                'triaged' => (int) ($porStatus[Sinal::STATUS_TRIADO] ?? 0),
                'closed' => (int) ($porStatus[Sinal::STATUS_FECHADO] ?? 0),
                'alta' => $alta,
            ],
            'sinais' => Inertia::defer(fn () => $this->consultaDaCaixa($businessId, $situacao)
                ->paginate(30)->withQueryString()
                ->through(fn ($r) => [
                    'id' => (int) $r->id,
                    // sistema (botão "Reclamar ou sugerir") · whatsapp · web_form (formulário por link).
                    'origem' => $r->origem,
                    // Nome da empresa do relato — a tela só mostra a coluna na caixa de todas.
                    'empresa' => $r->empresa,
                    'quando' => $r->quando ? Carbon::parse($r->quando)->toIso8601String() : null,
                    'autor' => $r->autor,
                    'texto' => $r->texto,
                    'onde' => $r->onde,
                    // Colunas do botão (2026-12-02) — nulas nos sinais antigos e no feedback.
                    'tela' => $r->tela,
                    'tipo' => $r->tipo,
                    'severidade' => $r->severidade === null ? null : (int) $r->severidade,
                    'status' => $r->status,
                    'us' => $r->us,
                ])),
        ]);
    }

    /** Resposta do botão "Reclamar ou sugerir" — a mesma no toast do JSON e no flash da Blade. */
    public const MSG_RECEBIDO = 'Recebido. Obrigado — isso vai para a fila de melhorias.';

    public function store(StoreSinalRequest $request): RedirectResponse|JsonResponse
    {
        $businessId = (int) (session('user.business_id') ?? session('business.id'));

        // Sem business em sessão não há a quem pertencer o sinal — gravar com
        // business 0 criaria linha órfã invisível pro global scope (Tier 0).
        abort_if($businessId <= 0, 403, 'Sessao sem business — sinal nao pode ser gravado.');

        $dados = $request->validated();
        $texto = (string) $dados['texto'];

        // Dedup: mesmo business + mesmo texto = o mesmo sinal. `firstOrCreate`
        // sobre a unique (business_id, hash_origem) evita que reenvio por
        // impaciência (clicar duas vezes) vire duas linhas na caixa.
        //
        // SEM `withoutGlobalScope` de propósito: o business do scope e o daqui
        // são o mesmo (ambos da sessão), então o scope é redundante — e furar o
        // scope sem necessidade é o que a proibição Tier 0 barra.
        //
        // `firstOrNew` + `forceFill` (e não `firstOrCreate`): `tipo` e `tela` não estão no
        // `$fillable` de Sinal, e tocar o Model acorda a dívida grandfathered do
        // MultiTenantScopeArchitectureTest. O business continua vindo da sessão, explícito.
        $sinal = Sinal::firstOrNew([
            'business_id' => $businessId,
            'hash_origem' => Sinal::hashDe($businessId, $texto),
        ]);

        if (! $sinal->exists) {
            $sinal->forceFill([
                'user_id'    => auth()->id(),
                'autor_nome' => auth()->user()->first_name ?? null,
                'canal'      => 'sistema',
                'tipo'       => $dados['tipo'] ?? 'problema',
                'texto'      => $texto,
                'severidade' => $dados['severidade'] ?? null,
                'url_vista'  => $dados['url_vista'] ?? $request->headers->get('referer'),
                'tela'       => $dados['tela'] ?? null,
                'status'     => Sinal::STATUS_PENDENTE,
            ])->save();
        }

        // O botão do shell manda por fetch JSON (sem visita Inertia): uma visita recarregaria
        // a tela em que a pessoa estava e poderia perder o que ela digitou ali.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true, 'id' => $sinal->id, 'msg' => self::MSG_RECEBIDO], $sinal->wasRecentlyCreated ? 201 : 200);
        }

        // Convenção UltimatePOS `status` => ['success', 'msg'] — é a ÚNICA que o
        // flash bag lê (HandleInertiaRequests: 'status.msg' + 'status.success').
        // Eu tinha escrito `->with('status_ok', ...)`, chave que aparecia 1× no
        // repo inteiro: aqui. Gravava o sinal e a tela não dizia nada — o mesmo
        // modo de falha silenciosa catalogado em 2026-06-04 (venda bloqueada sem
        // aviso). Achado pela revisão de design, não por gate.
        //
        // Copy sem jargão: "triagem" é vocabulário interno, não de quem opera a
        // loja. E não promete resposta que não existe — o canal não é suporte.
        return back()->with('status', [
            'success' => 1,
            'msg'     => self::MSG_RECEBIDO,
        ]);
    }
}

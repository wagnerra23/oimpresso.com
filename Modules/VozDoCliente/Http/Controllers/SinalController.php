<?php

namespace Modules\VozDoCliente\Http\Controllers;

use App\Scopes\ScopeByBusiness;
use App\User;
use Closure;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;
use Modules\VozDoCliente\Services\AbrirChamado;
use Modules\VozDoCliente\Services\TriarChamado;
use Modules\VozDoCliente\Http\Requests\StoreSinalRequest;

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
        return $this->caixaInertia($this->alcance());
    }

    /**
     * De que empresa são os chamados que a pessoa pode ver e mexer; `null` = todas.
     *
     * Superadmin alcança todas (decisão [W] 2026-12-11, "juntar empresas"); quem só tem
     * `vozdocliente.triar`, só o negócio da sessão. Sem nenhuma das duas, 403 antes de consultar.
     */
    private function alcance(): ?int
    {
        abort_unless(
            auth()->user()->can('superadmin') || auth()->user()->can('vozdocliente.triar'),
            403
        );

        return auth()->user()->can('superadmin')
            ? null
            : (int) (session('user.business_id') ?? session('business.id'));
    }

    public function aceitar(Request $request, int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($request, $id, $triagem): string {
            $dados = $request->validate(['titulo' => ['required', 'string', 'min:5', 'max:200']], [
                'titulo.required' => 'Escreva o que precisa ser feito.',
                'titulo.min'      => 'Escreva um pouco mais sobre o que precisa ser feito.',
                'titulo.max'      => 'Resuma em até 200 caracteres.',
            ]);
            $triagem->aceitar($id, $dados['titulo'], $quem);

            return $quem->can('superadmin')
                ? "Chamado {$id} aceito. Agora está em Em andamento."
                : "Chamado {$id} aceito. Agora espera em Aprovar.";
        });
    }

    public function fechar(Request $request, int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($request, $id, $triagem): string {
            $dados = $request->validate(['motivo' => ['required', Rule::in(array_keys(TriarChamado::MOTIVOS))]], [
                'motivo.*' => 'Escolha o motivo.',
            ]);
            $triagem->fechar($id, $dados['motivo'], $quem);

            return "Chamado {$id} fechado.";
        });
    }

    public function reabrir(int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($id, $triagem): string {
            $triagem->reabrir($id, $quem);

            return "Chamado {$id} reaberto.";
        });
    }

    /**
     * Confere a permissão e o alcance (chamado de outra empresa = 404) antes de qualquer ação.
     *
     * @param  Closure(User): string  $acao  devolve a mensagem de sucesso
     */
    private function agir(int $id, Closure $acao): RedirectResponse
    {
        $this->base($this->alcance())->findOrFail($id);

        /** @var User $quem */
        $quem = auth()->user();

        try {
            return back()->with('status', ['success' => 1, 'msg' => $acao($quem)]);
        } catch (DomainException $e) {
            return back()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * Ponto de partida de toda consulta da caixa.
     *
     * Com negócio: o global scope de Sinal filtra (provado por SinalCrossTenantTest) e o
     * `where` explícito é redundante de propósito — defesa em profundidade se o scope sumir.
     * Sem negócio (`null`): só o superadmin chega aqui, por `alcance()`.
     */
    private function base(?int $businessId)
    {
        if ($businessId === null) {
            // SUPERADMIN: caixa única de todas as empresas — decisão [W] 2026-12-11. O null só
            // sai de alcance(), depois de conferir can('superadmin').
            return Sinal::withoutGlobalScope('business_id');
        }

        return Sinal::query()->where('voz_sinais.business_id', $businessId);
    }

    /**
     * O que a caixa mostra e em que ordem. Colunas qualificadas por causa do join com
     * `business` (nome da empresa). Ordenação por CASE e não `FIELD()`, que é MySQL-only
     * e quebraria o SQLite.
     */
    private function consultaDaCaixa(?int $businessId)
    {
        return $this->base($businessId)
            ->leftJoin('business', 'business.id', '=', 'voz_sinais.business_id')
            ->select('voz_sinais.*', 'business.name as empresa_nome')
            ->orderByRaw("CASE voz_sinais.status WHEN 'pending' THEN 0 WHEN 'triaged' THEN 1 ELSE 2 END")
            ->orderByDesc('voz_sinais.created_at')
            ->orderByDesc('voz_sinais.id');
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
        $pendentes = $this->base($businessId)->where('status', Sinal::STATUS_PENDENTE);
        $alta = (clone $pendentes)->where('severidade', '>=', $limiar)->count();
        $maisAntigo = $pendentes->min('voz_sinais.created_at');

        return Inertia::render('VozDoCliente/Caixa', [
            'filtro' => $situacao,
            'todas_empresas' => $todas,
            'limiar_alta' => $limiar,
            'contagem' => [
                'total' => (int) $porStatus->sum(),
                'pending' => (int) ($porStatus[Sinal::STATUS_PENDENTE] ?? 0),
                'triaged' => (int) ($porStatus[Sinal::STATUS_TRIADO] ?? 0),
                'closed' => (int) ($porStatus[Sinal::STATUS_FECHADO] ?? 0),
                // Só as pendentes: gravidade alta já fechada não espera ninguém.
                'alta' => $alta,
            ],
            'mais_antigo' => $maisAntigo ? Carbon::parse($maisAntigo)->toIso8601String() : null,
            'sinais' => Inertia::defer(function () use ($businessId, $situacao) {
                $pagina = $this->consultaDaCaixa($businessId)
                    ->when($situacao, fn ($q) => $q->where('voz_sinais.status', $situacao))
                    ->paginate(30)->withQueryString();
                $historico = $this->historicoDe($pagina->getCollection()->pluck('id')->all());
                // Em que aba o aceito está: a situação da tarefa dele.
                $etapas = McpTask::whereIn('task_id', $pagina->getCollection()->pluck('triado_para_us')->filter()->all())
                    ->pluck('status', 'task_id');

                return $pagina->through(fn (Sinal $s) => [
                    'id' => $s->id,
                    // Nome da empresa do relato — a tela só mostra a coluna na caixa de todas.
                    'empresa' => $s->getAttribute('empresa_nome'),
                    // getAttribute() e não ->created_at: o docblock de Sinal não declara a coluna, e
                    // mexer no Model acorda a dívida grandfathered do MultiTenantScopeArchitectureTest.
                    'quando' => $s->getAttribute('created_at')?->toIso8601String(),
                    'autor' => $s->autor_nome,
                    'texto' => $s->texto,
                    'onde' => $s->url_vista,
                    // Colunas do botão "Reclamar ou sugerir" (2026-12-02) — nulas nos sinais antigos.
                    'tela' => $s->getAttribute('tela'),
                    'tipo' => $s->getAttribute('tipo'),
                    'canal' => $s->getAttribute('canal'),
                    'severidade' => $s->severidade,
                    'status' => $s->status,
                    'us' => $s->triado_para_us,
                    'espera_aprovacao' => $etapas->get((string) $s->triado_para_us) === McpTask::AWAITING_HUMAN,
                    'historico' => $historico[$s->id] ?? [],
                ]);
            }),
        ]);
    }

    /**
     * O que já foi feito em cada chamado da página, do mais novo ao mais antigo.
     *
     * @param  list<int>  $ids  chamados que a consulta da caixa já filtrou por empresa
     * @return array<int, list<array{id: int, acao: string, motivo: string|null, tarefa: string|null, quem: string|null, quando: string|null}>>  por chamado
     */
    private function historicoDe(array $ids): array
    {
        // SUPERADMIN: a caixa de todas as empresas precisa do histórico delas; os ids já vêm do
        // alcance da pessoa.
        $movimentos = SinalMovimento::withoutGlobalScope(ScopeByBusiness::class)
            ->whereIn('sinal_id', $ids)->orderByDesc('id')->get();

        $porChamado = [];
        foreach ($movimentos as $m) {
            $porChamado[$m->sinal_id][] = [
                'id'     => $m->id,
                'acao'   => $m->acao,
                'motivo' => $m->motivo,
                'tarefa' => $m->tarefa,
                'quem'   => $m->autor_nome,
                'quando' => $m->created_at?->toIso8601String(),
            ];
        }

        return $porChamado;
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

        // Toda escrita do chamado passa pelo contrato (ADR 0495): dedup por business + texto, texto
        // literal, business explícito — aqui, o da sessão.
        $sinal = app(AbrirChamado::class)->abrir($businessId, 'sistema', $texto, [
            'user_id'    => auth()->id(),
            'autor_nome' => auth()->user()->first_name ?? null,
            'tipo'       => $dados['tipo'] ?? 'problema',
            'severidade' => $dados['severidade'] ?? null,
            'url_vista'  => $dados['url_vista'] ?? $request->headers->get('referer'),
            'tela'       => $dados['tela'] ?? null,
        ]);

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

<?php

namespace Modules\VozDoCliente\Http\Controllers;

use App\Scopes\ScopeByBusiness;
use App\User;
use App\Contracts\Chamados\ConversaDoChamado;
use App\Contracts\Chamados\PrazoDoChamado;
use App\Contracts\Tarefas\PapeisDaEquipe;
use Closure;
use DomainException;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;
use Modules\VozDoCliente\Services\AbrirChamado;
use Modules\VozDoCliente\Services\FotosDoChamado;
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
    private const POR_VEZ = 20;

    /** Situações aceitas em `?situacao=` (ausente = Entrada). */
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
            $dados = $request->validate([
                'titulo' => ['required', 'string', 'min:5', 'max:200'],
                'modulo' => ['nullable', 'string', 'max:40'],
                'quem'   => ['nullable', Rule::in(['claude', 'equipe', ...array_keys($this->quemFaz())])],
            ], [
                'titulo.required' => 'Escreva o que precisa ser feito.',
                'titulo.min'      => 'Escreva um pouco mais sobre o que precisa ser feito.',
                'titulo.max'      => 'Resuma em até 200 caracteres.',
                'quem.in'         => 'Escolha alguém da equipe.',
            ]);
            $triagem->aceitar($id, $dados['titulo'], $quem, $dados['modulo'] ?? null, in_array($dados['quem'] ?? null, [null, 'equipe'], true) ? null : $dados['quem']);

            return $quem->can('superadmin')
                ? "O chamado {$id} foi para Em andamento e para a Equipe, com o mesmo número."
                : "Chamado {$id} aceito. Agora espera a aprovação na Jana.";
        });
    }

    /** @return array<string, string>  só para quem é da equipe: a empresa cliente que tria não vê os nomes de cá */
    private function quemFaz(): array
    {
        return auth()->user()->can('jana.mcp.usage.all') ? app(PapeisDaEquipe::class)->quemFaz() : [];
    }

    public function fechar(Request $request, int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($request, $id, $triagem): string {
            $dados = $request->validate([
                'motivo'   => ['required', Rule::in(array_keys(TriarChamado::MOTIVOS))],
                'resposta' => ['exclude_if:motivo,duplicado', 'required', 'string', 'max:500'],
                'igual_a'  => ['exclude_unless:motivo,duplicado', 'required', 'integer'],
            ], [
                'motivo.*'          => 'Escolha como terminou.',
                'resposta.required' => 'Escreva a resposta.',
                'resposta.max'      => 'Resuma em até 500 letras.',
                'igual_a.*'         => 'Escolha o chamado que já existe.',
            ]);

            if ($dados['motivo'] === 'duplicado') {
                // O igual também precisa estar no alcance da pessoa: de outra empresa = 404.
                $this->base($this->alcance())->findOrFail((int) $dados['igual_a']);
                $triagem->juntar($id, (int) $dados['igual_a'], $quem);

                return "Chamado {$id} junto com o {$dados['igual_a']}. Os dois recebem a mesma resposta.";
            }
            $triagem->fechar($id, $dados['motivo'], $dados['resposta'], $quem);

            return "Chamado {$id} concluído.";
        });
    }

    public function perguntar(Request $request, int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($request, $id, $triagem): string {
            $dados = $request->validate(['pergunta' => ['required', 'string', 'max:500']], [
                'pergunta.required' => 'Escreva a pergunta.',
                'pergunta.max'      => 'Resuma em até 500 letras.',
            ]);
            $triagem->perguntar($id, $dados['pergunta'], $quem);

            return 'Pergunta enviada.';
        });
    }

    /**
     * O relato de uma tarefa da Equipe, lido do chamado na hora. A tarefa não guarda o texto, o autor
     * nem a empresa: quem não pode ler a caixa recebe 403 e vê só a tarefa.
     */
    public function daTarefa(string $tarefa): JsonResponse
    {
        $s = $this->consultaDaCaixa($this->alcance())->where('voz_sinais.triado_para_us', $tarefa)->firstOrFail();

        return response()->json($this->paraTela($s, $this->historicoDe([$s->id])[$s->id] ?? [], null, [], $this->pelaConversa(collect([$s]))));
    }

    public function reabrir(int $id, TriarChamado $triagem): RedirectResponse
    {
        return $this->agir($id, function (User $quem) use ($id, $triagem): string {
            $triagem->reabrir($id, $quem);

            return "Chamado {$id} voltou para a Entrada.";
        });
    }

    /**
     * Confere a permissão e o alcance (chamado de outra empresa = 404) antes de qualquer ação.
     *
     * @param  Closure(User): string  $acao  devolve a mensagem de sucesso
     */
    /** Pedido de quem relatou, pela LGPD. Só o dono, e o chamado precisa estar concluído. */
    public function esquecer(int $id, TriarChamado $triagem): RedirectResponse
    {
        abort_unless(Recursos::ligado('apagar_relator'), 404);
        abort_unless(auth()->user()->can('superadmin'), 403);

        return $this->agir($id, function () use ($id, $triagem): string {
            $triagem->esquecerQuemRelatou($id);

            return "O chamado {$id} não diz mais de quem é. O histórico protegido da tarefa guarda o registro antigo, sem acesso pelas telas.";
        });
    }

    private function agir(int $id, Closure $acao): RedirectResponse
    {
        $this->base($this->alcance())->findOrFail($id);

        /** @var User $quem */
        $quem = auth()->user();

        try {
            return back()->with('status', ['success' => 1, 'msg' => $acao($quem)]);
        } catch (DomainException $e) {
            // Como erro de campo: a janela continua aberta com o que a pessoa escreveu.
            return back()->withErrors(['acao' => $e->getMessage()]);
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
            // Quem não consegue trabalhar vem primeiro, só na Entrada.
            ->orderByRaw("CASE WHEN voz_sinais.status = 'pending' AND voz_sinais.severidade >= ? THEN 0 ELSE 1 END", [TriarChamado::SEVERIDADE_URGENTE])
            // A Entrada é uma fila: quem espera há mais tempo vem antes. Nas outras abas, o mais novo.
            ->orderByRaw("CASE WHEN voz_sinais.status = 'pending' THEN voz_sinais.created_at END")
            ->orderByRaw("CASE WHEN voz_sinais.status = 'pending' THEN voz_sinais.id END")
            ->orderByDesc('voz_sinais.created_at')
            ->orderByDesc('voz_sinais.id');
    }

    /**
     * Page React da caixa: três abas (Entrada, Em andamento, Concluídos). A contagem é imediata (um
     * GROUP BY indexado em business_id+status); a lista é adiada (Inertia::defer) e é o que aba,
     * módulo, busca e "Mostrar mais" recarregam. `$businessId` nulo = superadmin, todas as empresas.
     */
    private function caixaInertia(?int $businessId): Response
    {
        $pedido = request();
        // Link que abre um chamado direto (da Equipe): a aba é a dele, se estiver no alcance.
        $abrir = (int) $pedido->query('chamado') ?: null;
        $situacao = $pedido->query('situacao');
        if (! in_array($situacao, self::SITUACOES, true)) {
            $situacao = ($abrir ? $this->base($businessId)->whereKey($abrir)->value('status') : null) ?? Sinal::STATUS_PENDENTE;
        }
        $texto = static fn (string $chave, int $max): string => mb_substr(
            is_string($pedido->query($chave)) ? trim($pedido->query($chave)) : '', 0, $max
        );
        $modulo = $texto('modulo', 40);
        $busca = $texto('busca', 100);
        $mostrar = min(200, max(self::POR_VEZ, (int) $pedido->query('mostrar')));

        $porStatus = $this->base($businessId)
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $maisAntigo = $this->base($businessId)->where('status', Sinal::STATUS_PENDENTE)->min('voz_sinais.created_at');

        $daEquipe = (bool) auth()->user()->can('jana.mcp.usage.all');

        return Inertia::render('VozDoCliente/Caixa', [
            'filtro' => ['situacao' => $situacao, 'modulo' => $modulo, 'busca' => $busca, 'mostrar' => $mostrar, 'chamado' => $abrir],
            'todas_empresas' => $businessId === null,
            'pode_decidir' => (bool) auth()->user()->can('superadmin'),
            // Ajuda para aceitar e responder, só para a equipe e com as chaves ligadas (US-FORJA-030).
            'ajuda' => ['parecidas' => $daEquipe && Recursos::ligado('tarefa_na_tela'), 'ia' => $daEquipe && Recursos::ligado('ia'), 'esquecer' => Recursos::ligado('apagar_relator') && auth()->user()->can('superadmin'),
                'equipe' => collect($this->quemFaz())->map(static fn (string $nome, int|string $login): array => ['login' => (string) $login, 'nome' => $nome])->values()],
            'contagem' => [
                'pending' => (int) ($porStatus[Sinal::STATUS_PENDENTE] ?? 0),
                'triaged' => (int) ($porStatus[Sinal::STATUS_TRIADO] ?? 0),
                'closed' => (int) ($porStatus[Sinal::STATUS_FECHADO] ?? 0),
            ],
            'mais_antigo' => $maisAntigo ? Carbon::parse($maisAntigo)->toIso8601String() : null,
            'sinais' => Inertia::defer(fn () => $this->lista($businessId, $situacao, $modulo, $busca, $mostrar, $abrir)),
            // Para "É igual a qual chamado?": o que ainda está aberto.
            'abertos' => Inertia::defer(fn () => $this->base($businessId)
                ->whereIn('voz_sinais.status', [Sinal::STATUS_PENDENTE, Sinal::STATUS_TRIADO])
                ->orderByDesc('voz_sinais.id')->limit(100)->get(['voz_sinais.id', 'voz_sinais.texto'])
                ->map(fn (Sinal $s) => ['id' => $s->id, 'texto' => mb_substr($s->texto, 0, 60)]), 'apoio'),
        ]);
    }

    /** @return array{itens: Collection<int, array<string, mixed>>, total: int, modulos: Collection<int, array{nome: string, n: int}>} */
    private function lista(?int $businessId, string $situacao, string $modulo, string $busca, int $mostrar, ?int $abrir): array
    {
        $modulos = $this->base($businessId)->where('voz_sinais.status', $situacao)->whereNotNull('modulo_sugerido')
            ->selectRaw('modulo_sugerido AS nome, COUNT(*) AS n')->groupBy('modulo_sugerido')->orderBy('modulo_sugerido')->get();

        $consulta = $this->consultaDaCaixa($businessId)
            ->where('voz_sinais.status', $situacao)
            ->when($modulo !== '', fn ($q) => $q->where('voz_sinais.modulo_sugerido', $modulo))
            ->when($busca !== '', function ($q) use ($busca) {
                $termo = '%' . addcslashes($busca, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('voz_sinais.texto', 'like', $termo)
                    ->orWhere('voz_sinais.autor_nome', 'like', $termo)
                    ->orWhere('voz_sinais.documento', 'like', $termo)
                    ->orWhere('business.name', 'like', $termo)
                    ->orWhere('voz_sinais.id', ctype_digit($busca) ? (int) $busca : 0));
            });
        $total = (clone $consulta)->reorder()->count('voz_sinais.id');
        $linhas = $consulta->limit($mostrar)->get();
        if ($abrir && $busca === '' && $modulo === '' && ! $linhas->contains('id', $abrir)) {
            $pedido = $this->consultaDaCaixa($businessId)->where('voz_sinais.status', $situacao)->whereKey($abrir)->first();
            $pedido && $linhas->prepend($pedido);
        }

        $historico = $this->historicoDe($linhas->pluck('id')->all());
        $tarefas = McpTask::whereIn('task_id', $linhas->pluck('triado_para_us')->filter()->all())
            ->get(['task_id', 'status', 'owner'])->keyBy('task_id');

        // O prazo é o da empresa de quem responde (a da sessão), não o da que abriu o chamado.
        $prazos = app(PrazoDoChamado::class)->horas((int) (session('user.business_id') ?? session('business.id')));

        $pelaConversa = $this->pelaConversa($linhas);

        return [
            'itens' => $linhas->map(fn (Sinal $s) => $this->paraTela(
                $s, $historico[$s->id] ?? [], $tarefas->get((string) $s->triado_para_us), $prazos, $pelaConversa
            ))->values(),
            'total' => $total,
            'modulos' => $modulos->map(fn ($m) => ['nome' => (string) $m->getAttribute('nome'), 'n' => (int) $m->getAttribute('n')]),
        ];
    }

    /**
     * Os que vieram do WhatsApp e ainda alcançam a pessoa por lá. Cada empresa responde pelos dela.
     *
     * @param  Collection<int, Sinal>  $linhas
     * @return list<int>
     */
    private function pelaConversa(Collection $linhas): array
    {
        return $linhas->where('canal', 'whatsapp')->groupBy('business_id')
            ->flatMap(static fn (Collection $g, int $biz): array => app(ConversaDoChamado::class)->alcanca($biz, $g->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all()))
            ->values()->all();
    }

    /**
     * Um chamado como a equipe o lê.
     *
     * @param  list<array{id: int, acao: string, motivo: string|null, tarefa: string|null, quem: string|null, quando: string|null}>  $historico
     * @param  array<int, int>  $prazos  gravidade => horas para responder
     * @param  list<int>  $pelaConversa  chamados que alcançam a pessoa pelo WhatsApp
     * @return array<string, mixed>
     */
    private function paraTela(Sinal $s, array $historico, ?McpTask $tarefa, array $prazos = [], array $pelaConversa = []): array
    {
        $horas = $s->status === Sinal::STATUS_PENDENTE ? ($prazos[(int) $s->severidade] ?? null) : null;

        return [
            'id' => $s->id,
            // Nome da empresa do relato — a tela só mostra na caixa de todas.
            'empresa' => $s->getAttribute('empresa_nome'),
            // getAttribute() e não ->created_at: o docblock de Sinal não declara a coluna, e
            // mexer no Model acorda a dívida grandfathered do MultiTenantScopeArchitectureTest.
            'quando' => $s->getAttribute('created_at')?->toIso8601String(),
            'responder_ate' => $horas === null ? null : $s->getAttribute('created_at')?->copy()->addHours($horas)->toIso8601String(),
            'autor' => $s->autor_nome,
            // Sem usuário não há para quem perguntar nem responder.
            'tem_quem_ouca' => $s->user_id !== null,
            'pelo_whatsapp' => in_array($s->id, $pelaConversa, true),
            // Aprovado, com a correção ainda fora do ar: quem relatou não foi avisado.
            'espera_publicar' => $s->status === Sinal::STATUS_TRIADO && $tarefa?->status === 'done',
            'texto' => $s->texto,
            'onde' => $s->url_vista,
            'tela' => $s->getAttribute('tela'),
            'modulo' => $s->modulo_sugerido,
            'tipo' => $s->getAttribute('tipo'),
            'canal' => $s->getAttribute('canal'),
            'documento' => $s->getAttribute('documento'),
            'fotos' => FotosDoChamado::enderecos($s),
            'severidade' => $s->severidade,
            'status' => $s->status,
            'us' => $s->triado_para_us,
            'resposta' => $s->getAttribute('resposta'),
            'vez' => $s->getAttribute('vez'),
            'quem_faz' => $tarefa?->owner,
            // Dono marcado não é trabalho começado: até sair da fila, a tela diz "Na fila".
            'comecou' => $tarefa?->status === 'doing',
            'espera_decisao' => in_array($tarefa?->status, ['review', McpTask::AWAITING_HUMAN], true),
            'historico' => $historico,
        ];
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

    /** Resposta sem o JSON do botão: o aviso comum da tela. */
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
            'modulo'     => $dados['modulo'] ?? null,
            'documento'  => $dados['documento'] ?? null,
        ]);
        $fotos = array_values((array) $request->file('fotos', []));
        $semFoto = $sinal->wasRecentlyCreated && $fotos !== [] ? app(FotosDoChamado::class)->guardar($sinal, $fotos) : 0;

        // O botão do shell manda por fetch JSON (sem visita Inertia): uma visita recarregaria
        // a tela em que a pessoa estava e poderia perder o que ela digitou ali.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['ok' => true, 'id' => $sinal->id, 'msg' => match (true) {
                (bool) $sinal->getAttribute('igual_a') => "Já estamos cuidando disso. É o chamado {$sinal->id}, e a resposta aparece aqui.",
                ! $sinal->wasRecentlyCreated => "Esse relato já está com a equipe. É o chamado {$sinal->id}.",
                $semFoto > 0 => "Recebido. É o chamado {$sinal->id}. A foto não pôde ser guardada.",
                default => "Recebido. É o chamado {$sinal->id}. A resposta aparece aqui.",
            }], $sinal->wasRecentlyCreated ? 201 : 200);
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

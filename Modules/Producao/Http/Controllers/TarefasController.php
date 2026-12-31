<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\Contracts\Producao\OrdemDaTarefa;
use App\Contracts\Tarefas\TarefaRecusada;
use App\Contracts\Tarefas\TarefasDaProducao;
use App\Scopes\NotasDaLoja;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Producao\Http\Controllers\Concerns\ExigePacoteProducao;

/**
 * Aba Tarefas da Produção (US-PCP-037 · UC-PCTAR-01..08): o que não é etapa de máquina, com ou sem OS. A tarefa é a do
 * Essentials; a Produção só fala com ela pelo contrato `TarefasDaProducao`, que decide quem vê e quem muda cada uma.
 * Entrar: `producao.access` + módulo no pacote. Coordena quem tem `producao.etapa.mover`. A empresa vem da sessão (ADR 0093).
 */
class TarefasController extends Controller
{
    use ExigePacoteProducao;

    public function __construct(private readonly TarefasDaProducao $tarefas, private readonly OrdemDaTarefa $ordens) {}

    public function index(Request $request): Response
    {
        [$user, $biz, $coordena] = $this->entrar($request);
        $tem = $this->tarefas->disponivel($user, $biz);
        $pode = $tem ? $this->tarefas->pode($user, $biz) : ['criar' => false, 'atribuir' => false];

        return Inertia::render('Producao/Tarefas/Index', [
            'hoje' => now()->toDateString(),
            'eu' => (int) $user->id,
            'coordena' => $coordena,
            'disponivel' => $tem,
            'pode' => $pode,
            'tarefas' => Inertia::defer(fn () => $this->tarefas->lista($user, $biz, $coordena)),
            'pessoas' => Inertia::defer(fn () => $this->tarefas->pessoas($user, $biz), 'formulario'),
            'ordens' => Inertia::defer(fn () => $pode['criar'] ? $this->ordens->abertas($user, $biz) : [], 'formulario'),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, fn (User $u, int $biz, bool $c) => $this->tarefas->abrir($u, $biz, $c, $id));
    }

    /** A OS vem aninhada (`os: {tipo, id}`): `os_id` solto numa rota da Produção é lido como OS da gráfica pelo `LojaPermitida`. */
    public function store(Request $request): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request) {
            $d = $request->validate([
                'titulo' => ['required', 'string', 'min:3', 'max:255'],
                'prazo' => ['required', 'date_format:Y-m-d'],
                'responsavel_id' => ['nullable', 'integer', 'min:1'],
                'os' => ['nullable', 'array:tipo,id'],
                'os.tipo' => ['required_with:os', 'string', Rule::in(OrdemDaTarefa::TIPOS)],
                'os.id' => ['required_with:os', 'integer', 'min:1'],
                'chave' => ['required', 'uuid'],
            ], ['titulo.*' => 'Diga o que precisa ser feito.', 'prazo.*' => 'Escolha o prazo.']);
            $os = isset($d['os']) ? [(string) $d['os']['tipo'], (int) $d['os']['id']] : null;

            return $this->tarefas->criar($u, $biz, $c, trim((string) $d['titulo']), (string) $d['prazo'], $os,
                isset($d['responsavel_id']) ? (int) $d['responsavel_id'] : null, (string) $d['chave']);
        });
    }

    public function situacao(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request, $id) {
            $d = $request->validate(['situacao' => ['required', Rule::in(TarefasDaProducao::SITUACOES)], 'motivo' => ['nullable', 'string', 'max:1900'], 'desfazer' => ['boolean']]);

            return $this->tarefas->situar($u, $biz, $c, $id, (string) $d['situacao'], $d['motivo'] ?? null, (bool) ($d['desfazer'] ?? false));
        });
    }

    public function comentar(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request, $id) {
            $d = $request->validate(['texto' => ['required', 'string', 'max:2000'], 'chave' => ['required', 'uuid']], ['texto.*' => 'Escreva o comentário, com até 2.000 letras.']);

            return $this->tarefas->comentar($u, $biz, $c, $id, trim((string) $d['texto']), (string) $d['chave']);
        });
    }

    public function assumir(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, fn (User $u, int $biz, bool $c) => $this->tarefas->assumir($u, $biz, $c, $id));
    }

    public function prazo(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request, $id) {
            $d = $request->validate(['prazo' => ['required', 'date_format:Y-m-d']], ['prazo.*' => 'Escolha o prazo.']);

            return $this->tarefas->mudarPrazo($u, $biz, $c, $id, (string) $d['prazo']);
        });
    }

    public function prioridade(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request, $id) {
            $d = $request->validate(['prioridade' => ['required', Rule::in(TarefasDaProducao::PRIORIDADES)]]);

            return $this->tarefas->mudarPrioridade($u, $biz, $c, $id, (string) $d['prioridade']);
        });
    }

    public function pessoas(Request $request, int $id): JsonResponse
    {
        return $this->responder($request, function (User $u, int $biz, bool $c) use ($request, $id) {
            $d = $request->validate(['entram' => ['array', 'max:50'], 'entram.*' => ['integer', 'min:1'], 'saem' => ['array', 'max:50'], 'saem.*' => ['integer', 'min:1']]);
            $ids = fn (string $k): array => array_values(array_map('intval', $d[$k] ?? []));

            return $this->tarefas->mudarPessoas($u, $biz, $c, $id, $ids('entram'), $ids('saem'));
        });
    }

    /** @param  \Closure(User, int, bool): (array<string, mixed>|null)  $acao */
    private function responder(Request $request, \Closure $acao): JsonResponse
    {
        [$user, $biz, $coordena] = $this->entrar($request);
        // O `LojaPermitida` só liga o filtro por loja em leitura (GET). As escritas respondem com a OS da tarefa e conferem a
        // OS escolhida: sem isto, quem é de uma loja ligaria a tarefa à OS de outra.
        if (app(RegrasDaEmpresa::class)->vale('conferir_loja', $biz) !== false && ($lojas = LojasPermitidas::daPessoa($user, $biz)) !== null) {
            $request->attributes->set(NotasDaLoja::PEDIDO, $lojas);
        }
        try {
            return response()->json(['tarefa' => $acao($user, $biz, $coordena)]);
        } catch (TarefaRecusada $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }
    }

    /** @return array{0: User, 1: int, 2: bool} pessoa, empresa e se coordena a produção */
    private function entrar(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('producao.access'), 403);

        return [$user, $this->empresaComPacote($request), $user->can('producao.etapa.mover')];
    }
}

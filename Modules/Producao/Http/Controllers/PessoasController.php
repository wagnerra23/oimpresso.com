<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\Scopes\NotasDaLoja;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Producao\Entities\PessoaDaProducao;
use Modules\Producao\Exceptions\ApontamentoRecusado;
use Modules\Producao\Http\Controllers\Concerns\ExigePacoteProducao;
use Modules\Producao\Services\DistribuirSemana;
use Modules\Producao\Services\SemanaDaProducao;

/**
 * Aba Pessoas da Produção (US-PCP-036 · UC-PCPES-01..06): a semana de cada um, o horário e o setor de quem foge do turno da
 * empresa, e "Distribuir a semana". Ver: `producao.access` + módulo no pacote; quem não tem `producao.etapa.mover` vê só a
 * própria semana. Cadastrar, prever, confirmar e desfazer: `producao.etapa.mover`, conferida em cada rota.
 * A empresa vem da sessão (ADR 0093): etapa ou pessoa de outra empresa → 404.
 */
class PessoasController extends Controller
{
    use ExigePacoteProducao;

    public function __construct(private readonly SemanaDaProducao $semana, private readonly DistribuirSemana $distribuir) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);
        $coordena = $request->user()->can('producao.etapa.mover');
        $pedida = $request->query('semana');
        $ref = is_string($pedida) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pedida) && strtotime($pedida) !== false ? Carbon::parse($pedida) : now();
        $segunda = $ref->copy()->startOfWeek(Carbon::MONDAY);

        return Inertia::render('Producao/Pessoas/Index', [
            'hoje' => now()->toDateString(),
            'segunda' => $segunda->toDateString(),
            'coordena' => $coordena,
            'semana' => Inertia::defer(fn () => $this->semana->tabela($biz, $segunda, $coordena ? null : (int) $request->user()->id)),
            'sem_dia' => Inertia::defer(fn () => $coordena ? $this->semana->semDia($biz) : 0),
            'setores' => Inertia::defer(fn () => $coordena ? DB::table('pcp_postos')->where('business_id', $biz)->where('ativo', true)->whereNotNull('setor')
                ->where('setor', '!=', '')->distinct()->orderBy('setor')->pluck('setor')->all() : []),
        ]);
    }

    /** Horário e setor da pessoa. Sem horário, volta a valer o turno da empresa. */
    public function atualizar(Request $request, int $userId): RedirectResponse
    {
        $biz = $this->autorizar($request);
        $pessoa = User::query()->where('business_id', $biz)->find($userId);
        abort_unless($pessoa !== null && $pessoa->can('producao.access'), 404);
        $dados = $request->validate([
            'setor' => ['nullable', 'string', 'max:60'],
            'inicio' => ['nullable', 'date_format:H:i', 'required_with:fim'],
            'fim' => ['nullable', 'date_format:H:i', 'required_with:inicio', 'after:inicio'],
        ], ['inicio.required_with' => 'Diga a que horas começa.', 'fim.required_with' => 'Diga a que horas termina.', 'fim.after' => 'O fim vem depois do início.']);
        PessoaDaProducao::query()->updateOrCreate(['business_id' => $biz, 'user_id' => $userId],
            ['setor' => $dados['setor'] ?? null, 'inicio' => $dados['inicio'] ?? null, 'fim' => $dados['fim'] ?? null, 'updated_by' => $request->user()->id]);

        return back()->with('status', ['success' => 1, 'msg' => 'Horário e setor salvos.']);
    }

    public function previa(Request $request): JsonResponse
    {
        $biz = $this->autorizar($request);
        $dados = $request->validate(['fixos' => ['array', 'max:500'], 'fixos.*.id' => ['required', 'integer', 'min:1'], 'fixos.*.user_id' => ['required', 'integer', 'min:1'],
            'tirados' => ['array', 'max:500'], 'tirados.*' => ['integer', 'min:1']]);
        $fixos = [];
        foreach ($dados['fixos'] ?? [] as $f) {
            $fixos[(int) $f['id']] = (int) $f['user_id'];
        }

        return response()->json($this->distribuir->previa($biz, $fixos, array_values(array_map('intval', $dados['tirados'] ?? []))));
    }

    public function confirmar(Request $request): JsonResponse
    {
        $biz = $this->autorizar($request);
        $dados = $request->validate(['etapas' => ['required', 'array', 'min:1', 'max:500'], 'etapas.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'etapas.*.user_id' => ['required', 'integer', 'min:1'], 'etapas.*.inicio' => ['required', 'date_format:Y-m-d H:i']]);
        $itens = array_values(array_map(fn (array $e) => ['id' => (int) $e['id'], 'user_id' => (int) $e['user_id'], 'inicio' => (string) $e['inicio']], $dados['etapas']));

        return $this->responder(fn () => $this->distribuir->confirmar($biz, $request->user(), $itens));
    }

    public function desfazer(Request $request): JsonResponse
    {
        $biz = $this->autorizar($request);
        $dados = $request->validate(['lote' => ['required', 'uuid']]);

        return $this->responder(fn () => $this->distribuir->desfazer($biz, $request->user(), (string) $dados['lote']));
    }

    private function responder(\Closure $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (ApontamentoRecusado $e) {
            abort_if($e->codigo === ApontamentoRecusado::NAO_ENCONTRADO, 404);

            return response()->json(['codigo' => $e->codigo, 'message' => $e->getMessage(), 'contexto' => $e->contexto], 422);
        }
    }

    private function autorizar(Request $request): int
    {
        abort_unless($request->user()->can('producao.etapa.mover'), 403);
        $biz = $this->empresaComPacote($request);
        // O `LojaPermitida` só liga o filtro por loja em leitura (GET). Aqui a prévia é POST e devolve OS, e a confirmação
        // recebe as etapas no corpo: sem isto, quem é de uma loja veria e programaria a OS de outra.
        if (app(RegrasDaEmpresa::class)->vale('conferir_loja', $biz) !== false && ($lojas = LojasPermitidas::daPessoa($request->user(), $biz)) !== null) {
            $request->attributes->set(NotasDaLoja::PEDIDO, $lojas);
        }

        return $biz;
    }
}

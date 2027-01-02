<?php

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Entities\Apontamento;
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\ApontamentoTracker;
use RuntimeException;

/**
 * ApontamentoController — API JSON de apontamentos de produção (spool plotter).
 *
 * Sprint 1 — US-COMVIS-004: operador balcão registra início/fim de produção em uma OS.
 *
 * Endpoints:
 *   GET  /comunicacao-visual/api/apontamentos                  → index (list paginado)
 *   POST /comunicacao-visual/api/apontamentos/iniciar          → inicia apontamento
 *   POST /comunicacao-visual/api/apontamentos/{id}/finalizar   → finaliza
 *   POST /comunicacao-visual/api/apontamentos/{id}/cancelar    → cancela
 *   GET  /comunicacao-visual/api/apontamentos/em-andamento     → ativo do user atual
 *
 * operador_id é resolvido de auth()->id() — nunca do body da request.
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * business_id resolvido via session('user.business_id') — nunca do input. Os ids que chegam no
 * body só passam na validação se forem da empresa da sessão (UC-CVAPT-03/04).
 *
 * Permissão: listar, iniciar, finalizar e cancelar exigem comvis.apontamento.create, a única
 * permissão do tema no DataController (UC-CVAPT-02). `em-andamento` devolve só o spool do próprio
 * usuário e fica aberto.
 *
 * @see Modules\ComunicacaoVisual\Services\ApontamentoTracker
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md US-COMVIS-004
 */
class ApontamentoController extends Controller
{
    public function __construct(
        private readonly ApontamentoTracker $tracker
    ) {}

    // ------------------------------------------------------------------
    // GET /comunicacao-visual/api/apontamentos
    // Lista paginada com filtros opcionais (os_id, operador_id, data_inicio, data_fim)
    // ------------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        $this->exigirApontar();

        $request->validate([
            'os_id'       => ['nullable', 'integer', 'min:1'],
            'operador_id' => ['nullable', 'integer', 'min:1'],
            'data_inicio' => ['nullable', 'date'],
            'data_fim'    => ['nullable', 'date', DepoisDe::regra($request, 'data_inicio')],
        ]);

        $query = Apontamento::with(['os', 'orcamentoItem', 'operador:id,first_name,last_name'])
            ->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'comvis_apontamentos.os_id', (int) $request->user()?->business_id))
            ->orderByDesc('iniciado_em');

        if ($request->filled('os_id')) {
            $query->where('comvis_apontamentos.os_id', $request->integer('os_id'));
        }

        if ($request->filled('operador_id')) {
            $query->where('comvis_apontamentos.operador_id', $request->integer('operador_id'));
        }

        if ($request->filled('data_inicio')) {
            $query->where('comvis_apontamentos.iniciado_em', '>=', $request->input('data_inicio') . ' 00:00:00');
        }

        if ($request->filled('data_fim')) {
            $query->where('comvis_apontamentos.iniciado_em', '<=', $request->input('data_fim') . ' 23:59:59');
        }

        // Do operador só id e nome: `users` guarda e-mail, documento e dados bancários (UC-CVAPT-01).
        $pagina = $query->paginate(25);
        $resposta = $pagina->toArray();
        $resposta['data'] = array_map(static function (Apontamento $apontamento): array {
            $linha = $apontamento->toArray();
            $operador = $apontamento->operador;
            $linha['operador'] = $operador instanceof User
                ? ['id' => $operador->id, 'nome' => $operador->nome_exibicao]
                : null;

            return $linha;
        }, $pagina->items());

        return response()->json($resposta, 200);
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/apontamentos/iniciar
    // Inicia novo apontamento (operador_id = auth user — não enviado no body)
    // ------------------------------------------------------------------

    public function iniciar(Request $request): JsonResponse
    {
        $this->exigirApontar();
        $businessId = $this->businessId();

        $validated = $request->validate([
            'os_id'             => ['required', 'integer', 'min:1', Rule::exists('comvis_os', 'id')->where('business_id', $businessId)],
            'orcamento_item_id' => ['nullable', 'integer', 'min:1', Rule::exists('comvis_orcamento_itens', 'id')->where('business_id', $businessId)],
            'maquina'           => ['nullable', 'string', 'max:80'],
        ], [
            'os_id.required' => 'A OS é obrigatória.',
            'os_id.exists'   => 'OS não encontrada.',
            'orcamento_item_id.exists' => 'Peça do orçamento não encontrada.',
            'maquina.max'    => 'O nome da máquina deve ter no máximo 80 caracteres.',
        ]);

        try {
            $apontamento = $this->tracker->iniciar(
                osId:            $validated['os_id'],
                operadorId:      auth()->id(),
                orcamentoItemId: $validated['orcamento_item_id'] ?? null,
                maquina:         $validated['maquina'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($apontamento->load(['os', 'orcamentoItem']), 201);
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/apontamentos/{apontamento}/finalizar
    // ------------------------------------------------------------------

    public function finalizar(Request $request, int $apontamento): JsonResponse
    {
        $this->exigirApontar();

        $validated = $request->validate([
            'm2_produzido' => ['required', 'numeric', 'gte:0'],
            'observacoes'  => ['nullable', 'string', 'max:500'],
            // US-COMVIS-040: só gravam com "painel_producao" ou "baixa_estoque" ligada.
            'm2_refugo'     => ['nullable', 'numeric', 'gte:0', 'max:999999'],
            'refugo_motivo' => ['nullable', Rule::in(\Modules\ComunicacaoVisual\Services\NumerosDaProducao::MOTIVOS), Rule::requiredIf(fn () => (float) $request->input('m2_refugo') > 0)],
            'lote'          => ['nullable', 'string', 'max:60'],
            'mesmo_assim'   => ['nullable', 'boolean'],
        ], [
            'refugo_motivo.required' => 'Diga por que se perdeu material.',
            'm2_produzido.required' => 'Informe os m² produzidos.',
            'm2_produzido.gte'      => 'Os m² produzidos não podem ser negativos.',
        ], ['m2_produzido' => 'm² produzidos', 'm2_refugo' => 'm² perdidos', 'refugo_motivo' => 'motivo da perda', 'observacoes' => 'observações']);

        // UC-CVAPT-06: 300 no lugar de 3 tirava 300 m² do estoque. Não barra, pergunta; quem reimprimiu mesmo confirma.
        $anotaPerda = app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->anotaPerda($this->businessId());
        $pergunta = ($validated['mesmo_assim'] ?? false) ? null
            : $this->tracker->muitoAcimaDaOs($this->businessId(), $apontamento, (float) $validated['m2_produzido'], $anotaPerda ? (float) ($validated['m2_refugo'] ?? 0) : 0);
        if ($pergunta !== null) {
            return response()->json(['message' => $pergunta, 'confirmar' => true], 422);
        }

        try {
            $result = $this->tracker->finalizar(
                apontamentoId: $apontamento,
                m2Produzido:   (float) $validated['m2_produzido'],
                observacoes:   $validated['observacoes'] ?? null,
                perda:         $anotaPerda
                    ? array_intersect_key($validated, ['m2_refugo' => 1, 'refugo_motivo' => 1, 'lote' => 1]) : [],
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result, 200);
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/apontamentos/{apontamento}/cancelar
    // ------------------------------------------------------------------

    public function cancelar(Request $request, int $apontamento): JsonResponse
    {
        $this->exigirApontar();

        $validated = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'motivo.required' => 'O motivo do cancelamento é obrigatório.',
            'motivo.min'      => 'O motivo deve ter pelo menos 5 caracteres.',
        ]);

        try {
            $result = $this->tracker->cancelar(
                apontamentoId: $apontamento,
                motivo:        $validated['motivo'],
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result, 200);
    }

    // ------------------------------------------------------------------
    // GET /comunicacao-visual/api/apontamentos/em-andamento
    // Retorna apontamento ativo do usuário autenticado (helper widget UI)
    // ------------------------------------------------------------------

    public function emAndamento(): JsonResponse
    {
        $ativo = $this->tracker->emAndamento(auth()->id());

        if ($ativo === null) {
            return response()->json(null, 200);
        }

        return response()->json($ativo, 200);
    }

    private function businessId(): int
    {
        return (int) (session('user.business_id') ?? session('business.id'));
    }

    private function exigirApontar(): void
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.apontamento.create')) {
            abort(403, 'Sem permissão para registrar apontamento (comvis.apontamento.create).');
        }
    }
}

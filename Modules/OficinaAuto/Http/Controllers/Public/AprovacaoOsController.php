<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Public;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\AprovacaoDosItens;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Modules\OficinaAuto\Services\ServiceOrderItemService;
use Modules\OficinaAuto\Services\SituacaoNoPatio;

/**
 * AprovacaoOsController — Endpoint público SEM auth pra cliente aprovar/rejeitar OS
 * via link WhatsApp + PIN (US-OFICINA-006).
 *
 * Multi-tenant Tier 0 (ADR 0093): token HMAC carrega business_id assinado.
 * Validação re-checa OS pertence ao mesmo tenant; PIN tem rate limit anti-bruteforce.
 *
 * Rate limit em rotas (Routes/web.php): throttle:30,1 (30 req/min/IP).
 * Lockout adicional no Service após 5 tentativas PIN inválidas.
 *
 * Fluxo:
 *  1. Job WhatsApp gera token + PIN via AprovacaoOsService::gerarTokenAprovacao
 *  2. Cliente recebe link `oimpresso.com/aprovar-os/{token}` + PIN separado
 *  3. GET /aprovar-os/{token} → Page Inertia com o MÍNIMO da OS (número, veículo, datas) + form PIN.
 *     Sem notas internas, sem itens, sem valor: quem tem só o link (encaminhado, preview) não
 *     lê o orçamento.
 *  4. POST /aprovar-os/{token} {pin, decisao=conferir} → PIN certo abre o orçamento nesta sessão
 *     do navegador por 30 min; o GET passa a trazer os itens e o total (CDC art. 40: o cliente
 *     vê o orçamento discriminado ANTES de aprovar).
 *  5. POST {decisao=aprovar|rejeitar} → aplica a decisão (orçamento já aberto, ou PIN no mesmo POST)
 *  6. PIN errado 5x → lockout 30min
 *
 * @see memory/requisitos/OficinaAuto/SPEC.md US-OFICINA-006
 */
class AprovacaoOsController extends Controller
{
    /** Por quanto tempo o PIN conferido mantém o orçamento aberto nesta sessão. */
    private const LIBERACAO_SEGUNDOS = 1800;

    public function __construct(
        private readonly AprovacaoOsService $service,
        private readonly ServiceOrderItemService $itens,
        private readonly AprovacaoDosItens $aprovacaoDosItens,
    ) {
    }

    /**
     * GET /aprovar-os/{token} — Exibe Page Inertia com info parcial OS + form PIN.
     *
     * Empty state se token inválido/expirado (não vaza qual condição quebrou).
     */
    public function show(string $token): Response
    {
        $os = $this->service->validarToken($token);

        if ($os === null) {
            return Inertia::render('OficinaAuto/AprovacaoPublica', [
                'erro'             => 'link_invalido',
                'mensagem'         => 'Este link expirou ou é inválido. Entre em contato com a oficina pra solicitar um novo link.',
                'token'            => $token,
                'os'               => null,
                'orcamento'        => null,
                'tentativasRestantes' => 0,
            ]);
        }

        return Inertia::render('OficinaAuto/AprovacaoPublica', [
            'erro'             => null,
            'mensagem'         => null,
            'token'            => $token,
            'os'               => $this->osPayload($os),
            'orcamento'        => $this->liberada($os) ? $this->orcamentoPayload($os) : null,
            'tentativasRestantes' => $this->service->tentativasRestantes($os),
        ]);
    }

    /**
     * POST /aprovar-os/{token}
     *
     * Body: {pin: "1234", decisao: "conferir" | "aprovar" | "rejeitar"}
     *
     * - PIN ok + conferir → abre o orçamento (itens + total) nesta sessão; volta pra tela
     * - aprovar → status orcamento → aprovada (Inertia redirect com flash success)
     * - rejeitar → status permanece (idempotente — cenário 5 do test); flash neutral
     * - aprovar/rejeitar aceitam o PIN no mesmo POST (caminho antigo) ou o orçamento já aberto
     * - PIN errado → flash error + decrementa tentativas
     * - Lockout → flash error "bloqueado por 30min"
     */
    public function submit(string $token, Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pin'     => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'decisao' => ['required', 'string', 'in:conferir,aprovar,rejeitar'],
            // Função `orcamento` por empresa: aprovar só parte. Sem a função, o campo é ignorado.
            'itens'   => ['nullable', 'array'],
            'itens.*' => ['integer'],
            'ciencia' => ['nullable', 'string', 'max:120'],
        ]);

        $os = $this->service->validarToken($token);
        if ($os === null) {
            return back()->with('error', 'Link expirou ou é inválido.');
        }

        // Decidir exige o orçamento já aberto por PIN nesta sessão, ou o PIN no próprio POST.
        // Conferir sempre exige PIN.
        $jaLiberada = $data['decisao'] !== 'conferir' && $this->liberada($os);
        if (! $jaLiberada && empty($data['pin'])) {
            return back()->withErrors(['pin' => 'Digite o PIN recebido.']);
        }

        if (! $jaLiberada && ! $this->service->validarPin($os, (string) $data['pin'])) {
            $restantes = $this->service->tentativasRestantes($os);

            return back()->with('error', $restantes === 0
                ? 'Muitas tentativas inválidas. Aguarde 30 minutos pra tentar novamente.'
                : "PIN inválido. Você tem {$restantes} tentativa(s) restante(s).");
        }

        if ($data['decisao'] === 'conferir') {
            $request->session()->put(
                $this->chaveLiberacao($os),
                now()->addSeconds(self::LIBERACAO_SEGUNDOS)->timestamp
            );

            return back();
        }

        $request->session()->forget($this->chaveLiberacao($os));

        // PIN OK — aplica decisão
        if ($data['decisao'] === 'aprovar') {
            $this->aprovar($os, isset($data['itens']) ? array_map(static fn ($id): int => (int) $id, $data['itens']) : null, $data['ciencia'] ?? null);

            return back()->with('success', 'Aprovação registrada! A oficina foi avisada e iniciará o serviço.');
        }

        // Rejeitar: cenário 5 do test — preserva em orcamento (idempotente).
        // Operador humano negocia depois. Loga pra audit ad-hoc.
        // F3 OS-V2-3 — carimba a decisão `declined` (gate vira vermelho "Revisar e reenviar"
        // no drawer). NÃO muda o status (segue orcamento) — só registra a trilha de decisão.
        $this->registrarDecisao($os, 'declined');

        Log::info('[AprovacaoOsController] Cliente rejeitou OS via link público', [
            'os_id'       => $os->id,
            'business_id' => $os->business_id,
            'ip'          => $request->ip(),
        ]);

        return back()->with('info', 'Rejeição registrada. A oficina entrará em contato.');
    }

    /**
     * Aplica transição orcamento → aprovada.
     *
     * V0: update direto no status (não usa FsmExecuteStageActionService porque
     * cliente não é User do sistema). Quando US-OFICINA-003 FSM canônica entregar,
     * substituir por action `aprovar_orcamento_cliente_publico` no
     * sale_stage_actions com side-effect próprio.
     */
    private function aprovar(ServiceOrder $os, ?array $itens = null, ?string $ciencia = null): void
    {
        // Re-busca SEM scope pra evitar problemas de session (rota pública)
        $fresh = ServiceOrder::withoutGlobalScopes() // SUPERADMIN: rota pública sem session
            ->where('id', $os->id)
            ->where('business_id', $os->business_id)
            ->lockForUpdate()
            ->first();

        if ($fresh === null || $fresh->status !== 'orcamento') {
            // OS sumiu OU já mudou de status (outro fluxo) — idempotente, sai silencioso
            return;
        }

        // F3 OS-V2-3 — status → aprovada + carimba a decisão `approved` (gate verde
        // "Autorizado" no drawer). saveQuietly nas colunas de gate evita re-trigger
        // do Observer (que só reage a mudança de status — aqui status muda 1x).
        if ($itens !== null && $this->escolhePorItem($fresh)) {
            app(\Modules\OficinaAuto\Services\Recursos\OrcamentoDaOs::class)->separarRecusados($fresh, $itens, $ciencia);
        }

        $fresh->forceFill([
            'status'              => 'aprovada',
            'approval_decided_at' => now(),
            'approval_decision'   => 'approved',
        ]);
        $this->aprovacaoDosItens->fotografar($fresh); // UC-OBD-17: o sim vale para estes itens
        $fresh->save();

        Log::info('[AprovacaoOsController] OS aprovada via link público + PIN', [
            'os_id'       => $fresh->id,
            'business_id' => $fresh->business_id,
        ]);
    }

    /**
     * Carimba a decisão do cliente nas colunas de gate (F3 OS-V2-3) SEM mudar status.
     *
     * Usado no caminho `declined` (status segue orcamento — operador renegocia).
     * Re-busca sem scope (rota pública sem session) + lock pra consistência.
     */
    private function registrarDecisao(ServiceOrder $os, string $decisao): void
    {
        $fresh = ServiceOrder::withoutGlobalScopes() // SUPERADMIN: rota pública sem session
            ->where('id', $os->id)
            ->where('business_id', $os->business_id)
            ->lockForUpdate()
            ->first();

        if ($fresh === null || $fresh->status !== 'orcamento') {
            return;
        }

        $fresh->forceFill([
            'approval_decided_at' => now(),
            'approval_decision'   => $decisao,
        ])->saveQuietly(); // saveQuietly — status não muda, sem Observer/WhatsApp
    }

    /**
     * Payload ANTES do PIN: só o necessário pro cliente reconhecer a OS dele.
     *
     * Fora de propósito: `notes` (texto interno da oficina, nunca vai pro cliente), itens e
     * valor (só depois do PIN, em `orcamentoPayload`). A placa fica: mascarar é a decisão D4
     * do [W], ainda aberta (auditoria 2026-11-05).
     */
    private function osPayload(ServiceOrder $os): array
    {
        // SUPERADMIN: rota pública sem sessão — filtro explícito pela empresa assinada no token.
        $vehicle = $os->vehicle_id
            ? Vehicle::withoutGlobalScopes()
                ->where('id', $os->vehicle_id)
                ->where('business_id', $os->business_id)
                ->first(['plate', 'vehicle_type', 'brand', 'model'])
            : null;

        return [
            'id'                  => $os->id,
            'oficina'             => DB::table('business')->where('id', $os->business_id)->value('name'),
            'numero'              => (string) $os->id, // V0 — quando US-OFICINA-006 entregar coluna `numero_humano`, trocar
            'order_type'          => $os->order_type,
            'status'              => $os->status,
            'entered_at'          => $os->entered_at?->toIso8601String(),
            'expected_completion' => $os->expected_completion?->toIso8601String(),
            'vehicle'             => $vehicle ? [
                'plate'        => $vehicle->plate,
                'vehicle_type' => $vehicle->vehicle_type,
                'nome'         => SituacaoNoPatio::nomeDoVeiculo($vehicle),
            ] : null,
        ];
    }

    /**
     * Payload DEPOIS do PIN: itens e total do orçamento.
     *
     * O total vem do `ServiceOrderItemService::recalcularTotal` — a mesma soma de
     * `valor_total` dos itens que o `ServiceOrder::total_items` da tela interna mostra e o
     * `ServiceOrderObserver::computeFinalTotal` fatura. Nada é recalculado aqui. As notas
     * dos itens são internas e não saem.
     */
    private function orcamentoPayload(ServiceOrder $os): array
    {
        // SUPERADMIN: rota pública sem sessão — filtro explícito pela empresa assinada no token.
        $itens = ServiceOrderItem::withoutGlobalScopes()
            ->where('service_order_id', $os->id)
            ->where('business_id', $os->business_id)
            ->orderBy('id')
            ->get(['id', 'tipo', 'descricao', 'quantidade', 'valor_unitario', 'valor_total']);

        // Função `orcamento`: o cliente escolhe item a item, e vê o que é de segurança e a condição da peça.
        $fichas = $this->escolhePorItem($os)
            ? app(\Modules\OficinaAuto\Services\Recursos\FichaDaOs::class)->itens($os)->keyBy(fn ($p) => (int) $p->item->id) : null;

        return ($fichas === null ? [] : ['por_item' => true]) + [
            'itens' => $itens->map(fn (ServiceOrderItem $i) => ($fichas === null ? [] : [
                'id' => (int) $i->id, 'seguranca' => (bool) $fichas[$i->id]->ficha->seguranca, 'condicao' => $fichas[$i->id]->ficha->condicao,
            ]) + [
                'tipo'           => $i->tipo,
                'descricao'      => $i->descricao,
                'quantidade'     => (float) $i->quantidade,
                'valor_unitario' => (float) $i->valor_unitario,
                'valor_total'    => (float) $i->valor_total,
            ])->values()->all(),
            'total' => $this->itens->recalcularTotal((int) $os->id),
        ];
    }

    private function escolhePorItem(ServiceOrder $os): bool
    {
        return app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->ligado((int) $os->business_id, 'orcamento');
    }

    private function chaveLiberacao(ServiceOrder $os): string
    {
        return "oficina_aprovacao_liberada.{$os->business_id}_{$os->id}";
    }

    private function liberada(ServiceOrder $os): bool
    {
        return (int) session($this->chaveLiberacao($os), 0) > now()->timestamp;
    }
}

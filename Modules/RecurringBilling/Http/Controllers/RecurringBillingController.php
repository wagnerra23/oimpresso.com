<?php

namespace Modules\RecurringBilling\Http\Controllers;

use Modules\RecurringBilling\Http\Controllers\Concerns\LeTexto;
use Modules\RecurringBilling\Http\Controllers\Concerns\ExigePermissaoRb;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Http\Requests\CancelSubscriptionRequest;
use Modules\RecurringBilling\Http\Requests\PauseSubscriptionRequest;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Http\Requests\UpdateAssinaturaRequest;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\AssinaturaService;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\MandatoPixAutomatico;
use Modules\RecurringBilling\Services\NotaDaAssinatura;
use Modules\RecurringBilling\Services\ReceitaMensal;
use Modules\RecurringBilling\Services\Jana\AssinaturaNovaDaJana;
use App\Services\Jana\RascunhosAoLado;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DocumentoDoCliente;

/**
 * Controller principal — Page Cobrança Recorrente (Inertia React).
 *
 * Refs: charter resources/js/Pages/RecurringBilling/Index.charter.md
 * Visual canon: prototipo-ui/cowork/Wagner/legado/recurring/recurring-page.jsx
 * Skill `inertia-defer-default` Tier B: props caras via Inertia::defer.
 *
 * Onda 3 v9,75: store/cancel/pause/resume + SubscriptionPolicy + AuditLog
 * via LogsActivity (Subscription Model já tem trait).
 */
class RecurringBillingController extends Controller
{
    use LeTexto;
    use ExigePermissaoRb;

    public function __construct(private readonly SubscriptionRepository $subscriptions)
    {
    }

    /**
     * GET /recurring-billing — Page Inertia 3-col Cowork.
     */
    public function index(Request $request): InertiaResponse
    {
        $this->exigirPermissao('recurringbilling.access');
        $businessId = (int) session('user.business_id');
        $filters = [
            // Filtro em linha (2026-12-10 [W]): status visual multi-select em CSV
            // ("retentando,falhou"); vazio = todas. Normalizado no repositório.
            'status_visual' => implode(',', SubscriptionRepository::listaStatusVisual(self::texto($request, 'status', ''))),
            'plan_id'       => max(0, $request->integer('plan_id')),
            'when'          => self::texto($request, 'when', 'any'),
            'busca'         => self::texto($request, 'q', ''),
            // F3b (2026-06-29) — preset "Personalizado": intervalo custom de próxima cobrança.
            'from'          => self::texto($request, 'from', ''),
            'to'            => self::texto($request, 'to', ''),
        ];
        $tab = self::texto($request, 'tab', 'assinaturas');

        return Inertia::render('RecurringBilling/Index', [
            'filters'    => $filters,
            'tab'        => $tab,
            // Onda 21 v9,75 — abre drawer "Nova assinatura" via ?new=1 (atalho N
            // ou primary do sidebar /recurring-billing/create → redirect).
            'openCreate' => $request->boolean('new'),
            // UC-JUNICA-83: a mensalidade que a Jana preencheu (`?rascunho={id}`), nos nomes do store, para o drawer
            // "Nova assinatura" abrir preenchido. Só o rascunho aberto desta pessoa nesta empresa; senão null.
            'rascunhoAssinatura' => $request->integer('rascunho') > 0
                ? app(AssinaturaNovaDaJana::class)->paraTela($businessId, (int) $request->user()?->getAuthIdentifier(), $request->integer('rascunho'))
                : null,

            'kpis' => Inertia::defer(function () use ($businessId) {
                return SubscriptionIndexPresenter::computeKpis(
                    $this->subscriptions->allForKpis($businessId)
                );
            }),

            'subscriptions' => Inertia::defer(function () use ($businessId, $filters) {
                $paginator = $this->subscriptions->paginatedForIndex($businessId, $filters, 50);
                $itens = collect($paginator->items());

                // UC-RBSUB-17: faturas reais dos últimos 12 meses, uma consulta para a página.
                // Fica DENTRO deste defer (e não numa prop deferida à parte) porque o Inertia
                // busca o grupo default numa requisição só: prop separada não chegaria antes e
                // obrigaria a refazer a consulta paginada para saber os ids.
                $hoje = Carbon::now();
                $faturas = $this->subscriptions->faturasDosUltimos12Meses(
                    $businessId,
                    $itens->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    $hoje,
                );
                [$porPeriodo, $porMes, $proxima] = [ReceitaMensal::porPeriodo($itens), ReceitaMensal::porMes($itens), ReceitaMensal::proximaFatura($itens)];
                $junto = ReceitaMensal::faturaUnica($itens, $proxima);

                return [
                    'data' => $itens
                        ->map(fn ($sub, $k) => SubscriptionIndexPresenter::toDrawerPayload($sub) + [
                            // O que o contrato cobra com licenças, itens e descontos; `next_value` é só o valor combinado, que se edita.
                            'cobra' => $porPeriodo[$k] / 100,
                            // O que a próxima fatura deve cobrar, com o que está lançado para ela; nulo quando não sai fatura.
                            'proxima_fatura' => $proxima[$k] === null ? null : $proxima[$k] / 100,
                            // Fatura única: no principal, quantos contratos e o total; na filial, em qual contrato ela sai.
                            'fatura_junta' => ! isset($junto[$k]) ? null : (isset($junto[$k]['total']) ? ['total' => $junto[$k]['total'] / 100] + $junto[$k] : $junto[$k]),
                            'teste_ate' => $sub->status === 'trialing' ? $sub->trial_ends_at?->toDateString() ?? $sub->next_due_date?->toDateString() : null,
                            // O que entra na receita do mês: pausado, cancelado e em teste não trazem nada.
                            'por_mes' => in_array($sub->status, ['active', 'past_due'], true) ? round($porMes[$k], 2) : 0.0,
                            'historico' => SubscriptionIndexPresenter::historico12Meses($faturas->get($sub->id, collect()), $hoje),
                        ])
                        ->values()
                        ->toArray(),
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'last_page'    => $paginator->lastPage(),
                        'per_page'     => $paginator->perPage(),
                        'total'        => $paginator->total(),
                    ],
                ];
            }),

            'plans' => Inertia::defer(function () use ($businessId) {
                $testeGratis = app(FuncoesDaMensalidade::class)->ligada($businessId, 'teste_gratis');

                return Plan::query()
                    ->where('business_id', $businessId)
                    ->where('ativo', true)
                    ->orderBy('valor', 'desc')
                    ->get(['id', 'name', 'valor', 'ciclo', 'descricao_curta', 'fiscal_type', 'trial_days'])
                    ->map(fn ($p) => [
                        'id'          => $p->id,
                        'name'        => $p->name,
                        'cycle'       => $p->ciclo,
                        'cycle_label' => match ($p->ciclo) {
                            'monthly'    => 'mensal',
                            'quarterly'  => 'trimestral',
                            'semiannual' => 'semestral',
                            'yearly'     => 'anual',
                            default      => $p->ciclo,
                        },
                        'price'       => (float) $p->valor,
                        // Só quando a empresa ligou o teste grátis: é o que a gravação vai usar.
                        'dias_gratis' => $testeGratis ? (int) $p->trial_days : 0,
                        'items'       => $p->descricao_curta,
                        'fiscal_type' => $p->fiscal_type,
                    ])
                    ->toArray();
            }),
        ]);
    }

    /**
     * POST /recurring-billing — cria Subscription (Onda 3 v9,75).
     *
     * Multi-tenant Tier 0: business_id da sessão SEMPRE, NUNCA do request.
     * AuditLog via LogsActivity automático.
     */
    public function store(StoreAssinaturaRequest $request): RedirectResponse
    {
        Gate::authorize('create', Subscription::class);

        $businessId = (int) session('user.business_id');
        $data = $request->validated();

        // UC-RBSUB-26: o mesmo envio do formulário (clique duplo, tela lenta) não cria dois contratos.
        $chave = FuncoesDaMensalidade::esquemaPronto() ? ($data['envio_chave'] ?? null) : null;
        if ($chave !== null && ($ja = Subscription::query()->where('business_id', $businessId)->where('envio_chave', $chave)->first()) !== null) {
            return redirect()->route('recurring-billing.index')->with('success', sprintf('Assinatura #%d criada.', $ja->id));
        }

        $plan = Plan::query()
            ->where('business_id', $businessId)
            ->whereKey($this->resolvePlanIdFromCiclo($businessId, $data))
            ->first();

        // UC-RBSUB-27: plano com dias grátis nasce em teste (função `teste_gratis`); a rotina diária passa a cobrar no fim.
        $fimDoTeste = $plan !== null && (int) $plan->trial_days > 0 && app(FuncoesDaMensalidade::class)->ligada($businessId, 'teste_gratis')
            ? Carbon::today()->addDays((int) $plan->trial_days)->toDateString() : null;
        $primeira = $fimDoTeste !== null ? max($fimDoTeste, Carbon::parse($data['data_proxima_cobranca'])->toDateString()) : $data['data_proxima_cobranca'];

        // Nascer abaixo do plano é desconto como outro qualquer: passa pelo mesmo limite sem aprovação. Noutro prazo, compara o preço
        // do plano trazido para ele: trimestral de um plano mensal vale três vezes o plano. "A cada tantos dias" cobra no prazo do plano.
        $rascunho = new Subscription(['business_id' => $businessId, 'plan_id' => $plan?->id, 'metadata' => []]);
        if ($plan !== null) {
            $vezes = $plan->ciclo === 'custom' ? 1.0 : CicloDaAssinatura::meses($data['ciclo']) / CicloDaAssinatura::meses(CicloDaAssinatura::daTela((string) $plan->ciclo));
            try {
                app(ContratoDaMensalidade::class)->conferirBaixa($rascunho, (int) round((float) $plan->valor * 100), (int) round((float) $data['valor'] * 100), $vezes);
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['valor' => $e->getMessage()]);
            }
        }

        // O contrato e a primeira linha do histórico entram juntos, ou nenhum entra.
        $sub = DB::transaction(function () use ($businessId, $plan, $data, $fimDoTeste, $primeira, $rascunho, $chave, $request): Subscription {
            $sub = Subscription::create([
                'business_id'         => $businessId,
                'plan_id'             => $plan?->id,
                'contact_id'          => (int) $data['contact_id'],
                'status'              => $fimDoTeste !== null ? 'trialing' : 'active',
                'start_date'          => Carbon::today()->toDateString(),
                'next_due_date'       => $primeira,
                'billing_anchor_date' => $primeira,
                'payment_method'      => $this->mapFormaPagamento($data['forma_pagamento'] ?? 'boleto'),
                // metadata.nota: só entra quando a assinatura escolhe a própria nota; sem ela, herda do plano.
                'metadata'            => NotaDaAssinatura::aplicar([
                    'valor'       => $data['valor'],
                    'ciclo'       => $data['ciclo'],
                    'gateway'     => $data['gateway'] ?? 'inter',
                    'descricao'   => $data['descricao'] ?? null,
                    'created_via' => 'recurring-billing.store',
                ] + (array) $rascunho->metadata, $data['nota'] ?? null),
            ] + ($chave === null ? [] : ['envio_chave' => $chave]) + ($fimDoTeste === null ? [] : ['trial_ends_at' => $fimDoTeste])
              + Subscription::reajusteDeContratoNovo(Carbon::today()->toDateString()));

            SubscriptionEvent::anotar($sub, sprintf('Contrato criado. %s em %s.', $fimDoTeste !== null ? 'Teste grátis; a primeira cobrança vence' : 'A primeira cobrança vence', Carbon::parse($primeira)->format('d/m/Y')),
                SubscriptionEvent::KIND_CREATE, (int) $request->user()?->getAuthIdentifier());

            return $sub;
        });

        // UC-JUNICA-83: salvou a mensalidade que a Jana preencheu; fecha só o rascunho aberto desta pessoa.
        if ((int) ($data['rascunho_id'] ?? 0) > 0) {
            app(RascunhosAoLado::class)->fechar(
                $businessId, (int) $request->user()?->getAuthIdentifier(), (int) $data['rascunho_id'], 'salvo', AssinaturaNovaDaJana::TIPO, 0,
            );
        }

        return redirect()
            ->route('recurring-billing.index')
            ->with('success', sprintf('Assinatura #%d criada.', $sub->id));
    }

    /**
     * POST /recurring-billing/{id}/cancelar — cancela contrato (US-RB-005).
     *
     * Cancelamento imediato: status=canceled + canceled_at=now + churn_reason.
     * AuditLog automático via LogsActivity.
     */
    public function cancelar(CancelSubscriptionRequest $request, int $id, AssinaturaCobrancaService $cobrancas, ContratoDaMensalidade $contratos): RedirectResponse|JsonResponse
    {
        $sub = $this->loadOwnedOrFail($id);
        Gate::authorize('cancel', $sub);

        if ($sub->status === 'canceled') {
            return $this->respondError($request, 'Assinatura já está cancelada.', 422);
        }
        try {
            $r = $contratos->encerrarAgora($sub, $request->string('churn_reason')->toString(), $request->validated('multa'),
                $request->input('faturas_a_vencer') === 'cancelar', $cobrancas, (int) $request->user()?->getAuthIdentifier());
        } catch (\DomainException $e) {
            return $this->respondError($request, $e->getMessage(), 422);
        }

        return $this->respondOk($request, sprintf('Assinatura #%d cancelada (%s).', $sub->id, $sub->churn_reason).$r['texto'], ['subscription' => $sub->fresh(), 'faturas_abertas' => $r['faturas']]);
    }

    /**
     * POST /recurring-billing/{id}/pix-automatico — pede ao banco a recorrência do Pix Automático e
     * devolve o QR (Pix copia e cola) para o cliente aprovar no app do banco (US-RB-020 · decisão
     * [W] 2026-10-26). Só com `RB_COBRAR_PIX_AUTOMATICO` ligada; assinatura de outro business → 404.
     */
    public function solicitarPixAutomatico(Request $request, int $id, MandatoPixAutomatico $mandatos): RedirectResponse|JsonResponse
    {
        abort_unless(\Modules\RecurringBilling\Services\CobradorPixAutomatico::ligado((int) session('user.business_id')), 404);
        $sub = $this->loadOwnedOrFail($id);
        Gate::authorize('update', $sub);

        try {
            $mandato = $mandatos->solicitar((int) $sub->business_id, (int) $sub->id);
        } catch (\DomainException $e) {
            return $this->respondError($request, $e->getMessage(), 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[rb.pix_automatico] pedido de autorização falhou', [
                'business_id' => $sub->business_id, 'subscription_id' => $sub->id, 'erro' => $e->getMessage(),
            ]);

            return $this->respondError($request, 'O banco não respondeu ao pedido de autorização. Tente de novo.', 502);
        }

        return $this->respondOk($request, 'Autorização do Pix Automático pedida ao banco.', ['mandato' => $mandato]);
    }

    /**
     * POST /recurring-billing/{id}/pausar — pausa assinatura.
     *
     * Status=paused + paused_at=now + paused_until opcional. AuditLog automático.
     */
    public function pausar(PauseSubscriptionRequest $request, int $id): RedirectResponse|JsonResponse
    {
        $sub = $this->loadOwnedOrFail($id);
        Gate::authorize('pause', $sub);

        DB::transaction(function () use ($sub, $request): void {
            $sub->update([
                'status'       => 'paused',
                'paused_at'    => now(),
                'paused_until' => $request->date('paused_until'),
            ]);
            SubscriptionEvent::anotar($sub, 'Pausada'.($sub->paused_until ? ' até '.$sub->paused_until->format('d/m/Y') : '').'. Nenhuma fatura nova sai.', SubscriptionEvent::KIND_STATUS, (int) $request->user()?->getAuthIdentifier());
        });

        $msg = sprintf('Assinatura #%d pausada%s.',
            $sub->id,
            $sub->paused_until ? ' até '.$sub->paused_until->format('d/m/Y') : ' indefinidamente'
        );
        $voltaSozinha = app(FuncoesDaMensalidade::class)->ligada((int) $sub->business_id, 'volta_da_pausa')
            || in_array((int) $sub->business_id, array_map('intval', (array) config('recurringbilling_pausas.retomar_business_ids', [])), true);
        if ($sub->paused_until !== null) {
            $msg .= $voltaSozinha ? ' Volta sozinha nesse dia.' : ' Ela não volta sozinha: reative no dia, ou ligue "Volta da pausa" em Contratos.';
        }

        return $this->respondOk($request, $msg, ['subscription' => $sub->fresh()]);
    }

    /**
     * POST /recurring-billing/{id}/reativar — reativa subscription pausada.
     *
     * O que venceu durante a pausa não é cobrado, a não ser com `cobrar_parados`. O dia de vencimento
     * do cliente não muda (AssinaturaService::retomar).
     */
    public function reativar(Request $request, int $id, AssinaturaService $assinaturas): RedirectResponse|JsonResponse
    {
        $sub = $this->loadOwnedOrFail($id);
        Gate::authorize('resume', $sub);

        $r = DB::transaction(function () use ($assinaturas, $sub, $request): array {
            $r = $assinaturas->retomar((int) $sub->business_id, (int) $sub->id, $request->boolean('cobrar_parados'));
            if ($r['ok'] ?? false) {
                SubscriptionEvent::anotar($r['subscription'], 'Reativada'.($r['subscription']->status === 'trialing' ? ', ainda no teste grátis' : '').'. Próxima cobrança em '.($r['subscription']->next_due_date?->format('d/m/Y') ?? 'data a definir').'.',
                    SubscriptionEvent::KIND_STATUS, (int) $request->user()?->getAuthIdentifier());
            }

            return $r;
        });
        if (! ($r['ok'] ?? false)) {
            return $this->respondError($request, (string) ($r['error'] ?? 'Não deu para reativar a assinatura.'), (int) ($r['http_status'] ?? 422));
        }

        $sub = $sub->fresh();
        $msg = sprintf('Assinatura #%d reativada. Próxima cobrança em %s.', $sub->id, $sub->next_due_date?->format('d/m/Y') ?? '—');
        if (($r['nao_cobrado_desde'] ?? null) !== null) {
            $msg .= sprintf(' O que venceu desde %s, durante a pausa, não será cobrado.', \Illuminate\Support\Carbon::parse($r['nao_cobrado_desde'])->format('d/m/Y'));
        }

        return $this->respondOk($request, $msg, ['subscription' => $sub]);
    }

    /**
     * POST /recurring-billing/{id}/reenviar-nfe — Onda 20 wire.
     *
     * Reenvia o DANFE da NF-e vinculada à última fatura paga desta assinatura.
     * Delega para NfeEmissaoController::reenviarEmail (in-process).
     *
     * Só reenvia pela NF-e vinculada: `invoice.metadata.nfe_emissao_id`, gravado
     * pelo listener do gateway (US-RB-044). Sem vínculo → 422. Até 2026-11-19 havia
     * uma heurística que pegava a última NF-e autorizada da EMPRESA numa janela de
     * ±7 dias, sem filtrar cliente — reenviava DANFE de outro cliente (auditoria RB d3).
     *
     * A chamada in-process pula o middleware de rota do NfeBrasil, então a
     * permissão de reenvio (PermissaoNfe::REENVIAR) é conferida aqui.
     */
    public function reenviarNfe(Request $request, int $id): JsonResponse
    {
        $this->exigirPermissao('recurringbilling.access', $request);
        $sub = $this->loadOwnedOrFail($id);

        // 1. Acha última invoice paga (timeline business-correta).
        $lastPaid = Invoice::query()
            ->where('business_id', $sub->business_id)
            ->where('subscription_id', $sub->id)
            ->where('status', 'paid')
            ->orderByDesc('pago_em')
            ->orderByDesc('id')
            ->first();

        if ($lastPaid === null) {
            return response()->json([
                'ok'      => false,
                'error'   => 'sem_invoice_paga',
                'message' => 'Nenhuma fatura paga encontrada pra reenviar NFe.',
            ], 422);
        }

        // 2. NF-e vinculada à fatura (sem heurística — ver docblock).
        $emissaoId = $this->resolveNfeEmissaoId($lastPaid);

        if ($emissaoId === null) {
            return response()->json([
                'ok'      => false,
                'error'   => 'sem_nfe_vinculada',
                'message' => 'A última fatura paga não tem NF-e vinculada. Reenvie pela tela de notas fiscais.',
            ], 422);
        }

        // 3. Delega pra endpoint canônico NfeBrasil (in-process call evita HTTP).
        $controllerFqcn = \Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class;
        if (! class_exists($controllerFqcn)) {
            return response()->json([
                'ok'      => false,
                'error'   => 'nfe_module_indisponivel',
                'message' => 'Módulo NfeBrasil não está disponível neste ambiente.',
            ], 503);
        }

        if (! $this->podeReenviarNfe($request)) {
            return response()->json([
                'ok'      => false,
                'error'   => 'sem_permissao_nfe',
                'message' => 'Sem permissão para reenviar a nota fiscal.',
            ], 403);
        }

        try {
            /** @var \Illuminate\Http\JsonResponse $response */
            $response = app($controllerFqcn)->reenviarEmail($request, $emissaoId);
        } catch (\Throwable $e) {
            // O detalhe vai pro log, não pro front: a mensagem da exceção pode carregar
            // caminho de arquivo, SQL ou dado do destinatário.
            \Illuminate\Support\Facades\Log::warning('rb.reenviar_nfe.falhou', [
                'business_id'     => $sub->business_id,
                'subscription_id' => $sub->id,
                'emissao_id'      => $emissaoId,
                'exception'       => $e::class,
            ]);

            return response()->json([
                'ok'      => false,
                'error'   => 'nfe_reenvio_falhou',
                'message' => 'Não foi possível reenviar o DANFE agora. Tente de novo em instantes.',
            ], 503);
        }

        // 4. Append-only event na timeline (Onda 16 integração).
        SubscriptionEvent::create([
            'business_id'     => $sub->business_id,
            'subscription_id' => $sub->id,
            'kind'            => SubscriptionEvent::KIND_NF,
            'by_actor'        => optional(auth()->user())->first_name ?? 'sistema',
            'body'            => sprintf('DANFE da NFe #%d reenviada por email.', $emissaoId),
            'occurred_at'     => now(),
        ]);

        return response()->json([
            'ok'         => true,
            'message'    => 'DANFE reenviada por email.',
            'emissao_id' => $emissaoId,
            'invoice_id' => $lastPaid->id,
            'upstream'   => $response->getData(true),
        ]);
    }

    /**
     * GET /recurring-billing/contacts/search — autocomplete cliente do drawer.
     *
     * Multi-tenant Tier 0 (ADR 0093): scope business_id da sessão SEMPRE.
     * Pattern reusado de Whatsapp InboxController::searchContacts (US-WA-064).
     * Só type customer/both (lead ainda não é cliente; supplier não assina).
     */
    public function searchContacts(Request $request): JsonResponse
    {
        Gate::authorize('create', Subscription::class);

        $businessId = (int) session('user.business_id');
        $q = trim(self::texto($request, 'q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['contacts' => []], 200);
        }

        // Seguimento U2 r1: número compara como a busca global (FiltroDePessoa — nome por trecho; celular só
        // os 4 finais exatos ou completo; CPF/CNPJ só completo; e-mail só igual) e conta no limite por minuto.
        // Celular e documento voltam inteiros só para quem vê os clientes (customer.view); o resto vê o final.
        $usuario = $request->user() ?? auth()->user();
        \App\Support\Busca\LimiteDeBusca::exigir($usuario, $q);
        $veInteiro = (bool) $usuario?->can('customer.view');

        $contacts = \App\Contact::query()
            ->where('contacts.business_id', $businessId)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->where(function ($w) use ($q) {
                \App\Support\Busca\FiltroDePessoa::aplicar($w, $q);
                $w->orWhere('contacts.email', $q);
            })
            ->orderBy('contacts.name')
            ->limit(15)
            ->get(['contacts.id', 'contacts.name', 'contacts.mobile', 'contacts.email', ...array_map(fn (string $c) => 'contacts.'.$c, DocumentoDoCliente::colunas())]);

        return response()->json([
            'contacts' => $contacts->map(fn ($c) => [
                'id'         => $c->id,
                // Achado pelo CPF/CNPJ ou pelo e-mail: sem customer.view, só a confirmação de que existe.
                'name'       => $veInteiro || ! \App\Support\Busca\FiltroDePessoa::achouPorDocumentoOuEmail($q, [DocumentoDoCliente::de($c)], $c->email) ? $c->name : null,
                'mobile'     => $veInteiro ? $c->mobile : \App\Support\Busca\FiltroDePessoa::mascarar($c->mobile),
                'email'      => $veInteiro ? $c->email : null,
                'tax_number' => $veInteiro ? DocumentoDoCliente::de($c) : \App\Support\Busca\FiltroDePessoa::mascarar(DocumentoDoCliente::de($c), 2),
            ])->all(),
        ], 200);
    }

    /**
     * PUT /recurring-billing/{id} — atualiza cobrança (valor / ciclo / forma).
     *
     * Onda 23 v9,75: wira o serviço AssinaturaCobrancaService::atualizarCobrancaAssinatura
     * (lógica já existia, faltava a rota canônica). Edição parcial (UpdateAssinaturaRequest:
     * todos os campos sometimes — pelo menos 1). Multi-tenant Tier 0 + Gate update.
     */
    public function update(
        UpdateAssinaturaRequest $request,
        int $id,
        AssinaturaCobrancaService $service,
    ): RedirectResponse|JsonResponse {
        $sub = $this->loadOwnedOrFail($id);
        Gate::authorize('update', $sub);

        $dados = $request->validated();
        $mexeNaNota = $request->exists('nota');
        // Licenças contratadas (decisão [W] 2026-12-21): coluna própria, fora da cobrança — como a nota.
        $mexeNasLicencas = array_key_exists('licencas_contratadas', $dados);
        $licencas = $mexeNasLicencas ? $dados['licencas_contratadas'] : null;
        unset($dados['nota'], $dados['licencas_contratadas']);

        // Só a nota e/ou as licenças mudaram: não passa pelo serviço de cobrança (ele exige valor,
        // ciclo ou forma e reflete no gateway). Nenhuma das duas mexe em valor.
        if (($mexeNaNota || $mexeNasLicencas) && $dados === []) {
            if (! in_array($sub->status, ['active', 'trialing', 'past_due', 'paused'], true)) {
                return $this->respondError($request, 'Assinatura cancelada nao pode ser atualizada. Crie uma nova.', 422);
            }
            if ($mexeNaNota) {
                $this->gravarNota($sub, $request->input('nota'));
            }
            if ($mexeNasLicencas) {
                $sub->update(['licencas_contratadas' => $licencas]);
            }

            return $this->respondOk(
                $request,
                sprintf('Assinatura #%d atualizada.', $sub->id),
                ['subscription' => $sub->fresh()],
            );
        }

        $result = $service->atualizarCobrancaAssinatura(
            (int) session('user.business_id'),
            $sub->id,
            $dados,
        );

        if (! ($result['ok'] ?? false)) {
            return $this->respondError(
                $request,
                $result['error'] ?? 'Falha ao atualizar a assinatura.',
                (int) ($result['http_status'] ?? 422),
            );
        }

        if ($mexeNaNota) {
            // Depois do serviço, que regrava o metadata: lê o atual para não desfazer o que ele gravou.
            $this->gravarNota($sub->fresh(), $request->input('nota'));
        }

        if ($mexeNasLicencas) {
            $sub->fresh()->update(['licencas_contratadas' => $licencas]);
        }
        $depois = $sub->fresh('plan');
        $aviso = isset($dados['valor']) || isset($dados['ciclo'])
            ? ' A próxima fatura sai por '.ContratoDaMensalidade::reais(app(ContratoDaMensalidade::class)->mensalidade($depois)).'.' : '';
        // UC-RBSUB-23: contrato de antes da regra segue o plano. A tela diz isso em vez de deixar parecer que o valor mudou.
        if ($aviso !== '' && $depois->plan_id !== null && ! app(FuncoesDaMensalidade::class)->cobraPeloContrato($depois)) {
            $aviso .= ' Este contrato segue o preço do plano: para cobrar pelo valor do contrato, ligue "Valor do contrato" na aba Funções.';
        }

        return $this->respondOk(
            $request,
            sprintf('Assinatura #%d atualizada.', $sub->id).$aviso,
            ['subscription' => $sub->fresh()],
        );
    }

    // ─── Helpers ───────────────────────────────────────────────────────

    /**
     * Grava metadata.nota (ou tira a chave, quando volta a herdar do plano).
     *
     * @param  array<string, mixed>|null  $nota
     */
    private function gravarNota(Subscription $sub, ?array $nota): void
    {
        $sub->update(['metadata' => NotaDaAssinatura::aplicar($sub->metadata ?? [], $nota)]);
    }

    /**
     * Carrega Subscription scopada por business_id + 404 se não pertence.
     */
    private function loadOwnedOrFail(int $id): Subscription
    {
        $businessId = (int) session('user.business_id');
        $sub = $this->subscriptions->acharPorId($businessId, $id);

        abort_if($sub === null, 404, 'Assinatura não encontrada.');

        return $sub;
    }

    /**
     * Resposta unificada XHR (Inertia partial / fetch) OR redirect legado.
     */
    private function respondOk(Request $request, string $message, array $payload = []): RedirectResponse|JsonResponse
    {
        if (self::querJson($request)) {
            return response()->json(['ok' => true, 'message' => $message, 'msg' => $message] + $payload);
        }

        return redirect()->back()->with('success', $message);
    }

    /** A visita do Inertia precisa de redirect: com JSON ela mostra a resposta crua por cima da tela. */
    private static function querJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->header('X-Inertia');
    }

    private function respondError(Request $request, string $message, int $status): RedirectResponse|JsonResponse
    {
        if (self::querJson($request)) {
            return response()->json(['ok' => false, 'message' => $message, 'msg' => $message], $status);
        }

        return redirect()->back()->withErrors(['_error' => $message]);
    }

    /**
     * nfe_emissoes.id vinculada à fatura: só o hint explícito em
     * `invoice.metadata.nfe_emissao_id`. Sem hint, null (o chamador responde 422).
     */
    private function resolveNfeEmissaoId(Invoice $invoice): ?int
    {
        $meta = is_array($invoice->metadata) ? $invoice->metadata : [];
        $id = (int) ($meta['nfe_emissao_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Mesma regra do middleware de rota do NfeBrasil para o reenvio: qualquer uma das
     * permissões de PermissaoNfe::REENVIAR (o dono do negócio passa pelo Gate::before).
     */
    private function podeReenviarNfe(Request $request): bool
    {
        $user = $request->user();
        $middleware = 'Modules\NfeBrasil\Http\Middleware\PermissaoNfe';
        if ($user === null || ! class_exists($middleware)) {
            return false;
        }

        foreach (explode(',', (string) constant($middleware.'::REENVIAR')) as $permissao) {
            if ($user->can(trim($permissao))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mapeia forma_pagamento PT (StoreAssinaturaRequest) → enum payment_method (DB).
     */
    private function mapFormaPagamento(string $forma): ?string
    {
        return match ($forma) {
            'cartao' => 'card',
            'pix'    => 'pix',
            'boleto' => 'boleto',
            default  => null,
        };
    }

    /**
     * Heurística pra resolver plan_id se request não tiver — busca primeiro plano
     * ativo cujo ciclo + valor batem. Se nada bater, retorna null (Subscription
     * aceita plan_id nullable em testes; em prod o front sempre manda plan_id).
     */
    private function resolvePlanIdFromCiclo(int $businessId, array $data): ?int
    {
        if (! empty($data['plan_id'])) {
            return (int) $data['plan_id'];
        }

        $cicloMap = [
            'mensal'     => 'monthly',
            'trimestral' => 'quarterly',
            'semestral'  => 'semiannual',
            'anual'      => 'yearly',
        ];
        $cicloDb = $cicloMap[$data['ciclo']] ?? null;
        if ($cicloDb === null) {
            return null;
        }

        return Plan::query()
            ->where('business_id', $businessId)
            ->where('ciclo', $cicloDb)
            ->where('valor', $data['valor'])
            // UC-RBSUB-28: plano desativado não recebe contrato novo só porque o preço combinado é igual ao dele.
            ->where('ativo', true)
            ->value('id');
    }
}

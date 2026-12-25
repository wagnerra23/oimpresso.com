<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Controllers;

use Modules\RecurringBilling\Http\Controllers\Concerns\LeTexto;
use Modules\RecurringBilling\Http\Controllers\Concerns\ExigePermissaoRb;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Repositories\InvoiceRepository;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\BoletoDaFatura;
use Spatie\Activitylog\Facades\Activity;
use Modules\RecurringBilling\Support\DocumentoDoCliente;

/**
 * Controller thin de operações sobre rb_invoices (foundation US-RB-043).
 *
 * US-RB-042: endpoint cancel() delega pra AssinaturaCobrancaService (SoC brutal)
 * + audit via Spatie Activity Log + permissão `recurringbilling.invoices.cancel`.
 *
 * Wave J 2026-05-16: lógica de gateway/transaction movida pro Service —
 * controller fica HTTP-only (auth/session/audit/response shape).
 */
class InvoiceController extends Controller
{
    use LeTexto;
    use ExigePermissaoRb;

    public function __construct(
        private readonly AssinaturaCobrancaService $cobrancas,
        private readonly InvoiceRepository $invoices,
        private readonly BoletoDaFatura $boletos,
    ) {}

    /**
     * GET /recurring-billing/faturas — Page Inertia Faturas (Onda 7 v9,75).
     *
     * Reusa charter Cowork pattern de RecurringBilling/Index.tsx (4 KPIs · filter bar ·
     * tabela). Cancelar via POST /financeiro/rb-invoices/{invoice}/cancelar (existente).
     *
     * Multi-tenant Tier 0: session('user.business_id') + HasBusinessScope auto em Invoice.
     * Inertia::defer em kpis + invoices (props caras — agregação + paginate eager).
     *
     * @see resources/js/Pages/RecurringBilling/Faturas/Index.tsx
     * @see resources/js/Pages/RecurringBilling/Faturas/Index.charter.md
     */
    public function index(Request $request): InertiaResponse
    {
        $this->exigirPermissao('recurringbilling.invoices.view');
        $businessId = (int) session('user.business_id');

        $filters = [
            'status'  => self::texto($request, 'status', 'all'),
            'gateway' => self::texto($request, 'gateway', 'all'),
            'periodo' => self::texto($request, 'periodo', 'all'),
            'busca'   => self::texto($request, 'q', ''),
        ];

        return Inertia::render('RecurringBilling/Faturas/Index', [
            'filters' => $filters,
            // UC-RBFAT-35 — mudar o vencimento de uma fatura em aberto, função por empresa.
            'podeAdiar' => (bool) auth()->user()?->can('recurringbilling.invoices.charge') && app(\Modules\RecurringBilling\Services\FuncoesDaMensalidade::class)->ligada($businessId, 'adiar_fatura'),
            // US-RB-079 — dar como perda e devolver: quem pode cancelar fatura, na empresa que ligou a função.
            'encerrar' => collect(['perda', 'devolucao'])->filter(fn (string $f) => (bool) auth()->user()?->can('recurringbilling.invoices.cancel')
                && app(\Modules\RecurringBilling\Services\FuncoesDaMensalidade::class)->ligada($businessId, $f))->values()->all(),

            'kpis' => Inertia::defer(function () use ($businessId) {
                return $this->invoices->kpisForIndex($businessId);
            }),

            'invoices' => Inertia::defer(function () use ($businessId, $filters) {
                $paginator = $this->invoices->paginatedForIndex($businessId, $filters, 50);
                $hoje = Carbon::now()->startOfDay();
                // US-RECURRINGBILLING-003: boleto pagável de cada fatura da página, numa consulta só.
                $boletoLigado = $this->boletos->habilitado();
                $boletos = $boletoLigado
                    ? $this->boletos->pagaveis($businessId, collect($paginator->items())->map(fn (Invoice $i) => (int) $i->id)->all())
                    : collect();

                return [
                    'data' => collect($paginator->items())->map(function (Invoice $inv) use ($hoje, $boletos, $boletoLigado) {
                        $venc = $inv->vencimento ? Carbon::parse($inv->vencimento)->startOfDay() : null;
                        $diasDeltaVenc = $venc ? $hoje->diffInDays($venc, false) : null;
                        $isOverdue = $inv->status === 'overdue'
                            || ($inv->status === 'open' && $venc && $venc->lt($hoje));

                        return [
                            'id'                 => $inv->id,
                            'numero_documento'   => $inv->numero_documento,
                            'cliente_nome'       => $inv->contact?->name ?? '—',
                            'cliente_cnpj'       => DocumentoDoCliente::de($inv->contact),
                            'subscription_id'    => $inv->subscription_id,
                            'plano_nome'         => $inv->subscription?->plan?->name,
                            'valor'              => (float) $inv->valor,
                            'vencimento'         => $inv->vencimento?->toDateString(),
                            'dias_delta_venc'    => $diasDeltaVenc,
                            'is_overdue'         => $isOverdue,
                            'pago_em'            => $inv->pago_em?->toDateTimeString(),
                            'status'             => $isOverdue && $inv->status === 'open'
                                ? 'overdue' // derivado
                                : $inv->status,
                            'gateway'            => $inv->gateway,
                            'gateway_ref'        => $inv->gateway_ref,
                            'is_cancelavel'      => in_array($inv->status, ['open', 'overdue'], true)
                                || ($inv->status === 'open' && $isOverdue),
                            'boleto'             => ($b = $boletos->get((int) $inv->id)) !== null
                                ? ['pdf_url' => $b->boleto_pdf_url, 'linha_digitavel' => $b->linha_digitavel]
                                : null,
                            'pode_gerar_boleto'  => $boletoLigado
                                && in_array($inv->status, ['open', 'overdue'], true)
                                && ! $boletos->has((int) $inv->id),
                        ];
                    })->values()->toArray(),
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'last_page'    => $paginator->lastPage(),
                        'per_page'     => $paginator->perPage(),
                        'total'        => $paginator->total(),
                    ],
                ];
            }),
        ]);
    }

    /**
     * POST /financeiro/rb-invoices/{invoice}/boleto — US-RECURRINGBILLING-003.
     *
     * Gera o boleto da fatura pelo PaymentGateway, ou devolve o que ela já tem (o banco cobra
     * tarifa por emissão: clicar duas vezes não emite duas). Permissão `invoices.charge`, a mesma
     * de cobrar a fatura. A regra e o valor ficam no `BoletoDaFatura`; aqui só HTTP.
     */
    public function boleto(Request $request, int $invoiceId): JsonResponse
    {
        if (! auth()->user()?->can('recurringbilling.invoices.charge')) {
            return response()->json(['ok' => false, 'mensagem' => 'Sem permissão recurringbilling.invoices.charge'], 403);
        }

        $businessId = (int) $request->session()->get('business.id');
        $r = $this->boletos->emitir($businessId, $invoiceId);

        return response()->json([
            'ok' => $r['ok'],
            'mensagem' => $r['mensagem'],
            'emitido' => $r['emitido'],
            'boleto' => $r['ok'] ? ['pdf_url' => $r['boleto_pdf_url'], 'linha_digitavel' => $r['linha_digitavel']] : null,
        ], $r['http_status']);
    }

    /**
     * POST /financeiro/rb-invoices/{invoice}/cancelar
     *
     * Cancela invoice no gateway e marca status=canceled.
     * Idempotente — se já canceled, retorna 200 sem repetir cancelamento.
     */
    public function cancel(Request $request, int $invoiceId): JsonResponse
    {
        // `invoices.cancel` no PLURAL, como as irmãs do módulo (`invoices.view`,
        // `invoices.charge`, `subscriptions.cancel`). Era `invoice.cancel` no
        // singular, que não é declarada em lugar nenhum: ninguém podia recebê-la
        // e cancelar fatura só funcionava pra admin via Gate::before. Diferente
        // do caso irmão em AssinaturaController, aqui NÃO havia permissão
        // existente que cobrisse — `view` e `charge` não são cancelamento — então
        // a permissão foi declarada no DataController. US-GOV-059 classe C.
        if (! auth()->user()?->can('recurringbilling.invoices.cancel')) {
            return response()->json([
                'ok' => false,
                'error' => 'Sem permissão recurringbilling.invoices.cancel',
            ], 403);
        }

        $businessId = (int) $request->session()->get('business.id');
        $motivo = trim(self::texto($request, 'motivo', 'ACERTOS'));

        $result = $this->cobrancas->cancelInvoice($businessId, $invoiceId, $motivo);

        // Audit always (success or failure) — usa invoice retornado pelo Service
        if (isset($result['invoice']) && $result['invoice'] instanceof Invoice) {
            $this->logActivity(
                $result['invoice'],
                $request,
                $result['gateway_used'] ?? ($result['gateway'] ?? null),
                $motivo,
                $result['error'] ?? null,
            );
        }

        if ($result['ok']) {
            return response()->json(array_filter([
                'ok' => true,
                'gateway_call' => $result['gateway_call'] ?? false,
                'skipped' => $result['skipped'] ?? null,
            ], fn ($v) => $v !== null));
        }

        return response()->json(array_filter([
            'ok' => false,
            'gateway_call' => $result['gateway_call'] ?? false,
            'gateway' => $result['gateway'] ?? null,
            'error' => $result['error'] ?? null,
            'requires_manual_action' => $result['requires_manual_action'] ?? null,
        ], fn ($v) => $v !== null), $result['http_status'] ?? 500);
    }

    private function logActivity(
        Invoice $invoice,
        Request $request,
        ?string $gateway,
        ?string $motivo,
        ?string $error = null,
    ): void {
        $properties = [
            'invoice_id'       => $invoice->id,
            'numero_documento' => $invoice->numero_documento,
            'gateway'          => $gateway,
            'gateway_ref'      => $invoice->gateway_ref,
            'motivo'           => $motivo,
            'business_id'      => $invoice->business_id,
        ];
        if ($error) {
            $properties['error'] = $error;
        }

        activity('recurringbilling.invoice')
            ->performedOn($invoice)
            ->causedBy($request->user())
            ->withProperties($properties)
            ->log($error ? 'invoice.cancel.failed' : 'invoice.canceled');
    }
}

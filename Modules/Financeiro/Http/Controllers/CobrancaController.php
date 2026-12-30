<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\Account;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use App\Contact;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Services\EnvioDeCobrancaAoCliente;
use Modules\Financeiro\Services\PagamentosSemDestinoAbertos;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CardToken;
use Modules\PaymentGateway\Exceptions\CardDeclinedException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\IdempotencyConflictException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Http\Controllers\Settings\CobrancaCnabArquivosController;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Repositories\CobrancaQuery;
use Modules\PaymentGateway\Services\BoletoNoBanco;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\Inter\InterPassoDoDia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * Tela /financeiro/cobranca — F3 PaymentGateway UI Tela 1.
 *
 * Substitui /financeiro/boletos. Escopo expandido pra todos tipos de
 * cobrança (boleto + pix_cob + pix_cobv + pix_recv + card), todos gateways
 * (Inter/C6/Asaas/BCB Pix/PesaPal) e todas origens (sale/invoice/sub_license).
 *
 * Persona-foco: Eliana [E] (financeiro escritório) + Larissa [Cliente Piloto]
 * via Sells drawer chip (PR-3).
 *
 * Origem: Cowork F1 + F1.5 (score 96/100) aprovado [W] 2026-05-19. ADR 0144 +
 * ADR 0170. Charter: resources/js/Pages/Financeiro/Cobranca/Index.charter.md.
 *
 * Inertia::defer() em props pesadas (cobrancas/kpis/funil) — pattern canon
 * RUNBOOK-inertia-defer-pattern.md (validado D-14 300ms → 50ms).
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093) — Models PaymentGateway\Cobranca
 * e PaymentGatewayCredential herdam business_id global scope via
 * HasBusinessScope.
 *
 * Permission canon: financeiro.dashboard.view (granularidade
 * paymentgateway.cobranca.view em backlog F2).
 */
class CobrancaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:financeiro.dashboard.view');
    }

    public function index(Request $request, CobrancaQuery $query): Response
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));
        $hoje = CarbonImmutable::today();

        $filtros = [
            'status' => $request->string('status')->toString() ?: null,
            'tipo' => $request->string('tipo')->toString() ?: null,
            'gateway' => $request->string('gateway')->toString() ?: null,
            'account_id' => $request->integer('account_id') ?: null,
            'origem' => $request->string('origem')->toString() ?: null,
            'busca' => $request->string('busca')->toString() ?: null,
        ];

        // Wagner SaaS dogfooding: o business dono da plataforma vê origem
        // subscription_license; demais não. Id centralizado em config (não magic
        // number — ver NoHardcodeBusinessIdInModulesTest).
        $isSaasBusiness = $businessId === (int) config('app.saas_owner_business_id');

        return Inertia::render('Financeiro/Cobranca/Index', [
            'today' => $hoje->toDateString(),
            'filtros' => $filtros,
            'isSaasBusiness' => $isSaasBusiness,
            'accounts' => $this->listarContasDestino($businessId),
            'gateways' => $query->gateways($businessId),

            // Só para quem pode trocar arquivos com o banco: a faixa do dia e o atalho da tela guiada do Inter.
            'podeTrocarArquivos' => (bool) $request->user()?->can('trocar-arquivos-com-o-banco'),
            // UC-COB-26 e 34: só quem pode vê o botão de cancelar no banco; a rota confere de novo.
            'podeCancelarNoBanco' => (bool) $request->user()?->can(CobrancaNoBancoController::PERMISSAO_CANCELAR),

            // Defer props caras (Inertia::defer DEFAULT — RUNBOOK pattern)
            'cobrancas' => Inertia::defer(fn () => $query->listar($businessId, $filtros, $hoje)),
            'kpis' => Inertia::defer(fn () => $query->kpis($businessId, $hoje)),
            'funil' => Inertia::defer(fn () => $query->funil($businessId, $hoje)),
            // US-FIN-089: boleto pago que não teve título aberto para baixar — o financeiro decide.
            'pagamentosSemDestino' => Inertia::defer(fn () => app(PagamentosSemDestinoAbertos::class)->listar($businessId)),
            // UC-COB-24: o passo de hoje na troca de arquivos com o Inter, uma linha por conta.
            'arquivosInter' => Inertia::defer(fn () => $request->user()?->can('trocar-arquivos-com-o-banco')
                ? $this->passosDoInter($businessId)
                : []),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function passosDoInter(int $businessId): array
    {
        return PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->where('gateway_key', BoletoInterPorArquivo::GATEWAY)
            ->where('ativo', true)
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentGatewayCredential $c) => app(InterPassoDoDia::class)->resumo($c))
            ->values()
            ->all();
    }

    /**
     * UC-COB-12 — baixar / reimprimir o PDF do boleto (2ª via).
     *
     *  - Boleto de gateway (Asaas, Inter…): o banco devolveu `boleto_pdf_url` → redireciona para ela.
     *  - Boleto por arquivo (CNAB/BB): o PDF está no disco da empresa → reaproveita o download do
     *    PaymentGateway (`CobrancaCnabArquivosController::boleto`), que confere a pasta `biz-{id}`.
     *  - Boleto do C6 (UC-COB-32): o banco não dá URL; o PDF é pedido a ele na hora.
     *
     * Permissão: a da tela (`financeiro.dashboard.view`), não a de configurações — quem vê a
     * cobrança pode reimprimir o boleto dela.
     *
     * Multi-tenant Tier 0 (ADR 0093): a cobrança é buscada pela empresa da sessão; de outra
     * empresa → 404, sem dizer que existe. Só leitura: não grava nada.
     */
    public function boleto(Request $request, int $id): SymfonyResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $cobranca = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->where('tipo', 'boleto')
            ->first();

        if ($businessId <= 0 || $cobranca === null) {
            abort(404);
        }

        $url = trim((string) $cobranca->boleto_pdf_url);
        if ($url !== '' && preg_match('#^https://#i', $url) === 1) {
            return redirect()->away($url);
        }

        if (trim((string) ($cobranca->payload_gateway['boleto_pdf_path'] ?? '')) !== '') {
            return app(CobrancaCnabArquivosController::class)->boleto($request, $id);
        }

        if (BoletoNoBanco::temPdf($cobranca)) {
            return app(CobrancaNoBancoController::class)->pdf($cobranca);
        }

        abort(404);
    }

    /**
     * US-RB-062 — "Enviar ao cliente" no drawer: manda a 2ª via por WhatsApp ou e-mail, na hora em
     * que o cliente pede.
     *
     * Usa o mesmo texto e o mesmo histórico do envio ao emitir ({@see EnvioDeCobrancaAoCliente}), com
     * `origem = manual` e quem mandou. Vale mesmo com "Enviar a cobrança ao emitir" desligado e sem
     * olhar a preferência do cliente: quem escolhe o canal aqui é o atendente.
     *
     * Só boleto e Pix para pagar, em aberto (`emitida`/`vencida`) e com cliente cadastrado; paga ou
     * cancelada → 422. Permissão da tela, como a 2ª via em PDF. Tier 0 (ADR 0093): cobrança e contato
     * buscados pela empresa da sessão; de outra empresa → 404.
     */
    public function enviar(Request $request, int $id): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));
        $canal = $request->validate(['canal' => 'required|string|in:whatsapp,email'])['canal'];

        $cobranca = Cobranca::query()->where('business_id', $businessId)->where('id', $id)->first();
        if ($businessId <= 0 || $cobranca === null) {
            abort(404);
        }
        if (! in_array($cobranca->tipo, EnvioDeCobrancaAoCliente::TIPOS_A_PAGAR, true)
            || ! in_array($cobranca->status, EnvioDeCobrancaAoCliente::STATUS_A_PAGAR, true)) {
            return response()->json(['message' => 'Esta cobrança não está em aberto para enviar ao cliente.'], 422);
        }

        $contato = Contact::query()->where('business_id', $businessId)->find((int) $cobranca->contact_id);
        if ($contato === null) {
            return response()->json(['message' => 'A cobrança não tem cliente cadastrado.'], 422);
        }

        $resultado = app(EnvioDeCobrancaAoCliente::class)->enviar(
            $cobranca, $contato, [$canal], EnvioDeCobrancaAoCliente::ORIGEM_MANUAL, (int) $request->user()->id,
        )[$canal];

        return response()->json([
            'enviado' => $resultado['status'] === 'enviado',
            'canal' => $canal,
            'motivo' => $resultado['motivo'],
        ]);
    }

    /**
     * Contas bancárias do business + gateway driver (se houver credential
     * vinculada). Shape pro frontend (`Account`).
     *
     * @return array<int, array<string, mixed>>
     */
    private function listarContasDestino(int $businessId): array
    {
        $contas = app(\Modules\Financeiro\Services\Recursos\ContasReservadas::class)->semReservadas(ContaBancaria::query()
            ->where('business_id', $businessId), $businessId, auth()->user())
            ->whereNull('deleted_at')
            ->with('account:id,name')
            ->orderBy('id')
            ->get();

        $credenciais = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->whereNotNull('conta_bancaria_id')
            ->where('ativo', true)
            ->get()
            ->keyBy('conta_bancaria_id');

        return $contas->map(function (ContaBancaria $c) use ($credenciais) {
            // A credencial guarda o id de `accounts`, não o de `fin_contas_bancarias`.
            $cred = $credenciais->get($c->account_id);

            return [
                'id' => $c->id,
                'name' => $c->account?->name ?? '(sem nome)',
                'agencia' => $c->agencia ?? null,
                'conta' => $c->conta ?? null,
                'banco' => $this->bancoShort($c->banco_codigo),
                'driver' => $cred?->gateway_key,
            ];
        })->all();
    }

    private function bancoShort(?string $codigo): ?string
    {
        return match ($codigo) {
            '001' => 'BB',
            '033' => 'Santander',
            '077' => 'Inter',
            '104' => 'Caixa',
            '237' => 'Bradesco',
            '274' => 'Asaas',
            '336' => 'C6',
            '341' => 'Itaú',
            '748' => 'Sicredi',
            '756' => 'Sicoob',
            default => $codigo,
        };
    }

    /**
     * Emite cobrança via PaymentGatewayContract::emitirX() — Onda 4d.5 wire-up.
     *
     * Disparado por:
     *  - SheetNovaCobranca step 4 (Revisar) → onClick "Emitir cobrança"
     *  - CobrancaDrawer (Sells) form → onClick "Emitir cobrança" (rota dedicada
     *    /sells/{id}/emitir-cobranca em SellController)
     *
     * Idempotência via idempotency_key — double-submit retorna 200 com Cobranca
     * existente (PaymentGatewayService::emitir() pipeline canônica).
     *
     * Validation:
     *  - tipo: required, in:boleto,pix_cob,pix_cobv,pix_recv,card
     *  - valor_centavos: required, int, min:100 (R$ [redacted Tier 0] mínimo)
     *  - vencimento: required, date, after_or_equal:today
     *  - account_id: required, exists em fin_contas_bancarias do biz
     *  - contact_id ou payer_name: pelo menos um (LGPD: pagador identificado)
     *
     * Multi-tenant Tier 0 IRREVOGÁVEL (ADR 0093):
     *  - $businessId vem de session('user.business_id')
     *  - Account validada exists em scope biz
     *  - Cobranca criada com business_id correto via PaymentGatewayService
     */
    public function store(Request $request, PaymentGatewayContract $gateway): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $validated = $request->validate([
            'tipo' => 'required|string|in:boleto,pix_cob,pix_cobv,pix_recv,card',
            'valor_centavos' => 'required|integer|min:100',
            'vencimento' => 'required|date|after_or_equal:today',
            'account_id' => 'required|integer|exists:fin_contas_bancarias,id',
            // Tier 0 (ADR 0093): o cliente tem de ser da empresa da sessão — o id vai gravado na cobrança.
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $businessId)],
            'payer_name' => 'nullable|string|max:255',
            'payer_cpf_cnpj' => 'nullable|string|max:20',
            'payer_email' => 'nullable|email|max:255',
            'descricao' => 'nullable|string|max:500',
            'origem_type' => 'nullable|string|in:sale,invoice,subscription_license',
            'origem_id' => 'nullable|integer',
            'idempotency_key' => 'nullable|string|max:36',
        ]);

        // LGPD: exige pagador identificado (contact_id OU payer_name)
        if (empty($validated['contact_id']) && empty($validated['payer_name'])) {
            return back()->withErrors(['payer_name' => 'Informe contact_id ou payer_name (LGPD Art. 7º).']);
        }

        // Multi-tenant Tier 0: confirma account pertence ao business
        $account = ContaBancaria::query()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->find($validated['account_id']);

        if (! $account) {
            return back()->withErrors(['account_id' => 'Conta destino não encontrada neste business.']);
        }

        $coreAccount = Account::query()->find($account->account_id);
        if (! $coreAccount) {
            return back()->withErrors(['account_id' => 'Conta bancária core inválida.']);
        }

        try {
            $input = $this->buildInput($validated, $businessId);
            $result = match ($validated['tipo']) {
                'boleto'   => $gateway->for($coreAccount)->emitirBoleto($input),
                'pix_cob'  => $gateway->for($coreAccount)->emitirPix($input, 'cob'),
                'pix_cobv' => $gateway->for($coreAccount)->emitirPix($input, 'cobv'),
                'pix_recv' => $gateway->for($coreAccount)->emitirPixAutomatico($input),
                'card'     => back()->withErrors(['tipo' => 'Cartão exige CardToken — endpoint dedicado pendente Onda 4d.6']),
            };

            if ($result instanceof RedirectResponse) {
                return $result;
            }

            return back()->with('success', "Cobrança #{$result->cobrancaId} emitida via {$account->banco_codigo}.");
        } catch (IdempotencyConflictException $e) {
            return back()->withErrors(['idempotency_key' => $e->getMessage()]);
        } catch (CredentialMisconfiguredException | DriverNotSupportedException $e) {
            return back()->withErrors(['gateway' => "Configuração de gateway inválida: {$e->getMessage()}"]);
        } catch (InvalidPayerException $e) {
            return back()->withErrors(['payer_name' => "Pagador inválido: {$e->getMessage()}"]);
        } catch (GatewayUnavailableException $e) {
            return back()->withErrors(['gateway' => "Gateway indisponível: {$e->getMessage()}. Tente novamente em alguns minutos."]);
        } catch (PaymentGatewayException | Throwable $e) {
            report($e);
            return back()->withErrors(['gateway' => 'Falha ao emitir cobrança. Detalhe registrado no log.']);
        }
    }

    /**
     * Onda 4d.6 — Cobrar cartão (PCI-DSS safe).
     *
     * Endpoint dedicado pra cartão pois exige CardToken (referência opaca
     * gerada pelo widget JS do provedor — Asaas/PesaPal/Stripe). O PAN
     * bruto NUNCA chega ao backend oimpresso (compliance PCI-DSS escopo
     * reduzido SAQ-A).
     *
     * Frontend integrará widget Asaas (script tag tokenização) numa
     * sub-onda 4d.6.1 — endpoint backend prono pra consumir token.
     */
    public function storeCartao(Request $request, PaymentGatewayContract $gateway): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $validated = $request->validate([
            'valor_centavos' => 'required|integer|min:100',
            'vencimento' => 'required|date|after_or_equal:today',
            'account_id' => 'required|integer|exists:fin_contas_bancarias,id',
            // Tier 0 (ADR 0093): o cliente tem de ser da empresa da sessão — o id vai gravado na cobrança.
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $businessId)],
            'payer_name' => 'nullable|string|max:255',
            'payer_cpf_cnpj' => 'nullable|string|max:20',
            'payer_email' => 'nullable|email|max:255',
            'descricao' => 'nullable|string|max:500',
            'origem_type' => 'nullable|string|in:sale,invoice,subscription_license',
            'origem_id' => 'nullable|integer',
            'idempotency_key' => 'nullable|string|max:36',
            // Card token (PCI-DSS — opaque reference do widget tokenização)
            'card_token' => 'required|string|max:255',
            'card_brand' => 'required|string|in:visa,mastercard,amex,elo,hipercard,diners',
            'card_last4' => 'required|string|size:4',
            'card_holder_name' => 'required|string|max:100',
            'card_exp_month' => 'required|string|size:2',
            'card_exp_year' => 'required|string|size:4',
            'parcelas' => 'nullable|integer|min:1|max:12',
        ]);

        if (empty($validated['contact_id']) && empty($validated['payer_name'])) {
            return back()->withErrors(['payer_name' => 'Informe contact_id ou payer_name (LGPD Art. 7º).']);
        }

        $account = ContaBancaria::query()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->find($validated['account_id']);

        if (! $account) {
            return back()->withErrors(['account_id' => 'Conta destino não encontrada neste business.']);
        }

        $coreAccount = Account::query()->find($account->account_id);
        if (! $coreAccount) {
            return back()->withErrors(['account_id' => 'Conta bancária core inválida.']);
        }

        // Só o Pagar.me recebe o número de parcelas; nos outros a venda sairia à vista sem ninguém notar.
        if ((int) ($validated['parcelas'] ?? 1) > 1 && $account->credencialGateway()?->gateway_key !== 'pagarme') {
            return back()->withErrors(['parcelas' => 'A conta escolhida só cobra no cartão à vista. Escolha uma conta do Pagar.me para parcelar.']);
        }

        $token = new CardToken(
            token: $validated['card_token'],
            brand: $validated['card_brand'],
            lastFour: $validated['card_last4'],
            holderName: $validated['card_holder_name'],
            expMonth: $validated['card_exp_month'],
            expYear: $validated['card_exp_year'],
        );

        try {
            $input = $this->buildInput($validated, $businessId);
            $result = $gateway->for($coreAccount)->cobrarCartao($input, $token);

            return back()->with('success', "Cobrança cartão #{$result->cobrancaId} autorizada ({$token->brand} •••• {$token->lastFour}).");
        } catch (IdempotencyConflictException $e) {
            return back()->withErrors(['idempotency_key' => $e->getMessage()]);
        } catch (CardDeclinedException $e) {
            return back()->withErrors(['card_token' => "Cartão recusado: {$e->getMessage()}"]);
        } catch (CredentialMisconfiguredException | DriverNotSupportedException $e) {
            return back()->withErrors(['gateway' => "Driver de cartão indisponível neste gateway. Use Asaas (BR nativo). Erro: {$e->getMessage()}"]);
        } catch (InvalidPayerException $e) {
            return back()->withErrors(['payer_name' => "Pagador inválido: {$e->getMessage()}"]);
        } catch (GatewayUnavailableException $e) {
            return back()->withErrors(['gateway' => "Gateway indisponível: {$e->getMessage()}"]);
        } catch (PaymentGatewayException | Throwable $e) {
            report($e);
            return back()->withErrors(['gateway' => 'Falha ao cobrar cartão. Detalhe no log.']);
        }
    }

    /**
     * Constrói EmitirCobrancaInput DTO imutável a partir do payload validado.
     *
     * @param  array<string, mixed>  $validated
     */
    private function buildInput(array $validated, int $businessId): \Modules\PaymentGateway\Dto\EmitirCobrancaInput
    {
        return new \Modules\PaymentGateway\Dto\EmitirCobrancaInput(
            businessId: $businessId,
            contactId: (int) ($validated['contact_id'] ?? 0),
            valorCentavos: (int) $validated['valor_centavos'],
            vencimento: new DateTimeImmutable($validated['vencimento']),
            descricao: $validated['descricao'] ?? 'Cobrança avulsa',
            idempotencyKey: $validated['idempotency_key'] ?? (string) Str::uuid(),
            origemType: $validated['origem_type'] ?? null,
            origemId: isset($validated['origem_id']) ? (int) $validated['origem_id'] : null,
            meta: [
                'payer_name'     => $validated['payer_name'] ?? null,
                'payer_cpf_cnpj' => $validated['payer_cpf_cnpj'] ?? null,
                'payer_email'    => $validated['payer_email'] ?? null,
                'installments'   => (int) ($validated['parcelas'] ?? 1),
            ] + \Modules\Financeiro\Services\Recursos\DivisaoDoRecebimento::meta($businessId),
        );
    }
}

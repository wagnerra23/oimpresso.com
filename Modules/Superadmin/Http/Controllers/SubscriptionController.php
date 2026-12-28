<?php

namespace Modules\Superadmin\Http\Controllers;

use App\Business;
use App\Services\FeatureFlagService;
use App\System;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Notifications\SubscriptionOfflinePaymentActivationConfirmation;
use Modules\Superadmin\Support\RotuloAssinatura;
use Notification;
use Paystack;
use Pesapal;
use Razorpay\Api\Api;
use Srmklive\PayPal\Services\ExpressCheckout;
use Stripe\Charge;
use Stripe\Customer;
use Stripe\Stripe;
use Yajra\DataTables\Facades\DataTables;

class SubscriptionController extends BaseController
{
    /**
     * Flag da tela React de pagar (`useV2<Modulo><Tela>`). Sem a chave no GrowthBook o
     * FeatureFlagService cai no fallbackDefaults, que não a lista: default OFF, a Blade segue.
     *
     * @see memory/requisitos/Superadmin/RUNBOOK-pagar.md
     */
    private const FLAG_PAGAR = 'useV2SuperadminPagar';

    protected $provider;

    public function __construct(ModuleUtil $moduleUtil = null)
    {
        if (! defined('CURL_SSLVERSION_TLSv1_2')) {
            define('CURL_SSLVERSION_TLSv1_2', 6);
        }

        if (! defined('CURLOPT_SSLVERSION')) {
            define('CURLOPT_SSLVERSION', 6);
        }

        // O container entrega o default `null` a parâmetro opcional de classe; resolve explícito
        // (sem isso o `index` deferido caía em 500: getModuleData() on null — prod 2026-10-05).
        $this->moduleUtil = $moduleUtil ?? app(ModuleUtil::class);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) request()->session()->get('user.business_id');

        // Thread Superadmin/07: a tela era `superadmin::subscription.index` (AdminLTE + DataTables).
        // O pagamento (`pay`) segue Blade: ele carrega os checkouts dos gateways.
        return Inertia::render('superadmin/MinhaAssinatura/Index', [
            'assinatura' => Inertia::defer(fn () => $this->montarMinhaAssinatura($business_id)),
        ]);
    }

    /**
     * Payload da tela do NEGÓCIO. Tudo filtrado pelo `business_id` da sessão (Tier 0): o negócio
     * só vê as próprias assinaturas. Os pacotes são o catálogo público, iguais para todos.
     */
    protected function montarMinhaAssinatura(int $business_id): array
    {
        $cartao = fn ($s) => [
            'id' => $s->id,
            'pacote' => $s->package_details['name'] ?? '',
            'inicio' => $s->start_date ? $this->dataComoBlade($s->start_date) : null,
            'fim' => $s->end_date ? $this->dataComoBlade($s->end_date) : null,
            'offline' => $s->paid_via === 'offline',
        ];

        // Os helpers da Entity declaram `@return Response`; o tipo real vai aqui.
        /** @var Subscription|null $ativa */
        $ativa = \Modules\Superadmin\Services\LicencaDaEmpresa::vigente($business_id);
        /** @var \Illuminate\Support\Collection<int, Subscription> $proximas */
        $proximas = Subscription::upcoming_subscriptions($business_id);
        /** @var \Illuminate\Support\Collection<int, Subscription> $aguardando */
        $aguardando = Subscription::waiting_approval($business_id);

        $permissoes = [];
        foreach ($this->moduleUtil->getModuleData('superadmin_package') as $lista) {
            foreach ($lista as $p) {
                $permissoes[$p['name']] = $p['label'];
            }
        }

        $podeVerPrivado = auth()->user()->can('superadmin');
        $pacotes = Package::active()->orderby('sort_order')->get()
            ->reject(fn ($p) => $p->is_private == 1 && ! $podeVerPrivado)
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nome' => $p->name,
                'descricao' => (string) $p->description,
                'gratis' => $p->price == 0,
                'preco' => $this->moedaComoBlade($p->price),
                'intervalo' => $p->interval,
                'intervalo_count' => (int) $p->interval_count,
                'trial_dias' => (int) $p->trial_days,
                'locais' => (int) $p->location_count,
                'usuarios' => (int) $p->user_count,
                'produtos' => (int) $p->product_count,
                'faturas' => (int) $p->invoice_count,
                'modulos' => collect((array) $p->custom_permissions)->keys()
                    ->filter(fn ($k) => isset($permissoes[$k]))->map(fn ($k) => $permissoes[$k])->values(),
                'link' => $p->enable_custom_link == 1 ? ['url' => $p->custom_link, 'texto' => $p->custom_link_text] : null,
            ]);

        $historico = Subscription::where('subscriptions.business_id', $business_id)
            ->leftJoin('packages as P', 'subscriptions.package_id', '=', 'P.id')
            ->leftJoin('users as U', 'subscriptions.created_id', '=', 'U.id')
            ->select('subscriptions.*', 'P.name as package_name',
                DB::raw("TRIM(CONCAT(COALESCE(U.surname, ''), ' ', COALESCE(U.first_name, ''), ' ', COALESCE(U.last_name, ''))) as criado_por"))
            ->orderByDesc('subscriptions.created_at')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'pacote' => (string) $s->getAttribute('package_name'),
                'inicio' => $s->start_date ? $this->dataComoBlade($s->start_date) : null,
                'trial_fim' => $s->trial_end_date ? $this->dataComoBlade($s->trial_end_date) : null,
                'fim' => $s->end_date ? $this->dataComoBlade($s->end_date) : null,
                'preco' => $this->moedaComoBlade($s->package_price),
                'pago_via' => (string) $s->paid_via,
                'transacao' => (string) $s->payment_transaction_id,
                'status' => RotuloAssinatura::de($s->status, $s->end_date),
                'criado_em' => $s->getRawOriginal('created_at') ? $this->dataComoBlade($s->getRawOriginal('created_at')) : null,
                'criado_por' => (string) $s->getAttribute('criado_por'),
            ]);

        // Os dois quadros do recibo (antigo modal `show_subscription_modal`): quem cobra e quem paga.
        $emissor = collect(System::getProperties(['invoice_business_name', 'email', 'invoice_business_landmark',
            'invoice_business_city', 'invoice_business_zip', 'invoice_business_state', 'invoice_business_country']))
            ->pluck('value', 'key');
        $negocio = Business::find($business_id);

        return [
            'emissor' => $emissor,
            'negocio' => [
                'nome' => (string) $negocio?->name,
                'impostos' => collect([[$negocio?->tax_label_1, $negocio?->tax_number_1], [$negocio?->tax_label_2, $negocio?->tax_number_2]])
                    ->filter(fn ($t) => ! empty($t[0]) && ! empty($t[1]))->map(fn ($t) => ['rotulo' => $t[0], 'numero' => $t[1]])->values(),
            ],
            'ativa' => $ativa ? $cartao($ativa) + ['pacote_id' => (int) $ativa->getAttribute('package_id'), 'dias_restantes' => \Carbon::today()->diffInDays($ativa->end_date), 'cancelada' => $ativa->status === 'cancelled'] : null,
            'guarda' => ($g = app(\App\Services\Acesso\GuardaDosDados::class)->situacao((int) $business_id)) === null ? null
                : ['ate' => $this->dataComoBlade($g['ate']), 'fim' => $this->dataComoBlade($g['fim']), 'venceu' => $g['ate'] < today()->toDateString(), 'copia' => \App\Services\Acesso\CopiaDosDados::ligada((int) $business_id)],
            'limites' => app(\App\Contracts\Acesso\PlanoDaEmpresa::class)->limites((int) $business_id),
            'troca_de_plano' => app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('troca_de_plano', $business_id),
            'proximas' => $proximas->map($cartao)->values(),
            'aguardando' => $aguardando->map($cartao)->values(),
            'historico' => $historico,
            'pacotes' => $pacotes,
        ];
    }

    /** Data como a diretiva `@format_date` da Blade: sem o deslocamento de fuso do `Util`. */
    protected function dataComoBlade($data): string
    {
        return \Carbon::createFromTimestamp(strtotime((string) $data))
            ->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y')));
    }

    /**
     * Valor no MESMO texto que a Blade mostrava. A Blade imprimia o número cru e o
     * `__currency_trans_from_en` (accounting.js) o reescrevia no browser com a moeda do SISTEMA
     * (`p_symbol`, a página tem o partial `currency`), a precisão e a posição do símbolo do
     * NEGÓCIO. O arredondamento é o do accounting.js — `Math.round(v * 10^p) / 10^p` em ponto
     * flutuante — e não o `round()` do PHP, que diverge em casos como 1.005.
     */
    public function moedaComoBlade($valor): string
    {
        $moeda = System::getCurrency();
        $precisao = (int) request()->session()->get('business.currency_precision', 2);
        $fator = 10 ** $precisao;
        // Math.round exato: empate sobe. `x - floor(x)` não tem erro de arredondamento; `x + 0.5` teria.
        $x = (float) $valor * $fator;
        $inteiro = floor($x) + (($x - floor($x)) >= 0.5 ? 1 : 0);
        $numero = number_format($inteiro / $fator, $precisao,
            (string) $moeda->decimal_separator, (string) $moeda->thousand_separator);

        return request()->session()->get('business.currency_symbol_placement') === 'after'
            ? $numero.' '.$moeda->symbol
            : $moeda->symbol.' '.$numero;
    }

    /**
     * Payload da tela de pagar. Decisão [W] 2026-10-27: só Pix automático e offline — e só os que
     * `_payment_gateways()` já considera configurados. Preço é texto pronto (`moedaComoBlade`); o valor
     * cobrado continua sendo calculado no `confirm()`.
     */
    protected function montarPagamento(Package $package, array $gateways, $offline_payment_details): array
    {
        $formas = collect(['paymentgateway_pix_automatico' => 'pix_automatico', 'offline' => 'offline'])
            ->filter(fn ($tipo, $chave) => isset($gateways[$chave]))
            ->map(fn ($tipo, $chave) => ['gateway' => $chave, 'tipo' => $tipo])
            ->values();

        return [
            'pacote' => [
                'id' => $package->id,
                'nome' => $package->name,
                'preco' => $this->moedaComoBlade($package->price),
                'intervalo' => $package->interval,
                'intervalo_count' => (int) $package->interval_count,
                'trial_dias' => (int) $package->trial_days,
                'locais' => (int) $package->location_count,
                'usuarios' => (int) $package->user_count,
                'produtos' => (int) $package->product_count,
                'faturas' => (int) $package->invoice_count,
            ],
            'formas' => $formas,
            'offline_detalhes' => (string) $offline_payment_details,
            'confirmar_url' => action([self::class, 'confirm'], [$package->id]),
            'voltar_url' => action([self::class, 'index']),
        ];
    }

    /**
     * Show pay form for a new package.
     *
     * @return \Symfony\Component\HttpFoundation\Response|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function pay($package_id, $form_register = null)
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            DB::beginTransaction();

            $business_id = request()->session()->get('user.business_id');

            $package = Package::active()->find($package_id);

            //Check if superadmin only package
            if ($package->is_private == 1 && ! auth()->user()->can('superadmin')) {
                $output = ['success' => 0, 'msg' => __('superadmin::lang.not_allowed_for_package')];

                return redirect()
                        ->back()
                        ->with('status', $output);
            }

            //Check if one time only package
            if (empty($form_register) && $package->is_one_time) {
                $count_subcriptions = Subscription::where('business_id', $business_id)
                                                ->where('package_id', $package_id)
                                                ->count();

                if ($count_subcriptions > 0) {
                    $output = ['success' => 0, 'msg' => __('superadmin::lang.maximum_subscription_limit_exceed')];

                    return redirect()
                        ->back()
                        ->with('status', $output);
                }
            }

            //Check for free package & subscribe it.
            if ($package->price == 0) {
                $gateway = null;
                $payment_transaction_id = 'FREE';
                $user_id = request()->session()->get('user.id');

                $this->_add_subscription($business_id, $package, $gateway, $payment_transaction_id, $user_id);

                DB::commit();

                if (empty($form_register)) {
                    $output = ['success' => 1, 'msg' => __('lang_v1.success')];

                    return redirect()
                        ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                        ->with('status', $output);
                } else {
                    $output = ['success' => 1, 'msg' => __('superadmin::lang.registered_and_subscribed')];

                    return redirect()
                        ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                        ->with('status', $output);
                }
            }

            // `_payment_gateways()` declara `@return Response`; o tipo real vai aqui.
            /** @var array<string, string> $gateways */
            $gateways = $this->_payment_gateways();

            $system_currency = System::getCurrency();

            DB::commit();

            if (empty($form_register)) {
                $layout = 'layouts.app';
            } else {
                $layout = 'layouts.auth';
            }

            $user = request()->session()->get('user');

            $offline_payment_details = System::getProperty('offline_payment_details');

            // Tela React (protótipo superadmin-pagar-page.jsx). Só o render muda: os botões postam no
            // mesmo `confirm()`. `/register-pay` (layout de cadastro) segue Blade; `?classico=1` também.
            if (empty($form_register) && ! request()->boolean('classico')
                && app(FeatureFlagService::class)->isOn(self::FLAG_PAGAR, ['business_id' => (int) $business_id])) {
                return Inertia::render('superadmin/Pagar/Index', [
                    'pagamento' => $this->montarPagamento($package, $gateways, $offline_payment_details),
                ]);
            }

            return view('superadmin::subscription.pay')
                ->with(compact('package', 'gateways', 'system_currency', 'layout', 'user', 'offline_payment_details'));
        } catch (\Exception $e) {
            DB::rollBack();

            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->_log_emergency_redacted($e, 'SubscriptionController');

            // A tela recebe mensagem genérica; o detalhe fica só no log redigido acima.
            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', $output);
        }
    }

    /**
     * Show pay form for a new package.
     *
     * @return \Symfony\Component\HttpFoundation\Response|\Illuminate\Contracts\View\View|\Inertia\Response
     */
    public function registerPay($package_id)
    {
        return $this->pay($package_id, 1);
    }

    /**
     * Save the payment details and add subscription details
     *
     * @return Response
     */
    public function confirm($package_id, Request $request)
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }

        try {

            //Disable in demo
            if (config('app.env') == 'demo') {
                $output = ['success' => 0,
                    'msg' => 'Feature disabled in demo!!',
                ];

                return back()->with('status', $output);
            }

            //Confirm for pesapal payment gateway
            if (isset($this->_payment_gateways()['pesapal']) && (strpos($request->merchant_reference, 'PESAPAL') !== false)) {
                return $this->confirm_pesapal($package_id, $request);
            }

            // ADR 0170 Onda 5 — PaymentGateway PIX Automático é assíncrono
            // (mandato BCB + webhook posterior). Cria Subscription waiting +
            // emite cobrança, mostra mensagem "aguardando autorização mandato".
            if (request()->gateway === 'paymentgateway_pix_automatico') {
                return $this->confirm_paymentgateway($package_id, $request);
            }

            $business_id = request()->session()->get('user.business_id');
            $business_name = request()->session()->get('business.name');
            $user_id = request()->session()->get('user.id');
            $gateway = (string) $request->input('gateway', '');

            // A assinatura só nasce se o gateway for um dos configurados E tiver o método que cobra.
            // Antes, `gateway` desconhecido pulava o pagamento e `_add_subscription` aprovava o pacote
            // pago (só `offline`/`pesapal` ficam `waiting`). Paystack/Flutterwave não passam por aqui:
            // têm callbacks próprios, então também ficam de fora.
            $recusa = $this->motivoRecusaConfirm($business_id, $package_id, $gateway, $request);
            if ($recusa !== null) {
                $output = ['success' => 0, 'msg' => $recusa];
            } else {
                $package = Package::active()->find($package_id);

                DB::beginTransaction();

                //Call the payment method
                $pay_function = 'pay_'.$gateway;
                $payment_transaction_id = $this->$pay_function($business_id, $business_name, $package, $request);

                // `pay_paypal` (ACK recusado) devolve um redirect em vez do id da transação. Antes o
                // redirect seguia como "id" e a assinatura nascia aprovada mesmo assim.
                if ($payment_transaction_id instanceof \Symfony\Component\HttpFoundation\Response) {
                    DB::rollBack();
                    $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
                } else {
                    //Add subscription details after payment is succesful
                    $this->_add_subscription($business_id, $package, $gateway, $payment_transaction_id, $user_id);
                    DB::commit();

                    $msg = __('lang_v1.success');
                    if ($gateway == 'offline') {
                        $msg = __('superadmin::lang.notification_sent_for_approval');
                    }
                    $output = ['success' => 1, 'msg' => $msg];
                }
            }
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            // LGPD D7.a — a mensagem da exceção pode ter PII ou SQL: vai redigida ao log, nunca à tela.
            $this->_log_emergency_redacted($e, 'SubscriptionController.confirm');
            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()
            ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * Retorno GET dos gateways que redirecionam o navegador de volta (PayPal, Pesapal).
     * Só esses dois passam por aqui: os dois conferem o pagamento no provedor (token PayPal,
     * referência Pesapal guardada na sessão). Qualquer outro gateway exige o POST com CSRF.
     */
    public function confirmRetorno($package_id, Request $request)
    {
        $ehPesapal = strpos((string) $request->merchant_reference, 'PESAPAL') !== false;
        if (! $ehPesapal && $request->input('gateway') !== 'paypal') {
            abort(405);
        }

        return $this->confirm($package_id, $request);
    }

    /**
     * Por que o `confirm` não pode criar a assinatura, ou null se pode.
     */
    protected function motivoRecusaConfirm($business_id, $package_id, string $gateway, Request $request): ?string
    {
        // `_payment_gateways()` declara `@return Response`; o tipo real vai aqui (igual ao `pay()`).
        /** @var array<string, string> $gateways */
        $gateways = $this->_payment_gateways();

        if ($gateway === '' || ! array_key_exists($gateway, $gateways)
            || ! method_exists($this, 'pay_'.$gateway)) {
            return __('superadmin::lang.forma_pagamento_indisponivel');
        }

        // GET só chega pelo retorno (`confirmRetorno`), e lá só o PayPal confere no provedor.
        if ($request->isMethod('get') && $gateway !== 'paypal') {
            return __('superadmin::lang.forma_pagamento_indisponivel');
        }

        $package = Package::active()->find($package_id);
        if ($package === null) {
            return __('superadmin::lang.package_not_found');
        }

        // As mesmas duas travas do `pay()`: pacote só de superadmin e pacote de uso único.
        if ($package->is_private == 1 && ! auth()->user()->can('superadmin')) {
            return __('superadmin::lang.not_allowed_for_package');
        }
        if ($package->is_one_time && Subscription::where('business_id', $business_id)
            ->where('package_id', $package->id)->exists()) {
            return __('superadmin::lang.maximum_subscription_limit_exceed');
        }

        return null;
    }

    /**
     * Confirma cobrança via PaymentGateway PIX Automático BCB.
     *
     * ADR 0170 Onda 5 SIMPLIFICADA — assíncrono (mandato + webhook):
     *   1. Cria Subscription status='waiting' (igual Pesapal)
     *   2. Resolve credencial BCB + Account de Wagner
     *   3. Emite PIX Automático via PaymentGatewayContract->emitirPixAutomatico
     *   4. Salva payment_transaction_id (cobranca.id)
     *   5. Redireciona com "Cobrança enviada — autorize mandato no app banco"
     *
     * Webhook BCB posterior dispara CobrancaPaga → OnCobrancaPagaUpdateSubscription
     * muda status pra 'approved' e desbloqueia business se inadimplente.
     */
    protected function confirm_paymentgateway($package_id, $request)
    {
        $business_id = request()->session()->get('user.business_id');
        $business_name = request()->session()->get('business.name');
        $user_id = request()->session()->get('user.id');
        $package = Package::active()->find($package_id);

        if (!$package) {
            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', ['success' => 0, 'msg' => __('superadmin::lang.package_not_found') ?? 'Pacote nao encontrado']);
        }

        try {
            DB::beginTransaction();

            // 1. Cria Subscription waiting (pattern Pesapal — dates null)
            $subscription = $this->_add_subscription(
                $business_id,
                $package,
                'paymentgateway_pix_automatico',
                null,
                $user_id,
            );

            // _add_subscription pode ter aprovado direto (price=0 / lookup). Pra
            // garantir waiting, força refresh.
            if ($subscription->status !== 'waiting') {
                $subscription->status = 'waiting';
                $subscription->start_date = null;
                $subscription->end_date = null;
                $subscription->trial_end_date = null;
                $subscription->save();
            }

            // 2. Resolve Account Wagner via credencial BCB ativa
            // Canon Onda 5 (Wagner 2026-05-19): direção payment_gateway_credentials.conta_bancaria_id
            // (capturada pelo wizard step 3). Não depende mais de FK reverso em fin_contas_bancarias.
            // SUPERADMIN: cobrança SaaS é sempre de Wagner (biz=1); resolve credencial BCB cross-tenant a partir do contexto do tenant pagador
            $credBcb = \Modules\PaymentGateway\Models\PaymentGatewayCredential::query()
                ->withoutGlobalScopes()
                ->where('business_id', (int) config('app.saas_owner_business_id'))
                ->where('gateway_key', 'bcb_pix')
                ->where('ativo', true)
                ->whereNotNull('conta_bancaria_id')
                ->orderByDesc('id')
                ->first();

            if (!$credBcb) {
                throw new \RuntimeException('Credencial BCB Pix Automatico nao configurada em biz=1 (cadastre em /settings/payment-gateways e vincule Conta destino no step 3)');
            }

            $account = \App\Account::find($credBcb->conta_bancaria_id);
            if (!$account) {
                throw new \RuntimeException('Account UltimatePOS nao encontrada pra credencial #' . $credBcb->id);
            }

            // 3. Emite PIX Automático (mandato recorrente BCB)
            $contact = $this->resolveTenantPayerContact($business_id);
            $input = new \Modules\PaymentGateway\Dto\EmitirCobrancaInput(
                businessId: (int) config('app.saas_owner_business_id'), // empresa operadora é dona da cobrança (ADR 0170 §G)
                contactId: $contact?->id ?? 0,
                valorCentavos: (int) round(((float) $package->price) * 100),
                vencimento: new \DateTimeImmutable('+7 days'),
                descricao: 'Mensalidade SaaS — ' . $package->name . ' — ' . ($business_name ?: 'Tenant'),
                idempotencyKey: 'onda5-sub-' . $subscription->id,
                origemType: 'subscription_license',
                origemId: $subscription->id,
                meta: ['target_business_id' => $business_id, 'subscription_id' => $subscription->id],
            );

            $result = app(\Modules\PaymentGateway\Contracts\PaymentGatewayContract::class)
                ->for($account)
                ->emitirPixAutomatico($input);

            // 4. Salva referência da cobrança na Subscription
            $subscription->payment_transaction_id = (string) ($result->cobrancaId ?? '');
            $subscription->save();

            DB::commit();

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', [
                    'success' => 1,
                    'msg' => 'Cobrança PIX Automático enviada. Autorize o mandato BCB no app do banco em até 7 dias — a renovação acontece automaticamente todo mês.',
                ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->_log_emergency_redacted($e, 'SubscriptionController.confirm_paymentgateway');

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', ['success' => 0, 'msg' => 'Falha ao emitir cobrança PIX Automático. Tente de novo ou fale com o suporte.']);
        }
    }

    /**
     * Resolve Contact em biz=1 que representa o tenant pagador (best-effort).
     * Onda 5 SIMPLIFICADA NÃO faz backfill massivo — se contact não existe,
     * retorna null e cobrança emite com payer_* derivado de business.name/owner.
     */
    protected function resolveTenantPayerContact(int $tenantBusinessId): ?\App\Contact
    {
        // SUPERADMIN: Superadmin resolve o Business do tenant pagador cross-tenant pra montar a cobrança SaaS
        $business = \App\Business::withoutGlobalScopes()->find($tenantBusinessId);
        if (!$business) {
            return null;
        }

        $tax = $business->tax_number_1 ?? null;
        if (!$tax) {
            return null;
        }

        // SUPERADMIN: localiza o Contact do tenant dentro da carteira de Wagner (biz=1) cross-tenant pra vincular o pagador
        return \App\Contact::withoutGlobalScopes()
            ->where('business_id', (int) config('app.saas_owner_business_id'))
            ->where('tax_number', $tax)
            ->first();
    }

    /**
     * Confirm for pesapal gateway
     * when payment gateway is PesaPal payment gateway request package_id
     * is transaction_id & merchant_reference in session contains
     * the package_id.
     *
     * @return Response
     */
    protected function confirm_pesapal($transaction_id, $request)
    {
        $merchant_reference = $request->merchant_reference;
        $pesapal_session = $request->session()->pull('pesapal');

        if ($pesapal_session['ref'] == $merchant_reference) {
            $package_id = $pesapal_session['package_id'];

            $business_id = request()->session()->get('user.business_id');
            $business_name = request()->session()->get('business.name');
            $user_id = request()->session()->get('user.id');
            $package = Package::active()->find($package_id);

            $this->_add_subscription($business_id, $package, 'pesapal', $transaction_id, $user_id);
            $output = ['success' => 1, 'msg' => __('superadmin::lang.waiting_for_confirmation')];

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', $output);
        }
    }

    /**
     * Stripe payment method
     *
     * @return Response
     */
    protected function pay_stripe($business_id, $business_name, $package, $request)
    {
        Stripe::setApiKey(env('STRIPE_SECRET_KEY'));

        $metadata = ['business_id' => $business_id, 'business_name' => $business_name, 'stripe_email' => $request->stripeEmail, 'package_name' => $package->name];

        $customer = Customer::create([
            'name' => 'Stripe User',
            'email' => $request->stripeEmail,
            'source' => $request->stripeToken,
            'metadata' => $metadata,
            'description' => 'Stripe payment',
        ]);

        // "address" => ["city" => $city, "country" => $country, "line1" => $address, "line2" => "", "postal_code" => $zipCode, "state" => $state]

        $system_currency = System::getCurrency();

        $charge = Charge::create([
            'amount' => $package->price * 100,
            'currency' => strtolower($system_currency->code),
            //"source" => $request->stripeToken,
            'customer' => $customer,
            'metadata' => $metadata,
        ]);

        return $charge->id;
    }

    /**
     * Offline payment method
     *
     * @return Response
     */
    protected function pay_offline($business_id, $business_name, $package, $request)
    {

        //Disable in demo
        if (config('app.env') == 'demo') {
            $output = ['success' => 0,
                'msg' => 'Feature disabled in demo!!',
            ];

            return back()->with('status', $output);
        }

        //Send notification
        $email = System::getProperty('email');
        $business = Business::find($business_id);

        if (! $this->moduleUtil->IsMailConfigured()) {
            return null;
        }
        $system_currency = System::getCurrency();
        $package->price = $system_currency->symbol.number_format($package->price, 2, $system_currency->decimal_separator, $system_currency->thousand_separator);

        Notification::route('mail', $email)
            ->notify(new SubscriptionOfflinePaymentActivationConfirmation($business, $package));

        return null;
    }

    /**
     * Paypal payment method
     *
     * @return Response
     */
    protected function pay_paypal($business_id, $business_name, $package, $request)
    {
        //Set config to use the currency
        $system_currency = System::getCurrency();
        $provider = new ExpressCheckout();
        config(['paypal.currency' => $system_currency->code]);

        $provider = new ExpressCheckout();
        $response = $provider->getExpressCheckoutDetails($request->token);

        $token = $request->get('token');
        $PayerID = $request->get('PayerID');
        $invoice_id = $response['INVNUM'];

        // if response ACK value is not SUCCESS or SUCCESSWITHWARNING we return back with error
        if (! in_array(strtoupper($response['ACK']), ['SUCCESS', 'SUCCESSWITHWARNING'])) {
            return back()
                ->with('status', ['success' => 0, 'msg' => 'Something went wrong with paypal transaction']);
        }

        $data = [];
        $data['items'] = [
            [
                'name' => $package->name,
                'price' => (float) $package->price,
                'qty' => 1,
            ],
        ];
        $data['invoice_id'] = $invoice_id;
        $data['invoice_description'] = "Order #{$data['invoice_id']} Invoice";
        $data['return_url'] = action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirmRetorno'], [$package->id]).'?gateway=paypal';
        $data['cancel_url'] = action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$package->id]);
        $data['total'] = (float) $package->price;

        // if payment is not recurring just perform transaction on PayPal and get the payment status
        $payment_status = $provider->doExpressCheckoutPayment($data, $token, $PayerID);
        $status = isset($payment_status['PAYMENTINFO_0_PAYMENTSTATUS']) ? $payment_status['PAYMENTINFO_0_PAYMENTSTATUS'] : null;

        if (! empty($status) && $status != 'Invalid') {
            return $invoice_id;
        } else {
            $error = 'Something went wrong with paypal transaction';
            throw new \Exception($error);
        }
    }

    /**
     * Paypal payment method - redirect to paypal url for payments
     *
     * @return Response
     */
    public function paypalExpressCheckout(Request $request, $package_id)
    {

        //Disable in demo
        if (config('app.env') == 'demo') {
            $output = ['success' => 0,
                'msg' => 'Feature disabled in demo!!',
            ];

            return back()->with('status', $output);
        }

        // Get the cart data or package details.
        $package = Package::active()->find($package_id);

        $data = [];
        $data['items'] = [
            [
                'name' => $package->name,
                'price' => (float) $package->price,
                'qty' => 1,
            ],
        ];
        $data['invoice_id'] = Str::random(5);
        $data['invoice_description'] = "Order #{$data['invoice_id']} Invoice";
        $data['return_url'] = action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirmRetorno'], [$package_id]).'?gateway=paypal';
        $data['cancel_url'] = action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$package_id]);
        $data['total'] = (float) $package->price;

        // send a request to paypal
        // paypal should respond with an array of data
        // the array should contain a link to paypal's payment system
        $system_currency = System::getCurrency();
        $provider = new ExpressCheckout();
        $response = $provider->setCurrency(strtoupper($system_currency->code))->setExpressCheckout($data);

        // if there is no link redirect back with error message
        if (! $response['paypal_link']) {
            return back()
                ->with('status', ['success' => 0, 'msg' => 'Something went wrong with paypal transaction']);
            //For the actual error message dump out $response and see what's in there
        }

        // redirect to paypal
        // after payment is done paypal
        // will redirect us back to $this->expressCheckoutSuccess
        return redirect($response['paypal_link']);
    }

    /**
     * Razor pay payment method
     *
     * @return Response
     */
    protected function pay_razorpay($business_id, $business_name, $package, $request)
    {
        $razorpay_payment_id = $request->razorpay_payment_id;
        $razorpay_api = new Api(env('RAZORPAY_KEY_ID'), env('RAZORPAY_KEY_SECRET'));

        $payment = $razorpay_api->payment->fetch($razorpay_payment_id)->capture(['amount' => $package->price * 100]); // Captures a payment

        if (empty($payment->error_code)) {
            return $payment->id;
        } else {
            $error_description = $payment->error_description;
            throw new \Exception($error_description);
        }
    }

    /**
     * Redirect the User to Paystack Payment Page
     *
     * @return Url
     */
    public function getRedirectToPaystack()
    {
        return Paystack::getAuthorizationUrl()->redirectNow();
    }

    /**
     * Obtain Paystack payment information
     *
     * @return void
     */
    public function postPaymentPaystackCallback()
    {
        $payment = Paystack::getPaymentData();
        $business_id = $payment['data']['metadata']['business_id'];
        $package_id = $payment['data']['metadata']['package_id'];
        $gateway = $payment['data']['metadata']['gateway'];
        $payment_transaction_id = $payment['data']['reference'];
        $user_id = $payment['data']['metadata']['user_id'];

        if ($payment['status']) {
            //Add subscription
            $this->_add_subscription($business_id, $package_id, $gateway, $payment_transaction_id, $user_id);

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
        } else {
            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$package_id])
                ->with('status', ['success' => 0, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /**
     * Obtain Flutterwave payment information
     *
     * @return response
     */
    public function postFlutterwavePaymentCallback(Request $request)
    {
        $url = 'https://api.flutterwave.com/v3/transactions/'.$request->get('transaction_id').'/verify';
        $header = [
            'Content-Type: application/json',
            'Authorization: Bearer '.env('FLUTTERWAVE_SECRET_KEY'),
        ];

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_HTTPHEADER => $header,
        ]);
        $response = curl_exec($curl);
        curl_close($curl);

        $payment = json_decode($response, true);

        if ($payment['status'] == 'success') {
            //Add subscription
            $business_id = $payment['data']['meta']['business_id'];
            $package_id = $payment['data']['meta']['package_id'];
            $gateway = $payment['data']['meta']['gateway'];
            $payment_transaction_id = $payment['data']['tx_ref'];
            $user_id = $payment['data']['meta']['user_id'];

            $this->_add_subscription($business_id, $package_id, $gateway, $payment_transaction_id, $user_id);

            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index'])
                ->with('status', ['success' => 1, 'msg' => __('lang_v1.success')]);
        } else {
            return redirect()
                ->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$package_id])
                ->with('status', ['success' => 0, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /**
     * Show the specified resource.
     *
     * @return Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $subscription = Subscription::where('business_id', $business_id)
                                    ->with(['package', 'created_user', 'business'])
                                    ->find($id);

        $system_settings = System::getProperties([
            'invoice_business_name',
            'email',
            'invoice_business_landmark',
            'invoice_business_city',
            'invoice_business_zip',
            'invoice_business_state',
            'invoice_business_country',
        ]);
        $system = [];
        foreach ($system_settings as $setting) {
            $system[$setting['key']] = $setting['value'];
        }

        return view('superadmin::subscription.show_subscription_modal')
            ->with(compact('subscription', 'system'));
    }

    /**
     * Retrieves list of all subscriptions for the current business
     *
     * @return \Illuminate\Http\Response
     */
    public function allSubscriptions()
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $subscriptions = Subscription::where('subscriptions.business_id', $business_id)
                        ->leftjoin(
                            'packages as P',
                            'subscriptions.package_id',
                            '=',
                            'P.id'
                        )
                        ->leftjoin(
                            'users as U',
                            'subscriptions.created_id',
                            '=',
                            'U.id'
                        )
                        ->addSelect(
                            'P.name as package_name',
                            DB::raw("CONCAT(COALESCE(U.surname, ''), ' ', COALESCE(U.first_name, ''), ' ', COALESCE(U.last_name, '')) as created_by"),
                            'subscriptions.*'
                        );

        return Datatables::of($subscriptions)
             ->editColumn(
                 'start_date',
                 '@if(!empty($start_date)){{@format_date($start_date)}}@endif'
             )
             ->editColumn(
                 'end_date',
                 '@if(!empty($end_date)){{@format_date($end_date)}}@endif'
             )
             ->editColumn(
                 'trial_end_date',
                 '@if(!empty($trial_end_date)){{@format_date($trial_end_date)}}@endif'
             )
             ->editColumn(
                 'package_price',
                 '<span class="display_currency" data-currency_symbol="true">{{$package_price}}</span>'
             )
             ->editColumn(
                 'created_at',
                 '@if(!empty($created_at)){{@format_date($created_at)}}@endif'
             )
             ->filterColumn('created_by', function ($query, $keyword) {
                 $query->whereRaw("CONCAT(COALESCE(U.surname, ''), ' ', COALESCE(U.first_name, ''), ' ', COALESCE(U.last_name, '')) like ?", ["%{$keyword}%"]);
             })
             ->addColumn('action', function ($row) {
                 return '<button type="button" class="btn btn-primary btn-xs btn-modal" data-container=".view_modal" data-href="'.action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'show'], $row->id).'" ><i class="fa fa-eye" aria-hidden="true"></i> '.__('messages.view').'</button>';
             })
             ->rawColumns(['package_price', 'action'])
             ->make(true);
    }
}

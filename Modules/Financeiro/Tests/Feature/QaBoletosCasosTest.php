<?php
// @covers-us US-FIN-088

declare(strict_types=1);

use App\Contracts\Cobranca\CobrancaDoApp;
use App\Contracts\Cobranca\FalhaCobranca;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as PedidoHttp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

/**
 * Casos de boleto e cobrança da revisão de qualidade de 24/12/2026, na lane obrigatória. Provam o que o dono
 * da empresa vê, ponta a ponta. O detalhe de cada regra tem teste próprio nas lanes PaymentGateway e
 * RecurringBilling. O caso "venda já cobrada não ganha boleto pelo título" é o UC-FBT-19
 * ({@see CobrancaComValorAntigoContratoTest}).
 *
 * Empresa fictícia 98, sem rede. Regra atrás de chave é provada dos dois lados.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

const QAB_CODIGO = '11111111-2222-4333-8444-555555555555';
const QAB_NOSSO_NUMERO = '90000000077';
const QAB_LINHA = '07790001161234567890';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('fin_titulos', 'origem_chave')
        || ! Schema::hasTable('fin_pagamentos_sem_destino') || ! Schema::hasTable('rb_subscriptions')) {
        $this->markTestSkipped('Schema MySQL do Financeiro, RecurringBilling e PaymentGateway.');
    }
    $this->travelTo('2031-06-15 09:00:00');
    Sleep::fake();
    Http::preventStrayRequests();

    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    // As chaves como o código as traz: título ligado; o que cobra ou consulta o banco sozinho, desligado.
    config([
        'app.saas_owner_business_id' => 1,
        'paymentgateway.lancar_pagamento_na_venda' => true,
        'recurringbilling.titulo_no_financeiro' => true,
        'recurringbilling.boleto_da_fatura' => false,
        'recurringbilling.marcar_fatura_paga_por_cobranca' => false,
        'fiscal.boleto_fatura_recorrente_business_ids' => [],
        'fiscal.inter_conferir_todas' => false,
        'fiscal.fatura_usa_valor_da_assinatura' => false,
        'financeiro.link_pagamento.enabled' => false,
    ]);
    $this->partialMock(ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturn(true);

    $this->pessoa = $this->usuarioComPermissoes([
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar',
        'recurringbilling.access', 'recurringbilling.subscriptions.manage', 'recurringbilling.invoices.charge',
    ], $empresa);
    $this->como = fn () => $this->actingAs($this->pessoa)->withSession([
        'user.business_id' => $this->biz, 'user.id' => $this->pessoa->id, 'business.id' => $this->biz, 'business.name' => 'Teste 98',
    ]);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);

    $this->contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente QA '.uniqid(), 'mobile' => '',
        'contact_id' => 'QAB-'.uniqid(), 'tax_number' => '1'.random_int(1000000000, 9999999999), // pii-allowlist: fictício, aleatório
        'address_line_1' => 'Rua Ficticia 1', 'zip_code' => '88700000', 'city' => 'Tubarao', 'state' => 'SC',
        'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Só a conta deste teste concorre na 98: Inter, com credencial ativa.
    DB::table('payment_gateway_credentials')->where('business_id', $this->biz)->update(['ativo' => false]);
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)
        ->update(['ativo_para_boleto' => false, 'payment_gateway_credential_id' => null]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta QA '.uniqid(), 'account_number' => 'QAB',
        'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->cred = PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(
        ['business_id' => $this->biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox'],
        ['ativo' => true, 'nome_display' => 'QA inter',
            'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake', 'webhook_secret' => 'segredo-qa']],
    );
    DB::table('payment_gateway_credentials')->where('id', $this->cred->id)->update(['conta_bancaria_id' => $account]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist: fixture
        'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true,
        'payment_gateway_credential_id' => $this->cred->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->titulo = fn (string $valor, string $origem = 'manual', ?int $origemId = null): int => (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $this->biz, 'numero' => 'QAB'.substr(uniqid(), -9), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $this->contato, 'cliente_descricao' => 'Cliente QA', 'valor_total' => $valor, 'valor_aberto' => $valor,
        'moeda' => 'BRL', 'emissao' => '2031-06-15', 'vencimento' => '2031-06-25', 'competencia_mes' => '2031-06',
        'origem' => $origem, 'origem_id' => $origemId, 'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->venda = fn (string $total): int => (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->contato,
        'invoice_no' => 'QAB-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
        'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->cobranca = fn (string $origem, int $origemId, int $centavos, string $venc = '2031-06-25'): Cobranca => Cobranca::withoutGlobalScopes()->findOrFail(
        DB::table('cobrancas')->insertGetId([
            'business_id' => $this->biz, 'payment_gateway_credential_id' => $this->cred->id, 'gateway_external_id' => 'ext-'.uniqid(),
            'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => $centavos, 'vencimento' => $venc, 'contact_id' => $this->contato,
            'descricao' => 'QA', 'origem_type' => $origem, 'origem_id' => $origemId, 'linha_digitavel' => QAB_LINHA,
            'idempotency_key' => uniqid('qab-', true), 'created_at' => now(), 'updated_at' => now(),
        ])
    );
    $this->assinatura = fn (array $meta, string $vence, array $extra = []): int => (int) DB::table('rb_subscriptions')->insertGetId(array_merge([
        'business_id' => $this->biz, 'plan_id' => null, 'contact_id' => $this->contato, 'status' => 'active',
        'start_date' => '2031-01-10', 'next_due_date' => $vence, 'billing_anchor_date' => $vence, 'payment_method' => 'boleto',
        'metadata' => json_encode((object) $meta), 'created_at' => now(), 'updated_at' => now(),
    ], $extra));
    $this->plano = fn (string $valor): int => (int) DB::table('rb_plans')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Plano QA '.uniqid(), 'slug' => 'qab-'.uniqid(), 'valor' => $valor,
        'ciclo' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->gerar = fn (string $dia, int $sub) => app(InvoiceGeneratorService::class)->run($this->biz, $dia, false, 0, [$sub]);
    $this->faturas = fn (int $sub) => DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->orderBy('vencimento')->get();
    $this->tituloDaFatura = fn (int $fatura): int => (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$fatura)->value('id');
    $this->proxima = fn (int $sub): string => substr((string) DB::table('rb_subscriptions')->where('id', $sub)->value('next_due_date'), 0, 10);
    $this->linha = fn (int $sub): array => SubscriptionIndexPresenter::toListRow(Subscription::withoutGlobalScopes()->findOrFail($sub));
    $this->semDestino = fn (int $cobranca) => DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('cobranca_id', $cobranca)->first();
    $this->pagar = fn (Cobranca $c, int $centavos) => app(ReconciliarCobrancaService::class)
        ->marcarPaga($c, $this->biz, $centavos, new DateTimeImmutable('2031-06-15'), 'boleto');

    /** Gateway falso: grava `cobrancas` como o serviço e guarda o que foi pedido ao banco. */
    $this->gatewayFalso = function (): ArrayObject {
        $pedidos = new ArrayObject();
        $this->mock(PaymentGatewayContract::class, function ($m) use ($pedidos) {
            $m->shouldReceive('for')->andReturnSelf();
            $m->shouldReceive('emitirBoleto')->andReturnUsing(function (EmitirCobrancaInput $in) use ($pedidos) {
                $pedidos->append($in);
                $c = ($this->cobranca)((string) $in->origemType, (int) $in->origemId, $in->valorCentavos, $in->vencimento->format('Y-m-d'));

                return new CobrancaEmitidaResult(cobrancaId: (int) $c->id, gatewayExternalId: (string) $c->gateway_external_id, tipo: 'boleto',
                    emitidaEm: new DateTimeImmutable(), linhaDigitavel: QAB_LINHA, nossoNumero: (string) $c->id);
            });
        });

        return $pedidos;
    };

    /**
     * Inter falso. `$post` responde cada pedido de emissão; `noBanco` é a lista que a consulta devolve.
     *
     * @return ArrayObject<int, array<string, mixed>> os pedidos de emissão
     */
    $this->inter = function (Closure $post): ArrayObject {
        $posts = new ArrayObject();
        $this->noBanco = [];
        $this->bancoPagou = false;
        Http::fake(function (PedidoHttp $req) use ($posts, $post) {
            if (str_contains($req->url(), '/oauth/')) {
                return Http::response(['access_token' => 'fake', 'expires_in' => 3600], 200);
            }
            if ($req->method() === 'POST') {
                $posts->append($req->data());

                return $post(count($posts));
            }
            if (str_contains($req->url(), 'cobrancas?')) {
                return Http::response(['totalPaginas' => 1, 'totalElementos' => count($this->noBanco), 'cobrancas' => $this->noBanco], 200);
            }

            return Http::response([
                'cobranca' => ['codigoSolicitacao' => QAB_CODIGO, 'situacao' => $this->bancoPagou ? 'RECEBIDO' : 'A_RECEBER',
                    'valorNominal' => '1000.00', 'dataSituacao' => '2031-06-15'] + ($this->bancoPagou ? ['valorTotalRecebido' => '1000.00'] : []),
                'boleto' => ['nossoNumero' => QAB_NOSSO_NUMERO, 'linhaDigitavel' => QAB_LINHA, 'codigoBarras' => '07791000000000100000001'],
            ], 200);
        });

        return $posts;
    };
    $this->emitiu = fn () => Http::response(['codigoSolicitacao' => QAB_CODIGO], 200);
    $this->boletoNoBanco = fn (array $pedido): array => [
        'cobranca' => ['codigoSolicitacao' => QAB_CODIGO, 'seuNumero' => $pedido['seuNumero'], 'valorNominal' => $pedido['valorNominal'], 'situacao' => 'A_RECEBER'],
        'boleto' => ['nossoNumero' => QAB_NOSSO_NUMERO, 'linhaDigitavel' => QAB_LINHA, 'codigoBarras' => '077'],
    ];
    $this->clicar = function (int $titulo) {
        $this->flushSession();

        return ($this->como)()->post("/financeiro/unificado/{$titulo}/boleto");
    };
});

// ───────────────────────── o banco recebeu ─────────────────────────

it('UC-RBFAT-31 · boleto do Inter pago no banco baixa o título pelo aviso, e pela conferência quando a chave dela está ligada', function (string $por) {
    ($this->inter)($this->emitiu);
    $titulo = ($this->titulo)('1000.00');
    ($this->clicar)($titulo)->assertSessionHas('success');
    $this->bancoPagou = true;

    $status = fn () => DB::table('fin_titulos')->where('id', $titulo)->value('status');
    if ($por === 'aviso') {
        // O aviso traz o código da solicitação e o nosso número; a cobrança é gravada pelo código.
        $corpo = json_encode(['codigoSolicitacao' => QAB_CODIGO, 'nossoNumero' => QAB_NOSSO_NUMERO, 'situacao' => 'RECEBIDO', 'valorTotalRecebido' => '1000.00']);
        $this->call('POST', "/paymentgateway/webhooks/inter/{$this->biz}", [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_INTER_SIGNATURE' => hash_hmac('sha256', $corpo, 'segredo-qa'),
        ], $corpo)->assertOk();
    } else {
        Artisan::call('paymentgateway:inter-conferir-boletos');
        expect($status())->toBe('aberto'); // chave desligada: ninguém pergunta ao banco sozinho
        config(['fiscal.inter_conferir_todas' => true]);
        Artisan::call('paymentgateway:inter-conferir-boletos');
    }

    expect($status())->toBe('quitado')
        ->and((float) DB::table('fin_titulos')->where('id', $titulo)->value('valor_aberto'))->toBe(0.0)
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa'))->toBe(1000.0);
})->with(['aviso', 'conferencia']);

it('UC-FBT-18 · boleto da venda pago com juros, ou pago duas vezes: o dinheiro que não entrou na venda fica à vista', function () {
    session()->flush(); // o aviso do banco chega sem sessão
    $comJuros = ($this->cobranca)('sale', ($this->venda)('1000.00'), 100000, '2031-06-10');
    ($this->pagar)($comJuros, 102000);
    expect(($this->semDestino)((int) $comJuros->id))->not->toBeNull()
        ->and((float) ($this->semDestino)((int) $comJuros->id)->valor_pago)->toBe(1020.0);

    $venda = ($this->venda)('1000.00');
    [$a, $b] = [($this->cobranca)('sale', $venda, 100000), ($this->cobranca)('sale', $venda, 100000)];
    ($this->pagar)($a, 100000);
    ($this->pagar)($b, 100000);
    expect((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(1000.0)
        ->and(($this->semDestino)((int) $a->id))->toBeNull()
        ->and((float) ($this->semDestino)((int) $b->id)->valor_pago)->toBe(1000.0);
});

// ───────────────────────── o banco recusou, ou não respondeu ─────────────────────────

it('UC-FBT-21 · boleto recusado pelo banco não aparece como gerado, e depois de corrigido sai', function () {
    $posts = ($this->inter)(fn (int $n) => $n < 3 ? Http::response(['title' => 'CEP inexistente'], 400) : ($this->emitiu)());
    $titulo = ($this->titulo)('1000.00');
    $cobrancas = fn () => DB::table('cobrancas')->where('business_id', $this->biz)->where('origem_type', 'fin_titulo')->where('origem_id', $titulo)->get();

    foreach ([1, 2] as $vez) {
        ($this->clicar)($titulo)->assertSessionHas('error')->assertSessionMissing('success');
        expect($posts)->toHaveCount($vez)->and($cobrancas()->pluck('status')->all())->toBe(['erro']);
    }

    ($this->clicar)($titulo)->assertSessionHas('success', 'Boleto gerado: '.QAB_LINHA);
    expect($posts)->toHaveCount(3)
        ->and($cobrancas()->pluck('status')->all())->toBe(['emitida'])
        ->and($cobrancas()[0]->gateway_external_id)->toBe(QAB_CODIGO);
});

it('UC-FBT-21 · banco sem resposta: o segundo pedido não sai na dúvida; depois adota o boleto que o banco tem, ou emite se ele não tem', function (string $porta, bool $saiu) {
    $posts = ($this->inter)(fn (int $n) => $n === 1 ? Http::response('', 504) : ($this->emitiu)());
    $venda = ($this->venda)('1000.00');
    $titulo = ($this->titulo)('1000.00', 'venda', $venda);
    $pedir = $porta === 'financeiro'
        ? fn () => (string) (($this->clicar)($titulo)->getSession()->get('error') ?? '')
        : function () use ($venda) {
            try {
                app(CobrancaDoApp::class)->emitir($this->biz, ['contact_id' => $this->contato, 'valor_centavos' => 100000, 'vencimento' => '2031-06-25',
                    'descricao' => 'Pedido QA', 'origem_id' => $venda, 'metodo' => 'boleto', 'pagador' => ['nome' => 'Cliente QA', 'documento' => null, 'email' => null]]);

                return '';
            } catch (FalhaCobranca $e) {
                return $e->getMessage();
            }
        };
    $vivas = fn () => DB::table('cobrancas')->where('business_id', $this->biz)->where('status', 'emitida')
        ->where(fn ($q) => $q->where(fn ($s) => $s->where('origem_type', 'sale')->where('origem_id', $venda))
            ->orWhere(fn ($t) => $t->where('origem_type', 'fin_titulo')->where('origem_id', $titulo)));

    expect($pedir())->not->toBe('');                     // 504: o boleto pode ter saído
    expect($pedir())->toContain('ficou sem resposta')    // logo em seguida, ninguém emite
        ->and($posts)->toHaveCount(1);
    // A outra porta da mesma dívida também espera.
    $porta === 'app' && ($this->clicar)($titulo)->assertSessionMissing('success');
    expect($posts)->toHaveCount(1);

    $this->travel(20)->minutes();
    $this->noBanco = $saiu ? [($this->boletoNoBanco)($posts[0])] : [];
    $pedir();

    expect($posts)->toHaveCount($saiu ? 1 : 2)
        ->and($vivas()->count())->toBe(1)
        ->and($vivas()->value('gateway_external_id'))->toBe(QAB_CODIGO);
})->with(['financeiro', 'app'])->with(['saiu no banco' => true, 'não saiu' => false]);

// ───────────────────────── mensalidade ─────────────────────────

it('UC-RBFAT-32 · mensalidade com boleto: gerar pelo Financeiro devolve o mesmo, pelo líquido de quem retém', function () {
    config(['recurringbilling.boleto_da_fatura' => true, 'recurringbilling.marcar_fatura_paga_por_cobranca' => true]);
    $pedidos = ($this->gatewayFalso)();
    $sub = ($this->assinatura)(['valor' => '1000.00', 'ciclo' => 'mensal', 'retencoes' => ['ir_percentual' => '1.50']], '2031-06-15');
    ($this->gerar)('2031-06-15', $sub);
    $fatura = (int) ($this->faturas)($sub)[0]->id;

    ($this->como)()->postJson("/financeiro/rb-invoices/{$fatura}/boleto")->assertCreated();
    ($this->clicar)(($this->tituloDaFatura)($fatura))->assertSessionHas('success', fn ($m) => str_starts_with((string) $m, 'Boleto já emitido'));

    expect($pedidos)->toHaveCount(1)->and($pedidos[0]->valorCentavos)->toBe(98500); // 1.000,00 menos 1,5%
});

it('UC-RBSUB-21 · editar as licenças de uma assinatura anual negociada não a transforma em mensal', function () {
    $sub = ($this->assinatura)(['valor' => '1200.00', 'ciclo' => 'anual', 'forma_pagamento' => 'boleto'], '2031-07-05');
    $linha = ($this->linha)($sub);
    expect($linha['plan_cycle'])->toBe('anual');

    // A gaveta devolve o ciclo e o valor que recebeu.
    ($this->como)()->putJson("/recurring-billing/{$sub}", [
        'valor' => $linha['next_value'], 'ciclo' => $linha['plan_cycle'], 'forma_pagamento' => 'boleto', 'licencas_contratadas' => 3,
    ])->assertOk();
    ($this->gerar)('2031-07-05', $sub);
    ($this->gerar)('2031-08-05', $sub);

    expect(($this->faturas)($sub)->map(fn ($f) => (string) $f->valor)->all())->toBe(['1200.00'])
        ->and(($this->proxima)($sub))->toBe('2032-07-05');
});

it('UC-RBSUB-23 · reajuste em assinatura com plano: a fatura segue o plano com a chave desligada e o reajuste com ela ligada', function (bool $ligada, string $valor) {
    config(['fiscal.fatura_usa_valor_da_assinatura' => $ligada]);
    $sub = ($this->assinatura)(['valor' => '100.00', 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto'], '2031-07-10', ['plan_id' => ($this->plano)('100.00')]);
    ($this->como)()->putJson("/recurring-billing/{$sub}", ['valor' => 150, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto'])->assertOk();

    ($this->gerar)('2031-07-10', $sub);

    expect((string) ($this->faturas)($sub)[0]->valor)->toBe($valor);
})->with(['desligada' => [false, '100.00'], 'ligada' => [true, '150.00']]);

it('UC-RBSUB-21 · salvar a assinatura não pula cobrança, nem trocando o ciclo', function () {
    // Plano "monthly" e tela "mensal" são o mesmo ciclo.
    $comPlano = ($this->assinatura)([], '2031-07-10', ['plan_id' => ($this->plano)('100.00')]);
    ($this->como)()->putJson("/recurring-billing/{$comPlano}", [
        'valor' => 100, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto', 'licencas_contratadas' => 3,
    ])->assertOk();
    expect(($this->proxima)($comPlano))->toBe('2031-07-10');
    ($this->gerar)('2031-07-10', $comPlano);
    expect(($this->faturas)($comPlano))->toHaveCount(1);

    $trocou = ($this->assinatura)(['valor' => '100.00', 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto'], '2031-07-10');
    ($this->como)()->putJson("/recurring-billing/{$trocou}", ['valor' => 1000, 'ciclo' => 'anual', 'forma_pagamento' => 'boleto'])->assertOk();
    expect(($this->proxima)($trocou))->toBe('2031-07-10');
    ($this->gerar)('2031-07-10', $trocou);
    expect(($this->faturas)($trocou)->map(fn ($f) => (string) $f->valor)->all())->toBe(['1000.00'])
        ->and(($this->proxima)($trocou))->toBe('2032-07-10');
});

it('UC-RBFAT-33 · boleto automático: sem a quitação ligada nada sai; com ela, sai também o da fatura vencida há poucos dias', function () {
    config(['recurringbilling.boleto_da_fatura' => true, 'fiscal.boleto_fatura_recorrente_business_ids' => [$this->biz]]);
    ($this->gatewayFalso)();
    $atrasada = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-06-14');
    $noPrazo = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-06-20');
    Artisan::call('rb:generate-invoices', ['--business' => $this->biz, '--lead-days' => 5]);
    $vencimentos = fn (int $sub) => DB::table('cobrancas')->where('business_id', $this->biz)->where('origem_type', 'invoice')
        ->where('origem_id', ($this->faturas)($sub)[0]->id)->pluck('vencimento')->map(fn ($v) => substr((string) $v, 0, 10))->all();

    Artisan::call('rb:emitir-boletos', ['--business' => $this->biz]);
    expect($vencimentos($noPrazo))->toBe([])->and($vencimentos($atrasada))->toBe([]);

    config(['recurringbilling.marcar_fatura_paga_por_cobranca' => true]);
    Artisan::call('rb:emitir-boletos', ['--business' => $this->biz]);
    Artisan::call('rb:emitir-boletos', ['--business' => $this->biz]);
    expect($vencimentos($noPrazo))->toBe(['2031-06-20'])->and($vencimentos($atrasada))->toBe(['2031-06-15']);
});

it('US-RB-057 · boleto da mensalidade pago fecha a fatura e o título com a quitação ligada; desligada, os dois seguem abertos', function (bool $ligada) {
    config(['recurringbilling.boleto_da_fatura' => true, 'recurringbilling.marcar_fatura_paga_por_cobranca' => $ligada]);
    $sub = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-06-15');
    ($this->gerar)('2031-06-15', $sub);
    $fatura = (int) ($this->faturas)($sub)[0]->id;

    ($this->pagar)(($this->cobranca)('invoice', $fatura, 20000), 20000);

    expect(DB::table('rb_invoices')->where('id', $fatura)->value('status'))->toBe($ligada ? 'paid' : 'open')
        ->and(DB::table('fin_titulos')->where('id', ($this->tituloDaFatura)($fatura))->value('status'))->toBe($ligada ? 'quitado' : 'aberto');
})->with(['ligada' => true, 'desligada' => false]);

it('UC-RBSUB-22 · reativar não cobra os meses da pausa e mantém o dia do cliente', function () {
    $sub = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-02-10', ['status' => 'paused', 'paused_at' => '2031-01-20 10:00:00']);

    ($this->como)()->postJson("/recurring-billing/{$sub}/reativar")->assertOk();
    foreach (['2031-06-16', '2031-06-17', '2031-06-18'] as $dia) {
        ($this->gerar)($dia, $sub);
    }
    expect(($this->faturas)($sub))->toHaveCount(0)->and(($this->proxima)($sub))->toBe('2031-07-10');

    ($this->gerar)('2031-07-10', $sub);
    expect(($this->faturas)($sub)->map(fn ($f) => (string) $f->valor)->all())->toBe(['200.00']);
});

// ───────────────────────── quitada sem dinheiro ─────────────────────────

it('UC-FBT-22 · mensalidade agrupada só solta o aviso que emite a nota quando a parcela do agrupamento é recebida', function (int $vezes) {
    $sub = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-06-15');
    ($this->gerar)('2031-06-15', $sub);
    $fatura = ($this->faturas)($sub)[0];
    $avisos = new ArrayObject();
    Event::listen(InvoicePaid::class, fn (InvoicePaid $e) => $avisos->append($e));

    $parcela = ($this->tituloDaFatura)((int) $fatura->id);
    foreach (range(1, $vezes) as $_) { // duas vezes: agrupamento dentro de agrupamento
        ($this->como)()->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$parcela, ($this->titulo)('300.00')]])
            ->assertSessionHas('success');
        $parcela = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'like', 'agrupamento:%')->max('id');
        expect($avisos)->toHaveCount(0);
    }

    $this->travelTo('2031-07-02 10:00:00');
    ($this->como)()->post("/financeiro/unificado/{$parcela}/baixar", ['data_baixa' => '2031-07-02', 'meio_pagamento' => 'pix',
        'valor_baixa' => 200 + 300 * $vezes, 'idempotency_key' => (string) Illuminate\Support\Str::uuid()])->assertSessionHasNoErrors();

    expect(DB::table('fin_titulos')->where('id', $parcela)->value('status'))->toBe('quitado')
        ->and($avisos)->toHaveCount(1)
        ->and($avisos[0]->invoiceRef)->toBe((string) $fatura->numero_documento)
        ->and($avisos[0]->valor)->toBe(200.0)
        ->and($avisos[0]->paidAt)->toBe('2031-07-02');
})->with(['um agrupamento' => 1, 'agrupada duas vezes' => 2]);

it('UC-FBT-22 · mensalidade dada como perda não solta o aviso que emite a nota; coberta pelo crédito do cliente, solta', function () {
    $avisos = new ArrayObject();
    Event::listen(InvoicePaid::class, fn (InvoicePaid $e) => $avisos->append($e));
    $nova = function (): int {
        $sub = ($this->assinatura)(['valor' => '200.00', 'ciclo' => 'mensal'], '2031-06-15');
        ($this->gerar)('2031-06-15', $sub);

        return ($this->tituloDaFatura)((int) ($this->faturas)($sub)[0]->id);
    };

    $perdida = $nova();
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $perdida, 'valor_baixa' => 200, 'data_baixa' => '2031-06-15',
        'meio_pagamento' => 'perda', 'idempotency_key' => uniqid('qab-'), 'created_by' => $this->pessoa->id, 'created_at' => now()]);
    app(TituloAutoService::class)->recalcularTitulo(Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->findOrFail($perdida));
    expect(DB::table('fin_titulos')->where('id', $perdida)->value('status'))->toBe('quitado')->and($avisos)->toHaveCount(0);

    $credito = ($this->titulo)('250.00');
    DB::table('fin_titulos')->where('id', $credito)->update(['tipo' => 'pagar']);
    app(Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($this->biz, [$nova(), $credito], (int) $this->pessoa->id);
    expect($avisos)->toHaveCount(1)->and($avisos[0]->valor)->toBe(200.0);
});

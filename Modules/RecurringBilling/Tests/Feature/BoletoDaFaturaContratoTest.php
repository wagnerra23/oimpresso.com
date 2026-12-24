<?php
// @covers-us US-RECURRINGBILLING-003

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\CobrancaVivaDaDivida;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Modules\RecurringBilling\Http\Controllers\InvoiceController;
use Modules\RecurringBilling\Services\BoletoDaFatura;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-RECURRINGBILLING-003 · a fatura recorrente gera boleto pelo PaymentGateway.
 * UC-RBFAT-14..17, 22..23, 27..30 e 32..33 (resources/js/Pages/RecurringBilling/Faturas/Index.casos.md).
 *
 * O gateway é um dublê de `PaymentGatewayContract`: mede-se o que o RecurringBilling MANDA ao
 * banco (valor, vencimento, origem, chave) e o que ele grava na fatura, não o banco.
 * Tenant 98 × 99 (ADR 0358). NUNCA biz=4. ⚠️ SKIP em SQLite: leia assertions (LC-13).
 *
 * VALOR (regra mestre) — números à mão, conferidos por dois caminhos (o input capturado no dublê
 * e a conta feita aqui com inteiros):
 *   fatura 149,90   → 149 × 100 + 90 = 14.990 centavos
 *   fatura 1.234,56 → 1234 × 100 + 56 = 123.456 centavos
 *   fatura 0,99     → 99 centavos, abaixo de 1,00 → recusa, banco não é chamado
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do PaymentGateway/Financeiro/RecurringBilling.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.boleto_da_fatura' => true, 'recurringbilling.marcar_fatura_paga_por_cobranca' => true]);

    $this->contato = fn (int $biz) => DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Cliente RB-003 '.uniqid(), 'mobile' => '', 'contact_id' => 'RB03-'.uniqid(),
        'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'), 'created_at' => now(), 'updated_at' => now()]);
    $this->fatura = fn (int $biz, string $valor = '149.90', string $status = 'open', string $venc = '2031-03-20') => DB::table('rb_invoices')->insertGetId([
        'business_id' => $biz, 'contact_id' => ($this->contato)($biz), 'numero_documento' => 'RB03-'.uniqid(),
        'valor' => $valor, 'status' => $status, 'vencimento' => $venc, 'created_at' => now(), 'updated_at' => now()]);

    // Só a conta deste teste fica ativa para boleto no 98 (o seed não concorre). Rollback no fim.
    $account = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b98, 'name' => 'RB03 conta '.uniqid(),
        'account_number' => '077', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->where('business_id', $this->b98)->update(['ativo_para_boleto' => false]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->b98, 'account_id' => $account, 'banco_codigo' => '077',
        'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->cobranca = fn (int $biz, int $faturaId, string $status = 'emitida') => DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => 14990,
        'vencimento' => '2031-03-20', 'descricao' => 'Teste RB-003', 'idempotency_key' => uniqid('rb03', true),
        'origem_type' => 'invoice', 'origem_id' => $faturaId, 'linha_digitavel' => '07790001161234567890',
        'boleto_pdf_url' => 'https://banco.test/boleto/'.$faturaId.'.pdf', 'created_at' => now(), 'updated_at' => now()]);

    // Dublê do gateway: captura o input; `chamadas` conta as emissões.
    $this->capturado = new ArrayObject();
    $capturado = $this->capturado;
    $this->mock(PaymentGatewayContract::class, function ($m) use ($capturado) {
        $m->shouldReceive('for')->andReturnSelf();
        $m->shouldReceive('emitirBoleto')->andReturnUsing(function ($input) use ($capturado) {
            $capturado->append($input);

            return new CobrancaEmitidaResult(cobrancaId: 0, gatewayExternalId: 'ext-'.$input->origemId, tipo: 'boleto',
                emitidaEm: new DateTimeImmutable(), linhaDigitavel: '0779-linha', boletoPdfUrl: 'https://banco.test/novo.pdf');
        });
    });
    $this->fat = fn (int $id) => DB::table('rb_invoices')->where('id', $id)->first();
});

it('UC-RBFAT-14 [V0] gera o boleto com o valor da fatura em centavos exatos, origem invoice, e a fatura passa a apontar para ele', function () {
    Carbon::setTestNow('2031-03-01 09:00:00');
    $f = ($this->fatura)($this->b98, '149.90');
    $g = ($this->fatura)($this->b98, '1234.56');

    $r = app(BoletoDaFatura::class)->emitir($this->b98, $f);
    $r2 = app(BoletoDaFatura::class)->emitir($this->b98, $g);

    expect($r['ok'])->toBeTrue()->and($r['emitido'])->toBeTrue()->and($r['http_status'])->toBe(201)
        ->and($r['boleto_pdf_url'])->toBe('https://banco.test/novo.pdf')
        ->and($r['linha_digitavel'])->toBe('0779-linha')
        ->and($r2['ok'])->toBeTrue();
    expect(count($this->capturado))->toBe(2);
    [$in, $in2] = [$this->capturado[0], $this->capturado[1]];
    expect($in->valorCentavos)->toBe(149 * 100 + 90)
        ->and($in2->valorCentavos)->toBe(1234 * 100 + 56)
        ->and($in->businessId)->toBe($this->b98)
        ->and($in->origemType)->toBe('invoice')
        ->and($in->origemId)->toBe($f)
        ->and($in->idempotencyKey)->toBe("rbinvoice-{$f}-e1")
        ->and($in->vencimento->format('Y-m-d'))->toBe('2031-03-20');
    expect(($this->fat)($f)->gateway_ref)->toBe("ext-{$f}");
    Carbon::setTestNow();
});

it('UC-RBFAT-15 [V0] fatura que já tem boleto pagável devolve o existente e não fala com o banco; vencida sai com vencimento de hoje', function () {
    Carbon::setTestNow('2031-04-10 09:00:00');
    $f = ($this->fatura)($this->b98);
    ($this->cobranca)($this->b98, $f);

    $r = app(BoletoDaFatura::class)->emitir($this->b98, $f);

    expect($r['ok'])->toBeTrue()->and($r['emitido'])->toBeFalse()
        ->and($r['boleto_pdf_url'])->toBe("https://banco.test/boleto/{$f}.pdf")
        ->and(count($this->capturado))->toBe(0);

    // Boleto antigo cancelado não conta como pagável: a fatura atrasada emite outro, com vencimento hoje e chave -e2.
    $g = ($this->fatura)($this->b98, '149.90', 'overdue', '2031-03-20');
    ($this->cobranca)($this->b98, $g, 'cancelada');
    $r2 = app(BoletoDaFatura::class)->emitir($this->b98, $g);

    expect($r2['emitido'])->toBeTrue()
        ->and($this->capturado[0]->vencimento->format('Y-m-d'))->toBe('2031-04-10')
        ->and($this->capturado[0]->idempotencyKey)->toBe("rbinvoice-{$g}-e2");
    Carbon::setTestNow();
});

it('UC-RBFAT-16 [V0] paga, cancelada, abaixo de 1,00 ou com a chave desligada não emite', function () {
    $paga = ($this->fatura)($this->b98, '149.90', 'paid');
    $cancelada = ($this->fatura)($this->b98, '149.90', 'canceled');
    $baixa = ($this->fatura)($this->b98, '0.99');
    $svc = app(BoletoDaFatura::class);

    expect($svc->emitir($this->b98, $paga)['http_status'])->toBe(422)
        ->and($svc->emitir($this->b98, $cancelada)['http_status'])->toBe(422)
        ->and($svc->emitir($this->b98, $baixa)['http_status'])->toBe(422);

    config(['recurringbilling.boleto_da_fatura' => false]);
    $aberta = ($this->fatura)($this->b98);
    expect($svc->emitir($this->b98, $aberta)['http_status'])->toBe(403)
        ->and($svc->habilitado())->toBeFalse();

    expect(count($this->capturado))->toBe(0)
        ->and(($this->fat)($aberta)->gateway_ref)->toBeNull();
});

it('UC-RBFAT-17 [T0] fatura de outra empresa é 404 e o boleto de uma empresa não aparece na outra; sem permissão é 403', function () {
    $alheia = ($this->fatura)($this->b99);
    ($this->cobranca)($this->b99, $alheia);
    $minha = ($this->fatura)($this->b98);
    // Mesmo origem_id em outra empresa (ids colidem entre tabelas e empresas): não pode contar.
    DB::table('cobrancas')->where('origem_id', $alheia)->where('business_id', $this->b99)->update(['origem_id' => $minha]);

    $svc = app(BoletoDaFatura::class);
    expect($svc->emitir($this->b98, $alheia)['http_status'])->toBe(404)
        ->and($svc->pagaveis($this->b98, [$minha])->has($minha))->toBeFalse()
        ->and($svc->pagaveis($this->b99, [$minha])->has($minha))->toBeTrue();

    // O "já tem boleto" do 99 não serve ao 98: a minha emite de verdade.
    expect($svc->emitir($this->b98, $minha)['emitido'])->toBeTrue()
        ->and(count($this->capturado))->toBe(1)
        ->and($this->capturado[0]->businessId)->toBe($this->b98);

    // Permissão: sem `invoices.charge` o endpoint recusa antes de tocar o serviço.
    $request = Request::create("/financeiro/rb-invoices/{$minha}/boleto", 'POST');
    $request->setLaravelSession(app('session.store'));
    $request->session()->put('business.id', $this->b98);
    $this->app['auth']->guard()->setUser(new class extends App\User {
        public function can($abilities, $arguments = []): bool
        {
            return false;
        }
    });
    $resp = app(InvoiceController::class)->boleto($request, $minha);
    expect($resp->getStatusCode())->toBe(403)
        ->and(count($this->capturado))->toBe(1);
});

/** Fatura ligada a uma assinatura no boleto, como o gerador grava. */
function rb03DeAssinatura($t, int $biz, string $venc, array $sub = []): int
{
    $fatura = ($t->fatura)($biz, '149.90', 'open', $venc);
    $assinatura = DB::table('rb_subscriptions')->insertGetId(array_merge(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => DB::table('rb_invoices')->where('id', $fatura)->value('contact_id'), 'status' => 'active',
        'payment_method' => 'boleto', 'start_date' => '2031-02-20', 'next_due_date' => '2031-04-20',
        'billing_anchor_date' => '2031-02-20', 'metadata' => json_encode(['valor' => '149.90', 'ciclo' => 'mensal']),
        'created_at' => now(), 'updated_at' => now()], $sub));
    DB::table('rb_invoices')->where('id', $fatura)->update(['subscription_id' => $assinatura]);

    return $fatura;
}

it('UC-RBFAT-22 [V0] rb:emitir-boletos emite uma vez a fatura a vencer sem cobrança; já cobrada, cancelada, vencida há dias, pausada ou longe fica de fora', function () {
    Carbon::setTestNow('2031-03-17 05:00:00');
    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$this->b98]]);
    $alvo = rb03DeAssinatura($this, $this->b98, '2031-03-20');
    ($this->cobranca)($this->b98, rb03DeAssinatura($this, $this->b98, '2031-03-20'));
    ($this->cobranca)($this->b98, rb03DeAssinatura($this, $this->b98, '2031-03-20'), 'cancelada');
    rb03DeAssinatura($this, $this->b98, '2031-03-11'); // venceu há 6 dias: decisão de gente
    rb03DeAssinatura($this, $this->b98, '2031-03-28');
    rb03DeAssinatura($this, $this->b98, '2031-03-20', ['status' => 'paused']);
    rb03DeAssinatura($this, $this->b99, '2031-03-20'); // vizinho: fora da lista

    Artisan::call('rb:emitir-boletos', ['--dry-run' => true]);
    expect(count($this->capturado))->toBe(0);

    expect(Artisan::call('rb:emitir-boletos'))->toBe(0);
    expect(array_map(fn ($i) => $i->origemId, $this->capturado->getArrayCopy()))->toBe([$alvo])
        ->and($this->capturado[0]->valorCentavos)->toBe(149 * 100 + 90)
        ->and($this->capturado[0]->vencimento->format('Y-m-d'))->toBe('2031-03-20')
        ->and($this->capturado[0]->businessId)->toBe($this->b98);

    // O dublê não grava em `cobrancas`; com a linha que o gateway de verdade grava, não emite de novo.
    ($this->cobranca)($this->b98, $alvo);
    Artisan::call('rb:emitir-boletos');
    expect(count($this->capturado))->toBe(1);
    Carbon::setTestNow();
});

it('UC-RBFAT-23 [T0] sem as duas chaves nada é emitido, e pedir uma empresa fora da lista também não emite', function () {
    Carbon::setTestNow('2031-03-17 05:00:00');
    rb03DeAssinatura($this, $this->b98, '2031-03-20');
    rb03DeAssinatura($this, $this->b99, '2031-03-20');

    config(['fiscal.boleto_fatura_recorrente_business_ids' => []]);
    Artisan::call('rb:emitir-boletos');
    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$this->b98]]);
    Artisan::call('rb:emitir-boletos', ['--business' => (string) $this->b99]);
    config(['recurringbilling.boleto_da_fatura' => false]);
    Artisan::call('rb:emitir-boletos');

    expect(count($this->capturado))->toBe(0);
    Carbon::setTestNow();
});

/*
 * O boleto que não saiu (UC-RBFAT-27..30). Aqui o gateway é o de verdade (PaymentGatewayService + InterDriver)
 * e o dublê é o BANCO, por `Http::fake`: o que se mede é quantos boletos foram pedidos a ele.
 * `$t->banco` diz como ele se comporta; `$t->pedidos` guarda o `seuNumero` de cada POST de emissão.
 */
function rb03ComInter($t): void
{
    app()->bind(PaymentGatewayContract::class, PaymentGatewayService::class);
    Sleep::fake();
    Event::fake([CobrancaEmitida::class]);
    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$t->b98]]);

    $conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $t->b98)->where('ativo_para_boleto', true)->value('account_id');
    $t->cred = PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(['business_id' => $t->b98, 'gateway_key' => 'inter',
        'ambiente' => 'sandbox'], ['ativo' => true, 'nome_display' => 'ZZ inter RB-003', 'conta_bancaria_id' => $conta,
        'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake']]);

    $t->pedidos = new ArrayObject();
    $t->banco = (object) ['aoEmitir' => 200, 'lista' => [], 'total' => null, 'aoListar' => 200];
    $banco = $t->banco;
    $pedidos = $t->pedidos;
    Http::fake(function (HttpRequest $req) use ($banco, $pedidos) {
        if (str_contains($req->url(), '/oauth/')) {
            return Http::response(['access_token' => 'fake', 'expires_in' => 3600], 200);
        }
        if ($req->method() === 'POST') {
            $pedidos->append($req['seuNumero']);

            return match ($banco->aoEmitir) {
                200 => Http::response(['codigoSolicitacao' => 'zz-novo-'.count($pedidos)], 200),
                400 => Http::response(['title' => 'Requisição inválida', 'violacoes' => [
                    ['razao' => 'CEP inexistente', 'propriedade' => 'pagador.cep', 'valor' => '88000000']]], 400),
                default => Http::response('', $banco->aoEmitir),
            };
        }
        if (str_contains($req->url(), 'filtrarDataPor=VENCIMENTO')) {
            return Http::response(['totalPaginas' => 1, 'totalElementos' => $banco->total ?? count($banco->lista), 'cobrancas' => $banco->lista], $banco->aoListar);
        }

        return Http::response(['cobranca' => ['codigoSolicitacao' => basename((string) parse_url($req->url(), PHP_URL_PATH)), 'situacao' => 'A_RECEBER'],
            'boleto' => ['linhaDigitavel' => '07790001161234567890']], 200);
    });

    // O cliente precisa de cadastro completo: sem ele o pedido nem chega ao banco (PagadorDoBoleto).
    $t->mensalidade = function (int $biz) use ($t): int {
        $f = rb03DeAssinatura($t, $biz, '2031-03-20');
        $cliente = (int) DB::table('rb_invoices')->where('id', $f)->value('contact_id');
        // Documento fictício, um por cliente: o banco não aceita dois iguais na mesma empresa.
        DB::table('contacts')->where('id', $cliente)->update(['tax_number' => sprintf('%011d', $cliente * 10 + 1),
            'address_line_1' => 'Rua Ficticia', 'zip_code' => '88000000', 'city' => 'Cidade', 'state' => 'SC']);

        return $f;
    };
    $t->noBanco = fn (int $fatura, string $codigo, string $situacao = 'A_RECEBER', string $valor = '149.90'): array => [
        'cobranca' => ['codigoSolicitacao' => $codigo, 'seuNumero' => substr("rbinvoice-{$fatura}-e1", 0, 15), 'situacao' => $situacao,
            'valorNominal' => $valor, 'dataVencimento' => '2031-03-20',
            // O Inter devolve o documento sem os zeros da frente.
            'pagador' => ['cpfCnpj' => ltrim((string) DB::table('contacts')->where('id', DB::table('rb_invoices')->where('id', $fatura)->value('contact_id'))->value('tax_number'), '0')]],
        'boleto' => ['nossoNumero' => '90000000001', 'linhaDigitavel' => '07790001161234567890'],
        'pix' => ['pixCopiaECola' => '00020126-pix-ficticio'],
    ];
    $t->rodarEm = function (string $dia): void {
        Carbon::setTestNow($dia.' 05:00:00');
        Artisan::call('rb:emitir-boletos');
    };
    $t->cobrancas = fn (int $fatura) => DB::table('cobrancas')->where('origem_type', 'invoice')->where('origem_id', $fatura)->orderBy('id')->get();
}

it('UC-RBFAT-27 [V0] recusado pelo banco: guarda o motivo, tenta de novo no dia seguinte e para na terceira recusa', function () {
    rb03ComInter($this);
    $f = ($this->mensalidade)($this->b98);
    $g = ($this->mensalidade)($this->b98);

    $this->banco->aoEmitir = 400;
    ($this->rodarEm)('2031-03-11');
    $c = ($this->cobrancas)($f);
    expect($c)->toHaveCount(1)->and($c[0]->status)->toBe('erro')
        ->and(json_decode($c[0]->payload_gateway, true)['recusa']['motivo'])->toBe('pagador.cep: CEP inexistente')
        ->and($c[0]->payload_gateway)->not->toContain('88000000');

    // Cadastro corrigido: no dia seguinte sai um boleto só, e a rotina não insiste mais.
    DB::table('rb_invoices')->where('id', $g)->update(['status' => 'canceled']);
    $this->banco->aoEmitir = 200;
    ($this->rodarEm)('2031-03-12');
    ($this->rodarEm)('2031-03-13');
    expect(($this->cobrancas)($f)->pluck('status')->all())->toBe(['erro', 'emitida'])
        ->and((int) ($this->cobrancas)($f)[1]->valor_centavos)->toBe(149 * 100 + 90)
        ->and(($this->fat)($f)->gateway_ref)->toBe('zz-novo-3')
        ->and(count($this->pedidos))->toBe(3); // f e g no dia 11, f no dia 12

    // A que o banco sempre recusa: três tentativas e fica para gente. O botão continua podendo.
    DB::table('rb_invoices')->where('id', $g)->update(['status' => 'open']);
    $this->banco->aoEmitir = 400;
    foreach (['14', '15', '16', '17'] as $dia) {
        ($this->rodarEm)('2031-03-'.$dia);
    }
    expect(($this->cobrancas)($g)->pluck('status')->all())->toBe(['erro', 'erro', 'erro']);
    $this->banco->aoEmitir = 200;
    expect(app(BoletoDaFatura::class)->emitir($this->b98, $g)['emitido'])->toBeTrue();
    Carbon::setTestNow();
});

it('UC-RBFAT-28 [V0] banco sem resposta e o boleto SAIU: adota o do banco e não pede outro', function () {
    rb03ComInter($this);
    $f = ($this->mensalidade)($this->b98);

    $this->banco->aoEmitir = 504;
    ($this->rodarEm)('2031-03-11');
    expect(($this->cobrancas)($f)[0]->status)->toBe('pending');

    // Clique em seguida: nada de emitir por cima do que pode estar em andamento.
    $this->banco->aoEmitir = 200;
    expect(app(BoletoDaFatura::class)->emitir($this->b98, $f)['http_status'])->toBe(409);

    $this->banco->lista = [($this->noBanco)($f, 'zz-saiu-mesmo-assim')];
    ($this->rodarEm)('2031-03-12');
    ($this->rodarEm)('2031-03-13');
    $c = ($this->cobrancas)($f);
    expect($c)->toHaveCount(1)
        ->and($c[0]->status)->toBe('emitida')
        ->and($c[0]->gateway_external_id)->toBe('zz-saiu-mesmo-assim')
        ->and($c[0]->linha_digitavel)->toBe('07790001161234567890')
        ->and($c[0]->pix_emv)->toBe('00020126-pix-ficticio')
        ->and((int) $c[0]->valor_centavos)->toBe(14990)
        ->and(($this->fat)($f)->gateway_ref)->toBe('zz-saiu-mesmo-assim')
        ->and(count($this->pedidos))->toBe(1);
    Event::assertDispatchedTimes(CobrancaEmitida::class, 1);
    Carbon::setTestNow();
});

it('UC-RBFAT-28 [V0] banco sem resposta e o boleto NÃO saiu: com a lista inteira do banco na mão, emite um', function () {
    rb03ComInter($this);
    $f = ($this->mensalidade)($this->b98);
    $this->banco->aoEmitir = 504;
    ($this->rodarEm)('2031-03-11');

    $this->banco->aoEmitir = 200;
    $outro = ($this->noBanco)($f, 'zz-de-outro-cliente');
    $outro['cobranca']['seuNumero'] = 'outra-coisa';
    $this->banco->lista = [$outro];
    ($this->rodarEm)('2031-03-12');

    expect(($this->cobrancas)($f)->pluck('status')->all())->toBe(['erro', 'emitida'])
        ->and(($this->cobrancas)($f)->pluck('idempotency_key')->all())->toBe(["rbinvoice-{$f}-e1", "rbinvoice-{$f}-e2"])
        ->and(count($this->pedidos))->toBe(2);
    Carbon::setTestNow();
});

it('UC-RBFAT-28 [V0] na dúvida não emite: banco fora do ar, lista incompleta, dois iguais ou valor diferente', function (Closure $duvida) {
    rb03ComInter($this);
    $f = ($this->mensalidade)($this->b98);
    $this->banco->aoEmitir = 504;
    ($this->rodarEm)('2031-03-11');

    $this->banco->aoEmitir = 200;
    $duvida($this->banco, fn (...$a) => ($this->noBanco)($f, ...$a));
    ($this->rodarEm)('2031-03-12');

    expect(($this->cobrancas)($f)->pluck('status')->all())->toBe(['pending'])
        ->and(count($this->pedidos))->toBe(1);
    Event::assertNotDispatched(CobrancaEmitida::class);
    Carbon::setTestNow();
})->with([
    'fora do ar' => [fn ($banco) => $banco->aoListar = 500],
    'lista incompleta' => [fn ($banco) => $banco->total = 150],
    'dois iguais' => [fn ($banco, $boleto) => $banco->lista = [$boleto('zz-a'), $boleto('zz-b')]],
    'valor diferente' => [fn ($banco, $boleto) => $banco->lista = [$boleto('zz-a', 'A_RECEBER', '150.90')]],
]);

it('UC-RBFAT-29 [V0] cancelada não volta sozinha: nem a que gente cancelou aqui, nem a cancelada no banco', function () {
    rb03ComInter($this);
    $daqui = ($this->mensalidade)($this->b98);
    ($this->cobranca)($this->b98, $daqui, 'erro');
    ($this->cobranca)($this->b98, $daqui, 'cancelada');
    $noBanco = ($this->mensalidade)($this->b98);

    $this->banco->aoEmitir = 504;
    ($this->rodarEm)('2031-03-11');
    $this->banco->aoEmitir = 200;
    $this->banco->lista = [($this->noBanco)($noBanco, 'zz-cancelado', 'CANCELADO')];
    ($this->rodarEm)('2031-03-12');
    ($this->rodarEm)('2031-03-13');

    expect(($this->cobrancas)($daqui)->pluck('status')->all())->toBe(['erro', 'cancelada'])
        ->and(($this->cobrancas)($noBanco)->pluck('status')->all())->toBe(['cancelada'])
        ->and(count($this->pedidos))->toBe(1);
    Carbon::setTestNow();
});

it('UC-RBFAT-30 [T0] o boleto e a recusa de uma empresa não valem para a outra', function () {
    rb03ComInter($this);
    $f = ($this->mensalidade)($this->b98);
    // Na 99, mesmo número de fatura: três recusas e um boleto que está no banco. Nada disso é da 98.
    foreach ([1, 2, 3] as $i) {
        ($this->cobranca)($this->b99, $f, 'erro');
    }
    DB::table('cobrancas')->where('id', ($this->cobranca)($this->b99, $f, 'emitida'))->update(['gateway_external_id' => 'zz-da-99']);

    $this->banco->aoEmitir = 504;
    ($this->rodarEm)('2031-03-11');
    expect(count($this->pedidos))->toBe(1); // as recusas da 99 não seguraram a 98

    $this->banco->aoEmitir = 200;
    $this->banco->lista = [($this->noBanco)($f, 'zz-da-99')];
    ($this->rodarEm)('2031-03-12');
    expect(DB::table('cobrancas')->where('business_id', $this->b98)->where('origem_id', $f)->orderBy('id')->pluck('status')->all())->toBe(['erro', 'emitida'])
        ->and(DB::table('cobrancas')->where('business_id', $this->b98)->where('gateway_external_id', 'zz-da-99')->exists())->toBeFalse()
        ->and(DB::table('cobrancas')->where('business_id', $this->b99)->where('origem_id', $f)->pluck('status')->all())->toBe(['erro', 'erro', 'erro', 'emitida']);
    Carbon::setTestNow();
});

/** O título da fatura no Financeiro, como o ouvinte de InvoiceGenerated grava. */
function rb03Titulo($t, int $biz, string $origem, int $origemId, string $valor = '149.90'): int
{
    return (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => 'ZZ-'.substr(uniqid(), -8),
        'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => '2031-03-01',
        'vencimento' => '2031-03-20', 'competencia_mes' => '2031-03', 'origem' => $origem, 'origem_id' => $origemId,
        'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'), 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-RBFAT-32 [V0] a mensalidade já cobrada pelo título não ganha outro boleto pela fatura, e vice-versa', function () {
    rb03ComInter($this);
    Carbon::setTestNow('2031-03-11 09:00:00');
    $peloTitulo = ($this->mensalidade)($this->b98);
    $titulo = rb03Titulo($this, $this->b98, 'recurring', $peloTitulo);
    $c = ($this->cobranca)($this->b98, 0);
    DB::table('cobrancas')->where('id', $c)->update(['origem_type' => 'fin_titulo', 'origem_id' => $titulo]);

    $r = app(BoletoDaFatura::class)->emitir($this->b98, $peloTitulo);
    expect($r['ok'])->toBeTrue()->and($r['emitido'])->toBeFalse()
        ->and($r['linha_digitavel'])->toBe('07790001161234567890')
        ->and(count($this->pedidos))->toBe(0)
        ->and(($this->cobrancas)($peloTitulo))->toHaveCount(0);

    // Cancelada a do título, a fatura emite a dela: uma viva por dívida.
    DB::table('cobrancas')->where('id', $c)->update(['status' => 'cancelada']);
    expect(app(BoletoDaFatura::class)->emitir($this->b98, $peloTitulo)['emitido'])->toBeTrue()
        ->and(count($this->pedidos))->toBe(1);

    $viva = app(CobrancaVivaDaDivida::class);
    expect($viva->comOutroNome($this->b98, 'fin_titulo', $titulo)?->origem_type)->toBe('invoice')
        ->and($viva->comOutroNome($this->b99, 'fin_titulo', $titulo))->toBeNull();
    Carbon::setTestNow();
});

it('UC-RBFAT-32 [V0] venda e título: a venda inteira conflita com a parcela; parcelas entre si e dívidas sem par, não', function () {
    $venda = 990000 + random_int(1, 8999);
    $p1 = rb03Titulo($this, $this->b98, 'venda', $venda);
    DB::table('fin_titulos')->where('id', $p1)->update(['parcela_numero' => 1, 'parcela_total' => 2]);
    $p2 = rb03Titulo($this, $this->b98, 'venda', $venda);
    DB::table('fin_titulos')->where('id', $p2)->update(['parcela_numero' => 2, 'parcela_total' => 2]);
    $avulso = rb03Titulo($this, $this->b98, 'manual', $venda);
    $viva = app(CobrancaVivaDaDivida::class);

    $c = ($this->cobranca)($this->b98, 0);
    DB::table('cobrancas')->where('id', $c)->update(['origem_type' => 'fin_titulo', 'origem_id' => $p1]);
    expect($viva->comOutroNome($this->b98, 'sale', $venda)?->id)->toBe($c)
        ->and($viva->comOutroNome($this->b98, 'fin_titulo', $p2))->toBeNull();

    DB::table('cobrancas')->where('id', $c)->update(['origem_type' => 'sale', 'origem_id' => $venda]);
    expect($viva->comOutroNome($this->b98, 'fin_titulo', $p2)?->id)->toBe($c)
        ->and($viva->comOutroNome($this->b98, 'fin_titulo', $avulso))->toBeNull()
        ->and($viva->comOutroNome($this->b98, 'invoice', $venda))->toBeNull();

    // Paga ou cancelada não segura: não é uma cobrança que o cliente ainda possa pagar.
    DB::table('cobrancas')->where('id', $c)->update(['status' => 'paga']);
    expect($viva->comOutroNome($this->b98, 'fin_titulo', $p2))->toBeNull();
});

it('UC-RBFAT-33 [V0] boleto sem a quitação ligada não emite nada; a fatura vencida há poucos dias sai com vencimento de hoje', function () {
    Carbon::setTestNow('2031-03-17 05:00:00');
    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$this->b98], 'recurringbilling.marcar_fatura_paga_por_cobranca' => false]);
    $vencida = rb03DeAssinatura($this, $this->b98, '2031-03-15');
    DB::table('rb_invoices')->where('id', $vencida)->update(['status' => 'overdue']);

    Artisan::call('rb:emitir-boletos');
    expect(app(BoletoDaFatura::class)->habilitado())->toBeFalse()
        ->and(count($this->capturado))->toBe(0);

    config(['recurringbilling.marcar_fatura_paga_por_cobranca' => true]);
    Artisan::call('rb:emitir-boletos');
    expect(array_map(fn ($i) => $i->origemId, $this->capturado->getArrayCopy()))->toBe([$vencida])
        ->and($this->capturado[0]->vencimento->format('Y-m-d'))->toBe('2031-03-17')
        ->and($this->capturado[0]->valorCentavos)->toBe(149 * 100 + 90);
    Carbon::setTestNow();
});

it('UC-RBFAT-33 [V0] com o boleto automático, a fatura nasce 5 dias antes mesmo sem a régua; fora da lista, no dia', function () {
    Carbon::setTestNow('2031-04-15 03:00:00');
    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$this->b98]]);
    DB::table('rb_subscriptions')->whereIn('business_id', [$this->b98, $this->b99])->update(['status' => 'paused']);
    $sub = fn (int $biz, string $vence) => (int) DB::table('rb_invoices')->where('id', rb03DeAssinatura($this, $biz, '2031-03-20', ['next_due_date' => $vence]))->value('subscription_id');
    [$cinco, $seis, $vizinha] = [$sub($this->b98, '2031-04-20'), $sub($this->b98, '2031-04-21'), $sub($this->b99, '2031-04-20')];
    $novas = fn (int $s) => DB::table('rb_invoices')->where('subscription_id', $s)->where('vencimento', '>', '2031-04-01')->pluck('vencimento')->map(fn ($d) => substr((string) $d, 0, 10))->all();

    Artisan::call('rb:generate-invoices', ['--business' => (string) $this->b98]);
    Artisan::call('rb:generate-invoices', ['--business' => (string) $this->b99]);

    expect($novas($cinco))->toBe(['2031-04-20'])
        ->and($novas($seis))->toBe([])
        ->and($novas($vizinha))->toBe([]);
    Carbon::setTestNow();
});

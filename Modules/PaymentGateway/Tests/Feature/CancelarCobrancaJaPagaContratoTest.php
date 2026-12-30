<?php

declare(strict_types=1);

use App\Contracts\Cobranca\CobrancaDoApp;
use App\Contracts\Cobranca\FalhaCobranca;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Modules\RecurringBilling\Services\CobrancaNoGateway;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-116 · cobrança que o cliente já pagou não é cancelada.
 *
 * Âncora: resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COB-27..31). O banco é simulado por HTTP;
 * nada é chamado de verdade. Tenant 98 (ADR 0358). NUNCA biz=1 nem biz=4.
 *
 * @covers-us US-FIN-116
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer schema MySQL (ADR 0358).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    session(['business.id' => $this->biz]);
    config(['paymentgateway.lancar_pagamento_na_venda' => true, 'app.saas_owner_business_id' => 1]);

    // O que o banco sabe agora, e o que acontece no meio do pedido de cancelamento.
    $this->banco = (object) ['situacao' => 'aberta', 'consulta' => 200, 'cancelamento' => 200, 'noMeio' => null];
    $this->pedidos = new ArrayObject();
    Http::fake(function (Request $r) {
        if (str_contains($r->url(), '/oauth/')) {
            return Http::response(['access_token' => 'tk', 'expires_in' => 3600], 200);
        }
        $cancela = $r->method() === 'DELETE' || str_ends_with($r->url(), '/cancelar');
        $this->pedidos[] = $cancela ? 'cancelar' : 'consultar';
        if ($cancela) {
            ($this->banco->noMeio ?? fn () => null)();

            return Http::response(['title' => 'x'], $this->banco->cancelamento);
        }
        [$inter, $pagarme] = ['aberta' => ['A_RECEBER', 'pending'], 'paga' => ['RECEBIDO', 'paid'], 'cancelada' => ['CANCELADO', 'canceled']][$this->banco->situacao];

        return Http::response(['cobranca' => ['situacao' => $inter], 'status' => $pagarme, 'paid_amount' => 1000], $this->banco->consulta);
    });

    $this->cobranca = function (string $banco = 'pagarme', array $mais = []): Cobranca {
        $cred = PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => $banco, 'ambiente' => 'sandbox',
            'ativo' => true, 'nome_display' => 'Banco simulado', 'config_json' => ['secret_key' => 'x', 'client_id' => 'x', 'client_secret' => 'x']]);

        return Cobranca::query()->create($mais + ['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'tipo' => 'boleto',
            'status' => 'emitida', 'valor_centavos' => 1000, 'vencimento' => now()->addDays(3)->toDateString(), 'descricao' => 'Cancelar',
            'idempotency_key' => (string) Str::uuid(), 'gateway_external_id' => 'ext-'.uniqid()]);
    };
    $this->status = fn (Cobranca $c) => DB::table('cobrancas')->where('id', $c->id)->value('status');
});

it('UC-COB-27 paga no banco: o cancelamento é recusado sem nenhum pedido de cancelar', function (string $banco) {
    $c = ($this->cobranca)($banco);
    $this->banco->situacao = 'paga';

    expect(fn () => app(PaymentGatewayContract::class)->cancelar($c, 'desistiu'))->toThrow(CobrancaJaPagaException::class, 'já pagou');
    expect($this->pedidos->getArrayCopy())->toBe(['consultar'])->and(($this->status)($c))->toBe('emitida');
})->with(['pagarme', 'inter']);

it('UC-COB-27 em aberto no banco: cancela lá e grava aqui', function (string $banco) {
    $c = ($this->cobranca)($banco);

    app(PaymentGatewayContract::class)->cancelar($c, 'desistiu');

    expect($this->pedidos->getArrayCopy())->toBe(['consultar', 'cancelar'])->and(($this->status)($c))->toBe('cancelada');
})->with(['pagarme', 'inter']);

it('UC-COB-27 vale pela referência também, sem a linha da cobrança (documento da venda e mensalidade)', function () {
    $c = ($this->cobranca)();
    $this->banco->situacao = 'paga';

    expect(fn () => app(CobrancaNoGateway::class)->cancelar($this->biz, 'pagarme', (string) $c->gateway_external_id, 'x'))
        ->toThrow(CobrancaJaPagaException::class);
    expect($this->pedidos->getArrayCopy())->toBe(['consultar']);
});

it('UC-COB-28 o banco não respondeu à pergunta: não cancela', function () {
    $c = ($this->cobranca)();
    $this->banco->consulta = 503;

    expect(fn () => app(PaymentGatewayContract::class)->cancelar($c, 'x'))->toThrow(GatewayUnavailableException::class);
    expect($this->pedidos->getArrayCopy())->not->toContain('cancelar')->and(($this->status)($c))->toBe('emitida');
});

it('UC-COB-28 já cancelada no banco: só grava aqui', function () {
    $c = ($this->cobranca)();
    $this->banco->situacao = 'cancelada';

    app(PaymentGatewayContract::class)->cancelar($c, 'x');

    expect($this->pedidos->getArrayCopy())->toBe(['consultar'])->and(($this->status)($c))->toBe('cancelada');
});

/** Venda de 100,00 cancelada pelo caminho de verdade, com o cliente que já pagou a cobrança e o aviso ainda por chegar. */
function ccpVendaCancelada(object $t, string $origem): array
{
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $t->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1,
        'invoice_no' => 'CCP-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => '100.00', 'final_total' => '100.00',
        'created_by' => DB::table('users')->where('business_id', $t->biz)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $titulo = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $t->biz, 'numero' => 'CCP-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 100,
        'valor_aberto' => 100, 'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(3)->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'venda', 'origem_id' => $venda, 'created_by' => DB::table('users')->where('business_id', $t->biz)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $c = ($t->cobranca)('inter', ['valor_centavos' => 10000, 'origem_type' => $origem, 'origem_id' => $origem === 'sale' ? $venda : $titulo]);
    \Illuminate\Support\Facades\Bus::fake([CancelarCobrancasDaVendaJob::class]);
    DB::transaction(fn () => app(\App\Services\Sells\CancelamentoDaVenda::class)->aplicar($t->biz, $venda, 'cliente desistiu'));

    return [$venda, $c];
}

it('UC-COB-31 o aviso de pagamento chega depois de a venda ser cancelada: nada entra na venda, vira pendência e alerta, uma vez', function (string $origem, string $status, string $motivo) {
    [$venda, $c] = ccpVendaCancelada($this, $origem);
    $c->update(['status' => $status]);
    $aviso = fn () => app(ReconciliarCobrancaService::class)->marcarPaga(Cobranca::query()->findOrFail($c->id), $this->biz, 10000, new DateTimeImmutable(), 'boleto');
    $aviso();
    $aviso();

    $v = DB::table('transactions')->where('id', $venda)->first(['status', 'payment_status']);
    $p = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('cobranca_id', $c->id)->get();
    $alerta = DB::table('mcp_alertas_eventos')->where('chave_idempotencia', CancelarCobrancasDaVendaJob::TIPO_ALERTA.":{$this->biz}:{$venda}")->get();
    expect($v->status)->toBe('cancelled')->and($v->payment_status)->toBe('due')
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda)->count())->toBe(0)
        ->and($p)->toHaveCount(1)->and($p[0]->motivo)->toBe($motivo)->and((float) $p[0]->valor_pago)->toBe(100.0)->and($p[0]->status)->toBe('pendente')
        ->and($alerta)->toHaveCount(1)->and($alerta[0]->titulo)->toBe('Venda cancelada recebeu pagamento')->and((int) $alerta[0]->business_id)->toBe($this->biz);
})->with([
    'cobrança da venda' => ['sale', 'emitida', 'venda_cancelada'],
    'cobrança da conta' => ['fin_titulo', 'emitida', 'titulo_cancelado'],
    'cobrança já cancelada aqui' => ['sale', 'cancelada', 'cobranca_cancelada'],
]);

it('UC-COB-31 venda viva segue recebendo, sem pendência nem alerta', function () {
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1,
        'invoice_no' => 'CCP-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => '100.00', 'final_total' => '100.00',
        'created_by' => DB::table('users')->where('business_id', $this->biz)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->cobranca)('inter', ['valor_centavos' => 10000, 'origem_type' => 'sale', 'origem_id' => $venda]);
    session()->forget('business'); // o aviso chega pela fila, sem sessão
    app(ReconciliarCobrancaService::class)->marcarPaga($c, $this->biz, 10000, new DateTimeImmutable(), 'boleto');

    expect(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid')
        ->and(DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $c->id)->count())->toBe(0)
        ->and(DB::table('mcp_alertas_eventos')->where('chave_idempotencia', CancelarCobrancasDaVendaJob::TIPO_ALERTA.":{$this->biz}:{$venda}")->count())->toBe(0);
});

it('UC-COB-29 o aviso de pagamento chega durante o pedido: a cobrança continua paga', function () {
    $c = ($this->cobranca)();
    $this->banco->noMeio = fn () => app(ReconciliarCobrancaService::class)
        ->marcarPaga(Cobranca::query()->findOrFail($c->id), $this->biz, 1000, new DateTimeImmutable('2026-12-30'), 'boleto');

    expect(fn () => app(PaymentGatewayContract::class)->cancelar($c, 'x'))->toThrow(CobrancaJaPagaException::class);

    $linha = DB::table('cobrancas')->where('id', $c->id)->first();
    expect($linha->status)->toBe('paga')->and((int) $linha->valor_pago_centavos)->toBe(1000)->and($c->status)->toBe('paga');
});

it('UC-COB-30 o banco recusa porque o cliente pagou naquele instante: a resposta diz que foi paga', function () {
    $c = ($this->cobranca)('inter');
    $this->banco->cancelamento = 400;
    $this->banco->noMeio = fn () => $this->banco->situacao = 'paga';

    expect(fn () => app(CobrancaDoApp::class)->cancelar($this->biz, (int) $c->id, 'x'))
        ->toThrow(fn (FalhaCobranca $e) => expect($e->codigo)->toBe('nao_cancelavel'));
});

it('UC-COB-28 o banco caiu no cancelamento e na segunda pergunta: vale o erro do cancelamento', function () {
    $c = ($this->cobranca)();
    $this->banco->cancelamento = 502;
    $this->banco->noMeio = fn () => $this->banco->consulta = 503;

    expect(fn () => app(PaymentGatewayContract::class)->cancelar($c, 'x'))->toThrow(GatewayUnavailableException::class, 'cancelar falhou (502)');
    expect(($this->status)($c))->toBe('emitida');
});

it('UC-COB-30 no aplicativo: paga responde 409; recusa e falta de resposta têm textos diferentes', function (array $banco, int $http, string $texto) {
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $mu = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $perm) => $perm === 'financeiro_module');
    app()->instance(\App\Utils\ModuleUtil::class, $mu);
    $u = User::findOrFail(DB::table('users')->insertGetId(['first_name' => 'Cancela', 'username' => 'app_canc_'.uniqid(), 'password' => 'x',
        'business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()]));
    foreach (['financeiro.access', 'financeiro.cobranca.cancelar'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        $u->givePermissionTo($p);
    }
    Passport::actingAs($u, [], 'api');
    $c = ($this->cobranca)('inter');
    foreach ($banco as $campo => $valor) {
        $this->banco->{$campo} = $valor;
    }

    $this->postJson("/api/app/pagamentos/{$c->id}/cancelar", ['motivo' => 'cliente desistiu'])
        ->assertStatus($http)->assertJsonPath('mensagem', $texto);

    expect(($this->status)($c))->toBe('emitida')
        ->and(DB::table('activity_log')->where('subject_type', Cobranca::class)->where('subject_id', $c->id)->where('description', 'cancelada')->count())->toBe(0);
})->with([
    'paga' => [['situacao' => 'paga'], 409, 'Cobrança já paga não pode ser cancelada.'],
    'recusada' => [['cancelamento' => 400], 503, 'O banco recusou o cancelamento. A cobrança continua valendo.'],
    'sem resposta' => [['cancelamento' => 500], 503, 'O banco não respondeu. Tente de novo em instantes.'],
]);

it('UC-COB-31 venda cancelada: a cobrança paga fica como está e a empresa é avisada; a outra cai', function () {
    $venda = 987654321;
    $paga = ($this->cobranca)('pagarme', ['origem_type' => 'sale', 'origem_id' => $venda]);
    $aberta = ($this->cobranca)('inter', ['origem_type' => 'sale', 'origem_id' => $venda]);
    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(['*/charges/*' => Http::response(['status' => 'paid', 'paid_amount' => 1000]), '*/oauth/*' => Http::response(['access_token' => 'tk']),
        '*' => Http::response(['cobranca' => ['situacao' => 'A_RECEBER']])]);
    $job = new CancelarCobrancasDaVendaJob($this->biz, $venda, 'desistiu');

    expect(fn () => $job->handle(app(PaymentGatewayContract::class)))->toThrow(RuntimeException::class, "#{$paga->id}: O cliente já pagou");
    expect(($this->status)($paga))->toBe('emitida')->and(($this->status)($aberta))->toBe('cancelada');
    Http::assertNotSent(fn (Request $r) => $r->method() === 'DELETE');
});

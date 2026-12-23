<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Http\Controllers\Webhooks\WebhookProcessor;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Webhook\CobrancaWebhookResolver;
use Tests\Support\WithSeededTenant;

/**
 * UC-COB-13 — o aviso do banco dá baixa sozinho, com o valor que o banco diz.
 *
 * Pedido [W] 2026-12-11 ("Sim, comece" a baixa automática; "deve criar os casos de uso e seus testes").
 * Antes: o aviso só era guardado; a baixa dependia do nome do evento (o do Inter não casava), de uma
 * chave desligada, e gravava o valor ORIGINAL. Agora o aviso faz o sistema perguntar ao banco.
 *
 * Valor (regra mestre — dupla prova): cobrança de 100,00 (10000 centavos); o banco diz que recebeu
 * 103,50 (10350, com juros). Caminho (a): a cobrança grava 10350. Caminho (b): o CobrancaPaga
 * disparado carrega os mesmos 10350. Os dois vêm da resposta do banco, nunca do valor original.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('gateway_webhook_events')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane do PaymentGateway.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }

    $this->cobranca = fn (int $biz, array $extra = []): Cobranca => Cobranca::withoutGlobalScopes()->findOrFail(
        DB::table('cobrancas')->insertGetId(array_merge([
            'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'emitida',
            'valor_centavos' => 10000, 'vencimento' => '2026-12-20', 'payer_name' => 'Pagador aviso',
            'origem_type' => 'avulsa', 'idempotency_key' => 'aviso-' . uniqid('', true),
            'created_at' => now(), 'updated_at' => now(),
        ], $extra))
    );

    $this->aviso = fn (int $biz, ?int $cobrancaId, string $evento = 'cobranca.paga'): GatewayWebhookEvent => GatewayWebhookEvent::withoutGlobalScopes()->create([
        'business_id' => $biz, 'gateway_key' => 'inter', 'evento' => $evento,
        'gateway_event_id' => 'evt-' . uniqid('', true), 'cobranca_id' => $cobrancaId,
        'payload' => ['codigoSolicitacao' => 'x'], 'signature_valid' => true,
    ]);

    // O banco: responde o status e o valor recebido. Conta quantas vezes foi consultado.
    $this->bancoDiz = function (?CobrancaStatus $resposta, ?\Throwable $erro = null): object {
        $banco = new class ($resposta, $erro) {
            public int $consultas = 0;

            public function __construct(public ?CobrancaStatus $resposta, public ?\Throwable $erro) {}
        };
        $mock = \Mockery::mock(PaymentGatewayContract::class);
        $mock->shouldReceive('consultar')->andReturnUsing(function () use ($banco) {
            $banco->consultas++;
            if ($banco->erro) {
                throw $banco->erro;
            }

            return $banco->resposta;
        });
        app()->instance(PaymentGatewayContract::class, $mock);

        return $banco;
    };

    $this->conferir = fn (int $biz, GatewayWebhookEvent $a) => app()->call([new ConferirCobrancaDoAvisoJob($biz, (int) $a->id), 'handle']);
});

afterEach(fn () => \Mockery::close());

it('UC-COB-13 · aviso de pago: o sistema pergunta ao banco e dá baixa com o valor e a data do banco', function () {
    Event::fake([CobrancaPaga::class]);
    $cob = ($this->cobranca)($this->biz);
    $aviso = ($this->aviso)($this->biz, $cob->id);
    $banco = ($this->bancoDiz)(new CobrancaStatus('paga', new \DateTimeImmutable('2026-12-10 14:30:00'), 10350, 'boleto'));

    ($this->conferir)($this->biz, $aviso);

    $cob->refresh();
    expect($banco->consultas)->toBe(1)
        ->and($cob->status)->toBe('paga')
        ->and((int) $cob->valor_pago_centavos)->toBe(10350)   // caminho (a): o que o banco recebeu, não os 10000
        ->and($cob->paga_em->format('Y-m-d H:i'))->toBe('2026-12-10 14:30')
        ->and($cob->forma_pagamento)->toBe('boleto')
        ->and($aviso->fresh()->processed_at)->not->toBeNull()
        ->and($aviso->fresh()->error_message)->toBeNull();
    // caminho (b): o evento que leva a baixa ao Financeiro/venda carrega o mesmo valor.
    Event::assertDispatchedTimes(CobrancaPaga::class, 1);
    Event::assertDispatched(CobrancaPaga::class, fn (CobrancaPaga $e) => $e->valorPagoCentavos === 10350 && $e->cobrancaId === (int) $cob->id);
});

it('UC-COB-13 · o nome do evento não decide: se o banco diz que ainda não pagou, nada muda', function () {
    Event::fake([CobrancaPaga::class]);
    $cob = ($this->cobranca)($this->biz);
    $aviso = ($this->aviso)($this->biz, $cob->id, 'PAYMENT_RECEIVED');
    ($this->bancoDiz)(new CobrancaStatus('emitida'));

    ($this->conferir)($this->biz, $aviso);

    expect($cob->fresh()->status)->toBe('emitida')
        ->and($cob->fresh()->valor_pago_centavos)->toBeNull()
        ->and($aviso->fresh()->error_message)->toBe('banco_diz_emitida');
    Event::assertNotDispatched(CobrancaPaga::class);
});

it('UC-COB-13 · cobrança já paga: não pergunta ao banco nem dá baixa de novo', function () {
    Event::fake([CobrancaPaga::class]);
    $banco = ($this->bancoDiz)(new CobrancaStatus('paga', new \DateTimeImmutable(), 99999, 'pix'));

    $cob = ($this->cobranca)($this->biz, ['status' => 'paga', 'valor_pago_centavos' => 10000]);
    ($this->conferir)($this->biz, ($this->aviso)($this->biz, $cob->id));

    expect($cob->fresh()->status)->toBe('paga')
        ->and((int) $cob->fresh()->valor_pago_centavos)->toBe(10000)
        ->and($banco->consultas)->toBe(0);
    Event::assertNotDispatched(CobrancaPaga::class);
});

it('UC-COB-22 · aviso de cobrança cancelada: se o banco diz paga, vira pendência; se não, nada muda', function () {
    Event::fake([CobrancaPaga::class]);
    $pendencias = fn (int $id) => DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $id)->get();

    // O aviso do próprio cancelamento: o banco confirma e nada acontece.
    $soCancelada = ($this->cobranca)($this->biz, ['status' => 'cancelada']);
    ($this->bancoDiz)(new CobrancaStatus('cancelada'));
    ($this->conferir)($this->biz, ($this->aviso)($this->biz, $soCancelada->id));
    expect($soCancelada->fresh()->status)->toBe('cancelada')
        ->and($pendencias((int) $soCancelada->id))->toHaveCount(0);

    // O cliente pagou o boleto que já estava cancelado aqui: 103,50, o que o banco recebeu.
    $paga = ($this->cobranca)($this->biz, ['status' => 'cancelada']);
    ($this->bancoDiz)(new CobrancaStatus('paga', new \DateTimeImmutable('2026-12-10 14:30:00'), 10350, 'boleto'));
    ($this->conferir)($this->biz, ($this->aviso)($this->biz, $paga->id));

    $pend = $pendencias((int) $paga->id);
    expect((int) $paga->fresh()->valor_pago_centavos)->toBe(10350)
        ->and($pend)->toHaveCount(1)
        ->and((int) $pend[0]->business_id)->toBe($this->biz)
        ->and($pend[0]->motivo)->toBe('cobranca_cancelada')
        ->and(number_format((float) $pend[0]->valor_pago, 2, '.', ''))->toBe('103.50');
    Event::assertNotDispatched(CobrancaPaga::class);
});

it('UC-COB-13 · banco fora do ar: a cobrança fica como estava e o aviso fica pendente para nova tentativa', function () {
    $cob = ($this->cobranca)($this->biz);
    $aviso = ($this->aviso)($this->biz, $cob->id);
    ($this->bancoDiz)(null, new \RuntimeException('timeout'));

    expect(fn () => ($this->conferir)($this->biz, $aviso))->toThrow(\RuntimeException::class);

    expect($cob->fresh()->status)->toBe('emitida')
        ->and($aviso->fresh()->processed_at)->toBeNull();
});

it('UC-COB-13 · [T0] aviso de outra empresa: a conferência da 98 não toca a cobrança da 99', function () {
    Event::fake([CobrancaPaga::class]);
    $daOutra = ($this->cobranca)($this->outra);
    $avisoDaOutra = ($this->aviso)($this->outra, $daOutra->id);
    $banco = ($this->bancoDiz)(new CobrancaStatus('paga', new \DateTimeImmutable(), 10000, 'boleto'));

    // O job chega com a empresa 98 e o id de um aviso da 99.
    ($this->conferir)($this->biz, $avisoDaOutra);

    expect($banco->consultas)->toBe(0)
        ->and($daOutra->fresh()->status)->toBe('emitida')
        ->and($avisoDaOutra->fresh()->processed_at)->toBeNull();
    Event::assertNotDispatched(CobrancaPaga::class);
});

it('UC-COB-13 · o aviso recebido dispara a conferência uma vez; o mesmo aviso reenviado não dispara de novo', function () {
    Queue::fake();
    $cob = ($this->cobranca)($this->biz);
    $resolver = \Mockery::mock(CobrancaWebhookResolver::class);
    $resolver->shouldReceive('resolve')->andReturn($cob);
    app()->instance(CobrancaWebhookResolver::class, $resolver);
    $cred = new PaymentGatewayCredential(['business_id' => $this->biz, 'gateway_key' => 'inter']);
    $cred->id = null; // sem FK: o aviso fica com payment_gateway_credential_id nulo

    $req = \Illuminate\Http\Request::create('/webhook', 'POST', ['codigoSolicitacao' => 'abc']);
    $processor = app(WebhookProcessor::class);
    $processor->handle('inter', $req, $this->biz, 'cobranca.paga', 'evt-fixo-' . $cob->id, true, $cred);
    $processor->handle('inter', $req, $this->biz, 'cobranca.paga', 'evt-fixo-' . $cob->id, true, $cred);
    // Assinatura inválida não dispara nada.
    $processor->handle('inter', $req, $this->biz, 'cobranca.paga', 'evt-invalido-' . $cob->id, false, $cred);

    Queue::assertPushed(ConferirCobrancaDoAvisoJob::class, 1);
    Queue::assertPushed(ConferirCobrancaDoAvisoJob::class, fn ($j) => $j->businessId === $this->biz);
});

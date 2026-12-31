<?php
// @covers-us US-PG-003

declare(strict_types=1);

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Jobs\ProcessarWebhookPixInterJob;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;
use Tests\Support\WithSeededTenant;

/**
 * O aviso de Pix do banco, da rota até a venda: repetido no mesmo instante, em dobro e com falha no meio.
 *
 * ⚠️ Eixo VALOR (regra mestre). Conta à mão, empresa fictícia 98: venda de 100,00 e cobranças de 100,00 dela.
 *
 * Processos de verdade, cada um com a sua conexão: sem DatabaseTransactions, e o `afterEach` apaga o que nasceu aqui.
 * O trabalho da fila roda no próprio processo, com as tentativas que o worker faria. Nada sai para a internet.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('inter_webhook_log') || ! Schema::hasTable('fin_pagamentos_sem_destino') || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requer MySQL ou MariaDB com o PaymentGateway e o Financeiro migrados, e a extensão pcntl.');
    }
    Http::preventStrayRequests();
    config(['app.saas_owner_business_id' => 1, 'paymentgateway.lancar_pagamento_na_venda' => true]);
    $this->biz = (int) $this->seededTenant()->id;
    $this->gravados = new DadosGravados();
    $autor = EstoqueFixture::userId($this->biz);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Pix', 'mobile' => '', 'contact_id' => 'PIX-'.uniqid(),
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $this->venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato,
        'invoice_no' => 'PIX-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => '100.00', 'final_total' => '100.00', 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $this->titulo = (int) app(TituloAutoService::class)->sincronizarDeVenda(Transaction::withoutGlobalScopes()->findOrFail($this->venda))?->getKey();
    $this->cred = (int) PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox', 'ativo' => true, 'nome_display' => 'Inter de mentira',
        'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake', 'webhook_secret' => 'fake']])->id;
    $this->cobranca = function () use ($contato): array {
        $txid = 'tx'.bin2hex(random_bytes(8));
        $id = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'payment_gateway_credential_id' => $this->cred, 'gateway_external_id' => $txid, 'tipo' => 'pix_cob', 'status' => 'emitida',
            'valor_centavos' => 10000, 'vencimento' => now()->toDateString(), 'contact_id' => $contato, 'descricao' => 'Pix de mentira', 'origem_type' => 'sale', 'origem_id' => $this->venda,
            'idempotency_key' => uniqid('pix-', true), 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $txid];
    };
    /** O banco avisa. @return array{0: int, 1: array<string, mixed>, 2: list<ProcessarWebhookPixInterJob>} situação, resposta e o que foi para a fila */
    $this->avisar = function (string $txid): array {
        Queue::fake();
        $corpo = (string) json_encode(['pix' => [['txid' => $txid, 'endToEndId' => 'E'.$txid, 'valor' => '100.00', 'horario' => now()->toIso8601String()]]]);
        $r = $this->call('POST', "/webhooks/inter/{$this->cred}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_INTER_SIGNATURE' => hash_hmac('sha256', $corpo, 'fake')], $corpo);

        return [$r->status(), (array) $r->json(), Queue::pushed(ProcessarWebhookPixInterJob::class)->values()->all()];
    };
    $this->tentar = fn (ProcessarWebhookPixInterJob $job) => $job->handle(app(ReconciliarCobrancaService::class));
    /** O worker: repete até o limite que o próprio trabalho declara. */
    $this->fila = function (array $trabalhos): void {
        foreach ($trabalhos as $job) {
            for ($n = 1; ; $n++) {
                try {
                    ($this->tentar)($job);
                    break;
                } catch (Throwable $e) {
                    if ($n >= $job->tries) {
                        throw $e;
                    }
                    usleep(50_000);
                }
            }
        }
    };
    /** O dinheiro na venda e na conta a receber dela. */
    $this->dinheiro = fn (): array => [
        'pagamentos' => DB::table('transaction_payments')->where('transaction_id', $this->venda)->count(),
        'na_venda' => (float) DB::table('transaction_payments')->where('transaction_id', $this->venda)->sum('amount'),
        'baixado' => (float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->titulo)->sum('valor_baixa'),
        'situacao' => (string) DB::table('transactions')->where('id', $this->venda)->value('payment_status'),
    ];
    $this->pagoUmaVez = ['pagamentos' => 1, 'na_venda' => 100.0, 'baixado' => 100.0, 'situacao' => 'paid'];
});

afterEach(function () {
    isset($this->gravados) && $this->gravados->apagar();
});

it('UC-COB-38 [V0] o mesmo aviso de Pix quatro vezes no mesmo instante, e mais uma depois: a venda recebe 100,00 uma vez', function () {
    expect($this->titulo)->toBeGreaterThan(0);
    [$cobranca, $txid] = ($this->cobranca)();

    $erros = TelasJuntas::abrir(4, function () use ($txid) {
        [$situacao, , $trabalhos] = ($this->avisar)($txid);
        $situacao === 200 || throw new RuntimeException("o banco ouviu {$situacao}");
        ($this->fila)($trabalhos);
    });
    [$situacao, $resposta, $trabalhos] = ($this->avisar)($txid);

    expect($erros)->toBe([])
        ->and([$situacao, $resposta['duplicated'] ?? null, $trabalhos])->toBe([200, 1, []])
        ->and(DB::table('inter_webhook_log')->where('payment_gateway_credential_id', $this->cred)->pluck('status')->all())->toBe(['processed'])
        ->and(DB::table('cobrancas')->where('id', $cobranca)->value('status'))->toBe('paga')
        ->and(($this->dinheiro)())->toBe($this->pagoUmaVez)
        ->and(DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cobranca)->count())->toBe(0);
});

it('UC-COB-39 [V0] duas cobranças da mesma venda pagas no mesmo instante: a venda recebe 100,00 e os outros 100,00 esperam decisão', function () {
    $cobrancas = [($this->cobranca)(), ($this->cobranca)()];

    $erros = TelasJuntas::abrir(2, fn (int $n) => ($this->fila)(($this->avisar)($cobrancas[$n - 1][1])[2]));

    $pendencias = DB::table('fin_pagamentos_sem_destino')->whereIn('cobranca_id', array_column($cobrancas, 0))->get();
    expect($erros)->toBe([])->and(($this->dinheiro)())->toBe($this->pagoUmaVez)
        ->and($pendencias)->toHaveCount(1)
        ->and([(float) $pendencias[0]->valor_pago, $pendencias[0]->status, (int) $pendencias[0]->business_id])->toBe([100.0, 'pendente', $this->biz])
        // Dois caminhos: o que o banco recebeu nas duas cobranças é o que entrou na venda mais a pendência.
        ->and((int) DB::table('cobrancas')->whereIn('id', array_column($cobrancas, 0))->where('status', 'paga')->sum('valor_pago_centavos'))->toBe(20000);
});

it('UC-COB-40 [V0] falha no meio da baixa: nada fica pela metade, e a nova tentativa da fila paga uma vez só', function () {
    [$cobranca, $txid] = ($this->cobranca)();
    $falhar = true;
    // Registrado depois dos listeners dos módulos: quando falha, o pagamento da venda já tinha sido gravado.
    Event::listen(CobrancaPaga::class, function () use (&$falhar) {
        if ($falhar) {
            throw new RuntimeException('queda simulada');
        }
    });
    $trabalhos = ($this->avisar)($txid)[2];
    expect($trabalhos)->toHaveCount(1)
        ->and(fn () => ($this->tentar)($trabalhos[0]))->toThrow(RuntimeException::class, 'queda simulada');
    expect(($this->dinheiro)())->toBe(['pagamentos' => 0, 'na_venda' => 0.0, 'baixado' => 0.0, 'situacao' => 'due'])
        ->and(DB::table('cobrancas')->where('id', $cobranca)->value('status'))->toBe('emitida');

    $falhar = false;
    expect(($this->avisar)($txid)[1]['duplicated'] ?? null)->toBe(1); // o banco reenviar não abre um segundo caminho
    ($this->tentar)($trabalhos[0]);
    ($this->tentar)($trabalhos[0]);

    expect(($this->dinheiro)())->toBe($this->pagoUmaVez)
        ->and(DB::table('inter_webhook_log')->where('payment_gateway_credential_id', $this->cred)->pluck('status')->all())->toBe(['processed']);
});

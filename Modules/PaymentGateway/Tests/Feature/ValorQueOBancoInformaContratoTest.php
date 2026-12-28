<?php

// @covers-us US-FIN-097

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as PedidoHttp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Services\CobrancaDoAppGateway;
use Modules\PaymentGateway\Services\Drivers\InterDriver;
use Modules\PaymentGateway\Tests\Support\CobrancaFicticia;

/**
 * US-FIN-097 — o que o banco responde vira o valor certo na conta: a taxa do intermediário não é dívida do
 * cliente, pagamento a menor não some, o Pix é perguntado na API de Pix e enquanto ainda pode ser pago.
 * Empresas 98 e 99, fictícias; todo pedido ao banco é falso.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    $this->f = new CobrancaFicticia($this);
});

/** @param Closure(PedidoHttp): mixed $resposta */
function vqbInter(Closure $resposta): void
{
    Http::fake(fn (PedidoHttp $r) => str_contains($r->url(), '/oauth/')
        ? Http::response(['access_token' => 'f', 'expires_in' => 3600], 200)
        : $resposta($r));
}

it('US-FIN-097 · Asaas: a taxa dele não fica em aberto na conta do cliente', function (float $valor, float $liquido, float $juros) {
    $cred = $this->f->credencial('asaas');
    $titulo = $this->f->titulo('100.00');
    $cob = $this->f->cobranca($cred, 'fin_titulo', $titulo, 10000, ['gateway_external_id' => 'pay_1']);
    Http::fake(['*' => Http::response(['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => $valor, 'netValue' => $liquido,
        'paymentDate' => '2031-06-15', 'billingType' => 'BOLETO'], 200)]);

    $avisar = fn (string $evento) => $this->postJson("/paymentgateway/webhooks/asaas/{$this->f->biz}",
        ['id' => $evento, 'event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1']], ['asaas-access-token' => 'tok'])->assertOk();
    $avisar('evt_1');
    $avisar('evt_2'); // segundo aviso do mesmo pagamento

    // À mão: pagou o valor cheio (100,00, ou 102,30 com juros); a taxa de 1,99 é despesa da empresa.
    expect($cob->fresh()->status)->toBe('paga')
        ->and($this->f->conta($titulo)->status)->toBe('quitado')
        ->and((float) $this->f->conta($titulo)->valor_aberto)->toBe(0.0)
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('juros'))->toBe($juros)
        // Segundo caminho: o recebido pela soma das baixas é o que o cliente pagou.
        ->and($this->f->recebido([$titulo]))->toBe($valor);
})->with(['em dia' => [100.00, 98.01, 0.0], 'com juros' => [102.30, 100.31, 2.3]]);

it('US-FIN-097 · Pagar.me: boleto pago a menor entra pelo que entrou, e o resto segue em aberto', function () {
    $cred = $this->f->credencial('pagarme');
    $titulo = $this->f->titulo('100.00');
    $cob = $this->f->cobranca($cred, 'fin_titulo', $titulo, 10000, ['gateway_external_id' => 'ch_1']);
    $pago = null;
    Http::fake(function () use (&$pago) {
        return Http::response(['id' => 'ch_1', 'status' => 'underpaid', 'paid_at' => '2031-06-15T10:00:00Z', 'payment_method' => 'boleto']
            + ($pago === null ? [] : ['paid_amount' => $pago]), 200);
    });
    $avisar = function (string $id) {
        $corpo = (string) json_encode(['id' => $id, 'type' => 'charge.underpaid', 'data' => ['id' => 'ch_1']]);
        $this->call('POST', "/paymentgateway/webhooks/pagarme/{$this->f->biz}", [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $corpo, 'seg')], $corpo)->assertOk();
    };

    // Sem o valor recebido não se inventa pagamento: a cobrança segue aberta.
    $avisar('hook_0');
    expect($cob->fresh()->status)->toBe('emitida')->and($this->f->recebido([$titulo]))->toBe(0.0);

    // À mão: 100,00 − 60,00 = 40,00 em aberto.
    $pago = 6000;
    $avisar('hook_1');
    $avisar('hook_2');
    expect($cob->fresh()->status)->toBe('paga')
        ->and((float) $this->f->conta($titulo)->valor_aberto)->toBe(40.0)
        ->and($this->f->recebido([$titulo]))->toBe(60.0);
});

it('US-FIN-097 · Inter: conferir um Pix pergunta na API de Pix; o boleto segue na de boleto', function (string $tipo, string $caminho) {
    $cred = $this->f->credencial('inter');
    $titulo = $this->f->titulo('100.00');
    $cob = $this->f->cobranca($cred, 'fin_titulo', $titulo, 10000, ['tipo' => $tipo, 'gateway_external_id' => 'codigo1']);
    vqbInter(fn (PedidoHttp $r) => match (true) {
        ! str_contains($r->url(), $caminho) => Http::response(['title' => 'nao encontrada'], 404),
        $tipo === 'boleto' => Http::response(['cobranca' => ['situacao' => 'RECEBIDO', 'valorTotalRecebido' => '100.00', 'dataSituacao' => '2031-06-15']], 200),
        default => Http::response(['status' => 'CONCLUIDA', 'pix' => [['valor' => '100.00', 'horario' => '2031-06-15T10:00:00Z']]], 200),
    });

    app(CobrancaDoAppGateway::class)->consultar($this->f->biz, (int) $cob->id);

    expect($cob->fresh()->status)->toBe('paga')
        ->and($cob->fresh()->forma_pagamento)->toBe($tipo === 'boleto' ? 'boleto' : 'pix')
        ->and($this->f->conta($titulo)->status)->toBe('quitado');
})->with([
    'pix com vencimento' => ['pix_cobv', '/pix/v2/cobv/codigo1'],
    'pix imediato' => ['pix_cob', '/pix/v2/cob/codigo1'],
    'boleto' => ['boleto', '/cobranca/v3/cobrancas/codigo1'],
]);

it('US-FIN-097 · Inter: a conferência automática acha o Pix enquanto ele ainda pode ser pago', function (string $tipo, int $diasDeEmitido, string $vence, string $status, bool $acha) {
    $cred = $this->f->credencial('inter');
    $titulo = $this->f->titulo('100.00');
    $cob = $this->f->cobranca($cred, 'fin_titulo', $titulo, 10000, ['tipo' => $tipo, 'gateway_external_id' => 'txid1',
        'status' => $status, 'vencimento' => $vence, 'created_at' => now()->subDays($diasDeEmitido)]);
    vqbInter(fn () => Http::response(['status' => 'CONCLUIDA', 'pix' => [['valor' => '100.00', 'horario' => '2031-06-15T08:00:00Z']]], 200));

    // A simulação mostra o que baixaria e não grava nada.
    Artisan::call('paymentgateway:inter-reconcile-pix', ['--business' => $this->f->biz, '--dry-run' => true]);
    expect(str_contains(Artisan::output(), 'WOULD marcar paga'))->toBe($acha)->and($cob->fresh()->status)->toBe($status);

    Artisan::call('paymentgateway:inter-reconcile-pix', ['--business' => $this->f->biz]);
    expect($cob->fresh()->status)->toBe($acha ? 'paga' : $status)
        ->and($this->f->recebido([$titulo]))->toBe($acha ? 100.0 : 0.0);
})->with([
    // Hoje é 15/06. O banco aceita o Pix com vencimento até 30 dias depois dele; mais 7 de folga dá 09/05.
    'emitido há 8 dias, vence dia 25' => ['pix_cobv', 8, '2031-06-25', 'emitida', true],
    'emitido há 60 dias, venceu há 29' => ['pix_cobv', 60, '2031-05-17', 'emitida', true],
    'o banco já marcou vencida' => ['pix_cobv', 60, '2031-06-10', 'vencida', true],
    'fora do prazo do banco' => ['pix_cobv', 90, '2031-05-08', 'emitida', false],
    'imediato antigo já expirou' => ['pix_cob', 8, '2031-06-07', 'emitida', false],
]);

it('US-FIN-097 · Inter: com mais Pix que o limite da rodada, todos são perguntados em rodadas seguidas', function () {
    $cred = $this->f->credencial('inter');
    foreach (['a', 'b', 'c'] as $txid) {
        $this->f->cobranca($cred, null, null, 10000, ['tipo' => 'pix_cobv', 'gateway_external_id' => $txid, 'vencimento' => '2031-06-25']);
    }
    $perguntados = [];
    vqbInter(function (PedidoHttp $r) use (&$perguntados) {
        $perguntados[] = basename($r->url());

        return Http::response(['status' => 'ATIVA'], 200);
    });
    foreach ([0, 10, 20] as $minutos) {
        $this->travelTo('2031-06-15 09:00:00');
        $this->travel($minutos)->minutes();
        Artisan::call('paymentgateway:inter-reconcile-pix', ['--business' => $this->f->biz, '--limit' => 1]);
    }
    sort($perguntados);
    expect($perguntados)->toBe(['a', 'b', 'c']);
});

it('US-FIN-097 · Inter: devolver o Pix inteiro pede ao banco o que o cliente pagou', function (?int $pedido, ?int $pago, string $esperado) {
    $cred = $this->f->credencial('inter');
    $cob = $this->f->cobranca($cred, null, null, 10000, ['tipo' => 'pix_cob', 'status' => 'paga', 'valor_pago_centavos' => $pago]);
    $corpo = null;
    vqbInter(function (PedidoHttp $r) use (&$corpo) {
        $corpo = $r->data();

        return Http::response(['status' => 'EM_PROCESSAMENTO'], 201);
    });

    app(InterDriver::class)->refund($cob, $cred, $pedido, 'Devolução');
    expect($corpo['valor'])->toBe($esperado);

    // Sem valor nenhum conhecido, recusa em vez de mandar 0,00.
    expect(fn () => app(InterDriver::class)->refund((object) ['tipo' => 'pix_cob', 'gateway_external_id' => 'x'], $cred, null, ''))
        ->toThrow(InvalidPayerException::class);
})->with([
    'inteira, paga com juros' => [null, 10230, '102.30'],
    'inteira, sem valor pago gravado' => [null, null, '100.00'],
    'em parte' => [2550, 10000, '25.50'],
]);

/** Retorno 400 do exemplo da biblioteca com nosso número e valor recebido trocados. */
function vqbRetorno(string $nosso, int $centavos): string
{
    $l = preg_split('/\r\n|\r|\n/', (string) file_get_contents(base_path('lib-custom/laravel-boleto/exemplos/arquivos/bradesco.ret')));
    $d = substr_replace($l[1], str_pad($nosso, 12, '0', STR_PAD_LEFT), 70, 12);
    $d = substr_replace($d, '06', 108, 2);
    $l[1] = substr_replace($d, str_pad((string) $centavos, 13, '0', STR_PAD_LEFT), 253, 13);

    return implode("\n", array_filter($l, fn ($x) => $x !== ''));
}

it('US-FIN-097 · retorno do banco importado de novo não baixa em dobro, nem com outro nome, nem na empresa vizinha', function () {
    Storage::fake('local');
    $nosso = ['gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011'];
    $cred = $this->f->credencial('bradesco_cnab');
    $daVizinha = $this->f->cobranca($this->f->credencial('bradesco_cnab', $this->f->vizinha), null, null, 10000,
        $nosso + ['business_id' => $this->f->vizinha, 'contact_id' => null]);
    $titulo = $this->f->titulo('100.00');
    $cob = $this->f->cobranca($cred, 'fin_titulo', $titulo, 10000, $nosso);

    foreach (['r.ret', 'r.ret', 'outro.ret'] as $nome) {
        Storage::disk('local')->put("cnab/{$nome}", vqbRetorno('11', 10000));
        app()->call([new CnabRetornoProcessor((int) $cred->id, "cnab/{$nome}"), 'handle']);
    }

    expect($cob->fresh()->status)->toBe('paga')
        ->and($this->f->conta($titulo)->status)->toBe('quitado')
        ->and($this->f->recebido([$titulo]))->toBe(100.0)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->count())->toBe(1)
        ->and($daVizinha->fresh()->status)->toBe('emitida');
});

it('US-FIN-097 · painel de cobrança: quantidades e somas de paga, aberta, vencida, a vencer e em atraso', function () {
    DB::table('cobrancas')->where('business_id', $this->f->biz)->delete();
    $cred = $this->f->credencial('inter');
    $nova = fn (int $centavos, string $status, string $vence, array $x = []) => $this->f->cobranca($cred, null, null, $centavos, ['status' => $status, 'vencimento' => $vence] + $x);
    $nova(10000, 'paga', '2031-06-10', ['paga_em' => '2031-06-12 10:00:00']);
    $nova(5050, 'paga', '2031-06-01', ['paga_em' => '2031-06-30 23:00:00']);
    $nova(7000, 'paga', '2031-05-20', ['paga_em' => '2031-05-31 23:00:00']); // mês passado: fora
    $nova(20000, 'emitida', '2031-06-17'); // vence em 2 dias
    $nova(3000, 'emitida', '2031-06-13');  // venceu há 2 dias: ainda é cobrança aberta
    $nova(4000, 'emitida', '2031-06-01');  // venceu há 14 dias: conta como vencida
    $nova(1500, 'vencida', '2031-06-09');
    $nova(9900, 'cancelada', '2031-06-12');
    $nova(8800, 'erro', '2031-06-12');
    $this->f->cobranca($cred, null, null, 77700, ['business_id' => $this->f->vizinha, 'contact_id' => null]);

    // À mão: pago 100,00 + 50,50 = 150,50; aberto 200,00 + 30,00 = 230,00; vencido 40,00 + 15,00 = 55,00.
    $this->actingAs($this->f->pessoa)->withSession($this->f->sessao())->get('/financeiro/cobranca')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $d) => $d
            ->where('kpis.pago_mes', ['qtd' => 2, 'valor' => 150.5])
            ->where('kpis.aberto', ['qtd' => 2, 'valor' => 230])
            ->where('kpis.vencido', ['qtd' => 2, 'valor' => 55])
            ->where('funil.lembrete.qtd', 1)
            ->where('funil.cobranca_ativa.qtd', 1)
            ->where('funil.vencido_5d', ['qtd' => 2, 'valor' => 55])
            // Segundo caminho: a lista da tela tem as nove da empresa e nenhuma da vizinha.
            ->has('cobrancas', 9)));
});

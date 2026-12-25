<?php

declare(strict_types=1);

use App\Http\Controllers\SellPosController;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;

uses(CenarioDoDinheiro::class);

/**
 * UC-SH-23 — o cliente abre o link em duas telas e paga nas duas: o cartão é cobrado uma vez. Processos de verdade, com
 * os dados gravados na empresa fictícia; o `afterEach` apaga tudo. A operadora de cartão é um dublê que só anota.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Precisa do MySQL com o schema (ADR 0358) e da extensão pcntl.');
    }
    $this->gravados = new DadosGravados();
    $this->biz = (int) $this->seededTenant()->id;
    $this->eram = (array) DB::table('business')->where('id', $this->biz)->first(['pos_settings', 'date_format', 'time_format', 'currency_id']);
    $this->moedaEra = (array) DB::table('currencies')->where('id', $this->eram['currency_id'])->first(['thousand_separator', 'decimal_separator']);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste'])]);
    $this->autor = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');
    $this->local = EstoqueFixture::locationId($this->biz, '-LNK-'.uniqid());
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente das Duas Telas', 'mobile' => '0',
        'contact_id' => 'LNK'.uniqid(), 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
    $this->cobrancas = sys_get_temp_dir().'/cobrancas'.uniqid();
    touch($this->cobrancas);
});

afterEach(function () {
    if (isset($this->gravados)) {
        DB::table('business')->where('id', $this->biz)->update($this->eram);
        DB::table('currencies')->where('id', $this->eram['currency_id'])->update($this->moedaEra);
        $this->gravados->apagar();
        unlink($this->cobrancas);
    }
});

it('UC-SH-23 [V0] · três envios do link no mesmo instante cobram o cartão uma vez e gravam um pagamento', function () {
    $token = app(Util::class)->generateToken();
    $venda = \App\Transaction::create(['business_id' => $this->biz, 'location_id' => $this->local, 'contact_id' => $this->cliente, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'invoice_no' => 'LNK-'.substr(uniqid(), -8), 'transaction_date' => now()->toDateTimeString(), 'total_before_tax' => 60, 'final_total' => 60,
        'created_by' => $this->autor, 'invoice_token' => $token]);

    $erros = TelasJuntas::abrir(3, function (int $n) use ($token) {
        $cartao = Mockery::mock(SellPosController::class, array_map(app(...), array_map(
            fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(SellPosController::class, '__construct'))->getParameters()
        )))->makePartial();
        $cartao->shouldReceive('pay_stripe')->andReturnUsing(function ($t, $valor) use ($n) {
            file_put_contents($this->cobrancas, $valor.PHP_EOL, FILE_APPEND | LOCK_EX);
            usleep(300000); // a operadora demora; as outras telas chegam neste meio-tempo

            return 'ch_teste'.$n;
        });
        app()->instance(SellPosController::class, $cartao);
        $this->post('/confirm-payment/'.$token, ['gateway' => 'stripe', 'stripeToken' => 'tela'.$n])->assertRedirect(route('invoice_payment', ['token' => $token]));
    });

    expect($erros)->toBe([])
        ->and(file($this->cobrancas, FILE_IGNORE_NEW_LINES))->toBe(['60'])
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda->id)->pluck('amount')->map(fn ($v) => (float) $v)->all())->toBe([60.0])
        ->and(DB::table('transactions')->where('id', $venda->id)->value('payment_status'))->toBe('paid');
});

it('UC-SH-23 [V0] · enquanto a operadora responde, venda nova grava na hora, e quem recebe a mesma venda no Financeiro espera', function () {
    $this->prepararDinheiro();
    $token = app(Util::class)->generateToken();
    $venda = $this->transacao('sell', 60.0, ['invoice_token' => $token]);
    $titulo = (int) $this->tituloDe($venda)->id;
    $chave = 'NOVA-'.substr(uniqid(), -8);

    $erros = TelasJuntas::abrir(4, function (int $n) use ($token, $titulo, $chave) {
        if ($n === 1) {
            $cartao = Mockery::mock(SellPosController::class, array_map(app(...), array_map(
                fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(SellPosController::class, '__construct'))->getParameters()
            )))->makePartial();
            $cartao->shouldReceive('pay_stripe')->andReturnUsing(function ($t, $valor) {
                file_put_contents($this->cobrancas, $valor.PHP_EOL, FILE_APPEND | LOCK_EX);
                sleep(4); // a operadora demora

                return 'ch_lenta';
            });
            app()->instance(SellPosController::class, $cartao);
            $this->post('/confirm-payment/'.$token, ['gateway' => 'stripe', 'stripeToken' => 'lenta'])->assertSessionHas('status.success', 1);

            return;
        }
        for ($i = 0; filesize($this->cobrancas) === 0 && $i < 5000; $i++) {
            usleep(1000);
            clearstatcache();
        }
        $inicio = microtime(true);
        match ($n) {
            2 => $this->transacao('sell', 30.0, ['invoice_no' => $chave]),
            3 => $this->baixarTitulo($titulo),
            4 => $this->como()->post('/financeiro/unificado/bulk', ['action' => 'baixar', 'ids' => [$titulo]]),
        };
        $levou = microtime(true) - $inicio;
        if ($n === 2 ? $levou > 2.5 : $levou < 2) {
            throw new RuntimeException("tela {$n} levou ".round($levou, 1).' s');
        }
    });

    $nova = \App\Transaction::where('business_id', $this->biz)->where('invoice_no', $chave)->sole();
    expect($erros)->toBe([])
        ->and($this->tituloDe($nova))->not->toBeNull()
        ->and(file($this->cobrancas, FILE_IGNORE_NEW_LINES))->toBe(['60'])
        ->and($this->pago($venda))->toBe(60.0)
        ->and($this->familia($venda))->toBe(['aberto' => 0.0, 'baixado' => 60.0]);
});

it('UC-SH-24 [V0] · durante a cobrança do link, agrupar, renegociar e dar destino a um pagamento esperam, e a conta já paga é recusada', function (string $acao) {
    $this->prepararDinheiro();
    $token = app(Util::class)->generateToken();
    $venda = $this->transacao('sell', 60.0, ['invoice_token' => $token]);
    $outra = $this->transacao('sell', 30.0);
    $titulos = [(int) $this->tituloDe($venda)->id, (int) $this->tituloDe($outra)->id];
    $conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $pendencia = (int) DB::table('fin_pagamentos_sem_destino')->insertGetId(['business_id' => $this->biz, 'motivo' => 'titulo_quitado', 'valor_pago' => 60,
        'paga_em' => now()->toDateString(), 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);

    $erros = TelasJuntas::abrir(2, function (int $n) use ($acao, $token, $titulos, $conta, $pendencia) {
        if ($n === 1) {
            $cartao = Mockery::mock(SellPosController::class, array_map(app(...), array_map(
                fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(SellPosController::class, '__construct'))->getParameters()
            )))->makePartial();
            $cartao->shouldReceive('pay_stripe')->andReturnUsing(function ($t, $valor) {
                file_put_contents($this->cobrancas, $valor.PHP_EOL, FILE_APPEND | LOCK_EX);
                sleep(3);

                return 'ch_lenta';
            });
            app()->instance(SellPosController::class, $cartao);
            $this->post('/confirm-payment/'.$token, ['gateway' => 'stripe', 'stripeToken' => 'lenta'])->assertSessionHas('status.success', 1);

            return;
        }
        for ($i = 0; filesize($this->cobrancas) === 0 && $i < 5000; $i++) {
            usleep(1000);
            clearstatcache();
        }
        $inicio = microtime(true);
        $eu = (int) $this->eu->id;
        try {
            match ($acao) {
                'agrupar' => app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($this->biz, $titulos, $eu),
                'renegociar' => app(\Modules\Financeiro\Services\RenegociacaoDeTitulos::class)->renegociar($this->biz, $titulos, $eu, ['acrescimo' => 0, 'desconto' => 0,
                    'entrada' => 0, 'parcelas' => 2, 'primeiro' => now()->addMonth()->toDateString(), 'conta_bancaria_id' => null, 'meio' => 'pix']),
                'dar destino' => app(\Modules\Financeiro\Services\ResolverPagamentoSemDestino::class)->baixarEmOutroTitulo($this->biz, $pendencia, $titulos[0], $conta, $eu),
            };
        } catch (DomainException|InvalidArgumentException|\Modules\Financeiro\Services\PagamentoSemDestinoRecusado $e) {
            if (microtime(true) - $inicio < 1.5) {
                throw new RuntimeException('recusou sem esperar: '.$e->getMessage());
            }

            return;
        }
        throw new RuntimeException('aceitou mexer numa conta que o cartão acabou de pagar');
    });

    expect($erros)->toBe([])
        ->and($this->pago($venda))->toBe(60.0)
        ->and($this->familia($venda))->toBe(['aberto' => 0.0, 'baixado' => 60.0])
        ->and($this->familia($outra))->toBe(['aberto' => 30.0, 'baixado' => 0.0])
        ->and(DB::table('fin_pagamentos_sem_destino')->where('id', $pendencia)->value('status'))->toBe('pendente');
})->with(['agrupar', 'renegociar', 'dar destino']);

<?php

declare(strict_types=1);

use App\Http\Controllers\SellPosController;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;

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
    $this->eram = DB::table('business')->where('id', $this->biz)->value('pos_settings');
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
        DB::table('business')->where('id', $this->biz)->update(['pos_settings' => $this->eram]);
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

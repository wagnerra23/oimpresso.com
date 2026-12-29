<?php

declare(strict_types=1);

use App\Http\Controllers\SellPosController;
use App\TransactionPayment;
use App\Utils\Util;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/**
 * UC-SH-22 — o cliente paga a venda pela página do link. Página e pagamento usam o mesmo link; a operadora de
 * cartão é um dublê que só anota o valor. Tenants de teste 98 e 99.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer schema MySQL (ADR 0358).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->ligar = fn (bool $link) => DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode([
        'enable_payment_link' => $link ? 1 : 0, 'razor_pay_key_id' => 'teste', 'razor_pay_key_secret' => 'teste',
        'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste',
    ])]);
    ($this->ligar)(true);
    $quem = (int) DB::table('users')->where('business_id', $this->biz)->value('id');
    $loja = DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    $pessoa = DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente do Link', 'mobile' => '0', 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    $this->venda = function (array $troca = []) use ($quem, $loja, $pessoa): object {
        $token = app(Util::class)->generateToken();
        $id = DB::table('transactions')->insertGetId($troca + [
            'business_id' => $this->biz, 'location_id' => $loja, 'contact_id' => $pessoa, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
            'invoice_no' => 'LNK-'.substr(uniqid(), -8), 'transaction_date' => now(), 'total_before_tax' => 60, 'final_total' => 60,
            'created_by' => $quem, 'invoice_token' => $token, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['id' => $id, 'token' => $token];
    };
    $this->cartao = Mockery::mock(SellPosController::class, array_map(app(...), array_map(
        fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(SellPosController::class, '__construct'))->getParameters()
    )))->makePartial();
    app()->instance(SellPosController::class, $this->cartao);
});

it('UC-SH-22 a página do link mostra a venda e o pagamento entra uma vez, com o valor em aberto', function () {
    $v = ($this->venda)();
    $this->cartao->shouldReceive('pay_stripe')->once()->withArgs(fn ($t, $valor) => $t->id === $v->id && (float) $valor === 60.0)->andReturn('ch_teste');

    $this->get('/pay/'.$v->token)->assertOk()->assertSee('/confirm-payment/'.$v->token, false)->assertDontSee('/confirm-payment/'.$v->id.'"', false);
    $this->post('/confirm-payment/'.$v->token, ['gateway' => 'stripe', 'stripeToken' => 't'])->assertRedirect(route('invoice_payment', ['token' => $v->token]))
        ->assertSessionHas('status.success', 1);

    $p = TransactionPayment::where('transaction_id', $v->id)->sole();
    expect((float) $p->amount)->toBe(60.0)->and($p->gateway)->toBe('stripe')->and((int) $p->business_id)->toBe($this->biz)
        ->and(DB::table('transactions')->where('id', $v->id)->value('payment_status'))->toBe('paid');
    $this->get('/pay/'.$v->token)->assertOk();
});

it('UC-SH-22 cartão recusado volta à página do link, com o aviso e sem gravar pagamento', function () {
    $v = ($this->venda)();
    $this->cartao->shouldReceive('pay_razorpay')->once()->andThrow(new Exception('recusado'));

    $this->post('/confirm-payment/'.$v->token, ['gateway' => 'razorpay'])->assertRedirect(route('invoice_payment', ['token' => $v->token]))->assertSessionHas('status.success', 0);
    expect(TransactionPayment::where('transaction_id', $v->id)->exists())->toBeFalse();
});

it('UC-SH-22 sem o link da venda, com o link desligado ou venda não finalizada, responde 404', function () {
    $this->cartao->shouldNotReceive('pay_stripe');
    $v = ($this->venda)();
    $rascunho = ($this->venda)(['status' => 'draft']);
    $semLink = ($this->venda)(['invoice_token' => null]);
    $corpo = ['gateway' => 'stripe', 'stripeToken' => 't'];

    foreach ([$v->id, $semLink->id, $rascunho->token, str_repeat('a', 64)] as $endereco) {
        $r = $this->post('/confirm-payment/'.$endereco, $corpo);
        expect($r->getStatusCode())->toBe(404)->and((string) $r->headers->get('Location'))->toBe('');
    }
    expect(DB::table('transactions')->where('id', $semLink->id)->value('invoice_token'))->toBeNull();
    $this->post('/confirm-payment/'.$v->token, ['gateway' => 'outra'])->assertNotFound();
    $this->get('/pay/'.str_repeat('a', 64))->assertNotFound();

    ($this->ligar)(false);
    $this->post('/confirm-payment/'.$v->token, $corpo)->assertNotFound();
});

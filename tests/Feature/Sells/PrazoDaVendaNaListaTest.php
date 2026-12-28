<?php

declare(strict_types=1);
// Cobre UC-SIDX-22 e UC-SIDX-23 (resources/js/Pages/Sells/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

it('UC-SIDX-22 · venda em 30 dias feita agora vence em 30 dias, a qualquer hora do dia', function (string $hora) {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $empresa = $this->seededTenant();
    expect((int) $empresa->id)->toBe(98);
    $user = $this->usuarioComPermissoes(['direct_sell.view', 'access_all_locations'], $empresa);
    Carbon::setTestNow(Carbon::parse(now()->toDateString().' '.$hora));

    $numero = 'PRZ-'.uniqid();
    DB::table('transactions')->insert([
        'business_id' => 98, 'location_id' => EstoqueFixture::locationId(98, '-PRZ'), 'created_by' => $user->id, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'invoice_no' => $numero, 'transaction_date' => now(), 'pay_term_number' => 30, 'pay_term_type' => 'days',
        'total_before_tax' => 120, 'final_total' => 120, 'is_direct_sale' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user);
    session(['user.business_id' => 98, 'user.id' => $user->id]);
    $linha = collect($this->getJson('/sells-list-json?q='.$numero)->assertOk()->json('data'))->firstWhere('invoice_no', $numero);
    expect($linha)->not->toBeNull()->and($linha['days_to_due'])->toBe(30);
})->with(['09:00:00', '19:04:00']);

it('UC-SIDX-23 · venda paga em dinheiro e cartão diz que foram duas formas, não uma compra em duas vezes', function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $empresa = $this->seededTenant();
    $user = $this->usuarioComPermissoes(['direct_sell.view', 'access_all_locations'], $empresa);
    $linhaDe = function (array $formas) use ($user) {
        $numero = 'FRM-'.uniqid();
        $id = DB::table('transactions')->insertGetId([
            'business_id' => 98, 'location_id' => EstoqueFixture::locationId(98, '-PRZ'), 'created_by' => $user->id, 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'paid', 'invoice_no' => $numero, 'transaction_date' => now(), 'total_before_tax' => 216, 'final_total' => 216, 'is_direct_sale' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($formas as [$forma, $valor]) {
            DB::table('transaction_payments')->insert(['business_id' => 98, 'transaction_id' => $id, 'method' => $forma, 'amount' => $valor, 'is_return' => 0, 'created_by' => $user->id, 'paid_on' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return collect($this->getJson('/sells-list-json?q='.$numero)->assertOk()->json('data'))->firstWhere('invoice_no', $numero);
    };
    $this->actingAs($user);
    session(['user.business_id' => 98, 'user.id' => $user->id]);

    $duas = $linhaDe([['cash', 116], ['card', 100]]);
    expect($duas['installments'])->toBe(2)->and($duas['payment_methods_count'])->toBe(2);
    $uma = $linhaDe([['cash', 16], ['cash', 200]]);
    expect($uma['installments'])->toBe(2)->and($uma['payment_methods_count'])->toBe(1);
});

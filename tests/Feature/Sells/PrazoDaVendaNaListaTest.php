<?php

declare(strict_types=1);
// Cobre UC-SIDX-22 (resources/js/Pages/Sells/Index.casos.md).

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

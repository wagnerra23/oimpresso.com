<?php

declare(strict_types=1);
// Cobre UC-JUNICA-34, UC-JUNICA-35, UC-JUNICA-36 (resources/js/Pages/Jana/TelaUnica.casos.md).

use App\Services\Jana\ItemDaVendaAoLado;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * A quantidade de um item da venda, preenchida pela Jana (UC-JUNICA-34/35/36, RUNBOOK-tela-unica §8).
 *
 * A Jana só propõe a quantidade. O total novo é do núcleo (`calculateInvoiceTotal` + a conta por diferença
 * do Salvar da edição) e vai no rascunho como o campo `total`, calculado. Nada é gravado: a venda, as linhas
 * e o estoque ficam iguais até a pessoa salvar na edição da venda.
 *
 * Conta feita à mão (regra mestre de valor): 1 linha, 2 × 50 = 100. Com 3, 3 × 50 = 150. Com desconto de
 * 10 na venda: 100 → 90 antes e 150 − 10 = 140 depois.
 *
 * ⛔ Tenant fictício 98 (ADR 0358) contra o 2º business semeado. Nunca biz=4. Nada envia mensagem.
 * ⚠️ SKIP sem o schema UltimatePOS: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('transaction_payments')) {
        $this->markTestSkipped('Schema UltimatePOS/Jana ausente — roda na lane MySQL / CT 100.');
    }
    $this->bizId = EstoqueFixture::businessId(); // 98
    $this->biz = \App\Business::findOrFail($this->bizId);
    $this->user = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'access_all_locations'], $this->biz);
    Mail::fake();
    Notification::fake();
    $this->venda = sjvVenda($this->bizId);
});

/** Venda direta final: 1 linha, 2 × 50 = 100, sem nota nem pagamento. */
function sjvVenda(int $bizId, float $desconto = 0): array
{
    $loc = EstoqueFixture::locationId($bizId);
    $p = EstoqueFixture::singleProduct($bizId);
    EstoqueFixture::setStock($p, 0, $loc, 8);
    $uid = (int) DB::table('users')->where('business_id', $bizId)->orderBy('id')->value('id');
    $contato = (int) DB::table('contacts')->where('business_id', $bizId)->orderBy('id')->value('id');
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $loc, 'contact_id' => $contato, 'type' => 'sell', 'status' => 'final',
        'is_direct_sale' => 1, 'payment_status' => 'due', 'transaction_date' => now()->subDay()->startOfMinute(),
        'invoice_no' => 'JV'.random_int(100000, 999999), 'discount_type' => 'fixed', 'discount_amount' => $desconto,
        'shipping_charges' => 0, 'total_before_tax' => 100, 'final_total' => 100 - $desconto,
        'created_by' => $uid, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => 2, 'quantity_returned' => 0, 'unit_price_before_discount' => 50, 'unit_price' => 50,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'unit_price_inc_tax' => 50, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['id' => $id, 'numero' => (string) DB::table('transactions')->where('id', $id)->value('invoice_no'), 'linha' => $linha, 'produto' => $p, 'loc' => $loc];
}

/**
 * O que a ferramenta da Jana faz com o módulo: acha a venda pelo número e pede a proposta. A ligação na
 * ferramenta (tag) entra com a tela que salva o rascunho; até lá o serviço é chamado direto.
 *
 * @param  array<string, string>  $pedido
 */
function sjvPreencher(int $biz, User $user, string $ref, array $pedido): array
{
    $modulo = app(ItemDaVendaAoLado::class);
    $id = $modulo->achar($biz, $ref);
    if ($id === null) {
        return ['ok' => false, 'erro' => 'não achei'];
    }
    $r = $modulo->propor($user, $biz, $id, $pedido);

    return $r['ok'] ? $r + ['id' => $id, 'mudancas' => array_map(fn (array $c) => "{$c['rotulo']}: {$c['de_rotulo']} → {$c['para_rotulo']}", $r['campos'])] : $r;
}

function sjvEstado(array $v): array
{
    return [
        'final_total' => number_format((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'), 2, '.', ''),
        'quantidade' => number_format((float) DB::table('transaction_sell_lines')->where('id', $v['linha'])->value('quantity'), 4, '.', ''),
        'estoque' => EstoqueFixture::currentStock($v['produto'], 0, $v['loc']),
    ];
}

it('UC-JUNICA-34/36 [T0] · a Jana preenche a quantidade, o total novo vem do núcleo e nada é gravado', function () {
    $antes = sjvEstado($this->venda);

    // Pelo número sem as letras, como a pessoa fala.
    $r = sjvPreencher($this->bizId, $this->user, $this->venda['numero'], ['item_1_quantidade' => '3']);

    expect($r['ok'])->toBeTrue()
        ->and($r['id'])->toBe($this->venda['id'])
        ->and($r['mudancas'])->toHaveCount(2)
        ->and($r['mudancas'][0])->toEndWith('quantidade: 2 → 3')
        ->and($r['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 150,00')
        ->and(array_filter(array_column($r['campos'], 'sem_volta')))->toHaveCount(1)
        ->and(sjvEstado($this->venda))->toBe($antes);

    $campos = $r['campos'];
    expect($campos[0])->toMatchArray(['campo' => 'item_1_quantidade', 'linha' => $this->venda['linha'], 'de' => '2', 'para' => '3'])
        ->and($campos[1])->toMatchArray(['campo' => 'total', 'calculado' => true, 'de' => '100.00', 'para' => '150.00']);
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-36 [T0] · com desconto na venda, o total novo desconta como o Salvar', function () {
    $v = sjvVenda($this->bizId, 10);

    $r = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '3']);

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'][1])->toBe('Total da venda: R$ 90,00 → R$ 140,00');
});

it('UC-JUNICA-35 [T0] · venda com pagamento, item que não existe, quantidade quebrada, sem permissão ou de outra empresa: nada é proposto', function () {
    $v = $this->venda;

    $inexistente = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_2_quantidade' => '3']);
    $quebrada = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '-1']);
    $zero = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '0']);
    $semCampo = sjvPreencher($this->bizId, $this->user, $v['numero'], ['desconto' => '10']);

    $soVer = $this->usuarioComPermissoes(['direct_sell.view', 'access_all_locations'], $this->biz);
    $semPermissao = sjvPreencher($this->bizId, $soVer, $v['numero'], ['item_1_quantidade' => '3']);

    $outra = $this->seededSupportClientTenant();
    $daOutra = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'access_all_locations'], $outra);
    $outraEmpresa = sjvPreencher((int) $outra->id, $daOutra, $v['numero'], ['item_1_quantidade' => '3']);

    DB::table('transaction_payments')->insert([
        'transaction_id' => $v['id'], 'business_id' => $this->bizId, 'amount' => 100, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $paga = sjvPreencher($this->bizId, $this->user->fresh(), $v['numero'], ['item_1_quantidade' => '3']);

    expect($inexistente['ok'])->toBeFalse()
        ->and($inexistente['erro'])->toContain('não tem o item 2: ela tem 1')
        ->and($quebrada['ok'])->toBeFalse()
        ->and($zero['ok'])->toBeFalse()
        ->and($semCampo['ok'])->toBeFalse()
        ->and($semCampo['erro'])->toBe('Nesta venda a Jana preenche a quantidade de um item.')
        ->and($semPermissao['ok'])->toBeFalse()
        ->and($outraEmpresa['ok'])->toBeFalse()
        ->and($paga['ok'])->toBeFalse()
        ->and($paga['erro'])->toContain('pagamento')
        ->and(sjvEstado($v)['final_total'])->toBe('100.00');
});

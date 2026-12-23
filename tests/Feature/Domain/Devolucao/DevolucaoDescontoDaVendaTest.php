<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Services\DescontoDaVendaNaDevolucao;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * O desconto da venda na devolução (2026-12-23 · caso DV-0005 da Rota Livre) ................... UC-DVREG-29
 *
 *   A devolução devolve o VALOR PAGO: o desconto geral da venda vale para o que volta, em % ou em
 *   valor fixo. Devolver mais (desconto menor, ex.: pelo preço da peça) exige motivo, que fica na
 *   ocorrência. Percentual gravado fora de 0–100% é ilegível: não sugere nem trava.
 *
 * Tenant 98. Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   venda V: camiseta 1 × 139,90 + bermuda 1 × 155,90 = subtotal 295,80, sem imposto
 *
 *   (a) desconto 9,9% (percentual):  295,80 × 9,9% = 29,2842 → devolução 295,80 − 29,2842 = 266,5158 ≈ 266,52
 *   (b) desconto R$ 29,28 (fixo):     29,28 ÷ 295,80 = 9,8986%  → 295,80 × 9,8986% = 29,2801 → 266,52
 *       (antes desta mudança o fixo não vinha: a mesma troca devolvia 295,80)
 *   (c) desconto 0 com motivo:        devolução 295,80 (preço das peças) e o motivo gravado
 *   (d) desconto 0 sem motivo:        422, nada concluído, estoque igual
 *   (e) percentual gravado 5093 (o 5,093 lido com o ponto como milhar): ilegível, desconto 0 conclui sem motivo
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function ddvJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function ddvUsuario(int $bizId): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DDV Desconto',
        'username' => 'ddv_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach (['access_sell_return', 'access_all_locations'] as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function ddvComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
}

/** As duas peças inteiras, de volta ao estoque. */
function ddvItens(object $t): array
{
    return [
        ['sell_line_id' => $t->linhaA, 'resolucao' => 'devolver', 'quantidade' => 1, 'motivo' => 'desistencia', 'causa' => 'cliente'],
        ['sell_line_id' => $t->linhaB, 'resolucao' => 'devolver', 'quantidade' => 1, 'motivo' => 'desistencia', 'causa' => 'cliente'],
    ];
}

function ddvConcluir(object $t, array $extra): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(ddvJson())->post(
        "/vendas/devolucoes/venda/{$t->vendaId}/concluir",
        array_merge(['itens' => ddvItens($t)], $extra)
    );
}

function ddvDescontoDaVenda(object $t, string $tipo, float $valor): void
{
    DB::table('transactions')->where('id', $t->vendaId)->update(['discount_type' => $tipo, 'discount_amount' => $valor]);
}

function ddvOcorrencias(object $t)
{
    return DB::table('devolucao_ocorrencias')->where('business_id', $t->bizId)->where('origem_transaction_id', $t->vendaId);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencias', 'desconto_motivo')) {
        $this->markTestSkipped('Migração do motivo do desconto ausente (devolucao_ocorrencias.desconto_motivo).');
    }

    Storage::fake();
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    $this->loc = EstoqueFixture::locationId($this->bizId);
    $a = EstoqueFixture::singleProduct($this->bizId);
    $b = EstoqueFixture::singleProduct($this->bizId);
    $this->a = $a;
    EstoqueFixture::setStock($a, 0, $this->loc, 3.0);
    EstoqueFixture::setStock($b, 0, $this->loc, 3.0);
    $venda = EstoqueFixture::saleWithLine($a, 0, $this->loc, 1.0, 139.90);
    $this->vendaId = (int) $venda['transaction_id'];
    $this->linhaA = (int) $venda['sell_line_id'];
    $this->linhaB = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $this->vendaId, 'product_id' => $b->productId,
        'variation_id' => $b->variations[0]['variation_id'], 'quantity' => 1.0, 'quantity_returned' => 0,
        'unit_price' => 155.90, 'unit_price_inc_tax' => 155.90, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->usuario = ddvUsuario($this->bizId);
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DDV Cliente ' . uniqid(),
        'contact_id' => 'DDV-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->vendaId)->update([
        'invoice_no' => 'DDV-' . uniqid(), 'contact_id' => $cliente, 'status' => 'final',
        'total_before_tax' => 295.80, 'discount_type' => 'percentage', 'discount_amount' => 9.9, 'final_total' => 266.52,
    ]);

    ddvComo($this, $this->usuario);
});

it('UC-DVREG-29 [V0] o desconto da venda vira percentual do subtotal: 9,9% · fixo 29,28 = 9,8986% · 5093% ilegível · sem desconto = 0', function () {
    $s = app(DescontoDaVendaNaDevolucao::class);
    $venda = fn () => Transaction::where('business_id', $this->bizId)->findOrFail($this->vendaId);

    expect($s->percentual($venda()))->toBe(9.9);

    ddvDescontoDaVenda($this, 'fixed', 29.28);
    expect($s->percentual($venda()))->toBe(9.8986)
        ->and($s->esperado(295.80, 9.8986))->toBe(29.28);

    ddvDescontoDaVenda($this, 'percentage', 5093);
    expect($s->percentual($venda()))->toBeNull()
        ->and($s->situacao($venda())['legivel'])->toBeFalse()
        ->and($s->situacao($venda())['tem_desconto'])->toBeTrue();

    ddvDescontoDaVenda($this, 'fixed', 0);
    expect($s->percentual($venda()))->toBe(0.0)
        ->and($s->situacao($venda())['tem_desconto'])->toBeFalse();
});

it('UC-DVREG-29 [V0] [E0] pelo valor pago (9,9%): devolve 266,52 e não pede motivo', function () {
    ddvConcluir($this, ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.9])->assertOk();

    $o = ddvOcorrencias($this)->first();
    expect(round((float) $o->total, 2))->toBe(266.52)
        ->and($o->desconto_motivo)->toBeNull()
        ->and($o->efetivada_em)->not->toBeNull()
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(4.0);
});

it('UC-DVREG-29 [V0] [E0] pelo preço das peças sem motivo: 422 e nada concluído; com motivo: 295,80 e o motivo gravado', function () {
    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])
        ->assertStatus(422)
        ->assertJsonPath('mensagem', 'A venda teve 9,90% de desconto: pelo valor pago, o desconto da devolução é R$ 29,28. Para devolver mais (desconto de R$ 0,00), informe o motivo.');
    expect(ddvOcorrencias($this)->whereNotNull('efetivada_em')->count())->toBe(0)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(3.0);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0, 'desconto_motivo' => 'troca de tamanho pelo preço da etiqueta'])->assertOk();

    $o = ddvOcorrencias($this)->whereNotNull('efetivada_em')->first();
    expect(round((float) $o->total, 2))->toBe(295.80)
        ->and($o->desconto_motivo)->toBe('troca de tamanho pelo preço da etiqueta')
        ->and((int) $o->created_by)->toBe((int) $this->usuario->id)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(4.0);
});

it('UC-DVREG-29 [V0] venda com desconto FIXO: o percentual equivalente devolve 266,52; sem desconto pede motivo', function () {
    ddvDescontoDaVenda($this, 'fixed', 29.28);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])->assertStatus(422);
    ddvConcluir($this, ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.8986])->assertOk();

    $o = ddvOcorrencias($this)->whereNotNull('efetivada_em')->first();
    expect(round((float) $o->total, 2))->toBe(266.52)
        ->and($o->desconto_motivo)->toBeNull();
});

it('UC-DVREG-29 [V0] percentual ilegível (5093%): não trava, conclui sem motivo', function () {
    ddvDescontoDaVenda($this, 'percentage', 5093);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])->assertOk();

    expect(round((float) ddvOcorrencias($this)->whereNotNull('efetivada_em')->value('total'), 2))->toBe(295.80);
});

it('UC-DVREG-29 [V0] o rascunho salva sem motivo, mas confirmar pela gaveta pede o motivo', function () {
    $r = $this->withHeaders(ddvJson())->post("/vendas/devolucoes/venda/{$this->vendaId}/rascunho", [
        'itens' => ddvItens($this), 'desconto_tipo' => 'fixed', 'desconto_valor' => 0,
    ])->assertOk();
    $id = (int) $r->json('ocorrencia.id');

    $this->withHeaders(ddvJson())->post("/vendas/devolucoes/{$id}/confirmar")->assertStatus(422);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $id)->value('estado'))->toBe('rascunho');
});

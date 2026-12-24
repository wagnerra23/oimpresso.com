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
 *   venda V (valores fictícios): peça A 1 × 120,00 + peça B 1 × 180,00 = subtotal 300,00, sem imposto
 *
 *   (a) desconto 9,9% (percentual):  300,00 × 9,9% = 29,70 → devolução 300,00 − 29,70 = 270,30
 *   (b) desconto fixo de 29,71:       29,71 ÷ 300,00 = 9,9033%  → 300,00 × 9,9033% = 29,7099 → 270,29
 *       (antes desta mudança o fixo não vinha: a mesma troca devolvia 300,00)
 *   (c) desconto 0 com motivo:        devolução 300,00 (preço das peças) e o motivo gravado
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
    $venda = EstoqueFixture::saleWithLine($a, 0, $this->loc, 1.0, 120.00);
    $this->vendaId = (int) $venda['transaction_id'];
    $this->linhaA = (int) $venda['sell_line_id'];
    $this->linhaB = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $this->vendaId, 'product_id' => $b->productId,
        'variation_id' => $b->variations[0]['variation_id'], 'quantity' => 1.0, 'quantity_returned' => 0,
        'unit_price' => 180.00, 'unit_price_inc_tax' => 180.00, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->usuario = ddvUsuario($this->bizId);
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DDV Cliente ' . uniqid(),
        'contact_id' => 'DDV-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->vendaId)->update([
        'invoice_no' => 'DDV-' . uniqid(), 'contact_id' => $cliente, 'status' => 'final',
        'total_before_tax' => 300.00, 'discount_type' => 'percentage', 'discount_amount' => 9.9, 'final_total' => 270.30,
    ]);

    ddvComo($this, $this->usuario);
});

it('UC-DVREG-29 [V0] o desconto da venda vira percentual do subtotal: 9,9% · fixo 29,71 = 9,9033% · 5093% ilegível · sem desconto = 0', function () {
    $s = app(DescontoDaVendaNaDevolucao::class);
    $venda = fn () => Transaction::where('business_id', $this->bizId)->findOrFail($this->vendaId);

    expect($s->percentual($venda()))->toBe(9.9);

    ddvDescontoDaVenda($this, 'fixed', 29.71);
    expect($s->percentual($venda()))->toBe(9.9033)
        ->and($s->esperado(300.00, 9.9033))->toBe(29.71);

    ddvDescontoDaVenda($this, 'percentage', 5093);
    expect($s->percentual($venda()))->toBeNull()
        ->and($s->situacao($venda())['legivel'])->toBeFalse()
        ->and($s->situacao($venda())['tem_desconto'])->toBeTrue();

    ddvDescontoDaVenda($this, 'fixed', 0);
    expect($s->percentual($venda()))->toBe(0.0)
        ->and($s->situacao($venda())['tem_desconto'])->toBeFalse();
});

it('UC-DVREG-29 [V0] [E0] pelo valor pago (9,9%): devolve 270,30 e não pede motivo', function () {
    ddvConcluir($this, ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.9])->assertOk();

    $o = ddvOcorrencias($this)->first();
    expect(round((float) $o->total, 2))->toBe(270.30)
        ->and($o->desconto_motivo)->toBeNull()
        ->and($o->efetivada_em)->not->toBeNull()
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(4.0);
});

it('UC-DVREG-29 [V0] [E0] pelo preço das peças sem motivo: 422 e nada concluído; com motivo: 300,00 e o motivo gravado', function () {
    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])
        ->assertStatus(422)
        ->assertJson(fn ($j) => $j->where('mensagem', fn ($m) => str_contains($m, '9,90% de desconto') && str_contains($m, 'informe o motivo'))->etc());
    expect(ddvOcorrencias($this)->whereNotNull('efetivada_em')->count())->toBe(0)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(3.0);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0, 'desconto_motivo' => 'troca de tamanho pelo preço da etiqueta'])->assertOk();

    $o = ddvOcorrencias($this)->whereNotNull('efetivada_em')->first();
    expect(round((float) $o->total, 2))->toBe(300.00)
        ->and($o->desconto_motivo)->toBe('troca de tamanho pelo preço da etiqueta')
        ->and((int) $o->created_by)->toBe((int) $this->usuario->id)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loc))->toBe(4.0);
});

it('UC-DVREG-29 [V0] venda com desconto FIXO: o percentual equivalente devolve 270,29; sem desconto pede motivo', function () {
    ddvDescontoDaVenda($this, 'fixed', 29.71);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])->assertStatus(422);
    ddvConcluir($this, ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.9033])->assertOk();

    $o = ddvOcorrencias($this)->whereNotNull('efetivada_em')->first();
    expect(round((float) $o->total, 2))->toBe(270.29)
        ->and($o->desconto_motivo)->toBeNull();
});

it('UC-DVREG-29 [V0] percentual ilegível (5093%): não trava, conclui sem motivo', function () {
    ddvDescontoDaVenda($this, 'percentage', 5093);

    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0])->assertOk();

    expect(round((float) ddvOcorrencias($this)->whereNotNull('efetivada_em')->value('total'), 2))->toBe(300.00);
});

it('UC-DVREG-29 [V0] o rascunho salva sem motivo, mas confirmar pela gaveta pede o motivo', function () {
    $r = $this->withHeaders(ddvJson())->post("/vendas/devolucoes/venda/{$this->vendaId}/rascunho", [
        'itens' => ddvItens($this), 'desconto_tipo' => 'fixed', 'desconto_valor' => 0,
    ])->assertOk();
    $id = (int) $r->json('ocorrencia.id');

    $this->withHeaders(ddvJson())->post("/vendas/devolucoes/{$id}/confirmar")->assertStatus(422);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $id)->value('estado'))->toBe('rascunho');
});

// ── Cenários (2026-12-23, segundo PR): reabertura, % × arredondamento, abatimento e a gaveta ──────
//
//   subtotal 300,00 · 9,9% → esperado 29,70
//   em valor: 29,69 (1 centavo abaixo) não pede · 29,68 pede
//   em %:     9,9 nunca pede (o arredondamento do subtotal não conta) · 9,89 pede
//   abatimento: itens 138,00 = 120,00 que voltam + 18,00 abatidos → base 120,00 → esperado 11,88

function ddvOcorrenciaSolta(float $antes, float $abatimento, float $desconto): \App\Domain\Devolucao\Models\DevolucaoOcorrencia
{
    return new \App\Domain\Devolucao\Models\DevolucaoOcorrencia([
        'total_antes_imposto' => $antes, 'abatimento_total' => $abatimento, 'desconto_valor' => $desconto,
    ]);
}

function ddvPede(object $t, \App\Domain\Devolucao\Models\DevolucaoOcorrencia $o, ?array $pedido = null): bool
{
    $venda = Transaction::where('business_id', $t->bizId)->findOrFail($t->vendaId);
    try {
        app(DescontoDaVendaNaDevolucao::class)->conferir($venda, $o, null, true, $pedido);

        return false;
    } catch (\App\Exceptions\SellReturnExceedsSold) {
        return true;
    }
}

it('UC-DVREG-29 [V0] em valor tem 1 centavo de folga; em % compara o percentual', function () {
    expect(ddvPede($this, ddvOcorrenciaSolta(300.00, 0, 29.69)))->toBeFalse()
        ->and(ddvPede($this, ddvOcorrenciaSolta(300.00, 0, 29.68)))->toBeTrue()
        // o mesmo 9,9% com desconto gravado arredondado para baixo não pede motivo
        ->and(ddvPede($this, ddvOcorrenciaSolta(300.00, 0, 29.60), ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.9]))->toBeFalse()
        ->and(ddvPede($this, ddvOcorrenciaSolta(300.00, 0, 29.67), ['desconto_tipo' => 'percentage', 'desconto_valor' => 9.89]))->toBeTrue();
});

it('UC-DVREG-29 [V0] o abatimento fica fora da base do desconto: 120,00 × 9,9% = 11,88', function () {
    expect(ddvPede($this, ddvOcorrenciaSolta(138.00, 18.00, 11.88)))->toBeFalse()
        ->and(ddvPede($this, ddvOcorrenciaSolta(138.00, 18.00, 0)))->toBeTrue();
});

it('UC-DVREG-29 [V0] o rascunho reabre em % quando o desconto é o da venda, e em valor quando foi mudado', function () {
    $s = app(DescontoDaVendaNaDevolucao::class);
    $venda = Transaction::where('business_id', $this->bizId)->findOrFail($this->vendaId);

    expect($s->paraReabrir($venda, ddvOcorrenciaSolta(300.00, 0, 29.70)))->toBe(['tipo' => 'percentage', 'valor' => 9.9])
        ->and($s->paraReabrir($venda, ddvOcorrenciaSolta(300.00, 0, 0)))->toBe(['tipo' => 'fixed', 'valor' => 0.0]);

    // ponta a ponta: o rascunho salvo em 9,9% volta em 9,9% na tela de registrar
    $r = $this->withHeaders(ddvJson())->post("/vendas/devolucoes/venda/{$this->vendaId}/rascunho", [
        'itens' => ddvItens($this), 'desconto_tipo' => 'percentage', 'desconto_valor' => 9.9,
    ])->assertOk();
    $id = (int) $r->json('ocorrencia.id');
    $manifest = public_path('build-inertia/manifest.json');
    $pagina = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get("/vendas/devolucoes/venda/{$this->vendaId}?rascunho={$id}")->assertOk()->json('props');

    expect($pagina['rascunho']['desconto_tipo'])->toBe('percentage')
        ->and((float) $pagina['rascunho']['desconto_valor'])->toBe(9.9);
});

it('UC-DVOC-40 [V0] a gaveta mostra por que devolveu mais que o valor pago e quem registrou', function () {
    ddvConcluir($this, ['desconto_tipo' => 'fixed', 'desconto_valor' => 0, 'desconto_motivo' => 'troca pelo preço da etiqueta'])->assertOk();
    $id = (int) ddvOcorrencias($this)->whereNotNull('efetivada_em')->value('id');

    $manifest = public_path('build-inertia/manifest.json');
    $detalhe = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'SellReturn/Ocorrencias/Index',
    ])->get("/vendas/devolucoes?ver={$id}")->assertOk()->json('props.detalhe');

    expect($detalhe['desconto_motivo']['motivo'])->toBe('troca pelo preço da etiqueta')
        ->and($detalhe['desconto_motivo']['por'])->toBe('DDV Desconto');
});

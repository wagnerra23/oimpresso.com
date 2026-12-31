<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 5 (2026-12-09, decisão do Luiz "rma OK") — RMA: envio ao fabricante.
 *
 *   Abrir pela gaveta da devolução (fornecedor + quantidade até o disponível) ...... UC-RMA-01 · UC-DVOC-37
 *   Enviar: ajuste "abnormal" de saída no local do item ............................ UC-RMA-02
 *   Substituído: o ajuste do envio é desfeito; item em Perdas recusa ............... UC-RMA-03
 *   Creditado: título A RECEBER do fornecedor no Financeiro ........................ UC-RMA-04
 *   Recusado (estoque fora, nada no Financeiro) e Cancelar (aberto / enviado) ....... UC-RMA-05
 *   Lista com abas e gaveta ........................................................ UC-RMA-06
 *   Isolamento por empresa ......................................................... UC-RMA-07
 *   Quantidade acima do disponível, item fora da regra; ocorrência com RMA não cancela UC-RMA-08
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. Só tabelas novas: nada do que já existe muda.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · local L (o da venda) · produto P, custo de compra cadastrado 60,00
 *   lote de compra em L: 30 un, 10 casadas com a venda · estoque de P em L: 20
 *   venda V: 10 un × 100,00 · fornecedor F (supplier) "Fábrica RMA5"
 *
 *   devolve 2 P, motivo "defeito", destino estoque L (sem regra: o local da venda) ... estoque 20 + 2 = 22
 *
 *   | passo                                     | estoque L | lote ajustado | ajustes "RMA-" | títulos do RMA |
 *   |-------------------------------------------|-----------|---------------|----------------|----------------|
 *   | antes do RMA (depois da devolução)        |    22     |       0       |       0        |       0        |
 *   | abre RMA-a de 2 P para F                  |    22     |       0       |       0        |       0        |
 *   | envia RMA-a (ajuste 2 × 60,00 = 120,00)   | 22−2 = 20 |       2       |       1        |       0        |
 *   | substituído                               | 20+2 = 22 |       0       |       0        |       0        |
 *   | abre RMA-b de 2 P e envia                 | 22−2 = 20 |       2       |       1        |       0        |
 *   | creditado sem valor                       | 422 · 20  |       2       |       1        |       0        |
 *   | creditado 150,00                          |    20     |       2       |       1        |  1 (150,00)    |
 *   | (outro teste) recusado                    |    20     |       2       |       1        |       0        |
 *
 *   Cancelar: RMA de 1 P aberto → cancela: 22 (nada a desfazer) · RMA de 2 P enviado (20) →
 *   cancela: 20 + 2 = 22 e os 2 P ficam disponíveis de novo.
 *   Perdas: devolve 1 P com destino perda: 22 + 1 − 1 = 22 (o ajuste da perda casa 1 com o lote) · RMA
 *   dele enviado: 22 (Perdas não mexe)
 *   · "substituído" recusado (a peça nova entra pela compra) · recusado: 22.
 *   Quantidade: RMA de 3 P com 2 devolvidos → 422 · RMA de 2 → ok · mais 1 → 422 (já em RMA).
 *   Ocorrência com item em RMA não cancela (422, estoque 22); cancelado o RMA, cancela (22 − 2 = 20).
 *   Tier 0: o 99 não envia, resolve, cancela nem vê o RMA do 98 (404); item e fornecedor de outra
 *   empresa recusados (422); o estoque do 99 não muda.
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function rma5Json(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function rma5Usuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'RMA5',
        'username' => 'rma5_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function rma5Como(object $test, User $user): void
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

function rma5Post(object $t, string $url, array $corpo = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(rma5Json())->post($url, $corpo);
}

function rma5Inertia(object $t, string $url): array
{
    $manifest = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get($url);
    $r->assertStatus(200);

    return json_decode($r->getContent(), true)['props'];
}

function rma5Fornecedor(int $bizId, int $userId, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $bizId, 'type' => 'supplier', 'name' => $nome, 'supplier_business_name' => $nome,
        'contact_id' => 'RMA5-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O que a REGRA MESTRE vigia: estoque de P em L, o lote, os ajustes do RMA e os títulos do RMA. */
function rma5Retrato(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'lote_ajustado' => round((float) DB::table('purchase_lines')->where('id', $t->loteId)->value('quantity_adjusted'), 4),
        'ajustes_rma' => DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'stock_adjustment')
            ->where('additional_notes', 'like', 'RMA-%')->count(),
        'titulos_rma' => Schema::hasTable('fin_titulos')
            ? DB::table('fin_titulos')->where('business_id', $t->bizId)->where('origem_chave', 'like', 'devolucao_rma:%')->count()
            : 0,
    ];
}

function rma5Abrir(object $t, int $itemId, float $qtd, ?int $fornecedor = null): \Illuminate\Testing\TestResponse
{
    return rma5Post($t, '/vendas/devolucoes/rma', [
        'fornecedor_id' => $fornecedor ?? $t->fornecedor,
        'itens' => [['ocorrencia_item_id' => $itemId, 'quantidade' => $qtd]],
        'observacao' => 'Costura soltando',
    ]);
}

function rma5Rma(int $bizId, int $id): object
{
    return DB::table('devolucao_rmas')->where('business_id', $bizId)->where('id', $id)->first();
}

function rma5ExigeFinanceiro(): void
{
    if (! Schema::hasTable('fin_titulos')
        || ! interface_exists(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
        || ! app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)) {
        test()->markTestSkipped('Módulo Financeiro ausente nesta lane (fin_titulos / CriaTituloAReceber).');
    }
}

/** Item "Devolver" da ocorrência (o primeiro). */
function rma5Item(int $bizId, int $ocorrenciaId): int
{
    return (int) DB::table('devolucao_ocorrencia_itens')->where('business_id', $bizId)->where('ocorrencia_id', $ocorrenciaId)->orderBy('id')->value('id');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'devolucao_rmas', 'devolucao_rma_itens', 'users', 'contacts'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_rmas', 'ajuste_transaction_id') || ! Schema::hasColumn('devolucao_rma_itens', 'location_id')) {
        $this->markTestSkipped('Migração do RMA (onda 5) ausente.');
    }

    Storage::fake();
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o Tier 0 é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $variacao = $this->p->variations[0]['variation_id'];
    DB::table('variations')->where('id', $variacao)->update(['default_purchase_price' => 60.00, 'dpp_inc_tax' => 60.00]);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 20.0);
    $this->usuario = rma5Usuario($this->bizId, ['access_sell_return', 'access_all_locations']);

    // Lote de compra em L: 30 un, 10 casadas com a venda (o que a venda real grava).
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $this->loc, 'payment_status' => 'paid', 'transaction_date' => now()->subDays(2),
        'total_before_tax' => 1800, 'final_total' => 1800, 'created_by' => $this->usuario->id,
        'essentials_duration' => 0, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    $this->loteId = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compraId, 'product_id' => $this->p->productId, 'variation_id' => $variacao,
        'quantity' => 30, 'quantity_sold' => 10, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 60, 'purchase_price_inc_tax' => 60, 'item_tax' => 0,
        'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 10.0, 100.00);
    DB::table('transaction_sell_lines_purchase_lines')->insert([
        'sell_line_id' => $this->venda['sell_line_id'], 'purchase_line_id' => $this->loteId,
        'quantity' => 10, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'RMA5-' . uniqid(), 'status' => 'final', 'total_before_tax' => 1000.00, 'final_total' => 1000.00,
    ]);
    $this->fornecedor = rma5Fornecedor($this->bizId, (int) $this->usuario->id, 'Fábrica RMA5');

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);
    $this->usuarioOutro = rma5Usuario($this->outroBizId, ['access_sell_return', 'access_all_locations']);
    $this->fornecedorOutro = rma5Fornecedor($this->outroBizId, (int) $this->usuarioOutro->id, 'Fábrica da 99');

    rma5Como($this, $this->usuario);

    // A devolução que alimenta os RMAs: 2 P, defeito, destino estoque L. 20 + 2 = 22.
    $this->devolver = fn (float $qtd, array $extra = []) => app(OcorrenciaDevolucaoVenda::class)->registrar(
        $this->bizId,
        $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => $qtd, 'resolucao' => 'devolver', 'motivo' => 'defeito', 'causa' => 'producao'] + $extra],
        ['created_by' => (int) $this->usuario->id]
    );
    $this->ocorrencia = ($this->devolver)(2.0);
    $this->item = rma5Item($this->bizId, (int) $this->ocorrencia->id);

    // ANTES — medido, não assumido.
    $this->antes = ['estoque' => 22.0, 'lote_ajustado' => 0.0, 'ajustes_rma' => 0, 'titulos_rma' => 0];
    expect(rma5Retrato($this))->toBe($this->antes)
        ->and(DB::table('devolucao_ocorrencia_itens')->where('id', $this->item)->value('destino_tipo'))->toBe('estoque');
    $this->estoqueVitima = EstoqueFixture::currentStock($this->r, 0, $this->locOutro);
});

// ── Abrir, enviar, substituído ─────────────────────────────────────────────────────────────

it('UC-RMA-01 · UC-RMA-02 · UC-RMA-03 · UC-RMA-06 · UC-DVOC-37 [E0] abre 2 P (22) → envia (22 − 2 = 20) → substituído (20 + 2 = 22); a gaveta mostra o RMA', function () {
    // A gaveta da devolução oferece o RMA, com o fornecedor da empresa.
    $antes = rma5Inertia($this, "/vendas/devolucoes?ver={$this->ocorrencia->id}")['detalhe'];
    expect($antes['acoes']['rma'])->toBeTrue()
        ->and($antes['rma']['itens'][0]['disponivel'])->toEqual(2)
        ->and(array_column($antes['rma']['fornecedores'], 'id'))->toContain($this->fornecedor)
        ->and(array_column($antes['rma']['fornecedores'], 'id'))->not->toContain($this->fornecedorOutro);

    // Abrir não mexe em nada.
    $r = rma5Abrir($this, $this->item, 2)->assertOk();
    $id = (int) $r->json('rma.id');
    expect($r->json('rma.estado'))->toBe('aberto')
        ->and($r->json('rma.numero'))->toMatch('/^RMA-\d{4}$/')
        ->and(rma5Retrato($this))->toBe($this->antes);
    $linha = DB::table('devolucao_rma_itens')->where('business_id', $this->bizId)->where('rma_id', $id)->first();
    expect((int) $linha->location_id)->toBe($this->loc)
        ->and(round((float) $linha->quantidade, 4))->toBe(2.0)
        ->and(round((float) $linha->custo, 2))->toBe(60.0)
        ->and((int) rma5Rma($this->bizId, $id)->contact_id)->toBe($this->fornecedor);

    // A gaveta mostra o que foi: 2 no RMA, nada disponível, sem o botão.
    $depois = rma5Inertia($this, "/vendas/devolucoes?ver={$this->ocorrencia->id}")['detalhe'];
    expect($depois['rma']['itens'][0]['em_rma'])->toEqual(2)
        ->and($depois['rma']['itens'][0]['disponivel'])->toEqual(0)
        ->and($depois['rma']['itens'][0]['rmas'][0]['id'])->toBe($id)
        ->and($depois['acoes']['rma'])->toBeFalse();

    // Enviar: ajuste "abnormal" de 2 × 60,00 = 120,00 em L. 22 − 2 = 20.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/enviar")->assertOk()->assertJsonPath('rma.estado', 'enviado');
    $rma = rma5Rma($this->bizId, $id);
    $ajuste = DB::table('transactions')->where('business_id', $this->bizId)->where('id', $rma->ajuste_transaction_id)->first();
    expect(rma5Retrato($this))->toBe(['estoque' => 20.0, 'lote_ajustado' => 2.0, 'ajustes_rma' => 1, 'titulos_rma' => 0])
        ->and($ajuste->type)->toBe('stock_adjustment')
        ->and($ajuste->adjustment_type)->toBe('abnormal')
        ->and((int) $ajuste->location_id)->toBe($this->loc)
        ->and(round((float) $ajuste->final_total, 2))->toBe(120.0)
        ->and($ajuste->additional_notes)->toBe("{$rma->numero} enviado ao fabricante Fábrica RMA5")
        ->and($rma->enviado_em)->not->toBeNull();

    // Enviar de novo: recusado, nada muda.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/enviar")->assertStatus(422);
    expect(rma5Retrato($this)['estoque'])->toBe(20.0);

    // Substituído: o ajuste some e o estoque volta. 20 + 2 = 22 = o ANTES.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'substituido'])->assertOk();
    $rma = rma5Rma($this->bizId, $id);
    expect(rma5Retrato($this))->toBe($this->antes)
        ->and($rma->estado)->toBe('substituido')
        ->and($rma->ajuste_transaction_id)->toBeNull()
        ->and($rma->resolvido_em)->not->toBeNull()
        ->and(DB::table('transactions')->where('id', $ajuste->id)->exists())->toBeFalse();

    // Lista: aba "Substituído" conta 1; a gaveta traz o item com a DV de origem.
    $lista = rma5Inertia($this, "/vendas/devolucoes/rma?ver={$id}");
    $abas = array_column($lista['abas'], 'n', 'estado');
    expect($abas['substituido'])->toBe(1)
        ->and($lista['detalhe']['itens'][0]['ocorrencia_numero'])->toBe($this->ocorrencia->numero)
        ->and($lista['detalhe']['acoes']['cancelar'])->toBeFalse();
});

// ── Creditado ──────────────────────────────────────────────────────────────────────────────

it('UC-RMA-04 [V0][E0] creditado 150,00: estoque fica em 20 e nasce um título A RECEBER de 150,00 do fornecedor', function () {
    rma5ExigeFinanceiro();
    $id = (int) rma5Abrir($this, $this->item, 2)->assertOk()->json('rma.id');
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/enviar")->assertOk();
    $enviado = ['estoque' => 20.0, 'lote_ajustado' => 2.0, 'ajustes_rma' => 1, 'titulos_rma' => 0];
    expect(rma5Retrato($this))->toBe($enviado);

    // Sem valor: recusado, nada muda.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'creditado'])->assertStatus(422);
    expect(rma5Retrato($this))->toBe($enviado)->and(rma5Rma($this->bizId, $id)->estado)->toBe('enviado');

    $vence = Carbon::today()->addDays(10)->toDateString();
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'creditado', 'valor_credito' => 150.00, 'vencimento' => $vence])->assertOk();
    $rma = rma5Rma($this->bizId, $id);
    $titulo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', "devolucao_rma:{$id}")->first();

    // Estoque fora (20), o ajuste do envio fica; um título de 150,00 a receber do fornecedor.
    expect(rma5Retrato($this))->toBe(['estoque' => 20.0, 'lote_ajustado' => 2.0, 'ajustes_rma' => 1, 'titulos_rma' => 1])
        ->and($rma->estado)->toBe('creditado')
        ->and(round((float) $rma->valor_credito, 2))->toBe(150.0)
        ->and((int) $rma->titulo_id)->toBe((int) $titulo->id)
        ->and($titulo->tipo)->toBe('receber')
        ->and((int) $titulo->cliente_id)->toBe($this->fornecedor)
        ->and(round((float) $titulo->valor_total, 2))->toBe(150.0)
        ->and(round((float) $titulo->valor_aberto, 2))->toBe(150.0)
        ->and($titulo->origem)->toBe('manual')
        ->and($titulo->origem_id)->toBeNull()
        ->and(substr((string) $titulo->vencimento, 0, 10))->toBe($vence)
        ->and((string) $titulo->cliente_descricao)->toBe("Crédito do {$rma->numero} (fabricante)");

    // Resolvido não cancela.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/cancelar", ['motivo' => 'Engano'])->assertStatus(422);
    expect(rma5Retrato($this)['estoque'])->toBe(20.0)->and(rma5Rma($this->bizId, $id)->estado)->toBe('creditado');
});

// ── Recusado e cancelar ────────────────────────────────────────────────────────────────────

it('UC-RMA-05 [E0] recusado: estoque fica em 20 e nenhum título; cancelar aberto não mexe (22); cancelar enviado desfaz (20 → 22)', function () {
    // Cancelar aberto: nada a desfazer.
    $a = (int) rma5Abrir($this, $this->item, 1)->assertOk()->json('rma.id');
    rma5Post($this, "/vendas/devolucoes/rma/{$a}/cancelar", ['motivo' => 'x'])->assertStatus(422); // motivo curto
    rma5Post($this, "/vendas/devolucoes/rma/{$a}/cancelar", ['motivo' => 'Fabricante não aceita'])->assertOk();
    expect(rma5Retrato($this))->toBe($this->antes)->and(rma5Rma($this->bizId, $a)->estado)->toBe('cancelado');

    // Cancelar enviado: 22 − 2 = 20 no envio; o cancelamento devolve: 20 + 2 = 22.
    $b = (int) rma5Abrir($this, $this->item, 2)->assertOk()->json('rma.id');
    rma5Post($this, "/vendas/devolucoes/rma/{$b}/enviar")->assertOk();
    expect(rma5Retrato($this))->toBe(['estoque' => 20.0, 'lote_ajustado' => 2.0, 'ajustes_rma' => 1, 'titulos_rma' => 0]);
    rma5Post($this, "/vendas/devolucoes/rma/{$b}/cancelar", ['motivo' => 'Transportadora não coletou'])->assertOk();
    expect(rma5Retrato($this))->toBe($this->antes)->and(rma5Rma($this->bizId, $b)->estado)->toBe('cancelado');
    // Cancelado de novo: recusado.
    rma5Post($this, "/vendas/devolucoes/rma/{$b}/cancelar", ['motivo' => 'De novo'])->assertStatus(422);

    // Os 2 voltam a estar disponíveis: RMA de 2, envia (20), recusado (20, nenhum título).
    $c = (int) rma5Abrir($this, $this->item, 2)->assertOk()->json('rma.id');
    rma5Post($this, "/vendas/devolucoes/rma/{$c}/enviar")->assertOk();
    rma5Post($this, "/vendas/devolucoes/rma/{$c}/resolver", ['resultado' => 'recusado'])->assertOk();
    expect(rma5Retrato($this))->toBe(['estoque' => 20.0, 'lote_ajustado' => 2.0, 'ajustes_rma' => 1, 'titulos_rma' => 0])
        ->and(rma5Rma($this->bizId, $c)->estado)->toBe('recusado')
        ->and(rma5Rma($this->bizId, $c)->titulo_id)->toBeNull();
});

it('UC-RMA-03 [E0] item em Perdas: enviar não mexe no estoque (22); "substituído" recusado; recusado vale', function () {
    // Devolve 1 P direto para Perdas: entra em L e sai no ajuste de perda da devolução (que casa
    // 1 com o lote e não é do RMA). 22 + 1 − 1 = 22 · lote ajustado 0 + 1 = 1.
    $perda = ($this->devolver)(1.0, ['destino_tipo' => 'perda']);
    $itemPerda = rma5Item($this->bizId, (int) $perda->id);
    $comPerda = ['estoque' => 22.0, 'lote_ajustado' => 1.0, 'ajustes_rma' => 0, 'titulos_rma' => 0];
    expect(rma5Retrato($this))->toBe($comPerda);

    $id = (int) rma5Abrir($this, $itemPerda, 1)->assertOk()->json('rma.id');
    expect(DB::table('devolucao_rma_itens')->where('business_id', $this->bizId)->where('rma_id', $id)->value('location_id'))->toBeNull();

    // Enviar o item de Perdas não mexe no estoque nem gera ajuste do RMA.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/enviar")->assertOk();
    expect(rma5Retrato($this))->toBe($comPerda)->and(rma5Rma($this->bizId, $id)->ajuste_transaction_id)->toBeNull();

    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'substituido'])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'entra pela compra'));
    expect(rma5Rma($this->bizId, $id)->estado)->toBe('enviado')->and(rma5Retrato($this))->toBe($comPerda);

    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'recusado'])->assertOk();
    expect(rma5Retrato($this))->toBe($comPerda);
});

// ── Quantidade e regra do item ─────────────────────────────────────────────────────────────

it('UC-RMA-08 [E0] quantidade acima do disponível e item fora da regra recusados; a ocorrência com item em RMA não cancela', function () {
    // 3 com 2 devolvidos: recusado, nenhum RMA.
    rma5Abrir($this, $this->item, 3)->assertStatus(422);
    expect(DB::table('devolucao_rmas')->where('business_id', $this->bizId)->count())->toBe(0);

    // 2 cabe; mais 1 não (já em RMA).
    $id = (int) rma5Abrir($this, $this->item, 2)->assertOk()->json('rma.id');
    rma5Abrir($this, $this->item, 1)->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'já em outro RMA'));

    // Item de rascunho (sem recebimento): recusado.
    $rascunho = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->bizId, $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'resolucao' => 'devolver', 'motivo' => 'defeito']],
        ['created_by' => (int) $this->usuario->id]
    );
    rma5Abrir($this, rma5Item($this->bizId, (int) $rascunho->id), 1)->assertStatus(422);

    // Fornecedor que é só cliente: recusado.
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'Cliente RMA5', 'contact_id' => 'RMA5C-' . uniqid(),
        'balance' => '0.0000', 'is_default' => 0, 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    rma5Abrir($this, $this->item, 1, $cliente)->assertStatus(422);

    // A ocorrência com item no RMA não cancela: o estoque sairia duas vezes.
    rma5Post($this, "/vendas/devolucoes/{$this->ocorrencia->id}/cancelar", ['motivo' => 'Lançada errada'])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'RMA-'));
    expect(rma5Retrato($this))->toBe($this->antes)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $this->ocorrencia->id)->value('estado'))->not->toBe('cancelada');

    // Cancelado o RMA (aberto), a ocorrência cancela: 22 − 2 = 20.
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/cancelar", ['motivo' => 'Devolução lançada errada'])->assertOk();
    rma5Post($this, "/vendas/devolucoes/{$this->ocorrencia->id}/cancelar", ['motivo' => 'Lançada errada'])->assertOk();
    expect(rma5Retrato($this)['estoque'])->toBe(20.0);
});

// ── Tier 0 ─────────────────────────────────────────────────────────────────────────────────

it('UC-RMA-07 [T0] o 99 não envia, resolve, cancela nem vê o RMA do 98 (404); item e fornecedor de outra empresa recusados', function () {
    $id = (int) rma5Abrir($this, $this->item, 2)->assertOk()->json('rma.id');

    // Ocorrência efetivada no 99 (1 R): 9 + 1 = 10. Gravada com a sessão do 99.
    rma5Como($this, $this->usuarioOutro);
    $ocOutro = app(OcorrenciaDevolucaoVenda::class)->registrar(
        $this->outroBizId, $this->vendaOutro['transaction_id'],
        [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1, 'resolucao' => 'devolver', 'motivo' => 'defeito']],
        ['created_by' => (int) $this->usuarioOutro->id]
    );
    $itemOutro = rma5Item($this->outroBizId, (int) $ocOutro->id);
    rma5Como($this, $this->usuario);
    $estoqueVitima = EstoqueFixture::currentStock($this->r, 0, $this->locOutro);
    expect($estoqueVitima)->toBe($this->estoqueVitima + 1.0);

    // O 98 não usa item nem fornecedor do 99.
    rma5Abrir($this, $itemOutro, 1)->assertStatus(422)->assertJsonPath('mensagem', 'Item da devolução não encontrado nesta empresa.');
    rma5Abrir($this, $this->item, 1, $this->fornecedorOutro)->assertStatus(422);

    // O 99 não mexe no RMA do 98.
    rma5Como($this, $this->usuarioOutro);
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/enviar")->assertNotFound();
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/resolver", ['resultado' => 'recusado'])->assertNotFound();
    rma5Post($this, "/vendas/devolucoes/rma/{$id}/cancelar", ['motivo' => 'Invasão'])->assertNotFound();
    expect(rma5Inertia($this, "/vendas/devolucoes/rma?ver={$id}")['detalhe'])->toBeNull();
    // O 99 também não abre RMA com o item do 98.
    rma5Abrir($this, $this->item, 1, $this->fornecedorOutro)->assertStatus(422);

    // Nada mudou: RMA do 98 aberto, estoque 22; estoque do 99 intacto; nenhum RMA no 99.
    expect(rma5Rma($this->bizId, $id)->estado)->toBe('aberto')
        ->and(rma5Retrato($this))->toBe($this->antes)
        ->and(EstoqueFixture::currentStock($this->r, 0, $this->locOutro))->toBe($estoqueVitima)
        ->and(DB::table('devolucao_rmas')->where('business_id', $this->outroBizId)->count())->toBe(0);
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    rma5ExigeFinanceiro();
    $rma = (int) rma5Abrir($this, $this->item, 2.0)->assertOk()->json('id') ?: (int) DB::table('devolucao_rmas')->where('business_id', $this->bizId)->max('id');
    rma5Post($this, "/vendas/devolucoes/rma/{$rma}/enviar")->assertOk();
    rma5Post($this, "/vendas/devolucoes/rma/{$rma}/resolver", ['resultado' => 'creditado', 'valor_credito' => 150])->assertOk();
    $titulo = (int) rma5Rma($this->bizId, $rma)->titulo_id;
    $ve = function () use ($rma): array {
        $p = rma5Inertia($this, "/vendas/devolucoes/rma?ver={$rma}");

        return [array_sum(array_column($p['abas'], 'n')), collect($p['rmas']['data'])->pluck('valor_credito', 'id')->all(), $p['detalhe']['titulo']['valor'] ?? null, $p['detalhe']['valor_credito'] ?? null];
    };
    $parcelas = fn () => rma5Inertia($this, '/vendas/devolucoes?ver='.$this->ocorrencia->id)['detalhe']['financeiro']['parcelas'];
    DB::table('fin_titulos')->insert(['business_id' => $this->bizId, 'numero' => 'RMA5-1', 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 1000, 'valor_aberto' => 1000, 'emissao' => today(), 'vencimento' => today()->addDays(30),
        'competencia_mes' => today()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $this->venda['transaction_id'], 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now()]);
    expect($ve())->toEqual([1, [$rma => 150], 150, 150])->and($parcelas())->toHaveCount(1);

    // O rastro da devolução mostra as baixas que ela fez no Financeiro.
    $abatida = (int) DB::table('fin_titulos')->where('business_id', $this->bizId)->where('numero', 'RMA5-1')->value('id');
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->bizId, 'titulo_id' => $abatida, 'valor_baixa' => 30, 'data_baixa' => today(), 'meio_pagamento' => 'desconto', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(),
        'devolucao_ocorrencia_id' => $this->ocorrencia->id, 'created_by' => $this->usuario->id, 'created_at' => now()]);
    $baixas = fn () => array_column(app(App\Domain\Devolucao\Services\RazaoDaDevolucao::class)->rastro($this->bizId, $this->ocorrencia->fresh())['baixas'], 'titulo');
    expect($baixas())->toBe(['RMA5-1']);

    $da = Tests\Support\PessoaLimitada::limitar(rma5Usuario($this->bizId, ['access_sell_return']), $tipo);
    rma5Como($this, $da);
    expect($baixas())->toBe([]);
    if ($tipo === 'loja') {
        // De outra loja: nem a lista, nem a gaveta, nem as ações.
        expect($ve())->toEqual([0, [], null, null]);
        rma5Post($this, "/vendas/devolucoes/rma/{$rma}/cancelar", ['motivo' => 'teste'])->assertNotFound();
        Spatie\Permission\Models\Permission::findOrCreate("location.{$this->loc}", 'web');
        $da->givePermissionTo("location.{$this->loc}");
        rma5Como($this, App\User::findOrFail($da->id));
        expect($parcelas())->toHaveCount(1); // a venda é da loja dela
    } else {
        // O RMA não tem centro de custo: aparece, sem o dinheiro que ela não vê no Financeiro.
        expect($parcelas())->toBe([]);
    }
    expect($ve())->toEqual([1, [$rma => null], null, null]);
    DB::table('fin_titulos')->where('id', $titulo)->update(['created_by' => $da->id]);
    expect($ve())->toEqual([1, [$rma => 150], 150, 150]);
})->with(Tests\Support\PessoaLimitada::TIPOS);

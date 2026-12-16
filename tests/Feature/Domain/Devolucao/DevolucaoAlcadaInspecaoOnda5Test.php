<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Services\AprovacaoDaDevolucao;
use App\Domain\Devolucao\Services\InspecaoDaDevolucao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 5 (2026-12-09, decisão do Luiz "8 pode fazer") — aprovação por valor e inspeção:
 *
 *   Aprovação por valor (alçada): acima do limite, o usuário comum não conclui; pede; quem aprova aprova . UC-DVREG-24 · UC-DVOC-35 · UC-DVDES-06
 *   Inspeção no recebimento: laudo por item; avariado vai para Perdas; obrigatória barra sem laudo ....... UC-DVREG-25 · UC-DVOC-36
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. Só colunas novas e configuração nova: nada do que
 * já existe muda (sem backfill).
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V, linha P: 10 un × 100,00 (sem imposto) · estoque de P no local da venda: 20
 *
 *   UC-DVREG-24 · limite 150,00:
 *     devolver 1 P = 100,00 ≤ 150,00 ........................ sem aprovação (não é testado: é o caminho de sempre)
 *     devolver 2 P = 200,00 > 150,00, usuário comum ......... 422 · estoque 20 · nenhuma ocorrência gravada
 *     rascunho com "pedir aprovação" ......................... aprovacao_pedida_em preenchida, estado rascunho
 *     usuário comum aprova ..................................... 422 (só administrador ou sell_return.aprovar)
 *     administrador do 99 aprova o rascunho do 98 .............. 404 (Tier 0)
 *     administrador do 98 aprova ............................... aprovada_total = 200,00
 *     usuário comum conclui com 3 P = 300,00 > 200,00 aprovado .. 422 · estoque 20
 *     usuário comum conclui com 2 P = 200,00 ≤ 200,00 aprovado .. 200 · estoque 20 + 2 = 22
 *
 *   UC-DVREG-25 · inspeção obrigatória:
 *     concluir no balcão devolver 2 P sem laudo .......... 422 · estoque 20
 *     com laudo "avariado" na linha P ...................... 200 · item → Perdas · estoque 20 + 2 − 2 = 20
 *   UC-DVOC-36 · pela gaveta (aguardando o recebimento), 1 P motivo defeito (local da venda):
 *     receber sem laudo ........................................ 422 · estoque 20
 *     receber com laudo de um item de outra ocorrência ......... 422 · estoque 20
 *     receber com laudo "conforme" e observação ................ 200 · estoque 20 + 1 = 21 · laudo na gaveta
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dv5Json(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dv5Usuario(int $bizId, array $permissoes, bool $admin = false): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DV5 Alcada',
        'username' => 'dv5_' . uniqid(),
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
    if ($admin) {
        $user->assignRole(Role::firstOrCreate(['name' => 'Admin#' . $bizId, 'guard_name' => 'web'], ['business_id' => $bizId]));
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function dv5Como(object $test, User $user): void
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

function dv5Devolver(int $linha, float $qtd, string $motivo = 'defeito'): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'devolver', 'quantidade' => $qtd, 'motivo' => $motivo, 'causa' => 'producao'];
}

function dv5Post(object $t, string $url, array $corpo = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(dv5Json())->post($url, $corpo);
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
    if (! Schema::hasColumn('devolucao_ocorrencias', 'aprovada_total') || ! Schema::hasColumn('devolucao_ocorrencia_itens', 'inspecao_condicao')) {
        $this->markTestSkipped('Migração da onda 5 ausente (aprovação e inspeção da devolução).');
    }

    Storage::fake();
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o Tier 0 é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 20.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 10.0, 100.00);
    $this->linhaP = (int) $this->venda['sell_line_id'];
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DV5-' . uniqid(), 'status' => 'final', 'total_before_tax' => 1000.00, 'final_total' => 1000.00,
    ]);
    $this->usuario = dv5Usuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    // O crédito exige cliente cadastrado (o Cliente padrão é de todos): sem ele o 422 seria do crédito.
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DV5 Cliente ' . uniqid(),
        'contact_id' => 'DV5-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['contact_id' => $cliente]);
    // Lote de compra em L: 30 un, 10 casadas com a venda (o que a venda real grava). Sem ele o
    // ajuste da perda (Avariado) não tem lote para casar.
    $variacao = $this->p->variations[0]['variation_id'];
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $this->loc, 'payment_status' => 'paid', 'transaction_date' => now()->subDays(2),
        'total_before_tax' => 180, 'final_total' => 180, 'created_by' => $this->usuario->id,
        'essentials_duration' => 0, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    $lote = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compraId, 'product_id' => $this->p->productId, 'variation_id' => $variacao,
        'quantity' => 30, 'quantity_sold' => 10, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 6, 'purchase_price_inc_tax' => 6, 'item_tax' => 0,
        'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    DB::table('transaction_sell_lines_purchase_lines')->insert([
        'sell_line_id' => $this->linhaP, 'purchase_line_id' => $lote,
        'quantity' => 10, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->estoque = fn () => EstoqueFixture::currentStock($this->p, 0, $this->loc);
    $this->ocorrencias = fn () => DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)
        ->where('origem_transaction_id', $this->venda['transaction_id'])->where('estado', '!=', 'rascunho')->count();
    $this->urlVenda = "/vendas/devolucoes/venda/{$this->venda['transaction_id']}";
    dv5Como($this, $this->usuario);
});

// ── Aprovação por valor (alçada) ────────────────────────────────────────────────────────────

it('UC-DVREG-24 · UC-DVOC-35 · UC-DVDES-06 [E0][T0] acima de 150,00 o usuário comum pede; o administrador aprova até 200,00; 300,00 volta a barrar; 200,00 conclui (20 → 22)', function () {
    app(AprovacaoDaDevolucao::class)->salvarLimite($this->bizId, 150.00);
    expect(($this->estoque)())->toBe(20.0);

    // 2 P = 200,00 > 150,00: recusa e nada é gravado.
    dv5Post($this, "{$this->urlVenda}/concluir", ['itens' => [dv5Devolver($this->linhaP, 2)], 'financeiro' => ['opcao' => 'credito']])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'precisa de aprovação'));
    expect(($this->estoque)())->toBe(20.0)->and(($this->ocorrencias)())->toBe(0);

    // Pede a aprovação: o rascunho guarda o pedido.
    $r = dv5Post($this, "{$this->urlVenda}/rascunho", ['itens' => [dv5Devolver($this->linhaP, 2)], 'pedir_aprovacao' => true])->assertOk();
    $id = (int) $r->json('ocorrencia.id');
    $rascunho = DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $id)->first();
    expect($rascunho->estado)->toBe('rascunho')
        ->and($rascunho->aprovacao_pedida_em)->not->toBeNull()
        ->and((int) $rascunho->aprovacao_pedida_por)->toBe((int) $this->usuario->id)
        ->and($rascunho->aprovada_em)->toBeNull();

    // O usuário comum não aprova.
    dv5Post($this, "/vendas/devolucoes/{$id}/aprovar")->assertStatus(422);
    expect(DB::table('devolucao_ocorrencias')->where('id', $id)->value('aprovada_em'))->toBeNull();

    // Tier 0: o administrador do 99 nem enxerga o rascunho do 98.
    dv5Como($this, dv5Usuario($this->outroBizId, ['access_sell_return', 'access_all_locations'], admin: true));
    dv5Post($this, "/vendas/devolucoes/{$id}/aprovar")->assertNotFound();
    expect(DB::table('devolucao_ocorrencias')->where('id', $id)->value('aprovada_em'))->toBeNull();

    // O administrador do 98 aprova até o total de agora: 200,00.
    dv5Como($this, dv5Usuario($this->bizId, ['access_sell_return', 'access_all_locations'], admin: true));
    dv5Post($this, "/vendas/devolucoes/{$id}/aprovar")->assertOk();
    expect(round((float) DB::table('devolucao_ocorrencias')->where('id', $id)->value('aprovada_total'), 2))->toBe(200.0);

    // De volta ao usuário comum: 3 P = 300,00 passa do aprovado (200,00) → 422, estoque intacto.
    dv5Como($this, $this->usuario);
    dv5Post($this, "{$this->urlVenda}/concluir", ['rascunho_id' => $id, 'itens' => [dv5Devolver($this->linhaP, 3)], 'financeiro' => ['opcao' => 'credito']])
        ->assertStatus(422);
    expect(($this->estoque)())->toBe(20.0)->and(($this->ocorrencias)())->toBe(0);

    // 2 P = 200,00, dentro do aprovado: conclui. 20 + 2 = 22.
    dv5Post($this, "{$this->urlVenda}/concluir", ['rascunho_id' => $id, 'itens' => [dv5Devolver($this->linhaP, 2)], 'financeiro' => ['opcao' => 'credito']])
        ->assertOk();
    expect(($this->estoque)())->toBe(22.0)->and(($this->ocorrencias)())->toBe(1);

    // Tier 0: o limite é da empresa; a 99 segue sem aprovação.
    expect(app(AprovacaoDaDevolucao::class)->limite($this->outroBizId))->toBeNull();
});

// ── Inspeção no recebimento ─────────────────────────────────────────────────────────────────

it('UC-DVREG-25 [E0] inspeção obrigatória no balcão: sem laudo 422; avariado vai para Perdas (20 + 2 − 2 = 20)', function () {
    app(InspecaoDaDevolucao::class)->salvarObrigatoria($this->bizId, true);

    dv5Post($this, "{$this->urlVenda}/concluir", ['itens' => [dv5Devolver($this->linhaP, 2)], 'financeiro' => ['opcao' => 'credito']])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'inspeção é obrigatória'));
    expect(($this->estoque)())->toBe(20.0)->and(($this->ocorrencias)())->toBe(0);

    $r = dv5Post($this, "{$this->urlVenda}/concluir", [
        'itens' => [dv5Devolver($this->linhaP, 2)],
        'financeiro' => ['opcao' => 'credito'],
        'inspecao' => [$this->linhaP => ['condicao' => 'avariado', 'obs' => 'Chegou rasgado']],
    ])->assertOk();
    $item = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', (int) $r->json('ocorrencia.id'))->first();
    expect($item->inspecao_condicao)->toBe('avariado')
        ->and($item->inspecao_obs)->toBe('Chegou rasgado')
        ->and($item->destino_tipo)->toBe('perda')
        ->and((int) $item->inspecionado_por)->toBe((int) $this->usuario->id)
        // Entrou 2 no local da venda e saiu 2 no ajuste de perda.
        ->and(($this->estoque)())->toBe(20.0);

    // Tier 0: a obrigação é da empresa.
    expect(app(InspecaoDaDevolucao::class)->obrigatoria($this->outroBizId))->toBeFalse();
});

it('UC-DVREG-25 [E0] avariado sem lote de compra para casar: 422 em português e nada gravado (estoque 20, nenhuma ocorrência)', function () {
    app(InspecaoDaDevolucao::class)->salvarObrigatoria($this->bizId, true);
    // Tira o lote: o ajuste da perda não tem com o que casar (PurchaseSellMismatch).
    DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $this->linhaP)->delete();
    DB::table('purchase_lines')->where('product_id', $this->p->productId)->delete();

    dv5Post($this, "{$this->urlVenda}/concluir", [
        'itens' => [dv5Devolver($this->linhaP, 2)],
        'financeiro' => ['opcao' => 'credito'],
        'inspecao' => [$this->linhaP => ['condicao' => 'avariado']],
    ])->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'não fecha com as compras'));
    expect(($this->estoque)())->toBe(20.0)->and(($this->ocorrencias)())->toBe(0);
});

it('UC-DVOC-36 [E0] receber pela gaveta com inspeção obrigatória: sem laudo 422; item de outra ocorrência 422; conforme recebe (20 → 21) e aparece na gaveta', function () {
    app(InspecaoDaDevolucao::class)->salvarObrigatoria($this->bizId, true);

    // Confirma sem a mercadoria (o laudo é dado no recebimento).
    $r = dv5Post($this, "{$this->urlVenda}/concluir", ['itens' => [dv5Devolver($this->linhaP, 1)], 'financeiro' => ['opcao' => 'credito'], 'receber_agora' => false])
        ->assertOk();
    $id = (int) $r->json('ocorrencia.id');
    expect($r->json('ocorrencia.estado'))->toBe('aguardando_recebimento')->and(($this->estoque)())->toBe(20.0);
    $itemId = (int) DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $id)->value('id');

    dv5Post($this, "/vendas/devolucoes/{$id}/receber")->assertStatus(422);
    expect(($this->estoque)())->toBe(20.0);

    dv5Post($this, "/vendas/devolucoes/{$id}/receber", ['inspecao' => [$itemId + 999999 => ['condicao' => 'conforme']]])->assertStatus(422);
    expect(($this->estoque)())->toBe(20.0);

    dv5Post($this, "/vendas/devolucoes/{$id}/receber", ['inspecao' => [$itemId => ['condicao' => 'conforme', 'obs' => 'Lacre ok']]])->assertOk();
    expect(($this->estoque)())->toBe(21.0)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $id)->value('estado'))->not->toBe('aguardando_recebimento');

    // A gaveta mostra o laudo.
    $manifest = public_path('build-inertia/manifest.json');
    $pagina = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get("/vendas/devolucoes?ver={$id}");
    $pagina->assertStatus(200);
    $detalhe = json_decode($pagina->getContent(), true)['props']['detalhe'];
    expect($detalhe['itens'][0]['inspecao']['condicao'])->toBe('conforme')
        ->and($detalhe['itens'][0]['inspecao']['rotulo'])->toBe('Conforme')
        ->and($detalhe['itens'][0]['inspecao']['obs'])->toBe('Lacre ok')
        ->and($detalhe['inspecao']['obrigatoria'])->toBeTrue();
});

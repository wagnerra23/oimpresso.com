<?php

declare(strict_types=1);
// Cobre UC-VLOJ-358 a UC-VLOJ-362 (ajuste e bainha: da peça vendida à entrega).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: venda de 2 calças P a 100,00 (200,00). Bainha cobrada: 20,00 numa venda à parte; a peça não mexe no estoque de novo. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null, 'repair_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'ajuste_de_peca', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->calca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->loja => 5.0]);
    $this->venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->calca, 0, 2, 100)], 200, ['cash' => 200]);
    expect($this->venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $this->linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->value('id');
    $bainha = EstoqueFixture::singleProduct($this->biz, false);
    DB::table('products')->where('id', $bainha->productId)->update(['name' => 'Bainha VLOJ']);
    $this->servico = (int) $bainha->variations[0]['variation_id'];
    $this->mandar = fn (array $mais = []) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/ajustes', $mais + ['linha' => $this->linha, 'o_que' => 'Bainha <b>98 cm</b>', 'prazo' => now()->addDays(3)->toDateString(), 'costureira' => 'Dona Fictícia']);
    $this->tela = fn (string $q = '') => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get('/loja/ajustes'.$q);
    $this->saldo = fn () => EstoqueFixture::currentStock($this->calca, 0, $this->loja);
});

it('UC-VLOJ-358 · a ordem nasce da peça da venda, com prazo e costureira; não passa das unidades vendidas; desligada não existe', function () {
    $venda = ($this->tela)('?venda='.$this->venda)->assertOk()->assertJsonPath('component', 'Loja/Ajustes/Index')->json('props.venda');
    expect($venda['pecas'][0]['linha'])->toBe($this->linha)->and((float) $venda['pecas'][0]['livres'])->toBe(2.0);
    expect($this->flushHeaders()->getJson("/sells/{$this->venda}/sheet-data")->assertOk()->json('ajuste_da_peca'))->toBe("/loja/ajustes?venda={$this->venda}");

    $id = (int) ($this->mandar)()->assertOk()->json('id');
    $o = DB::table('repair_job_sheets')->where('id', $id)->first();
    expect([(int) $o->business_id, (int) $o->contact_id, (int) $o->location_id, substr($o->delivery_date, 0, 10), $o->loja_executor, (float) $o->estimated_cost])
        ->toBe([$this->biz, $this->cliente, $this->loja, now()->addDays(3)->toDateString(), 'Dona Fictícia', 0.0]);
    // Os rótulos do vestuário entram sozinhos na empresa que não tinha nenhum.
    expect((string) DB::table('business')->where('id', $this->biz)->value('repair_settings'))->toContain('Costureira');
    ($this->mandar)()->assertOk();
    ($this->mandar)()->assertStatus(422)->assertJsonPath('message', 'Todas as unidades desta peça já estão em ajuste ou foram devolvidas.');
    ($this->mandar)(['prazo' => now()->subDay()->toDateString()])->assertStatus(422);

    $this->regras->definir($this->biz, 'ajuste_de_peca', false);
    ($this->mandar)()->assertNotFound();
    expect($this->getJson("/sells/{$this->venda}/sheet-data")->json('ajuste_da_peca'))->toBeNull();
});

it('UC-VLOJ-359 · fica pronto, aparece na lista de prontos com o aviso escrito, e o papel da costureira escapa o texto', function () {
    $id = (int) ($this->mandar)()->json('id');
    DB::table('repair_job_sheets')->where('id', $id)->update(['delivery_date' => now()->subDay()]);
    expect(($this->tela)()->json('props.ajustes.0.atrasado'))->toBeTrue();
    $this->flushHeaders()->get("/loja/ajustes/{$id}/papel")->assertOk()->assertSee('Dona Fictícia')->assertSee('Bainha <b>98 cm</b>')->assertDontSee('<b>98', false);
    $this->postJson("/loja/ajustes/{$id}/entregar", [])->assertStatus(422)->assertJsonPath('message', 'Marque o ajuste como pronto antes de entregar.');
    $this->postJson("/loja/ajustes/{$id}/situacao", ['pronto' => true])->assertOk();
    $props = ($this->tela)('?situacao=pronto')->json('props');
    expect($props['contagem'])->toBe(['costureira' => 0, 'pronto' => 1, 'entregue' => 0])->and($props['ajustes'][0]['mensagem'])->toContain('está pronto, pode vir buscar')->and($props['ajustes'][0]['atrasado'])->toBeFalse();
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('UC-VLOJ-360 · cobrado vira uma venda do serviço, uma vez só, sem mexer no estoque da peça', function () {
    ($this->mandar)(['servico_id' => $this->servico, 'valor' => 0])->assertStatus(422);
    $id = (int) ($this->mandar)(['servico_id' => $this->servico, 'valor' => 20])->assertOk()->json('id');
    $this->postJson("/loja/ajustes/{$id}/situacao", ['pronto' => true]);
    expect(($this->tela)('?situacao=pronto')->json('props.ajustes.0.mensagem'))->toContain('R$ 20,00');
    $this->flushHeaders();
    $cobranca = (int) $this->postJson("/loja/ajustes/{$id}/entregar", ['forma' => 'pix'])->assertOk()->json('venda_id');
    expect((int) $this->postJson("/loja/ajustes/{$id}/entregar", ['forma' => 'pix'])->assertOk()->json('venda_id'))->toBe($cobranca);
    $t = DB::table('transactions')->where('id', $cobranca)->first();
    // 200,00 da calça + 20,00 da bainha = 220,00 em duas vendas; saldo 5 − 2 = 3.
    expect([(float) $t->final_total, $t->payment_status, (int) $t->repair_job_sheet_id])->toBe([20.0, 'paid', $id])
        ->and((float) DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->sum('final_total'))->toBe(220.0)->and(($this->saldo)())->toBe(3.0);
});

it('UC-VLOJ-361 · cortesia é entregue sem cobrar nada, e a peça pode voltar para outro ajuste', function () {
    $id = (int) ($this->mandar)()->json('id');
    $this->postJson("/loja/ajustes/{$id}/situacao", ['pronto' => true]);
    expect($this->postJson("/loja/ajustes/{$id}/entregar", [])->assertOk()->json('venda_id'))->toBeNull()
        ->and(DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count())->toBe(1);
    $this->postJson("/loja/ajustes/{$id}/situacao", ['pronto' => false])->assertStatus(422);
    expect((float) ($this->tela)('?venda='.$this->venda)->json('props.venda.pecas.0.livres'))->toBe(2.0);
});

it('UC-VLOJ-362 · [T0] a empresa vizinha não manda, não vê e não entrega o ajuste', function () {
    $id = (int) ($this->mandar)()->json('id');
    $this->regras->definir($this->vizinha, 'ajuste_de_peca', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededSupportClientTenant()));
    ($this->mandar)()->assertStatus(422)->assertJsonPath('message', 'Peça não encontrada nesta venda.');
    $this->postJson("/loja/ajustes/{$id}/situacao", ['pronto' => true])->assertNotFound();
    $this->postJson("/loja/ajustes/{$id}/entregar", [])->assertNotFound();
    $this->get("/loja/ajustes/{$id}/papel")->assertNotFound();
    $props = ($this->tela)('?venda='.$this->venda)->json('props');
    expect($props['venda'])->toBeNull()->and($props['ajustes'])->toBe([]);
});

it('UC-VLOJ-605 · seis cliques em mandar para a costureira abrem uma ordem só', function () {
    $corpo = ['linha' => $this->linha, 'o_que' => 'Bainha 98 cm', 'prazo' => now()->addDays(3)->toDateString(), 'costureira' => 'Dona Fictícia'];
    array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-ajuste')->postJson('/loja/ajustes', $corpo)->assertOk(), range(1, 6));
    expect(DB::table('repair_job_sheets')->where('loja_linha_id', $this->linha)->count())->toBe(1);
});

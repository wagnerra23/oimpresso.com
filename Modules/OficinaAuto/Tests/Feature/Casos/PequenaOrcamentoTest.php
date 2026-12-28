<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\WithSeededTenant;
use Tests\Support\OficinaFixture;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped("Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).");
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

/** Casos da oficina pequena: orçamento, aprovação e preço (funções `orcamento` e `venda`). */
function linhasDaVenda(int $venda): \Illuminate\Support\Collection
{
    return DB::table('transaction_sell_lines')->where('transaction_id', $venda)->get();
}

it('P34 · a venda da OS leva a peça com quantidade e preço, no mesmo total de antes', function () {
    [$antes] = $this->f->osOrcada('pronto_retirada');
    $semLinha = $this->f->venda($antes);
    $this->f->ligar('venda');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $v = $this->f->venda($os);
    $linhas = linhasDaVenda((int) $v->id);
    expect((float) $v->final_total)->toBe((float) $semLinha->final_total)->toBe(480.0)
        ->and($v->location_id)->not->toBeNull()->and($linhas)->toHaveCount(1)
        ->and((int) $linhas[0]->product_id)->toBe($this->f->peca->productId)->and((float) $linhas[0]->quantity)->toBe(2.0)->and((float) $linhas[0]->unit_price_inc_tax)->toBe(150.0)
        ->and($v->additional_expense_key_1)->toBe('Mão de obra da OS')->and((float) $v->additional_expense_value_1)->toBe(180.0)
        ->and($this->f->saldo())->toBe(6.0)
        ->and((float) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->value('valor_total'))->toBe(480.0);
});

it('P34 · peça sem cadastro e serviço de terceiro também entram no total', function () {
    $this->f->ligar('venda');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'items', ['tipo' => 'peca', 'descricao' => 'Parafuso', 'quantidade' => 3, 'valor_unitario' => 1.33])->assertCreated();
    $this->f->fazer('post', $os, 'items', ['tipo' => 'servico_terceiro', 'descricao' => 'Retífica', 'quantidade' => 1, 'valor_unitario' => 250])->assertCreated();
    $this->f->ate($os, 'pronto_retirada');
    $v = $this->f->venda($os);
    $soma = array_sum(array_map(fn ($n) => (float) $v->{"additional_expense_value_{$n}"}, [1, 2, 3, 4]));
    expect((float) $v->final_total)->toBe(733.99)->and(round($soma + (float) $v->total_before_tax, 2))->toBe(733.99)->and((float) $v->total_before_tax)->toBe(300.0);
});

it('P20 · peça não usada, tirada antes de fechar, não é cobrada nem baixada', function () {
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->f->fazer('delete', $os, "items/{$itens['peca']}")->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    expect((float) $this->f->venda($os)->final_total)->toBe(180.0)->and($this->f->saldo())->toBe(10.0);
});

it('P06 · desconto é repartido entre os itens, no centavo, e zero devolve o preço cheio', function () {
    $this->f->ligar('orcamento', 'venda');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'desconto', ['valor' => 33.33, 'motivo' => 'Cliente antigo'])->assertOk()->assertJsonPath('total', 446.67);
    $this->f->fazer('post', $os, 'desconto', ['valor' => 48, 'motivo' => 'Ajuste'])->assertOk()->assertJsonPath('total', 432);
    $this->f->fazer('post', $os, 'desconto', ['valor' => 0, 'motivo' => 'Sem desconto'])->assertOk()->assertJsonPath('total', 480);
    $this->f->fazer('post', $os, 'desconto', ['valor' => 20.01, 'motivo' => 'Final'])->assertOk();
    $this->f->fazer('post', $os, 'desconto', ['valor' => 481, 'motivo' => 'Erro'])->assertStatus(422);
    $this->f->ate($os, 'pronto_retirada');
    expect((float) $this->f->venda($os)->final_total)->toBe(459.99);
});

it('M30 · desconto acima do limite pede gerente', function () {
    $this->f->ligar('orcamento');
    $this->f->ajustar(['desconto_max_pct' => 5]);
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    $this->f->fazer('post', $os, 'desconto', ['valor' => 24, 'motivo' => 'Dentro'])->assertOk();
    $this->f->fazer('post', $os, 'desconto', ['valor' => 24.01, 'motivo' => 'Acima'])->assertStatus(422);
    expect((float) DB::table('oficina_service_order_items')->where('service_order_id', $os)->sum('valor_total'))->toBe(456.0);
    $this->f->como($this->f->gerente);
    $this->f->fazer('post', $os, 'desconto', ['valor' => 100, 'motivo' => 'Gerente'])->assertOk()->assertJsonPath('total', 380);
});

it('P07 e G26 · serviço pronto lança peça, mão de obra, tempo e garantia de uma vez, igual em toda unidade', function () {
    $this->f->ligar('orcamento');
    $id = $this->postJson('/oficina-auto/servicos', ['nome' => 'Troca de óleo', 'minutos' => 40, 'garantia_dias' => 60, 'itens' => [
        ['tipo' => 'peca', 'descricao' => 'Filtro', 'quantidade' => 1, 'valor_unitario' => 35, 'product_id' => $this->f->peca->productId],
        ['tipo' => 'mao_obra', 'descricao' => 'Troca', 'quantidade' => 1, 'valor_unitario' => 80]]])->assertOk()->json('id');
    $os = $this->f->os();
    $itens = $this->f->fazer('post', $os, 'servico', ['servico_id' => $id])->assertOk()->json('itens');
    expect($itens)->toHaveCount(2)->and((float) DB::table('oficina_service_order_items')->where('service_order_id', $os)->sum('valor_total'))->toBe(115.0)
        ->and((int) $this->f->ficha($itens[1])->minutos_previstos)->toBe(40)->and((int) $this->f->ficha($itens[0])->garantia_dias)->toBe(60);
    // uma tabela só na empresa: não há preço por unidade para sair diferente
    $this->getJson('/oficina-auto/servicos')->assertOk()->assertJsonCount(1, 'servicos')->assertJsonPath('servicos.0.total', 115);
    expect(\Illuminate\Support\Facades\Schema::hasColumn('oficina_servicos', 'location_id'))->toBeFalse();
});

it('P10 e P12 · cliente aprova parte; o recusado sai da conta, fica no carro e volta na próxima visita', function () {
    $this->f->ligar('orcamento');
    $v = $this->f->veiculo();
    [$os, $itens] = $this->f->osOrcada('aguardando_aprovacao', $v);
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Cliente Exemplo', 'meio' => 'telefone', 'itens' => [$itens['mao_obra']]])->assertOk();
    $this->f->acao($os, 'aprovar_executar')->assertOk();
    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect((float) $this->f->venda($os)->final_total)->toBe(180.0)->and($this->f->saldo())->toBe(10.0);

    $aviso = $this->getJson("/oficina-auto/avisos-da-abertura?vehicle_id={$v}")->json('avisos.0');
    expect($aviso['tipo'])->toBe('recusado')->and($aviso['texto'])->toContain('Pastilha de freio')->toContain('300,00');
    $nova = $this->f->os($v);
    $recusado = (int) DB::table('oficina_servicos_recusados')->where('vehicle_id', $v)->value('id');
    $this->f->fazer('post', $nova, "recusados/{$recusado}")->assertOk();
    $this->f->fazer('post', $nova, "recusados/{$recusado}")->assertStatus(422);
    expect((float) DB::table('oficina_service_order_items')->where('service_order_id', $nova)->sum('valor_total'))->toBe(300.0)
        ->and($this->getJson("/oficina-auto/avisos-da-abertura?vehicle_id={$v}")->json('avisos'))->toBe([]);
});

it('P10 · pelo link com PIN o cliente também aprova só parte', function () {
    $this->f->ligar('orcamento');
    [$os, $itens] = $this->f->osOrcada('aguardando_aprovacao');
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao");
    $ordem = \Modules\OficinaAuto\Entities\ServiceOrder::findOrFail($os);
    $link = app(\Modules\OficinaAuto\Services\AprovacaoOsService::class)->gerarTokenAprovacao($ordem);
    $this->f->como(null);
    $this->post("/aprovar-os/{$link['token']}", ['pin' => $link['pin'], 'decisao' => 'conferir']);
    $orcamento = $this->get("/aprovar-os/{$link['token']}")->assertOk()->viewData('page')['props']['orcamento'];
    expect($orcamento['por_item'])->toBeTrue()->and(array_column($orcamento['itens'], 'id'))->toBe([$itens['peca'], $itens['mao_obra']]);
    $this->post("/aprovar-os/{$link['token']}", ['decisao' => 'aprovar', 'itens' => [$itens['peca']]])->assertSessionHas('success');
    expect($this->f->linha($os)->status)->toBe('aprovada')
        ->and(DB::table('oficina_service_order_items')->where('service_order_id', $os)->whereNull('deleted_at')->pluck('id')->all())->toBe([$itens['peca']]);
});

it('P14 · link vencido não aprova', function () {
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao");
    $link = app(\Modules\OficinaAuto\Services\AprovacaoOsService::class)->gerarTokenAprovacao(\Modules\OficinaAuto\Entities\ServiceOrder::findOrFail($os));
    $this->travel(8)->days();
    $this->post("/aprovar-os/{$link['token']}", ['pin' => $link['pin'], 'decisao' => 'aprovar'])->assertSessionHas('error');
    expect($this->f->linha($os)->status)->toBe('orcamento');
});

it('P15 · aprovação por telefone ou balcão guarda quem, por onde, quando e o valor', function () {
    $this->f->ligar('orcamento');
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Maria Exemplo'])->assertStatus(422);
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Maria Exemplo', 'meio' => 'balcao'])->assertOk();
    $e = DB::table('oficina_os_eventos')->where('service_order_id', $os)->where('tipo', 'aprovacao')->sole();
    expect(json_decode($e->dados, true))->toMatchArray(['nome' => 'Maria Exemplo', 'meio' => 'balcao', 'total' => 480])
        ->and((int) $e->user_id)->toBe((int) $this->f->gerente->id)->and($this->f->linha($os)->approval_decision)->toBe('approved');
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'De novo', 'meio' => 'balcao'])->assertStatus(422);
});

it('P48 · recusar item de segurança exige o nome de quem está ciente', function () {
    $this->f->ligar('orcamento');
    [$os, $itens] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['seguranca' => true])->assertOk();
    $sim = ['nome' => 'Cliente Exemplo', 'meio' => 'balcao', 'itens' => [$itens['mao_obra']]];
    $this->f->fazer('post', $os, 'aprovacao', $sim)->assertStatus(422);
    expect($this->f->linha($os)->status)->not->toBe('aprovada');
    $this->f->fazer('post', $os, 'aprovacao', $sim + ['ciencia' => 'Cliente Exemplo'])->assertOk();
    $r = DB::table('oficina_servicos_recusados')->where('service_order_id', $os)->sole();
    expect($r->ciencia_de)->toBe('Cliente Exemplo')->and((bool) $r->seguranca)->toBeTrue();
});

it('P50 · óleo por litro baixa a fração, e o material de consumo entra com teto, numa linha só', function () {
    $this->f->ligar('orcamento');
    $this->f->ajustar(['consumo_pct' => 5, 'consumo_teto' => 20]);
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'items', ['tipo' => 'peca', 'descricao' => 'Óleo por litro', 'quantidade' => 3.5, 'valor_unitario' => 40, 'product_id' => $this->f->peca->productId])->assertCreated();
    $this->f->fazer('post', $os, 'consumo')->assertOk()->assertJsonPath('valor', 9);
    $this->f->fazer('post', $os, 'items', ['tipo' => 'mao_obra', 'descricao' => 'Motor', 'quantidade' => 10, 'valor_unitario' => 120])->assertCreated();
    $this->f->fazer('post', $os, 'consumo')->assertOk()->assertJsonPath('valor', 20);
    expect(DB::table('oficina_service_order_items')->where('service_order_id', $os)->where('descricao', 'Material de consumo')->whereNull('deleted_at')->count())->toBe(1);
    $this->f->ate($os, 'pronto_retirada');
    expect((float) $this->f->venda($os)->final_total)->toBe(1840.0)->and($this->f->saldo())->toBe(4.5);
});

it('M31 · taxa de aprovação e valor médio da OS', function () {
    $this->f->ligar('orcamento', 'controle');
    foreach ([1, 2] as $n) {
        [$os] = $this->f->osOrcada('aguardando_aprovacao');
        $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Cliente', 'meio' => 'balcao'])->assertOk();
        $this->f->acao($os, 'aprovar_executar')->assertOk();
        $this->f->acao($os, 'concluir_servico')->assertOk();
    }
    [$nao] = $this->f->osOrcada('aguardando_aprovacao');
    DB::table('service_orders')->where('id', $nao)->update(['approval_decision' => 'declined', 'approval_decided_at' => now()]);
    $this->getJson('/oficina-auto/indicadores')->assertOk()->assertJson(['decididas' => 3, 'aprovadas' => 2, 'taxa' => 66.7, 'os_cobradas' => 2, 'valor_medio' => 480]);
});

it('P13 e P39 · com as funções ligadas, o que entra depois do sim no balcão também pede novo sim', function () {
    $this->f->ligar('orcamento');
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Cliente', 'meio' => 'balcao'])->assertOk();
    $this->f->acao($os, 'aprovar_executar')->assertOk();
    $this->f->fazer('post', $os, 'desconto', ['valor' => 20, 'motivo' => 'Cortesia'])->assertOk()->assertJsonPath('precisa_nova_aprovacao', false);
    $this->f->ajustar(['consumo_pct' => 10]);
    $this->f->fazer('post', $os, 'consumo')->assertOk()->assertJsonPath('precisa_nova_aprovacao', true);
    $this->f->acao($os, 'concluir_servico', false)->assertStatus(422);
    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Cliente', 'meio' => 'telefone'])->assertOk();
    $this->f->acao($os, 'concluir_servico', false)->assertOk();
});

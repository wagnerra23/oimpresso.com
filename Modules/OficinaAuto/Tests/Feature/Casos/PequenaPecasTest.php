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

/** Casos da oficina pequena: peças, custo e lucro (função `pecas`). */
function marcar($f, int $os, int $item, array $dados)
{
    return $f->fazer('patch', $os, "items/{$item}/ficha", $dados);
}

it('P16 · avisa quando falta peça, e a conclusão baixa uma vez só', function () {
    $this->f->ligar('pecas', 'venda');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 12])->assertOk();
    $faltas = $this->f->fazer('get', $os, 'recursos')->assertOk()->json('faltas');
    expect($faltas)->toHaveCount(1)->and((float) $faltas[0]['faltou'])->toBe(2.0);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 2])->assertOk();
    $this->f->ate($os, 'entregue');
    expect($this->f->saldo())->toBe(8.0)->and($this->f->fazer('get', $os, 'recursos')->json('faltas'))->toBe([]);
});

it('P16 · peça usada além do saldo deixa a falta à vista, e cancelar volta ao que era', function () {
    $this->f->ligar('pecas', 'venda', 'controle');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 12])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    expect($this->f->saldo())->toBe(-2.0);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Quantidade errada'])->assertOk();
    expect($this->f->saldo())->toBe(10.0);
});

it('P17 · peça trazida pelo cliente fica na OS sem cobrar nem baixar', function (array $funcoes) {
    $this->f->ligar(...$funcoes);
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    marcar($this->f, $os, $itens['peca'], ['origem' => 'cliente'])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    expect((float) $this->f->venda($os)->final_total)->toBe(180.0)->and($this->f->saldo())->toBe(10.0)
        ->and(DB::table('oficina_service_order_items')->where('id', $itens['peca'])->whereNull('deleted_at')->exists())->toBeTrue();
})->with(['venda simples' => [['pecas']], 'venda detalhada' => [['pecas', 'venda']]]);

it('P18 e P19 · peça encomendada com previsão, e a que passou do prazo aparece como atrasada', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    marcar($this->f, $os, $itens['peca'], ['origem' => 'encomenda', 'previsto_para' => now()->addDays(2)->toDateString()])->assertOk();
    $lista = $this->getJson('/oficina-auto/encomendas')->assertOk()->json('encomendas');
    expect($lista)->toHaveCount(1)->and($lista[0]['os'])->toBe($os)->and($lista[0]['atrasada'])->toBeFalse()
        ->and($this->getJson('/oficina-auto/encomendas?atrasadas=1')->json('encomendas'))->toBe([]);
    $this->travel(3)->days();
    expect($this->getJson('/oficina-auto/encomendas?atrasadas=1')->json('encomendas.0.atrasada'))->toBeTrue();
    $this->f->fazer('post', $os, "items/{$itens['peca']}/receber", ['custo' => 70])->assertOk();
    expect($this->getJson('/oficina-auto/encomendas')->json('encomendas'))->toBe([]);
});

it('P45 · avisa quando a peça custa mais do que o orçado', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    marcar($this->f, $os, $itens['peca'], ['custo_previsto' => 60])->assertOk();
    expect($this->f->fazer('post', $os, "items/{$itens['peca']}/receber", ['custo' => 60])->assertOk()->json('aviso'))->toBeNull()
        ->and($this->f->fazer('post', $os, "items/{$itens['peca']}/receber", ['custo' => 85.5])->json('aviso'))->toContain('25,50');
});

it('P46 e P47 · condição da peça vai para o cliente aprovar e o destino da peça antiga sai no papel', function () {
    $this->f->ligar('pecas', 'orcamento');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    marcar($this->f, $os, $itens['peca'], ['condicao' => 'nova em folha'])->assertStatus(422);
    marcar($this->f, $os, $itens['peca'], ['condicao' => 'recondicionada', 'peca_velha' => 'entregue'])->assertOk();
    $html = $this->get("/oficina-auto/ordens-servico/{$os}/print", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('receipt.html_content');
    expect($html)->toContain('Pastilha de freio: recondicionada, peça antiga: entregue');
    $this->f->ate($os, 'aguardando_aprovacao');
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao");
    $link = app(\Modules\OficinaAuto\Services\AprovacaoOsService::class)->gerarTokenAprovacao(\Modules\OficinaAuto\Entities\ServiceOrder::findOrFail($os));
    $this->post("/aprovar-os/{$link['token']}", ['pin' => $link['pin'], 'decisao' => 'conferir']);
    expect($this->get("/aprovar-os/{$link['token']}")->viewData('page')['props']['orcamento']['itens'][0]['condicao'])->toBe('recondicionada');
});

it('P56 e P57 · serviço de terceiro tem fornecedor, custo e prazo, e a diferença aparece no lucro', function () {
    $this->f->ligar('pecas');
    $os = $this->f->os();
    $retifica = $this->f->contato('Retífica Exemplo');
    $item = $this->f->fazer('post', $os, 'items', ['tipo' => 'servico_terceiro', 'descricao' => 'Retífica', 'quantidade' => 1, 'valor_unitario' => 500])->json('id');
    marcar($this->f, $os, $item, ['fornecedor_id' => $retifica, 'custo_previsto' => 300, 'previsto_para' => now()->subDay()->toDateString()])->assertOk();
    expect($this->getJson('/oficina-auto/encomendas?atrasadas=1')->json('encomendas.0'))->toMatchArray(['descricao' => 'Retífica', 'fornecedor' => 'Retífica Exemplo', 'atrasada' => true])
        ->and((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.lucro'))->toBe(200.0);
    expect($this->f->fazer('post', $os, "items/{$item}/receber", ['custo' => 380])->json('aviso'))->toContain('80,00');
    expect((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.lucro'))->toBe(120.0);
});

it('P59 · casco da peça à base de troca fica pendente até voltar', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('pronto_retirada');
    marcar($this->f, $os, $itens['peca'], ['casco_valor' => 80])->assertStatus(422); // depois de cobrada não muda preço
    [$outra, $dela] = $this->f->osOrcada('em_execucao');
    marcar($this->f, $outra, $dela['peca'], ['casco_valor' => 80])->assertOk();
    expect($this->getJson('/oficina-auto/cascos')->json('cascos'))->toHaveCount(1);
    $this->f->fazer('post', $outra, "items/{$dela['peca']}/casco")->assertOk();
    expect($this->getJson('/oficina-auto/cascos')->json('cascos'))->toBe([]);
});

it('P60 e P51 · lucro da OS antes de fechar, já sem a taxa da maquininha', function () {
    $this->f->ligar('pecas');
    $this->f->ajustar(['taxa_cartao_pct' => 5]);
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    marcar($this->f, $os, $itens['peca'], ['custo_previsto' => 90])->assertOk();
    // 480 − 2×90 − 5% de 480 = 276
    expect($this->f->fazer('get', $os, 'recursos')->json('lucro'))->toMatchArray(['receita' => 480, 'pecas' => 180, 'cartao' => 24, 'lucro' => 276, 'margem_pct' => 57.5]);
    $this->f->fazer('patch', $os, 'ficha', ['taxa_cartao_pct' => 0])->assertOk();
    expect((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.lucro'))->toBe(300.0);
});

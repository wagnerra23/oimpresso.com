<?php

declare(strict_types=1);

// Cobre UC-OSH-47 a UC-OSH-51 (ServiceOrders/Show). Empresa 98, vizinha 99 (ADR 0358).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Tests\Support\EstoqueFixture;
use Tests\Support\OficinaFixture;
use Tests\Support\SuprimentosFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * @covers-us US-OFICINA-050
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    $this->segundo = EstoqueFixture::locationId($this->f->biz, '-OFX2');
    // Saldo nos dois locais da oficina; `null` deixa como está.
    $this->estoque = function (?float $aqui, ?float $la = null): void {
        $aqui === null ?: EstoqueFixture::setStock($this->f->peca, 0, $this->f->loc, $aqui);
        $la === null ?: EstoqueFixture::setStock($this->f->peca, 0, $this->segundo, $la);
    };
    $this->la = fn (): float => EstoqueFixture::currentStock($this->f->peca, 0, $this->segundo);
    $this->separado = fn (int $item): float => (float) $this->f->ficha($item)?->reservado_qtd;
});

// ---- UC-OSH-47 · a OS cancelada não prende a peça de novo ----

it('UC-OSH-47 · "Separar peças" numa OS cancelada é recusado, com ou sem a função de controle', function (array $funcoes) {
    $this->f->ligar(...$funcoes);
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->saldo())->toBe(10.0);

    $this->f->fazer('post', $os, 'separar')->assertStatus(422);
    $this->f->fazer('post', $os, 'separar')->assertStatus(422);
    expect($this->f->saldo())->toBe(10.0)->and(($this->separado)($itens['peca']))->toBe(0.0);
})->with(['só peças' => [['pecas']], 'peças e controle' => [['pecas', 'controle']]]);

it('UC-OSH-47 · registrar o sim no balcão depois de cancelar não prende a peça nem aprova', function () {
    $this->f->ligar('pecas', 'orcamento');
    [$os, $itens] = $this->f->osOrcada('em_diagnostico');
    $this->f->acao($os, 'cancelar_os')->assertOk();

    $this->f->fazer('post', $os, 'aprovacao', ['nome' => 'Cliente Exemplo', 'meio' => 'balcao'])->assertStatus(422);
    expect($this->f->linha($os)->approval_decision)->toBeNull()->and($this->f->saldo())->toBe(10.0)->and(($this->separado)($itens['peca']))->toBe(0.0);
});

it('UC-OSH-47 · o link que o cliente já tinha deixa de valer quando a OS é cancelada; sem a função peças, segue como antes', function (array $funcoes, string $aviso, string $situacao) {
    $this->f->ligar(...$funcoes);
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao");
    $link = app(AprovacaoOsService::class)->gerarTokenAprovacao(ServiceOrder::findOrFail($os));
    $this->f->acao($os, 'recusar_orcamento')->assertOk();
    expect($this->f->etapa($os))->toBe('cancelado')->and($this->f->linha($os)->status)->toBe('orcamento');

    $this->f->como(null);
    $this->post("/aprovar-os/{$link['token']}", ['pin' => $link['pin'], 'decisao' => 'aprovar'])->assertSessionHas($aviso);
    expect($this->f->linha($os)->status)->toBe($situacao)->and($this->f->saldo())->toBe(10.0);
})->with(['com peças' => [['pecas'], 'error', 'orcamento'], 'sem peças' => [[], 'success', 'aprovada']]);

// ---- UC-OSH-48 · a peça dividida entre locais ----

it('UC-OSH-48 · separa o resto no outro local, repetir não tira de novo, e cada parte volta para onde saiu', function (string $como, array $funcoes, string $fim, float $aqui, float $la) {
    $this->f->ligar(...$funcoes);
    ($this->estoque)(1, 0);
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    expect($this->f->saldo())->toBe(0.0)->and(($this->separado)($itens['peca']))->toBe(1.0);

    ($this->estoque)(null, 5); // chegaram 5, no outro local
    foreach ([1, 2] as $vez) {
        $this->f->fazer('post', $os, $como === 'botão' ? 'separar' : "items/{$itens['peca']}/receber")->assertOk();
        expect($this->f->saldo())->toBe(0.0)->and(($this->la)())->toBe(4.0)->and(($this->separado)($itens['peca']))->toBe(2.0);
    }
    expect(FichaDaOs::separado($this->f->ficha($itens['peca'])))->toBe([['local' => $this->f->loc, 'qtd' => 1.0], ['local' => $this->segundo, 'qtd' => 1.0]])
        ->and($this->f->fazer('get', $os, 'recursos')->json('faltas'))->toBe([]);

    if ($fim === 'cancelar') {
        $this->f->acao($os, 'cancelar_os')->assertOk();
    } else {
        $this->f->acao($os, 'pecas_chegaram')->assertOk();
        $this->f->acao($os, 'concluir_servico')->assertOk();
        $fim === 'concluir' ?: $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Refazer'])->assertOk();
    }
    expect($this->f->saldo())->toBe($aqui)->and(($this->la)())->toBe($la)->and(($this->separado)($itens['peca']))->toBe(0.0)
        ->and($this->f->ficha($itens['peca'])->reservado_outros)->toBeNull();
})->with(['botão', 'chegada'])->with([
    'cancelar' => [['pecas'], 'cancelar', 1.0, 5.0],
    'concluir, venda simples' => [['pecas'], 'concluir', 0.0, 4.0],
    'concluir, venda com peças' => [['pecas', 'venda'], 'concluir', 0.0, 4.0],
    'reabrir, venda simples' => [['pecas', 'controle'], 'reabrir', 1.0, 5.0],
    'reabrir, venda com peças' => [['pecas', 'controle', 'venda'], 'reabrir', 1.0, 5.0],
]);

it('UC-OSH-48 · mudar a quantidade ou tirar o item devolve as partes dos dois locais', function () {
    $this->f->ligar('pecas');
    ($this->estoque)(1, 5);
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $soma = fn (): float => $this->f->saldo() + ($this->la)();
    foreach ([6 => 0.0, 1 => 5.0, 2 => 4.0] as $qtd => $livre) {
        $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => $qtd])->assertOk();
        expect($soma())->toBe($livre)->and(($this->separado)($itens['peca']))->toBe((float) $qtd);
    }
    $this->f->fazer('delete', $os, "items/{$itens['peca']}")->assertOk();
    expect($soma())->toBe(6.0);
});

it('UC-OSH-48 · saldo num local de outra empresa nunca completa a separação', function () {
    $this->f->ligar('pecas');
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $dela = EstoqueFixture::locationId($vizinha, '-OFX');
    EstoqueFixture::setStock($this->f->peca, 0, $dela, 7);
    ($this->estoque)(1);
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, 'separar')->assertOk();
    expect($vizinha)->toBe(99)->and(($this->separado)($itens['peca']))->toBe(1.0)->and(EstoqueFixture::currentStock($this->f->peca, 0, $dela))->toBe(7.0);

    $osDela = (int) DB::table('service_orders')->insertGetId(['business_id' => $vizinha, 'vehicle_id' => $this->f->veiculo($this->f->contato('Da vizinha', $vizinha), ['business_id' => $vizinha]),
        'order_type' => 'mecanica', 'status' => 'aprovada', 'created_at' => now(), 'updated_at' => now()]);
    $this->f->fazer('post', $osDela, 'separar')->assertNotFound();
});

// ---- UC-OSH-49 · quem recebe a compra é de outra unidade ----

it('UC-OSH-49 · compra recebida por quem só trabalha em outra unidade separa a peça da OS, uma vez só', function () {
    $this->f->ligar('pecas', 'unidades');
    ($this->estoque)(0, 0);
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, 'unidade', ['location_id' => $this->f->loc])->assertOk();

    $comprador = fn () => SuprimentosFixture::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'oficinaauto.service_order.view', 'oficinaauto.service_order.update'], [$this->segundo]);
    $comprador();
    $compra = (int) SuprimentosFixture::comprar($this, $this->segundo, SuprimentosFixture::fornecedor(),
        [SuprimentosFixture::item($this->f->peca, '5')], '50', ['status' => 'pending'])->id;
    $this->f->como($this->f->gerente);
    $this->f->fazer('post', $os, "items/{$itens['peca']}/compra", ['compra_id' => $compra])->assertOk();

    $comprador();
    foreach ([1, 2] as $vez) {
        $this->post('/purchases/update-status', ['purchase_id' => $compra, 'status' => 'received'], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        expect(($this->la)())->toBe(3.0)->and(($this->separado)($itens['peca']))->toBe(2.0) // 5 − 2
            ->and($this->f->ficha($itens['peca'])->recebido_em)->not->toBeNull();
    }
    $this->f->fazer('post', $os, 'separar')->assertNotFound(); // a OS da outra unidade continua fechada para ele
});

// ---- UC-OSH-50 · a tela diz quanto foi separado ----

it('UC-OSH-50 · "Separar peças" conta o que separou e o que faltou', function () {
    $this->f->ligar('pecas');
    ($this->estoque)(0);
    [$os] = $this->f->osOrcada('aguardando_pecas');
    foreach ([[0, 'Nenhuma peça separada.', 'Pastilha de freio (faltam 2)'], [1, 'Peças separadas em parte.', 'Pastilha de freio (faltam 1)'], [4, 'Peças separadas.', null]] as [$chegou, $msg, $aviso]) {
        ($this->estoque)($chegou);
        $r = $this->f->fazer('post', $os, 'separar')->assertOk()->assertJsonPath('msg', $msg);
        $aviso === null ? expect($r->json('aviso'))->toBeNull() : expect($r->json('aviso'))->toContain($aviso);
    }
});

// ---- UC-OSH-51 · item já cobrado numa etapa ----

it('UC-OSH-51 · peça cobrada numa etapa já saiu: separar de novo não tira do estoque nem acusa falta', function () {
    $this->f->ligar('pecas', 'cobranca', 'controle');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('post', $os, 'etapa', ['itens' => [$itens['peca']]])->assertOk();
    expect($this->f->saldo())->toBe(8.0)->and(($this->separado)($itens['peca']))->toBe(0.0);

    foreach ([1, 2] as $vez) {
        $this->f->fazer('post', $os, 'separar')->assertOk()->assertJsonPath('faltas', []);
        expect($this->f->saldo())->toBe(8.0)->and(($this->separado)($itens['peca']))->toBe(0.0);
    }
    ($this->estoque)(0);
    expect($this->f->fazer('get', $os, 'recursos')->json('faltas'))->toBe([]);
    ($this->estoque)(8);

    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect($this->f->saldo())->toBe(8.0);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Refazer'])->assertOk();
    expect($this->f->saldo())->toBe(10.0);
});

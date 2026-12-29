<?php

declare(strict_types=1);

// Cobre UC-OSH-45, UC-OSH-46 e UC-OSH-55 (ServiceOrders/Show). Empresa 98, vizinha 99 (ADR 0358).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Tests\Support\EstoqueFixture;
use Tests\Support\OficinaFixture;
use Tests\Support\SuprimentosFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    $this->estoque = fn (float $qtd) => EstoqueFixture::setStock($this->f->peca, 0, $this->f->loc, $qtd);
    $this->separado = fn (int $item): float => (float) $this->f->ficha($item)?->reservado_qtd;
    $this->receber = fn (int $os, int $item) => $this->f->fazer('post', $os, "items/{$item}/receber")->assertOk();
    // Compra lançada pela rota da tela, ainda sem entrada no estoque; devolve o id e volta para o gerente da oficina.
    $this->compraPendente = function (string $qtd): int {
        SuprimentosFixture::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update']);
        $id = (int) SuprimentosFixture::comprar($this, $this->f->loc, SuprimentosFixture::fornecedor(),
            [SuprimentosFixture::item($this->f->peca, $qtd)], (string) ((int) $qtd * 10), ['status' => 'pending'])->id;
        $this->f->como($this->f->gerente);

        return $id;
    };
    $this->darEntrada = function (int $compra): void {
        SuprimentosFixture::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update']);
        $this->post('/purchases/update-status', ['purchase_id' => $compra, 'status' => 'received'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();
        $this->f->como($this->f->gerente);
    };
});

// ---- UC-OSH-45 · cancelar ou excluir solta a peça ----

it('UC-OSH-45 · cancelar a OS devolve a peça separada uma vez só, com ou sem a função de controle', function (array $funcoes, string $por) {
    $this->f->ligar(...$funcoes);
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    expect($this->f->saldo())->toBe(8.0)->and(($this->separado)($itens['peca']))->toBe(2.0); // 10 − 2

    if ($por === 'etapa') {
        $this->f->acao($os, 'cancelar_os')->assertOk();
    } else {
        $this->put("/oficina-auto/ordens-servico/{$os}", ['vehicle_id' => $this->f->linha($os)->vehicle_id, 'status' => 'cancelada'])->assertSessionHasNoErrors();
    }
    expect($this->f->saldo())->toBe(10.0)->and(($this->separado)($itens['peca']))->toBe(0.0)->and($this->f->venda($os))->toBeNull();

    $this->delete("/oficina-auto/ordens-servico/{$os}")->assertRedirect(); // excluir depois não devolve de novo
    expect($this->f->linha($os)->deleted_at)->not->toBeNull()->and($this->f->saldo())->toBe(10.0);
})->with(['só peças' => [['pecas']], 'peças e controle' => [['pecas', 'controle']]])->with(['etapa', 'edição']);

it('UC-OSH-45 · sem controle, cancelar só mexe na peça: situação e carro ficam como antes', function () {
    $this->f->ligar('pecas');
    [$os] = $this->f->osOrcada('em_execucao');
    $antes = $this->f->linha($os);
    $carro = fn () => DB::table('vehicles')->where('id', $antes->vehicle_id)->value('current_rental_id');
    $preso = $carro();
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->linha($os)->status)->toBe($antes->status)->and($carro())->toBe($preso)->and($this->f->etapa($os))->toBe('cancelado');
});

it('UC-OSH-45 · excluir a OS aberta devolve a peça, e excluir a já concluída não devolve a que foi usada', function () {
    $this->f->ligar('pecas');
    [$aberta] = $this->f->osOrcada('em_execucao');
    expect($this->f->saldo())->toBe(8.0);
    $this->delete("/oficina-auto/ordens-servico/{$aberta}")->assertRedirect();
    expect($this->f->linha($aberta)->deleted_at)->not->toBeNull()->and($this->f->saldo())->toBe(10.0);

    [$concluida] = $this->f->osOrcada('pronto_retirada');
    $this->delete("/oficina-auto/ordens-servico/{$concluida}")->assertRedirect();
    expect($this->f->linha($concluida)->deleted_at)->not->toBeNull()->and($this->f->saldo())->toBe(8.0);
});

it('UC-OSH-45 · com a função peças desligada, cancelar não mexe no estoque', function () {
    $this->f->ligar('entrega');
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->saldo())->toBe(10.0);

    $this->f->ligar('pecas');
    [$outra, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->ligar('entrega'); // desligou com a peça já separada
    $this->f->acao($outra, 'cancelar_os')->assertOk();
    expect($this->f->saldo())->toBe(8.0)->and(($this->separado)($itens['peca']))->toBe(2.0);
});

// ---- UC-OSH-55 · OS cobrada não se cancela quando ninguém desfaz a cobrança ----

$cancelarPor = function (string $por, int $os) {
    return $por === 'etapa'
        ? $this->f->acao($os, 'cancelar_os')
        : $this->putJson("/oficina-auto/ordens-servico/{$os}", ['vehicle_id' => $this->f->linha($os)->vehicle_id, 'status' => 'cancelada']);
};

it('UC-OSH-55 · sem controle, cancelar OS concluída com cobrança é recusado e nada muda', function (array $funcoes, string $por) use ($cancelarPor) {
    $funcoes === [] ?: $this->f->ligar(...$funcoes);
    [$os] = $this->f->osOrcada('pronto_retirada');
    $antes = [$this->f->linha($os)->status, $this->f->etapa($os), $this->f->venda($os)->status, (float) $this->f->venda($os)->final_total, $this->f->saldo()];
    expect($antes)->toBe(['concluida', 'pronto_retirada', 'final', 480.0, 8.0]);

    $r = $cancelarPor->call($this, $por, $os)->assertStatus(422);
    expect((string) $r->getContent())->toContain('suporte');
    expect([$this->f->linha($os)->status, $this->f->etapa($os), $this->f->venda($os)->status, (float) $this->f->venda($os)->final_total, $this->f->saldo()])->toBe($antes);
})->with(['nenhuma função' => [[]], 'só peças' => [['pecas']], 'peças e venda' => [['pecas', 'venda']]])->with(['etapa', 'edição']);

it('UC-OSH-55 · com controle, cancelar OS concluída desfaz a venda e devolve as peças', function (string $por) use ($cancelarPor) {
    $this->f->ligar('pecas', 'controle');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $venda = $this->f->venda($os)->id;
    expect($this->f->saldo())->toBe(8.0);
    expect($cancelarPor->call($this, $por, $os)->status())->toBeIn([200, 302]);
    expect($this->f->linha($os)->status)->toBe('cancelada')->and($this->f->saldo())->toBe(10.0)
        ->and(DB::table('transactions')->where('id', $venda)->value('status'))->toBe('cancelled');
})->with(['etapa', 'edição']);

it('UC-OSH-55 · OS sem cobrança continua cancelando sem nenhuma função ligada', function () {
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->etapa($os))->toBe('cancelado')->and($this->f->venda($os))->toBeNull();
});

// ---- UC-OSH-46 · a peça que chega fica para a OS ----

it('UC-OSH-46 · a peça que chega é separada uma vez só, e volta ou sai uma vez só', function (string $fim, float $sobra) {
    $this->f->ligar('pecas');
    ($this->estoque)(0);
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    expect(($this->separado)($itens['peca']))->toBe(0.0);

    ($this->estoque)(5); // chegaram 5, a OS precisa de 2
    ($this->receber)($os, $itens['peca']);
    ($this->receber)($os, $itens['peca']);
    expect($this->f->saldo())->toBe(3.0)->and(($this->separado)($itens['peca']))->toBe(2.0);

    if ($fim === 'cancelar') {
        $this->f->acao($os, 'cancelar_os')->assertOk();
    } else {
        $this->f->acao($os, 'pecas_chegaram')->assertOk();
        $this->f->acao($os, 'concluir_servico')->assertOk();
    }
    expect($this->f->saldo())->toBe($sobra)->and(($this->separado)($itens['peca']))->toBe(0.0);
})->with(['cancelar' => ['cancelar', 5.0], 'concluir' => ['concluir', 3.0]]);

it('UC-OSH-46 · só separa o que existe no estoque', function () {
    $this->f->ligar('pecas');
    ($this->estoque)(0);
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    foreach ([[0, 0.0, 0.0], [1, 0.0, 1.0], [4, 3.0, 2.0]] as [$chegou, $livre, $separado]) {
        ($this->estoque)($chegou);
        ($this->receber)($os, $itens['peca']);
        expect($this->f->saldo())->toBe($livre)->and(($this->separado)($itens['peca']))->toBe($separado);
    }
});

it('UC-OSH-46 · antes do sim do cliente não separa, e na OS cancelada também não', function () {
    $this->f->ligar('pecas');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    ($this->receber)($os, $itens['peca']);
    expect($this->f->saldo())->toBe(10.0);
    $this->f->ate($os, 'aguardando_pecas');
    expect($this->f->saldo())->toBe(8.0);

    $this->f->acao($os, 'cancelar_os')->assertOk();
    $this->f->fazer('post', $os, "items/{$itens['peca']}/receber"); // sem `controle` a situação segue aberta
    expect($this->f->saldo())->toBe(10.0)->and(($this->separado)($itens['peca']))->toBe(0.0);
});

it('UC-OSH-46 · peça sem cadastro, serviço de fora, peça do cliente e produto sem estoque chegam sem reservar nada', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $novo = fn (array $d): int => (int) $this->f->fazer('post', $os, 'items', $d + ['quantidade' => 1, 'valor_unitario' => 50])->assertCreated()->json('id');
    $semEstoque = EstoqueFixture::singleProduct($this->f->biz, false);
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['origem' => 'cliente'])->assertOk();
    $lista = [$itens['peca'], $novo(['tipo' => 'peca', 'descricao' => 'Peça avulsa']), $novo(['tipo' => 'servico_terceiro', 'descricao' => 'Retífica']),
        $novo(['tipo' => 'peca', 'descricao' => 'Sem controle', 'product_id' => $semEstoque->productId])];
    foreach ($lista as $item) {
        ($this->receber)($os, $item);
        expect($this->f->ficha($item)->recebido_em)->not->toBeNull()->and(($this->separado)($item))->toBe(0.0);
    }
    expect($this->f->saldo())->toBe(10.0);
});

it('UC-OSH-46 · compra ligada antes da entrada: a peça só é separada quando a compra dá entrada', function () {
    $this->f->ligar('pecas');
    ($this->estoque)(0);
    $compra = ($this->compraPendente)('5');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, "items/{$itens['peca']}/compra", ['compra_id' => $compra])->assertOk();
    expect($this->f->saldo())->toBe(0.0)->and(($this->separado)($itens['peca']))->toBe(0.0)->and($this->f->ficha($itens['peca'])->recebido_em)->toBeNull();

    ($this->darEntrada)($compra);
    ($this->darEntrada)($compra); // repetir não soma nem separa de novo
    expect($this->f->saldo())->toBe(3.0)->and(($this->separado)($itens['peca']))->toBe(2.0) // 5 − 2
        ->and($this->f->ficha($itens['peca'])->recebido_em)->not->toBeNull();
});

it('UC-OSH-46 · com a função desligada, a entrada da compra só soma no estoque', function () {
    $this->f->ligar('pecas');
    ($this->estoque)(0);
    $compra = ($this->compraPendente)('5');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, "items/{$itens['peca']}/compra", ['compra_id' => $compra])->assertOk();
    $this->f->ligar();
    ($this->darEntrada)($compra);
    expect($this->f->saldo())->toBe(5.0)->and($this->f->ficha($itens['peca'])->recebido_em)->toBeNull();
});

it('UC-OSH-45 e UC-OSH-46 · cancelar ou dar entrada numa empresa não toca na peça da outra', function () {
    $this->f->ligar('pecas');
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $local = EstoqueFixture::locationId($vizinha, '-OFX');
    $peca = EstoqueFixture::singleProduct($vizinha);
    EstoqueFixture::setStock($peca, 0, $local, 10);
    ($this->estoque)(0);
    $compra = ($this->compraPendente)('5');

    // OS aprovada da vizinha, com uma peça separada e a ficha apontando para a compra da empresa 98.
    $contato = $this->f->contato('Da vizinha', $vizinha);
    $osDela = (int) DB::table('service_orders')->insertGetId(['business_id' => $vizinha, 'vehicle_id' => $this->f->veiculo($contato, ['business_id' => $vizinha]),
        'contact_id' => $contato, 'order_type' => 'mecanica', 'status' => 'aprovada', 'created_at' => now(), 'updated_at' => now()]);
    $itemDela = (int) DB::table('oficina_service_order_items')->insertGetId(['business_id' => $vizinha, 'service_order_id' => $osDela, 'tipo' => 'peca', 'descricao' => 'Peça',
        'product_id' => $peca->productId, 'quantidade' => 3, 'valor_unitario' => 1, 'valor_total' => 3, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('oficina_os_item_fichas')->insert(['business_id' => $vizinha, 'service_order_id' => $osDela, 'item_id' => $itemDela, 'compra_id' => $compra,
        'reservado_qtd' => 1, 'reservado_local' => $local, 'created_at' => now(), 'updated_at' => now()]);
    $dela = fn (): array => [EstoqueFixture::currentStock($peca, 0, $local), ($this->separado)($itemDela), $this->f->ficha($itemDela)->recebido_em];

    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, "items/{$itens['peca']}/compra", ['compra_id' => $compra])->assertOk();
    app(PecasDaOs::class)->compraChegou($vizinha, $compra); // a compra é da 98: para a 99 ela não existe
    expect($dela())->toBe([10.0, 1.0, null])->and(($this->separado)($itens['peca']))->toBe(0.0);

    ($this->darEntrada)($compra);
    expect($this->f->saldo())->toBe(3.0)->and($dela())->toBe([10.0, 1.0, null]);
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->saldo())->toBe(5.0)->and($dela())->toBe([10.0, 1.0, null]);
    $this->delete("/oficina-auto/ordens-servico/{$osDela}")->assertNotFound();
    expect($dela())->toBe([10.0, 1.0, null]);
});

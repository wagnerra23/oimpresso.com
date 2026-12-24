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

/** Casos da oficina grande: várias unidades (função `unidades`) e isolamento entre empresas. */
beforeEach(function () {
    $this->f->ligar('unidades');
    $this->a = $this->f->loc;
    $this->b = \Tests\Support\EstoqueFixture::locationId($this->f->biz, '-OFXB');
    foreach ([$this->a, $this->b] as $l) {
        \Spatie\Permission\Models\Permission::findOrCreate("location.{$l}");
    }
    $perms = ['oficinaauto.service_order.view', 'oficinaauto.service_order.create', 'oficinaauto.service_order.update', 'oficinaauto.vehicle.view'];
    // A unidade é permissão direta do usuário, como o cadastro de usuários grava.
    [$this->daA, $this->daB] = array_map(function (int $l) use ($perms) {
        $u = $this->f->usuario($perms);
        $u->givePermissionTo("location.{$l}");

        return $u;
    }, [$this->a, $this->b]);
});

it('G01 · cada um só vê e mexe nas OS da sua unidade', function () {
    $this->f->como($this->daA);
    $osA = $this->f->os();
    $this->f->como($this->daB);
    $osB = $this->f->os();
    expect((int) DB::table('oficina_os_fichas')->where('service_order_id', $osA)->value('location_id'))->toBe($this->a)
        ->and((int) DB::table('oficina_os_fichas')->where('service_order_id', $osB)->value('location_id'))->toBe($this->b);
    $quadro = fn () => collect($this->get('/oficina-auto/ordens-servico/board')->assertOk()->viewData('page')['props']['columns'])->flatMap(fn ($c) => array_column($c['cards'], 'id'))->sort()->values()->all();
    expect($quadro())->toBe([$osB]);
    $this->getJson("/oficina-auto/service-orders/{$osA}")->assertNotFound();
    $this->f->acao($osA, 'iniciar_diagnostico')->assertNotFound();
    $this->f->fazer('post', $osB, 'unidade', ['location_id' => $this->a])->assertStatus(422);
    $this->f->como($this->f->gerente);
    expect($quadro())->toBe([$osA, $osB]);
    $this->f->fazer('post', $osB, 'unidade', ['location_id' => $this->a])->assertOk();
    $this->f->como($this->daA);
    expect($quadro())->toBe([$osA, $osB]);
});

it('G01 · a peça sai do estoque da unidade da OS e a venda é dela', function () {
    $this->f->ligar('unidades', 'venda');
    \Tests\Support\EstoqueFixture::setStock($this->f->peca, 0, $this->b, 5);
    [$os] = [$this->f->os()];
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'unidade', ['location_id' => $this->b])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    expect($this->f->saldo())->toBe(10.0)->and(\Tests\Support\EstoqueFixture::currentStock($this->f->peca, 0, $this->b))->toBe(3.0)
        ->and((int) $this->f->venda($os)->location_id)->toBe($this->b);
});

it('G04 · a outra unidade atende o carro com o histórico completo na mão', function () {
    $v = $this->f->veiculo();
    $this->f->como($this->daA);
    $osA = $this->f->os($v, ['notes' => 'Motor falhando']);
    $this->f->orcar($osA);
    $this->f->como($this->daB);
    $h = $this->getJson("/oficina-auto/veiculos/{$v}/historico")->assertOk()->json('historico');
    expect($h)->toHaveCount(1)->and($h[0]['os'])->toBe($osA)->and($h[0]['queixa'])->toBe('Motor falhando')->and($h[0]['itens'])->toBe(['Pastilha de freio', 'Troca das pastilhas'])
        ->and($h[0]['unidade'])->not->toBeEmpty();
    $osB = $this->f->os($v);
    expect((int) DB::table('oficina_os_fichas')->where('service_order_id', $osB)->value('location_id'))->toBe($this->b);
});

it('G03 · comparar unidades é de quem vê todas', function () {
    foreach ([[$this->a, 2], [$this->b, 1]] as [$local, $n]) {
        for ($i = 0; $i < $n; $i++) {
            $os = $this->f->os();
            $this->f->orcar($os);
            $this->f->fazer('post', $os, 'unidade', ['location_id' => $local])->assertOk();
            $this->f->ate($os, 'pronto_retirada');
        }
    }
    $r = collect($this->getJson('/oficina-auto/unidades')->assertOk()->json('unidades'))->where('os', '>', 0)->values();
    expect($r->pluck('os')->all())->toBe([2, 1])->and($r->pluck('faturado')->map(fn ($v) => (float) $v)->all())->toBe([960.0, 480.0]);
    $this->f->como($this->daA);
    $this->getJson('/oficina-auto/unidades')->assertForbidden();
});

it('nenhuma função nova lê ou mexe em dado de outra empresa', function () {
    $this->f->ligar(...array_keys(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::RECURSOS));
    $outra = \Tests\Support\EstoqueFixture::class;
    $biz = 99;
    if (DB::table('business')->where('id', $biz)->doesntExist()) {
        $linha = (array) DB::table('business')->where('id', $this->f->biz)->first();
        DB::table('business')->insert(['id' => $biz, 'name' => 'Empresa Adversária'] + $linha);
    }
    $contato = $this->f->contato('Da outra', $biz);
    $v = $this->f->veiculo($contato, ['business_id' => $biz]);
    $os = (int) DB::table('service_orders')->insertGetId(['business_id' => $biz, 'vehicle_id' => $v, 'contact_id' => $contato, 'order_type' => 'mecanica', 'status' => 'aberta', 'created_at' => now(), 'updated_at' => now()]);
    $item = (int) DB::table('oficina_service_order_items')->insertGetId(['business_id' => $biz, 'service_order_id' => $os, 'tipo' => 'mao_obra', 'descricao' => 'x', 'quantidade' => 1, 'valor_unitario' => 1, 'valor_total' => 1, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['reabrir', 'encerrar', 'servico', 'aprovacao', 'desconto', 'consumo', 'separar', 'cotacao', 'liberar-entrega', 'qualidade', 'teste-de-rua', 'ocorrencia', 'avisar-pronto',
        'retorno', 'etapa', 'complemento', 'glosa', 'contestacao', 'unidade', 'conversa', "items/{$item}/receber", "items/{$item}/iniciar", "items/{$item}/defeito"] as $rota) {
        $this->f->fazer('post', $os, $rota)->assertNotFound();
    }
    $this->f->fazer('get', $os, 'recursos')->assertNotFound();
    $this->f->fazer('patch', $os, 'ficha', ['objetos_deixados' => 'x'])->assertNotFound();
    $this->getJson("/oficina-auto/veiculos/{$v}/historico")->assertNotFound();
    $this->putJson("/oficina-auto/frotas/{$contato}")->assertStatus(422);
    $this->postJson("/oficina-auto/veiculos/{$v}/planos", ['descricao' => 'x', 'a_cada_km' => 1])->assertStatus(422);

    $meu = $this->f->os();
    $itens = $this->f->orcar($meu);
    $this->f->fazer('patch', $meu, 'ficha', ['seguradora_id' => $contato])->assertStatus(422);
    $this->f->fazer('patch', $meu, "items/{$itens['peca']}/ficha", ['fornecedor_id' => $contato])->assertStatus(422);
    $this->f->fazer('post', $meu, "items/{$item}/receber")->assertNotFound();
    foreach (['oficina_os_fichas', 'oficina_os_item_fichas', 'oficina_os_eventos', 'oficina_contratos_frota', 'oficina_planos_manutencao'] as $tabela) {
        expect(DB::table($tabela)->where('business_id', $biz)->count())->toBe(0);
    }
});

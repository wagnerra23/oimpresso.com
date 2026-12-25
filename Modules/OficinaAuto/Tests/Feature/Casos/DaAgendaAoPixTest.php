<?php

// @covers-us US-OFICINA-001
// @covers-us US-OFICINA-041
// Cobre UC-OVC-05 (Vehicles/Create), UC-OED-28 (ServiceOrders/Edit), UC-OSH-39 e UC-OSH-40 (ServiceOrders/Show).

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Arquivos\Entities\Arquivo;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Tests\Support\EstoqueFixture;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

/** O que o ensaio pelas telas mostrou que faltava, da agenda ao Pix. Empresa 98, vizinha 99 (ADR 0358). */
uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
});

it('UC-OVC-05 · o carro nasce e é corrigido com dono, marca e modelo, e a lista só tem cliente da empresa', function () {
    $alheio = $this->f->contato('Cliente da vizinha', $this->vizinha);
    $this->get('/oficina-auto/veiculos/create')->assertInertia(fn ($p) => $p
        ->where('clientes', fn ($c) => collect($c)->contains('id', $this->f->cliente) && ! collect($c)->contains('id', $alheio)));

    $carro = ['plate' => 'OVC1A05', 'vehicle_type' => 'automovel', 'contact_id' => $this->f->cliente, 'brand' => 'Chevrolet', 'model' => 'Onix'];
    $this->post('/oficina-auto/veiculos', $carro)->assertSessionHasNoErrors()->assertRedirect();
    $v = DB::table('vehicles')->where('business_id', $this->f->biz)->where('plate', 'OVC1A05')->sole();
    expect([(int) $v->contact_id, $v->brand, $v->model])->toBe([$this->f->cliente, 'Chevrolet', 'Onix']);

    $this->put("/oficina-auto/veiculos/{$v->id}", ['model' => 'Onix Plus'] + $carro)->assertSessionHasNoErrors();
    expect(DB::table('vehicles')->where('id', $v->id)->value('model'))->toBe('Onix Plus');
});

it('UC-OED-28 · a busca da peça traz preço e saldo da própria empresa, e a peça escolhida sai do estoque ao concluir', function () {
    $nome = (string) DB::table('products')->where('id', $this->f->peca->productId)->value('name');
    DB::table('variations')->where('product_id', $this->f->peca->productId)->update(['sell_price_inc_tax' => 150]);
    $alheia = EstoqueFixture::singleProduct($this->vizinha);
    DB::table('products')->where('id', $alheia->productId)->update(['name' => $nome]);
    $os = $this->f->os();
    $busca = "/oficina-auto/ordens-servico/{$os}/pecas-do-estoque?q=".urlencode($nome);

    $opcoes = collect($this->getJson($busca)->assertOk()->json('opcoes'));
    expect($opcoes->firstWhere('id', $this->f->peca->productId))->toMatchArray(['nome' => $nome, 'preco' => 150, 'saldo' => 10])
        ->and($opcoes->contains('id', $alheia->productId))->toBeFalse();

    // Quem não vê valores recebe a peça sem o preço; quem só consulta a OS não busca.
    $this->f->ligar('equipe');
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    expect(collect($this->getJson($busca)->assertOk()->json('opcoes'))->firstWhere('id', $this->f->peca->productId)['preco'])->toBeNull();
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view']));
    $this->getJson($busca)->assertForbidden();

    // Dois caminhos: 10 − 2 = 8 no saldo do local, e a busca seguinte mostra 8.
    $this->f->como($this->f->gerente);
    $this->f->orcar($os);
    $this->f->ate($os, 'pronto_retirada');
    expect(EstoqueFixture::currentStock($this->f->peca, 0, $this->f->loc))->toBe(8.0)
        ->and(collect($this->getJson($busca)->json('opcoes'))->firstWhere('id', $this->f->peca->productId)['saldo'])->toEqual(8);
});

it('UC-OSH-39 · sem WhatsApp, o link e o código saem para a pessoa mandar, e o código abre o orçamento', function () {
    DB::table('whatsapp_business_phones')->where('business_id', $this->f->biz)->update(['handles_outbound_default' => 0]);
    [$os] = $this->f->osOrcada('aguardando_aprovacao');

    $r = $this->postJson("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertOk()->assertJsonPath('ok', true)->json('em_maos');
    expect($r['os'])->toBe($os)->and($r['motivo'])->toContain('WhatsApp')->and($r['codigo'])->toMatch('/^\d{4}$/')->and($r['link'])->toContain('/aprovar-os/');
    expect(app(AprovacaoOsService::class)->validarPin(ServiceOrder::query()->findOrFail($os), $r['codigo']))->toBeTrue();

    // A página do cliente diz de quem é o orçamento e qual é o carro, sem valor antes do código.
    $this->f->como(null);
    $this->get(parse_url($r['link'], PHP_URL_PATH))->assertInertia(fn ($p) => $p->where('orcamento', null)
        ->where('os.oficina', DB::table('business')->where('id', $this->f->biz)->value('name'))->has('os.vehicle.nome'));
});

it('UC-OSH-39 · cliente de outra empresa gravado na OS não gera link', function () {
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    DB::table('service_orders')->where('id', $os)->update(['contact_id' => $this->f->contato('Da vizinha', $this->vizinha)]);

    $this->postJson("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertOk()->assertJsonPath('ok', false)->assertJsonPath('em_maos', null);
});

it('UC-OSH-40 · a conta em aberto aparece no que falta para entregar, e some quando paga', function () {
    $this->f->ligar('entrega');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $falta = fn () => collect($this->getJson("/oficina-auto/service-orders/{$os}/fsm/gate?action_key=entregar")->assertOk()->json('requirements'))->firstWhere('key', 'pagamento');

    expect($falta())->toMatchArray(['ok' => false, 'blocking' => true])->and($falta()['label'])->toContain('480,00');
    $this->f->receber((int) $this->f->venda($os)->id);
    expect($falta())->toBeNull();
});

it('UC-OSH-40 · a foto da OS abre por um endereço assinado, só para a empresa dona', function () {
    Storage::fake('arquivos');
    $novo = function (int $biz): Arquivo {
        $caminho = "biz-{$biz}/foto-".uniqid().'.jpg';
        Storage::disk('arquivos')->put($caminho, 'foto');

        return Arquivo::withoutGlobalScopes()->create(['business_id' => $biz, 'disk' => 'arquivos', 'storage_path' => $caminho, 'original_name' => 'foto.jpg', // SUPERADMIN: monta também o da vizinha
            'mime_type' => 'image/jpeg', 'size_bytes' => 4, 'md5' => md5($caminho), 'bucket' => 'active', 'uploaded_by' => $this->f->gerente->id]);
    };
    $minha = $novo($this->f->biz)->display_url;
    expect($minha)->toContain('signature=');
    $this->get($minha)->assertOk();
    $this->get(strtok($minha, '?'))->assertForbidden();
    $this->get($novo($this->vizinha)->display_url)->assertNotFound();
});

it('UC-OSH-07 · com a peça na prateleira, o sim do cliente vai direto à execução: 560,00 na venda e 10 viram 8', function () {
    $os = $this->f->os();
    $this->f->acao($os, 'iniciar_diagnostico')->assertOk();
    $visto = (int) $this->postJson("/oficina-auto/ordens-servico/{$os}/dvi", ['categoria' => 'freios', 'descricao' => 'Freios dianteiros', 'severity' => 'atencao',
        'recomendacao' => 'troca do fluido de freio', 'valor_recomendado' => 80])->assertCreated()->json('item.id');
    expect($this->postJson("/oficina-auto/ordens-servico/{$os}/dvi/{$visto}/to-orcamento")->assertCreated()->json('item.descricao'))->toBe('Freios dianteiros: troca do fluido de freio');
    $this->f->orcar($os); // 2 × 150,00 + 1,5 × 120,00
    foreach (['enviar_orcamento' => 'aguardando_aprovacao', 'aprovar_executar' => 'em_execucao', 'concluir_servico' => 'pronto_retirada'] as $acao => $etapa) {
        $this->f->acao($os, $acao)->assertOk()->assertJsonPath('to_stage.key', $etapa);
    }

    // Na mão: 80 + 300 + 180 = 560. Estoque: 10 − 2 = 8.
    expect((float) $this->f->venda($os)->final_total)->toBe(560.0)->and($this->f->saldo())->toBe(8.0);
});

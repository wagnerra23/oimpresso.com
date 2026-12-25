<?php

declare(strict_types=1);

use App\Domain\Fsm\Models\SaleProcess;
use App\Scopes\ScopeByBusiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Jobs\MarcarLinkEnviadoJob;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;
use Tests\Support\EstoqueFixture;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/** O que apareceu ao percorrer uma OS inteira pelas telas na empresa de demonstração (24/12/2026). */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

function semEtapas(int $biz): void
{
    $processos = DB::table('sale_processes')->where('business_id', $biz)->whereIn('key', ['oficina_mecanica_os', 'cacamba_manutencao', 'cacamba_locacao'])->pluck('id');
    $etapas = DB::table('sale_process_stages')->whereIn('process_id', $processos)->pluck('id');
    $acoes = DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->pluck('id');
    DB::table('sale_stage_action_roles')->whereIn('action_id', $acoes)->delete();
    DB::table('sale_stage_actions')->whereIn('id', $acoes)->delete();
    DB::table('sale_process_stages')->whereIn('id', $etapas)->delete();
    DB::table('sale_processes')->whereIn('id', $processos)->delete();
}

it('UC-OBD-18 · oficina nova: a primeira OS cria as etapas e já nasce na recepção', function () {
    semEtapas($this->f->biz);
    $os = $this->f->os();
    expect($this->f->etapa($os))->toBe('recepcao')
        ->and(SaleProcess::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->f->biz)->pluck('key')->all())->toContain('oficina_mecanica_os');
    $this->f->orcar($os);
    $this->f->ate($os, 'entregue');
    expect($this->f->linha($os)->status)->toBe('entregue');
});

it('UC-OBD-18 · oficina nova: a OS aberta antes das etapas entra no fluxo pelo botão', function () {
    $os = $this->f->os();
    DB::table('service_orders')->where('id', $os)->update(['current_stage_id' => null]);
    semEtapas($this->f->biz);
    $this->postJson("/oficina-auto/service-orders/{$os}/fsm/start-pipeline")->assertOk();
    expect($this->f->etapa($os))->toBe('recepcao');
});

it('UC-OBD-18 · oficina nova: o Pátio já abre com as etapas', function () {
    semEtapas($this->f->biz);
    $this->get('/oficina-auto/ordens-servico/board')->assertOk();
    expect(DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')->where('p.business_id', $this->f->biz)
        ->where('p.key', 'oficina_mecanica_os')->count())->toBe(9);
});

it('UC-OBD-18 · quem já tem etapas próprias fica como está, até quando as desligou', function () {
    $processo = DB::table('sale_processes')->where('business_id', $this->f->biz)->where('key', 'oficina_mecanica_os')->value('id');
    DB::table('sale_process_stages')->where('process_id', $processo)->where('key', 'recepcao')->update(['name' => 'Portaria']);
    $garantia = DB::table('sale_process_stages')->where('process_id', $processo)->where('key', 'garantia_acionada')->value('id');
    DB::table('sale_stage_actions')->where('target_stage_id', $garantia)->update(['target_stage_id' => null]);
    DB::table('sale_process_stages')->where('id', $garantia)->delete();
    $antes = DB::table('sale_process_stages')->where('process_id', $processo)->orderBy('id')->get()->toJson();

    expect(app(ServiceOrderPipelineStarter::class)->garantirEtapas($this->f->biz))->toBeFalse();
    $this->f->os();
    $this->get('/oficina-auto/ordens-servico/board')->assertOk();
    expect(DB::table('sale_process_stages')->where('process_id', $processo)->orderBy('id')->get()->toJson())->toBe($antes);

    DB::table('sale_processes')->where('id', $processo)->update(['active' => false]);
    $os = $this->f->os();
    expect($this->f->linha($os)->current_stage_id)->toBeNull();
    $this->postJson("/oficina-auto/service-orders/{$os}/fsm/start-pipeline")->assertStatus(422)
        ->assertJsonPath('error', 'As etapas da oficina estão desligadas nesta empresa. Fale com o suporte para ligar de novo.');
    expect(DB::table('sale_processes')->where('business_id', $this->f->biz)->where('key', 'oficina_mecanica_os')->count())->toBe(1);
});

it('UC-OBD-18 · a tela Funções entrega as etapas junto com a função ligada', function () {
    semEtapas($this->f->biz);
    config(['constants.administrator_usernames' => $this->f->gerente->username]);
    $this->putJson("/oficina-auto/funcoes/{$this->f->biz}", ['ligar' => ['pecas']])->assertOk();
    expect(DB::table('sale_processes')->where('business_id', $this->f->biz)->where('key', 'oficina_mecanica_os')->exists())->toBeTrue();
});

it('a peça do cadastro se acha por nome ou código, com saldo e preço, mesmo sem função ligada', function () {
    $this->f->ligar();
    DB::table('products')->where('id', $this->f->peca->productId)->update(['name' => 'Pastilha Percurso', 'sku' => 'PST-0099']);
    DB::table('variations')->where('product_id', $this->f->peca->productId)->update(['sell_price_inc_tax' => 150]);
    foreach (['Percurso', 'PST-0099'] as $q) {
        $this->getJson('/oficina-auto/opcoes?tipo=peca&q='.$q)->assertOk()->assertJsonCount(1, 'opcoes')
            ->assertJsonPath('opcoes.0.id', $this->f->peca->productId)->assertJsonPath('opcoes.0.detalhe', 'PST-0099 · 10 em estoque')->assertJsonPath('opcoes.0.preco', 150);
    }
    $this->getJson('/oficina-auto/opcoes?tipo=cliente')->assertNotFound();
});

it('quem não vê valores escolhe a peça sem ver o preço, e peça de outra empresa não aparece', function () {
    $this->f->ligar('equipe');
    DB::table('products')->where('id', $this->f->peca->productId)->update(['name' => 'Pastilha Percurso']);
    $vizinha = (int) (EstoqueFixture::secondBusinessId() ?? 0);
    if ($vizinha > 0) {
        DB::table('products')->where('id', EstoqueFixture::singleProduct($vizinha)->productId)->update(['name' => 'Pastilha Percurso vizinha']);
    }
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    $r = $this->getJson('/oficina-auto/opcoes?tipo=peca&q=Percurso')->assertOk()->assertJsonCount(1, 'opcoes');
    expect($r->json('opcoes.0.preco'))->toBeNull()->and($r->json('opcoes.0.id'))->toBe($this->f->peca->productId);
});

it('trocar a peça ligada solta a que estava separada e separa a nova', function () {
    $this->f->ligar('pecas');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->f->fazer('post', $os, 'separar')->assertOk()->assertJsonPath('aviso', null);
    expect($this->f->saldo())->toBe(8.0);
    $outra = EstoqueFixture::singleProduct($this->f->biz);
    EstoqueFixture::setStock($outra, 0, $this->f->loc, 5);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['product_id' => $outra->productId])->assertOk();
    expect($this->f->saldo())->toBe(10.0)->and(EstoqueFixture::currentStock($outra, 0, $this->f->loc))->toBe(3.0);
    $this->get("/oficina-auto/ordens-servico/{$os}", ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('items.0.produto_nome', DB::table('products')->where('id', $outra->productId)->value('name'));
});

it('separar conta qual peça ficou de fora por não estar no cadastro', function () {
    $this->f->ligar('pecas');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('post', $os, 'items', ['tipo' => 'peca', 'descricao' => 'Filtro escrito à mão', 'quantidade' => 1, 'valor_unitario' => 40])->assertCreated();
    expect($this->f->fazer('post', $os, 'separar')->assertOk()->json('aviso'))->toContain('Filtro escrito à mão');
});

it('orçamento vazio não vai para o cliente', function () {
    $os = $this->f->os();
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect()->assertSessionHas('status.success', 0);
    expect($this->f->linha($os)->approval_requested_at)->toBeNull();
    Bus::assertNotDispatched(EnviarLinkAprovacaoWhatsappJob::class);
});

it('cliente sem celular: a OS diz que o link não saiu, e por quê', function () {
    DB::table('contacts')->where('id', $this->f->cliente)->update(['mobile' => '', 'landline' => null, 'alternate_number' => null]);
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect();
    $this->get("/oficina-auto/ordens-servico/{$os}", ['Accept' => 'application/json'])->assertOk()->assertJsonPath('approval.state', 'pending')
        ->assertJsonPath('approval.link_enviado_em', null)->assertJsonPath('approval.link_nao_saiu', 'o cliente não tem celular cadastrado');
});

it('a OS só diz enviado depois que o WhatsApp aceitou, e o pedido novo recomeça', function () {
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect();
    $pedido = (string) $this->f->linha($os)->approval_requested_at;
    expect($this->f->linha($os)->approval_link_sent_at)->toBeNull();

    (new MarcarLinkEnviadoJob($this->f->biz, $os, '2020-01-01 00:00:00'))->handle();
    (new MarcarLinkEnviadoJob($this->f->biz + 1, $os, $pedido))->handle();
    expect($this->f->linha($os)->approval_link_sent_at)->toBeNull();

    (new MarcarLinkEnviadoJob($this->f->biz, $os, $pedido))->handle();
    expect($this->f->linha($os)->approval_link_sent_at)->not->toBeNull();
    $this->get("/oficina-auto/ordens-servico/{$os}", ['Accept' => 'application/json'])->assertOk()->assertJsonPath('approval.link_nao_saiu', null);

    $this->travel(5)->minutes();
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect();
    expect($this->f->linha($os)->approval_link_sent_at)->toBeNull();
});

it('todo plano de manutenção aparece, vencido ou em dia, e sai da lista quando se tira', function () {
    $this->f->ligar('frota');
    $carro = $this->f->veiculo();
    $emDia = $this->postJson("/oficina-auto/veiculos/{$carro}/planos", ['descricao' => 'Correia', 'a_cada_dias' => 365, 'ultima_data' => now()->toDateString()])->assertOk()->json('id');
    $vencido = $this->postJson("/oficina-auto/veiculos/{$carro}/planos", ['descricao' => 'Óleo', 'a_cada_km' => 10000, 'a_cada_dias' => 30, 'ultima_data' => now()->subDays(40)->toDateString()])->assertOk()->json('id');
    $planos = collect($this->getJson('/oficina-auto/planos')->assertOk()->json('planos'))->where('vehicle_id', $carro)->values();
    expect($planos->pluck('plano')->all())->toBe([$vencido, $emDia])->and($planos[0]['intervalo'])->toBe('10.000 km ou 30 dias')
        ->and($planos[0]['vencido'])->toContain('venceu em')->and($planos[1]['vencido'])->toBeNull();
    $this->postJson("/oficina-auto/planos/{$vencido}/parar")->assertOk();
    $this->postJson("/oficina-auto/planos/{$vencido}/parar")->assertStatus(422);
    expect(collect($this->getJson('/oficina-auto/planos')->json('planos'))->pluck('plano')->all())->not->toContain($vencido);
});

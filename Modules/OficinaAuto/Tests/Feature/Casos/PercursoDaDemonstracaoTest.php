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

it('UC-OSH-42 · o lucro diz quando o gasto com a mão de obra ficou de fora', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $lucro = fn () => $this->f->fazer('get', $os, 'recursos')->assertOk()->json('lucro');
    expect($lucro()['falta_na_mao_de_obra'])->toBe('equipe');
    $this->f->ligar('pecas', 'equipe');
    expect($lucro()['falta_na_mao_de_obra'])->toBe('custo');
    $this->putJson('/oficina-auto/recursos/ajustes', ['custo_hora' => 40])->assertOk();
    expect($lucro()['falta_na_mao_de_obra'])->toBe('tempo');
    DB::table('oficina_os_tempos')->insert(['business_id' => $this->f->biz, 'service_order_id' => $os, 'item_id' => $itens['mao_obra'], 'user_id' => $this->f->gerente->id,
        'inicio' => now()->subHours(3), 'fim' => now()->subHours(1), 'created_at' => now(), 'updated_at' => now()]);
    expect($lucro())->toMatchArray(['falta_na_mao_de_obra' => null, 'mao_de_obra' => 80]);
});

/** A sequência de venda da empresa: um número previsível, com `invoice_count` partindo de zero. */
function sequenciaDeVenda(int $biz, int $local): int
{
    DB::table('invoice_schemes')->where('business_id', $biz)->update(['is_default' => 0]);
    $id = (int) DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Percurso', 'scheme_type' => 'blank', 'number_type' => 'sequential', 'prefix' => 'PV',
        'start_number' => 71, 'invoice_count' => 0, 'total_digits' => 5, 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('business_locations')->where('id', $local)->update(['invoice_scheme_id' => $id]);

    return $id;
}

it('UC-OSH-43 · a venda da OS nasce numerada, na mesma sequência da venda do balcão', function () {
    $this->f->ligar('venda', 'controle', 'pecas');
    $serie = sequenciaDeVenda($this->f->biz, $this->f->loc);
    [$um] = $this->f->osOrcada('pronto_retirada');
    [$dois] = $this->f->osOrcada('pronto_retirada');
    expect($this->f->venda($um)->invoice_no)->toBe('PV00071')->and($this->f->venda($dois)->invoice_no)->toBe('PV00072')
        ->and((int) DB::table('invoice_schemes')->where('id', $serie)->value('invoice_count'))->toBe(2);

    // Reabrir não renumera a venda desfeita; a nova segue a fila.
    $antiga = (int) $this->f->venda($um)->id;
    $this->f->fazer('post', $um, 'reabrir', ['motivo' => 'Faltou um item'])->assertOk();
    $this->f->acao($um, 'concluir_servico')->assertOk();
    expect(DB::table('transactions')->where('id', $antiga)->value('invoice_no'))->toBe('PV00071')
        ->and(DB::table('transactions')->where('id', $this->f->linha($um)->transaction_id)->value('invoice_no'))->toBe('PV00073');
});

it('UC-OSH-43 · empresa sem sequência de venda conclui a OS do mesmo jeito', function () {
    $this->f->ligar('venda');
    DB::statement('SET FOREIGN_KEY_CHECKS = 0'); // o cadastro antigo em que a sequência do local sumiu
    DB::table('business_locations')->where('business_id', $this->f->biz)->update(['invoice_scheme_id' => 0]);
    DB::table('invoice_schemes')->where('business_id', $this->f->biz)->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    [$os] = $this->f->osOrcada('pronto_retirada');
    expect($this->f->venda($os))->not->toBeNull()->and($this->f->venda($os)->invoice_no)->toBeNull();
});

it('UC-OSH-43 · OS cancelada não diz que falta receber', function () {
    $this->f->ligar('entrega', 'controle');
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->linha($os)->status)->toBe('cancelada')
        ->and($this->f->fazer('get', $os, 'recursos')->assertOk()->json('falta_receber'))->toBeNull();
});

it('UC-OSH-43 · o retorno diz em qual OS abriu, e a OS nova diz de onde veio', function () {
    $this->f->ligar('garantia');
    [$os, $itens] = $this->f->osOrcada('pronto_retirada');
    $r = $this->f->fazer('post', $os, 'retorno', ['itens' => [$itens['peca']], 'tipo' => 'garantia', 'motivo' => 'Voltou o barulho'])->assertOk();
    $nova = (int) $r->json('os');
    expect($r->json('msg'))->toBe("Retorno aberto na OS #{$nova}.")
        ->and($this->f->fazer('get', $nova, 'recursos')->assertOk()->json('retorno_de'))->toBe(['os' => $os, 'tipo' => 'garantia'])
        ->and($this->f->fazer('get', $os, 'recursos')->json('retorno_de'))->toBeNull();
});

it('UC-OSH-43 · clientes de mesmo nome vêm com a cidade e o fim do celular, e só eles', function () {
    $this->f->ligar('frota');
    $a = $this->f->contato('Cliente Percurso Repetido');
    $b = $this->f->contato('Cliente Percurso Repetido');
    $c = $this->f->contato('Cliente Percurso Repetido Único');
    DB::table('contacts')->where('id', $a)->update(['city' => 'Tubarão', 'mobile' => '(48) 90000-0001']);
    DB::table('contacts')->where('id', $b)->update(['city' => null, 'mobile' => '']);
    $opcoes = collect($this->getJson('/oficina-auto/opcoes?tipo=cliente&q='.urlencode('Percurso Repetido'))->assertOk()->json('opcoes'))->keyBy('id');
    expect($opcoes[$a]['detalhe'])->toBe('Tubarão · celular final 0001')->and($opcoes[$b]['detalhe'])->toBe("cadastro {$b}")->and($opcoes[$c])->not->toHaveKey('detalhe');
    $lista = app(\Modules\OficinaAuto\Services\FormularioDaOs::class)->clientes($this->f->biz, $a)->keyBy('id');
    expect($lista[$a]->getAttribute('detalhe'))->toBe('Tubarão · celular final 0001');
});

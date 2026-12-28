<?php

// @covers-us US-OFICINA-001
// @covers-us US-OFICINA-006
// @covers-us US-OFICINA-047
// Cobre UC-OBD-13 e UC-OBD-14 (resources/js/Pages/OficinaAuto/ServiceOrders/Board.casos.md) — jornada da oficina mecânica.

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Modules\OficinaAuto\Services\AssinaturaEntrega;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;
use Tests\Support\EstoqueFixture;

/**
 * Oficina mecânica: um dia inteiro numa OS só, pelas rotas que as telas chamam.
 *
 * Empresa 98, vizinha 99 (ADR 0358). Cada pessoa entra com as permissões do papel dela, nenhuma é admin.
 *
 * Conta à mão:
 *   peça          2 × 150,00 = 300,00 (saldo 10 → 8)
 *   mão de obra 1,5 × 120,00 = 180,00
 *   item da vistoria            80,00
 *   total da OS                560,00
 *
 * O que já está provado em outro lugar e aqui só é usado: PIN errado e bloqueio (WhatsAppAprovacaoPinTest),
 * conclusão uma vez só por outros caminhos (ConclusaoPeloFluxoContratoTest), OS sem cliente
 * (CobrancaDaOsContratoTest), lembrete por km e por data (LembreteRevisaoContratoTest).
 */
uses(DatabaseTransactions::class);

/** Troca quem está usando: sessão limpa, o login monta a sessão da empresa pela rota de verdade. */
function jofComo($t, ?User $user): void
{
    session()->flush();
    app('auth')->forgetGuards();
    if ($user !== null) {
        $t->actingAs($user);
    }
}

function jofEtapa(int $os): string
{
    return (string) DB::table('service_orders as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
        ->where('o.id', $os)->value('s.key');
}

function jofAcao($t, int $os, string $acao)
{
    return $t->postJson("/oficina-auto/service-orders/{$os}/fsm/execute", ['action_key' => $acao]);
}

function jofFoto(string $nome): UploadedFile
{
    return UploadedFile::fake()->image($nome, 60, 40);
}

/** Total de saldo do produto na empresa. */
function jofSaldo($t): float
{
    return EstoqueFixture::currentStock($t->peca, 0, $t->loc);
}

/** Cadastro, OS aberta, orçamento de 560,00 e link enviado, tudo pelas rotas. Devolve o id da OS. */
function jofOsNoOrcamento($t): int
{
    jofComo($t, $t->atendente);
    $t->postJson('/contacts', ['type' => 'customer', 'first_name' => 'Ana', 'last_name' => 'Exemplo JOF', 'mobile' => '48900000000'])
        ->assertOk()->assertJsonPath('success', true);
    $t->cliente = (int) DB::table('contacts')->where('business_id', $t->biz)->where('name', 'Ana Exemplo JOF')->value('id');
    $placa = 'JOF'.random_int(1000, 9999);
    $t->post('/oficina-auto/veiculos', [
        'plate' => $placa, 'vehicle_type' => 'automovel', 'contact_id' => $t->cliente, 'model_year' => 2019,
        'mileage_at_entry' => 80000, 'next_service_km' => 90000, 'next_service_date' => now()->addDays(5)->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect();
    $t->veiculo = (int) DB::table('vehicles')->where('business_id', $t->biz)->where('plate', $placa)->value('id');
    expect($t->cliente)->toBeGreaterThan(0)->and($t->veiculo)->toBeGreaterThan(0);

    // Agenda e chegada.
    $t->post('/oficina-auto/agenda', [
        'vehicle_id' => $t->veiculo, 'inicio' => now()->addHour()->format('Y-m-d\TH:i'), 'motivo' => 'Barulho no freio',
    ])->assertSessionHasNoErrors();
    $entrada = DB::table('oficina_agendamentos')->where('business_id', $t->biz)->where('vehicle_id', $t->veiculo)->sole();
    expect($entrada->status)->toBe('agendado')->and((int) $entrada->contact_id)->toBe($t->cliente);
    $t->post('/oficina-auto/ordens-servico', [
        'vehicle_id' => $t->veiculo, 'contact_id' => $t->cliente, 'order_type' => 'mecanica', 'status' => 'aberta',
        'mileage_at_service' => 80100, 'fuel_level_at_entry' => 50, 'entry_damages' => ['Risco na porta'],
        'notes' => 'Barulho no freio', 'agendamento_id' => $entrada->id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $entrada = DB::table('oficina_agendamentos')->where('id', $entrada->id)->sole();
    $os = (int) $entrada->os_id;
    expect($entrada->status)->toBe('atendido')->and($os)->toBeGreaterThan(0)->and(jofEtapa($os))->toBe('recepcao');

    // Vistoria: sem item, sem foto e sem orçamento a etapa não anda.
    jofComo($t, $t->mecanico);
    jofAcao($t, $os, 'iniciar_diagnostico')->assertOk()->assertJsonPath('to_stage.key', 'em_diagnostico');
    jofAcao($t, $os, 'enviar_orcamento')->assertStatus(422)->assertJsonPath('gate.blocking_unmet', 3);
    $vistoria = (int) $t->postJson("/oficina-auto/ordens-servico/{$os}/dvi", [
        'categoria' => 'freios', 'descricao' => 'Fluido de freio velho', 'severity' => 'atencao',
        'recomendacao' => 'Trocar', 'valor_recomendado' => 80,
    ])->assertCreated()->json('item.id');
    $t->post("/oficina-auto/ordens-servico/{$os}/dvi/{$vistoria}/photo", ['photo' => jofFoto('antes.jpg')], ['Accept' => 'application/json'])
        ->assertCreated();

    // Orçamento: item da vistoria, peça com estoque e mão de obra.
    $t->postJson("/oficina-auto/ordens-servico/{$os}/dvi/{$vistoria}/to-orcamento")->assertCreated()->assertJsonPath('item.valor_total', 80);
    $t->postJson("/oficina-auto/ordens-servico/{$os}/items", [
        'tipo' => 'peca', 'descricao' => 'Pastilha de freio', 'quantidade' => 2, 'valor_unitario' => 150, 'product_id' => $t->peca->productId,
    ])->assertCreated()->assertJsonPath('valor_total', 300);
    $t->postJson("/oficina-auto/ordens-servico/{$os}/items", [
        'tipo' => 'mao_obra', 'descricao' => 'Troca das pastilhas', 'quantidade' => 1.5, 'valor_unitario' => 120,
    ])->assertCreated()->assertJsonPath('valor_total', 180);
    expect((float) $t->getJson("/oficina-auto/service-orders/{$os}")->assertOk()->json('items_total'))->toBe(560.0);

    // Etapa e envio são dois cliques: o quadro anda e o link sai.
    jofAcao($t, $os, 'enviar_orcamento')->assertOk()->assertJsonPath('to_stage.key', 'aguardando_aprovacao');
    $t->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect();
    expect((int) session('status.success'))->toBe(1, (string) session('status.msg'));

    return $os;
}

/** O que o cliente recebeu no WhatsApp: link e PIN. O envio fica preso na fila de mentira. */
function jofMensagens($t, int $os): array
{
    Bus::assertDispatched(EnviarLinkAprovacaoWhatsappJob::class, fn ($j) => $j->businessId === $t->biz && $j->serviceOrderId === $os);
    (new EnviarLinkAprovacaoWhatsappJob($t->biz, $os))->handle(app(AprovacaoOsService::class));
    $textos = Bus::dispatched(SendWhatsappMessageJob::class)->map(fn ($j) => (string) $j->payload['body'])->implode("\n");
    expect(preg_match('#/aprovar-os/(\S+)#', $textos, $link))->toBe(1)
        ->and(preg_match('/PIN de aprovação é: (\d{4})/', $textos, $pin))->toBe(1);

    return ['url' => '/aprovar-os/'.$link[1], 'pin' => $pin[1]];
}

/** O cliente, sem login, confere com o PIN e aprova. */
function jofClienteAprova($t, int $os): void
{
    $m = jofMensagens($t, $os);
    jofComo($t, null);
    $t->get($m['url'])->assertOk()->assertInertia(fn ($p) => $p->component('OficinaAuto/AprovacaoPublica')
        ->where('erro', null)->where('orcamento', null)); // sem o PIN, nenhum valor na tela
    $t->post($m['url'], ['decisao' => 'conferir', 'pin' => $m['pin']])->assertRedirect();
    $t->get($m['url'])->assertInertia(fn ($p) => $p->where('orcamento.total', fn ($v) => (float) $v === 560.0)->has('orcamento.itens', 3));
    $t->post($m['url'], ['decisao' => 'aprovar'])->assertRedirect()->assertSessionHas('success');
    expect(auth()->check())->toBeFalse()
        ->and(DB::table('service_orders')->where('id', $os)->value('approval_decision'))->toBe('approved');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('oficina_agendamentos') || ! Schema::hasTable('oficina_os_assinaturas')
        || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('whatsapp_business_phones')) {
        $this->markTestSkipped('Requer MySQL com o schema UltimatePOS + OficinaAuto + Financeiro.');
    }
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class, SendWhatsappMessageJob::class]);
    Storage::fake(config('arquivos.disk_default', 'arquivos'));

    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

    // Assinatura do sistema em dia e pacote da oficina: outra regra (OficinaAutoPacoteGateTest).
    $modulos = Mockery::mock(ModuleUtil::class)->makePartial();
    $modulos->shouldReceive('isSubscribed')->andReturn(true);
    $modulos->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
    app()->instance(ModuleUtil::class, $modulos);

    $oficina = ['oficinaauto.access', 'oficinaauto.service_order.view'];
    $this->atendente = $this->usuarioComPermissoes([...$oficina, 'customer.create', 'customer.view', 'oficinaauto.vehicle.view',
        'oficinaauto.vehicle.create', 'oficinaauto.service_order.create', 'oficinaauto.service_order.update'], $empresa);
    $this->mecanico = $this->usuarioComPermissoes([...$oficina, 'oficinaauto.service_order.update'], $empresa);
    $this->caixa = $this->usuarioComPermissoes([...$oficina, 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $empresa);

    $this->loc = EstoqueFixture::locationId($this->biz, '-JOF');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($this->peca, 0, $this->loc, 10);

    DB::table('whatsapp_business_phones')->where('business_id', $this->biz)->update(['handles_outbound_default' => 0]);
    DB::table('whatsapp_business_phones')->insert([
        'business_id' => $this->biz, 'phone_uuid' => (string) Str::uuid(), 'label' => 'Oficina JOF', 'handles_outbound_default' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'JOF-'.uniqid(), 'account_number' => '999',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
        'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '9'.random_int(1000000000000, 9999999999999),
        'beneficiario_razao_social' => 'Oficina Demonstração', 'created_at' => now(), 'updated_at' => now()]);
});

it('UC-OBD-13 · da agenda ao recebimento: 560,00 aprovados pelo cliente, 2 peças baixadas uma vez e título quitado', function () {
    $os = jofOsNoOrcamento($this);
    $venda = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os}")->get();

    // Sem o cliente aprovar, nenhuma das duas saídas da etapa anda.
    foreach (['aprovar_executar', 'aprovar_pedir_pecas'] as $acao) {
        jofAcao($this, $os, $acao)->assertStatus(422)->assertJsonPath('can_override', false);
    }
    expect(jofEtapa($os))->toBe('aguardando_aprovacao');

    jofClienteAprova($this, $os);

    // A foto da vistoria é de antes: a do serviço só conta depois de a OS entrar em execução (data em segundos).
    $this->travel(5)->minutes();
    // Execução, pelas etapas do quadro.
    jofComo($this, $this->mecanico);
    jofAcao($this, $os, 'aprovar_pedir_pecas')->assertOk()->assertJsonPath('to_stage.key', 'aguardando_pecas');
    jofAcao($this, $os, 'pecas_chegaram')->assertOk()->assertJsonPath('to_stage.key', 'em_execucao');
    expect(jofSaldo($this))->toBe(10.0)->and($venda())->toHaveCount(0);

    // Antes de concluir a tela diz de quem e quanto vai cobrar.
    $previsao = $this->getJson("/oficina-auto/service-orders/{$os}/fsm/gate")->assertOk()->json('forward_action.cobranca');
    expect($previsao['cliente'])->toBe('Ana Exemplo JOF')->and((float) $previsao['valor'])->toBe(560.0);
    jofAcao($this, $os, 'concluir_servico')->assertOk()->assertJsonPath('to_stage.key', 'pronto_retirada');
    jofAcao($this, $os, 'concluir_servico')->assertStatus(422); // segundo clique
    expect($venda())->toHaveCount(1)
        ->and((float) $venda()[0]->final_total)->toBe(560.0)
        ->and((int) $venda()[0]->contact_id)->toBe($this->cliente)
        ->and($venda()[0]->payment_status)->toBe('due')
        ->and(jofSaldo($this))->toBe(8.0);

    // Entrega: com a assinatura ligada, falta a foto do serviço e a assinatura.
    app(AssinaturaEntrega::class)->definir($this->biz, true);
    jofAcao($this, $os, 'entregar')->assertStatus(422)->assertJsonPath('gate.blocking_unmet', 2);
    $this->post("/oficina-auto/ordens-servico/{$os}/fotos", ['photo' => jofFoto('depois.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $traco = UploadedFile::fake()->image('assinatura.png', 40, 20);
    $png = 'data:image/png;base64,'.base64_encode((string) $traco->getContent());
    $this->postJson("/oficina-auto/ordens-servico/{$os}/assinatura", ['assinatura_png' => $png, 'recebido_por' => 'Ana Exemplo'])->assertCreated();
    jofAcao($this, $os, 'entregar')->assertOk()->assertJsonPath('to_stage.key', 'entregue');
    expect($venda())->toHaveCount(1)->and(jofSaldo($this))->toBe(8.0)
        ->and(DB::table('service_orders')->where('id', $os)->value('status'))->toBe('entregue');

    // Recebimento: o mecânico não baixa; o caixa baixa o título de 560,00.
    $titulo = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda()[0]->id)->sole();
    expect((float) $titulo->valor_total)->toBe(560.0)->and((float) $titulo->valor_aberto)->toBe(560.0)->and($titulo->tipo)->toBe('receber')
        ->and((int) $titulo->cliente_id)->toBe($this->cliente);
    $this->post("/financeiro/unificado/{$titulo->id}/baixar", ['valor_baixa' => '560.00', 'meio_pagamento' => 'pix'])->assertForbidden();
    jofComo($this, $this->caixa);
    $this->getJson("/oficina-auto/service-orders/{$os}")->assertOk()->assertJsonPath('cobranca.situacao', 'aberta');
    $this->post("/financeiro/unificado/{$titulo->id}/baixar", ['valor_baixa' => '560.00', 'meio_pagamento' => 'pix'])->assertRedirect();
    expect(session('error'))->toBeNull();
    $titulo = DB::table('fin_titulos')->where('id', $titulo->id)->sole();
    expect($titulo->status)->toBe('quitado')->and((float) $titulo->valor_aberto)->toBe(0.0)
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->sum('valor_baixa'))->toBe(560.0)
        ->and($venda()[0]->payment_status)->toBe('paid');

    // Próxima revisão: em simulação, o carro aparece como devido e nada é enviado.
    DB::table('contacts')->where('id', $this->cliente)->update(['whatsapp_consent' => 1]);
    $this->artisan('oficinaauto:lembretes-revisao', ['--business' => $this->biz, '--dry-run' => true])
        ->expectsOutputToContain('0 enviado(s)')->assertSuccessful();
    expect(collect(app(\Modules\OficinaAuto\Services\LembreteDeRevisao::class)->pendentes($this->biz, now()))->pluck('vehicle_id')->all())
        ->toContain($this->veiculo);

    // Nada saiu: só as 2 mensagens (link e PIN), presas na fila de mentira.
    Bus::assertDispatchedTimes(SendWhatsappMessageJob::class, 2);
    Http::assertNotSent(fn ($r) => parse_url($r->url(), PHP_URL_HOST) !== '127.0.0.1'); // só o desenho da tela, na própria máquina
    Mail::assertNothingOutgoing();
});

it('UC-OBD-14 · a empresa vizinha não vê nem mexe na OS e no veículo, e o cliente não aprova duas vezes', function () {
    $os = jofOsNoOrcamento($this);
    $m = jofMensagens($this, $os);

    $vizinha = $this->seededSupportClientTenant();
    $outro = $this->usuarioComPermissoes(['oficinaauto.access', 'oficinaauto.service_order.view', 'oficinaauto.service_order.create',
        'oficinaauto.service_order.update', 'oficinaauto.vehicle.view', 'oficinaauto.vehicle.update'], $vizinha);
    jofComo($this, $outro);
    $this->get("/oficina-auto/ordens-servico/{$os}")->assertNotFound();
    $this->get("/oficina-auto/veiculos/{$this->veiculo}")->assertNotFound();
    jofAcao($this, $os, 'cancelar_os')->assertNotFound();
    $this->postJson("/oficina-auto/ordens-servico/{$os}/items", ['tipo' => 'mao_obra', 'descricao' => 'X', 'valor_unitario' => 1])->assertNotFound();
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertNotFound();
    foreach (['/oficina-auto/ordens-servico/board', '/oficina-auto/ordens-servico', '/oficina-auto/veiculos'] as $tela) {
        $this->get($tela)->assertOk()->assertDontSee('Ana Exemplo JOF')
            ->assertDontSee((string) DB::table('vehicles')->where('id', $this->veiculo)->value('plate'));
    }
    expect(jofEtapa($os))->toBe('aguardando_aprovacao')
        ->and(DB::table('oficina_service_order_items')->where('service_order_id', $os)->whereNull('deleted_at')->count())->toBe(3);

    // Link de uso único: aprovado, não abre de novo.
    jofComo($this, null);
    $this->post($m['url'], ['decisao' => 'aprovar', 'pin' => $m['pin']])->assertSessionHas('success');
    $this->get($m['url'])->assertInertia(fn ($p) => $p->where('erro', 'link_invalido')->where('os', null));
    $this->post($m['url'], ['decisao' => 'rejeitar', 'pin' => $m['pin']])->assertSessionHas('error');
    expect(DB::table('service_orders')->where('id', $os)->value('approval_decision'))->toBe('approved');
});

it('UC-OBD-15 · OS concluída não aceita item novo, e a venda fica no nome de quem concluiu', function () {
    $os = jofOsNoOrcamento($this);
    jofClienteAprova($this, $os);
    jofComo($this, $this->mecanico);
    jofAcao($this, $os, 'aprovar_executar')->assertOk();
    jofAcao($this, $os, 'concluir_servico')->assertOk();
    $venda = DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os}")->sole();
    expect((int) $venda->created_by)->toBe((int) $this->mecanico->id);

    $itens = fn () => DB::table('oficina_service_order_items')->where('service_order_id', $os)->whereNull('deleted_at');
    $item = (int) $itens()->where('product_id', $this->peca->productId)->value('id');
    $rota = "/oficina-auto/ordens-servico/{$os}/items";
    $this->postJson($rota, ['tipo' => 'peca', 'descricao' => 'Peça a mais', 'quantidade' => 3, 'valor_unitario' => 50, 'product_id' => $this->peca->productId])
        ->assertStatus(422);
    $this->putJson("{$rota}/{$item}", ['quantidade' => 5])->assertStatus(422);
    $this->deleteJson("{$rota}/{$item}")->assertStatus(422);

    expect($itens()->count())->toBe(3)->and((float) $itens()->sum('valor_total'))->toBe(560.0)
        ->and((float) DB::table('transactions')->where('id', $venda->id)->value('final_total'))->toBe(560.0)
        ->and(jofSaldo($this))->toBe(8.0);
});

it('UC-OBD-16 · peça dividida em dois depósitos sai dos dois', function () {
    $outro = EstoqueFixture::locationId($this->biz, '-JOF2');
    EstoqueFixture::setStock($this->peca, 0, $this->loc, 1);
    EstoqueFixture::setStock($this->peca, 0, $outro, 1);
    $os = jofOsNoOrcamento($this);
    jofClienteAprova($this, $os);
    jofComo($this, $this->mecanico);
    jofAcao($this, $os, 'aprovar_executar')->assertOk();
    jofAcao($this, $os, 'concluir_servico')->assertOk();

    expect([EstoqueFixture::currentStock($this->peca, 0, $this->loc), EstoqueFixture::currentStock($this->peca, 0, $outro)])->toBe([0.0, 0.0]);
});

it('UC-OBD-17 · item incluído depois do sim do cliente pede outro sim, e nada é enviado sozinho', function () {
    $os = jofOsNoOrcamento($this);
    jofClienteAprova($this, $os);
    jofComo($this, $this->mecanico);
    jofAcao($this, $os, 'aprovar_executar')->assertOk();
    $enviados = fn () => Bus::dispatched(EnviarLinkAprovacaoWhatsappJob::class)->count();
    $antes = $enviados();
    $estado = fn () => $this->getJson("/oficina-auto/service-orders/{$os}")->assertOk()->json('approval.state');
    $rota = "/oficina-auto/ordens-servico/{$os}/items";
    $maoDeObra = (int) DB::table('oficina_service_order_items')->where('service_order_id', $os)->where('descricao', 'Troca das pastilhas')->value('id');

    // Baixar o preço não pede nada.
    $this->putJson("{$rota}/{$maoDeObra}", ['valor_unitario' => 100])->assertOk()->assertJsonPath('precisa_nova_aprovacao', false);
    expect($estado())->toBe('approved');

    // Disco de 200,00 que o cliente não viu: a aprovação cai, a OS não conclui e nenhuma mensagem sai.
    $disco = (int) $this->postJson($rota, ['tipo' => 'peca', 'descricao' => 'Disco de freio', 'quantidade' => 1, 'valor_unitario' => 200])
        ->assertCreated()->assertJsonPath('precisa_nova_aprovacao', true)->json('id');
    expect($estado())->toBe('none')->and($enviados())->toBe($antes);
    $this->getJson("/oficina-auto/service-orders/{$os}")->assertJsonPath('approval.mudou', true);
    jofAcao($this, $os, 'concluir_servico')->assertStatus(422)->assertJsonPath('gate.blocking_unmet', 1);
    expect(DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os}")->exists())->toBeFalse()->and(jofSaldo($this))->toBe(10.0);

    // Tirou o disco: volta a valer o sim que já existia.
    $this->deleteJson("{$rota}/{$disco}")->assertOk()->assertJsonPath('precisa_nova_aprovacao', false);
    expect($estado())->toBe('approved');

    // Subiu o preço do que estava aprovado: pede de novo. A pessoa envia pelo botão, o cliente aprova e a OS conclui.
    $this->putJson("{$rota}/{$maoDeObra}", ['valor_unitario' => 200])->assertOk()->assertJsonPath('precisa_nova_aprovacao', true);
    jofComo($this, $this->atendente);
    $this->post("/oficina-auto/ordens-servico/{$os}/enviar-aprovacao")->assertRedirect();
    expect((int) session('status.success'))->toBe(1, (string) session('status.msg'))->and($enviados())->toBe($antes + 1);
    jofComo($this, $this->mecanico);
    expect($estado())->toBe('pending');
    jofAcao($this, $os, 'concluir_servico')->assertStatus(422);

    Cache::flush(); // o PIN novo é o que vale
    $pin = app(AprovacaoOsService::class)->gerarTokenAprovacao(ServiceOrder::withoutGlobalScopes()->findOrFail($os));
    jofComo($this, null);
    $this->post('/aprovar-os/'.$pin['token'], ['decisao' => 'aprovar', 'pin' => $pin['pin']])->assertSessionHas('success');
    jofComo($this, $this->mecanico);
    jofAcao($this, $os, 'concluir_servico')->assertOk();
    // 80 + 300 + 1,5 x 200 = 680,00
    expect((float) DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os}")->value('final_total'))->toBe(680.0);
});

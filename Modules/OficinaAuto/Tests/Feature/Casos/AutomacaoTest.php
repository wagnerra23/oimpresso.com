<?php

declare(strict_types=1);

/** UC-OGE-09, UC-OGE-10, UC-OGE-11, UC-OHP-01, UC-OHP-02. @covers-us US-OFICINA-051 */

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    $this->travelTo(now()->next('Monday')->setTime(7, 0));
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
});

/** Automações da oficina, sem IA paga (função `automacao`). */
it('A00 · desligada, nenhuma rota responde', function () {
    foreach (['dia', 'mensagens', 'fora-do-normal', 'repetidos', 'previsoes', 'horarios', 'pedidos'] as $r) {
        $this->getJson("/oficina-auto/automacao/{$r}")->assertNotFound();
    }
    $link = app(\Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs::class)->linkDeHorario($this->f->biz);
    $this->getJson(parse_url($link, PHP_URL_PATH))->assertNotFound();
});

it('A01 · o resumo do dia mostra só o que tem alguém esperando', function () {
    $this->f->ligar('automacao');
    $this->getJson('/oficina-auto/automacao/dia')->assertOk()->assertExactJson(['partes' => []]);
    $atrasada = $this->f->os(null, ['expected_completion' => now()->addHour()->format('Y-m-d\TH:i')]);
    DB::table('service_orders')->where('id', $atrasada)->update(['expected_completion' => now()->subHour()]);
    [$pronta] = $this->f->osOrcada('pronto_retirada');
    [$espera] = $this->f->osOrcada('aguardando_aprovacao');
    $partes = collect($this->getJson('/oficina-auto/automacao/dia')->assertOk()->json('partes'))->keyBy('tipo');
    expect($partes->keys()->all())->toBe(['promessa', 'orcamento', 'pronto'])
        ->and($partes['promessa']['ordens'])->toBe([$atrasada])->and($partes['pronto']['ordens'])->toBe([$pronta])->and($partes['orcamento']['ordens'])->toBe([$espera]);
});

it('A02 · deixa pronta a mensagem de orçamento parado, carro pronto e agenda de amanhã, e não envia nada', function () {
    $this->f->ligar('automacao');
    \Illuminate\Support\Facades\Queue::fake();
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    [$pronta] = $this->f->osOrcada('pronto_retirada');
    $this->post('/oficina-auto/agenda', ['vehicle_id' => $this->f->veiculo(), 'inicio' => now()->addDay()->format('Y-m-d').'T09:00', 'motivo' => 'Revisão'])->assertSessionHasNoErrors();
    $lista = fn () => collect($this->getJson('/oficina-auto/automacao/mensagens')->assertOk()->json('mensagens'));
    expect($lista()->pluck('motivo')->all())->toBe(['pronto', 'agenda']); // enviado hoje ainda não está parado
    DB::table('service_orders')->where('id', $os)->update(['approval_requested_at' => now()->subDays(3)]);
    expect($lista()->pluck('motivo')->all())->toBe(['orcamento', 'pronto', 'agenda']);
    $m = $lista()->firstWhere('os', $pronta);
    expect($m['texto'])->toContain('está pronto para retirada')->not->toContain('480');
    $this->postJson('/oficina-auto/automacao/mensagens', ['chave' => $m['chave'], 'usada' => true])->assertOk();
    $this->postJson('/oficina-auto/automacao/mensagens', ['chave' => $m['chave'], 'usada' => true])->assertStatus(422);
    expect($lista()->pluck('motivo')->all())->toBe(['orcamento', 'agenda']);
    DB::table('contacts')->where('id', $this->f->cliente)->update(['whatsapp_consent' => false]);
    expect($lista()->all())->toBe([]);
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('A03 · lembra o serviço recusado depois de um mês, com o de segurança primeiro', function () {
    $this->f->ligar('automacao');
    $v = $this->f->veiculo();
    foreach ([['Palheta', 0], ['Pastilha de freio', 1]] as [$d, $s]) {
        DB::table('oficina_servicos_recusados')->insert(['business_id' => $this->f->biz, 'vehicle_id' => $v, 'service_order_id' => 1, 'tipo' => 'peca', 'descricao' => $d, 'quantidade' => 1, 'valor_unitario' => 50, 'valor_total' => 50, 'seguranca' => $s, 'created_at' => now()->subDays(40), 'updated_at' => now()]);
    }
    $m = $this->getJson('/oficina-auto/automacao/mensagens')->assertOk()->json('mensagens');
    expect($m)->toHaveCount(1)->and($m[0]['titulo'])->toBe('Item de segurança recusado: Pastilha de freio, Palheta');
});

/** Duas visitas com km: 30 dias e 3.000 km, ou seja, 100 km por dia. */
function carroQueRoda($f): int
{
    $v = $f->veiculo();
    foreach ([[30, 50000], [0, 53000]] as [$dias, $km]) {
        $os = $f->os($v, ['mileage_at_service' => $km]);
        DB::table('service_orders')->where('id', $os)->update(['entered_at' => now()->subDays($dias), 'status' => 'entregue']);
    }

    return $v;
}

it('A04 · prevê a data da manutenção pelo uso do carro e monta o plano de 12 meses', function () {
    $this->f->ligar('automacao', 'frota', 'equipe');
    $v = carroQueRoda($this->f);
    $this->postJson("/oficina-auto/veiculos/{$v}/planos", ['descricao' => 'Troca de óleo', 'a_cada_km' => 10000, 'ultimo_km' => 44000])->assertOk();
    $this->postJson("/oficina-auto/veiculos/{$v}/planos", ['descricao' => 'Correia', 'a_cada_km' => 90000, 'ultimo_km' => 0])->assertOk();
    $p = $this->getJson('/oficina-auto/automacao/previsoes?dias=30')->assertOk()->json('previsoes');
    expect($p)->toHaveCount(1)->and($p[0])->toMatchArray(['descricao' => 'Troca de óleo', 'km' => 54000, 'estimada' => true, 'vencido' => false, 'data' => now()->addDays(10)->toDateString()]);
    DB::table('oficina_servicos_recusados')->insert(['business_id' => $this->f->biz, 'vehicle_id' => $v, 'service_order_id' => 1, 'tipo' => 'peca', 'descricao' => 'Amortecedor', 'quantidade' => 1, 'valor_unitario' => 400, 'valor_total' => 400, 'seguranca' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $meses = $this->getJson("/oficina-auto/veiculos/{$v}/plano-do-ano")->assertOk()->json('meses');
    expect($meses[0]['mes'])->toBe(now()->format('Y-m'))->and($meses[0]['itens'][0]['descricao'])->toBe('Amortecedor')->and((float) $meses[0]['itens'][0]['valor'])->toBe(400.0);
    $sem = $this->f->usuario(['oficinaauto.vehicle.view']);
    $this->f->como($sem);
    expect($this->getJson("/oficina-auto/veiculos/{$v}/plano-do-ano")->assertOk()->json('meses.0.itens.0.valor'))->toBeNull();
});

it('A05 · acha horário livre respeitando turno, box e o que já está marcado', function () {
    $this->f->ligar('automacao', 'equipe');
    $this->f->ajustar(['boxes' => ['Box 1']]);
    $m = $this->f->usuario(['oficinaauto.service_order.view']);
    $this->putJson("/oficina-auto/escala/{$m->id}", ['dias' => [['dia_semana' => 1, 'inicio' => '08:00', 'fim' => '12:00'], ['dia_semana' => 2, 'inicio' => '13:00', 'fim' => '15:00']]])->assertOk();
    $livres = fn (int $min) => $this->getJson("/oficina-auto/automacao/horarios?minutos={$min}")->assertOk()->json('horarios');
    expect($livres(60)[0])->toMatchArray(['inicio' => now()->format('Y-m-d').'T08:00', 'box' => 'Box 1', 'mecanico_id' => $m->id]);
    $this->post('/oficina-auto/agenda', ['vehicle_id' => $this->f->veiculo(), 'inicio' => now()->format('Y-m-d').'T08:00', 'motivo' => 'x'])->assertSessionHasNoErrors();
    $a = (int) DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->max('id');
    $this->postJson("/oficina-auto/agenda/{$a}/reservar", ['box_label' => 'Box 1', 'duracao_min' => 150])->assertOk();
    expect($livres(60)[0]['inicio'])->toBe(now()->format('Y-m-d').'T10:30')->and($livres(120)[0]['inicio'])->toBe(now()->addDay()->format('Y-m-d').'T13:00');
    // o horário sugerido passa na mesma conferência da agenda
    $s = $livres(60)[0];
    $this->post('/oficina-auto/agenda', ['vehicle_id' => $this->f->veiculo(), 'inicio' => $s['inicio'], 'motivo' => 'x'])->assertSessionHasNoErrors();
    $b = (int) DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->max('id');
    $this->postJson("/oficina-auto/agenda/{$b}/reservar", ['box_label' => $s['box'], 'mecanico_id' => $s['mecanico_id'], 'duracao_min' => 60])->assertOk();
});

it('A06 · o cliente pede horário pelo link; a agenda só muda quando a oficina aceita', function () {
    $this->f->ligar('automacao');
    $this->f->veiculo(null, ['plate' => 'TST1A23']);
    $link = parse_url($this->getJson('/oficina-auto/automacao/pedidos')->assertOk()->json('link'), PHP_URL_PATH);
    $this->f->como(null);
    $this->getJson($link)->assertOk()->assertJsonStructure(['oficina', 'de', 'ate']);
    $d = ['nome' => 'Cliente Exemplo', 'celular' => '(48) 90000-0000', 'placa' => 'tst-1a23', 'dia' => now()->addDays(2)->toDateString(), 'periodo' => 'manha', 'motivo' => 'Barulho no freio'];
    $this->postJson($link, ['placa' => 'xx'] + $d)->assertStatus(422);
    $this->postJson($link, ['dia' => now()->subDay()->toDateString()] + $d)->assertStatus(422);
    $this->postJson($link, $d)->assertOk();
    $this->postJson($link, $d)->assertOk(); // toque duplo
    $this->postJson($link, ['placa' => 'TST9Z99'] + $d)->assertOk();
    $this->postJson($link.'x', $d)->assertNotFound();
    expect(DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->count())->toBe(0);
    $this->f->como($this->f->gerente);
    [$conhecido, $novo] = $this->getJson('/oficina-auto/automacao/pedidos')->json('pedidos');
    $quando = now()->addDays(2)->format('Y-m-d').'T09:00';
    $this->postJson("/oficina-auto/automacao/pedidos/{$novo['id']}/aceitar", ['inicio' => $quando])->assertStatus(422);
    $this->postJson("/oficina-auto/automacao/pedidos/{$conhecido['id']}/aceitar", ['inicio' => $quando])->assertOk();
    $this->postJson("/oficina-auto/automacao/pedidos/{$conhecido['id']}/aceitar", ['inicio' => $quando])->assertStatus(422);
    $this->postJson("/oficina-auto/automacao/pedidos/{$novo['id']}/recusar")->assertOk();
    expect($this->getJson('/oficina-auto/automacao/pedidos')->json('pedidos'))->toBe([])->and(DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->count())->toBe(1);
});

it('A06 · aceitar um horário sugerido já reserva o box e o mecânico, e não marca nada se um deles estiver ocupado', function () {
    $this->f->ligar('automacao', 'equipe');
    $this->f->ajustar(['boxes' => ['Box 1']]);
    $this->f->veiculo(null, ['plate' => 'TST1A23']);
    $this->f->veiculo(null, ['plate' => 'TST4B56']);
    $m = $this->f->usuario(['oficinaauto.service_order.view']);
    $dia = now()->addDays(2);
    $this->putJson("/oficina-auto/escala/{$m->id}", ['dias' => [['dia_semana' => $dia->dayOfWeek, 'inicio' => '08:00', 'fim' => '18:00']]])->assertOk();
    $link = parse_url($this->getJson('/oficina-auto/automacao/pedidos')->json('link'), PHP_URL_PATH);
    foreach (['TST1A23', 'TST4B56'] as $placa) {
        $this->postJson($link, ['nome' => 'Cliente Exemplo', 'celular' => '(48) 90000-0000', 'placa' => $placa, 'dia' => $dia->toDateString(), 'periodo' => 'manha', 'motivo' => 'Barulho no freio'])->assertOk();
    }
    [$um, $dois] = $this->getJson('/oficina-auto/automacao/pedidos')->json('pedidos');
    $s = $this->getJson('/oficina-auto/automacao/horarios?de='.$dia->toDateString())->json('horarios.0');
    $corpo = ['inicio' => $s['inicio'], 'box_label' => $s['box'], 'mecanico_id' => $s['mecanico_id']];
    $this->postJson("/oficina-auto/automacao/pedidos/{$um['id']}/aceitar", $corpo)->assertOk();
    expect((array) DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->first(['box_label', 'mecanico_id']))->toBe(['box_label' => 'Box 1', 'mecanico_id' => $m->id]);
    $this->postJson("/oficina-auto/automacao/pedidos/{$dois['id']}/aceitar", $corpo)->assertStatus(422);
    expect(DB::table('oficina_agendamentos')->where('business_id', $this->f->biz)->count())->toBe(1)
        ->and($this->getJson('/oficina-auto/automacao/pedidos')->json('pedidos'))->toHaveCount(1);
});

it('A07 · avisa OS com margem baixa, custo faltando ou tempo estourado, sem mostrar dinheiro a quem não pode ver', function () {
    $this->f->ligar('automacao', 'pecas', 'equipe');
    [$os, $i] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('patch', $os, "items/{$i['peca']}/ficha", ['custo_previsto' => 235])->assertOk();
    $avisos = fn () => collect($this->getJson('/oficina-auto/automacao/fora-do-normal')->assertOk()->json('avisos'));
    expect($avisos()->pluck('tipo')->all())->toBe(['margem']); // 480 de receita, 470 de peça
    $this->f->fazer('patch', $os, "items/{$i['mao_obra']}/ficha", ['minutos_previstos' => 30])->assertOk();
    DB::table('oficina_os_tempos')->insert(['business_id' => $this->f->biz, 'service_order_id' => $os, 'item_id' => $i['mao_obra'], 'user_id' => $this->f->gerente->id, 'inicio' => now()->subHours(2), 'fim' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect($avisos()->pluck('tipo')->all())->toBe(['tempo', 'margem']);
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view']));
    expect($avisos()->pluck('tipo')->all())->toBe(['tempo']);
});

it('A08 · mostra o defeito que volta no mesmo carro e no mesmo modelo', function () {
    $this->f->ligar('automacao');
    $carros = array_map(fn () => $this->f->veiculo(null, ['brand' => 'Marca', 'model' => 'Modelo X']), range(1, 3));
    foreach ([$carros[0], ...$carros] as $v) {
        $this->f->osOrcada('entregue', $v);
    }
    $r = $this->getJson('/oficina-auto/automacao/repetidos')->assertOk()->json();
    expect(collect($r['carros'])->firstWhere('descricao', 'Pastilha de freio'))->toMatchArray(['vehicle_id' => $carros[0], 'vezes' => 2])
        ->and(collect($r['modelos'])->firstWhere('descricao', 'Pastilha de freio'))->toMatchArray(['modelo' => 'Marca Modelo X', 'carros' => 3]);
});

it('A09 · nada da empresa vizinha aparece', function () {
    $this->f->ligar('automacao');
    $vizinho = (int) DB::table('business')->where('id', '!=', $this->f->biz)->value('id');
    app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->definir($vizinho, ['automacao']);
    $v = $this->f->veiculo($this->f->contato('Vizinho', $vizinho), ['business_id' => $vizinho, 'plate' => 'VZN1A11']);
    DB::table('oficina_servicos_recusados')->insert(['business_id' => $vizinho, 'vehicle_id' => $v, 'service_order_id' => 1, 'tipo' => 'peca', 'descricao' => 'X', 'quantidade' => 1, 'valor_unitario' => 1, 'valor_total' => 1, 'created_at' => now()->subDays(60), 'updated_at' => now()]);
    app(\Modules\OficinaAuto\Services\Automacao\HorariosDaOficina::class)->pedir($vizinho, ['nome' => 'V', 'celular' => '4890000000', 'placa' => 'VZN1A11', 'dia' => now()->toDateString(), 'periodo' => 'manha', 'motivo' => 'x']);
    expect($this->getJson('/oficina-auto/automacao/mensagens')->json('mensagens'))->toBe([])->and($this->getJson('/oficina-auto/automacao/pedidos')->json('pedidos'))->toBe([]);
    $this->getJson("/oficina-auto/veiculos/{$v}/plano-do-ano")->assertStatus(422);
});

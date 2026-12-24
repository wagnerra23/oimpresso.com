<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * O que as telas das funções por empresa recebem do servidor: ligada, desligada, sem permissão e de outra empresa.
 *
 * @covers-us US-OFICINA-050
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->withoutVite();
    $this->f = new OficinaFixture($this);
});

function propsDe($resposta): array
{
    return $resposta->assertOk()->viewData('page')['props'];
}

it('UC-OGE-01 · sem função ligada a Gestão não existe, e as telas recebem o mesmo de antes', function () {
    $this->f->ligar();
    [$os] = $this->f->osOrcada('em_diagnostico');
    $this->get('/oficina-auto/gestao')->assertNotFound();
    $this->getJson('/oficina-auto/opcoes?tipo=usuario')->assertNotFound();
    expect(propsDe($this->get("/oficina-auto/ordens-servico/{$os}"))['order'])->not->toHaveKey('recursos')
        ->and(propsDe($this->get('/oficina-auto/agenda'))['boxes'])->toBeNull()
        ->and(propsDe($this->get('/oficina-auto/ordens-servico/create'))['avisos_ligados'])->toBeFalse()
        ->and(propsDe($this->get("/oficina-auto/ordens-servico/{$os}/edit"))['versao'])->toBeNull();
});

it('UC-OGE-02 · com função ligada a Gestão abre com as partes da empresa', function () {
    $this->f->ligar('pecas', 'equipe', 'controle');
    $this->f->ajustar(['boxes' => ['Box 1']]);
    [$os] = $this->f->osOrcada('em_diagnostico');
    $p = propsDe($this->get('/oficina-auto/gestao'));
    expect($p['recursos'])->toBe(['controle', 'pecas', 'equipe'])->and($p['gerente'])->toBeTrue()->and($p['ve_valores'])->toBeTrue()
        ->and(propsDe($this->get("/oficina-auto/ordens-servico/{$os}"))['order']['recursos'])->toBe(['controle', 'pecas', 'equipe'])
        ->and(propsDe($this->get('/oficina-auto/agenda'))['boxes'])->toBe(['Box 1'])
        ->and(propsDe($this->get('/oficina-auto/ordens-servico/create'))['avisos_ligados'])->toBeTrue()
        ->and(propsDe($this->get("/oficina-auto/ordens-servico/{$os}/edit"))['versao'])->toBeString();
});

it('UC-OGE-03 · a busca só acha gente, fornecedor e peça da própria empresa', function () {
    $this->f->ligar('pecas');
    $outra = (int) DB::table('business')->where('id', '!=', $this->f->biz)->value('id');
    $nome = 'Fornecedor '.uniqid();
    foreach ([$this->f->biz, $outra] as $biz) {
        DB::table('contacts')->insert(['business_id' => $biz, 'type' => 'supplier', 'name' => $nome, 'mobile' => '', 'created_by' => $this->f->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    expect($this->getJson('/oficina-auto/opcoes?tipo=fornecedor&q='.urlencode($nome))->assertOk()->json('opcoes'))->toHaveCount(1);
    foreach (['usuario', 'cliente', 'seguradora', 'unidade', 'compra', 'veiculo', 'peca', 'conversa'] as $tipo) {
        $this->getJson("/oficina-auto/opcoes?tipo={$tipo}&q=a")->assertOk()->assertJsonStructure(['opcoes']);
    }
    $this->getJson('/oficina-auto/opcoes?tipo=senha')->assertStatus(422);
});

it('UC-OGE-04 · só o gerente muda turnos, contratos e ajustes; quem não vê valores não vê contratos', function () {
    $this->f->ligar('equipe', 'frota');
    $this->putJson("/oficina-auto/frotas/{$this->f->cliente}", ['limite_aprovacao' => 500, 'prazo_dias' => 30])->assertOk();
    $this->getJson('/oficina-auto/frotas')->assertOk()->assertJsonPath('frotas.0.contact_id', $this->f->cliente)->assertJsonPath('frotas.0.prazo_dias', 30);
    $m = $this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']);
    $this->putJson("/oficina-auto/escala/{$m->id}", ['dias' => [['dia_semana' => 1, 'inicio' => '08:00', 'fim' => '18:00']]])->assertOk();
    $doMecanico = collect($this->getJson('/oficina-auto/escalas')->assertOk()->json('escalas'))->firstWhere('user_id', $m->id);
    expect($doMecanico['dias'])->toBe([['dia_semana' => 1, 'inicio' => '08:00', 'fim' => '18:00']]);
    $this->f->como($m);
    expect(propsDe($this->get('/oficina-auto/gestao')))->toMatchArray(['gerente' => false, 've_valores' => false]);
    $this->getJson('/oficina-auto/escalas')->assertForbidden();
    $this->getJson('/oficina-auto/frotas')->assertForbidden();
    $this->getJson('/oficina-auto/recursos')->assertForbidden();
});

it('UC-OGE-05 · quem não vê valores edita o item sem apagar o preço', function () {
    $this->f->ligar('equipe');
    [$os, $itens] = $this->f->osOrcada('em_diagnostico');
    $antes = DB::table('oficina_service_order_items')->where('id', $itens['mao_obra'])->value('valor_unitario');
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    $url = "/oficina-auto/ordens-servico/{$os}/items/{$itens['mao_obra']}";
    $this->putJson($url, ['descricao' => 'Troca feita', 'quantidade' => 1, 'valor_unitario' => 0])->assertOk()->assertJsonPath('valor_unitario', null);
    $depois = DB::table('oficina_service_order_items')->where('id', $itens['mao_obra'])->first();
    expect((float) $depois->valor_unitario)->toBe((float) $antes)->and($depois->descricao)->toBe('Troca feita');
});

it('UC-OGE-06 · a OS conta quem está com o serviço, os planos do carro e os nomes, sem número solto', function () {
    $this->f->ligar('equipe', 'frota', 'pecas');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $m = $this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']);
    DB::table('users')->where('id', $m->id)->update(['first_name' => 'Ana', 'last_name' => 'Reis']);
    $veiculo = (int) DB::table('service_orders')->where('id', $os)->value('vehicle_id');
    $this->postJson("/oficina-auto/veiculos/{$veiculo}/planos", ['descricao' => 'Troca de óleo', 'a_cada_km' => 10000])->assertOk();
    $this->f->como($m->fresh());
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/iniciar")->assertOk();
    $r = $this->getJson("/oficina-auto/ordens-servico/{$os}/recursos")->assertOk();
    expect($r->json('andamento.0.user_id'))->toBe($m->id)->and($r->json("nomes.pessoas.{$m->id}"))->toBe('Ana Reis')
        ->and($r->json('planos.0.descricao'))->toBe('Troca de óleo')->and($r->json('ve_valores'))->toBeFalse()->and($r->json('lucro'))->toBeNull();
});

it('UC-OAC-01 e UC-OFR-01 · o link abre a página do cliente; link trocado ou função desligada respondem 404 sem dizer qual foi', function () {
    $this->f->ligar('acompanhamento', 'frota');
    $this->putJson("/oficina-auto/frotas/{$this->f->cliente}", ['prazo_dias' => 30])->assertOk();
    [$os] = $this->f->osOrcada('em_execucao');
    $link = parse_url($this->getJson("/oficina-auto/ordens-servico/{$os}/link")->json('url'), PHP_URL_PATH);
    $frota = parse_url($this->getJson("/oficina-auto/frotas/{$this->f->cliente}/link")->json('url'), PHP_URL_PATH);
    auth()->logout();
    $pagina = $this->get($link);
    expect(propsDe($pagina)['os'])->toHaveKeys(['placa', 'etapa', 'etapas', 'previsao', 'pronto'])->not->toHaveKeys(['valor', 'total', 'cliente', 'telefone'])
        ->and($pagina->viewData('page')['component'])->toBe('OficinaAuto/AcompanhamentoPublico')
        ->and(propsDe($this->get($frota))['frota']['ordens'][0]['os'])->toBe($os);
    $this->get($link.'x')->assertNotFound();
    $this->get('/frota/'.basename($link))->assertNotFound(); // link de uma OS não abre a frota
    $this->f->ligar();
    $this->get($link)->assertNotFound();
    $this->get($frota)->assertNotFound();
});

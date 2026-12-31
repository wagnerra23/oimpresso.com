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

/** Casos da oficina pequena: defeitos e controle da OS (função `controle`). */
it('P01 · placa repetida é recusada', function () {
    $this->f->veiculo(null, ['plate' => 'OFP1001']);
    $this->post('/oficina-auto/veiculos', ['plate' => 'ofp-1001', 'vehicle_type' => 'automovel'])->assertSessionHasErrors('plate');
    expect(DB::table('vehicles')->where('business_id', $this->f->biz)->whereNull('deleted_at')->whereRaw("REPLACE(UPPER(plate),'-','') = 'OFP1001'")->count())->toBe(1);
});

it('P54 · placa antiga e Mercosul são o mesmo carro, e km menor pede confirmação', function () {
    $this->f->ligar('controle');
    $v = $this->f->veiculo(null, ['plate' => 'OFP1C34']);
    $this->post('/oficina-auto/veiculos', ['plate' => 'OFP1234', 'vehicle_type' => 'automovel'])->assertSessionHasErrors('plate');
    $this->post('/oficina-auto/veiculos', ['plate' => 'OFP1334', 'vehicle_type' => 'automovel'])->assertSessionHasNoErrors();

    $this->f->os($v, ['mileage_at_service' => 50000]);
    $os = ['vehicle_id' => $v, 'contact_id' => $this->f->cliente, 'order_type' => 'mecanica', 'status' => 'aberta', 'mileage_at_service' => 49000];
    $this->post('/oficina-auto/ordens-servico', $os)->assertSessionHasErrors('mileage_at_service');
    $this->post('/oficina-auto/ordens-servico', $os + ['km_confirmado' => true])->assertSessionHasNoErrors();
    $this->getJson("/oficina-auto/avisos-da-abertura?vehicle_id={$v}&km=10")->assertOk()->assertJsonPath('avisos.0.tipo', 'km');
});

it('P54 · com a função desligada nada muda: as duas placas entram e o km não é conferido', function () {
    $v = $this->f->veiculo(null, ['plate' => 'OFP1C34']);
    $this->post('/oficina-auto/veiculos', ['plate' => 'OFP1234', 'vehicle_type' => 'automovel'])->assertSessionHasNoErrors();
    $this->f->os($v, ['mileage_at_service' => 50000]);
    $this->f->os($v, ['mileage_at_service' => 49000]);
    expect(DB::table('service_orders')->where('vehicle_id', $v)->count())->toBe(2);
});

it('P11 · orçamento recusado: nada cobrado nem baixado, situação cancelada e carro livre', function () {
    $this->f->ligar('controle');
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->acao($os, 'recusar_orcamento')->assertOk();
    $o = $this->f->linha($os);
    expect($o->status)->toBe('cancelada')->and($this->f->venda($os))->toBeNull()->and($this->f->saldo())->toBe(10.0)
        ->and(DB::table('vehicles')->where('id', $o->vehicle_id)->value('current_rental_id'))->toBeNull();
});

it('P32 · cancelar OS aberta fecha a situação e solta o carro', function () {
    $this->f->ligar('controle');
    $os = $this->f->os();
    expect((int) DB::table('vehicles')->where('id', $this->f->linha($os)->vehicle_id)->value('current_rental_id'))->toBe($os);
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->linha($os)->status)->toBe('cancelada')
        ->and(DB::table('vehicles')->where('id', $this->f->linha($os)->vehicle_id)->value('current_rental_id'))->toBeNull();
});

it('P40 · excluir OS já cobrada é recusado, e excluir OS aberta continua valendo', function () {
    $this->f->ligar('controle');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->delete("/oficina-auto/ordens-servico/{$os}")->assertRedirect();
    expect($this->f->linha($os)->deleted_at)->toBeNull()->and($this->f->venda($os)->status)->toBe('final');
    $aberta = $this->f->os();
    $this->delete("/oficina-auto/ordens-servico/{$aberta}")->assertRedirect();
    expect($this->f->linha($aberta)->deleted_at)->not->toBeNull();
});

it('P36 e P40 · reabrir desfaz venda, título e estoque; concluir de novo cobra o valor certo uma vez', function (array $funcoes) {
    $this->f->ligar(...$funcoes);
    [$os, $itens] = $this->f->osOrcada('entregue');
    $primeira = $this->f->venda($os);
    expect((float) $primeira->final_total)->toBe(480.0)->and($this->f->saldo())->toBe(8.0);

    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Barulho voltou'])->assertOk();
    $o = $this->f->linha($os);
    expect($o->status)->toBe('em_servico')->and($this->f->etapa($os))->toBe('em_execucao')->and($o->transaction_id)->toBeNull()
        ->and($o->delivered_at)->toBeNull()->and($this->f->saldo())->toBe(10.0)
        ->and(DB::table('transactions')->where('id', $primeira->id)->value('status'))->toBe('cancelled')
        ->and(DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $primeira->id)->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->count())->toBe(0);

    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 3])->assertOk();
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $vivas = DB::table('transactions')->where('business_id', $this->f->biz)->where('os_ref', "SO-{$os}")->where('status', 'final')->get();
    expect($vivas)->toHaveCount(1)->and((float) $vivas[0]->final_total)->toBe(630.0)->and($this->f->saldo())->toBe(7.0);
})->with(['com venda simples' => [['controle']], 'com venda detalhada' => [['controle', 'venda']], 'com peça separada' => [['controle', 'venda', 'pecas']]]);

it('P36 · reabrir é do gerente, só de OS concluída, e venda com dinheiro recebido não é desfeita', function () {
    $this->f->ligar('controle');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']));
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'x'])->assertForbidden();
    $this->f->como($this->f->gerente);
    $this->f->receber((int) $this->f->venda($os)->id);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'x'])->assertStatus(422);
    expect($this->f->linha($os)->status)->toBe('concluida')->and($this->f->venda($os)->status)->toBe('final')->and($this->f->saldo())->toBe(8.0);
    $this->f->fazer('post', $this->f->os(), 'reabrir', ['motivo' => 'x'])->assertStatus(422);
});

it('P41 · cliente desiste com o carro desmontado: cobra só o que foi feito', function () {
    $this->f->ligar('controle', 'venda', 'pecas');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    expect($this->f->saldo())->toBe(8.0); // peça separada na aprovação
    $this->f->fazer('post', $os, 'encerrar', ['motivo' => 'Desistiu', 'itens' => [$itens['mao_obra']]])->assertOk();
    expect((float) $this->f->venda($os)->final_total)->toBe(180.0)->and($this->f->saldo())->toBe(10.0)->and($this->f->etapa($os))->toBe('pronto_retirada')
        ->and(DB::table('oficina_servicos_recusados')->where('service_order_id', $os)->pluck('descricao')->all())->toBe(['Pastilha de freio']);
});

it('P05 · orçamento recusado com diagnóstico cobrado', function () {
    $this->f->ligar('controle');
    [$os] = $this->f->osOrcada('aguardando_aprovacao');
    $this->f->fazer('post', $os, 'encerrar', ['motivo' => 'Achou caro'])->assertStatus(422);
    $this->f->fazer('post', $os, 'encerrar', ['motivo' => 'Achou caro', 'diagnostico' => ['descricao' => 'Diagnóstico', 'valor' => 90]])->assertOk();
    expect((float) $this->f->venda($os)->final_total)->toBe(90.0)->and($this->f->saldo())->toBe(10.0)->and($this->f->linha($os)->status)->toBe('concluida');
});

it('P28 e P29 · histórico completo pela placa, e o serviço antigo fica com o dono antigo', function () {
    $v = $this->f->veiculo();
    $antiga = $this->f->os($v, ['notes' => 'Troca de óleo']);
    $novoDono = $this->f->contato('Segundo Dono');
    DB::table('vehicles')->where('id', $v)->update(['contact_id' => $novoDono]);
    $nova = $this->f->os($v, ['contact_id' => $novoDono, 'notes' => 'Freio']);
    expect((int) $this->f->linha($antiga)->contact_id)->toBe($this->f->cliente)->and((int) $this->f->linha($nova)->contact_id)->toBe($novoDono);
    $placa = DB::table('vehicles')->where('id', $v)->value('plate');
    $pagina = $this->get('/oficina-auto/ordens-servico/board?q='.$placa)->assertOk()->viewData('page');
    expect(collect($pagina['props']['columns'])->flatMap(fn ($c) => array_column($c['cards'], 'id'))->sort()->values()->all())->toBe([$antiga, $nova]);
});

it('M34 · duas pessoas na mesma OS: quem salvou por último com a tela velha é avisado', function () {
    $this->f->ligar('controle');
    $v = $this->f->veiculo();
    $os = $this->f->os($v);
    $versao = $this->f->fazer('get', $os, 'recursos')->assertOk()->json('versao');
    $dados = ['vehicle_id' => $v, 'contact_id' => $this->f->cliente, 'status' => 'aberta', 'versao' => $versao];
    $this->put("/oficina-auto/ordens-servico/{$os}", $dados + ['notes' => 'Primeira pessoa'])->assertSessionHasNoErrors();
    $this->put("/oficina-auto/ordens-servico/{$os}", $dados + ['notes' => 'Segunda pessoa'])->assertSessionHasErrors('regra');
    expect($this->f->linha($os)->notes)->toBe('Primeira pessoa');
});

it('M48 · ao abrir a OS, avisa que o cliente deve ou passou do limite', function () {
    $this->f->ligar('controle');
    DB::table('contacts')->where('id', $this->f->cliente)->update(['credit_limit' => 100]);
    [$os] = $this->f->osOrcada('pronto_retirada');
    DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $this->f->venda($os)->id)->update(['vencimento' => now()->subDays(10)->toDateString()]);
    $avisos = $this->getJson('/oficina-auto/avisos-da-abertura?contact_id='.$this->f->cliente)->assertOk()->json('avisos');
    expect(array_column($avisos, 'tipo'))->toBe(['divida', 'limite'])->and($avisos[0]['texto'])->toContain('480,00');
});

it('funções desligadas: nenhuma rota nova responde e a OS cancelada fica como sempre foi', function () {
    [$os, $itens] = $this->f->osOrcada('pronto_retirada');
    foreach (['reabrir', 'encerrar', 'desconto', 'separar', 'qualidade', 'retorno', 'etapa', 'contestacao', 'unidade'] as $rota) {
        $this->f->fazer('post', $os, $rota)->assertNotFound();
    }
    $this->f->fazer('get', $os, 'recursos')->assertNotFound();
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['origem' => 'cliente'])->assertNotFound();
    expect(DB::table('oficina_os_eventos')->where('service_order_id', $os)->count())->toBe(0)
        ->and(DB::table('oficina_os_item_fichas')->where('service_order_id', $os)->count())->toBe(0)
        ->and(DB::table('transaction_sell_lines')->where('transaction_id', $this->f->venda($os)->id)->count())->toBe(0);
});

it('as funções são por empresa e o comando liga, mostra e desliga', function () {
    $this->artisan('oficinaauto:recursos', ['empresa' => $this->f->biz, '--ligar' => ['controle', 'venda']])->assertSuccessful();
    $r = app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class);
    $outra = (int) DB::table('business')->where('id', '!=', $this->f->biz)->value('id');
    expect($r->ligados($this->f->biz))->toBe(['controle', 'venda'])->and($r->ligados($outra))->toBe([]);
    $this->artisan('oficinaauto:recursos', ['empresa' => $this->f->biz, '--desligar' => ['venda']])->assertSuccessful();
    expect($r->ligados($this->f->biz))->toBe(['controle']);
    $this->artisan('oficinaauto:recursos', ['empresa' => $this->f->biz, '--ligar' => ['inventada']])->assertFailed();
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    $this->f->ligar('controle');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $titulo = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $this->f->venda($os)->id);
    (clone $titulo)->update(['vencimento' => now()->subDays(10)->toDateString()]);
    $avisos = fn () => array_column($this->getJson('/oficina-auto/avisos-da-abertura?contact_id='.$this->f->cliente)->assertOk()->json('avisos'), 'tipo');
    expect($avisos())->toBe(['divida']);
    $u = Tests\Support\PessoaLimitada::limitar($this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.valores.view']), $tipo);
    $this->f->como($u);
    expect($avisos())->toBe([]);
    // A OS aberta por outra pessoa é recebida por quem está no balcão, na loja dela.
    $u->givePermissionTo(collect(['sell.payments', 'direct_sell.view'])->map(fn ($p) => Spatie\Permission\Models\Permission::findOrCreate($p, 'web')));
    $venda = (int) $this->f->venda($os)->id;
    $loja = $this->f->venda($os)->location_id;
    $receber = function () use ($u, $venda): float {
        $this->f->como(App\User::findOrFail($u->id));
        $this->post('/payments', ['transaction_id' => $venda, 'amount' => '10,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);

        return (float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount');
    };
    DB::table('transactions')->where('id', $venda)->update(['location_id' => $this->f->loc]);
    expect($receber())->toBe($tipo === 'loja' ? 0.0 : 10.0);
    if ($tipo === 'loja') {
        DB::table('transactions')->where('id', $venda)->update(['location_id' => $u->permitted_locations($this->f->biz)[0]]);
        expect($receber())->toBe(10.0);
    }
    DB::table('transactions')->where('id', $venda)->update(['location_id' => $loja]);
    (clone $titulo)->update(['created_by' => $u->id]);
    // Pela loja, a conta de venda é de quem tem a loja da venda.
    $tipo === 'loja' && DB::table('transactions')->where('id', $this->f->venda($os)->id)->update(['location_id' => $u->permitted_locations($this->f->biz)[0]]);
    expect($avisos())->toBe(['divida']);
})->with(Tests\Support\PessoaLimitada::TIPOS);

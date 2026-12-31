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

/** Casos da oficina média: peças e compras, seguradora, qualidade, pesquisa e histórico. */
function daEmpresa($f): \Modules\OficinaAuto\Services\Recursos\RecursosDaOficina
{
    return app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class);
}

it('M24 · peça aprovada fica reservada: o balcão não a vê, e quantidade menor ou item tirado a devolve', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_aprovacao');
    expect($this->f->saldo())->toBe(10.0);
    $this->f->acao($os, 'aprovar_executar')->assertOk();
    expect($this->f->saldo())->toBe(8.0)->and((float) $this->f->ficha($itens['peca'])->reservado_qtd)->toBe(2.0);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 5])->assertOk();
    expect($this->f->saldo())->toBe(5.0);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['quantidade' => 1])->assertOk();
    expect($this->f->saldo())->toBe(9.0);
    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect($this->f->saldo())->toBe(9.0); // já tinha saído: não baixa de novo

    [$outra, $dela] = $this->f->osOrcada('em_execucao');
    expect($this->f->saldo())->toBe(7.0);
    $this->f->fazer('delete', $outra, "items/{$dela['peca']}")->assertOk();
    expect($this->f->saldo())->toBe(9.0);
});

it('M24 · cancelar a OS solta a peça reservada, e a que veio de outro depósito volta para ele', function () {
    $this->f->ligar('pecas', 'venda', 'controle');
    [$os] = $this->f->osOrcada('em_execucao');
    $this->f->acao($os, 'cancelar_os')->assertOk();
    expect($this->f->saldo())->toBe(10.0);

    $segundo = \Tests\Support\EstoqueFixture::locationId($this->f->biz, '-OFX2');
    \Tests\Support\EstoqueFixture::setStock($this->f->peca, 0, $this->f->loc, 1);
    \Tests\Support\EstoqueFixture::setStock($this->f->peca, 0, $segundo, 1);
    [$os] = $this->f->osOrcada('pronto_retirada');
    $la = fn () => \Tests\Support\EstoqueFixture::currentStock($this->f->peca, 0, $segundo);
    expect($this->f->saldo())->toBe(0.0)->and($la())->toBe(0.0);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'x'])->assertOk();
    expect($this->f->saldo())->toBe(1.0)->and($la())->toBe(1.0);
});

it('M26 · guarda quem retirou a peça no estoque', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $m = $this->f->usuario(['oficinaauto.service_order.view']);
    $this->f->fazer('post', $os, "items/{$itens['peca']}/retirar", ['user_id' => $m->id])->assertOk();
    expect((int) $this->f->ficha($itens['peca'])->retirada_por)->toBe((int) $m->id)->and($this->f->ficha($itens['peca'])->retirada_em)->not->toBeNull();
    $this->f->fazer('post', $os, "items/{$itens['peca']}/retirar", ['user_id' => 99999999])->assertStatus(422);
});

it('M17 · compra ligada à OS traz o custo real para o lucro', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $fornecedor = $this->f->contato('Autopeças Exemplo');
    $variacao = $this->f->peca->variations[0]['variation_id'];
    $compra = (int) DB::table('transactions')->insertGetId(['business_id' => $this->f->biz, 'location_id' => $this->f->loc, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due',
        'contact_id' => $fornecedor, 'transaction_date' => now(), 'final_total' => 174, 'created_by' => $this->f->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $this->f->peca->productId, 'variation_id' => $variacao, 'quantity' => 2,
        'purchase_price' => 87, 'purchase_price_inc_tax' => 87, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->f->fazer('post', $os, "items/{$itens['peca']}/compra", ['compra_id' => $compra])->assertOk();
    expect((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.pecas'))->toBe(174.0)->and((int) $this->f->ficha($itens['peca'])->fornecedor_id)->toBe($fornecedor);
    $this->f->fazer('post', $os, "items/{$itens['mao_obra']}/compra", ['compra_id' => $compra])->assertStatus(422);
});

it('M18 · cotação com vários fornecedores nasce da OS', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $fornecedores = [$this->f->contato('Fornecedor A'), $this->f->contato('Fornecedor B')];
    $this->f->fazer('post', $os, 'cotacao', ['itens' => [$itens['peca']], 'fornecedores' => $fornecedores])->assertStatus(422); // ainda são clientes
    DB::table('contacts')->whereIn('id', $fornecedores)->update(['type' => 'supplier']);
    $id = $this->f->fazer('post', $os, 'cotacao', ['itens' => [$itens['peca']], 'fornecedores' => $fornecedores])->assertOk()->json('cotacao');
    $c = DB::table('compras_cotacoes')->where('id', $id)->sole();
    expect($c->origem)->toBe('oficina_os')->and((int) $c->origem_id)->toBe($os)
        ->and(DB::table('compras_cotacao_fornecedores')->where('cotacao_id', $id)->count())->toBe(2)
        ->and((float) DB::table('compras_cotacao_itens')->where('cotacao_id', $id)->value('quantidade'))->toBe(2.0);
});

it('M22 · preço sugerido pela faixa de custo', function () {
    $this->f->ligar('pecas');
    $this->putJson('/oficina-auto/recursos/ajustes', ['margens' => [['ate' => 50, 'pct' => 100], ['ate' => 300, 'pct' => 60], ['ate' => null, 'pct' => 40]]])->assertOk();
    foreach ([['50', 100.0], ['50.01', 80.02], ['300', 480.0], ['1000', 1400.0]] as [$custo, $preco]) {
        expect((float) $this->getJson("/oficina-auto/preco-sugerido?custo={$custo}")->assertOk()->json('preco'))->toBe($preco);
    }
});

it('M47 · peça com defeito: o que o fornecedor devolve volta para o lucro da OS', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('aguardando_pecas');
    $this->f->fazer('post', $os, "items/{$itens['peca']}/receber", ['custo' => 90])->assertOk();
    $this->f->acao($os, 'pecas_chegaram')->assertOk();
    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.lucro'))->toBe(300.0);
    $this->f->fazer('post', $os, "items/{$itens['peca']}/defeito", ['motivo' => 'Pastilha trincada'])->assertOk();
    $this->f->fazer('post', $os, "items/{$itens['peca']}/defeito", ['motivo' => 'Fornecedor pagou', 'recuperado' => 180])->assertOk();
    expect((float) $this->f->fazer('get', $os, 'recursos')->json('lucro.lucro'))->toBe(480.0);
});

it('M27 · sem conferência de qualidade não entrega', function () {
    $this->f->ligar('entrega');
    $this->f->ajustar(['exige_qualidade' => true, 'exige_pagamento' => false]);
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->f->acao($os, 'entregar')->assertStatus(422);
    $this->f->fazer('post', $os, 'qualidade', ['aprovada' => false, 'obs' => 'Roda frouxa'])->assertOk();
    $this->f->acao($os, 'entregar')->assertStatus(422);
    $this->f->fazer('post', $os, 'qualidade', ['aprovada' => true])->assertOk();
    $this->f->acao($os, 'entregar')->assertOk();
    expect((int) DB::table('oficina_os_fichas')->where('service_order_id', $os)->value('qualidade_por'))->toBe((int) $this->f->gerente->id);
});

it('M33 · pesquisa de satisfação dois dias depois da entrega, uma por OS, só com a empresa ligando', function () {
    $fake = new class implements \App\Contracts\Atendimento\EnviaPesquisaSatisfacao
    {
        public array $vendas = [];

        public function enviar(int $businessId, int $contactId, int $transactionId, int $userId): array
        {
            $this->vendas[] = $transactionId;

            return ['enviado' => true, 'motivo' => null, 'referencia' => 7];
        }

        public function notaRespondida(int $businessId, int $referencia): ?int
        {
            return null;
        }
    };
    app()->instance(\App\Contracts\Atendimento\EnviaPesquisaSatisfacao::class, $fake);
    $this->f->ligar('entrega');
    $this->f->ajustar(['exige_pagamento' => false]);
    [$os] = $this->f->osOrcada('entregue');
    $this->travel(3)->days();
    $rodar = fn () => $this->artisan('oficinaauto:recursos', ['empresa' => $this->f->biz, '--pesquisar' => true])->assertSuccessful();
    $rodar();
    expect($fake->vendas)->toBe([]);
    $this->f->ajustar(['pesquisa' => true]);
    $rodar();
    $rodar();
    expect($fake->vendas)->toBe([(int) $this->f->venda($os)->id])
        ->and(DB::table('transaction_satisfaction_surveys')->where('transaction_id', $this->f->venda($os)->id)->value('status'))->toBe('enviado');
});

it('M37 · dá para saber quem mudou preço, item e situação da OS', function () {
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $outro = $this->f->usuario(['oficinaauto.service_order.view', 'oficinaauto.service_order.update']);
    $this->f->como($outro);
    $this->f->fazer('put', $os, "items/{$itens['peca']}", ['valor_unitario' => 175])->assertOk();
    $this->f->acao($os, 'iniciar_diagnostico')->assertOk();
    $log = DB::table('activity_log')->where('subject_type', \Modules\OficinaAuto\Entities\ServiceOrderItem::class)->where('subject_id', $itens['peca'])->orderByDesc('id')->first();
    expect((int) $log->causer_id)->toBe((int) $outro->id)->and($log->properties)->toContain('175')
        ->and((int) DB::table('sale_stage_history')->where('business_id', $this->f->biz)->where('transaction_id', $os)->orderByDesc('id')->value('user_id'))->toBe((int) $outro->id);
});

it('M49 · frota se acha pelo nome da empresa dona', function () {
    $frota = $this->f->contato('Transportes Zetax Exemplo');
    $carros = [$this->f->veiculo($frota), $this->f->veiculo($frota)];
    $alheio = $this->f->veiculo();
    // A lista chega depois da página (prop adiada): o pedido é o mesmo que o navegador faz.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(\Illuminate\Http\Request::create('/'));
    $achados = fn () => collect($this->get('/oficina-auto/veiculos?q=Zetax', [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Component' => 'OficinaAuto/Vehicles/Index', 'X-Inertia-Partial-Data' => 'veiculos',
    ])->assertOk()->json('props.veiculos.data'))->pluck('id')->sort()->values()->all();
    // Vale em qualquer empresa desde a tela nova de Veículos; antes dependia da função `controle`.
    expect($achados())->toBe($carros)->not->toContain($alheio);
    $this->f->ligar('controle');
    expect($achados())->toBe($carros);
});

it('M40 · seguradora paga a parte dela e o cliente paga a franquia, na soma da OS', function () {
    $this->f->ligar('cobranca');
    $seguradora = $this->f->contato('Seguradora Exemplo');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('patch', $os, 'ficha', ['seguradora_id' => $seguradora, 'franquia' => 130.5])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    $dela = $this->f->venda($os);
    $dele = DB::table('transactions')->where('os_ref', "SO-{$os}-F")->sole();
    expect((int) $dela->contact_id)->toBe($seguradora)->and((float) $dela->final_total)->toBe(349.5)
        ->and((int) $dele->contact_id)->toBe($this->f->cliente)->and((float) $dele->final_total)->toBe(130.5)
        ->and($this->f->saldo())->toBe(8.0)
        ->and(round((float) DB::table('fin_titulos')->where('origem', 'venda')->whereIn('origem_id', [$dela->id, $dele->id])->sum('valor_total'), 2))->toBe(480.0);
});

it('M40 · com seguradora, a entrega espera só a franquia', function () {
    $this->f->ligar('cobranca', 'entrega');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('patch', $os, 'ficha', ['seguradora_id' => $this->f->contato('Seguradora Exemplo'), 'franquia' => 100])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    $this->f->acao($os, 'entregar')->assertStatus(422);
    $this->f->receber((int) DB::table('transactions')->where('os_ref', "SO-{$os}-F")->value('id'));
    $this->f->acao($os, 'entregar')->assertOk();
});

it('M44 · complemento é cobrado da seguradora, e a glosa vai para o cliente ou fica com a oficina', function () {
    $this->f->ligar('cobranca');
    $seguradora = $this->f->contato('Seguradora Exemplo');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('patch', $os, 'ficha', ['seguradora_id' => $seguradora, 'franquia' => 80])->assertOk();
    $this->f->fazer('post', $os, 'complemento', ['descricao' => 'Longarina', 'valor' => 200])->assertStatus(422); // ainda não concluída
    $this->f->ate($os, 'pronto_retirada');
    $this->f->fazer('post', $os, 'complemento', ['descricao' => 'Longarina', 'valor' => 200])->assertOk();
    expect((int) DB::table('transactions')->where('os_ref', "SO-{$os}-C1")->value('contact_id'))->toBe($seguradora);
    $this->f->fazer('post', $os, 'glosa', ['valor' => 500, 'quem_paga' => 'cliente', 'motivo' => 'x'])->assertStatus(422);
    $this->f->fazer('post', $os, 'glosa', ['valor' => 50, 'quem_paga' => 'cliente', 'motivo' => 'Peça não coberta'])->assertOk();
    $this->f->fazer('post', $os, 'glosa', ['valor' => 30, 'quem_paga' => 'oficina', 'motivo' => 'Hora a mais'])->assertOk();
    expect((float) $this->f->venda($os)->final_total)->toBe(320.0)->and((float) DB::table('transactions')->where('os_ref', "SO-{$os}-G1")->value('final_total'))->toBe(50.0)
        ->and((float) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $this->f->venda($os)->id)->value('valor_total'))->toBe(320.0);
});

it('M46 · OS longa cobrada por etapa: nada em dobro e a soma é o total', function () {
    $this->f->ligar('cobranca', 'controle');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('post', $os, 'etapa', ['itens' => [$itens['peca']]])->assertOk()->assertJsonPath('total', 300);
    $this->f->fazer('post', $os, 'etapa', ['itens' => [$itens['peca']]])->assertStatus(422);
    expect($this->f->saldo())->toBe(8.0);
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $soma = fn () => round((float) DB::table('transactions')->where('business_id', $this->f->biz)->where('os_ref', 'like', "SO-{$os}%")->where('status', 'final')->sum('final_total'), 2);
    expect((float) $this->f->venda($os)->final_total)->toBe(180.0)->and($soma())->toBe(480.0)->and($this->f->saldo())->toBe(8.0);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Refazer'])->assertOk();
    expect($soma())->toBe(0.0)->and($this->f->saldo())->toBe(10.0);
});

it('M43 · conversa do WhatsApp fica presa à OS, e só a da própria empresa', function () {
    $this->f->ligar('acompanhamento');
    $colunas = collect(\Illuminate\Support\Facades\Schema::getColumns('whatsapp_conversations'))->filter(fn ($c) => ! $c['nullable'] && $c['default'] === null && ! $c['auto_increment']);
    $nova = function (int $biz) use ($colunas) {
        $linha = $colunas->mapWithKeys(fn ($c) => [$c['name'] => match (true) {
            str_contains($c['type'], 'enum') => trim(explode("'", $c['type'])[1]), str_contains($c['type'], 'int') => 1,
            str_contains($c['type'], 'date') || str_contains($c['type'], 'time') => now(), default => substr(uniqid(), 0, 12)}])->all();
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('whatsapp_conversations')->insertGetId(['business_id' => $biz] + $linha);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        return $id;
    };
    $os = $this->f->os();
    $minha = $nova($this->f->biz);
    $this->f->fazer('post', $os, 'conversa', ['conversa_id' => $minha])->assertOk();
    $this->f->fazer('post', $os, 'conversa', ['conversa_id' => $minha])->assertOk();
    $this->f->fazer('post', $os, 'conversa', ['conversa_id' => $nova((int) DB::table('business')->where('id', '!=', $this->f->biz)->value('id'))])->assertStatus(422);
    expect($this->f->fazer('get', $os, 'link')->json('conversas'))->toBe([$minha]);
});

it('UC-EST-95 · na empresa que esconde o custo, a OS não mostra custo nem lucro da peça, e salvar a ficha não o apaga', function () {
    $this->f->ligar('pecas');
    [$os, $itens] = $this->f->osOrcada('em_diagnostico');
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['custo_previsto' => 87.31])->assertOk();
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->f->biz, 'custo_so_para_quem_ve', true);
    $pode = ['oficinaauto.service_order.view', 'oficinaauto.service_order.update'];
    $this->f->como($this->f->usuario($pode));
    $r = $this->f->fazer('get', $os, 'recursos')->assertOk();
    expect($r->json('lucro'))->toBeNull()->and($r->getContent())->not->toContain('87.31');
    $this->f->fazer('patch', $os, "items/{$itens['peca']}/ficha", ['custo_previsto' => null, 'condicao' => 'original'])->assertOk();
    expect((float) $this->f->ficha($itens['peca'])->custo_previsto)->toBe(87.31);
    $this->f->como($this->f->usuario([...$pode, 'view_purchase_price']));
    expect($this->f->fazer('get', $os, 'recursos')->json('lucro'))->not->toBeNull();
});

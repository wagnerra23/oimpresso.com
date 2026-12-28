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
 * O que a avaliação independente de 24/12/2026 achou: cada defeito repetido e consertado.
 *
 * @covers-us US-OFICINA-050
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    $this->soma = fn (int $os) => round((float) DB::table('transactions')->where('business_id', $this->f->biz)->where('status', 'final')
        ->where(fn ($q) => $q->where('os_ref', "SO-{$os}")->orWhere('os_ref', 'like', "SO-{$os}-%"))->sum('final_total'), 2);
});

it('M46 · item cobrado na etapa não muda nem sai; o que passar disso é outro item, e tudo é cobrado', function () {
    $this->f->ligar('cobranca', 'orcamento');
    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $this->f->fazer('post', $os, 'etapa', ['itens' => [$itens['peca']]])->assertOk();
    $rota = "/oficina-auto/ordens-servico/{$os}/items";
    $igual = ['tipo' => 'peca', 'descricao' => 'Pastilha de freio', 'quantidade' => 2, 'valor_unitario' => 150, 'product_id' => $this->f->peca->productId];
    $this->putJson("{$rota}/{$itens['peca']}", ['descricao' => 'Pastilha dianteira'] + $igual)->assertOk();
    foreach ([['quantidade' => 3], ['valor_unitario' => 90]] as $mudanca) {
        $this->putJson("{$rota}/{$itens['peca']}", $mudanca + $igual)->assertUnprocessable()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'já foi cobrado numa etapa'));
    }
    $this->deleteJson("{$rota}/{$itens['peca']}")->assertUnprocessable();
    $this->postJson($rota, ['descricao' => 'Pastilha a mais', 'quantidade' => 1] + $igual)->assertCreated();
    // O desconto cai só no que falta cobrar: 180 + 150.
    $this->f->fazer('post', $os, 'desconto', ['valor' => 30, 'motivo' => 'Fidelidade'])->assertOk();
    expect((float) DB::table('oficina_service_order_items')->where('id', $itens['peca'])->value('valor_total'))->toBe(300.0);
    $this->f->acao($os, 'concluir_servico')->assertOk();
    expect(($this->soma)($os))->toBe(600.0)->and($this->f->saldo())->toBe(7.0);
});

it('M44 · reabrir e concluir de novo mantém o complemento e o que a seguradora pagou a menos', function () {
    $this->f->ligar('cobranca', 'controle');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('patch', $os, 'ficha', ['seguradora_id' => $this->f->contato('Seguradora Exemplo'), 'franquia' => 80])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    $this->f->fazer('post', $os, 'complemento', ['descricao' => 'Longarina', 'valor' => 200])->assertOk();
    $this->f->fazer('post', $os, 'glosa', ['valor' => 50, 'quem_paga' => 'cliente', 'motivo' => 'Não coberta'])->assertOk();
    $this->f->fazer('post', $os, 'glosa', ['valor' => 30, 'quem_paga' => 'oficina', 'motivo' => 'Hora a mais'])->assertOk();
    $antes = ($this->soma)($os);
    foreach ([1, 2] as $vez) {
        $this->f->fazer('post', $os, 'reabrir', ['motivo' => "Ajuste {$vez}"])->assertOk();
        expect(($this->soma)($os))->toBe(200.0);
        $this->f->acao($os, 'concluir_servico')->assertOk();
        expect(($this->soma)($os))->toBe($antes)->and($antes)->toBe(650.0)
            ->and((float) DB::table('service_orders as o')->join('transactions as t', 't.id', '=', 'o.transaction_id')->where('o.id', $os)->value('t.final_total'))->toBe(320.0);
    }
});

it('M44 · OS que a seguradora já pagou não reabre, e a mensagem diz por quê', function () {
    $this->f->ligar('cobranca', 'controle');
    $os = $this->f->os();
    $this->f->orcar($os);
    $this->f->fazer('patch', $os, 'ficha', ['seguradora_id' => $this->f->contato('Seguradora Exemplo'), 'franquia' => 0])->assertOk();
    $this->f->ate($os, 'pronto_retirada');
    $this->f->receber((int) $this->f->venda($os)->id);
    $this->f->fazer('post', $os, 'reabrir', ['motivo' => 'Ajuste'])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'não pode ser desfeita'));
    expect($this->f->linha($os)->status)->toBe('concluida')->and(($this->soma)($os))->toBe(480.0);
});

it('M09 · concluir a OS ou tirar o item para o relógio esquecido e libera o mecânico', function () {
    $this->f->ligar('equipe', 'controle');
    $abertos = fn () => DB::table('oficina_os_tempos')->where('business_id', $this->f->biz)->whereNull('fim')->count();
    $tempos = app(\Modules\OficinaAuto\Services\Recursos\TemposDaOs::class);
    $iniciar = fn (int $item) => $tempos->iniciar(\Modules\OficinaAuto\Entities\ServiceOrderItem::findOrFail($item), (int) $this->f->gerente->id);

    [$os, $itens] = $this->f->osOrcada('em_execucao');
    $iniciar($itens['mao_obra']);
    $this->travel(2)->hours();
    $this->f->acao($os, 'concluir_servico')->assertOk();
    $this->travel(5)->days();
    expect($abertos())->toBe(0)->and($tempos->minutos($this->f->biz, $os))->toBe(120);

    [$outra, $i2] = $this->f->osOrcada('em_execucao');
    $iniciar($i2['mao_obra']);
    $this->deleteJson("/oficina-auto/ordens-servico/{$outra}/items/{$i2['mao_obra']}")->assertOk();
    expect($abertos())->toBe(0);
});

it('P43 · o mesmo item não abre dois retornos ao mesmo tempo; terminado o primeiro, pode abrir outro', function () {
    $this->f->ligar('garantia');
    [$os, $itens] = $this->f->osOrcada('pronto_retirada');
    $pedir = fn (string $item) => $this->f->fazer('post', $os, 'retorno', ['itens' => [$itens[$item]], 'tipo' => 'garantia', 'motivo' => 'Barulho voltou']);
    $primeiro = (int) $pedir('peca')->assertOk()->json('os');
    $pedir('peca')->assertUnprocessable()->assertJsonPath('message', "O retorno deste item já está aberto na OS {$primeiro}.");
    $pedir('mao_obra')->assertOk();
    DB::table('service_orders')->where('id', $primeiro)->update(['status' => 'entregue']);
    $pedir('peca')->assertOk();
});

it('P23 · cliente com prazo no cadastro leva o carro sem pedir liberação', function () {
    $this->f->ligar('entrega');
    [$os] = $this->f->osOrcada('pronto_retirada');
    $this->f->acao($os, 'entregar')->assertUnprocessable();
    DB::table('contacts')->where('id', $this->f->cliente)->update(['pay_term_number' => 30, 'pay_term_type' => 'days']);
    $this->f->acao($os, 'entregar')->assertOk();
});

it('P21 · OS sem nada lançado conclui sem criar venda de 0,00', function () {
    $this->f->ligar('venda');
    $os = $this->f->os();
    $this->f->ate($os, 'pronto_retirada');
    expect($this->f->linha($os)->status)->toBe('concluida')->and($this->f->venda($os))->toBeNull();
});

it('M40 · franquia maior que o total avisa na hora de anotar', function () {
    $this->f->ligar('cobranca');
    $os = $this->f->os();
    $this->f->orcar($os);
    expect($this->f->fazer('patch', $os, 'ficha', ['franquia' => 500])->assertOk()->json('msg'))->toContain('maior que o total')
        ->and($this->f->fazer('patch', $os, 'ficha', ['franquia' => 80])->assertOk()->json('msg'))->toBe('Dados salvos.');
});

it('G27 · filtro torto no endereço não derruba as listas', function (string $rota) {
    $this->withoutVite();
    $this->get($rota)->assertOk();
})->with(['/oficina-auto/ordens-servico?q[]=x&situacao[]=y', '/oficina-auto/veiculos?q[]=x&status[]=y', '/oficina-auto/ordens-servico/board?q[]=x&box[]=1', '/oficina-auto/aprovacoes?q[]=x', '/oficina-auto/agenda?data[]=x&q[]=y']);

it('número fora do tamanho e placa mandada como número são recusados com aviso, sem derrubar a tela', function () {
    $this->f->ligar('pecas');
    $this->getJson('/oficina-auto/preco-sugerido?custo=1e500')->assertJsonValidationErrors('custo');
    $this->getJson('/oficina-auto/preco-sugerido?custo=100')->assertOk()->assertJsonStructure(['preco']);
    $carro = $this->f->veiculo();
    foreach ([12345678, ['ABC1D23']] as $torta) {
        $this->putJson("/oficina-auto/veiculos/{$carro}", ['plate' => $torta, 'secondary_plate' => $torta])->assertJsonValidationErrors(['plate', 'secondary_plate']);
        $this->postJson('/oficina-auto/veiculos', ['plate' => $torta, 'secondary_plate' => $torta])->assertJsonValidationErrors(['plate', 'secondary_plate']);
    }
});

it('M45 · planilha de qualquer sistema traz cliente, carro e histórico, uma vez só', function () {
    $csv = tempnam(sys_get_temp_dir(), 'of').'.csv';
    [$cpf, $soNumeros] = [$c = fake('pt_BR')->cpf(), preg_replace('/\D/', '', $c)];
    file_put_contents($csv, mb_convert_encoding("Ordem;Data;Placa;Km;Cliente;Documento;Telefone;Tipo;Descrição;Quantidade;Valor;Situação\n"
        ."501;10/03/2025;tst-1a23;84.200;João Exemplo;{$cpf};48900000001;Peça;Pastilha de freio;2;1.150,50;Entregue\n"
        ."501;10/03/2025;tst-1a23;84.200;João Exemplo;{$cpf};48900000001;Serviço;Troca das pastilhas;1;180,00;Entregue\n"
        ."502;2025-04-02;TST4B56;;Maria Exemplo;;48900000002;;Óleo;4;45;Em execução\n"
        ."503;05/05/2025;TST1A23;90.100;João Exemplo;{$soNumeros};;Peça;Filtro;1;60;Entregue\n", 'Windows-1252', 'UTF-8'));
    $contar = fn () => [DB::table('contacts')->where('business_id', $this->f->biz)->whereIn('name', ['João Exemplo', 'Maria Exemplo'])->count(),
        DB::table('vehicles')->where('business_id', $this->f->biz)->whereIn('plate', ['TST1A23', 'TST4B56'])->count(),
        DB::table('service_orders')->where('business_id', $this->f->biz)->where('notes', 'like', 'FB_LEGACY_ID:50%')->count()];
    $this->artisan('oficina:trazer-historico', ['--business' => $this->f->biz, '--planilha' => $csv])->assertSuccessful();
    expect($contar())->toBe([0, 0, 0]); // sem --commit só confere
    foreach ([1, 2] as $vez) {
        $this->artisan('oficina:trazer-historico', ['--business' => $this->f->biz, '--planilha' => $csv, '--commit' => true])->assertSuccessful();
        expect($contar())->toBe([2, 2, 3]);
    }
    $os = DB::table('service_orders')->where('business_id', $this->f->biz)->where('notes', 'like', 'FB_LEGACY_ID:501%')->sole();
    $joao = DB::table('contacts')->where('business_id', $this->f->biz)->where('name', 'João Exemplo')->sole();
    expect((int) $os->contact_id)->toBe((int) $joao->id)->and($os->status)->toBe('entregue')->and((int) $os->mileage_at_service)->toBe(84200)
        ->and(substr((string) $os->completed_at, 0, 10))->toBe('2025-03-10')
        ->and((int) DB::table('vehicles')->where('id', $os->vehicle_id)->value('contact_id'))->toBe((int) $joao->id)
        ->and((float) DB::table('oficina_service_order_items')->where('service_order_id', $os->id)->sum('valor_total'))->toBe(2481.0)
        ->and(DB::table('transactions')->where('business_id', $this->f->biz)->where('os_ref', "SO-{$os->id}")->count())->toBe(0);
    file_put_contents($csv, "numero;carro\n1;x\n");
    $this->artisan('oficina:trazer-historico', ['--business' => $this->f->biz, '--planilha' => $csv, '--commit' => true])->assertFailed();
    unlink($csv);
});

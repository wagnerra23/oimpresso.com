<?php

declare(strict_types=1);
// Cobre UC-VLOJ-350 a UC-VLOJ-357 (reserva com sinal; pedido de WhatsApp, Instagram e catálogo).

use App\CashRegister;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Services\TituloAutoService;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: loja com 5 P e 5 M a 80,00. Reserva 2 P + 1 M = 240,00 com sinal de 50,00 no Pix.
 *   reservou: P 3, M 4, saldo do cliente 50,00, nenhuma venda;
 *   retirou:  venda de 240,00 = 50,00 do sinal + 190,00 em dinheiro; estoque igual; saldo 0,00;
 *   cancelou: P 5, M 5; sinal fica de crédito (50,00), devolvido (0,00) ou retido (0,00).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    config(['sells.consignacao.ligada' => false]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'reserva_com_sinal', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'customer.create'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->saldos = fn () => [EstoqueFixture::currentStock($this->peca, 0, $this->loja), EstoqueFixture::currentStock($this->peca, 1, $this->loja)];
    $this->credito = fn (?int $c = null) => round((float) DB::table('contacts')->where('id', $c ?? $this->cliente)->value('balance'), 2);
    $this->vendas = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $this->loja)->count();
    $this->v = fn (int $i) => (int) $this->peca->variations[$i]['variation_id'];
    $this->reservar = fn (array $mais = []) => $this->postJson('/loja/pedidos', $mais + ['chave' => uniqid('res-'),
        'contact_id' => $this->cliente, 'location_id' => $this->loja, 'origem' => 'balcao', 'devolver_ate' => now()->addDays(7)->toDateString(), 'entrega' => 'retirada',
        'sinal' => 50, 'sinal_forma' => 'pix', 'itens' => [['variation_id' => ($this->v)(0), 'quantidade' => 2, 'preco_unitario' => 80], ['variation_id' => ($this->v)(1), 'quantidade' => 1, 'preco_unitario' => 80]]]);
    $this->tela = fn (string $q = '') => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get('/loja/pedidos'.$q);
});

it('UC-VLOJ-350 · recebe o sinal, tira a peça do saldo de venda e guarda o prazo; desligada a rota não existe', function () {
    $r = ($this->reservar)()->assertOk();
    $id = (int) $r->json('id');
    expect($r->json('numero'))->toStartWith('RS-')->and(($this->saldos)())->toBe([3.0, 4.0])->and(($this->credito)())->toBe(50.0)->and(($this->vendas)())->toBe(0);
    $sinal = DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('transaction_id')->get();
    expect($sinal)->toHaveCount(1)->and([(float) $sinal[0]->amount, $sinal[0]->method, (int) $sinal[0]->is_advance])->toBe([50.0, 'custom_pay_1', 1]);

    $props = ($this->tela)("?ver={$id}")->assertOk()->assertJsonPath('component', 'Loja/Pedidos/Index')->json('props');
    // 2 × 80 + 1 × 80 = 240,00; segundo caminho: a soma dos itens gravados.
    expect([(float) $props['detalhe']['total'], (float) $props['detalhe']['falta']])->toBe([240.0, 190.0])
        ->and((float) DB::table('consignacao_remessa_itens')->where('remessa_id', $id)->sum(DB::raw('quantidade * preco_unitario')))->toBe(240.0)
        ->and($props['detalhe']['mensagem'])->toContain('sinal pago R$ 50,00, falta R$ 190,00')->toContain('até '.now()->addDays(7)->format('d/m/Y'))
        ->and((float) $props['sinaisDeHoje'][0]['valor'])->toBe(50.0)->and((string) json_encode($props['shell']['menu'] ?? []))->toContain('Reservas e pedidos');
    foreach (['a4', '80'] as $papel) {
        $this->flushHeaders()->get("/loja/pedidos/{$id}/comprovante?papel={$papel}")->assertOk()->assertSee('Falta R$ 190,00')->assertSee('Guardado até');
    }

    // As 3 P que sobraram vendem; a quarta é da reserva.
    CaixaDaLoja::entrar($this, $this->gerente);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 4, 80)], 320, ['cash' => 320]))->toBe(0);
    expect((string) ($this->reservar)(['itens' => [['variation_id' => ($this->v)(0), 'quantidade' => 4, 'preco_unitario' => 80]]])->assertStatus(422)->json('message'))->toContain('a reserva pede 4');

    CaixaDaLoja::desligar($this->biz, 'reserva_com_sinal');
    ($this->reservar)()->assertNotFound();
    $this->postJson("/loja/pedidos/{$id}/cancelar", ['destino' => 'credito'])->assertNotFound();
    expect(($this->saldos)())->toBe([3.0, 4.0]);
});

it('UC-VLOJ-351 · na retirada vira uma venda só, abatendo o sinal; desfazer devolve tudo ao lugar', function () {
    $id = (int) ($this->reservar)()->json('id');
    $this->postJson("/loja/pedidos/{$id}/separar")->assertOk();
    $venda = (int) $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'dinheiro'])->assertOk()->json('venda_id');
    $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'dinheiro'])->assertOk()->assertJsonPath('venda_id', $venda); // clique duplo

    $t = DB::table('transactions')->where('id', $venda)->first();
    $pagos = DB::table('transaction_payments')->where('transaction_id', $venda)->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all();
    expect([(float) $t->final_total, $t->payment_status])->toBe([240.0, 'paid'])->and($pagos)->toBe(['advance' => 50.0, 'cash' => 190.0])
        ->and(($this->saldos)())->toBe([3.0, 4.0])->and(($this->credito)())->toBe(0.0)->and(($this->vendas)())->toBe(1);

    $this->postJson("/loja/pedidos/{$id}/desfazer", ['motivo' => 'levou errado'])->assertOk();
    expect(($this->vendas)())->toBe(0)->and(($this->credito)())->toBe(50.0)->and(($this->saldos)())->toBe([3.0, 4.0]);
    $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'cartao'])->assertOk();
    expect(($this->vendas)())->toBe(1)->and(($this->credito)())->toBe(0.0);
});

it('UC-VLOJ-352 · ao cancelar, a loja escolhe: crédito, devolver ou reter; a peça volta sempre', function () {
    foreach (['credito' => 50.0, 'devolvido' => 0.0, 'retido' => 0.0] as $destino => $sobra) {
        $cliente = CaixaDaLoja::cliente($this->biz);
        $id = (int) ($this->reservar)(['contact_id' => $cliente])->json('id');
        $this->postJson("/loja/pedidos/{$id}/cancelar", ['destino' => $destino, 'forma' => 'pix'])->assertOk();
        expect(($this->credito)($cliente))->toBe($sobra)->and(($this->saldos)())->toBe([5.0, 5.0])
            ->and(DB::table('loja_pedidos')->where('remessa_id', $id)->value('sinal_destino'))->toBe($destino)
            ->and(DB::table('transaction_payments')->where('payment_for', $cliente)->where('is_return', 1)->count())->toBe($destino === 'devolvido' ? 1 : 0);
        $this->postJson("/loja/pedidos/{$id}/cancelar", ['destino' => $destino, 'forma' => 'pix'])->assertStatus(422);
    }
    // Vendedora sem permissão de excluir só deixa de crédito.
    $id = (int) ($this->reservar)()->json('id');
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededTenant()));
    $this->postJson("/loja/pedidos/{$id}/cancelar", ['destino' => 'devolvido', 'forma' => 'pix'])->assertForbidden();
    $this->postJson("/loja/pedidos/{$id}/cancelar", ['destino' => 'credito'])->assertOk();
});

it('UC-VLOJ-353 · venceu o prazo: a peça volta a vender e o sinal espera a decisão da loja', function () {
    $id = (int) ($this->reservar)()->json('id');
    $emDia = (int) ($this->reservar)(['sinal' => 0])->json('id');
    DB::table('consignacao_remessas')->where('id', $id)->update(['devolver_ate' => now()->subDay()->toDateString()]);
    expect(array_column(($this->tela)('?estado=vencidos')->json('props.pedidos'), 'id'))->toBe([$id]);
    $this->flushHeaders();
    $this->artisan('loja:vencer-reservas', ['--business' => $this->biz])->assertSuccessful();
    // 5 − 2 da reserva em dia = 3 P; 5 − 1 = 4 M.
    expect(DB::table('loja_pedidos')->whereIn('remessa_id', [$id, $emDia])->orderBy('id')->pluck('etapa')->all())->toBe(['vencido', 'reservado'])
        ->and(($this->saldos)())->toBe([3.0, 4.0])->and(($this->credito)())->toBe(50.0);
    $this->postJson("/loja/pedidos/{$id}/sinal", ['destino' => 'retido'])->assertOk();
    $this->postJson("/loja/pedidos/{$id}/sinal", ['destino' => 'devolvido', 'forma' => 'pix'])->assertStatus(422);
    expect(($this->credito)())->toBe(0.0);
});

it('UC-VLOJ-354 · o mesmo envio repetido não reserva nem cobra o sinal duas vezes; sinal já gasto não abate de novo', function () {
    $chave = ['chave' => 'reserva-'.uniqid()];
    $id = ($this->reservar)($chave)->assertOk()->json('id');
    expect(($this->reservar)($chave)->assertOk()->json('id'))->toBe($id)->and(($this->saldos)())->toBe([3.0, 4.0])->and(($this->credito)())->toBe(50.0);
    ($this->reservar)(['sinal' => 241])->assertStatus(422)->assertJsonPath('message', 'O sinal passa do total da reserva.');
    ($this->reservar)(['sinal_forma' => null])->assertStatus(422)->assertJsonPath('message', 'Escolha como o sinal foi pago.');

    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 20]);
    expect((string) $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'dinheiro'])->assertStatus(422)->json('message'))->toContain('já foi usada em outra compra');
    expect(($this->vendas)())->toBe(0);
});

it('UC-VLOJ-355 · a mensagem do catálogo vira pedido: acha as peças pelo código e cadastra quem só existe na conversa', function () {
    DB::table('business_locations')->where('id', $this->loja)->update(['mobile' => '(48) 98888-0000']);
    $sku = fn (int $i) => (string) DB::table('variations')->where('id', ($this->v)($i))->value('sub_sku');
    $this->get("/catalogue/{$this->biz}/{$this->loja}")->assertOk()->assertDontSee('Quero esta peça');
    ($this->reservar)(['origem' => 'whatsapp'])->assertStatus(422); // só a reserva está ligada

    $this->regras->definir($this->biz, 'pedido_online', true);
    $this->get("/catalogue/{$this->biz}/{$this->loja}")->assertOk()->assertSee('Quero esta peça')->assertSee('data-numero="5548988880000"', false);
    $texto = "Oi! Quero fazer este pedido do catálogo:\n- 2 x Camisa P (cód. {$sku(0)})\n- 1 x Camisa M (cód. {$sku(1)})";
    $pecas = $this->postJson('/loja/pedidos/ler-mensagem', ['texto' => $texto, 'location_id' => $this->loja])->assertOk()->json('pecas');
    expect(array_column($pecas, 'quantidade', 'variation_id'))->toBe([($this->v)(0) => 2.0, ($this->v)(1) => 1.0])
        ->and((float) $pecas[0]['preco'])->toBe(80.0)->and((float) $pecas[0]['estoque'])->toBe(5.0);

    $novo = ['contact_id' => null, 'origem' => 'whatsapp', 'cliente' => ['nome' => 'Bia da Conversa', 'celular' => '+55 (48) 97777-1234'], 'sinal' => 0];
    ($this->reservar)($novo)->assertOk();
    ($this->reservar)(['cliente' => ['nome' => 'Bia', 'celular' => '48977771234'], 'itens' => [['variation_id' => ($this->v)(0), 'quantidade' => 1, 'preco_unitario' => 80]]] + $novo)->assertOk();
    // O mesmo celular é a mesma cliente.
    expect(DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', 'Bia%')->count())->toBe(1);
    ($this->reservar)(['cliente' => ['nome' => 'Sem número', 'celular' => '12']] + $novo)->assertStatus(422);
    Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('UC-VLOJ-356 · pedido com entrega anda até entregue, com frete na venda e a mensagem de cada etapa pronta', function () {
    $this->regras->definir($this->biz, 'pedido_online', true);
    ($this->reservar)(['origem' => 'instagram', 'entrega' => 'entrega'])->assertStatus(422)->assertJsonPath('message', 'Informe o endereço da entrega.');
    $id = (int) ($this->reservar)(['origem' => 'instagram', 'entrega' => 'entrega', 'endereco' => 'Rua Fictícia, 10', 'frete' => 15, 'forma_combinada' => 'pix'])->assertOk()->json('id');
    $msg = fn () => (string) ($this->tela)("?ver={$id}")->json('props.detalhe.mensagem');
    expect($msg())->toContain('Total R$ 255,00, sinal pago R$ 50,00, falta R$ 205,00');
    $this->postJson("/loja/pedidos/{$id}/entregue")->assertStatus(422);
    $this->postJson("/loja/pedidos/{$id}/separar")->assertOk();
    expect($msg())->toContain('vai sair para entrega');
    $venda = (int) $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'pix'])->assertOk()->json('venda_id');
    // 240,00 de peças + 15,00 de frete = 255,00 = 50,00 do sinal + 205,00 no Pix.
    $t = DB::table('transactions')->where('id', $venda)->first();
    expect([(float) $t->final_total, (float) $t->shipping_charges, $t->shipping_status, $t->shipping_address, $t->payment_status])->toBe([255.0, 15.0, 'shipped', 'Rua Fictícia, 10', 'paid'])
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(255.0)->and($msg())->toContain('saiu para entrega');
    $this->postJson("/loja/pedidos/{$id}/entregue")->assertOk();
    expect(DB::table('transactions')->where('id', $venda)->value('shipping_status'))->toBe('delivered')
        ->and(array_column(($this->tela)('?estado=concluidos')->json('props.pedidos'), 'id'))->toBe([$id]);
});

it('UC-VLOJ-357 · [T0] a empresa vizinha não vê, não conclui e não cancela a reserva', function () {
    $id = (int) ($this->reservar)()->json('id');
    $this->regras->definir($this->vizinha, 'reserva_com_sinal', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $this->seededSupportClientTenant()));
    foreach (['separar' => [], 'concluir' => ['forma' => 'pix'], 'cancelar' => ['destino' => 'credito'], 'sinal' => ['destino' => 'retido'], 'desfazer' => ['motivo' => 'xxx']] as $acao => $corpo) {
        $this->postJson("/loja/pedidos/{$id}/{$acao}", $corpo)->assertNotFound();
    }
    $this->get("/loja/pedidos/{$id}/comprovante")->assertNotFound();
    $props = ($this->tela)("?ver={$id}")->json('props');
    expect($props['pedidos'])->toBe([])->and($props['detalhe'])->toBeNull()->and($props['sinaisDeHoje'])->toBe([])->and(($this->saldos)())->toBe([3.0, 4.0])->and(($this->credito)())->toBe(50.0);
});

it('UC-VLOJ-550 · uma empresa com problema não deixa as outras sem soltar as reservas vencidas', function () {
    $minha = (int) ($this->reservar)()->json('id');
    $this->regras->definir($this->vizinha, 'reserva_com_sinal', true);
    $lojaDela = EstoqueFixture::locationId($this->vizinha, '-VLOJ-V');
    $dela = CaixaDaLoja::peca($this->vizinha, ['P'], 80.0, [$lojaDela => 5.0]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.create'], $this->seededSupportClientTenant()));
    $outra = (int) $this->postJson('/loja/pedidos', ['chave' => uniqid('res-'), 'contact_id' => CaixaDaLoja::cliente($this->vizinha), 'location_id' => $lojaDela, 'origem' => 'balcao', 'devolver_ate' => now()->addDay()->toDateString(),
        'entrega' => 'retirada', 'itens' => [['variation_id' => $dela->variations[0]['variation_id'], 'quantidade' => 2, 'preco_unitario' => 80]]])->assertOk()->json('id');
    DB::table('consignacao_remessas')->whereIn('id', [$minha, $outra])->update(['devolver_ate' => now()->subDay()->toDateString()]);
    $quebra = $this->biz;
    ConsignacaoRemessa::saving(function ($r) use ($quebra) {
        if ((int) $r->business_id === $quebra) {
            throw new RuntimeException('defeito simulado');
        }
    });
    Exceptions::fake();
    $this->artisan('loja:vencer-reservas')->expectsOutputToContain("Empresa {$this->vizinha}: 1 reserva(s) vencida(s).")->assertFailed();
    Exceptions::assertReported(RuntimeException::class);
    expect(DB::table('loja_pedidos')->whereIn('remessa_id', [$minha, $outra])->pluck('etapa', 'remessa_id')->all())->toBe([$minha => 'reservado', $outra => 'vencido'])
        ->and(EstoqueFixture::currentStock($dela, 0, $lojaDela))->toBe(5.0)->and(($this->saldos)())->toBe([3.0, 4.0]);
});

it('UC-VLOJ-542 · o sinal passa pelo turno de quem recebeu, na entrada e na devolução, e o fechamento o conta uma vez, na venda', function () {
    // CONTA À MÃO: abriu com 100,00. Sinal de 50,00 em dinheiro: gaveta 150,00. Venda de 240,00 = 50,00 de sinal + 190,00 agora: gaveta 340,00.
    //              Outra reserva, sinal de 50,00 em dinheiro e devolvido em dinheiro: 340,00 + 50,00 − 50,00 = 340,00.
    $turno = CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $this->gerente->id, 'status' => 'open']);
    $turno->cash_register_transactions()->create(['amount' => 100, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial']);
    $gaveta = function () use ($turno): array {
        $r = app(CashRegisterUtil::class)->getRegisterDetails($turno->id);

        return [(float) $r->cash_in_hand + (float) $r->total_cash - (float) $r->total_cash_refund, (float) $r->total_custom_pay_1];
    };
    $id = (int) ($this->reservar)(['sinal_forma' => 'dinheiro'])->assertOk()->json('id');
    expect($gaveta())->toBe([150.0, 0.0]);
    expect(($this->tela)()->json('props.sinaisDeHoje'))->toBe([]); // já está no fechamento: não é para somar à parte
    $this->flushHeaders();
    $venda = (int) $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'dinheiro'])->assertOk()->json('venda_id');
    expect($gaveta())->toBe([340.0, 0.0]);

    $outra = (int) ($this->reservar)(['sinal_forma' => 'dinheiro'])->json('id');
    expect($gaveta())->toBe([390.0, 0.0]);
    $this->postJson("/loja/pedidos/{$outra}/cancelar", ['destino' => 'devolvido', 'forma' => 'dinheiro'])->assertOk();
    expect($gaveta())->toBe([340.0, 0.0]);
    ($this->reservar)(['sinal_forma' => 'pix'])->assertOk();
    expect($gaveta())->toBe([340.0, 50.0]);

    // Fechou. Receita do turno = só a venda: 190,00 da gaveta + 50,00 do sinal dela = 240,00. O sinal devolvido e o Pix da reserva aberta não são receita.
    ContaBancaria::withoutGlobalScopes()->where('business_id', $this->biz)->where('tipo_conta', 'caixa')->exists() || DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'tipo_conta' => 'caixa',
        'account_id' => DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Caixa VLOJ', 'account_number' => 'CX-'.uniqid(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]),
        'banco_codigo' => '000', 'agencia' => '0', 'carteira' => '0', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'Teste', 'created_at' => now(), 'updated_at' => now()]);
    $turno->update(['status' => 'close', 'closed_at' => now(), 'closing_amount' => 340]);
    app(TituloAutoService::class)->sincronizarDeCashRegister($turno->fresh());
    expect((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'caixa')->where('origem_id', $turno->id)->value('valor_total'))->toBe(240.0)
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(240.0)
        ->and(DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $venda)->where('status', '<>', 'cancelado')->exists())->toBeFalse();

    // Sem turno aberto, a reserva segue como antes, e a tela lembra de somar à parte.
    $this->travel(1)->minutes();
    ($this->reservar)(['sinal' => 30, 'sinal_forma' => 'dinheiro', 'itens' => [['variation_id' => ($this->v)(1), 'quantidade' => 1, 'preco_unitario' => 80]]])->assertOk();
    expect($gaveta())->toBe([340.0, 50.0])->and(array_column(($this->tela)()->json('props.sinaisDeHoje'), 'valor', 'forma'))->toEqual(['Dinheiro' => 30]);
});

it('UC-VLOJ-543 · sinal retido vira receita no Financeiro, uma vez; o que virou venda, crédito ou voltou não vira', function () {
    $receitas = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'like', 'sinal_retido:%');
    $vendida = (int) ($this->reservar)()->json('id');
    $this->postJson("/loja/pedidos/{$vendida}/concluir", ['forma' => 'dinheiro'])->assertOk();
    foreach (['credito', 'devolvido'] as $destino) {
        $this->postJson('/loja/pedidos/'.($this->reservar)()->json('id').'/cancelar', ['destino' => $destino, 'forma' => 'pix'])->assertOk();
    }
    expect($receitas()->count())->toBe(0);

    $retida = (int) ($this->reservar)()->json('id');
    $this->postJson("/loja/pedidos/{$retida}/cancelar", ['destino' => 'retido'])->assertOk();
    $this->postJson("/loja/pedidos/{$retida}/sinal", ['destino' => 'retido'])->assertStatus(422);
    $t = $receitas()->get();
    expect($t)->toHaveCount(1)->and([$t[0]->tipo, $t[0]->status, (float) $t[0]->valor_total, (float) $t[0]->valor_aberto, (int) $t[0]->cliente_id])->toBe(['receber', 'quitado', 50.0, 0.0, $this->cliente]);
    // Segundo caminho: a baixa e a entrada no caixa somam os mesmos 50,00.
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $t[0]->id)->get();
    expect([(float) $baixas->sum('valor_baixa'), $baixas[0]->meio_pagamento])->toBe([50.0, 'pix'])
        ->and((float) DB::table('fin_caixa_movimentos')->where('origem_tipo', 'titulo_baixa')->whereIn('origem_id', $baixas->pluck('id'))->sum('valor'))->toBe(50.0)
        ->and(DB::table('fin_titulos')->where('business_id', $this->vizinha)->where('origem_chave', 'like', 'sinal_retido:%')->count())->toBe(0);
});

it('UC-VLOJ-605 · seis cliques na reserva com sinal guardam a peça e recebem os 50,00 uma vez; sem chave é recusado', function () {
    $r = array_map(fn () => ($this->reservar)(['chave' => 'clique-sinal'])->assertOk()->json('id'), range(1, 6));
    expect(array_unique($r))->toHaveCount(1)->and(DB::table('loja_pedidos')->where('remessa_id', $r[0])->count())->toBe(1)
        ->and((float) DB::table('contacts')->where('id', DB::table('consignacao_remessas')->where('id', $r[0])->value('contact_id'))->value('balance'))->toBe(50.0);
    ($this->reservar)(['chave' => null])->assertJsonValidationErrors('chave');
});

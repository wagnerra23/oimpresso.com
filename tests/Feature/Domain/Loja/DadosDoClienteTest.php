<?php

declare(strict_types=1);
// Cobre UC-VLOJ-379 a UC-VLOJ-382 (consentimento do cliente e pedido de apagar os dados, guardando a venda).

use App\Contact;
use App\Services\Loja\CopiaDosModulos;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Services\Contacts\ApagaConversasDaPessoa;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** A pessoa é inventada. A venda: 2 blusas de 50,00 = 100,00 em dinheiro; tem de continuar igual depois de apagar os dados. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'dados_do_cliente', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view', 'customer.update', 'customer.delete'], $empresa);
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'customer.view'], $empresa);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->nome = 'Beltrana Inventada de Teste';
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => $this->nome, 'mobile' => '(48) 98888-7777', 'email' => 'beltrana@exemplo.test', 'cpf_cnpj' => '111.444.777-35', // pii-allowlist (documento fictício)
        'dob' => '1990-05-10', 'rua' => 'Rua Inventada', 'tamanho_blusa' => 'M', 'tamanho_calca' => '40', 'obs_comercial' => 'Gosta de azul', 'custom_field1' => 'Busto 92']);
    $this->ler = fn () => DB::table('contacts')->where('id', $this->cliente)->first();
    $this->apagar = fn (array $m = []) => $this->postJson("/cliente/{$this->cliente}/dados-pessoais/apagar", $m + ['pedido_por' => 'loja', 'confirmar' => 'APAGAR']);
    $this->comprar = function (float $pago) {
        $p = CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]);

        return CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($p, 0, 2, 50.0)], 100.0, ['cash' => $pago]);
    };
    /** Todo texto da empresa que ainda fala dela, nas tabelas que a ficha alcança. */
    $this->sobras = function () {
        $achou = [];
        foreach (['contacts', 'contact_autorizados', 'contact_addresses', 'venda_retiradas', 'document_and_notes', 'transactions', 'fin_titulos', 'activity_log', 'conversations', 'messages', 'customer_memory', 'users'] as $t) {
            $texto = DB::table($t)->where('business_id', $this->biz)->get()->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ([$this->nome, '98888-7777', '48988887777', 'beltrana@exemplo.test', '111.444.777-35', 'Rua Inventada', 'Fulano Autorizado', 'Busto 92'] as $dado) { // pii-allowlist (documento fictício)
                if (str_contains($texto, $dado)) {
                    $achou[] = "{$t}: {$dado}";
                }
            }
        }

        return $achou;
    };
});

it('UC-VLOJ-379 · a resposta do cliente fica registrada, com a data e por onde veio, e tirar a permissão vale na hora', function () {
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertOk()->assertJsonPath('ligado', true)->assertJsonPath('whatsapp', null)->assertJsonPath('respondido_em', null);
    $responder = fn (bool $w) => $this->postJson("/cliente/{$this->cliente}/dados-pessoais/consentimento", ['whatsapp' => $w, 'email' => false, 'pedido_por' => 'whatsapp']);
    $responder(true)->assertOk()->assertJsonPath('whatsapp', true)->assertJsonPath('email', false)->assertJsonPath('respondido_por', 'Pelo WhatsApp');
    expect(($this->ler)()->whatsapp_opt_in_at)->not->toBeNull();
    $responder(false)->assertOk();
    expect([(int) ($this->ler)()->whatsapp_consent, ($this->ler)()->whatsapp_opt_in_at])->toBe([0, null]) // fora do envio em massa
        ->and(DB::table('loja_pedidos_de_dados')->where('contact_id', $this->cliente)->orderBy('id')->pluck('whatsapp')->map(fn ($v) => (int) $v)->all())->toBe([1, 0]);

    CaixaDaLoja::entrar($this, $this->vendedora); // vê, mas não muda
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertOk()->assertJsonPath('pode_alterar', false)->assertJsonPath('pode_apagar', false);
    $responder(true)->assertForbidden();
    ($this->apagar)()->assertForbidden();
});

it('UC-VLOJ-380 · com conta em aberto, crédito ou peça fora o pedido espera, e diz por quê', function () {
    ($this->comprar)(40.0); // deve 60,00
    ($this->apagar)()->assertStatus(422);
    expect($this->getJson("/cliente/{$this->cliente}/dados-pessoais")->json('impedimentos'))->toBe(['Tem conta em aberto.'])->and(($this->ler)()->name)->toBe($this->nome);

    $outro = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $outro)->update(['balance' => 25]);
    $this->postJson("/cliente/{$outro}/dados-pessoais/apagar", ['pedido_por' => 'loja', 'confirmar' => 'APAGAR'])->assertStatus(422)->assertJsonPath('message', 'Ainda não dá para apagar: Tem crédito a favor: use ou devolva antes.');
    DB::table('contacts')->where('id', $outro)->update(['balance' => 0, 'is_supplier' => 1, 'type' => 'both']);
    $this->postJson("/cliente/{$outro}/dados-pessoais/apagar", ['pedido_por' => 'loja', 'confirmar' => 'APAGAR'])->assertStatus(422);
});

it('UC-VLOJ-381 · apagar limpa cadastro, autorizados, tamanhos, medidas, endereços, anotações e conversas, e a venda não muda', function () {
    $venda = ($this->comprar)(100.0);
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $autorizado = DB::table('contact_autorizados')->insertGetId($agora + ['business_id' => $this->biz, 'contact_id' => $this->cliente, 'nome' => 'Fulano Autorizado', 'parentesco' => 'filho', 'doc_final' => '1234', 'created_by' => $this->gerente->id]);
    DB::table('venda_retiradas')->insert($agora + ['business_id' => $this->biz, 'transaction_id' => $venda, 'autorizado_id' => $autorizado, 'nome' => 'Fulano Autorizado', 'parentesco' => 'filho', 'doc_final' => '1234']);
    DB::table('contact_addresses')->insert($agora + ['business_id' => $this->biz, 'contact_id' => $this->cliente, 'label' => 'Casa', 'address_line_1' => 'Rua Inventada', 'is_default' => 1, 'is_shipping' => 1]);
    DB::table('document_and_notes')->insert($agora + ['business_id' => $this->biz, 'notable_id' => $this->cliente, 'notable_type' => Contact::class, 'heading' => 'Medidas', 'description' => 'Busto 92', 'created_by' => $this->gerente->id]);
    DB::table('transactions')->where('id', $venda)->update(['shipping_address' => 'Rua Inventada, 10', 'additional_notes' => "Embrulho para presente. Ligar para {$this->nome}, 48 98888-7777."]);
    Contact::find($this->cliente)->update(['email' => 'beltrana2@exemplo.test']); // deixa o e-mail antigo no histórico
    $canal = DB::table('channels')->where('business_id', $this->biz)->value('id') ?? DB::table('channels')->insertGetId($agora + ['business_id' => $this->biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Teste', 'type' => 'whatsapp_baileys', 'status' => 'active']);
    $conversa = DB::table('conversations')->insertGetId($agora + ['business_id' => $this->biz, 'channel_id' => $canal, 'contact_id' => $this->cliente, 'customer_external_id' => '48988887777', 'contact_name' => $this->nome]);
    DB::table('messages')->insert($agora + ['business_id' => $this->biz, 'conversation_id' => $conversa, 'direction' => 'inbound', 'provider' => 'teste', 'type' => 'text', 'body' => "Oi, sou a {$this->nome}", 'status' => 'received', 'sender_kind' => 'customer']);
    $foto = fn () => [(array) DB::table('transactions')->where('id', $venda)->first(['id', 'contact_id', 'invoice_no', 'final_total', 'payment_status', 'status', 'transaction_date']),
        DB::table('transaction_sell_lines')->where('transaction_id', $venda)->get(['variation_id', 'quantity', 'unit_price_inc_tax'])->toJson(), DB::table('transaction_payments')->where('transaction_id', $venda)->get(['amount', 'method'])->toJson()];
    $antes = $foto();
    expect(($this->sobras)())->not->toBe([]);

    ($this->apagar)(['confirmar' => 'sim'])->assertStatus(422);
    $r = ($this->apagar)()->assertOk()->assertJsonPath('resumo.Vendas guardadas', 1)->assertJsonPath('resumo.Pessoas autorizadas', 1)->assertJsonPath('resumo.Endereços', 1);
    expect($r->json('apagado_em'))->not->toBeNull()->and(($this->sobras)())->toBe([])->and($foto())->toBe($antes);
    $c = ($this->ler)();
    expect([$c->name, $c->mobile, $c->tamanho_blusa, $c->custom_field1, $c->contact_status, $c->deleted_at])->toBe(["Cliente {$this->cliente} (dados apagados)", '', null, null, 'inactive', null])
        ->and(DB::table('transactions')->where('id', $venda)->value('additional_notes'))->toStartWith('Embrulho para presente.')
        ->and(DB::table('messages')->where('conversation_id', $conversa)->value('body'))->toBe(ApagaConversasDaPessoa::TEXTO);
    ($this->apagar)()->assertStatus(422)->assertJsonPath('message', 'Os dados deste cliente já foram apagados.');
});

it('UC-VLOJ-382 · [T0] desligada nada aparece nem funciona, e a vizinha não alcança a ficha', function () {
    $this->regras->definir($this->biz, 'dados_do_cliente', false);
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertOk()->assertExactJson(['ligado' => false]);
    ($this->apagar)()->assertNotFound();
    $this->postJson("/cliente/{$this->cliente}/dados-pessoais/consentimento", ['whatsapp' => true, 'email' => true, 'pedido_por' => 'loja'])->assertNotFound();

    $this->regras->definir($this->vizinha, 'dados_do_cliente', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['customer.view', 'customer.update', 'customer.delete'], $this->seededSupportClientTenant()));
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertNotFound();
    ($this->apagar)()->assertNotFound();
    expect(($this->ler)()->name)->toBe($this->nome);
});

it('UC-VLOJ-530 · com peça separada, pedido na rua, ordem de serviço ou devolução pelo correio em aberto, o pedido de apagar espera', function () {
    $ver = fn () => $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertOk()->json('impedimentos');
    $agora = ['business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()];
    expect($ver())->toBe([]);
    $provar = function (string $motivo, string $tabela, int $id, array $aberto, array $fechado) use ($ver) {
        DB::table($tabela)->where('id', $id)->update($aberto);
        expect($ver())->toBe([$motivo]);
        ($this->apagar)()->assertStatus(422)->assertJsonPath('message', 'Ainda não dá para apagar: '.$motivo);
        expect(($this->ler)()->name)->toBe($this->nome);
        DB::table($tabela)->where('id', $id)->update($fechado);
        expect($ver())->toBe([], "{$tabela} encerrada");
    };

    $s = (int) DB::table('loja_separacoes')->insertGetId($agora + ['origem' => 'venda', 'loja_sai' => $this->loja, 'loja_vendeu' => $this->loja, 'contact_id' => $this->cliente, 'modo' => 'retirada', 'situacao' => 'separar', 'created_by' => $this->gerente->id]);
    $provar('Tem peça separada para retirar ou entregar.', 'loja_separacoes', $s, ['situacao' => 'separar'], ['situacao' => 'entregue']);
    $provar('Tem peça separada para retirar ou entregar.', 'loja_separacoes', $s, ['situacao' => 'pronta'], ['situacao' => 'cancelada']);

    // Pedido que saiu para entrega: a remessa já fechou, mas o endereço ainda é preciso.
    $this->regras->definir($this->biz, 'reserva_com_sinal', true);
    $p = CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]);
    $remessa = (int) $this->postJson('/loja/pedidos', ['chave' => uniqid('res-'), 'contact_id' => $this->cliente, 'location_id' => $this->loja, 'origem' => 'balcao', 'devolver_ate' => now()->addDays(3)->toDateString(), 'entrega' => 'entrega',
        'endereco' => 'Rua Inventada, 10', 'itens' => [['variation_id' => $p->variations[0]['variation_id'], 'quantidade' => 1, 'preco_unitario' => 50]]])->assertOk()->json('id');
    $this->postJson("/loja/pedidos/{$remessa}/concluir", ['forma' => 'dinheiro'])->assertOk();
    $provar('Tem pedido que saiu para entrega.', 'loja_pedidos', (int) DB::table('loja_pedidos')->where('remessa_id', $remessa)->value('id'), ['etapa' => 'saiu'], ['etapa' => 'entregue']);

    $status = fn (int $pronto) => (int) DB::table('repair_statuses')->insertGetId($agora + ['name' => 'VLOJ '.uniqid(), 'is_completed_status' => $pronto]);
    $os = (int) DB::table('repair_job_sheets')->insertGetId($agora + ['contact_id' => $this->cliente, 'job_sheet_no' => 'VLOJ-1', 'service_type' => 'carry_in', 'serial_no' => 'S1', 'status_id' => $aberta = $status(0), 'created_by' => $this->gerente->id]);
    $provar('Tem ordem de serviço aberta.', 'repair_job_sheets', $os, ['status_id' => $aberta], ['status_id' => $status(1)]);

    $carro = (int) DB::table('vehicles')->insertGetId($agora + ['plate' => 'VLO'.random_int(1000, 9999), 'vehicle_type' => 'automovel', 'current_status' => 'disponivel']);
    $daOficina = (int) DB::table('service_orders')->insertGetId($agora + ['vehicle_id' => $carro, 'contact_id' => $this->cliente, 'order_type' => 'mecanica', 'status' => 'aberta']);
    $provar('Tem ordem de serviço aberta.', 'service_orders', $daOficina, ['status' => 'em_servico'], ['status' => 'entregue']);

    $venda = ($this->comprar)(100.0);
    $volta = (int) DB::table('loja_devolucoes_correio')->insertGetId($agora + ['codigo' => 'DC'.random_int(100000, 999999), 'transaction_id' => $venda, 'ocorrencia_id' => 1, 'loja_recebe' => $this->loja, 'postar_ate' => now()->addDays(5)->toDateString(),
        'situacao' => 'autorizada', 'reembolso_pendente' => 0, 'created_by' => $this->gerente->id]);
    $provar('Tem devolução pelo correio em aberto.', 'loja_devolucoes_correio', $volta, ['situacao' => 'postada'], ['situacao' => 'recebida', 'reembolso_pendente' => 0]);
    $provar('Tem devolução pelo correio em aberto.', 'loja_devolucoes_correio', $volta, ['reembolso_pendente' => 1], ['reembolso_pendente' => 0]);
    ($this->apagar)()->assertOk();
});

it('UC-VLOJ-531 · apagar limpa as ligações do CRM e o telefone da mensalidade; sem CPF, diz que a Jana não foi verificada', function () {
    $agora = ['business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()];
    $ligacao = fn (?int $contato, string $numero, int $biz) => (int) DB::table('crm_call_logs')->insertGetId(['business_id' => $biz] + $agora + ['contact_id' => $contato, 'mobile_number' => $numero, 'mobile_name' => $this->nome, 'created_by' => $this->gerente->id]);
    $dela = $ligacao($this->cliente, '+55 48 98888-7777', $this->biz);
    $solta = $ligacao(null, '48988887777', $this->biz);
    $deOutro = $ligacao(null, '48911112222', $this->biz);
    $daVizinha = $ligacao(null, '48988887777', $this->vizinha);
    $mensalidade = (int) DB::table('rb_subscriptions')->insertGetId($agora + ['contact_id' => $this->cliente, 'status' => 'canceled', 'start_date' => now(), 'next_due_date' => now(), 'billing_anchor_date' => now(),
        'contact_phone_cached' => '48988887777', 'total_paid_cached' => 0, 'failed_count_cached' => 0, 'total_revenue_cached' => 0]);
    expect($this->getJson("/cliente/{$this->cliente}/dados-pessoais")->json('avisos'))->toBe([]);
    DB::table('contacts')->where('id', $this->cliente)->update(['cpf_cnpj' => null, 'tax_number' => null]);
    expect($this->getJson("/cliente/{$this->cliente}/dados-pessoais")->json('avisos'))->toBe(['Sem CPF no cadastro, as conversas com a Jana não são verificadas. Se souber o CPF, preencha antes de apagar.']);

    ($this->apagar)()->assertOk()->assertJsonPath('resumo.Ligações do CRM', 2)->assertJsonPath('avisos', ['As conversas com a Jana não foram verificadas, porque faltava o CPF.']);
    $ver = fn (int $id) => array_values((array) DB::table('crm_call_logs')->where('id', $id)->first(['mobile_number', 'mobile_name']));
    expect([$ver($dela), $ver($solta)])->toBe([['', null], ['', null]])->and($ver($deOutro))->toBe(['48911112222', $this->nome])->and($ver($daVizinha))->toBe(['48988887777', $this->nome])
        ->and(DB::table('rb_subscriptions')->where('id', $mensalidade)->value('contact_phone_cached'))->toBeNull();
});

it('UC-VLOJ-381 · apagar tira só o que é dela do histórico da venda, o cartão do pagamento e os envios; quem volta pode pedir de novo', function () {
    $venda = ($this->comprar)(100.0);
    $venda = is_object($venda) ? (int) $venda->id : (int) $venda;
    // Nome igual a uma palavra do próprio registro: o histórico da venda continua inteiro.
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => 'attributes']);
    $historico = fn () => DB::table('activity_log')->where('subject_type', App\Transaction::class)->where('subject_id', $venda)->orderBy('id')->pluck('properties', 'id')->all();
    activity()->performedOn(App\Transaction::find($venda))->withProperties(['attributes' => ['final_total' => 100, 'status' => 'final'], 'old' => ['final_total' => 90], 'email' => 'beltrana@exemplo.test'])->log('payment_reminder');
    $antes = $historico();
    DB::table('transaction_payments')->where('transaction_id', $venda)->update(['card_holder_name' => 'BELTRANA I TESTE', 'card_number' => '4111', 'cheque_number' => '77', 'bank_account_number' => '123', 'note' => 'ligar beltrana@exemplo.test às 9h']);
    $conversa = DB::table('whatsapp_conversations')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->cliente, 'customer_phone' => '+5548988887777', 'status' => 'open', 'created_at' => now()]);
    DB::table('whatsapp_messages')->insert(['business_id' => $this->biz, 'conversation_id' => $conversa, 'direction' => 'outbound', 'provider' => 'zapi', 'type' => 'text', 'body' => 'Oi Beltrana', 'status' => 'sent', 'created_at' => now()]);
    $quem = DB::table('users')->where('business_id', $this->biz)->value('id');
    $base = ['business_id' => $this->biz, 'created_at' => now()];
    $caixinha = DB::table('accounts')->insertGetId($base + ['name' => 'Conta '.uniqid(), 'account_number' => uniqid(), 'created_by' => $quem]);
    $conta = DB::table('fin_contas_bancarias')->insertGetId($base + ['account_id' => $caixinha, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0]);
    $titulo = DB::table('fin_titulos')->insertGetId($base + ['numero' => 'D'.uniqid(), 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => $this->cliente, 'cliente_descricao' => 'Beltrana', 'valor_total' => 10, 'valor_aberto' => 0,
        'emissao' => now(), 'vencimento' => now(), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $quem, 'observacoes' => 'cobrar beltrana@exemplo.test na sexta', 'metadata' => json_encode(['recado' => 'beltrana@exemplo.test', 'n' => 1, 'numero_solto' => 48988887777, 'attributes' => 'campo com o nome dela'])]);
    $baixa = DB::table('fin_titulo_baixas')->insertGetId($base + ['titulo_id' => $titulo, 'conta_bancaria_id' => $conta, 'valor_baixa' => 10, 'data_baixa' => now(), 'meio_pagamento' => 'dinheiro', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'created_by' => $quem, 'observacoes' => 'pago por beltrana@exemplo.test']);
    $caixa = DB::table('fin_caixa_movimentos')->insertGetId($base + ['conta_bancaria_id' => $conta, 'tipo' => 'entrada', 'valor' => 10, 'data' => now(), 'origem_tipo' => 'titulo_baixa', 'origem_id' => $baixa, 'created_by' => $quem,
        'descricao' => 'beltrana@exemplo.test '.str_repeat('x', 230)]);
    ($this->apagar)()->assertOk();
    $t = DB::table('fin_titulos')->where('id', $titulo)->first();
    expect($t->observacoes)->toBe("cobrar Cliente {$this->cliente} (dados apagados) na sexta")->and((float) $t->valor_total)->toBe(10.0)->and(json_decode($t->metadata, true))->toMatchArray(['n' => 1, 'numero_solto' => "Cliente {$this->cliente} (dados apagados)", 'attributes' => 'campo com o nome dela'])->and($t->metadata)->not->toContain('beltrana@')
        ->and(DB::table('fin_titulo_baixas')->where('id', $baixa)->value('observacoes'))->toBe("pago por Cliente {$this->cliente} (dados apagados)")
        ->and(DB::table('fin_caixa_movimentos')->where('id', $caixa)->value('descricao'))->toStartWith("Cliente {$this->cliente} (dados apagados) x")->toHaveLength(255);

    $depois = $historico();
    expect(array_keys($depois))->toBe(array_keys($antes))->and(implode('', $depois))->not->toContain('beltrana@exemplo.test');
    foreach ($antes as $id => $p) {
        $semEmail = fn (string $j) => array_diff_key((array) json_decode($j, true), ['email' => 0]);
        expect($semEmail($depois[$id]))->toEqual($semEmail($p));
    }
    $pago = DB::table('transaction_payments')->where('transaction_id', $venda)->first();
    expect([$pago->card_holder_name, $pago->card_number, $pago->cheque_number, $pago->bank_account_number])->toBe([null, null, null, null])
        ->and((float) $pago->amount)->toBe(100.0)->and($pago->note)->toBe("ligar Cliente {$this->cliente} (dados apagados) às 9h")
        ->and(DB::table('whatsapp_messages')->where('conversation_id', $conversa)->value('body'))->toBe(ApagaConversasDaPessoa::TEXTO);

    // Apagada, não se pede outra vez; cadastrou de novo na mesma ficha, pode.
    ($this->apagar)()->assertStatus(422);
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => 'Beltrana Voltou', 'mobile' => '48977776666']);
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertJsonPath('apagado_em', null);
    ($this->apagar)()->assertOk();
    expect(($this->ler)()->name)->toBe("Cliente {$this->cliente} (dados apagados)");
});

it('UC-DPESL-03 · [T0] a cópia a pedido traz só os dados desta pessoa, em planilhas, e fica registrada', function () {
    ($this->comprar)(100.0);
    $outra = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $outra)->update(['name' => 'Sicrana Que Nao Pediu']);
    DB::table('contacts')->where('id', $this->cliente)->update(['obs_comercial' => '=1+1']);
    DB::table('document_and_notes')->insert(array_map(fn (array $n) => $n + ['business_id' => $this->biz, 'notable_type' => Contact::class, 'notable_id' => $this->cliente, 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()],
        [['heading' => 'Combinado', 'description' => 'Liga à tarde', 'is_private' => 0], ['heading' => 'Só da equipe', 'description' => 'recado interno', 'is_private' => 1]]));

    $arquivo = $this->get("/cliente/{$this->cliente}/dados-pessoais/copia?pedido_por=email")->assertOk()->assertDownload()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    $zip->open($arquivo);
    $tudo = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $tudo[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }
    $zip->close();
    @unlink($arquivo);

    expect(array_keys($tudo))->toContain('Cadastro.csv', 'Vendas.csv', 'Itens das vendas.csv', 'Pagamentos.csv', 'Anotações.csv', 'LEIA-ME.txt')
        ->and($tudo['Cadastro.csv'])->toContain($this->nome, '111.444.777-35', 'Rua Inventada', "'=1+1") // pii-allowlist (documento fictício)
        ->and($tudo['Pagamentos.csv'])->toContain('100.0000')
        ->and($tudo['Anotações.csv'])->toContain('Liga à tarde')->not->toContain('recado interno')
        ->and(implode('', $tudo))->not->toContain('Sicrana Que Nao Pediu');
    $registro = DB::table('loja_pedidos_de_dados')->where('contact_id', $this->cliente)->where('tipo', 'copia')->sole();
    expect([$registro->pedido_por, (int) $registro->user_id])->toBe(['email', $this->gerente->id]);
    // Baixar não impede apagar depois, nem conta como resposta.
    $this->getJson("/cliente/{$this->cliente}/dados-pessoais")->assertJsonPath('apagado_em', null)->assertJsonPath('respondido_por', null);

    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->get("/cliente/{$this->cliente}/dados-pessoais/copia?pedido_por=email")->assertForbidden();
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/cliente/'.CaixaDaLoja::cliente($this->vizinha).'/dados-pessoais/copia?pedido_por=email')->assertNotFound();
    $this->regras->definir($this->biz, 'dados_do_cliente', false);
    $this->get("/cliente/{$this->cliente}/dados-pessoais/copia?pedido_por=email")->assertNotFound();
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    $conta = fn (string $numero, int $quem) => DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => $numero, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $this->cliente, 'valor_total' => 50, 'valor_aberto' => 50, 'moeda' => 'BRL',
        'emissao' => today(), 'vencimento' => today(), 'competencia_mes' => today()->format('Y-m'), 'origem' => 'manual', 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    $copia = function (): array {
        $zip = new ZipArchive();
        $zip->open($arquivo = $this->get("/cliente/{$this->cliente}/dados-pessoais/copia?pedido_por=email")->assertOk()->baseResponse->getFile()->getPathname());
        $r = [(string) $zip->getFromName('Contas.csv').$zip->getFromName('Vendas.csv').$zip->getFromName('Itens das vendas.csv').$zip->getFromName('Pagamentos.csv'), (string) $zip->getFromName('LEIA-ME.txt')];
        $zip->close();
        @unlink($arquivo);

        return $r;
    };
    $permissoes = [...array_diff(CaixaDaLoja::VENDEDORA, ['access_all_locations']), 'customer.view', 'customer.update', 'customer.delete', ...CopiaDosModulos::CONTAS];
    $tudo = $this->usuarioComPermissoes([...$permissoes, 'access_all_locations'], $this->seededTenant());
    $u = Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes($permissoes, $this->seededTenant()), $tipo);
    $conta('PL-DELA', (int) $u->id);
    $conta('PL-OUTRA', (int) $tudo->id);
    CaixaDaLoja::entrar($this, $tudo);
    DB::table('transactions')->where('id', ($this->comprar)(100.0))->update(['invoice_no' => 'PL-VENDA']);
    [$contas, $leia] = $copia();
    expect(substr_count($contas, 'PL-VENDA'))->toBe(3)->and($contas)->toContain('PL-DELA', 'PL-OUTRA')->and($leia)->not->toContain('outras');
    CaixaDaLoja::entrar($this, $u);
    [$contas, $leia] = $copia();
    expect($contas)->toContain('PL-DELA')->not->toContain('PL-OUTRA', 'PL-VENDA')->and($leia)->toContain('outras contas', 'outras vendas e pagamentos');
})->with(Tests\Support\PessoaLimitada::TIPOS);

<?php

declare(strict_types=1);
// Cobre UC-VLOJ-379 a UC-VLOJ-382 (consentimento do cliente e pedido de apagar os dados, guardando a venda).

use App\Contact;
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
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => $this->nome, 'mobile' => '(48) 98888-7777', 'email' => 'beltrana@exemplo.test', 'cpf_cnpj' => '111.444.777-35',
        'dob' => '1990-05-10', 'rua' => 'Rua Inventada', 'tamanho_blusa' => 'M', 'tamanho_calca' => '40', 'obs_comercial' => 'Gosta de azul', 'custom_field1' => 'Busto 92']);
    $this->ler = fn () => DB::table('contacts')->where('id', $this->cliente)->first();
    $this->apagar = fn (array $m = []) => $this->postJson("/cliente/{$this->cliente}/dados-pessoais/apagar", $m + ['pedido_por' => 'loja', 'confirmar' => 'APAGAR']);
    $this->comprar = function (float $pago) {
        $p = CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]);

        return CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($p, 0, 2, 50.0)], 100.0, [['amount' => $pago, 'method' => 'cash']]);
    };
    /** Todo texto da empresa que ainda fala dela, nas tabelas que a ficha alcança. */
    $this->sobras = function () {
        $achou = [];
        foreach (['contacts', 'contact_autorizados', 'contact_addresses', 'venda_retiradas', 'document_and_notes', 'transactions', 'fin_titulos', 'activity_log', 'conversations', 'messages', 'customer_memory', 'users'] as $t) {
            $texto = DB::table($t)->where('business_id', $this->biz)->get()->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ([$this->nome, '98888-7777', '48988887777', 'beltrana@exemplo.test', '111.444.777-35', 'Rua Inventada', 'Fulano Autorizado', 'Busto 92'] as $dado) {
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

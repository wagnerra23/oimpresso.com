<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — a nota diz como a venda foi paga, o CPF, o transporte e o canal.

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Venda\DadosDaVendaNaNota;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A venda é gravada na empresa fictícia 98 e passa pela emissão real até o XML, que é conferido no
 * esquema oficial. O último passo (assinar e enviar) é trocado por um dublê: nada vai à SEFAZ.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a venda e a configuração fiscal vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->loc = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102']),
    ]);
    DB::table('business_locations')->where('id', $this->loc)->update(['state' => 'SC']);
    // A NF-e exige destinatário identificado; a NFC-e, não.
    $this->comCpf = ['contact_id' => vnnCliente($this, ['tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000'])];
    DB::table('business')->where('id', $this->biz)->update([
        'custom_labels' => json_encode(['payments' => ['custom_pay_4' => 'Vale troca', 'custom_pay_5' => 'Permuta']]),
    ]);
    $this->actingAs(\App\User::findOrFail(EstoqueFixture::userId($this->biz)));
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta de Teste', 'account_number' => uniqid(),
        'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta,
        'banco_codigo' => '077', 'carteira' => '112', 'beneficiario_documento' => '00000000000191', 'beneficiario_razao_social' => 'EMPRESA DE TESTE', // pii-allowlist (documento fictício)
        'created_at' => now(), 'updated_at' => now()]);
});

/** @param array<string,mixed> $venda @param list<array<string,mixed>> $pagamentos */
function vnnVenda(object $t, float $total, array $venda = [], array $pagamentos = []): Transaction
{
    $p = EstoqueFixture::singleProduct($t->biz, false);
    $id = (int) DB::table('transactions')->insertGetId($venda + [
        'business_id' => $t->biz, 'location_id' => $t->loc, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'invoice_no' => 'VNN-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
        'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => $total, 'unit_price_inc_tax' => $total, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ($pagamentos as $x) {
        DB::table('transaction_payments')->insert($x + [
            'transaction_id' => $id, 'business_id' => $t->biz, 'is_return' => 0, 'paid_on' => now(),
            'created_by' => EstoqueFixture::userId($t->biz), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return Transaction::findOrFail($id);
}

/** @param array<string,mixed> $campos */
function vnnCliente(object $t, array $campos): int
{
    return (int) DB::table('contacts')->insertGetId($campos + [
        'business_id' => $t->biz, 'created_by' => EstoqueFixture::userId($t->biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'is_default' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O título da venda, criado pelo Financeiro como no dia a dia; em parcelas, uma por vencimento. */
function vnnTitulo(object $t, Transaction $venda): \Modules\Financeiro\Models\Titulo
{
    $titulo = app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao($venda);
    expect($titulo)->not->toBeNull();

    return $titulo;
}

/** Recebe no Financeiro pela mesma baixa da tela. Sem valor, recebe tudo o que está em aberto. */
function vnnRecebe(object $t, \Modules\Financeiro\Models\Titulo $titulo, string $meio, ?float $valor = null, array $extra = []): \Modules\Financeiro\Models\TituloBaixa
{
    return DB::transaction(fn () => app(\Modules\Financeiro\Services\BaixaManual::class)
        ->gravar($titulo->refresh(), $t->conta, $valor, $meio, now()->toDateString(), EstoqueFixture::userId($t->biz), '', $extra)['baixa']);
}

/** Emite de verdade até o XML e devolve o infNFe, conferido no esquema da NF-e. */
function vnnNota(Transaction $venda, string $modelo, ?array $externo = null): SimpleXMLElement
{
    $svc = new class(\Mockery::mock(CertificadoService::class)) extends NfeService
    {
        public string $xml = '';

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->xml = $this->previaXml($businessId, ['emit' => [
                'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA',
                'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => 1, 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO',
                'cep' => '88701000', 'ambiente' => 2,
            ]] + $dadosNfe);

            return new NfeEmissao();
        }
    };
    $svc->emitirParaTransaction($venda, $modelo, false, $externo);
    $dom = new DOMDocument();
    $dom->loadXML($svc->xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_009_V4/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()),
        fn ($e) => ! str_contains($e, 'Signature') && ! str_contains($e, 'infNFeSupl')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $svc->xml))->infNFe;
}

/** @return list<string> "forma:valor" de cada pagamento */
function vnnPagos(SimpleXMLElement $nota): array
{
    return array_map(fn ($d) => $d->tPag . ':' . $d->vPag, iterator_to_array($nota->pag->detPag, false));
}

it('UC-FNFE-123 · a nota diz como a venda foi paga: dinheiro com troco, cartão, Pix e o que ficou a prazo', function () {
    // 100,00 = 60,00 em dinheiro (entregou 70,00, troco 10,00) + 40,00 no débito.
    $n = vnnNota(vnnVenda($this, 100.0, [], [
        ['method' => 'cash', 'amount' => 70], ['method' => 'cash', 'amount' => 10, 'is_return' => 1],
        ['method' => 'card', 'amount' => 40, 'card_type' => 'debit'],
    ]), '65');
    expect(vnnPagos($n))->toBe(['01:70.00', '04:40.00'])
        ->and((string) $n->pag->vTroco)->toBe('10.00')
        ->and((string) $n->pag->detPag[1]->card->tpIntegra)->toBe('2');

    // Pix da chave, boleto, crédito, vale troca e uma forma própria da empresa, que sai com o nome dela.
    $n = vnnNota(vnnVenda($this, 100.0, [], [
        ['method' => 'custom_pay_1', 'amount' => 20], ['method' => 'custom_pay_2', 'amount' => 20], ['method' => 'card', 'amount' => 20],
        ['method' => 'custom_pay_4', 'amount' => 20], ['method' => 'custom_pay_5', 'amount' => 20],
    ]), '65');
    expect(vnnPagos($n))->toBe(['20:20.00', '15:20.00', '03:20.00', '21:20.00', '99:20.00'])
        ->and((string) $n->pag->detPag[4]->xPag)->toBe('Permuta');

    // Entrada de 30,00 e o resto a prazo: a soma fecha com o total da nota.
    $n = vnnNota(vnnVenda($this, 100.0, ['payment_status' => 'partial'] + $this->comCpf, [['method' => 'cash', 'amount' => 30]]), '55');
    expect(vnnPagos($n))->toBe(['01:30.00', '99:70.00'])
        ->and((string) $n->pag->detPag[1]->indPag)->toBe('1')
        ->and((string) $n->pag->detPag[1]->xPag)->toBe('A prazo');
});

it('UC-FNFE-149 · venda quitada no Financeiro sai na nota com o meio certo, à vista e sem duplicata', function (string $meio, string $codigo, string $modelo) {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    vnnRecebe($this, vnnTitulo($this, $venda), $meio);

    $n = vnnNota($venda, $modelo);
    expect(vnnPagos($n))->toBe(["{$codigo}:100.00"])
        ->and((string) $n->pag->detPag->indPag)->toBe('0')
        ->and(isset($n->cobr))->toBeFalse()
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda->id)->count())->toBe(0);
})->with([
    'dinheiro' => ['dinheiro', '01', '55'], 'Pix' => ['pix', '20', '55'], 'crédito' => ['cartao_credito', '03', '55'],
    'débito' => ['cartao_debito', '04', '55'], 'boleto' => ['boleto', '15', '55'], 'transferência' => ['transferencia', '18', '55'],
    'cheque' => ['cheque', '02', '55'], 'outro meio' => ['outro', '99', '55'],
    'NFC-e em dinheiro' => ['dinheiro', '01', '65'], 'NFC-e no Pix' => ['pix', '20', '65'], 'NFC-e no débito' => ['cartao_debito', '04', '65'],
]);

it('UC-FNFE-149 · recebida em parte: o que entrou sai com o meio, só o que falta sai a prazo e vira duplicata', function () {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $titulo = vnnTitulo($this, $venda);
    vnnRecebe($this, $titulo, 'pix', 30.0);

    $n = vnnNota($venda, '55');
    expect(vnnPagos($n))->toBe(['20:30.00', '99:70.00'])
        ->and((string) $n->pag->detPag[1]->xPag)->toBe('A prazo')
        ->and((string) $n->cobr->fat->vLiq)->toBe('70.00')
        ->and(count($n->cobr->dup))->toBe(1)
        ->and((string) $n->cobr->dup[0]->vDup)->toBe('70.00');

    // Parte no caixa da venda e parte no Financeiro: cada uma conta uma vez.
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'partial'] + $this->comCpf);
    $titulo = vnnTitulo($this, $venda);
    \App\TransactionPayment::create(['transaction_id' => $venda->id, 'business_id' => $this->biz, 'amount' => 40, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => now(), 'created_by' => EstoqueFixture::userId($this->biz)]);
    expect((float) $titulo->refresh()->valor_aberto)->toBe(60.0);
    vnnRecebe($this, $titulo, 'boleto');
    expect(vnnPagos($n = vnnNota($venda, '55')))->toBe(['01:40.00', '15:60.00'])->and(isset($n->cobr))->toBeFalse();
});

it('UC-FNFE-149 · parcelada com uma parcela paga: a paga sai à vista e as outras viram duplicata, cada uma com o seu dia', function () {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $base = ['business_id' => $this->biz, 'tipo' => 'receber', 'status' => 'aberto', 'moeda' => 'BRL', 'emissao' => now(), 'origem' => 'venda', 'origem_id' => $venda->id,
        'parcela_total' => 3, 'competencia_mes' => now()->format('Y-m'), 'created_by' => EstoqueFixture::userId($this->biz), 'cliente_id' => $venda->contact_id];
    $dias = [now()->addDays(10)->toDateString(), now()->addDays(40)->toDateString(), now()->addDays(70)->toDateString()];
    $parcelas = [];
    foreach ([33.34, 33.33, 33.33] as $i => $v) {
        $parcelas[] = \Modules\Financeiro\Models\Titulo::create($base + ['numero' => 'VNN' . $venda->id . $i, 'parcela_numero' => $i + 1,
            'valor_total' => $v, 'valor_aberto' => $v, 'vencimento' => $dias[$i]]);
    }
    vnnRecebe($this, $parcelas[0], 'dinheiro');

    $n = vnnNota($venda, '55');
    expect(vnnPagos($n))->toBe(['01:33.34', '99:66.66'])
        ->and(array_map(fn ($d) => $d->dVenc . ':' . $d->vDup, iterator_to_array($n->cobr->dup, false)))->toBe(["{$dias[1]}:33.33", "{$dias[2]}:33.33"]);
});

it('UC-FNFE-149 · recebimento estornado no Financeiro volta a sair a prazo, inteiro ou em parte', function () {
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $titulo = vnnTitulo($this, $venda);
    $toda = vnnRecebe($this, $titulo, 'dinheiro');
    $baixas = app(\Modules\Financeiro\Services\BaixaManual::class);
    DB::transaction(fn () => $baixas->estornar($this->biz, (int) $toda->id, EstoqueFixture::userId($this->biz), 'Desfeita: engano'));
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['99:100.00']);

    vnnRecebe($this, $titulo, 'pix', 30.0);
    $parte = vnnRecebe($this, $titulo, 'cartao_credito', 50.0);
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['20:30.00', '03:50.00', '99:20.00']);
    DB::transaction(fn () => $baixas->estornar($this->biz, (int) $parte->id, EstoqueFixture::userId($this->biz), 'Desfeita: engano'));
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['20:30.00', '99:70.00']);
});

it('UC-FNFE-149 · multa e juros não entram na nota; desconto dado na baixa não vira dinheiro nem dívida', function () {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    vnnRecebe($this, vnnTitulo($this, $venda), 'pix', null, ['juros' => 3.0, 'multa' => 2.0]);
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['20:100.00']);

    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    vnnRecebe($this, vnnTitulo($this, $venda), 'pix', null, ['desconto' => 10.0]);
    $n = vnnNota($venda, '55');
    expect(vnnPagos($n))->toBe(['20:90.00', '99:10.00'])
        ->and((string) $n->pag->detPag[1]->xPag)->toBe('Desconto concedido')
        ->and((string) $n->pag->detPag[1]->indPag)->toBe('0')
        ->and(isset($n->cobr))->toBeFalse();
});

it('UC-FNFE-149 · cobrança paga pelo banco sai como boleto, Pix ou cartão, e não como transferência', function () {
    $cobranca = fn (string $tipo, ?string $forma) => (int) DB::table('cobrancas')->insertGetId(array_intersect_key([
        'business_id' => $this->biz, 'tipo' => $tipo, 'forma_pagamento' => $forma, 'status' => 'paga', 'valor_centavos' => 10000, 'vencimento' => now()->toDateString(),
        'idempotency_key' => uniqid('vnn'), 'descricao' => 'Teste', 'created_at' => now(), 'updated_at' => now(),
    ], array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('cobrancas'))));
    $paga = fn (string $marca) => vnnPagos(vnnNota(vnnVenda($this, 100.0, $this->comCpf, [['method' => 'bank_transfer', 'amount' => 100, 'transaction_no' => $marca]]), '55'));

    expect($paga('PG-COB-' . $cobranca('boleto', 'boleto')))->toBe(['15:100.00'])
        ->and($paga('PG-TIT-' . $cobranca('boleto', 'pix')))->toBe(['17:100.00'])
        ->and($paga('PG-COB-' . $cobranca('card', 'cartao')))->toBe(['03:100.00'])
        // Transferência digitada na venda segue transferência; cobrança que não se acha também.
        ->and($paga('DOC 123'))->toBe(['18:100.00'])
        ->and($paga('PG-COB-999999999'))->toBe(['18:100.00']);

    // O boleto do título lança na venda E no Financeiro: conta uma vez.
    $id = $cobranca('boleto', 'boleto');
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $baixa = vnnRecebe($this, vnnTitulo($this, $venda), 'boleto');
    DB::table('fin_titulo_baixas')->where('id', $baixa->id)->update(['cobranca_id' => $id]);
    DB::table('transaction_payments')->insert(['transaction_id' => $venda->id, 'business_id' => $this->biz, 'amount' => 100, 'method' => 'bank_transfer', 'is_return' => 0,
        'transaction_no' => "PG-TIT-{$id}", 'paid_on' => now(), 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['15:100.00']);
});

it('UC-FNFE-149 · vendas agrupadas: só agrupar segue a prazo; recebida a parcela do grupo, cada nota leva a sua parte', function () {
    $a = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $b = vnnVenda($this, 50.0, ['payment_status' => 'due'] + $this->comCpf);
    $grupo = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
        ->agrupar($this->biz, [(int) vnnTitulo($this, $a)->id, (int) vnnTitulo($this, $b)->id], EstoqueFixture::userId($this->biz));
    expect(vnnPagos(vnnNota($a, '55')))->toBe(['99:100.00']);

    $parcela = \Modules\Financeiro\Models\Titulo::findOrFail($grupo['titulo_id']);
    // Em parte, a parcela do grupo só se recebe na ficha da cliente, com um pagamento sem venda.
    $pagamento = \App\TransactionPayment::create(['business_id' => $this->biz, 'payment_for' => $a->contact_id, 'amount' => 30, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => now(), 'created_by' => EstoqueFixture::userId($this->biz)]);
    app(\Modules\Financeiro\Services\TituloAutoService::class)->receber($pagamento, (int) $parcela->id);
    expect(vnnPagos(vnnNota($a, '55')))->toBe(['01:20.00', '99:80.00'])
        ->and(vnnPagos(vnnNota($b, '55')))->toBe(['01:10.00', '99:40.00']);
    vnnRecebe($this, $parcela, 'pix');
    expect(vnnPagos(vnnNota($a, '55')))->toBe(['01:20.00', '20:80.00'])
        ->and(vnnPagos(vnnNota($b, '55')))->toBe(['01:10.00', '20:40.00']);
});

it('UC-FNFE-149 · vendas agrupadas recebidas com desconto: a nota diz o que entrou, e o desconto com o nome dele', function () {
    $a = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $b = vnnVenda($this, 50.0, ['payment_status' => 'due'] + $this->comCpf);
    $agrupar = fn () => app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
        ->agrupar($this->biz, [(int) vnnTitulo($this, $a)->id, (int) vnnTitulo($this, $b)->id], EstoqueFixture::userId($this->biz));
    $diz = fn (Transaction $v) => array_map(fn ($p) => $p->tPag . ':' . $p->vPag . ($p->xPag ? ' ' . $p->xPag : ''), iterator_to_array(vnnNota($v, '55')->pag->detPag, false));

    // 150,00 quitados com 135,00 no Pix e 15,00 de desconto.
    $parcela = \Modules\Financeiro\Models\Titulo::findOrFail($agrupar()['titulo_id']);
    $baixa = vnnRecebe($this, $parcela, 'pix', null, ['desconto' => 15.0]);
    expect($diz($a))->toBe(['20:90.00', '99:10.00 Desconto concedido'])->and($diz($b))->toBe(['20:45.00', '99:5.00 Desconto concedido']);

    // O desconto lançado como baixa própria, o caso do boleto pago em dia, dá na mesma.
    DB::table('fin_titulo_baixas')->where('id', $baixa->id)->update(['valor_baixa' => 135, 'desconto' => 0]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $parcela->id, 'valor_baixa' => 15, 'data_baixa' => now(), 'meio_pagamento' => 'desconto',
        'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => EstoqueFixture::userId($this->biz)]);
    expect($diz($a))->toBe(['20:90.00', '99:10.00 Desconto concedido'])->and($diz($b))->toBe(['20:45.00', '99:5.00 Desconto concedido']);
});

it('UC-FNFE-149 · acordo: com acréscimo a nota leva só a parte da venda, e com desconto diz o desconto', function (int $acrescimo, int $desconto, array $primeira, array $todas) {
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $acordo = app(\Modules\Financeiro\Services\RenegociacaoDeTitulos::class)->renegociar($this->biz, [(int) vnnTitulo($this, $venda)->id], EstoqueFixture::userId($this->biz),
        ['acrescimo' => $acrescimo, 'desconto' => $desconto, 'entrada' => 0, 'parcelas' => 2, 'primeiro' => now()->addDays(10)->toDateString(), 'conta_bancaria_id' => null, 'meio' => 'pix']);
    [$p1, $p2] = \Modules\Financeiro\Models\Titulo::whereIn('id', $acordo['novas'])->orderBy('vencimento')->get()->all();
    vnnRecebe($this, $p1, 'pix');
    expect(vnnPagos(vnnNota($venda, '55')))->toBe($primeira);
    vnnRecebe($this, $p2, 'dinheiro');
    expect(vnnPagos(vnnNota($venda, '55')))->toBe($todas);
})->with([
    'acréscimo de 10,00: duas de 55,00' => [1000, 0, ['20:50.00', '99:50.00'], ['20:50.00', '01:50.00']],
    'desconto de 10,00: duas de 45,00' => [0, 1000, ['20:45.00', '99:10.00', '99:45.00'], ['20:45.00', '01:45.00', '99:10.00']],
]);

it('UC-FNFE-149 · parte abatida por devolução não é dinheiro nem dívida', function () {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $titulo = vnnTitulo($this, $venda);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $titulo->id, 'valor_baixa' => 30, 'data_baixa' => now(),
        'meio_pagamento' => 'compensacao', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => EstoqueFixture::userId($this->biz)]);
    $titulo->fill(['valor_aberto' => 70, 'status' => 'parcial'])->save();
    expect(array_column(json_decode(json_encode(iterator_to_array(vnnNota($venda, '55')->pag->detPag, false)), true), 'xPag'))->toBe(['Compensação', 'A prazo']);

    vnnRecebe($this, $titulo, 'pix');
    $n = vnnNota($venda, '55');
    expect(vnnPagos($n))->toBe(['20:70.00', '99:30.00'])->and(isset($n->cobr))->toBeFalse();
});

it('UC-FNFE-149 · perda não é recebimento, e a baixa de outra empresa não entra na nota', function () {
    $venda = vnnVenda($this, 100.0, ['payment_status' => 'due'] + $this->comCpf);
    $titulo = vnnTitulo($this, $venda);
    $baixa = vnnRecebe($this, $titulo, 'dinheiro');
    DB::table('fin_titulo_baixas')->where('id', $baixa->id)->update(['meio_pagamento' => 'perda']);
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['99:100.00']);

    DB::table('fin_titulo_baixas')->where('id', $baixa->id)->update(['meio_pagamento' => 'dinheiro', 'business_id' => (int) $this->seededSupportClientTenant()->id]);
    expect(vnnPagos(vnnNota($venda, '55')))->toBe(['99:100.00']);
});

it('UC-FNFE-149 · venda separada: o recebido e o desconto do Financeiro entram na proporção da mercadoria', function () {
    $l = fn (string $meio, float $v) => (object) ['meio' => $meio, 'amount' => $v, 'is_return' => 0, 'pelo_banco' => false];
    // Venda de 300,00: 150,00 no Pix, 30,00 de desconto, 120,00 em aberto; a nota leva 100,00.
    $r = DadosDaVendaNaNota::montar([$l('pix', 150)], [], 100.0, 300.0, ['desconto' => 3000]);
    expect(array_map(fn ($p) => [$p['tpag'], $p['vpag'], $p['indpag']], $r['pag']))->toBe([['20', 50.0, 0], ['99', 10.0, 0], ['99', 40.0, 1]]);
});

it('UC-FNFE-99 · a soma dos pagamentos fecha sempre com o total da nota, inclusive na venda separada', function () {
    $l = fn (string $m, float $v, int $volta = 0) => (object) ['method' => $m, 'amount' => $v, 'is_return' => $volta, 'card_type' => null, 'gateway' => null];
    $soma = fn (array $r) => round(array_sum(array_column($r['pag'], 'vpag')) - $r['troco'], 2);

    // Venda de 300,00 paga em duas formas; a nota leva só a parte mercadoria, 100,00: um terço de cada.
    $r = DadosDaVendaNaNota::montar([$l('cash', 200), $l('card', 100)], [], 100.0, 300.0);
    expect(array_column($r['pag'], 'vpag'))->toBe([66.67, 33.33])->and($soma($r))->toBe(100.0);

    // Metade paga: metade da parte sai a prazo.
    $r = DadosDaVendaNaNota::montar([$l('cash', 150)], [], 100.0, 300.0);
    expect(array_column($r['pag'], 'vpag'))->toBe([50.0, 50.0])->and($r['pag'][1]['xpag'])->toBe('A prazo');

    // Pago a mais sem troco registrado, e troco maior que o dinheiro: a nota não passa do total.
    expect($soma(DadosDaVendaNaNota::montar([$l('card', 110)], [], 100.0)))->toBe(100.0)
        ->and($soma(DadosDaVendaNaNota::montar([$l('card', 110), $l('cash', 10, 1)], [], 100.0)))->toBe(100.0)
        ->and($soma(DadosDaVendaNaNota::montar([], [], 100.0)))->toBe(100.0);

    // Pix cobrado por gateway é o dinâmico (17).
    $pix = $l('custom_pay_1', 100);
    $pix->gateway = 'asaas';
    expect(DadosDaVendaNaNota::montar([$pix], [], 100.0)['pag'][0])->toMatchArray(['tpag' => '17', 'card' => ['tpintegra' => 2]]);
});

it('UC-FNFE-100 · a NFC-e leva o CPF informado na venda ou o do cadastro, e só quando ele confere', function () {
    $pago = [['method' => 'cash', 'amount' => 50]];
    $cliente = vnnCliente($this, ['name' => 'Maria de Teste', 'tax_number' => '123.456.789-09']); // pii-allowlist (documento fictício)

    $n = vnnNota(vnnVenda($this, 50.0, ['contact_id' => $cliente], $pago), '65');
    expect((string) $n->dest->CPF)->toBe('12345678909')
        ->and(DadosDaVendaNaNota::consumidor((object) ['business_id' => $this->biz, 'contact_id' => $cliente])['nome'])->toBe('Maria de Teste')
        ->and(isset($n->dest->enderDest))->toBeFalse();

    // O CPF pedido no caixa vence o do cadastro.
    $n = vnnNota(vnnVenda($this, 50.0, ['contact_id' => $cliente, 'cpf_nota' => '529.982.247-25'], $pago), '65'); // pii-allowlist (documento fictício)
    expect((string) $n->dest->CPF)->toBe('52998224725');

    // CPF errado, CNPJ e venda sem cliente: consumidor anônimo, como antes.
    foreach ([['tax_number' => '123.456.789-00'], ['tax_number' => '11.222.333/0001-81']] as $doc) { // pii-allowlist (documento fictício)
        expect(isset(vnnNota(vnnVenda($this, 50.0, ['contact_id' => vnnCliente($this, $doc)], $pago), '65')->dest))->toBeFalse();
    }
    expect(isset(vnnNota(vnnVenda($this, 50.0, [], $pago), '65')->dest))->toBeFalse();

    // Cliente de outra empresa nunca entra na nota.
    $outra = (int) $this->seededSupportClientTenant()->id;
    $alheio = vnnCliente($this, ['business_id' => $outra, 'tax_number' => '529.982.247-25']); // pii-allowlist (documento fictício)
    expect(DadosDaVendaNaNota::consumidor((object) ['business_id' => $this->biz, 'contact_id' => $alheio]))->toBeNull();
});

it('UC-FNFE-101 · a NF-e leva o frete, a transportadora, o veículo e os volumes da venda', function () {
    $cidade = (int) DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC', 'business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()]);
    $transp = (int) DB::table('transportadoras')->insertGetId([
        'razao_social' => 'Transportes de Teste Ltda', 'cnpj_cpf' => '11.222.333/0001-81', 'logradouro' => 'Rua C, 10', 'cidade_id' => $cidade, // pii-allowlist (documento fictício)
        'business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $venda = $this->comCpf + ['mod_frete' => 1, 'transportadora_id' => $transp, 'placa' => 'ABC1D23', 'uf' => 'SC', 'qtd_volumes' => 3, 'especie' => 'CAIXA',
        'marca_volumes' => 'TESTE', 'peso_liquido' => 10.5, 'peso_bruto' => 12];
    $pago = [['method' => 'cash', 'amount' => 50]];
    $x = vnnNota(vnnVenda($this, 50.0, $venda, $pago), '55')->transp;
    expect((string) $x->modFrete)->toBe('1')
        ->and((string) $x->transporta->CNPJ)->toBe('11222333000181')
        ->and((string) $x->transporta->xNome)->toBe('Transportes de Teste Ltda')
        ->and((string) $x->transporta->UF)->toBe('SC')
        ->and((string) $x->veicTransp->placa)->toBe('ABC1D23')
        ->and((string) $x->vol->qVol)->toBe('3')
        ->and((string) $x->vol->esp)->toBe('CAIXA')
        ->and((float) $x->vol->pesoB)->toBe(12.0);

    // Fora do estado o veículo não vai; frete cobrado sem modalidade sai por conta do remetente; sem frete, 9.
    expect(DadosDaVendaNaNota::transporte((object) ($venda + ['business_id' => $this->biz]), false))->not->toHaveKey('veiculo');
    expect((string) vnnNota(vnnVenda($this, 50.0, ['shipping_charges' => 10] + $this->comCpf, $pago), '55')->transp->modFrete)->toBe('0')
        ->and((string) vnnNota(vnnVenda($this, 50.0, $this->comCpf, $pago), '55')->transp->modFrete)->toBe('9');

    // Transportadora de outra empresa não vai para a nota.
    DB::table('transportadoras')->where('id', $transp)->update(['business_id' => (int) $this->seededSupportClientTenant()->id]);
    expect(isset(vnnNota(vnnVenda($this, 50.0, $venda, $pago), '55')->transp->transporta))->toBeFalse();
});

it('UC-FNFE-102 · pedido de marketplace sai como internet, com quem intermediou; loja virtual própria, sem intermediador', function () {
    $pago = [['method' => 'other', 'amount' => 50]];
    $comprador = ['tax_number' => '12345678909', 'name' => 'Ana Teste', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707',
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000'];
    $n = vnnNota(vnnVenda($this, 50.0, [], $pago), '55', $comprador + ['intermediador' => ['cnpj' => '03007331000141', 'id' => 'LOJA-TESTE']]);
    expect((string) $n->ide->indPres)->toBe('2')
        ->and((string) $n->ide->indIntermed)->toBe('1')
        ->and((string) $n->infIntermed->CNPJ)->toBe('03007331000141')
        ->and((string) $n->infIntermed->idCadIntTran)->toBe('LOJA-TESTE');

    $n = vnnNota(vnnVenda($this, 50.0, [], $pago), '55', $comprador);
    expect((string) $n->ide->indPres)->toBe('2')->and((string) $n->ide->indIntermed)->toBe('0')->and(isset($n->infIntermed))->toBeFalse();

    // Venda no balcão segue presencial, sem as tags novas.
    $n = vnnNota(vnnVenda($this, 50.0, $this->comCpf, $pago), '55');
    expect((string) $n->ide->indPres)->toBe('1')->and(isset($n->ide->indIntermed))->toBeFalse();
});

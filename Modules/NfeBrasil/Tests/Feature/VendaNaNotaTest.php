<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — a nota diz como a venda foi paga, o CPF, o transporte e o canal.

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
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

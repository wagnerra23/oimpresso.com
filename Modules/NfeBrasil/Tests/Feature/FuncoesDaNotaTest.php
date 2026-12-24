<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — funções da nota ligadas por empresa: parcelas, observação, tributos, pedido e autorizados.
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-105 a 110) e Config.casos.md (UC-FCFG-24)

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\AvisosDaCarta;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Venda\ComplementosDaNota;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Venda da empresa fictícia 98 até o XML, conferido no esquema oficial. Nada é assinado nem enviado. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a venda e a configuração fiscal vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['outra_chave' => 'fica'])]);
    $this->loc = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    DB::table('business_locations')->where('id', $this->loc)->update(['state' => 'SC']);
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer',
        'name' => 'Cliente de Teste', 'is_default' => 0, 'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
});

/** @param array<string,mixed> $campos */
function fdnVenda(object $t, array $campos = [], float $pago = 0): Transaction
{
    $p = EstoqueFixture::singleProduct($t->biz, false);
    $id = (int) DB::table('transactions')->insertGetId($campos + ['business_id' => $t->biz, 'location_id' => $t->loc, 'contact_id' => $t->cliente,
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'FDN-1', 'transaction_date' => now(), 'total_before_tax' => 100,
        'final_total' => 100, 'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => 100, 'unit_price_inc_tax' => 100, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    if ($pago > 0) {
        DB::table('transaction_payments')->insert(['transaction_id' => $id, 'business_id' => $t->biz, 'method' => 'cash', 'amount' => $pago, 'is_return' => 0,
            'paid_on' => now(), 'created_by' => EstoqueFixture::userId($t->biz), 'created_at' => now(), 'updated_at' => now()]);
    }

    return Transaction::findOrFail($id);
}

function fdnTitulo(object $t, int $venda, int $parcela, string $vence, float $valor, string $status = 'aberto'): void
{
    DB::table('fin_titulos')->insert(['business_id' => $t->biz, 'numero' => "FDN-{$venda}-{$parcela}", 'tipo' => 'receber', 'status' => $status,
        'valor_total' => $valor, 'valor_aberto' => $valor, 'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => $vence,
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $venda, 'parcela_numero' => $parcela, 'parcela_total' => 2,
        'created_by' => EstoqueFixture::userId($t->biz), 'created_at' => now(), 'updated_at' => now()]);
}

function fdnNota(Transaction $venda, string $modelo = '55'): SimpleXMLElement
{
    $svc = new class(\Mockery::mock(CertificadoService::class)) extends NfeService
    {
        public string $xml = '';

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->xml = $this->previaXml($businessId, ['emit' => ['uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181',
                'razao_social' => 'EMPRESA DE TESTE LTDA', 'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => 1, 'logradouro' => 'RUA B', 'numero_end' => '1',
                'bairro' => 'CENTRO', 'cep' => '88701000', 'ambiente' => 2]] + $dadosNfe);

            return new NfeEmissao();
        }
    };
    $svc->emitirParaTransaction($venda, $modelo);
    $dom = new DOMDocument();
    $dom->loadXML($svc->xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_009_V4/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature') && ! str_contains($e, 'infNFeSupl')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $svc->xml))->infNFe;
}

it('UC-FNFE-105 · a NF-e leva a fatura e as parcelas do que ficou a prazo, com os vencimentos do Financeiro', function () {
    FuncoesDoFiscal::definir($this->biz, ['parcelas']);
    $d = fn (int $n) => now()->addDays($n)->toDateString();
    // 100,00 com 40,00 de entrada: 60,00 em duas parcelas. A cancelada não conta.
    $venda = fdnVenda($this, [], 40);
    fdnTitulo($this, $venda->id, 2, $d(60), 30);
    fdnTitulo($this, $venda->id, 1, $d(30), 30);
    fdnTitulo($this, $venda->id, 3, $d(90), 30, 'cancelado');
    $c = fdnNota($venda)->cobr;
    expect((string) $c->fat->vLiq)->toBe('60.00')
        ->and(array_map(fn ($x) => "{$x->nDup} {$x->dVenc} {$x->vDup}", iterator_to_array($c->dup, false)))->toBe(["001 {$d(30)} 30.00", "002 {$d(60)} 30.00"]);

    // Sem parcela no Financeiro vale o prazo da venda; o que não fecha com o a prazo também cai nele.
    $c = fdnNota(fdnVenda($this, ['pay_term_number' => 15, 'pay_term_type' => 'days'], 40))->cobr;
    expect((string) $c->dup->dVenc)->toBe($d(15))->and((string) $c->dup->vDup)->toBe('60.00');

    // Venda paga não tem fatura.
    expect(isset(fdnNota(fdnVenda($this, [], 100))->cobr))->toBeFalse();
});

it('UC-FNFE-106 · a observação da venda vai na nota, sem a formatação da tela', function () {
    FuncoesDoFiscal::definir($this->biz, ['observacao']);
    $n = fdnNota(fdnVenda($this, ['additional_notes' => '<p>Entregar pela <b>manhã</b></p>'], 100), '65');
    expect((string) $n->infAdic->infCpl)->toContain('Entregar pela manhã')->not->toContain('<p>');
});

it('UC-FNFE-107 · a nota ao consumidor mostra o valor aproximado dos tributos', function () {
    FuncoesDoFiscal::definir($this->biz, ['tributos'], ['tributos_pct' => 13.45]);
    $n = fdnNota(fdnVenda($this, [], 100), '65');
    // À mão: 100,00 x 13,45% = 13,45.
    expect((string) $n->det->imposto->vTotTrib)->toBe('13.45')
        ->and((string) $n->total->ICMSTot->vTotTrib)->toBe('13.45')
        ->and((string) $n->infAdic->infCpl)->toContain('13,45 (13,45%), Lei 12.741/2012');

    // Sem percentual e sem imposto calculado na nota não se inventa valor.
    FuncoesDoFiscal::definir($this->biz, ['tributos'], ['tributos_pct' => 0]);
    expect((string) fdnNota(fdnVenda($this, [], 100), '65')->infAdic->infCpl)->not->toContain('tributos');

    // Regime normal: soma do imposto da própria nota (17,00 + 0,65 + 3,00 = 20,65). Contribuinte não leva.
    $dados = ['modelo' => '55', 'dest' => ['ind_ie_dest' => '9'], 'pag' => [], 'dets' => [['vprod' => 100.0, 'vdesc' => 0, 'icms' => ['vicms' => 17.0],
        'pis' => ['vpis' => 0.65], 'cofins' => ['vcofins' => 3.0]]]];
    expect(ComplementosDaNota::aplicar($dados, (object) ['business_id' => $this->biz, 'id' => 1])['dets'][0]['vtottrib'])->toBe(20.65);
    $dados['dest']['ind_ie_dest'] = '1';
    expect(ComplementosDaNota::aplicar($dados, (object) ['business_id' => $this->biz, 'id' => 1]))->toBe($dados);
});

it('UC-FNFE-108 · o pedido do cliente vai em cada item, do campo que a empresa escolheu', function () {
    FuncoesDoFiscal::definir($this->biz, ['pedido'], ['pedido_campo' => 'custom_field_2']);
    expect((string) fdnNota(fdnVenda($this, ['ref_no' => 'INTERNO', 'custom_field_2' => 'PC-2026-000123456789'], 100))->det->prod->xPed)->toBe('PC-2026-0001234');
});

it('UC-FNFE-109 · os autorizados baixam o XML, e quem já é parte da nota não se repete', function () {
    FuncoesDoFiscal::definir($this->biz, ['autorizados'], ['autorizados' => ['99.888.777/0001-99', '11.222.333/0001-81', '123.456.789-09']]); // pii-allowlist (documento fictício)
    $a = fdnNota(fdnVenda($this, [], 100))->autXML;
    expect(array_map(fn ($x) => (string) ($x->CNPJ ?: $x->CPF), iterator_to_array($a, false)))->toBe(['99888777000199', '12345678909']);
    expect(fn () => FuncoesDoFiscal::definir($this->biz, [], ['autorizados' => ['123']]))->toThrow(InvalidArgumentException::class);
});

it('UC-FNFE-105 · com tudo desligado a nota não muda, e as outras configurações da empresa ficam', function () {
    $venda = fdnVenda($this, ['additional_notes' => 'Obs', 'ref_no' => 'PC-1', 'pay_term_number' => 10, 'pay_term_type' => 'days'], 40);
    $n = fdnNota($venda);
    expect(isset($n->cobr) || isset($n->autXML) || isset($n->det->prod->xPed) || isset($n->det->imposto->vTotTrib))->toBeFalse()
        ->and((string) $n->infAdic->infCpl)->toBe("Venda PDV #{$venda->id}.");

    $this->artisan('fiscal:funcoes', ['empresa' => $this->biz, '--ligar' => ['parcelas', 'carta']])->assertSuccessful();
    $this->artisan('fiscal:funcoes', ['empresa' => $this->biz, '--desligar' => ['carta']])->assertSuccessful();
    expect(FuncoesDoFiscal::ligadas($this->biz))->toBe(['parcelas'])
        ->and(FuncoesDoFiscal::ligadas((int) $this->seededSupportClientTenant()->id))->toBe([])
        ->and(json_decode((string) DB::table('business')->where('id', $this->biz)->value('common_settings'), true)['outra_chave'])->toBe('fica');
    $this->artisan('fiscal:funcoes', ['empresa' => $this->biz, '--ligar' => ['inventada']])->assertFailed();
});

it('UC-FNFE-110 · a carta de correção avisa o que não pode corrigir, e quem confirma segue', function () {
    expect(AvisosDaCarta::de('Correção do nome da transportadora e da placa'))->toBe([])
        ->and(AvisosDaCarta::de('O valor correto do item é maior'))->toHaveCount(1)
        ->and(AvisosDaCarta::de('CNPJ do cliente e data de saída errados'))->toHaveCount(2);

    FuncoesDoFiscal::definir($this->biz, ['carta']);
    $nota = NfeEmissao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '9', 'numero' => 987001, 'status' => 'autorizada', 'cstat' => '100', 'valor_total' => 10,
        'chave_44' => str_pad('42', 44, '1'), 'emitido_em' => now()]);
    $servico = $this->mock(\Modules\NfeBrasil\Services\NfeCartaCorrecaoService::class);
    $servico->shouldReceive('proximaSequencia')->andReturn(1);
    $servico->shouldReceive('aplicar')->once()->andReturn((new \Modules\NfeBrasil\Models\NfeEvento())->forceFill(['id' => 1, 'cstat_evento' => '135']));
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.acoes']))
        ->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $url = "/fiscal/acoes/nfe/{$nota->id}/cce";
    $texto = 'O valor correto do item é maior';
    $this->post($url, ['texto_correcao' => $texto])->assertSessionHasErrors('ciente');
    $this->post($url, ['texto_correcao' => $texto, 'ciente' => true])->assertSessionHasNoErrors();
});

it('UC-FCFG-24 · a tela liga as funções só na empresa da sessão, com permissão', function () {
    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $dados = ['ligadas' => ['parcelas', 'autorizados'], 'tributos_pct' => '', 'pedido_campo' => 'ref_no', 'autorizados' => '99.888.777/0001-99, 123.456.789-09']; // pii-allowlist (documento fictício)
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access']))->withSession($sessao)->post('/fiscal/config/funcoes', $dados)->assertStatus(403);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.config.edit']))->withSession($sessao);
    $this->post('/fiscal/config/funcoes', $dados)->assertSessionHasNoErrors();
    expect(FuncoesDoFiscal::ligadas($this->biz))->toBe(['parcelas', 'autorizados'])
        ->and(FuncoesDoFiscal::ajustes($this->biz)['autorizados'])->toBe(['99888777000199', '12345678909']);
    $this->post('/fiscal/config/funcoes', ['ligadas' => ['inventada']])->assertSessionHasErrors();
    $this->post('/fiscal/config/funcoes', ['autorizados' => '123'] + $dados)->assertSessionHasErrors('autorizados');
});

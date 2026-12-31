<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — a empresa do Simples e do MEI vende por NF-e para pessoa física de outro estado.

use App\Contact;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Exceptions\AliquotaInternaNaoCadastradaException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\RecurringBilling\Models\Invoice;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A venda é gravada na empresa fictícia 98 e passa pela emissão real até o XML, conferido no esquema
 * oficial. O último passo (assinar e enviar) é trocado por um dublê: nada vai à SEFAZ.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a venda e a configuração fiscal vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->loc = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    DB::table('business_locations')->where('id', $this->loc)->update(['state' => 'SC']);
    foreach (['nfe_icms_uf', 'nfe_fiscal_rules', 'nfe_operacoes_fiscais'] as $tabela) {
        DB::table($tabela)->where('business_id', $this->biz)->delete();
    }
});

/** @param array<string,mixed> $tributacao */
function nsoRegime(object $t, string $regime, array $tributacao): void
{
    DB::table('nfe_business_configs')->where('business_id', $t->biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $t->biz, 'regime' => $regime, 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode($tributacao + ['ncm_default' => '49111090', 'cfop' => '5102']),
    ]);
    DB::table('business')->where('id', $t->biz)->update(['regime' => $regime === 'lucro_presumido' ? 3 : 1]);
}

function nsoTabela(object $t, bool $cobraDoSimples = false): void
{
    foreach ([['SC', 0.17, false], ['PR', 0.195, $cobraDoSimples]] as [$uf, $interna, $cobra]) {
        DB::table('nfe_icms_uf')->insert(['business_id' => $t->biz, 'uf_origem' => 'SC', 'uf_destino' => $uf, 'aliquota_interna' => $interna,
            'aliquota_interestadual' => $uf === 'SC' ? null : 0.12, 'fcp' => 0, 'cobra_difal_simples' => $cobra,
            'created_at' => now(), 'updated_at' => now()]);
    }
}

/** Venda de 1.000,00 a um cliente da UF. Com `ie`, é contribuinte. */
function nsoVenda(object $t, string $uf, ?string $ie = null, ?string $origem = null): Transaction
{
    DB::table('contacts')->where('business_id', $t->biz)->whereIn('tax_number', ['529.982.247-25', '11.222.333/0001-81'])->delete(); // pii-allowlist (documentos fictícios)
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $t->biz, 'created_by' => EstoqueFixture::userId($t->biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'is_default' => 0, 'tax_number' => $ie === null ? '529.982.247-25' : '11.222.333/0001-81', // pii-allowlist (documentos fictícios)
        'inscricao_estadual' => $ie, 'state' => $uf, 'city' => $uf === 'SC' ? 'Tubarao' : 'Curitiba',
        'city_code' => $uf === 'SC' ? '4218707' : '4106902', 'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro',
        'zip_code' => $uf === 'SC' ? '88701000' : '80010000', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $p = EstoqueFixture::singleProduct($t->biz, false);
    if ($origem !== null) {
        DB::table('products')->where('id', $p->productId)->update(['origem_mercadoria' => $origem]);
    }
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'location_id' => $t->loc, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'contact_id' => $cliente, 'invoice_no' => 'NSO-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => 1000,
        'final_total' => 1000, 'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => 1000, 'unit_price_inc_tax' => 1000, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return Transaction::findOrFail($id);
}

/** Emite de verdade até o XML e devolve [infNFe, erros do esquema oficial]. */
function nsoNota(Transaction|Invoice $venda, int $crt, string $modelo = '55'): array
{
    $svc = new class(\Mockery::mock(CertificadoService::class)) extends NfeService
    {
        public string $xml = '';

        public int $crt = 1;

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->xml = $this->previaXml($businessId, ['emit' => [
                'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA',
                'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => $this->crt, 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO',
                'cep' => '88701000', 'ambiente' => 2,
            ]] + $dadosNfe);

            return new NfeEmissao();
        }
    };
    $svc->crt = $crt;
    $venda instanceof Invoice ? $svc->emitirParaInvoice($venda) : $svc->emitirParaTransaction($venda, $modelo, false);
    $dom = new DOMDocument();
    $dom->loadXML($svc->xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_009_V4/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()),
        fn ($e) => ! str_contains($e, 'Signature') && ! str_contains($e, 'infNFeSupl')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);

    return [simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $svc->xml))->infNFe, $erros];
}

/** NF-e da cobrança recorrente: 1.000,00 da fatura, até o XML conferido no esquema oficial. */
function nsoFatura(object $t, string $uf, int $crt, ?string $ie = null): array
{
    $venda = nsoVenda($t, $uf, $ie);
    $fatura = new Invoice();
    $fatura->forceFill(['id' => 990000 + (int) $venda->id, 'business_id' => $t->biz, 'numero_documento' => 'NSO-FAT', 'valor' => 1000.0, 'status' => 'paid']);
    $fatura->setRelation('contact', Contact::findOrFail($venda->contact_id));

    return nsoNota($fatura, $crt);
}

it('UC-FNFE-136 · empresa do Simples e do MEI emite para pessoa física de outro estado, sem DIFAL', function (string $regime, int $crt, bool $comTabela, string $cfop) {
    nsoRegime($this, $regime, ['csosn' => '102']);
    if ($comTabela) {
        nsoTabela($this);
    }

    [$nota, $erros] = nsoNota(nsoVenda($this, 'PR'), $crt);

    expect($erros)->toBe([])
        ->and((string) $nota->emit->CRT)->toBe((string) $crt)
        ->and((string) $nota->ide->idDest)->toBe('2')
        ->and((string) $nota->dest->indIEDest)->toBe('9')
        ->and((string) $nota->det->prod->CFOP)->toBe($cfop)
        ->and(isset($nota->det->imposto->ICMSUFDest))->toBeFalse()
        ->and((float) $nota->total->ICMSTot->vICMSUFDest)->toBe(0.0)
        ->and((string) $nota->total->ICMSTot->vNF)->toBe('1000.00');
})->with([
    'Simples, com a tabela do estado' => ['simples', 1, true, '6108'],
    'Simples, sem a tabela' => ['simples', 1, false, '6108'],
    'MEI, com a tabela' => ['mei', 4, true, '6102'],
    'MEI, sem a tabela' => ['mei', 4, false, '6102'],
]);

it('UC-FNFE-136 · o CFOP escolhido na regra do produto ou na operação nunca é trocado', function (string $onde) {
    nsoRegime($this, 'simples', ['csosn' => '102']);
    $onde === 'regra'
        ? DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->biz, 'ncm' => '49111090', 'uf_origem' => 'SC', 'uf_destino' => null, 'cfop' => '5102',
            'csosn' => '102', 'aliquota_icms' => 0, 'aliquota_pis' => 0, 'aliquota_cofins' => 0, 'aliquota_ipi' => 0, 'created_at' => now(), 'updated_at' => now()])
        : DB::table('nfe_operacoes_fiscais')->insert(['business_id' => $this->biz, 'slug' => 'venda-nso', 'nome' => 'Venda', 'cfop' => '5102', 'padrao' => true,
            'ativa' => 1, 'created_at' => now(), 'updated_at' => now()]);

    [$nota] = nsoNota(nsoVenda($this, 'PR'), 1);
    expect((string) $nota->det->prod->CFOP)->toBe('5102');
})->with(['regra', 'operacao']);

it('UC-FNFE-137 · estado marcado como cobrador do Simples leva o DIFAL com a interestadual do Senado', function (string $origem, string $inter, string $difal) {
    nsoRegime($this, 'simples', ['csosn' => '102']);
    nsoTabela($this, cobraDoSimples: true);

    [$nota, $erros] = nsoNota(nsoVenda($this, 'PR', origem: $origem), 1);

    // Conta à mão: 1.000,00 × (19,5% − 12%) = 75,00; importado, 1.000,00 × (19,5% − 4%) = 155,00.
    expect($erros)->toBe([])
        ->and((string) $nota->det->imposto->ICMSUFDest->pICMSInter)->toBe($inter)
        ->and((string) $nota->det->imposto->ICMSUFDest->pICMSUFDest)->toBe('19.5000')
        ->and((string) $nota->det->imposto->ICMSUFDest->vICMSUFDest)->toBe($difal)
        ->and((string) $nota->total->ICMSTot->vICMSUFDest)->toBe($difal)
        ->and((string) $nota->total->ICMSTot->vNF)->toBe('1000.00');
})->with(['nacional' => ['0', '12.00', '75.00'], 'importado' => ['1', '4.00', '155.00']]);

it('UC-FNFE-136 · a venda para outro estado leva o CFOP interestadual par do cadastrado', function () {
    nsoRegime($this, 'simples', ['csosn' => '102']);
    [$contribuinte, $erros] = nsoNota(nsoVenda($this, 'PR', ie: '9012345678'), 1);
    expect($erros)->toBe([])
        ->and((string) $contribuinte->det->prod->CFOP)->toBe('6102')
        ->and(isset($contribuinte->det->imposto->ICMSUFDest))->toBeFalse();

    // Dentro do estado e na NFC-e, o CFOP cadastrado sai como está.
    [$dentro] = nsoNota(nsoVenda($this, 'SC'), 1);
    [$nfce] = nsoNota(nsoVenda($this, 'PR'), 1, '65');
    expect((string) $dentro->det->prod->CFOP)->toBe('5102')
        ->and((string) $dentro->ide->idDest)->toBe('1')
        ->and((string) $nfce->det->prod->CFOP)->toBe('5102')
        ->and((string) $nfce->ide->idDest)->toBe('1');

    // Produção própria tem o par dela; ST, transferência, remessa e devolução ficam como estão.
    $fora = fn (string $cfop, ?bool $contribuinte) => NfeService::cfopDaVendaParaFora($cfop, 'SC', 'PR', $contribuinte);
    expect($fora('5101', false))->toBe('6107')->and($fora('5101', true))->toBe('6101')
        ->and(NfeService::cfopDaVendaParaFora('5102', 'SC', 'EX', false))->toBe('5102')
        ->and(NfeService::cfopDaVendaParaFora('5102', 'SC', 'PR', false, 4))->toBe('6102');
    foreach (['5401', '5403', '5405', '5152', '5915', '5910', '5202', '1202', '6102'] as $igual) {
        expect($fora($igual, false))->toBe($igual)->and($fora($igual, true))->toBe($igual);
    }
});

it('UC-FNFE-137 · o regime normal segue com o DIFAL e, sem a tabela, a nota é recusada com a saída', function () {
    nsoRegime($this, 'lucro_presumido', ['cst' => '00', 'aliquota_icms' => 0.12]);
    expect(fn () => nsoNota(nsoVenda($this, 'PR'), 3))->toThrow(AliquotaInternaNaoCadastradaException::class);

    nsoTabela($this);
    [$nota, $erros] = nsoNota(nsoVenda($this, 'PR'), 3);
    expect($erros)->toBe([])
        ->and((string) $nota->det->imposto->ICMSUFDest->pICMSInter)->toBe('12.00')
        ->and((string) $nota->total->ICMSTot->vICMSUFDest)->toBe('75.00');
});

it('UC-FNFE-138 · item isento ou não tributado para pessoa física de outro estado sai sem o grupo do DIFAL', function (string $regime, int $crt, array $tributacao, bool $cobra) {
    nsoRegime($this, $regime, $tributacao);
    nsoTabela($this, cobraDoSimples: $cobra);

    [$nota, $erros] = nsoNota(nsoVenda($this, 'PR'), $crt);
    expect($erros)->toBe([])
        ->and(isset($nota->det->imposto->ICMSUFDest))->toBeFalse()
        ->and((float) $nota->total->ICMSTot->vICMSUFDest)->toBe(0.0)
        ->and((string) $nota->total->ICMSTot->vNF)->toBe('1000.00');
})->with([
    'regime normal, isento' => ['lucro_presumido', 3, ['cst' => '40'], false],
    'regime normal, não tributado' => ['lucro_presumido', 3, ['cst' => '41'], false],
    'Simples não tributado, estado que cobra' => ['simples', 1, ['csosn' => '400'], true],
]);

it('UC-FNFE-139 · acima do sublimite a nota leva CST, com a base e o imposto, e só com CSOSN sai como antes', function () {
    nsoRegime($this, 'simples', ['csosn' => '102']);
    nsoTabela($this);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    foreach ([nsoNota(nsoVenda($this, 'SC'), 2), nsoFatura($this, 'SC', 2)] as [$soCsosn, $erros]) {
        expect($erros)->toBe([])->and((string) $soCsosn->det->imposto->ICMS->ICMSSN102->CSOSN)->toBe('102');
    }

    nsoRegime($this, 'simples', ['csosn' => '102', 'cst' => '00', 'aliquota_icms' => 0.17]);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    [$nota, $erros] = nsoNota(nsoVenda($this, 'SC'), 2);
    expect($erros)->toBe([])
        ->and((string) $nota->emit->CRT)->toBe('2')
        ->and((string) $nota->det->imposto->ICMS->ICMS00->vBC)->toBe('1000.00')
        ->and((string) $nota->total->ICMSTot->vBC)->toBe('1000.00')
        ->and((string) $nota->det->imposto->ICMS->ICMS00->vICMS)->toBe('170.00')
        ->and((string) $nota->total->ICMSTot->vICMS)->toBe('170.00');
    [$fatura, $erros] = nsoFatura($this, 'SC', 2);
    expect($erros)->toBe([])->and((string) $fatura->det->imposto->ICMS->ICMS00->vBC)->toBe('1000.00')
        ->and((string) $fatura->det->imposto->ICMS->ICMS00->vICMS)->toBe('170.00');

    // Para pessoa física do PR: 1.000,00 × 12% = 120,00 de ICMS e 1.000,00 × (19,5% − 12%) = 75,00 de DIFAL.
    nsoRegime($this, 'simples', ['csosn' => '102', 'cst' => '00', 'aliquota_icms' => 0.12]);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    [$nota, $erros] = nsoNota(nsoVenda($this, 'PR'), 2);
    expect($erros)->toBe([])
        ->and((string) $nota->det->prod->CFOP)->toBe('6108')
        ->and((string) $nota->det->imposto->ICMS->ICMS00->vBC)->toBe('1000.00')
        ->and((string) $nota->total->ICMSTot->vICMS)->toBe('120.00')
        ->and((string) $nota->total->ICMSTot->vICMSUFDest)->toBe('75.00')
        ->and((string) $nota->total->ICMSTot->vNF)->toBe('1000.00');
});

it('UC-FNFE-147 · a regra marcada para o CRT 2 vale também na nota da cobrança recorrente', function () {
    nsoRegime($this, 'simples', ['cst' => '00', 'aliquota_icms' => 0.17]);
    nsoTabela($this);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->biz, 'ncm' => '49111090', 'uf_origem' => 'SC', 'uf_destino' => null, 'crt' => 2, 'cfop' => '5102', 'cst' => '41',
        'aliquota_icms' => 0, 'aliquota_pis' => 0, 'aliquota_cofins' => 0, 'aliquota_ipi' => 0, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([nsoNota(nsoVenda($this, 'SC'), 2), nsoFatura($this, 'SC', 2)] as [$nota, $erros]) {
        expect($erros)->toBe([])->and((string) $nota->det->imposto->ICMS->ICMS40->CST)->toBe('41');
    }
});

it('UC-FNFE-140 · a nota da cobrança recorrente para outro estado segue a conta da venda', function (string $regime, int $crt, array $tributacao, string $cfop, ?string $difal) {
    nsoRegime($this, $regime, $tributacao);
    nsoTabela($this);

    [$nota, $erros] = nsoFatura($this, 'PR', $crt);
    expect($erros)->toBe([])
        ->and((string) $nota->ide->idDest)->toBe('2')
        ->and((string) $nota->det->prod->CFOP)->toBe($cfop)
        ->and((string) $nota->total->ICMSTot->vNF)->toBe('1000.00');
    $difal === null
        ? expect(isset($nota->det->imposto->ICMSUFDest))->toBeFalse()
        : expect((string) $nota->total->ICMSTot->vICMSUFDest)->toBe($difal);

    // Contribuinte de outro estado: 6102 e sem DIFAL. Dentro do estado, a nota de sempre.
    [$contribuinte] = nsoFatura($this, 'PR', $crt, '9012345678');
    [$dentro] = nsoFatura($this, 'SC', $crt);
    expect((string) $contribuinte->det->prod->CFOP)->toBe('6102')
        ->and((string) $contribuinte->dest->indIEDest)->toBe('1')
        ->and(isset($contribuinte->det->imposto->ICMSUFDest))->toBeFalse()
        ->and((string) $dentro->det->prod->CFOP)->toBe('5102')
        ->and((string) $dentro->dest->indIEDest)->toBe('9');
})->with([
    'Simples' => ['simples', 1, ['csosn' => '102'], '6108', null],
    'MEI' => ['mei', 4, ['csosn' => '102'], '6102', null],
    'regime normal' => ['lucro_presumido', 3, ['cst' => '00', 'aliquota_icms' => 0.12], '6108', '75.00'],
]);

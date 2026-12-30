<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * FAILING-FIRST: editar uma compra que veio da nota do fornecedor, sem mudar nada, não pode mexer no custo do cadastro.
 *
 * Hipótese (lida no código antes de escrever): `ProductUtil::createOrUpdatePurchaseLines` protege o custo do cadastro
 * por dois campos, `bonificacao` e `custo_do_cadastro`, que só a criação pela nota manda. `Purchase/Edit.tsx` não os
 * manda e `EdicaoDaCompra` não os recompõe, então a edição trata o item como compra comum.
 *
 * Contrato: UC-EST-53 (bonificação não zera o custo do cadastro), UC-EST-89 (o custo vai ao cadastro ao receber, por
 * Situação ou por Editar) e US-COM-003 (o custo leva o IPI e o ST do item). O caso por Situação é o controle: se ele
 * também falhar, o defeito é do preparo, não do código.
 *
 * Confirmada em 2026-12-30 (lane Estoque, job 163569344489): os 4 casos por Editar falham e o controle passa. Por
 * isso o arquivo está em `.github/estoque-pest-quarantine.list`, de onde sai no PR do conserto.
 *
 * Eixo VALOR (Tier 0): o teste prova, e o conserto é decisão [W]. Empresa 98; CNPJ, chave e nomes são fictícios.
 *
 * @covers-us US-COM-003
 * @see app/Utils/ProductUtil.php::createOrUpdatePurchaseLines
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    Storage::fake(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
    DB::table('business')->where('id', S::BIZ)->update(['cnpj' => '44555666000172', 'tax_number_1' => null]); # pii-allowlist: CNPJ fictício de fixture
    DB::table('nfe_certificados')->where('business_id', S::BIZ)->update(['ativo' => false]);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'compra_pela_nota', true);
    S::entrar($this, [
        'purchase.view', 'purchase.create', 'purchase.update', 'supplier.create', 'product.create', 'superadmin', 'view_purchase_price', 'edit_purchase_price',
    ], null, ['enable_editing_product_from_purchase' => 1]);
});

/**
 * Lança pela rota da nota: 10 tintas a 20,00 com IPI de 2,00 cada (custo 22,00) e 2 de bonificação.
 * No cadastro, antes da compra, a tinta custa 15,00 e o brinde 7,00.
 *
 * @return array{0: object, 1: EstoqueProduto, 2: EstoqueProduto, 3: int}
 */
function custoNotaLancar(object $t, string $situacao): array
{
    $local = S::local();
    $fornecedor = S::fornecedor();
    DB::table('contacts')->where('id', $fornecedor)->update(['tax_number' => '11.222.333/0001-81']); # pii-allowlist: CNPJ fictício
    [$tinta, $brinde] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
    foreach ([[$tinta, 15], [$brinde, 7]] as [$p, $custo]) {
        DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => $custo, 'dpp_inc_tax' => $custo]);
    }

    $item = fn (string $codigo, string $qtd, string $valor, string $cfop, string $ipi = ''): string => "<prod><cProd>{$codigo}</cProd><cEAN>SEM GTIN</cEAN><xProd>Tinta {$codigo}</xProd><NCM>39219019</NCM><CFOP>{$cfop}</CFOP>"
        ."<uCom>UN</uCom><qCom>{$qtd}</qCom><vUnCom>1</vUnCom><vProd>{$valor}</vProd><indTot>1</indTot></prod><imposto><ICMS><ICMS10><orig>0</orig><CST>10</CST><vICMS>18.00</vICMS></ICMS10></ICMS>{$ipi}</imposto>";
    $chave = '42261211222333000181550010000012341'.str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT);
    $xml = '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe'.$chave.'" versao="4.00">'
        .'<ide><serie>1</serie><nNF>1234</nNF><dhEmi>2026-12-20T10:00:00-03:00</dhEmi></ide>'
        .'<emit><CNPJ>11222333000181</CNPJ><xNome>Tintas Ficticias Ltda</xNome></emit><dest><CNPJ>44555666000172</CNPJ></dest>' # pii-allowlist: CNPJ fictício de fixture
        .'<det nItem="1">'.$item('A', '10.0000', '200.00', '5102', '<IPI><IPITrib><vIPI>20.00</vIPI></IPITrib></IPI>').'</det>'
        .'<det nItem="2">'.$item('B', '2.0000', '40.00', '5910').'</det>'
        .'<total><ICMSTot><vNF>260.00</vNF></ICMSTot></total></infNFe></NFe><protNFe><infProt><nProt>142260000012345</nProt></infProt></protNFe></nfeProc>';

    $nota = $t->post('/compras/notas', ['xml' => UploadedFile::fake()->createWithContent('nota.xml', $xml)], ['Accept' => 'application/json'])->assertOk()->json('nota');
    foreach ([$tinta, $brinde] as $i => $p) {
        $nota = $t->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => $i, 'variation_id' => $p->variationId(), 'fator' => '1'])->assertOk()->json('nota');
    }
    $linhas = array_map(function (array $l): array {
        foreach (['quantity', 'pp_without_discount', 'discount_percent', 'item_tax', 'purchase_price', 'purchase_price_inc_tax'] as $campo) {
            $l[$campo] = number_format((float) $l[$campo], 4, ',', '');
        }

        return ['purchase_line_tax_id' => '', 'bonificacao' => $l['bonificacao'] ? '1' : '0'] + $l;
    }, $nota['linhas']);
    $compra = S::comprar($t, $local, $nota['fornecedor']['id'], $linhas, number_format($nota['valor_a_pagar'], 2, ',', ''), [
        'nota_id' => $nota['id'], 'purchase_order_ids' => $nota['pedidos'], 'status' => $situacao,
    ]);
    // O preparo está certo: compra da nota, com o total dela (o brinde fica fora da conta).
    expect((float) $compra->final_total)->toBe(220.0)->and(strlen((string) $compra->chave_entrada))->toBe(44);

    return [$compra, $tinta, $brinde, $local];
}

/** Abre a edição e salva o que a tela recebeu, como recebida, com os campos que `Purchase/Edit.tsx` manda. */
function custoNotaEditarSemMexer(object $t, int $compra): void
{
    $m = public_path('build-inertia/manifest.json');
    $c = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1'])
        ->get("/purchases/{$compra}/edit")->assertOk()->json('props.purchase');
    $texto = fn ($v): string => rtrim(rtrim(number_format((float) $v, 12, ',', ''), '0'), ',');

    $corpo = ['_method' => 'PUT', 'status' => 'received', 'tax_id' => $c['tax_id'] ?? ''];
    foreach (['ref_no', 'contact_id', 'transaction_date', 'location_id', 'discount_type', 'additional_notes', 'exchange_rate'] as $campo) {
        $corpo[$campo] = (string) ($c[$campo] ?? '');
    }
    foreach (['discount_amount', 'tax_amount', 'shipping_charges', 'total_before_tax', 'final_total'] as $campo) {
        $corpo[$campo] = $texto($c[$campo]);
    }
    $corpo['purchases'] = array_map(function (array $l) use ($texto): array {
        $item = ['purchase_line_id' => $l['id'], 'purchase_line_tax_id' => $l['tax_id'] ?? '', 'product_unit_id' => $l['product_unit_id'] ?? '', 'sub_unit_id' => $l['sub_unit_id'] ?? ''];
        foreach (['product_id', 'variation_id'] as $campo) {
            $item[$campo] = $l[$campo];
        }
        foreach (['quantity', 'pp_without_discount', 'discount_percent', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'] as $campo) {
            $item[$campo] = $texto($l[$campo]);
        }

        return $item;
    }, $c['purchase_lines']);

    $t->flushHeaders()->post("/purchases/{$compra}", $corpo)->assertRedirect('/purchases');
    expect(session('status.success'))->toBe(1, 'não salvou: '.json_encode(session('status')));
}

function custoNotaCadastro(EstoqueProduto $p): float
{
    return round((float) DB::table('variations')->where('id', $p->variationId())->value('default_purchase_price'), 4);
}

it('UC-EST-53 · editar a compra da nota sem mexer não zera o custo do cadastro da bonificação', function (string $situacao) {
    [$compra, , $brinde, $local] = custoNotaLancar($this, $situacao);
    expect(custoNotaCadastro($brinde))->toBe(7.0);

    custoNotaEditarSemMexer($this, (int) $compra->id);

    expect(S::saldo($brinde, $local))->toBe(2.0)->and(custoNotaCadastro($brinde))->toBe(7.0);
})->with(['já recebida' => ['received'], 'recebida ao editar' => ['pending']]);

it('UC-EST-89 · editar a compra da nota sem mexer deixa no cadastro o custo com o IPI do item', function (string $situacao, float $antes) {
    [$compra, $tinta, , $local] = custoNotaLancar($this, $situacao);
    expect(custoNotaCadastro($tinta))->toBe($antes);

    custoNotaEditarSemMexer($this, (int) $compra->id);

    // À mão: (200,00 + 20,00 de IPI) ÷ 10 = 22,00.
    expect(S::saldo($tinta, $local))->toBe(10.0)->and(custoNotaCadastro($tinta))->toBe(22.0);
})->with(['já recebida' => ['received', 22.0], 'recebida ao editar' => ['pending', 15.0]]);

it('UC-EST-89 · controle: receber a compra da nota pela Situação leva o IPI ao cadastro e não zera a bonificação', function () {
    [$compra, $tinta, $brinde] = custoNotaLancar($this, 'pending');

    $this->postJson('/purchases/update-status', ['purchase_id' => $compra->id, 'status' => 'received'])->assertOk()->assertJson(['success' => 1]);

    expect(custoNotaCadastro($tinta))->toBe(22.0)->and(custoNotaCadastro($brinde))->toBe(7.0);
});

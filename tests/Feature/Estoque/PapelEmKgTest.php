<?php

declare(strict_types=1);

use App\Services\Suprimentos\PapelEmKg;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Papel comprado em kg e gasto em folha (UC-SUPRI-140 a 142). 950,4 kg de 150 g/m² em 66 × 96: cada folha pesa 0,09504 kg, são
 * 10.000 folhas; 4.300 gastas e 5.700 em estoque.
 *
 * @covers-us US-ESTOQUE-040
 */
uses(DatabaseTransactions::class);

const PAPEL_MEDIDA = ['gramatura' => 150, 'largura' => 66, 'altura' => 96];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['purchase.view', 'purchase.create', 'product.view', 'product.update', 'manufacturing.access_production', 'superadmin']);
    $this->local = S::local();
    $this->papel = EstoqueFixture::singleProduct(S::BIZ);
});

function papelCadastrar(object $t): int
{
    Painel::ligar(PapelEmKg::REGRA);
    Painel::gravar($t, 'fabricacao/papeis', ['papel' => $t->papel->variationId()] + PAPEL_MEDIDA)->assertOk();

    return (int) DB::table('estoque_papeis')->where('business_id', S::BIZ)->where('variation_id', $t->papel->variationId())->value('id');
}

/** [quantidade, custo] gravados na linha da compra. */
function papelLinha(EstoqueProduto $p): array
{
    $l = DB::table('purchase_lines')->where('variation_id', $p->variationId())->orderByDesc('id')->first();

    return [(float) $l->quantity, round((float) $l->purchase_price_inc_tax, 6)];
}

it('UC-SUPRI-140 · 950,4 kg viram 10.000 folhas, e o gasto mais o que resta fecham com o valor pago', function () {
    papelCadastrar($this);
    Painel::ligar('custo_pelo_lote_consumido', 'andamento_da_ordem');
    S::comprar($this, $this->local, S::fornecedor(), [S::item($this->papel, '950,4', '8', ['em_kg' => '1'])], '7603,20');

    // Dois caminhos: 950,4 ÷ 0,09504 folhas; e 7.603,20 ÷ 10.000 = 8 × 0,09504 por folha.
    expect(papelLinha($this->papel))->toBe([10000.0, 0.76032])->and(S::saldo($this->papel, $this->local))->toBe(10000.0);

    $pronto = EstoqueFixture::singleProduct(S::BIZ);
    F::receita($pronto, [$this->papel->variationId() => 1]);
    request()->setLaravelSession(app('session.store'));
    $ordem = (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $this->local, $pronto->variationId(), 4300, 'teste', $this->quem->id)->id;
    expect(F::terminar($this, $ordem, 4300))->toMatchArray(['success' => true]);

    $gasto = round((float) DB::table('transactions')->where('id', $ordem)->value('final_total'), 2);
    $resta = round((float) DB::table('purchase_lines')->where('variation_id', $this->papel->variationId())->sum(DB::raw('(quantity - quantity_sold - quantity_adjusted - quantity_returned - mfg_quantity_used) * purchase_price_inc_tax')), 2);
    expect(S::saldo($this->papel, $this->local))->toBe(5700.0)
        ->and([$gasto, $resta])->toBe([3269.38, 4333.82])
        ->and(round($gasto + $resta, 2))->toBe(7603.20);
});

it('UC-SUPRI-140 · peso que não dá folha inteira arredonda a folha e guarda o valor pago', function () {
    papelCadastrar($this);
    S::comprar($this, $this->local, S::fornecedor(), [S::item($this->papel, '100', '8', ['em_kg' => '1'])], '800');
    [$folhas] = papelLinha($this->papel);
    $valor = (float) DB::table('purchase_lines')->where('variation_id', $this->papel->variationId())->sum(DB::raw('quantity * purchase_price_inc_tax'));
    expect($folhas)->toBe(1052.0)->and(round($valor, 2))->toBe(800.0); // 100 ÷ 0,09504 = 1.052,19
});

it('UC-SUPRI-141 · a nota do fornecedor em kg entra em folhas com o valor dela', function () {
    Storage::fake(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
    DB::table('business')->where('id', S::BIZ)->update(['cnpj' => '44555666000172', 'tax_number_1' => null]); # pii-allowlist: CNPJ fictício
    DB::table('nfe_certificados')->where('business_id', S::BIZ)->update(['ativo' => false]);
    Painel::ligar('compra_pela_nota');
    papelCadastrar($this);
    $xml = '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe42261211222333000181550010000012341'.random_int(100000000, 999999999).'" versao="4.00">'
        .'<ide><serie>1</serie><nNF>1234</nNF><dhEmi>2026-12-20T10:00:00-03:00</dhEmi></ide><emit><CNPJ>11222333000181</CNPJ><xNome>Papeis Ficticios Ltda</xNome><xFant>Papeis Ficticios</xFant><enderEmit><xLgr>Rua Um</xLgr><nro>10</nro><xBairro>Centro</xBairro><xMun>Tubarao</xMun><UF>SC</UF><CEP>88700000</CEP></enderEmit><IE>123</IE></emit><dest><CNPJ>44555666000172</CNPJ></dest>' # pii-allowlist: CNPJ fictício
        .'<det nItem="1"><prod><cProd>CO-150</cProd><cEAN>SEM GTIN</cEAN><xProd>Couche 150</xProd><NCM>48101990</NCM><CFOP>5102</CFOP><uCom>KG</uCom><qCom>950.4000</qCom><vUnCom>8</vUnCom><vProd>7603.20</vProd><indTot>1</indTot></prod>'
        .'<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><vICMS>0.00</vICMS></ICMS00></ICMS></imposto></det><total><ICMSTot><vNF>7603.20</vNF></ICMSTot></total></infNFe></NFe>'
        .'<protNFe><infProt><nProt>142260000012345</nProt></infProt></protNFe></nfeProc>';
    $nota = $this->post('/compras/notas', ['xml' => UploadedFile::fake()->createWithContent('nota.xml', $xml)], ['Accept' => 'application/json'])->assertOk()->json('nota');
    $ligar = fn (string $fator) => $this->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => 0, 'variation_id' => $this->papel->variationId(), 'fator' => $fator])->assertOk()->json('nota');

    $l = $ligar('1')['linhas'][0];
    expect([(float) $l['quantity'], (float) $l['purchase_price_inc_tax']])->toBe([10000.0, 0.76032])
        ->and(round($l['quantity'] * $l['purchase_price_inc_tax'], 2))->toBe(7603.20);
    // Desligada, a nota volta a entrar como veio: 950,4 a 8,00.
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, PapelEmKg::REGRA, null);
    $l = $ligar('1')['linhas'][0];
    expect([(float) $l['quantity'], (float) $l['purchase_price_inc_tax']])->toBe([950.4, 8.0]);
});

it('UC-SUPRI-142 · o pacote na balança mostra a gramatura errada', function () {
    $id = papelCadastrar($this);
    expect(Painel::linhas($this, 'fabricacao/papeis')[(string) $id]['conferencia'][0])->toBe('Sem pesagem');
    // 100 folhas deveriam pesar 9,504 kg.
    Painel::agir($this, 'fabricacao/papeis', $id, 'pesar', ['folhas' => 100, 'kg' => 9.6])->assertOk();
    expect(Painel::linhas($this, 'fabricacao/papeis')[(string) $id]['conferencia'])->toBe(['Confere', 'success']); // 1,01%
    Painel::agir($this, 'fabricacao/papeis', $id, 'pesar', ['folhas' => 100, 'kg' => 11.404])->assertOk();
    expect(Painel::linhas($this, 'fabricacao/papeis')[(string) $id]['conferencia'])->toBe(['19,99% mais pesado', 'destructive']); // o papel é 180 g
    // Corrigida a gramatura, a mesma pesagem confere.
    Painel::agir($this, 'fabricacao/papeis', $id, 'mudar', ['gramatura' => 180, 'largura' => 66, 'altura' => 96])->assertOk();
    expect(Painel::linhas($this, 'fabricacao/papeis')[(string) $id]['conferencia'][0])->toBe('Confere');
    // Cadastrar de novo não duplica.
    Painel::gravar($this, 'fabricacao/papeis', ['papel' => $this->papel->variationId()] + PAPEL_MEDIDA)->assertStatus(422);
    expect(DB::table('estoque_papeis')->where('variation_id', $this->papel->variationId())->count())->toBe(1);
});

it('UC-SUPRI-142 · kg nunca é gravado como folha: sem cadastro ou desligada, a compra em kg é recusada', function () {
    Painel::ligar(PapelEmKg::REGRA);
    $corpo = fn () => S::compra($this->local, S::fornecedor(), [S::item($this->papel, '950,4', '8', ['em_kg' => '1'])], '7603,20');
    $this->post('/purchases', $corpo())->assertSessionHasErrors('purchases');
    papelCadastrar($this);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, PapelEmKg::REGRA, null);
    $this->post('/purchases', $corpo())->assertSessionHasErrors('purchases');
    expect(DB::table('purchase_lines')->where('variation_id', $this->papel->variationId())->count())->toBe(0)->and(S::saldo($this->papel, $this->local))->toBe(0.0);

    // Desligada, a compra em folhas é a de sempre, o painel não existe e a tela de compra não oferece kg.
    S::comprar($this, $this->local, S::fornecedor(), [S::item($this->papel, '500', '2')], '1000');
    expect(papelLinha($this->papel))->toBe([500.0, 2.0]);
    $this->get('/suprimentos/fabricacao/papeis')->assertNotFound();
    $grade = fn () => $this->getJson('/purchases/grade-matrix?product_id='.$this->papel->productId)->assertOk()->json('papel');
    expect($grade())->toBeNull();
    Painel::ligar(PapelEmKg::REGRA);
    expect(round((float) $grade()[$this->papel->variationId()], 5))->toBe(0.09504);
    // Ligada, item sem a marca de kg continua igual.
    S::comprar($this, $this->local, S::fornecedor(), [S::item($this->papel, '500', '2')], '1000');
    expect(papelLinha($this->papel))->toBe([500.0, 2.0]);
});

it('UC-SUPRI-142 · papel de outra empresa e quem não muda produto são recusados na rota', function () {
    $id = papelCadastrar($this);
    $alheio = EstoqueFixture::singleProduct(S::VIZINHA);
    Painel::gravar($this, 'fabricacao/papeis', ['papel' => $alheio->variationId()] + PAPEL_MEDIDA)->assertStatus(422);
    $deLa = (int) DB::table('estoque_papeis')->insertGetId(['business_id' => S::VIZINHA, 'variation_id' => $alheio->variationId(), 'gramatura' => 90, 'largura_cm' => 66, 'altura_cm' => 96]);
    Painel::agir($this, 'fabricacao/papeis', $deLa, 'tirar')->assertStatus(422);
    expect(DB::table('estoque_papeis')->where('id', $deLa)->exists())->toBeTrue()
        ->and(Painel::linhas($this, 'fabricacao/papeis'))->not->toHaveKey((string) $deLa)
        ->and(app(PapelEmKg::class)->pesos(S::BIZ, [$alheio->variationId()]))->toBe([]);

    S::entrar($this, ['product.view']);
    Painel::agir($this, 'fabricacao/papeis', $id, 'tirar')->assertForbidden();
    S::entrar($this, ['purchase.view']);
    $this->get('/suprimentos/fabricacao/papeis')->assertNotFound();
    expect(DB::table('estoque_papeis')->where('id', $id)->exists())->toBeTrue();
});

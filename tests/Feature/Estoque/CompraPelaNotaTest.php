<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Compras\Services\PreencherCompraPelaNota;
use Modules\NfeBrasil\Models\NfeDfeEvento;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * US-COM-003 e US-COM-012: a nota do fornecedor (XML) vira compra pelas mesmas rotas da tela.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-007, casos UC-EST-50 a UC-EST-57. Empresa 98 (própria) e
 * 99 (vizinha); CNPJ, chave e nomes são fictícios.
 *
 * @covers-us US-COM-003
 * @covers-us US-COM-012
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

const NOTA_FORN = '11222333000181'; # pii-allowlist: CNPJ fictício de fixture
const NOTA_EMPRESA = '44555666000172'; # pii-allowlist: CNPJ fictício de fixture
const NOTA_PERMISSOES = ['purchase.view', 'purchase.create', 'purchase.update', 'supplier.create', 'product.create', 'superadmin'];
const NOTA_JSON = ['Accept' => 'application/json'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    Storage::fake(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
    DB::table('business')->where('id', S::BIZ)->update(['cnpj' => NOTA_EMPRESA, 'tax_number_1' => null]);
    DB::table('nfe_certificados')->where('business_id', S::BIZ)->update(['ativo' => false]);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'compra_pela_nota', true);
});

/** Item da nota. `valor` é o total do produto; o resto são tags que entram no lugar certo do XML. */
function notaItem(string $codigo, string $nome, string $qtd, string $valor, array $x = []): string
{
    $un = $x['un'] ?? 'UN';
    $cfop = $x['cfop'] ?? '5102';
    $ean = $x['ean'] ?? 'SEM GTIN';
    $rastro = implode('', array_map(fn ($l) => "<rastro><nLote>{$l[0]}</nLote><qLote>{$l[1]}</qLote><dFab>2026-01-10</dFab><dVal>{$l[2]}</dVal></rastro>", $x['lotes'] ?? []));
    $ipi = isset($x['ipi']) ? "<IPI><IPITrib><vIPI>{$x['ipi']}</vIPI></IPITrib></IPI>" : '';
    $st = isset($x['st']) ? "<vICMSST>{$x['st']}</vICMSST>" : '';
    $frete = isset($x['frete']) ? "<vFrete>{$x['frete']}</vFrete>" : '';
    $desc = isset($x['desc']) ? "<vDesc>{$x['desc']}</vDesc>" : '';

    return "<prod><cProd>{$codigo}</cProd><cEAN>{$ean}</cEAN><xProd>{$nome}</xProd><NCM>39219019</NCM><CFOP>{$cfop}</CFOP><uCom>{$un}</uCom><qCom>{$qtd}</qCom>"
        ."<vUnCom>1</vUnCom><vProd>{$valor}</vProd>{$frete}{$desc}<indTot>1</indTot>{$rastro}</prod>"
        ."<imposto><ICMS><ICMS10><orig>0</orig><CST>10</CST><vICMS>18.00</vICMS>{$st}</ICMS10></ICMS>{$ipi}</imposto>";
}

function notaXml(array $itens, string $total, array $vencimentos = [], ?string $chave = null, string $dest = NOTA_EMPRESA): string
{
    $chave ??= '42261211222333000181550010000012341'.str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT);
    $dets = '';
    foreach ($itens as $i => $item) {
        $dets .= '<det nItem="'.($i + 1).'">'.$item.'</det>';
    }
    $dups = implode('', array_map(fn ($v, $i) => '<dup><nDup>00'.($i + 1)."</nDup><dVenc>{$v[0]}</dVenc><vDup>{$v[1]}</vDup></dup>", $vencimentos, array_keys($vencimentos)));

    return '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe'.$chave.'" versao="4.00">'
        .'<ide><serie>1</serie><nNF>1234</nNF><dhEmi>2026-12-20T10:00:00-03:00</dhEmi></ide>'
        .'<emit><CNPJ>'.NOTA_FORN.'</CNPJ><xNome>Lonas Ficticias Ltda</xNome><xFant>Lonas Ficticias</xFant><enderEmit><xLgr>Rua Um</xLgr><nro>10</nro><xBairro>Centro</xBairro><xMun>Tubarao</xMun><UF>SC</UF><CEP>88700000</CEP><fone>4800000000</fone></enderEmit><IE>123</IE></emit>'
        .'<dest><CNPJ>'.$dest.'</CNPJ></dest>'.$dets.'<total><ICMSTot><vNF>'.$total.'</vNF></ICMSTot></total><cobr>'.$dups.'</cobr></infNFe></NFe>'
        .'<protNFe><infProt><nProt>142260000012345</nProt></infProt></protNFe></nfeProc>';
}

/** Envia o XML pela rota da tela e devolve a nota pronta. */
function notaEnviar(object $test, string $xml): array
{
    return $test->post('/compras/notas', ['xml' => UploadedFile::fake()->createWithContent('nota.xml', $xml)], NOTA_JSON)->assertOk()->json('nota');
}

function notaLigar(object $test, int $nota, int $item, EstoqueProduto $p, string $fator = '1'): array
{
    return $test->postJson("/compras/notas/{$nota}/ligar", ['item' => $item, 'variation_id' => $p->variationId(), 'fator' => $fator])->assertOk()->json('nota');
}

/** As linhas da nota como a tela as manda (número com vírgula, no formato que o servidor lê). */
function notaLinhas(array $nota): array
{
    $texto = fn ($v) => number_format((float) $v, 4, ',', '');

    return array_map(fn (array $l) => array_merge($l, array_map($texto, array_intersect_key($l, array_flip([
        'quantity', 'pp_without_discount', 'discount_percent', 'item_tax', 'purchase_price', 'purchase_price_inc_tax',
    ]))), ['purchase_line_tax_id' => '', 'bonificacao' => $l['bonificacao'] ? '1' : '0']), $nota['linhas']);
}

function notaSalvar(object $test, array $nota, int $local, ?int $fornecedor = null, array $extra = []): ?object
{
    $corpo = S::compra($local, $fornecedor ?? $nota['fornecedor']['id'], notaLinhas($nota), number_format($nota['valor_a_pagar'], 2, ',', ''), $extra + [
        'nota_id' => $nota['id'], 'purchase_order_ids' => $nota['pedidos'],
    ]);
    $test->post('/purchases', $corpo);

    return S::compraGravada($corpo['ref_no']);
}

function notaFornecedor(int $biz = S::BIZ): int
{
    $id = S::fornecedor($biz);
    DB::table('contacts')->where('id', $id)->update(['tax_number' => '11.222.333/0001-81']); # pii-allowlist: CNPJ fictício

    return $id;
}

it('UC-EST-50 · o custo do item soma frete, IPI e ICMS retido, tira o desconto, e a compra fica com o valor da nota', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    $forn = notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    // 1000 − 100 + 50 + 90 + 60 = 1100 por 10 rolos; cada rolo tem 160 m²: 1100 ÷ 1600 = 0,6875 por m².
    $nota = notaEnviar($this, notaXml([notaItem('LN-1', 'Lona 440g rolo', '10.0000', '1000.00', ['un' => 'RL', 'desc' => '100.00', 'frete' => '50.00', 'ipi' => '90.00', 'st' => '60.00'])], '1100.00', [['2027-01-20', '1100.00']]));

    expect($nota['fornecedor']['id'])->toBe($forn)->and($nota['itens_a_ligar'])->toHaveCount(1)->and($nota['linhas'])->toBe([]);
    $nota = notaLigar($this, $nota['id'], 0, $p, '160');
    expect($nota['linhas'])->toHaveCount(1)
        ->and((float) $nota['linhas'][0]['quantity'])->toBe(1600.0)
        ->and((float) $nota['linhas'][0]['purchase_price_inc_tax'])->toBe(0.6875)
        ->and($nota['vencimentos'][0]['data'])->toBe('2027-01-20');

    $compra = notaSalvar($this, $nota, $local);
    expect($compra)->not->toBeNull()->and((float) $compra->final_total)->toBe(1100.0)->and(strlen((string) $compra->chave_entrada))->toBe(44)
        ->and(S::saldo($p, $local))->toBe(1600.0);
    $linha = DB::table('purchase_lines')->where('transaction_id', $compra->id)->first();
    expect((float) $linha->purchase_price_inc_tax)->toBe(0.6875)->and(round($linha->quantity * $linha->purchase_price_inc_tax, 2))->toBe(1100.0);
});

it('UC-EST-51 · a próxima nota do mesmo fornecedor já chega com o item ligado e a conversão lembrada', function () {
    S::entrar($this, NOTA_PERMISSOES);
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $xml = fn () => notaXml([notaItem('LN-1', 'Lona rolo', '1.0000', '320.00', ['un' => 'RL'])], '320.00');
    notaLigar($this, notaEnviar($this, $xml())['id'], 0, $p, '160');

    $segunda = notaEnviar($this, $xml());
    expect($segunda['itens_a_ligar'])->toBe([])->and((float) $segunda['linhas'][0]['quantity'])->toBe(160.0)
        ->and((float) $segunda['linhas'][0]['purchase_price_inc_tax'])->toBe(2.0);
});

it('UC-EST-52 · código de barras igual só sugere: nada é ligado sem a pessoa confirmar', function () {
    S::entrar($this, NOTA_PERMISSOES);
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $vizinho = EstoqueFixture::singleProduct(S::VIZINHA);
    DB::table('variations')->whereIn('id', [$p->variationId(), $vizinho->variationId()])->update(['sub_sku' => '7891234567895']);

    $nota = notaEnviar($this, notaXml([notaItem('X1', 'Qualquer', '1.0000', '10.00', ['ean' => '7891234567895'])], '10.00'));
    expect($nota['linhas'])->toBe([])->and(array_column($nota['itens_a_ligar'][0]['sugestoes'], 'variation_id'))->toBe([$p->variationId()])
        ->and($nota['itens_a_ligar'][0]['sugestoes'][0]['motivo'])->toBe('mesmo código de barras');
    // Produto da vizinha não liga (Tier 0).
    $this->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => 0, 'variation_id' => $vizinho->variationId(), 'fator' => 1])->assertStatus(422);
});

it('UC-EST-53 · bonificação entra no estoque com custo zero, fora da conta, e não zera o custo do cadastro', function () {
    S::entrar($this, NOTA_PERMISSOES, null, ['enable_editing_product_from_purchase' => 1]);
    $local = S::local();
    notaFornecedor();
    [$p, $brinde] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
    DB::table('variations')->where('id', $brinde->variationId())->update(['default_purchase_price' => 7, 'dpp_inc_tax' => 7]);
    $nota = notaEnviar($this, notaXml([notaItem('A', 'Tinta', '10.0000', '200.00'), notaItem('B', 'Tinta brinde', '2.0000', '40.00', ['cfop' => '5910'])], '240.00'));
    notaLigar($this, $nota['id'], 0, $p);
    $nota = notaLigar($this, $nota['id'], 1, $brinde);

    expect((float) $nota['valor_a_pagar'])->toBe(200.0)->and((float) $nota['bonificado'])->toBe(40.0);
    $compra = notaSalvar($this, $nota, $local);
    expect((float) $compra->final_total)->toBe(200.0)->and(S::saldo($brinde, $local))->toBe(2.0)
        ->and((float) DB::table('variations')->where('id', $brinde->variationId())->value('default_purchase_price'))->toBe(7.0);
});

it('UC-EST-54 · o item da nota com dois lotes vira duas linhas, com lote e validade', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $nota = notaEnviar($this, notaXml([notaItem('T', 'Tinta', '10.0000', '100.00', ['lotes' => [['L1', '4.000', '2027-06-30'], ['L2', '6.000', '2027-12-31']]])], '100.00'));
    $compra = notaSalvar($this, notaLigar($this, $nota['id'], 0, $p), $local);

    $linhas = DB::table('purchase_lines')->where('transaction_id', $compra->id)->orderBy('id')->get(['lot_number', 'quantity', 'exp_date']);
    expect($linhas->map(fn ($l) => [$l->lot_number, (float) $l->quantity, $l->exp_date])->all())->toBe([['L1', 4.0, '2027-06-30'], ['L2', 6.0, '2027-12-31']])
        ->and(S::saldo($p, $local))->toBe(10.0);
});

it('UC-EST-55 · a nota baixa os pedidos abertos do mais antigo para o mais novo, e o que passa fica sem pedido', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    $forn = notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $pedido = function (float $qtd, int $dias) use ($local, $forn, $p): array {
        $id = DB::table('transactions')->insertGetId([
            'business_id' => S::BIZ, 'location_id' => $local, 'type' => 'purchase_order', 'status' => 'ordered', 'contact_id' => $forn, 'ref_no' => 'PC'.$dias,
            'transaction_date' => now()->subDays($dias), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ),
            'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, DB::table('purchase_lines')->insertGetId(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(),
            'quantity' => $qtd, 'purchase_price' => 9, 'purchase_price_inc_tax' => 9, 'item_tax' => 0])];
    };
    [$novo, $linhaNova] = $pedido(5, 1);
    [$antigo, $linhaAntiga] = $pedido(4, 9);
    $nota = notaEnviar($this, notaXml([notaItem('T', 'Tinta', '12.0000', '120.00')], '120.00'));
    $nota = notaLigar($this, $nota['id'], 0, $p);

    expect(array_map(fn ($l) => [$l['purchase_order_line_id'] ?? null, (float) $l['quantity'], $l['pedido_custo'] ?? null], $nota['linhas']))
        ->toEqual([[$linhaAntiga, 4.0, 9.0], [$linhaNova, 5.0, 9.0], [null, 3.0, null]]);
    notaSalvar($this, $nota, $local);
    expect(DB::table('transactions')->whereIn('id', [$novo, $antigo])->pluck('status')->unique()->all())->toBe(['completed'])
        ->and(S::saldo($p, $local))->toBe(12.0);
});

it('UC-EST-56 · item sem produto não trava a nota: a conta sai pelo total e o item entra depois, com o custo da nota', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    notaFornecedor();
    [$p, $q] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
    $nota = notaEnviar($this, notaXml([notaItem('A', 'Tinta', '10.0000', '200.00'), notaItem('B', 'Diluente', '3.0000', '90.00')], '290.00'));
    $nota = notaLigar($this, $nota['id'], 0, $p);
    $compra = notaSalvar($this, $nota, $local);
    expect((float) $compra->final_total)->toBe(290.0)->and(DB::table('purchase_lines')->where('transaction_id', $compra->id)->count())->toBe(1);

    // Aparece para conferir; a edição espera; ligar põe na compra sem mexer no total.
    expect(array_column($this->getJson('/compras/notas')->json('notas'), 'compra_id', 'id')[$nota['id']] ?? null)->toBe($compra->id);
    $this->put("/purchases/{$compra->id}", S::compra($local, $nota['fornecedor']['id'], [S::item($p, '10', '20')], '200'))->assertSessionHasErrors('purchases');
    $depois = notaLigar($this, $nota['id'], 1, $q, '2');
    expect($depois['itens_a_ligar'])->toBe([])->and(S::saldo($q, $local))->toBe(6.0)->and(S::saldo($p, $local))->toBe(10.0)
        ->and((float) DB::table('transactions')->where('id', $compra->id)->value('final_total'))->toBe(290.0)
        ->and((float) DB::table('purchase_lines')->where('transaction_id', $compra->id)->where('variation_id', $q->variationId())->value('purchase_price_inc_tax'))->toBe(15.0);
    // Ligar de novo não soma outra vez.
    $this->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => 1, 'variation_id' => $q->variationId(), 'fator' => 2])->assertStatus(422);
    expect(S::saldo($q, $local))->toBe(6.0);
});

it('UC-EST-57 · a mesma nota não entra duas vezes, nem em fornecedor errado, nem na empresa vizinha, nem desligada', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $xml = notaXml([notaItem('A', 'Tinta', '10.0000', '200.00')], '200.00');
    $nota = notaLigar($this, notaEnviar($this, $xml)['id'], 0, $p);
    // Saiu sem salvar e enviou de novo: volta à mesma nota, com o item já ligado, sem criar outra.
    $denovo = notaEnviar($this, $xml);
    expect($denovo['id'])->toBe($nota['id'])->and($denovo['itens_a_ligar'])->toBe([]);

    $outro = S::fornecedor();
    DB::table('contacts')->where('id', $outro)->update(['tax_number' => '99888777000166']); # pii-allowlist: CNPJ fictício
    expect(notaSalvar($this, $nota, $local, $outro))->toBeNull()->and(S::saldo($p, $local))->toBe(0.0);
    expect(notaSalvar($this, $nota, $local))->not->toBeNull();
    expect(notaSalvar($this, $nota, $local))->toBeNull()->and(S::saldo($p, $local))->toBe(10.0);
    $this->post('/compras/notas', ['xml' => UploadedFile::fake()->createWithContent('n.xml', $xml)], NOTA_JSON)->assertStatus(422);

    DB::table('nfe_dfe_recebidos')->where('id', $nota['id'])->update(['business_id' => S::VIZINHA]);
    $this->getJson("/compras/notas/{$nota['id']}")->assertNotFound();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'compra_pela_nota', null);
    $this->getJson('/compras/notas')->assertNotFound();
});

it('UC-EST-82 · nota ligada a uma compra já lançada à mão não volta como item a ligar, nem trava a edição dela', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $xml = notaXml([notaItem('M-1', 'Lona', '10', '200.00')], '200.00');
    $nota = notaEnviar($this, $xml);
    $compra = S::comprar($this, $local, notaFornecedor(), [S::item($p, '10', '20')], '200');
    // O que a tela de devolução grava ao ligar a nota à compra.
    DB::table('nfe_dfe_recebidos')->where('id', $nota['id'])->update(['transaction_id' => $compra->id]);
    DB::table('transactions')->where('id', $compra->id)->update(['chave_entrada' => DB::table('nfe_dfe_recebidos')->where('id', $nota['id'])->value('chave_44')]);

    expect(array_column($this->getJson('/compras/notas')->json('notas'), 'id'))->not->toContain($nota['id'])
        ->and($this->getJson("/compras/notas/{$nota['id']}")->json('nota.itens_a_ligar'))->toBe([])
        ->and(app(PreencherCompraPelaNota::class)->itensPendentesDaCompra(S::BIZ, (int) $compra->id))->toBe(0);
    $this->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => 0, 'variation_id' => $p->variationId(), 'fator' => 1])->assertStatus(422);
    expect(S::saldo($p, $local))->toBe(10.0);
});

it('UC-EST-82 · nota que o fornecedor cancelou não dá entrada, e o arquivo com valor diferente do que a SEFAZ registrou é recusado', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    notaFornecedor();
    $nota = notaEnviar($this, notaXml([notaItem('C-1', 'Lona', '10', '200.00')], '200.00'));
    $nota = notaLigar($this, $nota['id'], 0, $p);
    NfeDfeEvento::create(['business_id' => S::BIZ, 'dfe_recebido_id' => $nota['id'], 'tipo' => NfeDfeEvento::TIPO_CANCELADA_PELO_FORNECEDOR, 'status' => 'autorizado', 'cstat_evento' => '135', 'nseq_evento' => 1]);
    expect(notaSalvar($this, $nota, $local))->toBeNull()->and(S::saldo($p, $local))->toBe(0.0)
        ->and($this->getJson("/compras/notas/{$nota['id']}")->assertStatus(422)->json('message'))->toContain('cancelou esta nota')
        ->and(array_column($this->getJson('/compras/notas')->json('notas'), 'id'))->not->toContain($nota['id']);

    $chave = '4226121122233300018155001000009999100009'.random_int(1000, 9999);
    DB::table('nfe_dfe_recebidos')->insert(['business_id' => S::BIZ, 'chave_44' => $chave, 'cnpj_emitente' => NOTA_FORN, 'nome_emitente' => 'Fornecedor', 'valor_total' => 200, 'data_emissao' => now(), 'status_manifestacao' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    $outro = ['xml' => UploadedFile::fake()->createWithContent('nota.xml', notaXml([notaItem('V-1', 'Lona', '1', '20.00')], '20.00', [], $chave))];
    expect($this->post('/compras/notas', $outro, NOTA_JSON)->assertStatus(422)->json('message'))->toContain('20,00')->toContain('200,00');
});

it('UC-EST-82 · a nota completa que chega duas vezes juntas grava os itens uma vez', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $nota = notaEnviar($this, notaXml([notaItem('R-1', 'Lona', '10', '200.00')], '200.00'));
    NfeDfeItem::gravarDaNota(S::BIZ, $nota['id'], [['descricao' => 'Lona', 'quantidade' => 10, 'valor_total' => 200]]);
    expect(DB::table('nfe_dfe_itens')->where('dfe_recebido_id', $nota['id'])->count())->toBe(1);
});

it('UC-EST-58 · fornecedor e produto que não existem nascem da nota, já ligados, sem duplicar', function () {
    S::entrar($this, NOTA_PERMISSOES);
    EstoqueFixture::singleProduct(S::BIZ); // garante uma unidade de medida na empresa
    $nota = notaEnviar($this, notaXml([notaItem('Z9', 'Ilhos latao 25mm', '1000.0000', '250.00', ['ean' => '7890000000017'])], '250.00'));
    expect($nota['fornecedor'])->toBeNull();

    $nota = $this->postJson("/compras/notas/{$nota['id']}/fornecedor")->assertOk()->json('nota');
    $id = $nota['fornecedor']['id'];
    expect($this->postJson("/compras/notas/{$nota['id']}/fornecedor")->json('nota.fornecedor.id'))->toBe($id);
    $contato = DB::table('contacts')->find($id);
    expect([$contato->business_id, $contato->type, $contato->tax_number, $contato->city])->toBe([S::BIZ, 'supplier', NOTA_FORN, 'Tubarao']);
    expect([$contato->neighborhood, $contato->address_line_2])->toBe(['Centro', null]); // no Bairro, que a devolução ao fornecedor exige

    $nota = $this->postJson("/compras/notas/{$nota['id']}/produto", ['item' => 0])->assertOk()->json('nota');
    $v = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $nota['linhas'][0]['variation_id'])->first(['p.name', 'p.sku', 'p.business_id', 'p.ncm', 'v.dpp_inc_tax']);
    expect([$v->name, $v->sku, $v->business_id, $v->ncm, (float) $v->dpp_inc_tax])->toBe(['Ilhos latao 25mm', '7890000000017', S::BIZ, '39219019', 0.25]);
});

it('UC-EST-58 · nota de produtor rural, que emite com CPF: o fornecedor nasce com o documento e a próxima nota já o reconhece', function () {
    S::entrar($this, NOTA_PERMISSOES);
    EstoqueFixture::singleProduct(S::BIZ);
    $xml = fn () => str_replace('<CNPJ>'.NOTA_FORN.'</CNPJ>', '<CPF>11144477735</CPF>', notaXml([notaItem('M1', 'Milho', '10.0000', '100.00')], '100.00')); # pii-allowlist: CPF fictício
    $nota = notaEnviar($this, $xml());
    $id = $this->postJson("/compras/notas/{$nota['id']}/fornecedor")->assertOk()->json('nota.fornecedor.id');
    expect($this->postJson("/compras/notas/{$nota['id']}/fornecedor")->assertOk()->json('nota.fornecedor.id'))->toBe($id)
        ->and(DB::table('contacts')->where('id', $id)->value('tax_number'))->toBe('11144477735') # pii-allowlist: CPF fictício
        ->and(notaEnviar($this, $xml())['fornecedor']['id'])->toBe($id);
    // Conversão absurda não passa: 1 caixa não tem um milhão de unidades.
    $this->postJson("/compras/notas/{$nota['id']}/ligar", ['item' => 0, 'variation_id' => EstoqueFixture::singleProduct(S::BIZ)->variationId(), 'fator' => '1e30'])->assertStatus(422);
});

it('UC-SUPRI-34 · o imposto que a empresa recupera fica fora do custo e continua no valor a pagar', function () {
    S::entrar($this, NOTA_PERMISSOES);
    $local = S::local();
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $xml = fn () => str_replace('</imposto>', '<PIS><PISAliq><vPIS>16.50</vPIS></PISAliq></PIS><COFINS><COFINSAliq><vCOFINS>76.00</vCOFINS></COFINSAliq></COFINS></imposto>', notaXml([notaItem('LN-1', 'Lona', '10.0000', '1000.00', ['ipi' => '50.00', 'st' => '10.00'])], '1060.00'));
    $custo = function (?int $fora) use ($xml, $p): array {
        app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'impostos_fora_do_custo', $fora);
        $nota = notaEnviar($this, $xml());
        $nota = $nota['linhas'] === [] ? notaLigar($this, $nota['id'], 0, $p) : $nota;

        return [$nota, (float) $nota['linhas'][0]['purchase_price_inc_tax'], (float) $nota['linhas'][0]['item_tax']];
    };
    // Tudo no custo: 1060. Sem ICMS (18): 1042. Sem ICMS, PIS, Cofins e IPI: 1060 − 18 − 92,50 − 50 = 899,50.
    expect(array_slice($custo(null), 1))->toBe([106.0, 6.0])->and(array_slice($custo(1), 1))->toBe([104.2, 6.0]);
    [$nota, $unitario, $porFora] = $custo(7);
    expect([$unitario, $porFora])->toBe([89.95, 1.0])->and((float) $nota['valor_a_pagar'])->toBe(1060.0);
    $compra = notaSalvar($this, $nota, $local);
    expect((float) $compra->final_total)->toBe(1060.0)->and((float) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('purchase_price_inc_tax'))->toBe(89.95);
});

it('UC-SUPRI-43 · cada parcela da nota vira uma conta a pagar com o vencimento dela, e o pagamento abate na ordem', function () {
    S::entrar($this, [...NOTA_PERMISSOES, 'purchase.payments', 'purchase.delete']);
    $local = S::local();
    notaFornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $comprar = function (array $vencimentos, int $prazo, array $extra = []) use ($p, $local): object {
        $nota = notaEnviar($this, notaXml([notaItem('LN-1', 'Lona', '10.0000', '1000.00')], '1000.00', $vencimentos));
        $nota = $nota['linhas'] === [] ? notaLigar($this, $nota['id'], 0, $p) : $nota;

        return notaSalvar($this, $nota, $local, null, ['pay_term_number' => $prazo, 'pay_term_type' => 'days'] + $extra);
    };
    $contas = fn (int $compra) => DB::table('fin_titulos')->where('origem', 'compra')->where('origem_id', $compra)->where('status', '<>', 'cancelado')->orderByRaw('COALESCE(parcela_numero, 1)')
        ->get()->map(fn ($t) => [$t->tipo, substr((string) $t->vencimento, 0, 10), (float) $t->valor_total, (float) $t->valor_aberto])->all();
    $dia = fn (int $n) => now()->addDays($n)->toDateString();

    // A ordem do XML não manda: vale o vencimento.
    $compra = $comprar([[$dia(56), '333.34'], [$dia(28), '333.33'], [$dia(42), '333.33']], 28);
    expect($contas($compra->id))->toBe([['pagar', $dia(28), 333.33, 333.33], ['pagar', $dia(42), 333.33, 333.33], ['pagar', $dia(56), 333.34, 333.34]]);

    // Pagou 400 na compra: quita a primeira e abate 66,67 da segunda. A soma das contas continua sendo a compra.
    $this->post('/payments', ['transaction_id' => $compra->id, 'amount' => '400,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    $abertos = array_column($contas($compra->id), 3);
    expect(array_sum($abertos))->toBe(600.0)->and($abertos[1])->toBe(266.66)->and(array_sum(array_column($contas($compra->id), 2)))->toBe(1000.0);

    // Prazo mudado à mão, ou parcelas que não fecham com a compra: uma conta só, como antes.
    expect($contas($comprar([[$dia(28), '500.00'], [$dia(56), '500.00']], 10)->id))->toBe([['pagar', $dia(10), 1000.0, 1000.0]])
        ->and($contas($comprar([[$dia(28), '500.00'], [$dia(56), '400.00']], 28)->id))->toBe([['pagar', $dia(28), 1000.0, 1000.0]]);
});

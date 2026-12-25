<?php

declare(strict_types=1);

// @covers-us US-NFE-064 — devolução de venda copia a nota de origem (playbook Fiscal thread 20).
// @covers R-NFE-026 · R-NFE-027

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;

uses(Tests\TestCase::class);

/**
 * Thread 20 · a base e as alíquotas da devolução vêm da nota de origem, nunca da regra vigente.
 *
 * A nota de origem é montada pelo próprio `NfeService::buildXml` (o mesmo XML que vai à SEFAZ),
 * e a devolução é lida DELA. Os valores esperados têm a conta à mão ao lado (REGRA MESTRE):
 * o 2º caminho, independente do código, está no `_saida-20.md`.
 *
 * Tenant fictício 98 (ADR 0358) e cliente fictício 99 — nunca biz=1 nem biz=4. Os casos de XML
 * leem `nfe_business_configs` e os de saldo gravam em `nfe_emissoes`: MySQL-only, como o
 * `CnpjAlfanumericoTest` de onde o helper de XML foi copiado.
 */

const DEV20_NUMEROS = [992001, 992002, 992003, 992004, 992005, 992006, 992007, 992008];

function dev20MySql(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('MySQL-only: buildXml lê nfe_business_configs e o saldo grava em nfe_emissoes.');
    }
}

/** NF-e de venda montada pelo buildXml real: cada item é [cfop, qtd, vUn, vProd, pICMS, vICMS, vPIS]. */
function dev20Xml(int $bizId, array $dadosExtra, array $itens): string
{
    $svc = new NfeService(\Mockery::mock(CertificadoService::class));
    $business = (object) ['id' => $bizId, 'cidade_id' => 0, 'regime' => 3, 'ambiente' => 2, 'numero_serie_nfe' => '1'];
    $emit = [
        'uf' => 'SP', 'cod_municipio' => '3550308', 'municipio' => 'SAO PAULO',
        'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA TESTE DEVOLUCAO LTDA', // pii-allowlist (CNPJ fictício de documentação)
        'nome_fantasia' => 'TESTE', 'ie' => '110042490114', 'crt' => 3,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '01001000', 'ambiente' => 2,
    ];
    $emissao = new NfeEmissao();
    $emissao->business_id = $bizId;
    $emissao->modelo = '55';
    $emissao->serie = '1';
    $emissao->numero = 1;

    $dets = [];
    $tot = ['v_prod' => 0.0, 'v_bc_icms' => 0.0, 'v_icms' => 0.0, 'v_pis' => 0.0, 'v_cofins' => 0.0];
    foreach ($itens as $i => [$cfop, $q, $vun, $vprod, $picms, $vicms, $vpis]) {
        $dets[] = [
            'cprod' => 'SKU' . ($i + 1), 'xprod' => 'PRODUTO ' . ($i + 1), 'ncm' => '61091000', 'cfop' => $cfop,
            'ucm' => 'UN', 'qcom' => $q, 'vuncom' => $vun, 'vprod' => $vprod, 'utrib' => 'UN',
            'qtrib' => $q, 'vuntrib' => $vun, 'ind_tot' => 1,
            'icms'   => ['cst_csosn' => '00', 'orig' => 0, 'modbc' => 3, 'vbc' => $vprod, 'picms' => $picms, 'vicms' => $vicms],
            'pis'    => ['cst' => '01', 'vbc' => $vprod, 'ppis' => 1.65, 'vpis' => $vpis],
            'cofins' => ['cst' => '01', 'vbc' => $vprod, 'pcofins' => 7.60, 'vcofins' => 0.0],
        ];
        $tot['v_prod'] += $vprod;
        $tot['v_bc_icms'] += $vprod;
        $tot['v_icms'] += $vicms;
        $tot['v_pis'] += $vpis;
    }

    $dados = $dadosExtra + [
        'nat_op' => 'VENDA DE MERCADORIA',
        'dest' => [
            'nome' => 'CLIENTE TESTE LTDA', 'cnpj' => '11222333000181', 'ind_ie_dest' => '9', // pii-allowlist (CNPJ fictício)
            'logradouro' => 'AV DO CLIENTE', 'numero' => '200', 'bairro' => 'CENTRO',
            'municipio' => 'SAO PAULO', 'cod_municipio' => '3550308', 'uf' => 'SP', 'cep' => '01310100',
        ],
        'dets' => $dets,
        'total' => $tot + ['v_nf' => $tot['v_prod'], 'v_desc' => 0, 'v_frete' => 0],
        'pag' => [['tpag' => '01', 'vpag' => $tot['v_prod']]],
    ];

    $m = new ReflectionMethod(NfeService::class, 'buildXml');
    $m->setAccessible(true);

    return (string) $m->invoke($svc, $business, $emissao, $dados, $emit);
}

function dev20Tag(string $xml, string $tag): string
{
    return preg_match("#<{$tag}>([^<]*)</{$tag}>#", $xml, $mm) ? $mm[1] : '';
}

function dev20Svc(?NfeService $nfe = null): DevolucaoService
{
    return new DevolucaoService($nfe ?? new NfeService(\Mockery::mock(CertificadoService::class)));
}

/** NfeService que não vai à SEFAZ: guarda o `dadosNfe` e devolve uma emissão não salva. */
function dev20NfeEspiao(ArrayObject $capturado): NfeService
{
    return new class($capturado) extends NfeService {
        public function __construct(private ArrayObject $cap) {}

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->cap['biz'] = $businessId;
            $this->cap['dados'] = $dadosNfe;

            return new NfeEmissao(['business_id' => $businessId, 'status' => 'enviando']);
        }
    };
}

function dev20Limpar(): void
{
    $bizs = [test()->seededTenant()->id, test()->seededSupportClientTenant()->id];
    NfeEmissao::withoutGlobalScopes()->withTrashed()->whereIn('business_id', $bizs)
        ->whereIn('numero', DEV20_NUMEROS)->forceDelete();
}

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        dev20Limpar();
    }
    \Mockery::close();
});

// ── R-NFE-026 · devolução copia a origem ────────────────────────────────────

it('R-NFE-026 · devolução copia a origem', function () {
    dev20MySql();
    $biz = test()->seededTenant()->id;

    // Venda autorizada com ICMS 18%: 2 × 50,00 = 100,00 → ICMS 100 × 18% = 18,00 · PIS 100 × 1,65% = 1,65.
    $origem = dev20Xml($biz, [], [['5102', 2.0, 50.00, 100.00, 18.00, 18.00, 1.65]]);
    $chave = preg_match('#Id="NFe(\d{44})"#', $origem, $mm) ? $mm[1] : '';
    expect($chave)->toHaveLength(44);

    // Depois da venda o contador muda a regra para 12%. A venda NOVA usa 12% (controle positivo):
    $motor12 = new class extends MotorTributarioService {
        public function __construct() {}

        public function calcular(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino): TributoCalculado
        {
            return new TributoCalculado(
                cfop: '5102', csosn: null, cst: '00',
                // Fração, como a régua guarda (UpsertRegraTributariaRequest: "0.18 = 18%"); o XML leva 12 (R-NFE-040).
                aliquota_icms: 0.12, aliquota_pis: 0.0165, aliquota_cofins: 0.076, aliquota_ipi: 0.0,
                valor_icms: round($produto->valor * 0.12, 2), valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0,
                nivel_usado: 2,
            );
        }
    };
    $vendaNova = app(NfeService::class)->montarItensNfe(
        linhas: [['sell_line_id' => 1, 'product_id' => 1, 'cprod' => 'SKU1', 'xprod' => 'PRODUTO 1', 'ncm' => '61091000',
            'unidade' => 'UN', 'quantidade' => 2.0, 'valor_unitario' => 50.00]],
        valorNota: 100.00, frete: 0, ncmDefault: '61091000', motor: $motor12, businessId: $biz, ufOrigem: 'SP', ufDestino: 'SP',
    );
    expect($vendaNova['dets'][0]['icms']['picms'])->toBe(12.0)
        ->and($vendaNova['dets'][0]['icms']['vicms'])->toBe(12.0);   // 100 × 12% = 12,00

    // A devolução da nota de origem continua em 18% sobre a base da origem — o motor nem entra.
    $dev = dev20Svc()->montarDevolucao($origem, [1 => 2.0]);
    $det = $dev['dets'][0];
    expect($dev['chave'])->toBe($chave)
        ->and($det['cfop'])->toBe('1202')                // espelho de 5102
        ->and($det['icms']['picms'])->toBe(18.0)
        ->and($det['icms']['vbc'])->toBe(100.0)
        ->and($det['icms']['vicms'])->toBe(18.0)
        ->and($det['pis']['vpis'])->toBe(1.65)
        ->and($dev['total']['v_nf'])->toBe(100.0)
        ->and($dev['total']['v_icms'])->toBe(18.0);

    // E o XML da devolução sai com finNFe=4, tpNF=0 (entrada), refNFe = chave da origem.
    $xmlDev = dev20Xml($biz, ['nat_op' => 'DEVOLUCAO DE VENDA', 'fin_nfe' => 4, 'tp_nf' => 0, 'ref_nfe' => $chave],
        [['1202', 2.0, 50.00, 100.00, $det['icms']['picms'], $det['icms']['vicms'], $det['pis']['vpis']]]);
    expect(dev20Tag($xmlDev, 'finNFe'))->toBe('4')
        ->and(dev20Tag($xmlDev, 'tpNF'))->toBe('0')
        ->and(dev20Tag($xmlDev, 'refNFe'))->toBe($chave)
        ->and(dev20Tag($xmlDev, 'CFOP'))->toBe('1202')
        ->and(dev20Tag($xmlDev, 'pICMS'))->toBe('18.0000')
        ->and(dev20Tag($xmlDev, 'pICMS'))->toBe(dev20Tag($origem, 'pICMS'));   // a mesma da origem

    // Controle: venda normal segue finNFe=1, tpNF=1 e sem NFref (XML de sempre).
    expect(dev20Tag($origem, 'finNFe'))->toBe('1')
        ->and(dev20Tag($origem, 'tpNF'))->toBe('1')
        ->and(str_contains($origem, '<NFref>'))->toBeFalse();
})->group('nfe', 'R-NFE-026');

it('R-NFE-026 · CFOP espelho e CFOP desconhecido recusa', function () {
    expect(DevolucaoService::cfopEspelho('5102'))->toBe('1202')
        ->and(DevolucaoService::cfopEspelho('6102'))->toBe('2202')
        ->and(DevolucaoService::cfopEspelho('5405'))->toBe('1411')
        ->and(DevolucaoService::cfopEspelho('5101'))->toBe('1201')
        ->and(DevolucaoService::cfopEspelho('6403'))->toBe('2411');
    expect(fn () => DevolucaoService::cfopEspelho('5949'))->toThrow(RuntimeException::class, 'sem espelho');
})->group('nfe', 'R-NFE-026');

it('R-NFE-026 · emitirDevolucao manda finNFe 4, refNFe e a base da origem, sem pagamento', function () {
    dev20MySql();
    Storage::fake();
    Storage::fake('nfe_fiscal');
    $biz = test()->seededTenant()->id;
    $xml = dev20Xml($biz, [], [['5102', 2.0, 50.00, 100.00, 18.00, 18.00, 1.65]]);
    $chave = preg_match('#Id="NFe(\d{44})"#', $xml, $mm) ? $mm[1] : '';
    Storage::put('nfe-brasil/dev20/origem.xml', $xml);
    $origem = NfeEmissao::create([
        'business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => 992001, 'chave_44' => $chave,
        'status' => 'autorizada', 'xml_path' => 'nfe-brasil/dev20/origem.xml', 'valor_total' => 100,
    ]);

    $cap = new ArrayObject();
    dev20Svc(dev20NfeEspiao($cap))->emitirDevolucao($biz, $origem->id, [1 => 1.0]);

    $d = $cap['dados'];
    // Onda 2: a referência vai em cada item (det/DFeReferenciado), não no cabeçalho — nunca os dois.
    expect($cap['biz'])->toBe($biz)
        ->and($d['modelo'])->toBe('55')
        ->and($d['fin_nfe'])->toBe(4)
        ->and($d['tp_nf'])->toBe(0)
        ->and(isset($d['ref_nfe']))->toBeFalse()
        ->and($d['dets'][0]['dfe_referenciado'])->toBe(['chave' => $chave, 'n_item' => 1])
        ->and($d['id_dest'])->toBe(1)
        ->and($d['dest']['cnpj'])->toBe('11222333000181') // pii-allowlist (CNPJ fictício) — veio da origem
        ->and($d['pag'])->toBe([['tpag' => '90', 'vpag' => 0]])
        ->and($d['dets'][0]['icms']['picms'])->toBe(18.0)
        ->and($d['dets'][0]['icms']['vicms'])->toBe(9.0)     // 1 de 2: 18,00 / 2
        ->and($d['valor_total'])->toBe(50.0)
        ->and($d['metadata']['devolucao'])->toBe(['origem_id' => $origem->id, 'chave_origem' => $chave, 'itens' => [1 => 1.0]]);
})->group('nfe', 'R-NFE-026');

it('R-NFE-026 · nota de outra empresa ou não autorizada não é devolvida', function () {
    dev20MySql();
    Storage::fake();
    Storage::fake('nfe_fiscal');
    $biz = test()->seededTenant()->id;
    $outro = test()->seededSupportClientTenant()->id;
    $chave = str_repeat('3', 44);
    $deOutro = NfeEmissao::create([
        'business_id' => $outro, 'modelo' => '55', 'serie' => '1', 'numero' => 992002, 'chave_44' => $chave,
        'status' => 'autorizada', 'xml_path' => 'x.xml', 'valor_total' => 1,
    ]);
    $rejeitada = NfeEmissao::create([
        'business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => 992003, 'chave_44' => $chave,
        'status' => 'rejeitada', 'xml_path' => 'x.xml', 'valor_total' => 1,
    ]);

    $cap = new ArrayObject();
    expect(fn () => dev20Svc(dev20NfeEspiao($cap))->emitirDevolucao($biz, $deOutro->id, [1 => 1.0]))
        ->toThrow(RuntimeException::class, 'não encontrada nesta empresa');
    expect(fn () => dev20Svc(dev20NfeEspiao($cap))->emitirDevolucao($biz, $rejeitada->id, [1 => 1.0]))
        ->toThrow(RuntimeException::class, 'Só se devolve nota autorizada');
    expect(isset($cap['dados']))->toBeFalse();
})->group('nfe', 'R-NFE-026');

// ── R-NFE-027 · parcial proporcional com saldo ──────────────────────────────

it('R-NFE-027 · parcial proporcional com saldo', function () {
    dev20MySql();
    $biz = test()->seededTenant()->id;
    // 10 × 9,99 = 99,90 · ICMS 18% = 17,98 (99,90 × 0,18 = 17,982) · PIS 1,65 informado.
    $origem = dev20Xml($biz, [], [['5102', 10.0, 9.99, 99.90, 18.00, 17.98, 1.65]]);
    $svc = dev20Svc();

    // Devolve 4 de 10: vProd 99,90 × 4/10 = 39,96 · ICMS round(1798 × 0,4) = 719 → 7,19 · PIS round(165 × 0,4) = 66 → 0,66.
    $d4 = $svc->montarDevolucao($origem, [1 => 4.0]);
    expect($d4['dets'][0]['vprod'])->toBe(39.96)
        ->and($d4['dets'][0]['icms']['vicms'])->toBe(7.19)
        ->and($d4['dets'][0]['icms']['vbc'])->toBe(39.96)
        ->and($d4['dets'][0]['pis']['vpis'])->toBe(0.66)
        ->and($d4['dets'][0]['icms']['picms'])->toBe(18.0)
        ->and($d4['total']['v_nf'])->toBe(39.96);

    // Mais 7 com 4 já devolvidos: passa do saldo (6).
    expect(fn () => $svc->montarDevolucao($origem, [1 => 7.0], [1 => 4.0]))
        ->toThrow(RuntimeException::class, 'saldo 6');

    // Controle positivo: as 6 restantes fecham a linha exata — 99,90 − 39,96 = 59,94 · 17,98 − 7,19 = 10,79 · 1,65 − 0,66 = 0,99.
    $d6 = $svc->montarDevolucao($origem, [1 => 6.0], [1 => 4.0]);
    expect($d6['dets'][0]['vprod'])->toBe(59.94)
        ->and($d6['dets'][0]['icms']['vicms'])->toBe(10.79)
        ->and($d6['dets'][0]['pis']['vpis'])->toBe(0.99)
        ->and(round($d4['total']['v_icms'] + $d6['total']['v_icms'], 2))->toBe(17.98);

    // Item que não existe na origem é recusado.
    expect(fn () => $svc->montarDevolucao($origem, [2 => 1.0]))->toThrow(RuntimeException::class, 'não existem');
})->group('nfe', 'R-NFE-027');

it('R-NFE-027 · saldo soma só devoluções vivas da mesma empresa e da mesma origem', function () {
    dev20MySql();
    $biz = test()->seededTenant()->id;
    $outro = test()->seededSupportClientTenant()->id;
    $base = ['modelo' => '55', 'serie' => '1', 'chave_44' => str_repeat('3', 44), 'valor_total' => 1];
    $origem = NfeEmissao::create($base + ['business_id' => $biz, 'numero' => 992001, 'status' => 'autorizada']);
    $dev = fn (int $b, int $n, string $st, array $itens, int $o) => NfeEmissao::create($base + [
        'business_id' => $b, 'numero' => $n, 'status' => $st,
        'metadata' => ['devolucao' => ['origem_id' => $o, 'chave_origem' => $base['chave_44'], 'itens' => $itens]],
    ]);
    $dev($biz, 992002, 'autorizada', [1 => 4.0], $origem->id);   // conta
    $dev($biz, 992003, 'enviando', [1 => 1.0, 2 => 2.0], $origem->id); // conta (número reservado)
    $dev($biz, 992004, 'rejeitada', [1 => 5.0], $origem->id);    // não conta: número não declarado
    $dev($biz, 992005, 'autorizada', [1 => 3.0], 999999999);    // outra origem
    $dev($outro, 992006, 'autorizada', [1 => 9.0], $origem->id); // outra empresa

    expect(dev20Svc()->saldoDevolvido($biz, $origem->id))->toBe([1 => 5.0, 2 => 2.0]);
})->group('nfe', 'R-NFE-027');

// ── Onda 2 Devolução V3.2 · fiscal completo da NF-e de devolução ────────────────────────────────
//
// O XML de origem destes casos é escrito à mão, no formato que a SEFAZ autoriza, com os grupos que a
// venda de verdade leva (ICMS10, ICMS60, IPITrib, ICMSUFDest). Cada valor esperado tem a conta à
// mão ao lado (REGRA MESTRE, caminho 1); o caminho 2 é o serviço. Sem banco, salvo onde indicado.

/** NF-e de venda: $dets = lista de [prodExtra, impostoXml]; prod padrão 2 un × 50,00 = 100,00. */
function dev2Xml(array $dets, string $cfop = '5102', string $mod = '55'): string
{
    $x = '';
    foreach ($dets as $i => [$prod, $imposto]) {
        $n = $i + 1;
        $q = $prod['qCom'] ?? '2.0000';
        $vProd = $prod['vProd'] ?? '100.00';
        $extra = '';
        foreach (['vFrete', 'vSeg', 'vDesc', 'vOutro'] as $k) {
            if (isset($prod[$k])) {
                $extra .= "<{$k}>{$prod[$k]}</{$k}>";
            }
        }
        $x .= "<det nItem=\"{$n}\"><prod><cProd>SKU{$n}</cProd><cEAN>SEM GTIN</cEAN><xProd>PRODUTO {$n}</xProd><NCM>61091000</NCM>"
            . "<CFOP>" . ($prod['CFOP'] ?? $cfop) . "</CFOP><uCom>UN</uCom><qCom>{$q}</qCom><vUnCom>50.0000000000</vUnCom><vProd>{$vProd}</vProd>"
            . "<cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>{$q}</qTrib><vUnTrib>50.0000000000</vUnTrib>{$extra}<indTot>1</indTot></prod>"
            . "<imposto>{$imposto}</imposto></det>";
    }

    return '<?xml version="1.0" encoding="UTF-8"?><NFe xmlns="http://www.portalfiscal.inf.br/nfe">'
        . '<infNFe Id="NFe42261211222333000181550010000001231000001230" versao="4.00">'
        . "<ide><mod>{$mod}</mod><serie>1</serie><nNF>123</nNF><dhEmi>2026-12-01T10:00:00-03:00</dhEmi></ide>"
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA TESTE</xNome><enderEmit><UF>SC</UF></enderEmit></emit>' // pii-allowlist (CNPJ fictício de documentação)
        . '<dest><CPF>12345678909</CPF><xNome>CONSUMIDOR TESTE</xNome><indIEDest>9</indIEDest></dest>' // pii-allowlist (CPF fictício de documentação)
        . $x . '<total><ICMSTot><vNF>100.00</vNF></ICMSTot></total></infNFe></NFe>';
}

const DEV2_ICMS00 = '<ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>100.00</vBC><pICMS>17.0000</pICMS><vICMS>17.00</vICMS></ICMS00></ICMS>';

it('UC-NFE-DEV2-01 · CFOP espelho completo (101 a 110, 116/117, 401 a 405, 551)', function () {
    expect(DevolucaoService::cfopEspelho('5103'))->toBe('1201')
        ->and(DevolucaoService::cfopEspelho('5104'))->toBe('1202')
        ->and(DevolucaoService::cfopEspelho('6107'))->toBe('2201')
        ->and(DevolucaoService::cfopEspelho('6108'))->toBe('2202')
        ->and(DevolucaoService::cfopEspelho('6109'))->toBe('2203')
        ->and(DevolucaoService::cfopEspelho('6110'))->toBe('2204')
        ->and(DevolucaoService::cfopEspelho('5117'))->toBe('1202')
        ->and(DevolucaoService::cfopEspelho('5402'))->toBe('1410')
        ->and(DevolucaoService::cfopEspelho('6404'))->toBe('2411')
        ->and(DevolucaoService::cfopEspelho('5551'))->toBe('1553');
    expect(fn () => DevolucaoService::cfopEspelho('5910'))->toThrow(RuntimeException::class, 'sem espelho');
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-02 · ST (CST 10): a devolução repete o grupo inteiro pela fração, e o vNF soma o ST', function () {
    // Venda: 2 un, vProd 100,00 · ICMS 17% = 17,00 · ST MVA 40%: vBCST 140,00 × 17% − 17,00 = 6,80 ·
    // FCP-ST 140,00 × 2% = 2,80. Devolve 1 de 2 → metade de cada valor:
    // vBC 50,00 · vICMS 8,50 · vBCST 70,00 · vICMSST 3,40 · vFCPST 1,40 · vNF 50,00 + 3,40 + 1,40 = 54,80.
    $icms10 = '<ICMS><ICMS10><orig>0</orig><CST>10</CST><modBC>3</modBC><vBC>100.00</vBC><pICMS>17.0000</pICMS><vICMS>17.00</vICMS>'
        . '<modBCST>4</modBCST><pMVAST>40.0000</pMVAST><vBCST>140.00</vBCST><pICMSST>17.0000</pICMSST><vICMSST>6.80</vICMSST>'
        . '<vBCFCPST>140.00</vBCFCPST><pFCPST>2.0000</pFCPST><vFCPST>2.80</vFCPST></ICMS10></ICMS>';
    $dev = dev20Svc()->montarDevolucao(dev2Xml([[['CFOP' => '5401'], $icms10]]), [1 => 1.0]);
    $icms = $dev['dets'][0]['icms'];

    expect($dev['dets'][0]['cfop'])->toBe('1410')
        ->and($icms['xml']['CST'])->toBe('10')
        ->and($icms['xml']['modBCST'])->toBe('4')
        ->and($icms['xml']['pMVAST'])->toBe('40.0000')
        ->and($icms['xml']['pICMSST'])->toBe('17.0000')
        ->and($icms['xml']['vBC'])->toBe('50.00')
        ->and($icms['xml']['vICMS'])->toBe('8.50')
        ->and($icms['xml']['vBCST'])->toBe('70.00')
        ->and($icms['xml']['vICMSST'])->toBe('3.40')
        ->and($icms['xml']['vFCPST'])->toBe('1.40')
        ->and($dev['total']['v_bc_st'])->toBe(70.0)
        ->and($dev['total']['v_st'])->toBe(3.4)
        ->and($dev['total']['v_fcp_st'])->toBe(1.4)
        ->and($dev['total']['v_nf'])->toBe(54.8);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-03 · ST em duas devoluções fecha a origem sem centavo sobrando (6,81 = 3,41 + 3,40)', function () {
    // vICMSST 6,81 em 2 un: 1ª devolução round(681 × 1/2) = round(340,5) = 341 → 3,41;
    // 2ª: round(681 × 2/2) − 341 = 340 → 3,40. Soma 6,81 = a origem.
    $icms10 = '<ICMS><ICMS10><orig>0</orig><CST>10</CST><modBC>3</modBC><vBC>100.00</vBC><pICMS>17.0000</pICMS><vICMS>17.00</vICMS>'
        . '<modBCST>4</modBCST><pMVAST>40.0000</pMVAST><vBCST>140.10</vBCST><pICMSST>17.0000</pICMSST><vICMSST>6.81</vICMSST></ICMS10></ICMS>';
    $xml = dev2Xml([[[], $icms10]]);
    $a = dev20Svc()->montarDevolucao($xml, [1 => 1.0]);
    $b = dev20Svc()->montarDevolucao($xml, [1 => 1.0], [1 => 1.0]);

    expect($a['dets'][0]['icms']['xml']['vICMSST'])->toBe('3.41')
        ->and($b['dets'][0]['icms']['xml']['vICMSST'])->toBe('3.40')
        ->and(round($a['total']['v_st'] + $b['total']['v_st'], 2))->toBe(6.81)
        ->and(round($a['total']['v_bc_st'] + $b['total']['v_bc_st'], 2))->toBe(140.1);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-04 · ST retido (CST 60): os campos do retido voltam pela fração e não entram no vNF', function () {
    // vBCSTRet 80,00 · pST 18% · vICMSSubstituto 10,00 · vICMSSTRet 4,40. Devolve 1 de 2:
    // 40,00 · 18% · 5,00 · 2,20. vNF = só o produto, 50,00 (o ST já foi pago antes).
    $icms60 = '<ICMS><ICMS60><orig>0</orig><CST>60</CST><vBCSTRet>80.00</vBCSTRet><pST>18.0000</pST>'
        . '<vICMSSubstituto>10.00</vICMSSubstituto><vICMSSTRet>4.40</vICMSSTRet></ICMS60></ICMS>';
    $dev = dev20Svc()->montarDevolucao(dev2Xml([[['CFOP' => '5405'], $icms60]]), [1 => 1.0]);
    $x = $dev['dets'][0]['icms']['xml'];

    expect($dev['dets'][0]['cfop'])->toBe('1411')
        ->and($x['CST'])->toBe('60')
        ->and($x['vBCSTRet'])->toBe('40.00')
        ->and($x['pST'])->toBe('18.0000')
        ->and($x['vICMSSubstituto'])->toBe('5.00')
        ->and($x['vICMSSTRet'])->toBe('2.20')
        ->and($dev['total']['v_st'])->toBe(0.0)
        ->and($dev['total']['v_nf'])->toBe(50.0);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-05 · IPI volta no impostoDevol (pDevol + vIPIDevol), não no grupo O, e entra no vNF', function () {
    // Venda 4 un, vProd 100,00 · IPI 10% = 10,00. Devolve 1 de 4: pDevol 25,00% ·
    // vIPIDevol 10,00 × 1/4 = 2,50 · vProd 25,00 · vNF 25,00 + 2,50 = 27,50.
    $imposto = DEV2_ICMS00 . '<IPI><cEnq>999</cEnq><IPITrib><CST>50</CST><vBC>100.00</vBC><pIPI>10.0000</pIPI><vIPI>10.00</vIPI></IPITrib></IPI>';
    $dev = dev20Svc()->montarDevolucao(dev2Xml([[['qCom' => '4.0000'], $imposto]]), [1 => 1.0]);
    $det = $dev['dets'][0];

    expect($det['ipi_devol'])->toBe(['p_devol' => 25.0, 'v_ipi_devol' => 2.5])
        ->and(isset($det['ipi']))->toBeFalse()
        ->and($det['vprod'])->toBe(25.0)
        ->and($dev['total']['v_ipi_devol'])->toBe(2.5)
        ->and($dev['total']['v_nf'])->toBe(27.5);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-06 · PIS/COFINS com CST de entrada: 50 com a fração do que a venda pagou, 98 zerado no resto', function () {
    // PIS 01 sobre 100,00 a 1,65% = 1,65 → devolve 1 de 2: CST 50, vBC 50,00, 1,65%, round(165/2) = 83 → 0,83.
    // COFINS 07 (sem valor) → CST 98 zerado.
    $imposto = DEV2_ICMS00
        . '<PIS><PISAliq><CST>01</CST><vBC>100.00</vBC><pPIS>1.6500</pPIS><vPIS>1.65</vPIS></PISAliq></PIS>'
        . '<COFINS><COFINSNT><CST>07</CST></COFINSNT></COFINS>';
    $xml = dev2Xml([[[], $imposto]]);

    $credito = dev20Svc()->montarDevolucao($xml, [1 => 1.0]);
    expect($credito['dets'][0]['pis'])->toBe(['cst' => '50', 'vbc' => 50.0, 'ppis' => 1.65, 'vpis' => 0.83])
        ->and($credito['dets'][0]['cofins'])->toBe(['cst' => '98', 'vbc' => 0.0, 'pcofins' => 0.0, 'vcofins' => 0.0])
        ->and($credito['total']['v_pis'])->toBe(0.83);

    // Empresa no cumulativo (configuração do contador): tudo 98 zerado.
    $semCredito = dev20Svc()->montarDevolucao($xml, [1 => 1.0], [], ['pis_cofins' => 'sem_credito']);
    expect($semCredito['dets'][0]['pis'])->toBe(['cst' => '98', 'vbc' => 0.0, 'ppis' => 0.0, 'vpis' => 0.0])
        ->and($semCredito['total']['v_pis'])->toBe(0.0);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-07 · DIFAL e seguro voltam pela fração; operação interestadual espelha idDest 2', function () {
    // Venda interestadual 6108 a não contribuinte: vSeg 10,00 · DIFAL vBC 100,00, FCP 2% = 2,00,
    // interna 17% − inter 12% = 5,00. Devolve 1 de 2: vSeg 5,00 · vBC 50,00 · FCP 1,00 · DIFAL 2,50 ·
    // vNF 50,00 + 5,00 = 55,00.
    $imposto = DEV2_ICMS00 . '<ICMSUFDest><vBCUFDest>100.00</vBCUFDest><vBCFCPUFDest>100.00</vBCFCPUFDest>'
        . '<pFCPUFDest>2.0000</pFCPUFDest><pICMSUFDest>17.0000</pICMSUFDest><pICMSInter>12.00</pICMSInter>'
        . '<pICMSInterPart>100.0000</pICMSInterPart><vFCPUFDest>2.00</vFCPUFDest><vICMSUFDest>5.00</vICMSUFDest>'
        . '<vICMSUFRemet>0.00</vICMSUFRemet></ICMSUFDest>';
    $dev = dev20Svc()->montarDevolucao(dev2Xml([[['vSeg' => '10.00'], $imposto]], '6108'), [1 => 1.0]);
    $det = $dev['dets'][0];

    expect($det['cfop'])->toBe('2202')
        ->and($det['vseg'])->toBe(5.0)
        ->and($det['difal'])->toBe(['vbc' => 50.0, 'p_fcp' => 0.02, 'v_fcp' => 1.0, 'p_interna' => 0.17, 'p_inter' => 0.12, 'v_difal' => 2.5])
        ->and($dev['total']['v_icms_uf_dest'])->toBe(2.5)
        ->and($dev['total']['v_fcp_uf_dest'])->toBe(1.0)
        ->and($dev['total']['v_nf'])->toBe(55.0)
        ->and($dev['origem']['id_dest'])->toBe(2);
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-08 · referência por item leva a chave e o nItem DA ORIGEM; no cabeçalho, nenhum item leva', function () {
    $xml = dev2Xml([[[], DEV2_ICMS00], [[], DEV2_ICMS00]]);
    $chave = '42261211222333000181550010000001231000001230';

    $item = dev20Svc()->montarDevolucao($xml, [2 => 1.0]);
    expect($item['dets'])->toHaveCount(1)
        ->and($item['dets'][0]['dfe_referenciado'])->toBe(['chave' => $chave, 'n_item' => 2]);

    $cabecalho = dev20Svc()->montarDevolucao($xml, [2 => 1.0], [], ['referencia' => DevolucaoService::REFERENCIA_CABECALHO]);
    expect(isset($cabecalho['dets'][0]['dfe_referenciado']))->toBeFalse();
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-09 · ICMS desonerado recusa (o contador decide), em vez de errar o vNF', function () {
    $icms40 = '<ICMS><ICMS40><orig>0</orig><CST>40</CST><vICMSDeson>17.00</vICMSDeson><motDesICMS>9</motDesICMS></ICMS40></ICMS>';
    expect(fn () => dev20Svc()->montarDevolucao(dev2Xml([[[], $icms40]]), [1 => 1.0]))
        ->toThrow(RuntimeException::class, 'desonerado');
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-10 · texto complementar cita a nota (número, série, data, valor, chave) e a ocorrência; NFC-e traz a assinatura', function () {
    $svc = dev20Svc();
    $nfe = $svc->montarDevolucao(dev2Xml([[[], DEV2_ICMS00]]), [1 => 1.0]);
    $texto = $svc->textoComplementar($nfe['origem'], $nfe['dest'], ['ocorrencia_numero' => 'DV-0007']);
    expect($texto)->toContain('Devolucao de venda (ocorrencia DV-0007) referente a NF-e 123 serie 1 de 01/12/2026, valor 100,00, chave 42261211222333000181550010000001231000001230.')
        ->and($texto)->not->toContain('Assinatura')
        ->and(preg_match('/[^\x20-\x7E]/', $texto))->toBe(0);   // sem acento: o infCpl vai em ASCII

    $nfce = $svc->montarDevolucao(dev2Xml([[[], DEV2_ICMS00]], '5102', '65'), [1 => 1.0]);
    $dest = ['cpf' => '12345678909', 'nome' => 'JOÃO TESTE', 'logradouro' => 'RUA A', 'numero' => '10', 'bairro' => 'CENTRO', 'municipio' => 'TUBARAO', 'uf' => 'SC']; // pii-allowlist (CPF fictício)
    $textoNfce = $svc->textoComplementar($nfce['origem'], $dest, ['ocorrencia_numero' => 'DV-0008']);
    expect($textoNfce)->toContain('referente a NFC-e 123 serie 1')
        ->and($textoNfce)->toContain('Mercadoria devolvida por JOAO TESTE, CPF/CNPJ 12345678909, RUA A, 10, CENTRO, TUBARAO, SC.')
        ->and($textoNfce)->toContain('Assinatura de quem devolve')
        ->and($textoNfce)->toContain('RG/orgao');
})->group('nfe', 'onda2-devolucao');

/** buildXml real (MySQL: lê nfe_business_configs) com o dadosNfe inteiro da devolução. */
function dev2Build(int $bizId, array $dados): string
{
    $svc = new NfeService(\Mockery::mock(CertificadoService::class));
    $business = (object) ['id' => $bizId, 'cidade_id' => 0, 'regime' => 3, 'ambiente' => 2, 'numero_serie_nfe' => '1'];
    $emit = [
        'uf' => 'SP', 'cod_municipio' => '3550308', 'municipio' => 'SAO PAULO',
        'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA TESTE DEVOLUCAO LTDA', // pii-allowlist (CNPJ fictício de documentação)
        'nome_fantasia' => 'TESTE', 'ie' => '110042490114', 'crt' => 3,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '01001000', 'ambiente' => 2,
    ];
    $emissao = new NfeEmissao();
    $emissao->business_id = $bizId;
    $emissao->modelo = '55';
    $emissao->serie = '1';
    $emissao->numero = 2;

    $m = new ReflectionMethod(NfeService::class, 'buildXml');
    $m->setAccessible(true);

    return (string) $m->invoke($svc, $business, $emissao, $dados, $emit);
}

it('UC-NFE-DEV2-11 · XML: DFeReferenciado por item, sem NFref, impostoDevol, vSeg e idDest da origem', function () {
    dev20MySql();
    $biz = test()->seededTenant()->id;
    // Origem real (buildXml): 2 × 50,00 = 100,00, ICMS 18%.
    $origem = dev20Xml($biz, [], [['5102', 2.0, 50.00, 100.00, 18.00, 18.00, 1.65]]);
    $chave = preg_match('#Id="NFe(\d{44})"#', $origem, $mm) ? $mm[1] : '';
    $dev = dev20Svc()->montarDevolucao($origem, [1 => 1.0]);

    // Acrescenta à mão o que a origem de teste não tem: IPI devolvido 2,50 e seguro 3,00 no item.
    $dev['dets'][0]['ipi_devol'] = ['p_devol' => 50.0, 'v_ipi_devol' => 2.5];
    $dev['dets'][0]['vseg'] = 3.0;
    $dest = array_merge($dev['dest'], ['uf' => 'RJ', 'municipio' => 'RIO DE JANEIRO', 'cod_municipio' => '3304557']);   // endereço em outra UF: a devolução continua interna (idDest da origem)
    $xml = dev2Build($biz, [
        'nat_op' => 'DEVOLUCAO DE VENDA', 'fin_nfe' => 4, 'tp_nf' => 0, 'id_dest' => 1,
        'dest' => $dest, 'dets' => $dev['dets'],
        // array_merge, não `+`: o v_nf da montagem (50,00) tem de ser trocado pelo da conta à mão.
        'total' => array_merge($dev['total'], ['v_nf' => 50.0 + 2.5 + 3.0]),
        'pag' => [['tpag' => '90', 'vpag' => 0]],
    ]);

    expect(str_contains($xml, '<NFref>'))->toBeFalse()
        ->and($xml)->toContain("<DFeReferenciado><chaveAcesso>{$chave}</chaveAcesso><nItem>1</nItem></DFeReferenciado>")
        ->and($xml)->toContain('<impostoDevol><pDevol>50.00</pDevol><IPI><vIPIDevol>2.50</vIPIDevol></IPI></impostoDevol>')
        ->and(dev20Tag($xml, 'vIPIDevol'))->toBe('2.50')
        ->and(dev20Tag($xml, 'vSeg'))->toBe('3.00')
        ->and(dev20Tag($xml, 'idDest'))->toBe('1')
        ->and(dev20Tag($xml, 'finNFe'))->toBe('4')
        ->and(dev20Tag($xml, 'CFOP'))->toBe('1202')
        ->and(dev20Tag($xml, 'vNF'))->toBe('55.50');
})->group('nfe', 'onda2-devolucao');

it('UC-NFE-DEV2-12 · a autorização SOMA ao metadata (o vínculo da devolução não some mais)', function () {
    dev20MySql();
    Storage::fake();
    Storage::fake('nfe_fiscal');
    \Illuminate\Support\Facades\Event::fake();
    $biz = test()->seededTenant()->id;
    $emissao = NfeEmissao::create([
        'business_id' => $biz, 'modelo' => '55', 'serie' => '977', 'numero' => 992007, 'status' => 'enviando', 'valor_total' => 1,
        'metadata' => ['devolucao' => ['origem_id' => 5, 'chave_origem' => str_repeat('3', 44), 'itens' => [1 => 1.0], 'ocorrencia_id' => 7]],
    ]);
    $ret = '<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><tpAmb>2</tpAmb>'
        . '<cStat>104</cStat><xMotivo>Lote processado</xMotivo><protNFe versao="4.00"><infProt>'
        . '<cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo>'
        . '<chNFe>' . str_repeat('4', 44) . '</chNFe><nProt>135260000000001</nProt>'
        . '<dhRecbto>2026-12-04T10:00:00-03:00</dhRecbto></infProt></protNFe></retEnviNFe>';
    $m = new ReflectionMethod(NfeService::class, 'processarRetorno');
    $m->setAccessible(true);
    $m->invoke(new NfeService(\Mockery::mock(CertificadoService::class)), $emissao, $ret, '<NFe/>', $biz, '977', 992007);

    $depois = NfeEmissao::find($emissao->id);
    expect($depois->status)->toBe('autorizada')
        ->and($depois->metadata['nProt'])->toBe('135260000000001')
        ->and($depois->metadata['devolucao']['ocorrencia_id'])->toBe(7)
        ->and($depois->metadata['devolucao']['origem_id'])->toBe(5);
    // E o saldo já declarado enxerga a nota autorizada (antes da correção, não enxergava).
    expect(dev20Svc()->saldoDevolvido($biz, 5))->toBe([1 => 1.0]);
})->group('nfe', 'onda2-devolucao');

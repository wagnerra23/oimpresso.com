<?php

// @covers-us US-COM-003
// @covers-us US-NFE-064

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoCompraService;
use Modules\NfeBrasil\Services\NfeService;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Onda 6 do roteiro "Devolução V3.2 em produção" — Compras: NF-e de devolução de compra.
 * NF-e de SAÍDA (tpNF 1, finNFe 4) por ocorrência DC-xxxx, ao fornecedor, referenciando a nota
 * de entrada item a item. Flag própria NFEBRASIL_DEVOLUCAO_COMPRA (desligada por padrão).
 *
 *   DevolucaoCompraService::planoDaOcorrencia / dadosDaOcorrencia / previaDaOcorrencia
 *   POST /purchase-return/compra/{compra}/xml           → guarda o XML do fornecedor
 *   POST /purchase-return/ocorrencia/{id}/fiscal        → regime e parâmetros
 *   GET  /purchase-return/ocorrencia/{id}/nfe/previa    → prévia
 *   POST /purchase-return/ocorrencia/{id}/nfe           → emite
 *   POST /purchase-return/compra/{compra}/concluir      → com `fiscal` e `emitir_nfe`
 *
 * UCs de tela: PurchaseReturn/Index.casos.md (UC-DEVC-12..15) e Registrar.casos.md (UC-DCREG-10..11).
 * O imposto (CSOSN 101, ST retido, IPI devolvido, PIS/COFINS, DIFAL) está provado nos casos c1..c5
 * de Modules/NfeBrasil/Tests/Feature/NfeDevolucaoCompraTest.php.
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. A SEFAZ nunca é chamada: o NfeService é trocado
 * por um espião que guarda o `dadosNfe`.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   compra C do 98 (Simples, SC): 10 un × 12,50 = 125,00; NF-e do fornecedor (SC) com 1 item,
 *   ICMS00 17%: vBC 125,00, vICMS 21,25
 *   ocorrência A concluída de 3 un:
 *     a NF-e declara o item 1 com 3 un · vProd 12500 × 3/10 = 3750 → 37,50 · vBC 37,50 ·
 *     vICMS 2125 × 3/10 = 637,5 → 638 → 6,38 · CSOSN 900 · CFOP 5202 · vNF 37,50
 *   depois que a NF-e da A existe (declarou 3), a ocorrência B de 2 un:
 *     vProd 12500×5/10 − 12500×3/10 = 6250 − 3750 = 2500 → 25,00
 *     vICMS round(1062,5) − 638 = 1063 − 638 = 425 → 4,25
 *     prova da fração acumulada: 6,38 + 4,25 = 10,63 = 21,25 × 5/10 = 10,625 → 10,63
 *   montar o plano, os dados ou a prévia NÃO grava nada: nfe_emissoes, estoque (47) e
 *     quantity_returned (3) iguais
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 * Prefixo `dc6` nas funções (o escopo global do Pest é compartilhado).
 */
uses(DatabaseTransactions::class);

const DC6D_CNPJ_EMPRESA = '11222333000181'; // pii-allowlist (CNPJ fictício de documentação)
const DC6D_CNPJ_FORNECEDOR = '11444777000161'; // pii-allowlist (CNPJ fictício de documentação)

function dc6dUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DC6 Devolucao Compra NF-e',
        'username' => 'dc6_'.uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function dc6dComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
            'ref_no_prefixes' => ['purchase_return' => 'DC6'],
        ],
        'currency' => ['id' => 1, 'thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
}

function dc6dJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dc6dInertia(array $extra = []): array
{
    $manifest = public_path('build-inertia/manifest.json');

    return array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

/** Compra recebida com 1 linha. @return array{compra:int, linha:int} */
function dc6dCompra(int $bizId, int $localId, int $userId, $produto, float $qtd, float $preco, string $cnpj): array
{
    $fornecedor = DB::table('contacts')->where('business_id', $bizId)->where('tax_number', $cnpj)->value('id')
        ?? DB::table('contacts')->insertGetId([
            'business_id' => $bizId, 'type' => 'supplier', 'name' => 'Fornecedor DC6', 'mobile' => '',
            'address_line_1' => 'Rua F', 'neighborhood' => 'Centro', 'city' => 'Tubarao', 'city_code' => '4218707', 'state' => 'SC',
            'tax_number' => $cnpj, 'contact_id' => 'DC6-'.uniqid(), 'created_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    $total = round($qtd * $preco, 2);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $localId, 'created_by' => $userId, 'contact_id' => $fornecedor,
        'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due',
        'ref_no' => 'DC6C-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total,
        'final_total' => $total, 'tax_amount' => 0, 'discount_amount' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => $qtd,
        'pp_without_discount' => $preco, 'purchase_price' => $preco, 'purchase_price_inc_tax' => $preco,
        'item_tax' => 0, 'quantity_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['compra' => $compra, 'linha' => $linha];
}

function dc6dChave(string $cnpjFornecedor, int $numero): string
{
    return '42'.'2612'.$cnpjFornecedor.'55'.'001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1'.'12345678'.'0';
}

/** NF-e do fornecedor (SC → SC): 10 un × 12,50, ICMS00 17% (vBC 125,00, vICMS 21,25), autorizada. */
function dc6dXml(string $chave, string $cnpjDestinatario, string $cnpjFornecedor = DC6D_CNPJ_FORNECEDOR, string $cStat = '100'): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe>'
        .'<infNFe Id="NFe'.$chave.'" versao="4.00">'
        .'<ide><cUF>42</cUF><natOp>VENDA</natOp><mod>55</mod><serie>1</serie><nNF>'.(int) substr($chave, 25, 9).'</nNF><dhEmi>2026-12-01T10:00:00-03:00</dhEmi><tpNF>1</tpNF></ide>'
        .'<emit><CNPJ>'.$cnpjFornecedor.'</CNPJ><xNome>FORNECEDOR DC6 LTDA</xNome><enderEmit><xLgr>RUA DO FORNECEDOR</xLgr><nro>10</nro>'
        .'<xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF><CEP>88701000</CEP></enderEmit><IE>254998772</IE><CRT>3</CRT></emit>'
        .'<dest><CNPJ>'.$cnpjDestinatario.'</CNPJ><xNome>EMPRESA DC6</xNome><enderDest><UF>SC</UF></enderDest></dest>'
        .'<det nItem="1"><prod><cProd>F1</cProd><cEAN>SEM GTIN</cEAN><xProd>INSUMO DC6</xProd><NCM>39269090</NCM><CFOP>5102</CFOP>'
        .'<uCom>UN</uCom><qCom>10.0000</qCom><vUnCom>12.5000000000</vUnCom><vProd>125.00</vProd><cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib>'
        .'<qTrib>10.0000</qTrib><vUnTrib>12.5000000000</vUnTrib><indTot>1</indTot></prod>'
        .'<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>125.00</vBC><pICMS>17.00</pICMS><vICMS>21.25</vICMS></ICMS00></ICMS></imposto></det>'
        .'<total><ICMSTot><vNF>125.00</vNF></ICMSTot></total>'
        .'</infNFe></NFe><protNFe versao="4.00"><infProt><chNFe>'.$chave.'</chNFe><cStat>'.$cStat.'</cStat></infProt></protNFe></nfeProc>';
}

function dc6dArquivo(string $xml): UploadedFile
{
    return UploadedFile::fake()->createWithContent('nota.xml', $xml);
}

/** NfeService que não vai à SEFAZ: guarda o `dadosNfe` e devolve uma emissão não salva. */
function dc6dEspiao(ArrayObject $cap, string $status = 'enviando'): void
{
    $espiao = new class($cap, $status) extends NfeService {
        public function __construct(private ArrayObject $cap, private string $status)
        {
            parent::__construct(app(CertificadoService::class));
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->cap['biz'] = $businessId;
            $this->cap['dados'] = $dadosNfe;
            $this->cap['n'] = ($this->cap['n'] ?? 0) + 1;

            return (new NfeEmissao())->forceFill(['business_id' => $businessId, 'status' => $this->status, 'numero' => 7, 'motivo' => 'Rejeicao de teste']);
        }
    };
    app()->instance(NfeService::class, $espiao);
    app()->forgetInstance(DevolucaoCompraService::class);
}

/** NF-e de devolução de compra "valendo" para a ocorrência (o que o emissor gravaria). */
function dc6dNotaValendo(int $bizId, int $ocorrenciaId, int $compraId, array $linhas, array $itens, string $status = 'enviando'): NfeEmissao
{
    return NfeEmissao::create([
        'business_id' => $bizId, 'modelo' => '55', 'serie' => '1', 'numero' => random_int(994000, 994899), 'status' => $status, 'valor_total' => 1,
        'metadata' => ['devolucao' => ['area' => 'compra', 'ocorrencia_id' => $ocorrenciaId, 'compra_id' => $compraId, 'linhas' => $linhas, 'itens' => $itens]],
    ]);
}

function dc6dRetrato(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('purchase_lines')->where('id', $t->c['linha'])->value('quantity_returned'), 4),
        'nfe_emissoes' => NfeEmissao::withoutGlobalScopes()->where('business_id', $t->bizId)->count(),
    ];
}

function dc6dVitima(object $t): array
{
    return [
        'devolvido' => (float) DB::table('purchase_lines')->where('id', $t->cOutro['linha'])->value('quantity_returned'),
        'parametros' => DB::table('devolucao_ocorrencias')->where('id', $t->ocOutro->id)->value('fiscal_parametros'),
        'nfe_emissoes' => NfeEmissao::withoutGlobalScopes()->where('business_id', $t->outroBizId)->count(),
        'xml' => Storage::disk('nfe_fiscal')->exists(DevolucaoCompraService::caminhoXml($t->outroBizId, $t->chaveOutro)),
    ];
}

function dc6dErro(callable $fn): ?string
{
    try {
        $fn();

        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
}

/** Conclui uma devolução de `$qtd` un pela rota (com os parâmetros fiscais). */
function dc6dConcluir(object $t, float $qtd, array $extra = []): array
{
    return $t->withHeaders(dc6dJson())->post("/purchase-return/compra/{$t->c['compra']}/concluir", array_merge([
        'itens' => [['purchase_line_id' => $t->c['linha'], 'quantidade' => $qtd]],
        'fiscal' => ['finalidade' => 'comercializacao', 'motivo' => 'Mercadoria com defeito'],
    ], $extra))->assertOk()->json();
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'purchase_lines', 'users', 'nfe_emissoes', 'nfe_dfe_recebidos'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencias', 'fiscal_parametros') || ! Schema::hasColumn('transactions', 'chave_entrada')) {
        $this->markTestSkipped('Colunas da onda 6 ausentes — roda na lane MySQL com as migrations.');
    }

    Storage::fake();
    Storage::fake('nfe_fiscal');
    config([
        'feature-flags.forced_on' => 'useV2ComprasDevolucoes',
        'nfebrasil.entrada_xml_enabled' => false,
        'fiscal.devolucao_compra' => true,
        'fiscal.devolucao_compra_business_ids' => [],
        'fiscal.devolucao_referencia' => 'item',
    ]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // O 98 é a empresa que comprou (destinatário da nota do fornecedor), no Simples. Dentro da transação.
    // O CNPJ que confere o XML (certificado, senão o cadastro) e o que emitiria a devolução são o mesmo.
    DB::table('business')->where('id', $this->bizId)->update(['cnpj' => DC6D_CNPJ_EMPRESA, 'regime' => 1]);
    $this->cnpjEmpresa = (string) \Modules\NfeBrasil\Support\CnpjDoEmitente::resolver($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['cnpj' => $this->cnpjEmpresa]);
    expect($this->cnpjEmpresa)->toHaveLength(14);

    $this->usuario = dc6dUsuario($this->bizId, ['purchase.view', 'purchase.update', 'purchase.delete', 'access_all_locations', 'fiscal.nfe.acoes']);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId, '-DC6');
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 50.0);
    $this->c = dc6dCompra($this->bizId, $this->loc, (int) $this->usuario->id, $this->p, 10.0, 12.50, DC6D_CNPJ_FORNECEDOR);
    $this->chave = dc6dChave(DC6D_CNPJ_FORNECEDOR, random_int(500000, 899999));
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => $this->chave]);
    $this->xml = dc6dXml($this->chave, $this->cnpjEmpresa);

    // ── tenant 99 (vítima): compra com nota, XML guardado e uma ocorrência com parâmetros ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId, '-DC6');
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->cOutro = dc6dCompra($this->outroBizId, $this->locOutro, EstoqueFixture::userId($this->outroBizId), $this->r, 3.0, 40.00, '99888777000166');
    $this->chaveOutro = dc6dChave('99888777000166', random_int(100000, 499999));
    DB::table('transactions')->where('id', $this->cOutro['compra'])->update(['chave_entrada' => $this->chaveOutro]);
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->outroBizId, $this->chaveOutro), dc6dXml($this->chaveOutro, '22333444000155', '99888777000166'));

    dc6dComo($this, $this->usuario);
    $this->ocOutro = app(OcorrenciaDevolucaoCompra::class)->salvarRascunho(
        $this->outroBizId,
        $this->cOutro['compra'],
        [['purchase_line_id' => $this->cOutro['linha'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId), 'fiscal_parametros' => ['finalidade' => 'uso']]
    );

    // ANTES — medido, não assumido.
    $this->antes = ['estoque' => 50.0, 'devolvido' => 0.0, 'nfe_emissoes' => NfeEmissao::withoutGlobalScopes()->where('business_id', $this->bizId)->count()];
    expect(dc6dRetrato($this))->toBe($this->antes);
    $this->vitima = dc6dVitima($this);
});

// ── O XML do fornecedor ───────────────────────────────────────────────────────────────────────

it('UC-DCREG-10 · compra sem nota faz só os lançamentos; com nota e sem XML pede o XML, que é conferido e guardado', function () {
    $svc = app(DevolucaoCompraService::class);

    // Sem XML: a situação pede o XML e a NF-e recusa com a frase da tela.
    expect($svc->situacaoDaCompra($this->bizId, $this->c['compra'])['situacao'])->toBe('sem_xml');

    // XML de outra nota, de outro destinatário ou não autorizado: recusado, nada guardado.
    $url = "/purchase-return/compra/{$this->c['compra']}/xml";
    $outraChave = dc6dChave(DC6D_CNPJ_FORNECEDOR, 900001);
    $this->withHeaders(dc6dJson())->post($url, ['xml' => dc6dArquivo(dc6dXml($outraChave, $this->cnpjEmpresa))])
        ->assertStatus(422)->assertJson(['mensagem' => 'Este XML é da NF-e 900001, e a compra está ligada à NF-e '.(int) substr($this->chave, 25, 9).'.']);
    $this->withHeaders(dc6dJson())->post($url, ['xml' => dc6dArquivo(dc6dXml($this->chave, '22333444000155'))])
        ->assertStatus(422)->assertJson(['mensagem' => 'Esta nota foi emitida para outro CNPJ, não para esta empresa.']);
    $this->withHeaders(dc6dJson())->post($url, ['xml' => dc6dArquivo(dc6dXml($this->chave, $this->cnpjEmpresa, DC6D_CNPJ_FORNECEDOR, '110'))])
        ->assertStatus(422);
    expect(Storage::disk('nfe_fiscal')->exists(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave)))->toBeFalse();

    // O XML certo é guardado e a situação passa a "com XML", com o item ligado à linha (pela ordem).
    $r = $this->withHeaders(dc6dJson())->post($url, ['xml' => dc6dArquivo($this->xml)])->assertOk();
    expect($r->json('fiscal.situacao'))->toBe('com_xml')
        ->and($r->json('fiscal.regime.simples'))->toBeTrue()
        ->and($r->json('fiscal.itens_nota.0.valor_texto'))->toContain('125,00')
        ->and($r->json('fiscal.sugestao'))->toBe([(string) $this->c['linha'] => 1])
        ->and(Storage::disk('nfe_fiscal')->get(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave)))->toBe($this->xml);

    // Compra sem nota: só os lançamentos (o estoque sai), sem NF-e de devolução.
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => null]);
    expect($svc->situacaoDaCompra($this->bizId, $this->c['compra'])['situacao'])->toBe('sem_nota');
    $a = dc6dConcluir($this, 1);
    expect(dc6dRetrato($this))->toMatchArray(['estoque' => 49.0, 'devolvido' => 1.0, 'nfe_emissoes' => $this->antes['nfe_emissoes']])
        ->and(dc6dErro(fn () => $svc->planoDaOcorrencia($this->bizId, (int) $a['ocorrencia']['id'])))->toContain('Compra sem NF-e do fornecedor');

    expect(dc6dVitima($this))->toBe($this->vitima);
});

// ── Plano, dados e prévia ─────────────────────────────────────────────────────────────────────

it('UC-DEVC-12 · [V0] a NF-e da ocorrência declara os itens dela pela fração da nota do fornecedor, e montar não grava nada', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $a = dc6dConcluir($this, 3);
    $ocId = (int) $a['ocorrencia']['id'];
    expect($a['nfe'])->toBeNull();
    $depois = dc6dRetrato($this);
    expect($depois)->toMatchArray(['estoque' => 47.0, 'devolvido' => 3.0]);

    // Os parâmetros foram gravados na ocorrência (decisão do Luiz).
    $salvos = json_decode((string) DB::table('devolucao_ocorrencias')->where('id', $ocId)->value('fiscal_parametros'), true);
    expect($salvos['finalidade'])->toBe('comercializacao')->and($salvos['motivo'])->toBe('Mercadoria com defeito');

    $svc = app(DevolucaoCompraService::class);
    $plano = $svc->planoDaOcorrencia($this->bizId, $ocId);
    $dados = $svc->dadosDaOcorrencia($this->bizId, $ocId);
    $det = $dados['dets'][0];

    // Conta à mão: 3 de 10 → vProd 37,50 · vBC 37,50 · vICMS 21,25 × 3/10 = 6,375 → 6,38 · vNF 37,50.
    expect($plano['itens'])->toBe([1 => 3.0])
        ->and($dados['fin_nfe'])->toBe(4)
        ->and($dados['tp_nf'])->toBe(1)
        ->and($dados['id_dest'])->toBe(1)
        ->and(isset($dados['ref_nfe']))->toBeFalse()
        ->and($dados['nat_op'])->toBe('DEVOLUCAO DE COMPRA PARA COMERCIALIZACAO')
        ->and($det['dfe_referenciado'])->toBe(['chave' => $this->chave, 'n_item' => 1])
        ->and($det['cfop'])->toBe('5202')
        ->and($det['icms']['cst_csosn'])->toBe('900')
        ->and($det['qcom'])->toBe(3.0)
        ->and($det['vprod'])->toBe(37.5)
        ->and($det['icms']['vbc'])->toBe(37.5)
        ->and($det['icms']['vicms'])->toBe(6.38)
        ->and($dados['total']['v_nf'])->toBe(37.5)
        ->and($dados['dest']['cnpj'])->toBe(DC6D_CNPJ_FORNECEDOR)
        ->and($dados['pag'])->toBe([['tpag' => '90', 'vpag' => 0]])
        ->and($dados['metadata']['devolucao'])->toMatchArray([
            'area' => 'compra', 'ocorrencia_id' => $ocId, 'compra_id' => $this->c['compra'], 'chave_origem' => $this->chave,
            'itens' => [1 => 3.0], 'linhas' => [$this->c['linha'] => 3.0],
        ])
        ->and($dados['inf_cpl'])->toContain("ocorrencia {$a['ocorrencia']['numero']}")
        ->and($dados['inf_cpl'])->toContain('Motivo: Mercadoria com defeito.');

    // A prévia pela rota: o mesmo, com os textos formatados pelo servidor.
    $r = $this->withHeaders(dc6dJson())->get("/purchase-return/ocorrencia/{$ocId}/nfe/previa")->assertOk();
    expect($r->json('itens'))->toHaveCount(1)
        ->and($r->json('itens.0.cfop'))->toBe('5202')
        ->and($r->json('itens.0.icms_texto'))->toContain('6,38')
        ->and((float) $r->json('totais.nota'))->toBe(37.5)
        ->and($r->json('totais_texto.nota'))->toContain('37,50')
        ->and($r->json('regime.simples'))->toBeTrue()
        ->and($r->json('referencia'))->toBe('item')
        ->and(collect($r->json('alertas'))->pluck('uc')->all())->toContain('UC-01')
        ->and(array_key_exists('xml', $r->json()))->toBeTrue();

    // Nada gravado por montar o plano, os dados ou a prévia.
    expect(dc6dRetrato($this))->toBe($depois);
    expect(dc6dVitima($this))->toBe($this->vitima);
});

it('UC-DEVC-13 · [V0] não declara duas vezes: a segunda ocorrência vai pela fração acumulada e a trava recusa passar do que voltou', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $a = dc6dConcluir($this, 3);
    $b = dc6dConcluir($this, 2);
    $svc = app(DevolucaoCompraService::class);

    // A NF-e da A declarou o item 1 com 3 un (o que o emissor grava na metadata).
    dc6dNotaValendo($this->bizId, (int) $a['ocorrencia']['id'], $this->c['compra'], [$this->c['linha'] => 3.0], [1 => 3.0]);

    // Conta à mão: B vai de 3 a 5 → vProd 62,50 − 37,50 = 25,00 · vICMS 10,63 − 6,38 = 4,25.
    $dados = $svc->dadosDaOcorrencia($this->bizId, (int) $b['ocorrencia']['id']);
    expect($dados['dets'][0]['qcom'])->toBe(2.0)
        ->and($dados['dets'][0]['vprod'])->toBe(25.0)
        ->and($dados['dets'][0]['icms']['vicms'])->toBe(4.25)
        ->and(round(6.38 + 4.25, 2))->toBe(10.63);

    // Uma nota declarando a linha toda (5) já valendo: a B passaria do que voltou (5) e é recusada.
    dc6dNotaValendo($this->bizId, 0, $this->c['compra'], [$this->c['linha'] => 2.0], [1 => 2.0]);
    expect(dc6dErro(fn () => $svc->planoDaOcorrencia($this->bizId, (int) $b['ocorrencia']['id'])))
        ->toContain('declararia mais do que voltou na compra');
});

// ── Emitir, cancelar e a gaveta ───────────────────────────────────────────────────────────────

it('UC-DEVC-14 · emitir manda o dadosNfe ao emissor uma vez; com a nota valendo a devolução não cancela e a gaveta esconde o cancelar', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $a = dc6dConcluir($this, 3);
    $ocId = (int) $a['ocorrencia']['id'];
    $cap = new ArrayObject();
    dc6dEspiao($cap);

    // A gaveta oferece a NF-e (disponível) e o cancelar da devolução.
    $gaveta = $this->withHeaders(dc6dInertia())->get("/purchase-return?ver={$ocId}")->assertOk()->json('props.detalhe');
    expect($gaveta['nfe']['disponivel'])->toBeTrue()
        ->and($gaveta['nfe']['emitida'])->toBeNull()
        ->and($gaveta['nfe']['fiscal']['situacao'])->toBe('com_xml')
        ->and($gaveta['nfe']['fiscal']['parametros']['motivo'])->toBe('Mercadoria com defeito')
        ->and($gaveta['acoes']['cancelar'])->toBeTrue();

    $r = $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe")->assertOk();
    expect($r->json('nfe.ok'))->toBeTrue()
        ->and($cap['n'])->toBe(1)
        ->and($cap['biz'])->toBe($this->bizId)
        ->and($cap['dados']['tp_nf'])->toBe(1)
        ->and($cap['dados']['metadata']['devolucao']['area'])->toBe('compra')
        ->and($cap['dados']['metadata']['devolucao']['ocorrencia_id'])->toBe($ocId);

    // O que o emissor gravaria: a nota "a caminho" passa a valer para a ocorrência.
    $nota = dc6dNotaValendo($this->bizId, $ocId, $this->c['compra'], [$this->c['linha'] => 3.0], [1 => 3.0]);
    $r2 = $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe")->assertStatus(422);
    expect($r2->json('mensagem'))->toContain("já tem a NF-e de devolução {$nota->numero}")->and($cap['n'])->toBe(1);

    // Cancelar a devolução com a NF-e valendo: recusado, nada muda.
    $antes = dc6dRetrato($this);
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/cancelar", ['motivo' => 'teste'])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => "A {$a['ocorrencia']['numero']} tem a NF-e de devolução nº {$nota->numero} (enviando). Cancele a NF-e antes de cancelar a devolução."]);
    expect(dc6dRetrato($this))->toBe($antes);

    // Parâmetros não mudam com a nota valendo.
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/fiscal", ['fiscal' => ['finalidade' => 'uso']])->assertStatus(422);

    $gaveta = $this->withHeaders(dc6dInertia())->get("/purchase-return?ver={$ocId}")->assertOk()->json('props.detalhe');
    expect($gaveta['nfe']['emitida']['numero'])->toBe((string) $nota->numero)
        ->and($gaveta['nfe']['pode_cancelar'])->toBeFalse()
        ->and($gaveta['acoes']['cancelar'])->toBeFalse();

    // Cancelar a NF-e: só a autorizada.
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe/cancelar", ['justificativa' => 'Erro na quantidade devolvida ao fornecedor'])
        ->assertStatus(422)->assertJson(['mensagem' => 'Só a NF-e de devolução autorizada pode ser cancelada.']);
});

it('UC-DCREG-11 · concluir com emitir_nfe emite a NF-e da ocorrência nova; a devolução fica salva mesmo se a nota for recusada', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $cap = new ArrayObject();
    dc6dEspiao($cap);

    $a = dc6dConcluir($this, 2, ['emitir_nfe' => true]);
    expect($a['nfe']['ok'])->toBeTrue()
        ->and($cap['n'])->toBe(1)
        ->and($cap['dados']['metadata']['devolucao']['ocorrencia_id'])->toBe((int) $a['ocorrencia']['id']);

    // A SEFAZ recusa: a devolução continua salva (estoque saiu) e a resposta traz o motivo.
    dc6dEspiao($cap, 'rejeitada');
    $b = dc6dConcluir($this, 1, ['emitir_nfe' => true]);
    expect($b['ocorrencia']['estado'])->toBe('concluida')
        ->and($b['nfe']['ok'])->toBeFalse()
        ->and($b['nfe']['mensagem'])->toContain('rejeitada')
        ->and(dc6dRetrato($this))->toMatchArray(['estoque' => 47.0, 'devolvido' => 3.0]);
});

it('UC-DEVC-15 · regime e parâmetros na gaveta: guardados na ocorrência, normalizados, e mudam o CFOP', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $a = dc6dConcluir($this, 3);
    $ocId = (int) $a['ocorrencia']['id'];

    $r = $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/fiscal", ['fiscal' => [
        'finalidade' => 'industrializacao', 'motivo' => 'Fora de especificação', 'st_modo' => 'inventado',
        'contribuinte_ipi' => true, 'itens_nota' => [$this->c['linha'] => 1],
    ]])->assertOk();
    expect($r->json('parametros'))->toMatchArray([
        'finalidade' => 'industrializacao', 'motivo' => 'Fora de especificação', 'st_modo' => 'outro', 'contribuinte_ipi' => true,
    ]);

    $dados = app(DevolucaoCompraService::class)->dadosDaOcorrencia($this->bizId, $ocId);
    expect($dados['dets'][0]['cfop'])->toBe('5201')
        ->and($dados['nat_op'])->toBe('DEVOLUCAO DE COMPRA PARA INDUSTRIALIZACAO')
        ->and($dados['metadata']['devolucao']['parametros']['itens_nota'])->toBe([$this->c['linha'] => 1]);
});

// ── Tier 0, flag e permissão ──────────────────────────────────────────────────────────────────

it('UC-DEVC-12 · [T0] a ocorrência, a compra e a nota de outra empresa não são achadas, nem pela rota', function () {
    $oc = (int) $this->ocOutro->id;
    $this->withHeaders(dc6dJson())->get("/purchase-return/ocorrencia/{$oc}/nfe/previa")->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$oc}/nfe")->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$oc}/fiscal", ['fiscal' => ['finalidade' => 'ativo']])->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$oc}/nfe/cancelar", ['justificativa' => 'Justificativa com mais de quinze letras'])->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/compra/{$this->cOutro['compra']}/xml", ['xml' => dc6dArquivo($this->xml)])->assertNotFound();

    $svc = app(DevolucaoCompraService::class);
    expect(dc6dErro(fn () => $svc->planoDaOcorrencia($this->bizId, $oc)))->toContain('não encontrada nesta empresa')
        ->and(dc6dErro(fn () => $svc->situacaoDaCompra($this->bizId, $this->cOutro['compra'])))->toContain('não encontrada nesta empresa')
        ->and($svc->nfeDaOcorrencia($this->bizId, $oc))->toBeNull();

    // O XML do 99 não é lido pelo 98 mesmo com a mesma chave na compra do 98.
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => $this->chaveOutro]);
    expect($svc->situacaoDaCompra($this->bizId, $this->c['compra'])['situacao'])->toBe('sem_xml');

    expect(dc6dVitima($this))->toBe($this->vitima);
});

it('UC-DEVC-12 · flag desligada: rotas 404 e a gaveta sem a seção; sem a permissão fiscal: 403 e sem a seção', function () {
    Storage::disk('nfe_fiscal')->put(DevolucaoCompraService::caminhoXml($this->bizId, $this->chave), $this->xml);
    $a = dc6dConcluir($this, 1);
    $ocId = (int) $a['ocorrencia']['id'];

    config(['fiscal.devolucao_compra' => false]);
    $this->withHeaders(dc6dJson())->get("/purchase-return/ocorrencia/{$ocId}/nfe/previa")->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe")->assertNotFound();
    $this->withHeaders(dc6dJson())->post("/purchase-return/compra/{$this->c['compra']}/xml", ['xml' => dc6dArquivo($this->xml)])->assertNotFound();
    expect($this->withHeaders(dc6dInertia())->get("/purchase-return?ver={$ocId}")->assertOk()->json('props.detalhe.nfe'))->toBeNull();

    // Ligada só para outra empresa: o 98 continua sem.
    config(['fiscal.devolucao_compra' => true, 'fiscal.devolucao_compra_business_ids' => [$this->outroBizId]]);
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe")->assertNotFound();

    config(['fiscal.devolucao_compra_business_ids' => []]);
    $semFiscal = dc6dUsuario($this->bizId, ['purchase.view', 'purchase.update', 'purchase.delete', 'access_all_locations']);
    dc6dComo($this, $semFiscal);
    $this->withHeaders(dc6dJson())->post("/purchase-return/ocorrencia/{$ocId}/nfe")->assertForbidden();
    expect($this->withHeaders(dc6dInertia())->get("/purchase-return?ver={$ocId}")->assertOk()->json('props.detalhe.nfe'))->toBeNull();

    // Sem a permissão fiscal, os parâmetros mandados ao concluir são ignorados (e a devolução sai).
    $b = dc6dConcluir($this, 1, ['fiscal' => ['finalidade' => 'ativo'], 'emitir_nfe' => true]);
    expect($b['nfe'])->toBeNull()
        ->and(DB::table('devolucao_ocorrencias')->where('id', $b['ocorrencia']['id'])->value('fiscal_parametros'))->toBeNull();
});

<?php

declare(strict_types=1);

use App\Business;
use App\Domain\Fsm\SideEffects\CancelarVendaCascade;
use App\Domain\Fsm\SideEffects\EmitirNovaAposCancelamento;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\VendaNaoCancelavelException;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\SpedIcmsIpiGeneratorService;
use Modules\NfeBrasil\Events\NFCeAutorizada;
use Modules\NfeBrasil\Events\NFeAutorizada;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DanfeService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeInutilizacaoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\DTO\NfseResultado;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Services\NfseEmissaoService;
use NFePHP\NFe\Tools;
use Tests\Support\EstoqueFixture;

/**
 * Casos de uso fiscais do QA (dezembro/2026): uma venda, uma nota; a nota cancelada na SEFAZ fica
 * cancelada aqui; NF-e e NFC-e numeram cada uma na sua sequência; a venda com nota não some.
 *
 * Só a borda externa é dublada (SEFAZ, provedor de NFS-e, certificado). Empresa fictícia de teste.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

const QAF_CHAVE = '35261211222333000181550770000005011000005016'; // modelo 55, série 77, nº 501
const QAF_CNPJ = '11222333000181'; // pii-allowlist (CNPJ fictício de documentação)

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasColumn('nfe_emissoes', 'retry_count')
        || ! Schema::hasColumn('nfse_emissoes', 'idempotency_key') || ! Schema::hasTable('nfse_provider_configs')) {
        $this->markTestSkipped('Schema fiscal ausente (NfeBrasil + NFSe em MySQL).');
    }
    Http::fake();
    Http::preventStrayRequests();
    Mail::fake();
    Event::fake([NFeAutorizada::class, NFCeAutorizada::class]);
    Storage::fake('nfe_fiscal');
    Storage::fake('local');
    $danfe = Mockery::mock(DanfeService::class);
    $danfe->shouldReceive('salvar')->andReturnNull();
    app()->instance(DanfeService::class, $danfe);

    $this->biz = (int) $this->seededTenant()->id;
    expect($this->biz)->not->toBeIn([1, 4]);
    $this->loc = EstoqueFixture::locationId($this->biz, 'QAF');
});

afterEach(function () {
    Carbon::setTestNow();
    Mockery::close();
});

// ── Apoio ───────────────────────────────────────────────────────────────────────────────────────

function qafCertificado(): CertificadoService
{
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn([
        'pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => now()->addYear(), 'source' => 'teste',
    ]);

    return $cert;
}

/** @param list<string> $permissoes */
function qafEntrar(object $t, array $permissoes): object
{
    $u = $t->usuarioComPermissoes($permissoes);
    $negocio = Business::findOrFail($t->biz)->forceFill([
        'date_format' => 'd/m/Y', 'time_format' => 24, 'currency_precision' => 2, 'quantity_precision' => 2,
        'enabled_modules' => [], 'ref_no_prefixes' => [], 'enable_rp' => 0,
    ]);

    return $t->actingAs($u)->withSession([
        'user' => ['id' => $u->id, 'business_id' => $t->biz],
        'business' => $negocio,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

/** @return array<string,string> */
function qafAjax(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function qafContato(int $biz): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'created_by' => EstoqueFixture::userId($biz), 'type' => 'customer',
        'name' => 'Cliente QA fiscal', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Venda de 3 unidades com a baixa já feita: entraram 10, saldo 7. */
function qafVendaComEstoque(object $t): array
{
    $p = EstoqueFixture::singleProduct($t->biz);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'location_id' => $t->loc, 'type' => 'purchase', 'status' => 'received',
        'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'total_before_tax' => 125, 'final_total' => 125,
        'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 10,
        'purchase_price' => 12.5, 'purchase_price_inc_tax' => 12.5, 'item_tax' => 0, 'quantity_sold' => 3,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $venda = EstoqueFixture::saleWithLine($p, 0, $t->loc, 3.0, 20.0);
    DB::table('transactions')->where('id', $venda['transaction_id'])->update([
        'payment_status' => 'due', 'contact_id' => qafContato($t->biz), 'invoice_no' => 'QAF-' . uniqid(),
    ]);
    DB::table('transaction_sell_lines_purchase_lines')->insert([
        'sell_line_id' => $venda['sell_line_id'], 'purchase_line_id' => $lote, 'quantity' => 3,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    EstoqueFixture::setStock($p, 0, $t->loc, 7.0);

    return ['p' => $p, 'tx' => $venda['transaction_id']];
}

function qafVenda(object $t, float $total, string $data, string $status = 'final', ?string $subStatus = null): int
{
    $p = EstoqueFixture::singleProduct($t->biz, false);
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'location_id' => $t->loc, 'type' => 'sell', 'status' => $status, 'sub_status' => $subStatus,
        'payment_status' => 'due', 'contact_id' => qafContato($t->biz), 'invoice_no' => 'QAF-' . uniqid(),
        'transaction_date' => $data, 'total_before_tax' => $total, 'final_total' => $total,
        'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $tx, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => $total, 'unit_price_inc_tax' => $total, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $tx;
}

/** @param array<string,mixed> $campos */
function qafNfe(int $biz, array $campos = []): NfeEmissao
{
    return NfeEmissao::withoutGlobalScopes()->create($campos + [ // SUPERADMIN: fixture da empresa de teste
        'business_id' => $biz, 'modelo' => '55', 'serie' => '77', 'numero' => 501, 'status' => 'autorizada',
        'chave_44' => QAF_CHAVE, 'valor_total' => 60, 'tp_emis' => 1, 'emitido_em' => now(),
        'metadata' => ['nProt' => '135260000000501'],
    ]);
}

/** @param array<string,mixed> $campos */
function qafNfse(int $biz, int $tx, array $campos = []): int
{
    return (int) DB::table('nfse_emissoes')->insertGetId($campos + [
        'business_id' => $biz, 'transaction_id' => $tx, 'numero' => '801', 'serie' => '1', 'competencia' => '2026-12-01',
        'tomador_nome' => 'Cliente QA fiscal', 'descricao' => 'Serviço', 'valor_servicos' => 60, 'status' => 'emitida',
        'idempotency_key' => hash('sha256', uniqid('qaf', true)), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function qafConfigurarNfse(int $biz): void
{
    DB::table('nfse_provider_configs')->where('business_id', $biz)->delete();
    DB::table('nfse_provider_configs')->insert([
        'business_id' => $biz, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707', 'serie_default' => '1',
        'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.05, 'ambiente' => 'homologacao',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('certificadoAtivo')->andReturn((new NfeCertificado())->forceFill(['valido_ate' => '2030-01-01', 'ativo' => true]));
    $cert->shouldReceive('carregarCertificado')->andReturn(['pfx_binary' => 'x', 'senha' => 'x']);
    app()->instance(CertificadoService::class, $cert);
}

/** Provedor de NFS-e que autoriza tudo, com número crescente. */
function qafProvedorNfse(): NfseProviderInterface
{
    return new class implements NfseProviderInterface
    {
        private int $n = 900;

        public function emitir(NfseEmissaoPayload $payload): NfseResultado
        {
            $this->n++;

            return NfseResultado::sucesso((string) $this->n, "CHAVE{$this->n}");
        }

        public function consultar(string $protocolo): NfseResultado
        {
            return NfseResultado::erro('não usado');
        }

        public function cancelar(string $numero, string $motivo): bool
        {
            return true;
        }
    };
}

function qafMotor(): MotorTributarioService
{
    return new class extends MotorTributarioService
    {
        public function calcularComDestino(
            ProdutoFiscalContext $produto,
            int $businessId,
            string $ufOrigem,
            string $ufDestino,
            ?float $aliquotaInternaDestino = null,
            ?bool $destinatarioContribuinte = null,
            ?int $operacaoId = null,
            ?string $dataEmissao = null,
        ): TributoCalculado {
            return new TributoCalculado(
                cfop: '5102', csosn: '102', cst: null, aliquota_icms: 0.0, aliquota_pis: 0.0, aliquota_cofins: 0.0,
                aliquota_ipi: 0.0, valor_icms: 0.0, valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0, nivel_usado: 4,
            );
        }
    };
}

function qafRetornoEvento(string $cstat, string $motivo): string
{
    return '<retEnvEvento xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.00"><idLote>1</idLote><tpAmb>2</tpAmb>'
        . '<cStat>128</cStat><xMotivo>Lote de Evento Processado</xMotivo><retEvento versao="1.00"><infEvento>'
        . "<tpAmb>2</tpAmb><cOrgao>35</cOrgao><cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo><chNFe>" . QAF_CHAVE . '</chNFe>'
        . '<tpEvento>110111</tpEvento><nSeqEvento>1</nSeqEvento><dhRegEvento>2026-12-24T10:00:00-03:00</dhRegEvento>'
        . '</infEvento></retEvento></retEnvEvento>';
}

function qafSituacao(string $cstat, string $motivo, string $chave = QAF_CHAVE, bool $comProtocolo = false): string
{
    $protocolo = $comProtocolo
        ? "<protNFe versao=\"4.00\"><infProt><tpAmb>2</tpAmb><chNFe>{$chave}</chNFe><dhRecbto>2026-12-24T10:00:00-03:00</dhRecbto>"
            . "<nProt>135260000000777</nProt><digVal>x</digVal><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe>"
        : '';

    return '<retConsSitNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><tpAmb>2</tpAmb>'
        . "<cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo><cUF>35</cUF><chNFe>{$chave}</chNFe>{$protocolo}</retConsSitNFe>";
}

function qafLoteAutorizado(string $xml): string
{
    preg_match('/Id="NFe(\d{44})"/', $xml, $m);

    return '<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><tpAmb>2</tpAmb><cStat>104</cStat>'
        . "<xMotivo>Lote processado</xMotivo><protNFe versao=\"4.00\"><infProt><tpAmb>2</tpAmb><chNFe>{$m[1]}</chNFe>"
        . '<dhRecbto>2026-12-24T10:00:00-03:00</dhRecbto><nProt>135260000000778</nProt><digVal>x</digVal>'
        . '<cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe></retEnviNFe>';
}

/** @return array<string,mixed> */
function qafEmitente(int $crt = 3): array
{
    return [
        'uf' => 'SP', 'cod_municipio' => '3550308', 'municipio' => 'SAO PAULO', 'cnpj' => QAF_CNPJ,
        'razao_social' => 'EMPRESA TESTE QA LTDA', 'nome_fantasia' => 'TESTE', 'ie' => '110042490114', 'crt' => $crt,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '01001000', 'ambiente' => 2,
    ];
}

/** NfeService real com a SEFAZ dublada e o emitente completo (a empresa de teste não tem endereço). */
function qafEmissor(Tools $tools, int $crt = 1): NfeService
{
    return new class($tools, $crt) extends NfeService
    {
        public function __construct(Tools $tools, private int $crt)
        {
            parent::__construct(qafCertificado(), fn () => $tools, qafMotor());
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            return parent::emitir($businessId, ['emit' => qafEmitente($this->crt)] + $dadosNfe);
        }
    };
}

/** XML da nota de origem (55/77/501), pelo mesmo montador da emissão. */
function qafXmlOrigem(int $biz): string
{
    $origem = new NfeEmissao();
    $origem->forceFill(['business_id' => $biz, 'modelo' => '55', 'serie' => '77', 'numero' => 501, 'tp_emis' => 1]);
    $negocio = (object) ['id' => $biz, 'cidade_id' => 0, 'regime' => 3, 'ambiente' => 2, 'numero_serie_nfe' => '77'];
    $dados = [
        'modelo' => '55', 'nat_op' => 'VENDA',
        'dest' => [
            'nome' => 'CLIENTE TESTE LTDA', 'cnpj' => QAF_CNPJ, 'ind_ie_dest' => '9', 'logradouro' => 'AV DO CLIENTE',
            'numero' => '200', 'bairro' => 'CENTRO', 'municipio' => 'SAO PAULO', 'cod_municipio' => '3550308', 'uf' => 'SP', 'cep' => '01310100',
        ],
        'dets' => [[
            'cprod' => 'SKU1', 'xprod' => 'PRODUTO 1', 'ncm' => '61091000', 'cfop' => '5102', 'ucom' => 'UN',
            'qcom' => 10, 'vuncom' => 100, 'vprod' => 1000,
            'icms' => ['cst_csosn' => '00', 'orig' => 0, 'modbc' => 3, 'vbc' => 1000, 'picms' => 18, 'vicms' => 180],
            'pis' => ['cst' => '01', 'vbc' => 1000, 'ppis' => 1.65, 'vpis' => 16.50],
            'cofins' => ['cst' => '01', 'vbc' => 1000, 'pcofins' => 7.60, 'vcofins' => 76.00],
        ]],
        'total' => [
            'v_prod' => 1000, 'v_bc_icms' => 1000, 'v_icms' => 180, 'v_pis' => 16.5, 'v_cofins' => 76, 'v_nf' => 1000,
            'v_desc' => 0, 'v_frete' => 0,
        ],
        'pag' => [['tpag' => '01', 'vpag' => 1000]],
        'valor_total' => 1000,
    ];
    $montar = new ReflectionMethod(NfeService::class, 'buildXml');

    return (string) $montar->invoke(new NfeService(qafCertificado()), $negocio, $origem, $dados, qafEmitente());
}

/** Nota de origem autorizada, com o XML guardado, pronta para devolver. */
function qafOrigemComXml(object $t): NfeEmissao
{
    DB::table('business')->where('id', $t->biz)->update(['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 501]);
    $xml = qafXmlOrigem($t->biz);
    preg_match('/Id="NFe(\d{44})"/', $xml, $m);
    Storage::disk('nfe_fiscal')->put('nfe-brasil/qaf/origem.xml', $xml);

    return qafNfe($t->biz, ['xml_path' => 'nfe-brasil/qaf/origem.xml', 'chave_44' => $m[1], 'valor_total' => 1000]);
}

/** Configuração fiscal mínima para a venda virar nota. */
function qafConfigurarVenda(object $t): void
{
    DB::table('nfe_business_configs')->where('business_id', $t->biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $t->biz, 'regime' => 'simples',
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102']),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('business')->where('id', $t->biz)->update([
        'numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 501, 'numero_serie_nfce' => 77, 'ultimo_numero_nfce' => 120,
    ]);
}

// ── Venda com nota não some ────────────────────────────────────────────────────────────────────

it('venda com nota autorizada não é excluída: a venda, o estoque e a nota ficam', function (string $rota) {
    $v = qafVendaComEstoque($this);
    $nota = qafNfe($this->biz, ['transaction_id' => $v['tx']]);

    $r = qafEntrar($this, ['sell.delete', 'sell.view', 'direct_sell.delete', 'access_all_locations'])
        ->withHeaders(qafAjax())->delete(sprintf($rota, $v['tx']));

    expect($r->json('success'))->toBeFalsy()
        ->and(DB::table('transactions')->where('id', $v['tx'])->exists())->toBeTrue()
        ->and(EstoqueFixture::currentStock($v['p'], 0, $this->loc))->toBe(7.0)
        ->and($nota->fresh()->status)->toBe('autorizada');
})->with(['pela lista de vendas' => ['/sells/%d'], 'pelo caixa' => ['/pos/%d']]);

// ── NFS-e da venda ─────────────────────────────────────────────────────────────────────────────

it('a virada do mês não deixa a mesma venda ganhar uma segunda NFS-e', function () {
    Bus::fake([EmitirNfseJob::class]);
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 1000, '2026-12-28 10:00:00');

    Carbon::setTestNow('2026-12-28 11:00:00');
    qafEntrar($this, ['nfse.emit'])->postJson("/nfse/transactions/{$tx}/emitir")->assertStatus(202);
    $emissor = new NfseEmissaoService(qafProvedorNfse());
    Bus::assertDispatched(EmitirNfseJob::class, function (EmitirNfseJob $job) use ($emissor) {
        $emissor->emitir($job->payload);

        return true;
    });

    Carbon::setTestNow('2027-01-04 09:00:00');
    qafEntrar($this, ['nfse.emit'])->postJson("/nfse/transactions/{$tx}/emitir")->assertStatus(409);

    $notas = DB::table('nfse_emissoes')->where('transaction_id', $tx)->where('status', 'emitida')->get();
    expect($notas)->toHaveCount(1)
        ->and((float) $notas->sum('valor_servicos'))->toBe(1000.0);
});

it('venda que já tem NFS-e emitida recusa outra pelo botão, mesmo de valor menor', function () {
    Bus::fake([EmitirNfseJob::class]);
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 1000, now()->toDateTimeString());
    qafNfse($this->biz, $tx, ['valor_servicos' => 400]);

    qafEntrar($this, ['nfse.emit'])->postJson("/nfse/transactions/{$tx}/emitir")->assertStatus(409);

    Bus::assertNotDispatched(EmitirNfseJob::class);
});

it('pelo formulário, a soma das NFS-e da venda não passa do total dela', function () {
    Bus::fake([EmitirNfseJob::class]);
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 1000, now()->toDateTimeString());
    qafNfse($this->biz, $tx, ['valor_servicos' => 400]);
    $form = fn (float $valor) => [
        'competencia' => now()->format('Y-m'), 'tomador_nome' => 'Cliente QA fiscal', 'descricao' => 'Outro serviço',
        'lc116_codigo' => '1.05', 'valor_servicos' => $valor, 'aliquota_iss' => 0.05, 'transaction_id' => $tx,
    ];

    qafEntrar($this, ['nfse.emit'])->postJson('/nfse/emitir', $form(700))->assertStatus(422);
    Bus::assertNotDispatched(EmitirNfseJob::class);

    // Segunda nota de outro serviço da mesma venda, dentro do total: continua permitida.
    qafEntrar($this, ['nfse.emit'])->post('/nfse/emitir', $form(600))->assertRedirect();
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
});

it('a competência da NFS-e é o mês da venda, não o mês em que o botão foi apertado', function () {
    Bus::fake([EmitirNfseJob::class]);
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 500, '2026-11-28 10:00:00');
    Carbon::setTestNow('2026-12-10 09:00:00');

    qafEntrar($this, ['nfse.emit'])->postJson("/nfse/transactions/{$tx}/emitir")->assertStatus(202);

    Bus::assertDispatched(EmitirNfseJob::class, fn (EmitirNfseJob $job) => $job->payload->competencia->format('Y-m') === '2026-11');
});

it('no dia 31, a competência de um mês de 30 dias não pula para o mês seguinte', function () {
    qafConfigurarNfse($this->biz);
    Carbon::setTestNow('2026-12-31 09:00:00');

    $payload = (new NfseEmissaoService(qafProvedorNfse()))->montarPayload([
        'competencia' => '2026-11', 'tomador_nome' => 'Cliente QA fiscal', 'descricao' => 'Serviço',
        'lc116_codigo' => '1.05', 'valor_servicos' => 100, 'aliquota_iss' => 0.05,
    ], $this->biz);

    expect($payload->competencia->toDateString())->toBe('2026-11-01');
});

it('venda com NFS-e emitida não cancela: pede para cancelar a NFS-e antes e nada muda', function () {
    $v = qafVendaComEstoque($this);
    $nfse = qafNfse($this->biz, $v['tx'], ['numero' => '802']);

    $pendencias = app(CancelamentoDaVenda::class)->pendencias($this->biz, $v['tx']);
    expect(implode(' ', $pendencias))->toContain('NFS-e 802')->toContain('Cancele a NFS-e antes');

    expect(fn () => (new CancelarVendaCascade())->execute(Transaction::findOrFail($v['tx']), ['motivo' => 'Cliente desistiu da compra']))
        ->toThrow(VendaNaoCancelavelException::class);
    expect(DB::table('transactions')->where('id', $v['tx'])->value('status'))->toBe('final')
        ->and(EstoqueFixture::currentStock($v['p'], 0, $this->loc))->toBe(7.0)
        ->and(DB::table('nfse_emissoes')->where('id', $nfse)->value('status'))->toBe('emitida');
});

it('NFS-e cancelada libera emitir de novo a mesma nota da venda, e a cancelada fica guardada', function () {
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 300, now()->toDateTimeString());
    $emissor = new NfseEmissaoService(qafProvedorNfse());
    $payload = $emissor->montarPayload([
        'competencia' => now()->format('Y-m'), 'tomador_nome' => 'Cliente QA fiscal', 'descricao' => 'Serviço',
        'lc116_codigo' => '1.05', 'valor_servicos' => 300, 'aliquota_iss' => 0.05, 'transaction_id' => $tx,
    ], $this->biz);

    $primeira = $emissor->emitir($payload);
    $primeira->update(['status' => 'cancelada']);
    $segunda = $emissor->emitir($payload);

    expect($segunda->id)->not->toBe($primeira->id)
        ->and($segunda->status)->toBe('emitida')
        ->and($primeira->fresh()->status)->toBe('cancelada');
});

// ── Cancelamento da NF-e ───────────────────────────────────────────────────────────────────────

it('cancelamento que a SEFAZ registrou e a resposta se perdeu é reconhecido na segunda tentativa', function () {
    $nota = qafNfe($this->biz);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('sefazCancela')->once()->andThrow(new RuntimeException('Operation timed out'));
    $tools->shouldReceive('sefazCancela')->once()->andReturn(qafRetornoEvento('573', 'Rejeicao: Duplicidade de evento'));
    $tools->shouldReceive('sefazConsultaChave')->andReturn(qafSituacao('101', 'Cancelamento de NF-e homologado'));
    $svc = new NfeService(qafCertificado(), fn () => $tools);

    expect(fn () => $svc->cancelar($this->biz, $nota->id, 'Cliente desistiu da compra'))->toThrow(RuntimeException::class);
    expect($nota->fresh()->status)->toBe('autorizada');

    $evento = $svc->cancelar($this->biz, $nota->id, 'Cliente desistiu da compra');

    expect($nota->fresh()->status)->toBe('cancelada')
        ->and($evento->status)->toBe('autorizado');
});

it('evento duplicado de nota que segue autorizada na SEFAZ não vira cancelada aqui', function () {
    $nota = qafNfe($this->biz);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('sefazCancela')->andReturn(qafRetornoEvento('573', 'Rejeicao: Duplicidade de evento'));
    $tools->shouldReceive('sefazConsultaChave')->andReturn(qafSituacao('100', 'Autorizado o uso da NF-e', comProtocolo: true));

    expect(fn () => (new NfeService(qafCertificado(), fn () => $tools))->cancelar($this->biz, $nota->id, 'Cliente desistiu da compra'))
        ->toThrow(RuntimeException::class);
    expect($nota->fresh()->status)->toBe('autorizada');
});

it('cancelamento homologado fora do prazo (155) deixa a nota cancelada', function () {
    $nota = qafNfe($this->biz);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('sefazCancela')->once()->andReturn(qafRetornoEvento('155', 'Cancelamento homologado fora de prazo'));

    $evento = (new NfeService(qafCertificado(), fn () => $tools))->cancelar($this->biz, $nota->id, 'Cliente desistiu da compra');

    expect($nota->fresh()->status)->toBe('cancelada')
        ->and($evento->status)->toBe('autorizado');
});

// ── Inutilização ───────────────────────────────────────────────────────────────────────────────

it('a inutilização sai com o CNPJ e a UF da empresa', function () {
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11.222.333/0001-81', 'tax_number_1' => '11.222.333/0001-81']); // pii-allowlist (CNPJ fictício de documentação)
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $config = null;
    app()->instance(NfeInutilizacaoService::class, new NfeInutilizacaoService(qafCertificado(), function (string $json) use (&$config) {
        $config = json_decode($json, true);
        $tools = Mockery::mock(Tools::class);
        $tools->shouldReceive('model');
        $tools->shouldReceive('sefazInutiliza')->andReturn(
            '<retInutNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><infInut><tpAmb>2</tpAmb><cStat>102</cStat>'
            . '<xMotivo>Inutilizacao de numero homologado</xMotivo></infInut></retInutNFe>'
        );

        return $tools;
    }));

    qafEntrar($this, ['fiscal.nfe.acoes', 'fiscal.nfe.view'])->post('/fiscal/acoes/nfe/inutilizar', [
        'modelo' => '55', 'serie' => '77', 'numero_de' => 10, 'numero_ate' => 12, 'justificativa' => 'Falha no sistema emissor do cliente',
    ]);

    expect($config)->not->toBeNull()
        ->and($config['cnpj'])->toBe(QAF_CNPJ)
        ->and($config['siglaUF'])->toBe('SC')
        ->and(DB::table('nfe_inutilizacoes')->where('business_id', $this->biz)->where('serie', '77')->where('status', 'autorizado')->count())->toBe(1);
});

it('número da série de uma filial é inutilizado com o CNPJ e a UF da filial', function () {
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11.222.333/0001-81']); // pii-allowlist (CNPJ fictício de documentação)
    DB::table('business_locations')->where('id', $this->loc)->update(['cnpj' => '11222333000262', 'state' => 'PR']); // pii-allowlist (CNPJ fictício de documentação)
    DB::table('nfe_locais_emissores')->insert([
        'business_id' => $this->biz, 'location_id' => $this->loc, 'serie_nfe' => '88', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $config = null;
    $svc = new NfeInutilizacaoService(qafCertificado(), function (string $json) use (&$config) {
        $config = json_decode($json, true);
        $tools = Mockery::mock(Tools::class);
        $tools->shouldReceive('model');
        $tools->shouldReceive('sefazInutiliza')->andReturn('<r><cStat>102</cStat><xMotivo>ok</xMotivo></r>');

        return $tools;
    });

    $svc->inutilizar($this->biz, '55', '88', 5, 5, 'Falha no sistema emissor do cliente');

    expect($config['cnpj'])->toBe('11222333000262')->and($config['siglaUF'])->toBe('PR'); // pii-allowlist (CNPJ fictício de documentação)
});

it('o SPED abre com o CNPJ e a UF da empresa', function () {
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11.222.333/0001-81']); // pii-allowlist (CNPJ fictício de documentação)
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);

    $arquivo = app(SpedIcmsIpiGeneratorService::class)->gerar($this->biz, 2026, 11);
    $abertura = explode('|', strtok($arquivo, "\r\n"));

    expect($abertura[1])->toBe('0000')
        ->and($abertura[7])->toBe(QAF_CNPJ)
        ->and($abertura[9])->toBe('SC');
});

// ── Devolução ──────────────────────────────────────────────────────────────────────────────────

it('devolução sem resposta da SEFAZ é consultada antes de sair outra: fica uma só, autorizada', function () {
    $origem = qafOrigemComXml($this);
    $envios = [];
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
    $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(function (array $xmls) use (&$envios) {
        $envios[] = $xmls[0];
        if (count($envios) === 1) {
            throw new RuntimeException('servidor fechou a conexao');
        }

        return qafLoteAutorizado($xmls[0]);
    });
    $tools->shouldReceive('sefazConsultaChave')->andReturnUsing(fn (string $chave) => qafSituacao('100', 'Autorizado o uso da NF-e', $chave, true));
    app()->instance(NfeService::class, qafEmissor($tools, 3));

    foreach ([1, 2] as $clique) {
        qafEntrar($this, ['fiscal.nfe.acoes', 'fiscal.nfe.view'])->post("/fiscal/acoes/nfe/{$origem->id}/devolucao", ['itens' => [1 => 10]]);
    }

    $devolucoes = NfeEmissao::withoutGlobalScopes()->where('business_id', $this->biz)->where('id', '>', $origem->id)->get(); // SUPERADMIN: leitura do teste
    expect($devolucoes)->toHaveCount(1)
        ->and($devolucoes[0]->status)->toBe('autorizada')
        ->and($envios)->toHaveCount(1);
});

it('a mesma devolução pedida duas vezes seguidas devolve a quantidade uma vez só', function () {
    $origem = qafOrigemComXml($this);
    $numero = 600;
    app()->instance(NfeService::class, new class(qafCertificado(), $numero) extends NfeService
    {
        public function __construct(CertificadoService $cert, private int $proximo)
        {
            parent::__construct($cert);
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            return qafNfe($businessId, [
                'numero' => $this->proximo++, 'chave_44' => null, 'valor_total' => $dadosNfe['valor_total'],
                'metadata' => $dadosNfe['metadata'],
            ]);
        }
    });

    foreach ([1, 2] as $clique) {
        qafEntrar($this, ['fiscal.nfe.acoes', 'fiscal.nfe.view'])->post("/fiscal/acoes/nfe/{$origem->id}/devolucao", ['itens' => [1 => 2]]);
    }
    expect(app(DevolucaoService::class)->saldoDevolvido($this->biz, $origem->id))->toBe([1 => 2.0]);

    // Outra devolução igual, mais tarde, é uma devolução nova.
    $this->travel(10)->minutes();
    qafEntrar($this, ['fiscal.nfe.acoes', 'fiscal.nfe.view'])->post("/fiscal/acoes/nfe/{$origem->id}/devolucao", ['itens' => [1 => 2]]);
    expect(app(DevolucaoService::class)->saldoDevolvido($this->biz, $origem->id))->toBe([1 => 4.0]);
});

// ── Numeração ──────────────────────────────────────────────────────────────────────────────────

it('com a chave desligada, NF-e e NFC-e seguem na mesma sequência de sempre', function () {
    DB::table('business')->where('id', $this->biz)->update([
        'numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 500, 'numero_serie_nfce' => 3, 'ultimo_numero_nfce' => 9,
    ]);

    expect(config('fiscal.nfce_contador_proprio'))->toBeFalse()
        ->and(NfeService::colunaUltimoNumero('65'))->toBe('ultimo_numero_nfe')
        ->and(NfeService::serieDoNegocio(DB::table('business')->where('id', $this->biz)->first(), '65'))->toBe('77')
        ->and((new NfeService(qafCertificado()))->proximoNumeroLocked($this->biz, '65', '77'))->toBe(501);
});

it('com a chave ligada, NF-e e NFC-e da mesma série seguem cada uma a sua sequência', function () {
    config(['fiscal.nfce_contador_proprio' => true]);
    DB::table('business')->where('id', $this->biz)->update([
        'numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 500, 'numero_serie_nfce' => 77, 'ultimo_numero_nfce' => 0,
    ]);
    qafNfe($this->biz, ['numero' => 500]);
    qafNfe($this->biz, ['modelo' => '65', 'numero' => 120]);

    $svc = new NfeService(qafCertificado());
    expect($svc->proximoNumeroLocked($this->biz, '65', '77'))->toBe(121)
        ->and($svc->proximoNumeroLocked($this->biz, '55', '77'))->toBe(501);
});

it('o acerto do contador só grava com --aplicar e parte do maior número já usado por modelo', function (array $antes, array $notas, array $depois) {
    config(['fiscal.nfce_contador_proprio' => true]);
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->delete(); // sobra de outro teste da lane (volta no rollback)
    DB::table('business')->where('id', $this->biz)->update($antes);
    foreach ($notas as $nota) {
        qafNfe($this->biz, $nota);
    }

    $colunas = array_keys($antes);
    $this->artisan('nfe:acertar-contador-nfce', ['--business' => $this->biz])->assertSuccessful();
    expect(array_map('intval', (array) DB::table('business')->where('id', $this->biz)->first($colunas)))->toBe($antes);

    $this->artisan('nfe:acertar-contador-nfce', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();
    $gravado = DB::table('business')->where('id', $this->biz)->first($colunas);
    $this->artisan('nfe:acertar-contador-nfce', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();
    expect(DB::table('business')->where('id', $this->biz)->first($colunas))->toEqual($gravado); // rodar de novo não muda nada

    $negocio = DB::table('business')->where('id', $this->biz)->first();
    $svc = new NfeService(qafCertificado());
    expect((string) $negocio->numero_serie_nfce)->toBe($depois['serie_nfce'])
        ->and($svc->proximoNumeroLocked($this->biz, '65', $depois['serie_nfce']))->toBe($depois['proxima_nfce'])
        ->and($svc->proximoNumeroLocked($this->biz, '55', (string) $negocio->numero_serie_nfe))->toBe($depois['proxima_nfe']);
})->with([
    'emite as duas, contador da NF-e empurrado pela NFC-e' => [
        ['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 503, 'numero_serie_nfce' => 1, 'ultimo_numero_nfce' => 0],
        [['numero' => 500], ['modelo' => '65', 'numero' => 501], ['modelo' => '65', 'numero' => 502], ['modelo' => '65', 'numero' => 503]],
        ['serie_nfce' => '77', 'proxima_nfce' => 504, 'proxima_nfe' => 501],
    ],
    'há número no meio que não é de NFC-e nossa: a NF-e não volta' => [
        ['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 503, 'numero_serie_nfce' => 1, 'ultimo_numero_nfce' => 0],
        [['numero' => 500], ['modelo' => '65', 'numero' => 503]],
        ['serie_nfce' => '77', 'proxima_nfce' => 504, 'proxima_nfe' => 504],
    ],
    'só NFC-e aqui: a NF-e não volta, porque o número antigo dela pode ser de outro sistema' => [
        ['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 40, 'numero_serie_nfce' => 1, 'ultimo_numero_nfce' => 0],
        [['modelo' => '65', 'numero' => 40]],
        ['serie_nfce' => '77', 'proxima_nfce' => 41, 'proxima_nfe' => 41],
    ],
    'NFC-e já configurada e nunca emitida aqui: mantém a série e o último número informados' => [
        ['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 10, 'numero_serie_nfce' => 3, 'ultimo_numero_nfce' => 8000],
        [['numero' => 10]],
        ['serie_nfce' => '3', 'proxima_nfce' => 8001, 'proxima_nfe' => 11],
    ],
    'nunca emitiu NFC-e nem configurou: segue a série que valia até aqui' => [
        ['numero_serie_nfe' => 77, 'ultimo_numero_nfe' => 10, 'numero_serie_nfce' => 1, 'ultimo_numero_nfce' => 0],
        [['numero' => 10]],
        ['serie_nfce' => '77', 'proxima_nfce' => 1, 'proxima_nfe' => 11],
    ],
]);

it('com a chave ligada, NFC-e autorizada anda só o contador dela', function () {
    config(['fiscal.nfce_contador_proprio' => true]);
    qafConfigurarVenda($this);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
    $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(fn (array $xmls) => qafLoteAutorizado($xmls[0]));

    $nota = qafEmissor($tools)->emitirParaTransaction(Transaction::findOrFail(qafVenda($this, 60, now()->toDateTimeString())), '65');

    $negocio = DB::table('business')->where('id', $this->biz)->first();
    expect($nota->status)->toBe('autorizada')
        ->and((int) $nota->numero)->toBe(121)
        ->and((int) $negocio->ultimo_numero_nfce)->toBe(121)
        ->and((int) $negocio->ultimo_numero_nfe)->toBe(501)
        // O arquivo leva o modelo: a NF-e 77-121 não grava por cima desta.
        ->and($nota->xml_path)->toBe("nfe-brasil/{$this->biz}/notas/65-77-121.xml");
});

it('NFC-e sem resposta não vira autorizada com a chave da NF-e de mesmo número', function () {
    qafConfigurarVenda($this);
    $tx = qafVenda($this, 60, now()->toDateTimeString());
    $nfce = qafNfe($this->biz, ['modelo' => '65', 'status' => 'erro_envio', 'chave_44' => null, 'transaction_id' => $tx, 'metadata' => null]);
    // Arquivo com o nome antigo (sem modelo), que ficou com o XML da NF-e 501.
    Storage::disk('nfe_fiscal')->put("nfe-brasil/{$this->biz}/notas/77-501.xml", qafXmlOrigem($this->biz));
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
    $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(fn (array $xmls) => qafLoteAutorizado($xmls[0]));
    $tools->shouldReceive('sefazConsultaChave')->andReturnUsing(fn (string $chave) => qafSituacao('100', 'Autorizado o uso da NF-e', $chave, true));

    try {
        qafEmissor($tools)->retransmitir($this->biz, $nfce->id);
    } catch (RuntimeException) {
        // recusar também serve: o que não pode é a NFC-e herdar a chave da NF-e
    }

    $nfce->refresh();
    expect($nfce->status)->not->toBe('autorizada')
        ->and(substr((string) $nfce->chave_44, 20, 2))->not->toBe('55');
});

it('UC-FNFE-145 · retransmitir com o cliente sem CPF ou CNPJ é recusado, e a nota antiga continua na venda', function () {
    qafConfigurarVenda($this);
    $tx = qafVenda($this, 60, now()->toDateTimeString());
    DB::table('contacts')->where('id', DB::table('transactions')->where('id', $tx)->value('contact_id'))->update(['tax_number' => null, 'cpf_cnpj' => null, 'is_default' => 0]);
    $antiga = qafNfe($this->biz, ['modelo' => '55', 'status' => 'rejeitada', 'cstat' => '232', 'transaction_id' => $tx, 'metadata' => null]);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldNotReceive('sefazEnviaLote');

    expect(fn () => qafEmissor($tools)->retransmitir($this->biz, $antiga->id))->toThrow(RuntimeException::class, 'sem CPF/CNPJ');

    $antiga->refresh();
    expect($antiga->status)->toBe('rejeitada')
        ->and((int) $antiga->transaction_id)->toBe($tx)
        ->and($antiga->metadata['original_transaction_id'] ?? null)->toBeNull()
        ->and(NfeEmissao::where('business_id', $this->biz)->where('transaction_id', $tx)->count())->toBe(1);
});

// ── Só venda fechada vira nota ─────────────────────────────────────────────────────────────────

it('venda que não está fechada não emite nota pelo botão', function (string $status, ?string $subStatus) {
    Bus::fake([EmitirNfseJob::class]);
    qafConfigurarVenda($this);
    qafConfigurarNfse($this->biz);
    $tx = qafVenda($this, 100, now()->toDateTimeString(), $status, $subStatus);
    $emissor = new class(qafCertificado(), null, qafMotor()) extends NfeService
    {
        public int $emitidas = 0;

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->emitidas++;

            return qafNfe($businessId, ['numero' => 700, 'chave_44' => null]);
        }
    };
    app()->instance(NfeService::class, $emissor);

    qafEntrar($this, ['nfebrasil.emit.manage', 'nfse.emit'])
        ->postJson("/nfe-brasil/transactions/{$tx}/emitir", ['modelo' => '65'])->assertStatus(422);
    qafEntrar($this, ['nfebrasil.emit.manage', 'nfse.emit'])
        ->postJson("/nfse/transactions/{$tx}/emitir")->assertStatus(422);

    expect($emissor->emitidas)->toBe(0);
    Bus::assertNotDispatched(EmitirNfseJob::class);
})->with(['cancelada' => ['cancelled', null], 'orçamento' => ['draft', 'quotation']]);

// ── Cancelar só a nota e reemitir ──────────────────────────────────────────────────────────────

it('com a nota cancelada, o botão emite outra na mesma venda e a cancelada fica guardada', function () {
    qafConfigurarVenda($this);
    $tx = qafVenda($this, 60, now()->toDateTimeString());
    // A NF-e pede o CPF ou CNPJ e o endereço do cliente (UC-FNFE-145 e 154).
    DB::table('contacts')->where('id', DB::table('transactions')->where('id', $tx)->value('contact_id'))->update(['tax_number' => '529.982.247-25', 'address_line_1' => 'Rua D', 'neighborhood' => 'Centro', 'city' => 'Tubarao', 'state' => 'SC']); // pii-allowlist (documento fictício)
    $cancelada = qafNfe($this->biz, ['transaction_id' => $tx, 'status' => 'cancelada']);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
    $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(fn (array $xmls) => qafLoteAutorizado($xmls[0]));
    app()->instance(NfeService::class, qafEmissor($tools));

    qafEntrar($this, ['nfebrasil.emit.manage'])->postJson("/nfe-brasil/transactions/{$tx}/emitir", ['modelo' => '55'])->assertOk();

    $nova = NfeEmissao::withoutGlobalScopes()->where('business_id', $this->biz)->where('transaction_id', $tx)->sole(); // SUPERADMIN: leitura do teste
    $cancelada->refresh();
    expect($nova->status)->toBe('autorizada')
        ->and((int) $nova->numero)->toBe(502)
        ->and($cancelada->status)->toBe('cancelada')
        ->and((int) $cancelada->metadata['original_transaction_id'])->toBe($tx);
});

it('a emissão automática não refaz sozinha a nota que alguém cancelou', function () {
    qafConfigurarVenda($this);
    $tx = qafVenda($this, 60, now()->toDateTimeString());
    qafNfe($this->biz, ['transaction_id' => $tx, 'status' => 'cancelada']);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldNotReceive('sefazEnviaLote');

    expect(fn () => qafEmissor($tools)->emitirParaTransaction(Transaction::findOrFail($tx), '65'))
        ->toThrow(RuntimeException::class, 'foi cancelada');
});

it('reemitir depois de cancelar a nota não duplica a venda no faturamento', function () {
    $tx = qafVenda($this, 60, now()->toDateTimeString());
    $cancelada = qafNfe($this->biz, ['transaction_id' => $tx, 'status' => 'cancelada']);
    $faturado = fn () => (float) DB::table('transactions')->where('business_id', $this->biz)
        ->where('type', 'sell')->where('status', 'final')->sum('final_total');
    $antes = $faturado();

    (new EmitirNovaAposCancelamento())->execute(Transaction::findOrFail($tx), ['motivo' => 'Dado do cliente errado']);

    expect($faturado())->toBe($antes)
        ->and($cancelada->fresh()->status)->toBe('cancelada');
});

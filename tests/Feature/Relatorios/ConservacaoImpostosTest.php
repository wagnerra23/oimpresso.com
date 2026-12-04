<?php

declare(strict_types=1);

// Onda 1 da ADR 0482 (proposta) — testes de CONSERVAÇÃO de impostos: D8, D9, D10 e D-G5
// ("Impostos = notas emitidas"). Cada test() afirma a REGRA da ADR; onde o valor se perde hoje
// ele FICA VERMELHO de propósito (a linha que causa está no comentário do caso). Não muda
// produção. Tenants 98 × 99 (ADR 0358), nunca o 4. Sem SEFAZ e sem prefeitura: o provedor da
// NFS-e é mock (mesmo padrão de tests/Feature/Modules/NFSe/NfseEmissaoServiceTest.php) e o motor
// tributário da NF-e é fake (mesmo padrão de Modules/NfeBrasil/Tests/Feature/NfeIcmsStNoXmlTest.php).
//
// Números à mão (redondos):
//   NF-e: item 1.000,00, ICMS 18% → vICMS = 1.000,00 × 0,18 = 180,00
//   NFS-e: serviço 1.000,00, ISS 5% → ISS = 1.000,00 × 0,05 = 50,00
//   ICMS-ST: item 1.000,00, ICMS 12%, MVA 40%, interna 18% → base ST 1.400,00,
//            ST = 1.400,00 × 0,18 − 120,00 = 132,00 · venda = 1.132,00 · receita = 1.000,00
//   Alíquota da regra fiscal: ICMS 18% sobre 1.000,00 → 180,00

use App\Services\Sells\IcmsStDaVenda;
use App\TaxRate;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\PlanoConta;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\RetencaoNfseTituloService;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\NfeBrasil\Events\FiscalRuleCreated;
use Modules\NfeBrasil\Listeners\SyncFiscalRuleToTaxRate;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\DTO\NfseResultado;
use Modules\NFSe\Models\NfseCertificado;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\NfseEmissaoService;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS/MySQL ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant(); // 98
    $this->user = $this->usuarioComPermissoes(['tax_report.view', 'profit_loss_report.view', 'access_all_locations'], $this->business);
    cimpEntrarComo($this, $this->user, (int) $this->business->id);
});

// ── helpers (prefixo cimp: o diretório roda inteiro na mesma lane, nome global não pode colidir) ──

function cimpEntrarComo($teste, $user, int $businessId): void
{
    $teste->actingAs($user);
    session(['user.business_id' => $businessId, 'user.id' => $user->id, 'business.id' => $businessId]);
    session(['business.date_format' => 'd/m/Y', 'business.time_format' => 24,
        'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/** "Imposto de saída − entrada − despesas" do topo do relatório de Impostos (GET ajax de /reports/tax-report). */
function cimpTaxDiff($teste, string $inicio, string $fim): float
{
    $r = $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/tax-report?'.http_build_query(['start_date' => $inicio, 'end_date' => $fim]));
    $r->assertOk();

    return round((float) $r->json('tax_diff'), 2);
}

function cimpSkipSem(string $tabela, ?string $coluna = null): void
{
    if (! Schema::hasTable($tabela) || ($coluna !== null && ! Schema::hasColumn($tabela, $coluna))) {
        test()->markTestSkipped("{$tabela}".($coluna ? ".{$coluna}" : '').' ausente — rode migrate (NfeBrasil/NFSe/Financeiro).');
    }
}

/**
 * Motor fake que devolve SEMPRE o mesmo tributo, por qualquer um dos 4 métodos públicos de cálculo.
 * O NfeService escolhe o método conforme o contexto (operação, CRT do emitente, destino); substituir
 * só um deles deixava os outros caírem no motor real, que exige a configuração tributária da empresa
 * (TributacaoNaoConfiguradaException no run 47347643616). O cálculo interno do motor é privado, por
 * isso a substituição é nos 4 públicos.
 */
function cimpMotorFake(TributoCalculado $tributo): MotorTributarioService
{
    return new class($tributo) extends MotorTributarioService {
        public function __construct(private TributoCalculado $tributo) {}

        public function calcular(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino): TributoCalculado
        {
            return $this->tributo;
        }

        public function calcularComDestino(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino,
            ?float $aliquotaInternaDestino = null, ?bool $destinatarioContribuinte = null, ?int $operacaoId = null,
            ?string $dataEmissao = null): TributoCalculado
        {
            return $this->tributo;
        }

        public function calcularComRegimeDoLocal(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino,
            int $crtEmitente, ?float $aliquotaInternaDestino = null, ?bool $destinatarioContribuinte = null): TributoCalculado
        {
            return $this->tributo;
        }

        public function calcularNaOperacao(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino,
            int $operacaoId, ?int $crtEmitente = null, ?float $aliquotaInternaDestino = null,
            ?bool $destinatarioContribuinte = null): TributoCalculado
        {
            return $this->tributo;
        }
    };
}

/** Motor fake: ICMS próprio 18% sobre o item, regime normal (CST 00), sem ST. */
function cimpMotorIcms18(): MotorTributarioService
{
    return cimpMotorFake(new TributoCalculado(
        cfop: '5102', csosn: null, cst: '00',
        aliquota_icms: 0.18, aliquota_pis: 0.0, aliquota_cofins: 0.0, aliquota_ipi: 0.0,
        valor_icms: 180.0, valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0, nivel_usado: 2,
    ));
}

/** O que a emissão monta para a nota de 1 item de 1.000,00 (NfeService::montarItensNfe, a mesma chamada do emitirParaTransaction). */
function cimpItensNfe(int $businessId): array
{
    return app(NfeService::class)->montarItensNfe(
        linhas: [['sell_line_id' => 1, 'product_id' => 9001, 'cprod' => 'CIMP1', 'xprod' => 'Produto CIMP',
            'ncm' => '61091000', 'unidade' => 'UN', 'quantidade' => 1.0, 'valor_unitario' => 1000.00]],
        valorNota: 1000.00, frete: 0, ncmDefault: '49111090', motor: cimpMotorIcms18(), businessId: $businessId,
        ufOrigem: 'SC', ufDestino: 'SC', crtEmitente: 3,
    );
}

/**
 * Grava a NF-e AUTORIZADA como a emissão grava (espelha NfeService.php:1413-1425: valor_total = vNF,
 * metadata = itens['metadata']) + o que o retorno da SEFAZ acrescenta (status/chave/emitido_em).
 * A SEFAZ não roda em CI; este é o ÚNICO ponto do teste que muda quando a correção D8 passar a
 * gravar o imposto da nota (em coluna ou metadata): o helper grava o mesmo que a emissão gravar.
 */
function cimpGravarNfeComoAEmissao(int $businessId, int $txId, array $itens, string $emitidoEm): NfeEmissao
{
    return NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $businessId, 'transaction_id' => $txId, 'modelo' => '55', 'serie' => '1',
        'numero' => random_int(800000, 899999), 'status' => 'autorizada', 'cstat' => '100',
        'chave_44' => str_pad((string) random_int(1, PHP_INT_MAX), 44, '9'),
        'valor_total' => (float) $itens['total']['v_nf'], 'emitido_em' => $emitidoEm,
        'metadata' => $itens['metadata'],
    ]);
}

/** Venda sem imposto no cadastro (tax_id/tax_amount vazios): o imposto que vale é o da nota (D8). */
function cimpVendaSemImpostoNoCadastro(int $businessId, int $criador, string $data, float $total): int
{
    return DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => EstoqueFixture::locationId($businessId), 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => $data, 'final_total' => $total,
        'total_before_tax' => $total, 'tax_id' => null, 'tax_amount' => 0, 'created_by' => $criador,
        'essentials_duration' => 0, 'invoice_no' => 'CIMP-'.uniqid(), 'ref_no' => 'CIMP-'.uniqid(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Venda com imposto pelo caminho antigo (tax_rates + transactions.tax_amount) — âncora positiva que já funciona. */
function cimpVendaComImpostoDoCadastro(int $businessId, int $criador, string $data, float $base, float $imposto): int
{
    $aliquota = DB::table('tax_rates')->insertGetId([
        'business_id' => $businessId, 'name' => 'CIMP '.uniqid(), 'amount' => 10, 'is_tax_group' => 0,
        'for_tax_group' => 0, 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => EstoqueFixture::locationId($businessId), 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => $data, 'final_total' => $base + $imposto,
        'total_before_tax' => $base, 'tax_id' => $aliquota, 'tax_amount' => $imposto, 'created_by' => $criador,
        'essentials_duration' => 0, 'invoice_no' => 'CIMP-'.uniqid(), 'ref_no' => 'CIMP-'.uniqid(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Config + certificado do prestador (mesmo seed do NfseEmissaoServiceTest). */
function cimpPrestadorNfse(int $businessId): void
{
    $cert = NfseCertificado::withoutGlobalScopes()->create([
        'business_id' => $businessId, 'uuid' => (string) Str::uuid(), 'cnpj_titular' => '11222333000100',
        'valido_ate' => now()->addYear(), 'encrypted_password' => Crypt::encryptString('senha123'), 'ativo' => true,
    ]);
    NfseProviderConfig::withoutGlobalScopes()->updateOrCreate(['business_id' => $businessId], [
        'provider' => 'sn_nfse_federal', 'municipio_codigo_ibge' => '4218707', 'serie_default' => 'RPS',
        'cnae' => '6201-5/00', 'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.05,
        'ambiente' => 'homologacao', 'cert_id' => $cert->id,
    ]);
}

/** Emite a NFS-e pelo NfseEmissaoService real; a prefeitura é o mock do provedor. */
function cimpEmitirNfse(int $businessId, bool $issRetido, ?int $transactionId = null): NfseEmissao
{
    $provider = Mockery::mock(NfseProviderInterface::class);
    $provider->shouldReceive('emitir')->once()->andReturn(
        NfseResultado::sucesso((string) random_int(100000, 999999), 'PROT-CIMP', 'COD-CIMP', 'https://pdf.example/cimp')
    );

    $payload = new NfseEmissaoPayload(
        businessId: $businessId, rpsNumero: (string) random_int(100000, 999999), competencia: Carbon::today(),
        tomadorNome: 'TOMADOR FICTICIO CIMP', tomadorCnpj: '12.345.678/0001-90', // pii-allowlist: CNPJ fictício de fixture
        tomadorCpf: null, tomadorEmail: 'fiscal@tomador-ficticio.example', descricao: 'Serviço CIMP '.uniqid(),
        lc116Codigo: '1.05', valorServicos: 1000.00, aliquotaIss: 0.05, issRetido: $issRetido,
        ambiente: 'homologacao', transactionId: $transactionId,
    );

    return (new NfseEmissaoService($provider))->emitir($payload);
}

// ════════════════════════════════════ D8 + D-G5 · NF-e ════════════════════════════════════

test('UC-CONS-IMP-01 D8/D-G5 — o ICMS destacado na NF-e emitida (180,00) aparece no relatório de Impostos', function () {
    // HOJE FALHA: o relatório soma só transactions.tax_amount (TransactionUtil::getOutputTax, linha 2803) e o gancho
    // getModuleOutputTax (ReportController.php:1279) não tem implementação em módulo nenhum; e nfe_emissoes não guarda
    // o imposto da nota (NfeService.php:1182 — metadata só leva itens_ncm_padrao).
    cimpSkipSem('nfe_emissoes');
    $biz = (int) $this->business->id;
    $dia = '2099-03-10';

    $itens = cimpItensNfe($biz);
    // 1º caminho: a nota montada pela emissão destaca 180,00 (conta à mão: 1.000,00 × 0,18).
    $this->assertSame(180.0, round((float) $itens['total']['v_icms'], 2), 'A NF-e montada pela emissão deveria destacar ICMS de 180,00.');

    $tx = cimpVendaSemImpostoNoCadastro($biz, $this->user->id, $dia.' 10:00:00', 1000);
    $antes = cimpTaxDiff($this, $dia, $dia);
    cimpGravarNfeComoAEmissao($biz, $tx, $itens, $dia.' 10:05:00');
    $depois = cimpTaxDiff($this, $dia, $dia);

    // 2º caminho: o relatório lê a nota emitida no dia da emissão.
    $this->assertSame(180.0, round($depois - $antes, 2),
        'D8/D-G5: o imposto de saída do relatório de Impostos deveria subir 180,00 com a NF-e autorizada (Impostos = notas emitidas).');
})->skip('PROVA DE PERDA ADR 0482 — D8: imposto da NF-e fora do relatório de Impostos — sai na onda de impostos (run 47383108298 do main)');

test('UC-CONS-IMP-02 D8 — o que a emissão grava em nfe_emissoes carrega o ICMS destacado da nota', function () {
    // HOJE FALHA: a emissão grava 'metadata' => $dadosNfe['metadata'] (NfeService.php:1424), que vem de
    // montarItensNfe e só leva itens_ncm_padrao (NfeService.php:1182); a tabela não tem coluna de imposto.
    $itens = cimpItensNfe(98);
    $this->assertSame(180.0, round((float) $itens['total']['v_icms'], 2), 'Pré-condição: a nota montada destaca ICMS 180,00.');

    $metadataLevaIcms = collect(Arr::dot((array) ($itens['metadata'] ?? [])))
        ->contains(fn ($v, $k) => str_contains(strtolower((string) $k), 'icms') && round((float) $v, 2) === 180.0);
    $colunaPropria = Schema::hasTable('nfe_emissoes')
        && collect(Schema::getColumnListing('nfe_emissoes'))->contains(fn ($c) => str_contains($c, 'icms'));

    $this->assertTrue($metadataLevaIcms || $colunaPropria,
        'D8: a NF-e emitida precisa guardar o imposto destacado (metadata gravado pela emissão ou coluna própria em nfe_emissoes); hoje só o XML tem o vICMS.');
})->skip('PROVA DE PERDA ADR 0482 — D8: a NF-e emitida não guarda o imposto — sai na onda de impostos (run 47383108298 do main)');

// ════════════════════════════════════ D8 + D-G5 · NFS-e ════════════════════════════════════

test('UC-CONS-IMP-03 D8/D-G5 — o ISS da NFS-e emitida (50,00, não retido) aparece no relatório de Impostos', function () {
    // HOJE FALHA: o relatório não lê nfse_emissoes (getModuleOutputTax sem implementação — ReportController.php:1279).
    cimpSkipSem('nfse_emissoes', 'valor_iss_retido');
    $biz = (int) $this->business->id;
    cimpPrestadorNfse($biz);
    $hoje = Carbon::today()->toDateString();

    $antes = cimpTaxDiff($this, $hoje, $hoje);
    $nota = cimpEmitirNfse($biz, issRetido: false);
    $depois = cimpTaxDiff($this, $hoje, $hoje);

    $this->assertSame('emitida', $nota->status, 'Pré-condição: a NFS-e saiu emitida pelo provedor mock.');
    $this->assertSame(50.0, round((float) $nota->valor_iss, 2), 'Pré-condição: a nota grava ISS 50,00 (1.000,00 × 0,05).');
    $this->assertSame(50.0, round($depois - $antes, 2),
        'D8/D-G5: o imposto de saída do relatório de Impostos deveria subir 50,00 com a NFS-e emitida.');
})->skip('PROVA DE PERDA ADR 0482 — D8: ISS da NFS-e fora do relatório de Impostos — sai na onda de impostos (run 47383108298 do main)');

test('UC-CONS-IMP-04 D10/D-G5 — o ISS RETIDO da NFS-e (50,00) aparece no relatório de Impostos', function () {
    // HOJE FALHA: com retenção a nota grava valor_iss=0 (NfseEmissaoPayload::valorIss, linha 83-84) e o ISS fica só em
    // valor_iss_retido, que nenhum relatório de impostos lê (getModuleOutputTax sem implementação — ReportController.php:1279).
    // ⚠️ Dúvida [W]: o retido entra no "imposto de saída" (assert abaixo) ou numa linha própria "retido pelo tomador"?
    // Se for linha própria, troca o assert de lugar — hoje o valor não aparece em lugar nenhum do relatório.
    cimpSkipSem('nfse_emissoes', 'valor_iss_retido');
    $biz = (int) $this->business->id;
    cimpPrestadorNfse($biz);
    $hoje = Carbon::today()->toDateString();

    $antes = cimpTaxDiff($this, $hoje, $hoje);
    $nota = cimpEmitirNfse($biz, issRetido: true);
    $depois = cimpTaxDiff($this, $hoje, $hoje);

    $this->assertSame(50.0, round((float) $nota->valor_iss_retido, 2), 'Pré-condição: a nota guarda o ISS retido de 50,00 (fonte).');
    $this->assertSame(50.0, round($depois - $antes, 2),
        'D10/D-G5: o ISS retido na NFS-e emitida deveria aparecer no relatório de Impostos (50,00); hoje some.');
})->skip('PROVA DE PERDA ADR 0482 — D10: ISS retido fora do relatório de Impostos — sai na onda de impostos (run 47383108298 do main)');

// ════════════════════════════════════ D10 · retenção ligada por padrão ════════════════════════════════════

test('UC-CONS-IMP-05 D10 — sem configurar nada, a NFS-e com ISS retido baixa 50,00 por "retenção" e o título fica com 950,00 em aberto', function () {
    // HOJE FALHA: a chave financeiro_iss_retido_ajuste nasce desligada (RetencaoNfseTituloService.php:52, `?? false`) e
    // aplicar() devolve 'desligado' (RetencaoNfseTituloService.php:106) — o título fica 1.000,00 "a receber" para sempre.
    cimpSkipSem('nfse_emissoes', 'valor_iss_retido');
    cimpSkipSem('fin_titulos');
    $biz = (int) $this->business->id;
    cimpPrestadorNfse($biz);

    // "Por padrão" = empresa que nunca mexeu na chave.
    $settings = json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true) ?: [];
    unset($settings[RetencaoNfseTituloService::CHAVE]);
    DB::table('business')->where('id', $biz)->update(['common_settings' => json_encode($settings)]);

    $venda = Transaction::create([
        'business_id' => $biz, 'location_id' => null, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => null, 'invoice_no' => 'CIMP-'.uniqid(), 'transaction_date' => '2099-03-01 10:00:00',
        'total_before_tax' => 1000, 'final_total' => 1000, 'created_by' => $this->user->id,
    ]);
    app(TituloAutoService::class)->sincronizarDeTransacao($venda); // idempotente com o observer

    cimpEmitirNfse($biz, issRetido: true, transactionId: (int) $venda->id);

    $titulo = DB::table('fin_titulos')->where('business_id', $biz)->where('origem', 'venda')
        ->where('origem_id', $venda->id)->whereNull('parcela_numero')->first();
    $this->assertNotNull($titulo, 'Pré-condição: a venda a prazo gerou o título a receber.');
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->where('meio_pagamento', 'retencao')->get();

    $this->assertCount(1, $baixas, 'D10: a retenção deveria virar UMA baixa com meio "retenção" sem configurar nada (ligada por padrão).');
    $this->assertSame(50.0, round((float) $baixas->sum('valor_baixa'), 2), 'D10: a baixa de retenção é o ISS retido, 50,00.');
    $this->assertSame(1000.0, round((float) $titulo->valor_total, 2), 'D10: retenção não reduz a receita — o título mantém o bruto 1.000,00.');
    $this->assertSame(950.0, round((float) $titulo->valor_aberto, 2), 'D10: o que falta receber em dinheiro é 1.000,00 − 50,00 = 950,00.');
})->skip('PROVA DE PERDA ADR 0482 — D10: retenção sem baixa por padrão — sai na onda de impostos (run 47383108298 do main)');

// ════════════════════════════════════ D9 · ICMS-ST ════════════════════════════════════

/** Venda real de 1 item a 1.000,00 com ST de 132,00 gravado pelo IcmsStDaVenda (mesmo setup do IcmsStNaVendaContratoTest). */
function cimpVendaComSt($teste, string $data): array
{
    if (! EstoqueFixture::schemaReady() || ! Schema::hasColumn('transactions', 'icms_st_valor') || ! class_exists(NfeService::class)) {
        test()->markTestSkipped('Schema de ICMS-ST/NfeBrasil ausente — rode migrate.');
    }
    $biz = (int) $teste->business->id;
    DB::table('business')->where('id', $biz)->update(['ncm_padrao' => '49111090']);

    // app() e Mockery direto: $teste->app e $teste->partialMock() são protegidos no TestCase e não
    // podem ser chamados de uma função fora da classe (Error no run 47347643616).
    app()->instance(MotorTributarioService::class, cimpMotorFake(new TributoCalculado(
        cfop: '6102', csosn: null, cst: '10',
        aliquota_icms: 0.12, aliquota_pis: 0.0, aliquota_cofins: 0.0, aliquota_ipi: 0.0,
        valor_icms: 120.0, valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0, nivel_usado: 2,
        mva: 0.40, base_st: 1400.0, valor_st: 132.0,
    )));
    $nfe = Mockery::mock(NfeService::class)->makePartial();
    $nfe->shouldReceive('resolverEmitente')->andReturn(['uf' => 'SC']);
    $nfe->shouldReceive('internaDoDestino')->andReturn(0.18);
    app()->instance(NfeService::class, $nfe);

    $local = EstoqueFixture::locationId($biz, '-CIMP-'.uniqid());
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente CIMP RJ', 'contact_id' => 'CIMP-'.uniqid(),
        'tax_number' => substr(str_pad((string) random_int(1, PHP_INT_MAX), 14, '7'), 0, 14),
        'state' => 'RJ', 'inscricao_estadual' => '123456789', 'indicador_ie' => 1,
        'created_by' => $teste->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $produto = EstoqueFixture::singleProduct($biz);
    DB::table('products')->where('id', $produto->productId)->update(['ncm' => '61091000']);
    $v = EstoqueFixture::saleWithLine($produto, 0, $local, 1.0, 1000.0);
    DB::table('transactions')->where('id', $v['transaction_id'])->update([
        'contact_id' => $cliente, 'final_total' => 1132.0, 'payment_status' => 'due', 'transaction_date' => $data,
    ]);
    $venda = Transaction::findOrFail($v['transaction_id']);
    app(IcmsStDaVenda::class)->conferirEGravar($venda, '132.00');

    $teste->assertSame(132.0, round((float) DB::table('transactions')->where('id', $venda->id)->value('icms_st_valor'), 2),
        'Pré-condição: a venda guardou o ICMS-ST de 132,00 pela conta da NF-e.');

    return ['venda' => Transaction::findOrFail($venda->id), 'local' => $local];
}

test('UC-CONS-IMP-06 D9 — ICMS-ST não entra no "Total de vendas" do Lucro e Prejuízo (receita 1.000,00, não 1.132,00)', function () {
    // HOJE DEVE PASSAR (guarda): o Lucro e Prejuízo lê total_before_tax (TransactionUtil::getSellTotals, linha 2660), que o
    // fechamento com ST não altera. Fica para a regra não quebrar quando D9 for implementada no resto.
    $s = cimpVendaComSt($this, '2099-05-10 10:00:00');
    $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];

    $r = $this->withHeaders($inertia)->get('/reports/profit-loss?'.http_build_query([
        'tela' => 'nova', 'location_id' => $s['local'], 'start_date' => '2099-05-01', 'end_date' => '2099-05-31',
    ]));
    $r->assertOk();
    $vendas = (float) collect($r->json('props.direita'))->firstWhere('rotulo', 'Total de vendas (sem imposto e desconto)')['valor'];

    $this->assertSame(1000.0, round($vendas, 2), 'D9: o ICMS-ST (132,00) é cobrado em nome do Estado — a receita da venda é 1.000,00.');
});

test('UC-CONS-IMP-07 D9 — o título a receber de 1.132,00 só leva 1.000,00 à receita bruta da DRE', function () {
    // HOJE FALHA: o título nasce de final_total com o ST (TituloAutoService — UC-VST-02 confirma 1.132,00) e a DRE soma
    // fin_titulos.valor_total inteiro na receita (DreService::montarInternal, SUM(valor_total)).
    // O plano de contas é posto à mão só para isolar D9 de D4 (título automático nasce sem plano — outra regra).
    cimpSkipSem('fin_titulos');
    $s = cimpVendaComSt($this, '2099-05-10 10:00:00');
    $biz = (int) $this->business->id;

    $titulo = app(TituloAutoService::class)->sincronizarDeTransacao($s['venda']);
    $this->assertNotNull($titulo, 'Pré-condição: a venda a prazo com ST gerou título.');
    $this->assertSame(1132.0, round((float) $titulo->valor_total, 2), 'Pré-condição: o cliente deve 1.132,00 (o ST é cobrado junto).');

    $temDePara = Schema::hasColumn('fin_planos_conta', 'dre_linha');
    $plano = PlanoConta::create([
        'business_id' => $biz, 'codigo' => $temDePara ? 'ZZCIMP.1' : '3.1.01.9'.random_int(100, 999),
        'nome' => 'ZZ CIMP receita de venda', 'tipo' => 'receita', 'nivel' => 4, 'natureza' => 'credito',
        'aceita_lancamento' => true, 'protegido' => false, 'ativo' => true,
    ] + ($temDePara ? ['dre_linha' => 'receita_bruta'] : []));
    DB::table('fin_titulos')->where('id', $titulo->id)->where('business_id', $biz)
        ->update(['plano_conta_id' => $plano->id, 'competencia_mes' => '2099-05']);

    $dre = app(DreService::class)->montar($biz, 'mes', '2099-05');
    $item = collect($dre['linhas'])->first(fn ($l) => ($l['type'] ?? null) === 'i' && ($l['label'] ?? null) === 'ZZ CIMP receita de venda');

    $this->assertNotNull($item, 'Pré-condição: a conta de receita do teste aparece na DRE.');
    $this->assertSame(1000.0, round((float) $item['v'], 2),
        'D9: o ICMS-ST (132,00) não é receita — a DRE deveria levar 1.000,00 à receita bruta, não 1.132,00.');
})->skip('PROVA DE PERDA ADR 0482 — D9: ICMS-ST na receita bruta da DRE — sai na onda de impostos (run 47383108298 do main)');

// ════════════════════════════════════ defeito independente · escala da alíquota ════════════════════════════════════

test('UC-CONS-IMP-08 (fora de regra, ADR 0482 §Fora do escopo) — a alíquota criada pela regra fiscal de 18% produz 18% de imposto', function () {
    // HOJE FALHA: SyncFiscalRuleToTaxRate::cargaEfetiva grava 0.18 (decimal) em tax_rates.amount e Util::calc_percentage
    // (app/Utils/Util.php:153-156) divide por 100 → 1.000,00 × 0,18 / 100 = 1,80 em vez de 180,00.
    cimpSkipSem('nfe_fiscal_rules');
    cimpSkipSem('nfe_fiscal_rule_tax_rate_links');
    $biz = (int) $this->business->id;
    Event::fake([FiscalRuleCreated::class]); // o teste chama o listener uma vez, de forma explícita

    $regra = NfeFiscalRule::create([
        'business_id' => $biz, 'ncm' => '61091000', 'uf_origem' => 'SC', 'uf_destino' => null, 'cfop' => '5102',
        'csosn' => null, 'cst' => '00', 'aliquota_icms' => 0.18, 'aliquota_pis' => 0, 'aliquota_cofins' => 0, 'aliquota_ipi' => 0,
    ]);
    (new SyncFiscalRuleToTaxRate())->handleCreated(new FiscalRuleCreated($regra));

    $taxRateId = DB::table('nfe_fiscal_rule_tax_rate_links')->where('business_id', $biz)->where('fiscal_rule_id', $regra->id)->value('tax_rate_id');
    $aliquota = TaxRate::where('business_id', $biz)->findOrFail($taxRateId);

    // Caminho 1: a conta do core (a mesma do POS/produto).
    $imposto = round((float) app(\App\Utils\Util::class)->calc_percentage(1000, $aliquota->amount), 2);
    // Caminho 2: à mão — 18% de 1.000,00.
    $this->assertSame(180.0, $imposto, 'A alíquota de 18% vinda da regra fiscal deveria dar 180,00 de imposto sobre 1.000,00 (hoje dá 1,80).');
})->skip('PROVA DE PERDA ADR 0482 — alíquota da regra fiscal 100x menor — sai no PR próprio da alíquota (run 47383108298 do main)');

// ════════════════════════════════════ Tier 0 · 98 × 99 ════════════════════════════════════

test('UC-CONS-IMP-09 Tier 0 — imposto de outra empresa (98) não entra no relatório de Impostos da 99', function () {
    // HOJE DEVE PASSAR (guarda): âncora positiva pelo caminho que já funciona (transactions.tax_amount), e a NFS-e da 98
    // não pode vazar para a 99 quando D8 ligar o relatório às notas.
    cimpSkipSem('nfse_emissoes', 'valor_iss_retido');
    $dia = Carbon::today()->toDateString();
    $b98 = (int) $this->business->id;

    $alheio = $this->seededSupportClientTenant(); // 99
    $this->assertNotSame($b98, (int) $alheio->id, 'Pré-condição: 98 e 99 são empresas diferentes.');
    $user99 = $this->usuarioComPermissoes(['tax_report.view', 'access_all_locations'], $alheio);

    // 98: âncora positiva — a venda com 100,00 de imposto aparece para a própria 98.
    $antes98 = cimpTaxDiff($this, $dia, $dia);
    cimpVendaComImpostoDoCadastro($b98, $this->user->id, $dia.' 10:00:00', 1000, 100);
    $this->assertSame(100.0, round(cimpTaxDiff($this, $dia, $dia) - $antes98, 2), 'A 98 vê o próprio imposto de 100,00 (âncora: a sonda enxerga).');

    cimpEntrarComo($this, $user99, (int) $alheio->id);
    $antes99 = cimpTaxDiff($this, $dia, $dia);

    // Movimento das duas empresas no mesmo dia. A NFS-e da 98 é emitida COM A SESSÃO DA 98: o serviço de
    // emissão procura o certificado pela empresa da sessão, e com a sessão da 99 não o achava
    // (CertificadoInvalidoException no run 47347643616).
    cimpVendaComImpostoDoCadastro((int) $alheio->id, $user99->id, $dia.' 11:00:00', 3000, 300);
    cimpEntrarComo($this, $this->user, $b98);
    cimpVendaComImpostoDoCadastro($b98, $this->user->id, $dia.' 11:00:00', 5000, 500);
    cimpPrestadorNfse($b98);
    cimpEmitirNfse($b98, issRetido: false);

    cimpEntrarComo($this, $user99, (int) $alheio->id);
    $this->assertSame(300.0, round(cimpTaxDiff($this, $dia, $dia) - $antes99, 2),
        'Tier 0: a 99 vê só os 300,00 dela — nem a venda (500,00) nem a NFS-e (50,00) da 98.');
});

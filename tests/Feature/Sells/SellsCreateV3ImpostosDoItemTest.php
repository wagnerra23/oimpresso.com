<?php

declare(strict_types=1);
// Cobre UC-V407 (resources/js/Pages/Sells/CreateV3.casos.md).

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Events\FiscalRuleCreated;
use Modules\NfeBrasil\Events\FiscalRuleDeleted;
use Modules\NfeBrasil\Events\FiscalRuleUpdated;

/**
 * Venda V3 · aba Tributação do detalhe do item, só leitura (UC-V407).
 *
 * Quem vende não troca a natureza do item (decisão [W] 2026-11-19, #11191), mas vê o que a nota
 * vai destacar. A rota da venda NÃO calcula: chama a mesma prévia do simulador do Fiscal, que chama
 * a montagem da emissão. Regra mestre de valor — dois caminhos para o mesmo número: (1) a resposta
 * do simulador do Fiscal para a mesma entrada; (2) a conta à mão no comentário.
 *
 * MySQL-only · tenant fictício 98 e vizinho 99 (ADR 0358). NCMs 7709xxxx reservados a este arquivo
 * (o simulador do Fiscal usa 7708xxxx).
 */
function v3impBiz(): int
{
    return test()->seededTenant()->id;
}

function v3impBizOutro(): int
{
    return test()->seededSupportClientTenant()->id;
}

function v3impLimpar(): void
{
    $bizs = [v3impBiz(), v3impBizOutro()];
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('nfe_fiscal_rules')->whereIn('business_id', $bizs)->where('ncm', 'like', '7709%')->delete();
    DB::table('products')->whereIn('business_id', $bizs)->where('sku', 'like', 'V3IMP-%')->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
}

function v3impProduto(int $biz, string $sku, string $ncm, int $userId): int
{
    $unit = (int) (DB::table('units')->where('business_id', $biz)->value('id')
        ?? DB::table('units')->insertGetId([
            'business_id' => $biz, 'actual_name' => 'Unidade V3 impostos', 'short_name' => 'un',
            'allow_decimal' => 0, 'created_by' => $userId, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]));

    return (int) DB::table('products')->insertGetId([
        'business_id' => $biz, 'name' => 'Produto ' . $sku, 'type' => 'single', 'unit_id' => $unit,
        'sku' => $sku, 'ncm' => $ncm, 'enable_stock' => 0, 'alert_quantity' => 0,
        'tax_type' => 'exclusive', 'barcode_type' => 'C128', 'created_by' => $userId,
        'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
    ]);
}

/** UF de origem como a prévia lê: a do primeiro local da empresa, SP se não houver. */
function v3impUfOrigem(): string
{
    $estado = (string) (DB::table('business_locations')->where('business_id', v3impBiz())->orderBy('id')->value('state') ?? '');

    return preg_match('/^[A-Z]{2}$/', $estado) ? $estado : 'SP';
}

function v3impRegra(int $biz, string $ufOrigem): void
{
    DB::table('nfe_fiscal_rules')->insert([
        'business_id' => $biz, 'ncm' => '77090001', 'uf_origem' => $ufOrigem, 'uf_destino' => null,
        'cfop' => '5102', 'csosn' => '102',
        'aliquota_icms' => 0.12, 'aliquota_pis' => 0.0165, 'aliquota_cofins' => 0.076, 'aliquota_ipi' => 0,
        'c_class_trib' => '000001', 'cst_ibs' => '000', 'cst_cbs' => '000',
        'aliquota_ibs' => 0.001, 'aliquota_cbs' => 0.009,
        'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
    ]);
}

function v3impContagens(): array
{
    return collect(['nfe_emissoes', 'nfe_fiscal_rules', 'nfe_business_configs', 'products', 'transactions', 'transaction_sell_lines'])
        ->filter(fn ($t) => Schema::hasTable($t))
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a prévia lê products/business/business_locations reais.');
    }
    if (! Schema::hasColumn('products', 'ncm') || ! Schema::hasTable('nfe_fiscal_rules')) {
        $this->markTestSkipped('Schema do NfeBrasil ausente — rode as migrations do módulo.');
    }

    Event::fake([FiscalRuleCreated::class, FiscalRuleUpdated::class, FiscalRuleDeleted::class]);
    v3impLimpar();

    $this->configAntes = DB::table('nfe_business_configs')->where('business_id', v3impBiz())->first();
    DB::table('nfe_business_configs')->where('business_id', v3impBiz())->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => v3impBiz(), 'regime' => 'simples',
        'tributacao_default' => json_encode(['cfop' => '5102', 'csosn' => '102', 'ncm_default' => '77099999']),
        'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
    ]);

    // Quem VENDE: só sell.create, sem a permissão de quem configura a tributação.
    $this->vendedor = test()->usuarioComPermissoes(['sell.create']);
    $this->actingAs($this->vendedor);
    $this->withSession(['business.id' => v3impBiz(), 'user.business_id' => v3impBiz()]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nfe_fiscal_rules')) {
        return;
    }
    v3impLimpar();
    DB::table('nfe_business_configs')->where('business_id', v3impBiz())->delete();
    if ($this->configAntes) {
        DB::table('nfe_business_configs')->insert((array) $this->configAntes);
    }
});

it('UC-V407 · a aba Tributação mostra a prévia da emissão, igual ao simulador do Fiscal, e não grava', function (string $dia, float $cbs, float $aliquotaCbs, float $total) {
    $this->travelTo($dia . ' 10:00:00'); // a CBS é a do ano da emissão
    $uf = v3impUfOrigem();
    v3impRegra(v3impBiz(), $uf);
    $pid = v3impProduto(v3impBiz(), 'V3IMP-A', '77090001', $this->vendedor->id);

    $antes = v3impContagens();
    $res = $this->getJson("/sells/create-v3/produtos/{$pid}/impostos?quantidade=3&valor_unitario=333.33&uf_destino={$uf}")
        ->assertOk()
        ->json();
    expect(v3impContagens())->toBe($antes);

    // Caminho 1 — o simulador do Fiscal, com a permissão de quem configura, para a mesma entrada.
    $fiscal = test()->usuarioComPermissoes(['nfe.tributacao.manage']);
    $sim = $this->actingAs($fiscal)
        ->withSession(['business.id' => v3impBiz(), 'user.business_id' => v3impBiz()])
        ->getJson("/nfe-brasil/tributacao/simular?product_id={$pid}&quantidade=3&valor_unitario=333.33&uf_destino={$uf}")
        ->assertOk()
        ->json();
    // O preço de 2027 (UC-NFTR-98) é só de quem configura: traz custo e margem, que quem vende não vê.
    expect($sim)->toHaveKey('reforma')->and($res)->not->toHaveKey('reforma');
    unset($sim['reforma']);
    expect($res)->toBe($sim);

    // Caminho 2 — conta à mão. Base = 3 × 333,33 = 999,99.
    //   ICMS 999,99 × 0,12 = 120,00 · PIS × 0,0165 = 16,50 · COFINS × 0,076 = 76,00
    //   IBS × 0,001 = 1,00 · o resto soma 213,50
    //   2026: CBS × 0,009 = 9,00 · total destacado = 222,50
    //   2027: CBS × 0,104 = 104,00 · total destacado = 317,50 (Simples com CSOSN 102 não destaca ICMS: a base é a cheia)
    $valores = array_column($res['tributos'], 'valor', 'tributo');
    expect($res['ncm'])->toBe('77090001')
        ->and($res['ncm_padrao_usado'])->toBeFalse()
        ->and($res['cfop'])->toBe('5102')
        ->and((float) $res['base'])->toBe(999.99)
        ->and((float) $valores['ICMS'])->toBe(120.0)
        ->and((float) $valores['PIS'])->toBe(16.5)
        ->and((float) $valores['COFINS'])->toBe(76.0)
        ->and((float) $valores['IBS'])->toBe(1.0)
        ->and((float) $valores['CBS'])->toBe($cbs)
        ->and((float) $res['total_destacado'])->toBe($total);
    // A alíquota sai em fração, que é o que a tela multiplica por 100 (saía 12 e a tela dizia 1.200%).
    $aliquotas = array_column($res['tributos'], 'aliquota', 'tributo');
    expect((float) $aliquotas['ICMS'])->toBe(0.12)->and((float) $aliquotas['PIS'])->toBe(0.0165)->and((float) $aliquotas['CBS'])->toBe($aliquotaCbs);
})->with([
    'nota de 2026' => ['2026-12-15', 9.0, 0.009, 222.5],
    'nota de 2027' => ['2027-01-15', 104.0, 0.104, 317.5],
]);

it('UC-V452 · com o cliente da venda, a prévia traz o ICMS-ST da NF-e para ele', function () {
    $uf = v3impUfOrigem();
    $destino = $uf === 'RJ' ? 'MG' : 'RJ';
    v3impRegra(v3impBiz(), $uf);
    DB::table('nfe_fiscal_rules')->where('business_id', v3impBiz())->where('ncm', '77090001')
        ->update(['csosn' => '202', 'mva' => 0.40]);
    DB::table('nfe_icms_uf')->where('business_id', v3impBiz())->where('uf_destino', $destino)->delete();
    DB::table('nfe_icms_uf')->insert(['business_id' => v3impBiz(), 'uf_origem' => $uf, 'uf_destino' => $destino,
        'aliquota_interestadual' => 0.12, 'aliquota_interna' => 0.18, 'created_at' => now(), 'updated_at' => now()]);
    $cliente = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente V3IMP', 'contact_id' => 'V3IMP-' . uniqid(),
        'tax_number' => substr(str_pad((string) random_int(1, PHP_INT_MAX), 14, '7'), 0, 14), 'state' => $destino,
        'inscricao_estadual' => '123456789', 'indicador_ie' => 1, 'created_by' => $this->vendedor->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    [$meu, $alheio] = [$cliente(v3impBiz()), $cliente(v3impBizOutro())];
    $pid = v3impProduto(v3impBiz(), 'V3IMP-ST', '77090001', $this->vendedor->id);
    $url = "/sells/create-v3/produtos/{$pid}/impostos?quantidade=1&valor_unitario=1000&contact_id=";

    try {
        // À mão: base ST = 1.000 × 1,40 = 1.400 · ST = 1.400 × 0,18 − 1.000 × 0,12 = 132,00.
        $res = $this->getJson($url . $meu)->assertOk()->json();
        $valores = array_column($res['tributos'], 'valor', 'tributo');
        expect($res['uf_destino'])->toBe($destino)->and((float) ($valores['ICMS-ST'] ?? 0))->toBe(132.0);

        // Outro caminho: o ST que a venda cobra pelo mesmo carrinho.
        $variacao = DB::table('variations')->where('product_id', $pid)->value('id');
        if ($variacao !== null) {
            expect(app(\App\Services\Sells\IcmsStDaVenda::class)->doCarrinho(v3impBiz(), null, $meu,
                [['variation_id' => $variacao, 'quantidade' => 1, 'valor_unitario' => 1000]], 1000.0, 0.0))->toBe(132.0);
        }

        // T0: cliente de outra empresa não entra na conta.
        $outro = $this->getJson($url . $alheio)->assertOk()->json();
        expect($outro['uf_destino'])->toBe($uf)->and(array_column($outro['tributos'], 'tributo'))->not->toContain('ICMS-ST');
    } finally {
        DB::table('contacts')->whereIn('id', [$meu, $alheio])->delete();
        DB::table('nfe_icms_uf')->where('business_id', v3impBiz())->where('uf_destino', $destino)->delete();
    }
});

it('UC-V407 · sem UF de destino a prévia é a da operação interna', function () {
    $uf = v3impUfOrigem();
    v3impRegra(v3impBiz(), $uf);
    $pid = v3impProduto(v3impBiz(), 'V3IMP-B', '77090001', $this->vendedor->id);

    $res = $this->getJson("/sells/create-v3/produtos/{$pid}/impostos?quantidade=1&valor_unitario=100")
        ->assertOk()
        ->json();

    expect($res['uf_destino'])->toBe($uf)
        ->and($res['uf_origem'])->toBe($uf);
});

it('UC-V407 · produto sem NCM no cadastro é apontado: a nota usaria o NCM padrão da empresa', function () {
    $uf = v3impUfOrigem();
    v3impRegra(v3impBiz(), $uf);
    DB::table('nfe_fiscal_rules')->where('business_id', v3impBiz())->where('ncm', '77090001')->update(['ncm' => '77099999']);
    $pid = v3impProduto(v3impBiz(), 'V3IMP-SEMNCM', '', $this->vendedor->id);

    $this->getJson("/sells/create-v3/produtos/{$pid}/impostos?quantidade=1&valor_unitario=100")
        ->assertOk()
        ->assertJsonPath('ncm_padrao_usado', true)
        ->assertJsonPath('ncm', '77099999');

    // CONTROLE — o produto com NCM no cadastro não acusa o NCM padrão.
    DB::table('nfe_fiscal_rules')->where('business_id', v3impBiz())->where('ncm', '77099999')->update(['ncm' => '77090001']);
    $comNcm = v3impProduto(v3impBiz(), 'V3IMP-COMNCM', '77090001', $this->vendedor->id);
    $this->getJson("/sells/create-v3/produtos/{$comNcm}/impostos?quantidade=1&valor_unitario=100")
        ->assertOk()
        ->assertJsonPath('ncm_padrao_usado', false);
});

it('UC-V407 · produto de outra empresa é 404 e sem sell.create é 403  [T0]', function () {
    $uf = v3impUfOrigem();
    v3impRegra(v3impBiz(), $uf);
    $meu = v3impProduto(v3impBiz(), 'V3IMP-MEU', '77090001', $this->vendedor->id);
    $alheio = v3impProduto(v3impBizOutro(), 'V3IMP-ALHEIO', '77090001', $this->vendedor->id);

    $res = $this->getJson("/sells/create-v3/produtos/{$alheio}/impostos?quantidade=1&valor_unitario=100");
    $res->assertNotFound();
    expect($res->getContent())->not->toContain('V3IMP-ALHEIO');

    // CONTROLE POSITIVO — o produto da própria empresa responde.
    $this->getJson("/sells/create-v3/produtos/{$meu}/impostos?quantidade=1&valor_unitario=100")
        ->assertOk()
        ->assertJsonPath('produto.id', $meu);

    $semPermissao = test()->usuarioComPermissoes([]);
    $this->actingAs($semPermissao)
        ->withSession(['business.id' => v3impBiz(), 'user.business_id' => v3impBiz()])
        ->getJson("/sells/create-v3/produtos/{$meu}/impostos?quantidade=1&valor_unitario=100")
        ->assertForbidden();
});

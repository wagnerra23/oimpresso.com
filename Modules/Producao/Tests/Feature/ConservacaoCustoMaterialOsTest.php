<?php

declare(strict_types=1);

// Onda 1 da ADR 0482 (proposta): testes de conservação — nenhum valor lançado se perde nos relatórios.
// Recorte produção/OS · regra D15 (material consumido na OS entra como custo das vendas).

use App\Services\Estoque\SaidaParaProducao;
use App\Services\Relatorios\CustoDoMaterialDaOs;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\Posto;
use Modules\Producao\Entities\Programacao;
use Modules\Producao\Services\ApontamentoOperadorService;
use Modules\Producao\Services\ConsumoMaterialService;
use Modules\Producao\Services\ProcessoDaOrdem;
use Modules\Producao\Services\SituacaoDaOrdem;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * D15 implementada na US-PCP-035 (`App\Services\Relatorios\CustoDoMaterialDaOs`), ligada por padrão e desligável por empresa.
 * @covers-us US-PCP-035
 *
 * O caminho real de lançamento: ConsumoMaterialService::registrar cria uma `production_sell` com o
 * custo do lote. A leitura: TransactionUtil::getProfitLossDetails, a mesma montagem que a tela
 * Lucro e Prejuízo usa (ReportController::dadosDeLucro).
 *
 * Arranjo (tenant 98, FIFO, sem vender sem estoque, período 2099-06):
 *   local L · compra recebida 01/05/2099 · 10 un × 10,00 · saldo 10 · dpp 99,00 (discriminante)
 *   baixa de 3 un na etapa da OS em 15/06/2099 → custo do lote = 3 × 10,00 = 30,00
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite) — rode com DB_CONNECTION=mysql.');
    }
    if (! Schema::hasTable('pcp_consumos')) {
        $this->markTestSkipped('pcp_consumos ausente — migrations do Modules/Producao não rodaram.');
    }
    $this->travelTo(Carbon::parse('2099-06-15 10:00:00'));

    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    DB::table('business')->where('id', $this->b98)->update(['accounting_method' => 'fifo', 'pos_settings' => json_encode(['allow_overselling' => 0])]);
    app(ProcessoDaOrdem::class)->garantir($this->b98);
    $this->pcp = $this->usuarioComPermissoes(['producao.access', 'profit_loss_report.view', 'access_all_locations'], $this->B98);
    $this->pcp->assignRole('producao.liberar#'.$this->b98);
    $this->op1 = $this->usuarioComPermissoes(['producao.access'], $this->B98);

    $esq = DB::table('invoice_schemes')->insertGetId(['business_id' => $this->b98, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
    $lay = DB::table('invoice_layouts')->insertGetId(['business_id' => $this->b98, 'name' => 'Lay '.uniqid()]);
    $this->localL = DB::table('business_locations')->insertGetId(['business_id' => $this->b98, 'name' => 'CONS-PE '.uniqid(), 'country' => 'Brasil',
        'state' => 'SC', 'city' => 'Tubarão', 'zip_code' => '8870000', 'invoice_scheme_id' => $esq, 'invoice_layout_id' => $lay, 'is_active' => 1]);

    $unit = (int) (DB::table('units')->where('business_id', $this->b98)->value('id') ?? DB::table('units')->insertGetId([
        'business_id' => $this->b98, 'actual_name' => 'Unidade', 'short_name' => 'un', 'allow_decimal' => 1, 'created_by' => $this->op1->id,
        'created_at' => now(), 'updated_at' => now()]));
    $sku = 'CONSPE-'.uniqid();
    $this->pid = DB::table('products')->insertGetId(['business_id' => $this->b98, 'name' => 'Lona '.$sku, 'type' => 'single', 'unit_id' => $unit,
        'sku' => $sku, 'enable_stock' => 1, 'alert_quantity' => 0, 'tax_type' => 'exclusive', 'barcode_type' => 'C128',
        'created_by' => $this->op1->id, 'created_at' => now(), 'updated_at' => now()]);
    $grupo = DB::table('product_variations')->insertGetId(['product_id' => $this->pid, 'name' => 'DUMMY', 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->vid = DB::table('variations')->insertGetId(['product_id' => $this->pid, 'product_variation_id' => $grupo, 'name' => 'DUMMY', 'sub_sku' => $sku.'-1',
        'default_purchase_price' => 99, 'dpp_inc_tax' => 99, 'profit_percent' => 0, 'default_sell_price' => 150, 'sell_price_inc_tax' => 150,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('variation_location_details')->insert(['product_id' => $this->pid, 'product_variation_id' => $grupo, 'variation_id' => $this->vid,
        'location_id' => $this->localL, 'qty_available' => 10, 'created_at' => now(), 'updated_at' => now()]);

    // Fixture: compra recebida antes do período (insert direto só para lastro).
    $compra = DB::table('transactions')->insertGetId(['business_id' => $this->b98, 'location_id' => $this->localL, 'type' => 'purchase', 'status' => 'received',
        'payment_status' => 'paid', 'transaction_date' => '2099-05-01 09:00:00', 'final_total' => 100, 'total_before_tax' => 100, 'essentials_duration' => 0,
        'created_by' => $this->op1->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $this->pid, 'variation_id' => $this->vid,
        'quantity' => 10, 'quantity_returned' => 0, 'pp_without_discount' => 10, 'purchase_price' => 10,
        'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    // A venda que gerou a OS (sem linhas: o valor dela não interessa aqui, só o local).
    $venda = DB::table('transactions')->insertGetId(['business_id' => $this->b98, 'location_id' => $this->localL, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => '2099-06-01 09:00:00', 'final_total' => 0, 'total_before_tax' => 0, 'essentials_duration' => 0,
        'created_by' => $this->pcp->id, 'created_at' => now(), 'updated_at' => now()]);
    // SUPERADMIN: fixture da empresa 98.
    $posto = Posto::withoutGlobalScopes()->create(['business_id' => $this->b98, 'codigo' => 'IMP-'.uniqid(), 'nome' => 'Impressão',
        'tipo_custo' => 'pessoa', 'custo_hora' => '30.00']);
    $this->ordem = Ordem::withoutGlobalScopes()->create(['business_id' => $this->b98, 'transaction_id' => $venda,
        'transaction_sell_line_id' => random_int(1000000, 9999999), 'product_id' => $this->pid, 'quantidade' => '1.0000',
        'current_stage_id' => app(ProcessoDaOrdem::class)->etapaInicial($this->b98)->id]);
    $this->etapa = Programacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'os_tipo' => Ordem::OS_TIPO, 'os_id' => $this->ordem->id,
        'posto_id' => $posto->id, 'bloco' => 1, 'trilha' => 0, 'nome' => 'Impressão', 'user_id' => $this->op1->id,
        'inicio_previsto' => now()->subHours(2), 'fim_previsto' => now(), 'status' => 'pendente', 'created_by' => $this->pcp->id]);
    app(SituacaoDaOrdem::class)->liberar($this->b98, $this->ordem->id, $this->pcp);
    app(ApontamentoOperadorService::class)->iniciar($this->b98, $this->op1->id, $this->etapa->id, 'i-'.uniqid(), now()->subMinutes(60));

    // Leitura como a tela: getProfitLossDetails do período, só o local do teste.
    $this->lucro = function (): array {
        $this->actingAs($this->pcp);
        session(['user.business_id' => $this->b98, 'user.id' => $this->pcp->id, 'business.id' => $this->b98]);
        $d = app(TransactionUtil::class)->getProfitLossDetails($this->b98, $this->localL, '2099-06-01', '2099-06-30', null, 'all');

        return ['bruto' => (float) $d['gross_profit'], 'liquido' => (float) $d['net_profit'], 'estoque_final' => (float) $d['closing_stock']];
    };
});

test('UC-CONS-PE-01 D15 — material consumido na OS entra como custo das vendas no Lucro e Prejuízo', function () {
    $antes = ($this->lucro)();

    $c = app(ConsumoMaterialService::class)->registrar($this->b98, $this->op1->id, $this->etapa->id, $this->vid, '3', 'cons-pe-'.uniqid(), now());

    // Controle positivo: a baixa aconteceu pelo custo do lote (3 × 10,00), não pelo dpp de 99,00.
    $this->assertSame('30.0000', (string) $c->custo, 'o serviço tem de gravar o custo do lote que saiu (3 × 10,00)');
    $this->assertSame('production_sell', (string) DB::table('transactions')->where('id', $c->transaction_id)->value('type'),
        'a baixa da OS é uma production_sell — é este lançamento que o relatório tem de enxergar');

    $depois = ($this->lucro)();

    // Controle positivo: o lado QUANTIDADE já chega ao relatório (o estoque final cai 30,00).
    $this->assertEqualsWithDelta($antes['estoque_final'] - 30, $depois['estoque_final'], 0.001,
        'o estoque final do período tem de cair 30,00 com a baixa da OS (já acontece hoje)');

    // A regra D15: o custo de 30,00 sai do lucro bruto e, por consequência, do líquido.
    $this->assertEqualsWithDelta($antes['bruto'] - 30, $depois['bruto'], 0.001,
        'ADR 0482 D15: o material consumido na OS (30,00) tem de entrar como custo e reduzir o lucro bruto');
    $this->assertEqualsWithDelta($antes['liquido'] - 30, $depois['liquido'], 0.001,
        'ADR 0482 D15: o custo do material da OS (30,00) tem de chegar ao lucro líquido');
});

test('UC-CONS-PE-02 · UC-RLP-06 a empresa desliga a regra e o lucro volta a ser o de antes; as outras não mudam', function () {
    $antes = ($this->lucro)();
    app(ConsumoMaterialService::class)->registrar($this->b98, $this->op1->id, $this->etapa->id, $this->vid, '3', 'cons-pe-'.uniqid(), now());
    $regras = app(RegrasDeSuprimentos::class);
    expect($regras->ligada($this->b98, CustoDoMaterialDaOs::REGRA))->toBeTrue('já vem ligada');

    $regras->definir($this->b98, CustoDoMaterialDaOs::REGRA, null);
    expect(($this->lucro)()['bruto'])->toEqualWithDelta($antes['bruto'], 0.001)
        ->and($regras->ligada((int) $this->seededSupportClientTenant()->id, CustoDoMaterialDaOs::REGRA))->toBeTrue();
    $regras->definir($this->b98, CustoDoMaterialDaOs::REGRA, true);
    expect(($this->lucro)()['bruto'])->toEqualWithDelta($antes['bruto'] - 30, 0.001);
});

test('UC-CONS-PE-03 consumo da Fabricação ou da facção, de outro mês, de outra loja ou desfeito não entra; as duas contas batem', function () {
    $antes = ($this->lucro)();
    $c = app(ConsumoMaterialService::class)->registrar($this->b98, $this->op1->id, $this->etapa->id, $this->vid, '3', 'cons-pe-'.uniqid(), now());
    $material = app(CustoDoMaterialDaOs::class);
    $doMes = fn () => $material->doPeriodo($this->b98, '2099-06-01', '2099-06-30', $this->localL);
    expect($doMes())->toEqualWithDelta(30.0, 0.0001) // 3 × 10,00 pelos lotes
        ->and((float) DB::table('transactions')->where('id', $c->transaction_id)->value('final_total'))->toEqualWithDelta(30.0, 0.0001) // o gravado na saída
        ->and($material->doPeriodo($this->b98, '2099-07-01', '2099-07-31', $this->localL))->toBe(0.0)
        ->and($material->doPeriodo($this->b98, '2099-06-01', '2099-06-30', $this->localL + 999999))->toBe(0.0)
        ->and($material->doPeriodo((int) $this->seededSupportClientTenant()->id, '2099-06-01', '2099-06-30'))->toBe(0.0);

    // O mesmo documento sem a marca é o consumo da Fabricação ou da facção: já está no custo do produto pronto.
    DB::table('transactions')->where('id', $c->transaction_id)->update(['sub_type' => null]);
    expect(($this->lucro)()['bruto'])->toEqualWithDelta($antes['bruto'], 0.001);

    // A publicação marca o que já existia, pela ligação do apontamento.
    $migration = require base_path('database/migrations/2026_12_29_150000_marcar_consumo_de_os_em_transactions.php');
    $migration->up();
    $migration->up();
    expect(DB::table('transactions')->where('id', $c->transaction_id)->value('sub_type'))->toBe(CustoDoMaterialDaOs::SUB_TIPO)
        ->and(($this->lucro)()['bruto'])->toEqualWithDelta($antes['bruto'] - 30, 0.001);

    app(SaidaParaProducao::class)->devolver($this->b98, (int) $c->transaction_id);
    expect(($this->lucro)()['bruto'])->toEqualWithDelta($antes['bruto'], 0.001);
});

test('UC-CONS-PE-04 o comando mostra o antes e o depois e não grava nada', function () {
    app(ConsumoMaterialService::class)->registrar($this->b98, $this->op1->id, $this->etapa->id, $this->vid, '3', 'cons-pe-'.uniqid(), now());
    $banco = fn () => [DB::table('transactions')->max('id'), DB::table('business')->where('id', $this->b98)->value('common_settings')];
    $era = $banco();

    expect(Artisan::call('relatorios:custo-da-os-no-lucro', ['--empresa' => $this->b98, '--de' => '2099-06']))->toBe(0);
    expect(Artisan::output())->toContain('30,00')->toContain('ligada')->toContain('As duas contas do material batem');
    expect($banco())->toBe($era)
        ->and(Artisan::call('relatorios:custo-da-os-no-lucro', ['--de' => '06/2099']))->toBe(1);
});

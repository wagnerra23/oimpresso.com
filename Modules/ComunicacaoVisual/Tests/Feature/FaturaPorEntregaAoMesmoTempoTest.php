<?php
// @covers-us US-COMVIS-087

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\EntregasDaOs;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;
use Tests\Support\WithSeededTenant;

/**
 * UC-CVFPE-05: duas entregas da mesma OS faturadas no mesmo instante não cobram o mesmo saldo.
 *
 * ⚠️ Eixo VALOR (regra mestre). Conta à mão, tenant 98: Banner 270,00 (1 peça) e Adesivo 240,00 (3 peças, 80,00 cada).
 * Uma entrega leva o Banner e a outra 1 Adesivo: o entregue vale 270 + 80 = 350,00. Antes, as duas cobravam 350: 700,00.
 *
 * Processos de verdade, cada um com a sua conexão: sem DatabaseTransactions, e o `afterEach` apaga o que nasceu aqui.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_faturas_parciais') || ! EstoqueFixture::schemaReady() || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requer MySQL ou MariaDB com as tabelas comvis_* e a extensão pcntl.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->gravados = new DadosGravados();
    EstoqueFixture::locationId($this->biz, '-CVJ');
    $skus = [];
    foreach (['material', 'servico'] as $k) {
        $skus[$k] = 'CVJ-'.strtoupper(bin2hex(random_bytes(4)));
        DB::table('products')->where('id', EstoqueFixture::singleProduct($this->biz, false)->productId)->update(['sku' => $skus[$k]]);
    }
    config(['comunicacao-visual.faturamento.ligado' => true, 'comunicacao-visual.faturamento.sku_material' => $skus['material'], 'comunicacao-visual.faturamento.sku_servico' => $skus['servico']]);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Junto', 'mobile' => '', 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $orc = app(OrcamentoGravador::class)->gravar($this->biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-12-06', 'custo_instalacao' => 200, 'itens' => [
        ['descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60], ['descricao' => 'Adesivo', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3, 'preco_unitario_m2' => 40]]], $this->biz), 'enviado');
    DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['contato_id' => $cliente]);
    $this->os = app(OrcamentoViraOs::class)->aprovar($this->biz, (int) $orc->id)[0];
    $this->os->forceFill(['status_etapa' => 'entrega'])->save();
    [$banner, $adesivo] = $this->os->itens->pluck('id')->all();
    $entregar = fn (array $itens): int => (int) app(EntregasDaOs::class)->registrar($this->biz, (int) $this->os->id, 'entrega', $itens, 'Ana', 1, null, null)->id;
    $this->entregas = [$entregar([$banner => 1]), $entregar([$adesivo => 1])];
});

afterEach(function () {
    isset($this->gravados) && $this->gravados->apagar();
});

it('UC-CVFPE-05 [V0] duas entregas faturadas juntas cobram 350,00, o valor do que saiu, e não 700,00', function () {
    $erros = TelasJuntas::abrir(2, fn (int $n) => app(OsViraVenda::class)->faturarEntrega($this->biz, $this->entregas[$n - 1]));

    $faturas = DB::table('comvis_faturas_parciais')->where('os_id', $this->os->id);
    expect((float) (clone $faturas)->sum('valor'))->toBe(350.0, implode(' | ', $erros))
        ->and((float) DB::table('transactions')->whereIn('id', (clone $faturas)->pluck('transaction_id'))->sum('final_total'))->toBe(350.0) // segundo caminho: as vendas gravadas
        ->and($erros)->toHaveCount(1)->and($erros[0])->toContain('Não há valor novo para cobrar'); // a primeira já cobrou as duas
});

it('UC-CVFPE-05 a mesma entrega faturada duas vezes no mesmo instante vira uma venda só', function () {
    $erros = TelasJuntas::abrir(3, fn () => app(OsViraVenda::class)->faturarEntrega($this->biz, $this->entregas[0]));

    expect($erros)->toBe([])->and(DB::table('comvis_faturas_parciais')->where('os_id', $this->os->id)->count())->toBe(1)
        ->and((float) DB::table('comvis_faturas_parciais')->where('os_id', $this->os->id)->sum('valor'))->toBe(350.0);
});

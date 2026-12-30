<?php
// @covers-us US-COMVIS-088

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;
use Tests\Support\WithSeededTenant;

/**
 * UC-CVFEC-10: a venda da OS nasce ligada (US-COMVIS-088), então os dois produtos dela são criados na primeira venda.
 * Duas primeiras vendas no mesmo instante criam um par de produtos só, e nenhuma venda sai em dobro.
 *
 * ⚠️ Eixo VALOR (regra mestre). Conta à mão, tenant 98: banner 3 × 1,5 = 4,5 m² a 60 = 270 + instalação 200 = 470 ·
 * adesivo 3 × (2 × 1) = 6 m² a 40 = 240. As duas vendas somam 710.
 *
 * Processos de verdade, cada um com a sua conexão: sem DatabaseTransactions, e o `afterEach` apaga o que nasceu aqui.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_recursos') || ! EstoqueFixture::schemaReady() || ! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Requer MySQL ou MariaDB com as tabelas comvis_* e a extensão pcntl.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->funcao = fn () => DB::table('comvis_recursos')->where('business_id', $this->biz)->where('recurso', 'faturar_os');
    $this->linhaDeAntes = ($this->funcao)()->first();
    $this->gravados = new DadosGravados();
    EstoqueFixture::locationId($this->biz, '-CVJ');
    // SKUs que ninguém tem: a empresa começa sem os dois produtos, como a gráfica que nunca ligou a venda da OS na tela.
    $this->skus = ['CVP-'.strtoupper(bin2hex(random_bytes(4))), 'CVP-'.strtoupper(bin2hex(random_bytes(4)))];
    config(['comunicacao-visual.faturamento.ligado' => false, 'comunicacao-visual.faturamento.sku_material' => $this->skus[0], 'comunicacao-visual.faturamento.sku_servico' => $this->skus[1]]);
    // Ligada na empresa como o padrão liga (`RecursosDaGrafica::ligarPorPadrao`), não pela configuração do servidor. Só esta função: o teste grava de verdade.
    DB::table('comvis_recursos')->updateOrInsert(['business_id' => $this->biz, 'recurso' => 'faturar_os'], ['ligado' => true, 'config_json' => json_encode(['ligada_por' => 'padrao']), 'created_at' => now(), 'updated_at' => now()]);

    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Primeira Venda', 'mobile' => '', 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $this->os = array_map(function (array $pedido) {
        $orc = app(OrcamentoGravador::class)->gravar($this->biz, app(OrcamentoCalculator::class)->calcular($pedido + ['data_emissao' => '2026-12-30'], $this->biz), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['contato_id' => $this->cliente]);
        $os = app(OrcamentoViraOs::class)->aprovar($this->biz, (int) $orc->id)[0];
        // Entregue sem passar pelo gatilho da OS: quem cria a venda são os dois processos, no mesmo instante.
        DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida', 'data_conclusao' => now()->toDateString(), 'parada_desde' => null, 'parada_motivo' => null]);

        return (int) $os->id;
    }, [
        ['custo_instalacao' => 200, 'itens' => [['descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60]]],
        ['itens' => [['descricao' => 'Adesivo', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3, 'preco_unitario_m2' => 40]]],
    ]);
});

afterEach(function () {
    if (! isset($this->gravados)) {
        return;
    }
    $this->gravados->apagar();
    if ($this->linhaDeAntes !== null) { // a escolha que a empresa de teste já tinha volta a ser o que era
        ($this->funcao)()->update(['ligado' => $this->linhaDeAntes->ligado, 'config_json' => $this->linhaDeAntes->config_json, 'updated_at' => $this->linhaDeAntes->updated_at]);
    }
});

it('UC-CVFEC-10 [V0] duas primeiras vendas da OS no mesmo instante criam um par de produtos só, e nenhuma venda sai em dobro', function () {
    $produtos = fn (): int => DB::table('products')->where('business_id', $this->biz)->whereIn('sku', $this->skus)->count();
    $vendas = fn (): array => DB::table('comvis_os')->whereIn('id', $this->os)->whereNotNull('transaction_id')->orderBy('id')->pluck('transaction_id')->map(fn ($v) => (int) $v)->all();
    expect($produtos())->toBe(0);

    $erros = TelasJuntas::abrir(2, fn (int $n) => app(OsViraVenda::class)->faturar($this->biz, $this->os[$n - 1]));

    // Um par de produtos, nunca dois. A venda que esperou a outra criar os produtos ou nasce, ou ouve que é para criar de novo.
    expect($produtos())->toBe(2, implode(' | ', $erros))
        ->and(count($erros))->toBeLessThanOrEqual(1)
        ->and(count($vendas()))->toBe(2 - count($erros));
    foreach ($erros as $erro) {
        expect($erro)->toContain('Crie a venda de novo');
    }

    // Criar de novo dá certo; quem já tinha venda fica com a mesma, sem outra.
    $jaTinha = $vendas();
    foreach ($this->os as $os) {
        app(OsViraVenda::class)->faturar($this->biz, $os);
    }
    $doCliente = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('contact_id', $this->cliente);
    expect($produtos())->toBe(2)
        ->and(count($vendas()))->toBe(2)
        ->and(array_values(array_intersect($vendas(), $jaTinha)))->toBe($jaTinha)
        ->and((clone $doCliente)->count())->toBe(2) // segundo caminho: as vendas gravadas para o cliente
        ->and((float) (clone $doCliente)->sum('final_total'))->toBe(710.0);
});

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
 * UC-CVFAT-08 a 10: a OS inteira faturada junto com ela mesma, com uma entrega e com o contador mudando.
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

/** O que a OS cobrou, por dois caminhos: o total das vendas e a soma das linhas gravadas. @return array{0: int, 1: float, 2: float} */
function cvjCobrado(int $biz, int $depoisDe): array
{
    $vendas = DB::table('transactions')->where('business_id', $biz)->where('id', '>', $depoisDe)->where('type', 'sell');

    return [(clone $vendas)->count(), round((float) (clone $vendas)->sum('final_total'), 2),
        round((float) DB::table('transaction_sell_lines')->whereIn('transaction_id', (clone $vendas)->pluck('id'))->sum(DB::raw('quantity * unit_price_inc_tax')), 2)];
}

// A OS inteira, à mão: Banner 270,00 + Adesivo 240,00 + instalação 200,00 = 710,00.
it('UC-CVFAT-08 [V0] a mesma OS faturada em três telas no mesmo instante vira uma venda só, de 710,00', function () {
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida']);
    $antes = (int) DB::table('transactions')->max('id');

    $erros = TelasJuntas::abrir(3, fn () => app(OsViraVenda::class)->faturar($this->biz, (int) $this->os->id));

    expect($erros)->toBe([])->and(cvjCobrado($this->biz, $antes))->toBe([1, 710.0, 710.0])
        ->and((int) DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id'))->toBeGreaterThan($antes);
});

it('UC-CVFAT-09 [V0] a entrega e a OS inteira faturadas no mesmo instante somam 710,00, em qualquer ordem', function () {
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida']);
    $antes = (int) DB::table('transactions')->max('id');

    $erros = TelasJuntas::abrir(2, fn (int $n) => $n === 1
        ? app(OsViraVenda::class)->faturarEntrega($this->biz, $this->entregas[0])
        : app(OsViraVenda::class)->faturar($this->biz, (int) $this->os->id));

    [$vendas, $total, $linhas] = cvjCobrado($this->biz, $antes);
    expect($total)->toBe(710.0, implode(' | ', $erros))->and($linhas)->toBe(710.0);
    // Entrega primeiro: 350,00 e depois 360,00. OS primeiro: 710,00, e a entrega ouve que já foi faturada.
    $vendas === 2 ? expect($erros)->toBe([]) : expect($vendas)->toBe(1)->and($erros)->toHaveCount(1)->and($erros[0])->toContain('já foi faturada');
});

it('UC-CVFAT-10 [V0] o contador de vendas muda no meio do faturamento: o sistema tenta de novo e sai uma venda só', function () {
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida']);
    $antes = (int) DB::table('transactions')->max('id');
    $aviso = sys_get_temp_dir().'/cvj'.uniqid();
    $espera = function (string $sinal) use ($aviso): void {
        for ($i = 0; ! file_exists($aviso.$sinal); $i++) {
            $i < 10000 || throw new RuntimeException("não veio o sinal {$sinal}");
            usleep(1000);
        }
    };

    $erros = TelasJuntas::abrir(2, function (int $n) use ($aviso, $espera) {
        if ($n === 2) { // outra tela mexe na linha do contador depois que a OS já começou a ser lida
            $espera('lendo');
            DB::table('invoice_schemes')->where('business_id', $this->biz)->update(['updated_at' => now()->addMinute()]);
            touch($aviso.'mudou');

            return;
        }
        $vezes = 0;
        DB::listen(function ($q) use (&$vezes, $aviso, $espera) {
            if (str_starts_with($q->sql, 'select') && str_contains($q->sql, 'from `comvis_orcamento_itens`') && str_contains($q->sql, 'order by `ordem`')) {
                $vezes++;
                touch($aviso.'lendo');
                $espera('mudou');
            }
        });
        app(OsViraVenda::class)->faturar($this->biz, (int) $this->os->id);
        file_put_contents($aviso.'vezes', (string) $vezes);
    });
    $vezes = (int) @file_get_contents($aviso.'vezes');
    array_map('unlink', glob($aviso.'*') ?: []);

    // Só o MariaDB da produção recusa a linha que mudou (erro 1020). No MySQL 8 a primeira tentativa já serve.
    $recusa = in_array(DB::selectOne("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")?->Value, ['ON', '1'], true);
    expect($erros)->toBe([])->and($vezes)->toBe($recusa ? 2 : 1)
        ->and(cvjCobrado($this->biz, $antes))->toBe([1, 710.0, 710.0]);
});

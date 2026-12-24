<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Services\VestuarioSettingsResolver;

/** Peças comuns dos testes de coleção, remanejamento e mínimo/máximo (UC-VLOJ-160 a 199). Só dado fictício. */
final class CenarioDeColecao
{
    /** @param  list<string>  $regras */
    public static function ligar(int $biz, array $regras, bool $sim = true): void
    {
        foreach ($regras as $regra) {
            // Desligar com trabalho aberto é recusado por `definir`; aqui vai direto no cadastro.
            $sim ? app(RegrasDaLoja::class)->definir($biz, $regra, true) : CaixaDaLoja::desligar($biz, $regra);
        }
    }

    /** Props da tela, pelo pedido que o navegador faz ao navegar (visita Inertia). `$parcial`: props deferidas. */
    public static function props(object $t, string $url, ?string $tela = null, ?string $parcial = null): array
    {
        $manifesto = public_path('build-inertia/manifest.json');
        $resposta = $t->withHeaders(array_filter([
            'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
            'X-Inertia-Partial-Component' => $parcial ? $tela : null, 'X-Inertia-Partial-Data' => $parcial,
        ]))->get($url)->assertOk();
        $t->flushHeaders();
        if ($tela !== null) {
            expect($resposta->json('component'))->toBe($tela);
        }

        return $resposta->json('props');
    }

    /** O pacote da loja inclui o Vestuário e a remarcação está ligada. */
    public static function comVestuario(int ...$empresas): void
    {
        $m = \Mockery::mock(ModuleUtil::class)->makePartial();
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('vestuario_module')->andReturn(true);
        app()->instance(ModuleUtil::class, $m);
        foreach ($empresas as $id) {
            app(VestuarioSettingsResolver::class)->forBusiness($id)->set('remarcacao.enabled', true);
        }
    }

    /**
     * Peça com grade: uma variação por nome ("M/Preto"), custo 10,00 e venda 20,00.
     *
     * @param  list<string>  $grade
     */
    public static function peca(int $biz, string $nome, ?string $colecao, array $grade, ?string $estacao = null): EstoqueProduto
    {
        $p = EstoqueFixture::variableProduct($biz, count($grade));
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome, 'colecao' => $colecao, 'estacao' => $estacao]);
        foreach ($grade as $i => $valor) {
            DB::table('variations')->where('id', $p->variations[$i]['variation_id'])->update(['name' => $valor]);
        }

        return $p;
    }

    /** Compra recebida há `$dias` dias (saldo e lote), somando ao que a loja já tem. */
    public static function receber(EstoqueProduto $p, int $indice, int $loja, float $qtd, int $dias = 1): int
    {
        $antes = EstoqueFixture::currentStock($p, $indice, $loja);
        $linha = CenarioDeLojas::abastecer($p, $indice, $loja, $qtd);
        EstoqueFixture::setStock($p, $indice, $loja, $antes + $qtd);
        DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $linha)->value('transaction_id'))
            ->update(['transaction_date' => now()->subDays($dias)]);

        return $linha;
    }

    /** O que a tela manda para POST /stock-transfers a partir de uma transferência sugerida (tests/js/loja-colecao.test.tsx confere o mesmo corpo). */
    public static function corpoDaTransferencia(array $t): array
    {
        $numero = fn (float $n) => str_replace('.', ',', (string) $n);

        return [
            'transaction_date' => now()->format('Y-m-d H:i'), 'ref_no' => '', 'status' => 'pending', 'location_id' => $t['origem']['id'],
            'transfer_location_id' => $t['destino']['id'], 'additional_notes' => 'Sugestão', 'shipping_charges' => '0',
            'final_total' => round(array_sum(array_map(fn ($l) => $l['quantidade'] * $l['custo'], $t['linhas'])), 2),
            'products' => array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'variation_id' => $l['variation_id'], 'enable_stock' => 1, 'quantity' => $numero((float) $l['quantidade']),
                'unit_price' => $numero((float) $l['custo']), 'product_unit_id' => $l['unit_id'], 'base_unit_multiplier' => '1',
            ], $t['linhas']),
        ];
    }
}

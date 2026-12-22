<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Woocommerce\Exceptions\WooCommerceError;
use Modules\Woocommerce\Utils\WoocommerceUtil;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Sync de pedidos com a loja fora do ar (lote 0.5 da auditoria 2026-12-22).
 *
 * O `max(created_at)` do log de sync `orders` é o corte do próximo sync (`getLastSync`): pedido
 * modificado antes dele não é importado de novo. Se a falha da loja gravar log, a janela da falha
 * se perde para sempre. Aqui o cliente da loja é falso (o Automattic não passa pelo Http do
 * Laravel): o `woo_client` do util é trocado por um objeto cujo `get` responde ou falha por página.
 *
 * Tenant de teste 98 (ADR 0358). Tudo dentro de DatabaseTransactions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('woocommerce_sync_logs')) {
        $this->markTestSkipped('Precisa do schema MySQL do UltimatePOS com as tabelas do WooCommerce (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->loc98 = (int) DB::table('business_locations')->where('business_id', $this->b98)->value('id');
    if ($this->loc98 === 0) {
        $this->markTestSkipped('Tenant 98 sem local de venda no seed.');
    }
    $this->dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');

    DB::table('business')->where('id', $this->b98)->update([
        'woocommerce_api_settings' => json_encode(['location_id' => $this->loc98, 'woocommerce_app_url' => 'https://loja-98.example']),
    ]);
    // Um corte conhecido, no passado: o teste confere se ele se moveu.
    $this->corte = now()->subDays(3)->startOfSecond();
    DB::table('woocommerce_sync_logs')->where('business_id', $this->b98)->where('sync_type', 'orders')->delete();
    DB::table('woocommerce_sync_logs')->insert([
        'business_id' => $this->b98, 'sync_type' => 'orders', 'operation_type' => 'created',
        'data' => json_encode(['ANTES']), 'details' => null, 'created_by' => $this->dono,
        'created_at' => $this->corte, 'updated_at' => $this->corte,
    ]);
});

/**
 * Util com a loja falsa. $paginas: o que cada página devolve; 'falha' lança como o cliente Automattic
 * lança em erro de rede/HTTP.
 */
function wooSyncUtil(array $paginas): WoocommerceUtil
{
    $loja = new class($paginas)
    {
        public int $chamadas = 0;

        public function __construct(private array $paginas) {}

        public function get(string $endpoint, array $params = []): array
        {
            $this->chamadas++;
            $resposta = $this->paginas[$params['page'] - 1] ?? [];
            if ($resposta === 'falha') {
                throw new \RuntimeException('Error: cURL error 28: Operation timed out');
            }

            return $resposta;
        }
    };
    $util = Mockery::mock(WoocommerceUtil::class)->makePartial();
    $util->shouldReceive('woo_client')->andReturn($loja);

    return $util;
}

function wooSyncLogs(int $biz): int
{
    return DB::table('woocommerce_sync_logs')->where('business_id', $biz)->where('sync_type', 'orders')->count();
}

test('loja respondendo (sem pedidos novos) grava o log e avança o corte', function () {
    $util = wooSyncUtil([[]]);

    $util->syncOrders($this->b98, $this->dono);

    // Controle positivo: sem ele, "não gravou" abaixo poderia ser só o teste que não enxerga a escrita.
    expect(wooSyncLogs($this->b98))->toBe(2);
    expect($util->getLastSync($this->b98, 'orders', false))->not->toBe($this->corte->format('Y-m-d H:i:s'));
});

test('loja fora do ar não grava log nem avança o corte', function (array $paginas) {
    $util = wooSyncUtil($paginas);

    expect(fn () => $util->syncOrders($this->b98, $this->dono))->toThrow(WooCommerceError::class);

    expect(wooSyncLogs($this->b98))->toBe(1);
    expect($util->getLastSync($this->b98, 'orders', false))->toBe($this->corte->format('Y-m-d H:i:s'));
})->with([
    'falha na primeira página' => [['falha']],
    // Página 1 com um pedido (o laço só pede a próxima quando a anterior veio cheia).
    'falha depois de uma página lida' => [[[(object) ['id' => 1, 'status' => 'completed']], 'falha']],
]);

test('a sincronização manual com a loja fora do ar responde erro e não avança o corte', function () {
    $util = wooSyncUtil(['falha']);
    app()->instance(WoocommerceUtil::class, $util);

    $resposta = app(\Modules\Woocommerce\Services\WoocommerceSyncService::class)->sincronizarOrders($this->b98, $this->dono);

    expect($resposta['success'])->toBe(0);
    expect(wooSyncLogs($this->b98))->toBe(1);
    expect($util->getLastSync($this->b98, 'orders', false))->toBe($this->corte->format('Y-m-d H:i:s'));
});

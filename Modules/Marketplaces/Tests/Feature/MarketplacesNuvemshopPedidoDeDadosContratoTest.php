<?php

declare(strict_types=1);
// @covers-us US-MKT-027

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\WebhookRecebido;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do webhook LGPD `customers/data_request` da Nuvemshop (US-MKT-027 · ADR 0443).
 *
 * O DoD da US diz: sem HMAC válido responde 401 e não grava; `customers/data_request` fica
 * PENDENTE para a empresa atender e o log não guarda e-mail, telefone nem documento do comprador.
 * A ADR 0443 diz que o pedido é registrado para a empresa da loja — então a loja da 99 cai na 99,
 * e a da 98 cai na 98 (o filtro troca de lado).
 *
 * Corpo no formato da documentação pública da Nuvemshop (webhooks LGPD), com dados fictícios.
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (schema UltimatePOS).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS (ADR 0358).');
    }
    if (! Schema::hasTable('mkt_webhook_log')) {
        $this->markTestSkipped('Tabelas mkt_* ausentes — migrations do Modules/Marketplaces não rodaram.');
    }
    config(['services.nuvemshop.ativo' => true, 'services.nuvemshop.client_secret' => 'segredo-app-teste']);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->nuvem = (int) Marketplace::query()->where('slug', Marketplace::NUVEMSHOP)->value('id');

    // SUPERADMIN: monta uma loja para cada empresa; cada uma com o seu store_id.
    foreach ([[$this->b98, '123'], [$this->b99, '555']] as [$biz, $loja]) {
        ContaVendedor::withoutGlobalScopes()->create([
            'business_id' => $biz, 'marketplace_id' => $this->nuvem, 'seller_id_external' => $loja,
            'access_token' => 'token-loja-'.$loja, 'status' => ContaVendedor::STATUS_ATIVA,
        ]);
    }
});

/** Corpo do `customers/data_request`, com o comprador fictício. */
function nsDadosCorpo(int $loja): array
{
    return [
        'store_id' => $loja,
        'customer' => ['id' => 1, 'email' => 'comprador@exemplo.test', 'phone' => '+5500000000000', 'identification' => '00000000191'],
        'orders_requested' => [213, 3415],
        'data_request' => ['id' => 456],
    ];
}

/** POST com o corpo cru assinado pelo segredo do app (ou com a assinatura dada). */
function nsDadosPost($t, array $corpo, ?string $assinatura = null)
{
    $cru = (string) json_encode($corpo);

    return $t->call('POST', '/webhook/marketplaces/nuvemshop/customers-data-request', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_LINKEDSTORE_HMAC_SHA256' => $assinatura ?? hash_hmac('sha256', $cru, 'segredo-app-teste'),
    ], $cru);
}

function nsDadosLogs(int $mkt)
{
    // SUPERADMIN: lê os logs das duas empresas para provar onde o pedido caiu.
    return WebhookRecebido::withoutGlobalScopes()->where('marketplace_id', $mkt)->orderBy('id')->get();
}

it('US-MKT-027 · customers/data_request sem assinatura válida responde 401 e não grava', function () {
    nsDadosPost($this, nsDadosCorpo(123), str_repeat('0', 64))->assertStatus(401);
    // Assinatura feita com outro segredo também é recusada.
    nsDadosPost($this, nsDadosCorpo(123), hash_hmac('sha256', (string) json_encode(nsDadosCorpo(123)), 'outro-segredo'))->assertStatus(401);

    expect(nsDadosLogs($this->nuvem))->toHaveCount(0);
});

it('US-MKT-027 · customers/data_request assinado fica pendente na empresa da loja, sem dado pessoal', function () {
    nsDadosPost($this, nsDadosCorpo(123))->assertOk();

    $logs = nsDadosLogs($this->nuvem);
    expect($logs)->toHaveCount(1);
    $log = $logs[0];
    $gravado = (string) DB::table('mkt_webhook_log')->where('id', $log->id)->value('payload');
    expect((int) $log->business_id)->toBe($this->b98)
        ->and($log->topic)->toBe('customers/data_request')
        ->and($log->processing_status)->toBe(WebhookRecebido::PENDENTE)
        ->and($log->signature_valid)->toBeTrue()
        ->and($log->payload['customer'])->toBe(['id' => 1])
        ->and($log->payload['orders_requested'])->toBe([213, 3415])
        ->and(str_contains($gravado, 'comprador@exemplo.test'))->toBeFalse()
        ->and(str_contains($gravado, '00000000191'))->toBeFalse()
        ->and(str_contains($gravado, '+5500000000000'))->toBeFalse();
});

it('US-MKT-027 · o pedido de dados da loja da 99 cai só na 99', function () {
    nsDadosPost($this, nsDadosCorpo(555))->assertOk();

    $logs = nsDadosLogs($this->nuvem);
    expect($logs)->toHaveCount(1)
        ->and((int) $logs[0]->business_id)->toBe($this->b99)
        ->and($logs->where('business_id', $this->b98))->toHaveCount(0);
});

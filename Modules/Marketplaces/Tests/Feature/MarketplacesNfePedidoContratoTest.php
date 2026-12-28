<?php

declare(strict_types=1);
// @covers-us US-MKT-009

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Jobs\EmitirNfeDoPedidoJob;
use Modules\Marketplaces\Services\Fiscal\CfopDoPedido;
use Modules\Marketplaces\SideEffects\EmitirNfeAoEnviar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato da NF-e do pedido de marketplace — parte que não depende do contador (US-MKT-009).
 *
 * Com a flag desligada (padrão até [W] conferir o CFOP), marcar como enviado não põe nada na
 * fila. Ligada, a nota só "pode sair" com destinatário completo e fora do Full; o CFOP sai do
 * mapeamento provisório do SPEC §5. Nenhum caminho daqui chama a SEFAZ.
 * Tenant 98 contra 99 (ADR 0358). SKIP em SQLite.
 */
it('US-MKT-009 · CFOP: mesma UF 5102, outra UF 6102, Full e UF ausente sem CFOP', function () {
    config(['marketplaces.nfe.cfop_mesma_uf' => '5102', 'marketplaces.nfe.cfop_outra_uf' => '6102']);

    expect(CfopDoPedido::resolver('SC', 'sc', 'me2'))->toBe('5102')
        ->and(CfopDoPedido::resolver('SC', 'SP', 'me2'))->toBe('6102')
        ->and(CfopDoPedido::resolver('SC', 'SP', 'fulfillment'))->toBeNull()
        ->and(CfopDoPedido::resolver('SC', null, 'me2'))->toBeNull()
        ->and(CfopDoPedido::resolver('', 'SP', 'me2'))->toBeNull();
});

it('US-MKT-009 · sem CFOP configurado pelo contador, ou CFOP fora de 1xxx-7xxx, não há CFOP', function () {
    config(['marketplaces.nfe.cfop_mesma_uf' => null, 'marketplaces.nfe.cfop_outra_uf' => '']);
    expect(CfopDoPedido::resolver('SC', 'SC', 'me2'))->toBeNull()
        ->and(CfopDoPedido::resolver('SC', 'SP', 'me2'))->toBeNull();

    config(['marketplaces.nfe.cfop_mesma_uf' => '9102', 'marketplaces.nfe.cfop_outra_uf' => '61']);
    expect(CfopDoPedido::resolver('SC', 'SC', 'me2'))->toBeNull()
        ->and(CfopDoPedido::resolver('SC', 'SP', 'me2'))->toBeNull();
});

it('US-MKT-009 · flag desligada: marcar como enviado não põe nada na fila', function () {
    Queue::fake();
    config(['marketplaces.nfe.automatica' => false]);

    (new EmitirNfeAoEnviar())->execute((new Transaction())->forceFill(['id' => 1, 'business_id' => 98]));

    Queue::assertNothingPushed();
});

it('US-MKT-009 · flag ligada: a nota só pode sair com destinatário completo e fora do Full', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mkt_orders')) {
        $this->markTestSkipped('Precisa do schema MySQL com as tabelas mkt_* (ADR 0358).');
    }
    config(['marketplaces.nfe.automatica' => true, 'marketplaces.nfe.cfop_mesma_uf' => '5102', 'marketplaces.nfe.cfop_outra_uf' => '6102']);
    $biz = (int) $this->seededTenant()->id;
    $b99 = (int) $this->seededSupportClientTenant()->id;
    $loc = (int) DB::table('business_locations')->where('business_id', $biz)->value('id');
    if ($loc === 0) {
        $this->markTestSkipped('Tenant 98 sem local de venda no seed.');
    }
    DB::table('business_locations')->where('id', $loc)->update(['state' => 'SC']);
    $user = (int) DB::table('users')->where('business_id', $biz)->value('id');
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => $loc, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $user,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
    // SUPERADMIN: fixture da conta e do pedido da 98.
    $conta = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $biz, 'marketplace_id' => $ml->id, 'seller_id_external' => 'nfe-1']);
    $pedido = PedidoMarketplace::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta->id, 'marketplace_id' => $ml->id, 'order_id_external' => 'NFE-'.uniqid(),
        'transaction_id' => $tx, 'status_external' => 'paid', 'shipping_type' => 'me2', 'buyer_external' => ['id' => 1],
    ]);

    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx))->toMatchArray(['pode' => false, 'motivo' => 'destinatário incompleto (documento e UF vêm do billing_info do ML)']);

    $pedido->forceFill(['buyer_external' => ['id' => 1, 'documento' => '12345678909', 'uf' => 'SP']])->save();
    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx)['pode'])->toBeFalse(); // sem o destinatário completo do faturamento

    $pedido->forceFill(['buyer_external' => ['id' => 1, 'documento' => '12345678909', 'uf' => 'SP', 'destinatario' => ['tax_number' => '12345678909', 'name' => 'Ana Teste', 'state' => 'SP', 'city' => 'Cidade Inexistente Teste', 'city_code' => null]]])->save();
    // Município fora da tabela de cidades: o NfeService usaria o do emitente → não pode sair.
    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx))->toMatchArray(['pode' => false, 'motivo' => 'município do destinatário não encontrado na tabela de cidades']);

    $pedido->forceFill(['buyer_external' => ['id' => 1, 'documento' => '12345678909', 'uf' => 'SP', 'destinatario' => ['tax_number' => '12345678909', 'name' => 'Ana Teste', 'state' => 'SP', 'city' => 'Sao Paulo', 'city_code' => '3550308']]])->save();
    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx))->toMatchArray(['pode' => true, 'motivo' => null, 'cfop' => '6102']);

    // Emite pelo NfeService com o destinatário e o CFOP (dublê: nenhum teste fala com a SEFAZ).
    $nfe = Mockery::mock(\Modules\NfeBrasil\Services\NfeService::class);
    $nfe->shouldReceive('emitirParaTransaction')->once()->withArgs(function (...$args) use ($tx) {
        return (int) $args[0]->id === $tx && $args[1] === '55' && $args[2] === false
            && $args[3]['tax_number'] === '12345678909'
            && $args[3]['intermediador'] === ['cnpj' => '03007331000141', 'id' => 'nfe-1'] && ($args[4] ?? null) === '6102';
    })->andReturn((new \Modules\NfeBrasil\Models\NfeEmissao())->forceFill(['status' => 'autorizada']));
    app()->instance(\Modules\NfeBrasil\Services\NfeService::class, $nfe);
    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);

    config(['marketplaces.nfe.cfop_outra_uf' => null]);
    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx))->toMatchArray(['pode' => false, 'motivo' => 'CFOP do marketplace não configurado (depende do contador)']);
    config(['marketplaces.nfe.cfop_outra_uf' => '6102']);

    $pedido->forceFill(['shipping_type' => 'fulfillment'])->save();
    expect(EmitirNfeDoPedidoJob::avaliar($biz, $tx)['pode'])->toBeFalse();

    // Outra empresa olhando a venda da 98: nunca "pode".
    expect(EmitirNfeDoPedidoJob::avaliar($b99, $tx))->toMatchArray(['pode' => false, 'motivo' => 'venda sem pedido de marketplace']);
});

it('US-MKT-009 · NF-e que não sai fica gravada no pedido: motivo do avaliar, nota rejeitada, exceção sem mensagem', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('mkt_orders', 'falha_motivo')) {
        $this->markTestSkipped('Precisa do schema MySQL com as tabelas mkt_* (ADR 0358).');
    }
    config(['marketplaces.nfe.automatica' => true, 'marketplaces.nfe.cfop_mesma_uf' => '5102', 'marketplaces.nfe.cfop_outra_uf' => '6102']);
    $biz = (int) $this->seededTenant()->id;
    $loc = (int) DB::table('business_locations')->where('business_id', $biz)->value('id');
    if ($loc === 0) {
        $this->markTestSkipped('Tenant 98 sem local de venda no seed.');
    }
    DB::table('business_locations')->where('id', $loc)->update(['state' => 'SC']);
    $user = (int) DB::table('users')->where('business_id', $biz)->value('id');
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => $loc, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $user,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
    // SUPERADMIN: fixture da conta e do pedido da 98.
    $conta = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $biz, 'marketplace_id' => $ml->id, 'seller_id_external' => 'nfe-falha']);
    $pedido = PedidoMarketplace::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta->id, 'marketplace_id' => $ml->id, 'order_id_external' => 'NFE-F-'.uniqid(),
        'transaction_id' => $tx, 'status_external' => 'paid', 'shipping_type' => 'me2', 'buyer_external' => ['id' => 1],
    ]);
    $linha = fn () => DB::table('mkt_orders')->where('business_id', $biz)->where('id', $pedido->id)->first();

    // (a) destinatário incompleto: motivo do avaliar no pedido.
    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);
    expect($linha()->falha_etapa)->toBe('nfe')
        ->and($linha()->falha_motivo)->toBe('NF-e não emitida: destinatário incompleto (documento e UF vêm do billing_info do ML)');

    $pedido->forceFill(['buyer_external' => ['id' => 1, 'documento' => '12345678909', 'uf' => 'SP', 'destinatario' => ['tax_number' => '12345678909', 'name' => 'Ana Teste', 'state' => 'SP', 'city' => 'Sao Paulo', 'city_code' => '3550308']]])->save();
    $emitir = function ($resposta) {
        $nfe = Mockery::mock(\Modules\NfeBrasil\Services\NfeService::class);
        $resposta instanceof Throwable
            ? $nfe->shouldReceive('emitirParaTransaction')->once()->andThrow($resposta)
            : $nfe->shouldReceive('emitirParaTransaction')->once()->andReturn((new \Modules\NfeBrasil\Models\NfeEmissao())->forceFill(['status' => $resposta]));
        app()->instance(\Modules\NfeBrasil\Services\NfeService::class, $nfe);
    };

    // (b) SEFAZ rejeita.
    $emitir('rejeitada');
    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);
    expect($linha()->falha_motivo)->toBe('NF-e rejeitada na SEFAZ');

    // (c) exceção: grava só o nome dela, nunca a mensagem (pode trazer dado do destinatário).
    $emitir(new RuntimeException('destinatário Ana Teste 12345678909 recusado'));
    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);
    expect($linha()->falha_motivo)->toBe('falha ao emitir a NF-e: RuntimeException')
        ->and($linha()->falha_motivo)->not->toContain('12345678909');

    // (d) autorizada: a falha da etapa some.
    $emitir('autorizada');
    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);
    expect($linha()->falha_etapa)->toBeNull()->and($linha()->falha_motivo)->toBeNull();
});

it('US-MKT-009 · dois despachos da mesma venda emitem uma nota só (fila única + reserva sob lockForUpdate)', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('mkt_orders', 'nfe_reservada_em')) {
        $this->markTestSkipped('Precisa do schema MySQL com as tabelas mkt_* (ADR 0358).');
    }
    config(['marketplaces.nfe.automatica' => true, 'marketplaces.nfe.cfop_mesma_uf' => '5102', 'marketplaces.nfe.cfop_outra_uf' => '6102']);
    $biz = (int) $this->seededTenant()->id;
    $b99 = (int) $this->seededSupportClientTenant()->id;
    $loc = (int) DB::table('business_locations')->where('business_id', $biz)->value('id');
    if ($loc === 0) {
        $this->markTestSkipped('Tenant 98 sem local de venda no seed.');
    }
    DB::table('business_locations')->where('id', $loc)->update(['state' => 'SC']);
    $user = (int) DB::table('users')->where('business_id', $biz)->value('id');
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => $loc, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $user,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
    // SUPERADMIN: fixture da conta e do pedido da 98, com destinatário completo.
    $conta = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $biz, 'marketplace_id' => $ml->id, 'seller_id_external' => 'nfe-unica']);
    $pedido = PedidoMarketplace::withoutGlobalScopes()->create([
        'business_id' => $biz, 'account_id' => $conta->id, 'marketplace_id' => $ml->id, 'order_id_external' => 'NFE-U-'.uniqid(),
        'transaction_id' => $tx, 'status_external' => 'paid', 'shipping_type' => 'me2',
        'buyer_external' => ['id' => 1, 'documento' => '12345678909', 'uf' => 'SP', 'destinatario' => ['tax_number' => '12345678909', 'name' => 'Ana Teste', 'state' => 'SP', 'city' => 'Sao Paulo', 'city_code' => '3550308']],
    ]);

    // (a) Na fila: o segundo despacho da mesma venda é descartado; o de outra venda/empresa não.
    Queue::fake();
    EmitirNfeDoPedidoJob::dispatch($biz, $tx);
    EmitirNfeDoPedidoJob::dispatch($biz, $tx);
    EmitirNfeDoPedidoJob::dispatch($b99, $tx);
    Queue::assertPushed(EmitirNfeDoPedidoJob::class, fn ($j) => $j->businessId === $biz && $j->transactionId === $tx);
    expect(Queue::pushed(EmitirNfeDoPedidoJob::class, fn ($j) => $j->businessId === $biz && $j->transactionId === $tx))->toHaveCount(1)
        ->and(Queue::pushed(EmitirNfeDoPedidoJob::class, fn ($j) => $j->businessId === $b99))->toHaveCount(1);

    // (b) Dois jobs rodando ao mesmo tempo: o segundo entra enquanto o primeiro está na SEFAZ
    // (simulado chamando o segundo de dentro da emissão). A reserva o barra: uma emissão só.
    $nfe = Mockery::mock(\Modules\NfeBrasil\Services\NfeService::class);
    $nfe->shouldReceive('emitirParaTransaction')->once()->andReturnUsing(function () use ($biz, $tx) {
        expect(DB::table('mkt_orders')->where('business_id', $biz)->where('transaction_id', $tx)->value('nfe_reservada_em'))->not->toBeNull();
        app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);

        return (new \Modules\NfeBrasil\Models\NfeEmissao())->forceFill(['status' => 'autorizada']);
    });
    app()->instance(\Modules\NfeBrasil\Services\NfeService::class, $nfe);

    app()->call([new EmitirNfeDoPedidoJob($biz, $tx), 'handle']);

    // Terminou: a reserva é liberada (a nota gravada pelo NfeService é que impede a próxima).
    expect(DB::table('mkt_orders')->where('id', $pedido->id)->value('nfe_reservada_em'))->toBeNull();
});

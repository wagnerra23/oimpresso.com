<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob;
use Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService;

uses(Tests\TestCase::class);

/**
 * US-NFE-051 — BuscarDfesRecebidosJob.
 *
 * Job é fino (delega ao service). Testa apenas que repassa o businessId.
 */

it('handle delega ao DistribuicaoDfeService::puxarLote com businessId', function () {
    $businessId = Tests\TestCase::SEEDED_TENANT_ID;
    // Depois das notas, o job lê se a empresa ligou o CT-e do frete. Sem banco semeado, a tabela vazia diz que não.
    if (! Schema::hasTable('business')) {
        Schema::create('business', function (Blueprint $t) {
            $t->id();
            $t->json('common_settings')->nullable();
        });
    }

    // Guarda o argumento recebido: o assert final mede a chamada, em vez de
    // um expect(true) decorativo que passaria mesmo sem o mock ser chamado.
    $recebido = [];
    $serviceMock = \Mockery::mock(DistribuicaoDfeService::class);
    $serviceMock->shouldReceive('puxarLote')
        ->once()
        ->with($businessId)
        ->andReturnUsing(function (int $biz) use (&$recebido) {
            $recebido[] = $biz;

            return ['processados' => 0, 'last_nsu' => 0];
        });

    $job = new BuscarDfesRecebidosJob($businessId);
    $job->handle($serviceMock);

    expect($recebido)->toBe([$businessId]);

    \Mockery::close();
});

it('expõe tags multi-tenant pra horizon dashboard', function () {
    $job = new BuscarDfesRecebidosJob(99);
    $tags = $job->tags();

    expect($tags)->toContain('nfebrasil');
    expect($tags)->toContain('dist-dfe');
    expect($tags)->toContain('biz:99');
});

it('businessId é readonly', function () {
    $job = new BuscarDfesRecebidosJob(7);
    expect($job->businessId)->toBe(7);
});

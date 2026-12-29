<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\WithSeededTenant;

/**
 * Limite do webhook whatsmeow por empresa (auditoria Whatsapp, lote 3, item 5).
 *
 * O daemon é UM IP para todas as empresas. Limite por IP faz a empresa movimentada derrubar o
 * recebimento das outras. O teste usa a rota real, com todos os middlewares dela: o grupo `api`
 * tem o próprio limite de 60/min por IP, além do que a rota declara.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema real.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    config(['cache.default' => 'array', 'whatsapp.whatsmeow.webhook_url_secret' => 'segredo-de-teste']);

    $this->uuid = [];
    foreach ([$this->biz->id, $this->outra->id] as $biz) {
        $this->uuid[$biz] = (string) Str::uuid();
        DB::table('business')->where('id', $biz)->update(['uuid' => $this->uuid[$biz]]);
    }
    // Evento desconhecido: autentica, passa pelo limite e responde 200 sem gravar nada.
    $this->evento = fn (int $biz, string $segredo = 'segredo-de-teste') => $this
        ->postJson("/api/whatsapp/webhook/whatsmeow/{$this->uuid[$biz]}?wh={$segredo}", ['type' => 'Ping'])
        ->getStatusCode();
});

it('a empresa recebe mais de 60 eventos por minuto do mesmo IP', function () {
    $status = collect(range(1, 70))->map(fn () => ($this->evento)($this->biz->id))->countBy()->all();

    expect($status)->toBe([200 => 70]);
});

it('o teto vem do config, e a empresa que estoura não derruba a outra', function () {
    config(['whatsapp.webhook.rate_limit_per_minute' => 5]);

    $status = collect(range(1, 6))->map(fn () => ($this->evento)($this->biz->id))->all();

    expect($status)->toBe([200, 200, 200, 200, 200, 429])
        ->and(($this->evento)($this->outra->id))->toBe(200);
});

it('a autenticação continua valendo: segredo errado é 401', function () {
    expect(($this->evento)($this->biz->id, 'errado'))->toBe(401);
});

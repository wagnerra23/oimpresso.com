<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\BuscaNasConversas;

uses(Tests\TestCase::class);

/**
 * UC-JUNICA-21 — "Procurar conversas" na tela única acha pelo título e pelo que foi dito, e só
 * as conversas da própria pessoa na própria empresa. Empresas fictícias 98 e 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    foreach (['jana_mensagens', 'jana_conversas'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('jana_conversas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('titulo')->nullable();
        $t->string('status')->default('ativa');
        $t->timestamp('iniciada_em')->nullable();
        $t->timestamps();
    });
    Schema::create('jana_mensagens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('conversa_id');
        $t->string('role');
        $t->text('content');
        $t->timestamp('created_at')->nullable();
    });
    DB::table('jana_conversas')->insert([
        ['id' => 1, 'business_id' => 98, 'user_id' => 7, 'titulo' => 'Conversa de hoje', 'iniciada_em' => '2026-12-14 08:00:00'],
        ['id' => 2, 'business_id' => 98, 'user_id' => 7, 'titulo' => 'Cobrança da Escola Fictícia', 'iniciada_em' => '2026-12-10 08:00:00'],
        ['id' => 3, 'business_id' => 98, 'user_id' => 8, 'titulo' => 'Da colega', 'iniciada_em' => '2026-12-14 09:00:00'],
        ['id' => 4, 'business_id' => 99, 'user_id' => 7, 'titulo' => 'Outra empresa', 'iniciada_em' => '2026-12-14 09:00:00'],
        ['id' => 5, 'business_id' => 98, 'user_id' => 7, 'titulo' => 'Pedido de lona', 'iniciada_em' => '2026-12-01 08:00:00'],
    ]);
    DB::table('jana_mensagens')->insert([
        ['id' => 1, 'conversa_id' => 1, 'role' => 'user', 'content' => 'Quanto falta receber da Escola Fictícia este mês?'],
        ['id' => 2, 'conversa_id' => 1, 'role' => 'assistant', 'content' => 'Faltam dois títulos.'],
        ['id' => 3, 'conversa_id' => 3, 'role' => 'user', 'content' => 'Escola Fictícia pediu agendas'],
        ['id' => 4, 'conversa_id' => 4, 'role' => 'user', 'content' => 'Escola Fictícia'],
        ['id' => 5, 'conversa_id' => 5, 'role' => 'system', 'content' => 'escola ficticia instrução interna'],
        ['id' => 6, 'conversa_id' => 5, 'role' => 'assistant', 'content' => 'O pedido de lona saiu.'],
    ]);
});

it('UC-JUNICA-21 · acha pelo que foi dito e pelo título, só da pessoa e da empresa', function () {
    $achou = app(BuscaNasConversas::class)->procurar(98, 7, '  escola  ');

    // Conversa 1 pela mensagem (falou disso por último), 2 pelo título. A 3 é da colega,
    // a 4 é de outra empresa e a 5 só tem a palavra numa mensagem de sistema.
    expect(array_column($achou, 'id'))->toBe(['1', '2'])
        ->and($achou[0]['trecho'])->toContain('Escola Fictícia')
        ->and($achou[1]['trecho'])->toBeNull();
});

it('UC-JUNICA-21 · a colega da mesma empresa não acha a conversa da outra pessoa', function () {
    expect(array_column(app(BuscaNasConversas::class)->procurar(98, 8, 'Escola'), 'id'))->toBe(['3'])
        ->and(app(BuscaNasConversas::class)->procurar(99, 8, 'Escola'))->toBe([]);
});

it('UC-JUNICA-21 · termo curto não procura, e coringa do banco é texto comum', function () {
    $busca = app(BuscaNasConversas::class);

    expect($busca->procurar(98, 7, 'e'))->toBe([])
        ->and($busca->procurar(98, 7, '%%'))->toBe([])
        ->and($busca->procurar(98, 7, '_'))->toBe([])
        ->and($busca->procurar(0, 7, 'Escola'))->toBe([]);
});

it('UC-JUNICA-21 · o trecho mostra o pedaço em volta do que foi procurado', function () {
    $longo = str_repeat('antes ', 30).'a palavra lona aparece aqui'.str_repeat(' depois', 30);
    $t = BuscaNasConversas::trecho($longo, 'LONA', 10);

    expect($t)->toStartWith('…')->toEndWith('…')->toContain('lona')
        ->and(mb_strlen($t))->toBeLessThan(40);
});

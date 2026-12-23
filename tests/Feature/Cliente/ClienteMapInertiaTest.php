<?php

declare(strict_types=1);
// Cobre UC-CMAP-01, UC-CMAP-02, UC-CMAP-03 (Map.casos.md) - G-2 rastreabilidade caso-teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lane de casos do Map (Fase 2 — "ligar a máquina do protocolo").
 *
 * Prova COMPORTAMENTAL de que a flag MWART `cliente_map` liga o Inertia render
 * (Cliente/Map) em vez do Blade legacy `contact.contact_map` + que a lista de
 * clientes do mapa é isolada por business_id (Tier 0, ADR 0093) — âncora real,
 * NÃO o Wave1MapInertiaTest (source-grep, em quarentena de suíte).
 *
 * Backend: ContactController::contactMap() (routes/web.php GET /contacts/map).
 * Gate de permissão: customer.view OU supplier.view (admin seedado biz=1 tem).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant(); // tenant de teste (ADR 0358)
    // contactMap exige customer.view ou supplier.view (ContactController).
    $this->user = $this->usuarioComPermissoes(['customer.view'], $this->business);

    // Versão de assets pedida ao próprio middleware: com '1' fixo, o servidor (que usa o md5
    // do manifest) via versão diferente e respondia 409 pedindo recarga da página.
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    // Cutover F5 (2026-10-27): a chave desligada não volta mais ao Blade. Desligá-la aqui
    // é a prova — se o fallback voltar, este teste deixa de receber Inertia.
    config(['mwart.cliente_map.enabled' => false]);

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'business.id' => $this->business->id]);
});

test('UC-CMAP-01 · GET /contacts/map renderiza Inertia Cliente/Map com contacts/all_contacts', function () {
    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        ->get('/contacts/map');

    $response->assertStatus(200);

    $page = $response->headers->get('X-Inertia')
        ? json_decode($response->getContent(), true)
        : null;

    expect($page)->not->toBeNull('Response não é Inertia — o Blade legado voltou?');
    expect($page['component'] ?? null)->toBe('Cliente/Map');
    expect($page['props'] ?? [])->toHaveKey('contacts');
    expect($page['props'] ?? [])->toHaveKey('all_contacts');
});

test('UC-CMAP-02 · Tier 0 — o mapa não lista cliente de outro business', function () {
    $otherBusiness = $this->seededSupportClientTenant(); // adversário fictício 99 (ADR 0358), nunca biz=4

    $marca = 'Map '.uniqid();
    $meuName = 'Cliente Proprio '.$marca;
    DB::table('contacts')->insert([
        'business_id' => $this->business->id,
        // created_by é FK para users: sem ele o INSERT cai (1452).
        'created_by' => $this->user->id,
        'type' => 'customer',
        'name' => $meuName,
        'contact_status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $otherName = 'Cliente Estrangeiro '.$marca;
    DB::table('contacts')->insert([
        'business_id' => $otherBusiness->id,
        // created_by é FK para users: um usuário DAQUELA empresa (o insert nunca tinha rodado).
        'created_by' => \App\User::factory()->create(['business_id' => $otherBusiness->id])->id,
        'type' => 'customer',
        'name' => $otherName,
        'contact_status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        // A lista vem cortada em 100: busca pelo pedaço comum aos dois nomes.
        ->get('/contacts/map?q='.urlencode($marca));

    $response->assertStatus(200);
    $page = json_decode($response->getContent(), true);

    $names = collect($page['props']['all_contacts'] ?? [])->pluck('name')->all();
    // Anti-vácuo: o cliente do PRÓPRIO business tem que aparecer — sem isto, uma lista vazia
    // passaria pelo not->toContain abaixo sem medir isolamento nenhum.
    expect($names)->toContain($meuName);
    expect($names)->not->toContain($otherName); // global scope biz esconde o estrangeiro
});

test('UC-CMAP-03 · a lista vem cortada em 100, quem tem posição primeiro, e a busca acha quem ficou fora', function () {
    $marca = 'Lote'.uniqid();
    $linha = fn (string $nome, ?string $posicao = null) => [
        'business_id' => $this->business->id, 'created_by' => $this->user->id, 'type' => 'customer', 'name' => $nome,
        'mobile' => '', 'position' => $posicao, 'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ];
    DB::table('contacts')->insert([
        ...array_map(fn (int $i) => $linha(sprintf('%s A%03d', $marca, $i)), range(1, 104)),
        $linha("{$marca} Z100%", '-27.5, -48.5'),
    ]);
    $abrir = fn (string $q) => json_decode($this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        ->get('/contacts/map?q='.urlencode($q))->assertStatus(200)->getContent(), true)['props'];

    $lote = $abrir($marca);
    expect($lote['all_contacts'])->toHaveCount(100);
    expect($lote['totais']['encontrados'])->toBe(105);
    expect($lote['all_contacts'][0]['name'])->toBe("{$marca} Z100%");

    // A104 ficou fora dos 100; e o % digitado é texto, não curinga.
    expect(array_column($abrir("{$marca} A104")['all_contacts'], 'name'))->toBe(["{$marca} A104"]);
    expect($abrir("{$marca} %04")['all_contacts'])->toBe([]);
});

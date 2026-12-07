<?php

declare(strict_types=1);
// Cobre UC-CIMP-01 (Import.casos.md) - G-2 rastreabilidade caso-teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;

/**
 * Lane de casos do Import (Fase 2 — "ligar a máquina do protocolo").
 *
 * Prova COMPORTAMENTAL de que a flag MWART `cliente_import` liga o Inertia render
 * (Cliente/Import) em vez do Blade legacy `contact.import` — âncora real, NÃO o
 * Wave1ImportInertiaTest (source-grep, em quarentena de suíte, fora de lane).
 *
 * Backend: ContactController::getImportContacts() (routes/web.php GET /contacts/import).
 * Gate de permissão: customer.create OU supplier.create (admin seedado biz=1 tem).
 *
 * Skip-graceful em sqlite :memory: sem schema UPOS (padrão ClienteEditInertiaTest).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant(); // tenant de teste (ADR 0358)
    // getImportContacts exige customer.create ou supplier.create (ContactController).
    $this->user = $this->usuarioComPermissoes(['customer.create'], $this->business);

    // Força o branch Inertia pra qualquer tenant (sem gate por biz).
    // Cutover F5 (2026-10-27): a chave desligada não volta mais ao Blade. Desligá-la aqui
    // é a prova — se o fallback voltar, este teste deixa de receber Inertia.
    config(['mwart.cliente_import.enabled' => false]);

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'business.id' => $this->business->id]);
});

test('UC-CIMP-01 · GET /contacts/import renderiza Inertia Cliente/Import mesmo com a chave desligada', function () {
    // Versão de assets pedida ao próprio middleware: com '1' fixo, o servidor (que usa o md5
    // do manifest) via versão diferente e respondia 409 pedindo recarga da página.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])
        ->get('/contacts/import');

    $response->assertStatus(200);

    $page = $response->headers->get('X-Inertia')
        ? json_decode($response->getContent(), true)
        : null;

    expect($page)->not->toBeNull('Response não é Inertia — o Blade legado voltou?');
    expect($page['component'] ?? null)->toBe('Cliente/Import');
    // O wizard sempre reporta se o PHP Zip está disponível (banner de aviso).
    expect($page['props'] ?? [])->toHaveKey('zip_available');
});

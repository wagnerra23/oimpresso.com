<?php

declare(strict_types=1);
// Cobre UC-CEDI-01, UC-CEDI-02, UC-CEDI-03 (Edit.casos.md) - G-2 rastreabilidade caso-teste.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GUARD — ContactController::edit() + update() Inertia path.
 *
 * Bug 2026-05-26 (reportado Wagner):
 * (1) edit() omitia campos BR (cpf_cnpj, IE, IM, nome_fantasia, etc.) no
 *     payload Inertia::render — frontend Edit.tsx exibia campos vazios mesmo
 *     com valor no banco;
 * (2) update() tinha TODO o corpo dentro de `if (isLegacyAjax())` — Inertia
 *     PUT retornava void e o client lançava "All Inertia requests must
 *     receive a valid Inertia response". Refator: processContactUpdate()
 *     helper + branch Inertia explícito.
 *
 * Multi-tenant Tier 0 (ADR 0093): cross-tenant biz=99 vs biz=1 retorna 404
 * (NÃO 403 — não vaza existência do recurso).
 *
 * Skip-graceful em sqlite :memory: que não roda migrations UPOS (CI).
 * Padrão copiado de tests/Feature/Cliente/ClienteDrawerCadastroAutosaveTest.php.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    if (! Schema::hasColumn('contacts', 'cpf_cnpj')) {
        $this->markTestSkipped('Migration 2026_05_21_140000 (BR fields) ainda não rodou neste ambiente.');
    }

    $this->business = $this->seededTenant(); // tenant de teste (ADR 0358) — skip acionável se o seed faltar
    // edit()/update() exigem customer.update (ou supplier.update / *.view_own) no ContactController.
    $this->user = $this->usuarioComPermissoes(['customer.update'], $this->business);

    // Versão de assets pedida ao próprio middleware: com '1' fixo, o servidor (que usa o md5
    // do manifest) via versão diferente e respondia 409 pedindo recarga da página.
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    // Cutover F5 (2026-10-27): a chave desligada não volta mais ao Blade.
    config(['mwart.cliente_edit.enabled' => false]);

    $now = now();
    $this->contactId = DB::table('contacts')->insertGetId([
        'business_id' => $this->business->id,
        'created_by' => $this->user->id,
        'type' => 'customer',
        'contact_type' => 'business',
        // Sem first_name/last_name: as colunas não existem mais em contacts (schema:dump de prod).
        // O formulário ainda MANDA esses campos no PUT abaixo — o controller monta `name` e os descarta.
        'name' => 'Cliente Edit Inertia Test',
        'mobile' => '11999990000',
        'contact_status' => 'active',
        // Campos BR que o bug fix preserva no payload edit().
        'cpf_cnpj' => '11222333000181',
        'rg' => null,
        'inscricao_estadual' => '111222333444',
        'inscricao_municipal' => 'IM-123',
        'indicador_ie' => 1,
        'nome_fantasia' => 'Fantasia LTDA',
        'consumidor_final' => false,
        'contribuinte' => true,
        'regime' => 'simples',
        'suframa' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id]);
});

// Cleanup automático via DatabaseTransactions::class (rollback no teardown).

// ---------------------------------------------------------------------
// edit() — payload Inertia inclui campos BR (bug fix 2026-05-26 #1)
// ---------------------------------------------------------------------

test('UC-CEDI-01 · GET /contacts/{id}/edit Inertia retorna campos BR no props.contact (não-null)', function () {
    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        ->get("/contacts/{$this->contactId}/edit");

    $response->assertStatus(200);

    $page = $response->headers->get('X-Inertia')
        ? json_decode($response->getContent(), true)
        : null;

    expect($page)->not->toBeNull('Response não é Inertia — o Blade legado voltou?');
    expect($page['component'] ?? null)->toBe('Cliente/Edit');

    $contact = $page['props']['contact'] ?? [];

    // Campos BR previously missing — guard contra regressão.
    expect($contact)->toHaveKey('cpf_cnpj');
    expect($contact['cpf_cnpj'])->toBe('11222333000181');
    expect($contact)->toHaveKey('inscricao_estadual');
    expect($contact['inscricao_estadual'])->toBe('111222333444');
    expect($contact)->toHaveKey('inscricao_municipal');
    expect($contact['inscricao_municipal'])->toBe('IM-123');
    expect($contact)->toHaveKey('indicador_ie');
    expect($contact['indicador_ie'])->toBe(1);
    expect($contact)->toHaveKey('nome_fantasia');
    expect($contact['nome_fantasia'])->toBe('Fantasia LTDA');
    expect($contact)->toHaveKey('consumidor_final');
    expect($contact['consumidor_final'])->toBeFalse();
    expect($contact)->toHaveKey('contribuinte');
    expect($contact['contribuinte'])->toBeTrue();
    expect($contact)->toHaveKey('regime');
    expect($contact['regime'])->toBe('simples');
    expect($contact)->toHaveKey('rg');
    expect($contact)->toHaveKey('suframa');
});

// ---------------------------------------------------------------------
// update() — Inertia PUT retorna redirect com flash (bug fix 2026-05-26 #2)
// ---------------------------------------------------------------------

test('UC-CEDI-02 · PUT /contacts/{id} via Inertia atualiza cpf_cnpj e redireciona com flash', function () {
    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        ->put("/contacts/{$this->contactId}", [
            'type' => 'customer',
            'contact_type_radio' => 'business',
            'first_name' => 'Cliente Edit',
            'last_name' => 'Inertia Atualizado',
            'cpf_cnpj' => '11444777000161',
            'nome_fantasia' => 'Fantasia Renomeada',
            // 'presumido' é o valor que o formulário de cliente manda (resources/js/Lib/format-br.ts)
            // e o único que a UpdateContactRequest aceita (in:simples,presumido,real,mei). O teste
            // nasceu mandando 'lucro_presumido' — vocabulário do Fiscal/NF-e —, a validação recusava
            // o PUT, e como o arquivo nunca rodou em CI ninguém viu.
            'regime' => 'presumido',
            'consumidor_final' => false,
            'contribuinte' => true,
            'opening_balance' => '0',
            'credit_limit' => '',
        ]);

    // Inertia redirect: 302 (Inertia client interpreta como navegação interna).
    // 303, não 302: o middleware do Inertia (v3) converte o 302 de PUT/PATCH/DELETE em 303
    // para o navegador seguir com GET (vendor/inertiajs/inertia-laravel/src/Middleware.php).
    $response->assertStatus(303);
    // O 303 também é o que volta quando a validação recusa (redirect back). Sem isto a recusa
    // aparecia lá embaixo como "o CPF não mudou", longe da causa.
    $response->assertSessionHasNoErrors();

    $contact = DB::table('contacts')->where('id', $this->contactId)->first();

    expect($contact->cpf_cnpj)->toBe('11444777000161');
    expect($contact->nome_fantasia)->toBe('Fantasia Renomeada');
    expect($contact->regime)->toBe('presumido');
});

// ---------------------------------------------------------------------
// Multi-tenant Tier 0 — biz=99 não vê edit de biz=1 (404)
// ---------------------------------------------------------------------

test('UC-CEDI-03 · Tier 0 — user de outro business recebe 404 ao tentar GET edit', function () {
    $otherBusiness = DB::table('business')->where('id', '!=', $this->business->id)->first();
    if (! $otherBusiness) {
        $this->markTestSkipped('Sem 2º business pra teste cross-tenant.');
    }

    // Com a MESMA permissão: assim o 404 prova isolamento por business, e não falta de acesso.
    $otherUser = $this->usuarioComPermissoes(['customer.update'], \App\Business::findOrFail($otherBusiness->id));

    $this->actingAs($otherUser);
    session(['user.business_id' => $otherBusiness->id]);

    $response = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia])
        ->get("/contacts/{$this->contactId}/edit");

    // findOrFail no edit() retorna 404 quando contact não pertence ao business da sessão.
    $response->assertStatus(404);
});

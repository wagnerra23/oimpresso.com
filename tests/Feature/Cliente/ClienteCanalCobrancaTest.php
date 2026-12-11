<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\CanaisDeCobranca;

// @covers-us US-RB-059

/**
 * US-RB-059 — "Cobrança por" na aba Contato da gaveta do cliente (UC-CIDX-47).
 *
 * Prova as duas pontas: o PATCH grava `contacts.canal_cobranca` e a regra que a régua e o envio ao
 * emitir usam (`CanaisDeCobranca::para`) lê esse valor. Tenant 98 e vizinho 99 (ADR 0358), transação
 * desfeita. Não mexe em valor nem estoque.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts') || ! Schema::hasColumn('contacts', 'canal_cobranca')) {
        $this->markTestSkipped('contacts.canal_cobranca ausente — rode migrate (MySQL).');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['customer.update'], $this->business);
    $this->contactId = DB::table('contacts')->insertGetId([
        'business_id' => $this->business->id, 'created_by' => $this->user->id, 'type' => 'customer',
        'name' => 'Cliente Canal Cobrança Test', 'mobile' => '47999990000', 'email' => 'canal@example.test',
        'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id]);
});

function canalCobrancaGravado(int $id): ?string
{
    return DB::table('contacts')->where('id', $id)->value('canal_cobranca');
}

it('UC-CIDX-47 · "Só WhatsApp" grava whatsapp e a regra da cobrança passa a usar só ele, com o e-mail de reserva', function () {
    $this->patchJson("/cliente/{$this->contactId}/contato", ['canal_cobranca' => 'whatsapp'])
        ->assertOk()
        ->assertJsonPath('contact.canal_cobranca', 'whatsapp');

    expect(canalCobrancaGravado($this->contactId))->toBe('whatsapp');
    $contato = \App\Contact::withoutGlobalScopes()->find($this->contactId); // SUPERADMIN: teste lê o que gravou
    expect(app(CanaisDeCobranca::class)->para($contato, true))
        ->toBe(['whatsapp', CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR]);
});

it('UC-CIDX-47 · "Só e-mail" grava email e a regra não usa o WhatsApp; "WhatsApp e e-mail" volta para os dois', function () {
    $this->patchJson("/cliente/{$this->contactId}/contato", ['canal_cobranca' => 'email'])->assertOk();
    $contato = \App\Contact::withoutGlobalScopes()->find($this->contactId); // SUPERADMIN: idem
    expect(app(CanaisDeCobranca::class)->para($contato, true))->toBe(['email']);

    $this->patchJson("/cliente/{$this->contactId}/contato", ['canal_cobranca' => 'ambos'])
        ->assertOk()
        ->assertJsonPath('contact.canal_cobranca', 'ambos');
    $contato = \App\Contact::withoutGlobalScopes()->find($this->contactId); // SUPERADMIN: idem
    expect(app(CanaisDeCobranca::class)->para($contato, true))->toBe(['email', 'whatsapp']);
});

it('UC-CIDX-47 · valor fora da lista volta 422 e não grava', function () {
    $this->patchJson("/cliente/{$this->contactId}/contato", ['canal_cobranca' => 'telefone'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['canal_cobranca']);

    expect(canalCobrancaGravado($this->contactId))->toBeNull();
});

it('UC-CIDX-47 · Tier 0: usuário de outra empresa, com a mesma permissão, recebe 404 e não grava', function () {
    $vizinho = $this->seededSupportClientTenant();
    $outro = $this->usuarioComPermissoes(['customer.update'], $vizinho);
    $this->actingAs($outro);
    session(['user.business_id' => $vizinho->id]);

    $this->patchJson("/cliente/{$this->contactId}/contato", ['canal_cobranca' => 'email'])->assertStatus(404);

    expect(canalCobrancaGravado($this->contactId))->toBeNull();
});

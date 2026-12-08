<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-CIDX-42 e UC-CIDX-43 — o fornecedor cadastrado pela lista de contatos aparece na busca de
 * fornecedor da compra (`GET /purchases/get_suppliers`, `Contact::scopeOnlySuppliers`).
 *
 * Fonte: ROTA LIVRE, 2026-12-08 — a loja cadastrava o fornecedor para dar entrada na nota e ele não
 * aparecia na compra nem na aba Fornecedores. Duas causas:
 *  - o botão "Novo fornecedor" mandava `type=customer` ao `POST /cliente/draft` (comparava a aba
 *    com 'fornecedor'; o valor é 'supplier'). O lado JS está em tests/js/cliente-novo-fornecedor.test.ts;
 *    aqui fica o lado servidor: rascunho `supplier` entra na busca da compra (UC-CIDX-42);
 *  - marcar "Fornecedor" em Papéis (`PATCH /cliente/{id}/papeis`) mudava só `is_supplier`, e a
 *    compra lê `type` (UC-CIDX-43).
 *
 * Tenant de teste 98 (ADR 0358). Nada aqui toca valor nem estoque.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql.');
    }
    if (! Schema::hasColumn('contacts', 'is_supplier')) {
        $this->markTestSkipped('Migration 2026_05_24_200000 (papéis do contato) não rodou neste ambiente.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(
        ['customer.view', 'customer.create', 'customer.update', 'supplier.view', 'supplier.create', 'supplier.update'],
        $this->business,
    );
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->business->id,
        'user.id' => $this->user->id,
        'business.id' => $this->business->id,
    ]);
});

/** Ids que a busca de fornecedor da compra devolve para o termo. */
function fornecedoresDaCompra($teste, string $termo): array
{
    $r = $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/purchases/get_suppliers?q='.urlencode($termo));
    $r->assertOk();

    return array_map('intval', array_column((array) json_decode((string) $r->getContent(), true), 'id'));
}

/** Contato da empresa de teste com nome único, para a busca da compra achar só ele. */
function contatoDeTeste($teste, array $campos): int
{
    return (int) DB::table('contacts')->insertGetId(array_merge([
        'business_id' => $teste->business->id,
        'created_by' => $teste->user->id,
        'name' => 'Fornecedor UC43 '.uniqid(),
        'mobile' => '',
        'contact_status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ], $campos));
}

it('UC-CIDX-42 · rascunho criado como fornecedor aparece na busca de fornecedor da compra', function () {
    $r = $this->postJson('/cliente/draft', ['type' => 'supplier']);
    $r->assertStatus(201);
    $id = (int) $r->json('id');

    $nome = 'Fornecedor UC42 '.uniqid();
    DB::table('contacts')->where('id', $id)->update(['name' => $nome]);

    expect(fornecedoresDaCompra($this, $nome))->toContain($id);
});

it('UC-CIDX-43 · cliente marcado como fornecedor em Papéis passa a aparecer na compra (type both)', function () {
    $id = contatoDeTeste($this, ['type' => 'customer', 'is_customer' => 1, 'is_supplier' => 0]);
    $nome = (string) DB::table('contacts')->where('id', $id)->value('name');

    // Pré-condição: antes de marcar, a compra não o acha (é o que a loja via).
    expect(fornecedoresDaCompra($this, $nome))->not->toContain($id);

    $this->patchJson("/cliente/{$id}/papeis", ['is_supplier' => true])->assertOk();

    $linha = DB::table('contacts')->where('id', $id)->first();
    expect($linha->type)->toBe('both')
        ->and((int) $linha->is_supplier)->toBe(1)
        ->and((int) $linha->is_customer)->toBe(1);
    expect(fornecedoresDaCompra($this, $nome))->toContain($id);
});

it('UC-CIDX-43 · trocar cliente por fornecedor em Papéis grava type supplier', function () {
    $id = contatoDeTeste($this, ['type' => 'customer', 'is_customer' => 1, 'is_supplier' => 0]);

    $this->patchJson("/cliente/{$id}/papeis", ['is_supplier' => true, 'is_customer' => false])->assertOk();

    expect(DB::table('contacts')->where('id', $id)->value('type'))->toBe('supplier');
});

it('UC-CIDX-43 · desmarcar fornecedor tira o contato da compra (type volta a customer)', function () {
    $id = contatoDeTeste($this, ['type' => 'both', 'is_customer' => 1, 'is_supplier' => 1]);
    $nome = (string) DB::table('contacts')->where('id', $id)->value('name');
    expect(fornecedoresDaCompra($this, $nome))->toContain($id);

    $this->patchJson("/cliente/{$id}/papeis", ['is_supplier' => false])->assertOk();

    expect(DB::table('contacts')->where('id', $id)->value('type'))->toBe('customer');
    expect(fornecedoresDaCompra($this, $nome))->not->toContain($id);
});

it('UC-CIDX-43 · papel só de funcionário não mexe no type', function () {
    $id = contatoDeTeste($this, ['type' => 'customer', 'is_customer' => 1, 'is_supplier' => 0, 'is_employee' => 0]);

    $this->patchJson("/cliente/{$id}/papeis", ['is_employee' => true, 'is_customer' => false])->assertOk();

    expect(DB::table('contacts')->where('id', $id)->value('type'))->toBe('customer');
});

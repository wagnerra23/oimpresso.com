<?php

declare(strict_types=1);

use App\Contact;
use App\Utils\ContactUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-CIDX-44 e UC-CIDX-45 — o `type` (lido pela busca da compra e da venda) e os papéis
 * `is_customer`/`is_supplier`/… (lidos pelas abas da tela de Clientes) andam juntos em TODO
 * caminho de cadastro, não só no botão "Novo fornecedor" (UC-CIDX-42).
 *
 * Fonte: ROTA LIVRE, 2026-12-08 — fornecedor cadastrado não aparecia em um dos dois lugares.
 * Varredura dos caminhos: o cadastro rápido da compra/venda e a edição antiga passam por
 * ContactUtil::createNewContact / updateContact (gravavam só `type`); WooCommerce, importação de
 * vendas e a empresa nova usam Contact::create direto (idem); e os botões "Novo funcionário",
 * "Novo representante" e "Novo cadastro" criavam o rascunho como cliente.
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
    // createNewContact/updateContact leem request()->session() (numeração do contato), como
    // no ContactController::store real; chamados direto aqui, o request precisa da sessão.
    request()->setLaravelSession(app('session')->driver());
});

function papeisDe(int $id): array
{
    $l = DB::table('contacts')->where('id', $id)->first();

    return [
        'type' => (string) $l->type,
        'cliente' => (int) $l->is_customer,
        'fornecedor' => (int) $l->is_supplier,
        'funcionario' => (int) $l->is_employee,
        'representante' => (int) $l->is_representative,
        'outros' => (int) ($l->is_other ?? 0),
    ];
}

function cadastroRapido($teste, string $type): int
{
    $r = app(ContactUtil::class)->createNewContact([
        'business_id' => $teste->business->id,
        'created_by' => $teste->user->id,
        'type' => $type,
        'name' => 'Cadastro UC44 '.uniqid(),
        'mobile' => '',
    ]);

    return (int) $r['data']->id;
}

it('UC-CIDX-44 · cadastro rápido da compra (createNewContact type supplier) entra na aba Fornecedores', function () {
    $p = papeisDe(cadastroRapido($this, 'supplier'));

    expect($p['fornecedor'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-44 · cadastro rápido da venda (type customer) entra na aba Clientes', function () {
    $p = papeisDe(cadastroRapido($this, 'customer'));

    expect($p['cliente'])->toBe(1)->and($p['fornecedor'])->toBe(0);
});

it('UC-CIDX-44 · cadastro type both entra nas duas abas', function () {
    $p = papeisDe(cadastroRapido($this, 'both'));

    expect($p['cliente'])->toBe(1)->and($p['fornecedor'])->toBe(1);
});

it('UC-CIDX-44 · Contact::create direto (WooCommerce, importação) também grava o papel', function () {
    $c = Contact::create([
        'business_id' => $this->business->id,
        'created_by' => $this->user->id,
        'type' => 'customer',
        'name' => 'Woo UC44 '.uniqid(),
        'mobile' => '',
    ]);

    expect(papeisDe((int) $c->id)['cliente'])->toBe(1);
});

it('UC-CIDX-44 · papéis gravados de propósito não são sobrescritos pelo type', function () {
    $c = Contact::create([
        'business_id' => $this->business->id,
        'created_by' => $this->user->id,
        'type' => 'customer',
        'name' => 'Funcionario UC44 '.uniqid(),
        'mobile' => '',
        'is_employee' => 1,
    ]);
    $p = papeisDe((int) $c->id);

    expect($p['funcionario'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-44 · lead não ganha papel de cliente', function () {
    $c = Contact::create([
        'business_id' => $this->business->id,
        'created_by' => $this->user->id,
        'type' => 'lead',
        'name' => 'Lead UC44 '.uniqid(),
        'mobile' => '',
    ]);

    expect(papeisDe((int) $c->id)['cliente'])->toBe(0);
});

it('UC-CIDX-44 · trocar o tipo na edição antiga (updateContact) leva a aba junto', function () {
    $id = cadastroRapido($this, 'customer');

    app(ContactUtil::class)->updateContact(['type' => 'supplier'], $id, $this->business->id);

    $p = papeisDe($id);
    expect($p['type'])->toBe('supplier')->and($p['fornecedor'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-44 · editar sem trocar o tipo não mexe nos papéis', function () {
    $id = cadastroRapido($this, 'customer');
    DB::table('contacts')->where('id', $id)->update(['is_employee' => 1]);

    app(ContactUtil::class)->updateContact(['type' => 'customer', 'city' => 'Gravatal'], $id, $this->business->id);

    $p = papeisDe($id);
    expect($p['cliente'])->toBe(1)->and($p['funcionario'])->toBe(1)->and($p['fornecedor'])->toBe(0);
});

it('UC-CIDX-45 · "Novo funcionário" cria o rascunho como funcionário, não como cliente', function () {
    $id = (int) $this->postJson('/cliente/draft', ['type' => 'customer', 'papel' => 'employee'])
        ->assertStatus(201)->json('id');

    $p = papeisDe($id);
    expect($p['funcionario'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-45 · "Novo representante" cria o rascunho como representante', function () {
    $id = (int) $this->postJson('/cliente/draft', ['type' => 'customer', 'papel' => 'representative'])
        ->assertStatus(201)->json('id');

    $p = papeisDe($id);
    expect($p['representante'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-45 · "Novo cadastro" (Outros) cria o rascunho em Outros', function () {
    if (! Schema::hasColumn('contacts', 'is_other')) {
        $this->markTestSkipped('Coluna is_other ausente neste ambiente.');
    }
    $id = (int) $this->postJson('/cliente/draft', ['type' => 'customer', 'papel' => 'other'])
        ->assertStatus(201)->json('id');

    $p = papeisDe($id);
    expect($p['outros'])->toBe(1)->and($p['cliente'])->toBe(0);
});

it('UC-CIDX-45 · aba Clientes e Fornecedores ignoram o papel enviado', function () {
    $cli = papeisDe((int) $this->postJson('/cliente/draft', ['type' => 'customer', 'papel' => 'customer'])->json('id'));
    $forn = papeisDe((int) $this->postJson('/cliente/draft', ['type' => 'supplier', 'papel' => 'employee'])->json('id'));

    expect($cli['cliente'])->toBe(1)
        ->and($forn['fornecedor'])->toBe(1)->and($forn['funcionario'])->toBe(0);
});

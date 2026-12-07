<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-CIDX-36 — o cadastro criado pelo botão "Novo cliente" aparece na aba Clientes.
 *
 * Fonte: teste de usabilidade por tarefa, T5 (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`,
 * conserto 1): ao fechar a gaveta, o cliente novo não aparecia na aba Clientes, só em "Todos".
 * Causa: `POST /cliente/draft` gravava `type=customer` sem `is_customer=1`, e a aba filtra pelo
 * papel (`PessoaEscopo::papel`, ADR 0188). O teste mede o contador da aba (prop deferida
 * `tab_counts`, pedida com os headers que o @inertiajs/core manda — §5 2026-09-08) antes e
 * depois do rascunho, e o papel gravado.
 *
 * Tenant de teste 98 (ADR 0358). Nada aqui toca valor nem estoque.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('contacts')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql.');
    }
    if (! Schema::hasColumn('contacts', 'is_customer')) {
        $this->markTestSkipped('Migration 2026_05_24_200000 (papéis do contato) não rodou neste ambiente.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(
        ['customer.view', 'customer.create', 'supplier.view', 'supplier.create'],
        $this->business,
    );
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->business->id,
        'user.id' => $this->user->id,
        'business.id' => $this->business->id,
    ]);
});

function rascunhoContadoresAbas($teste): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $teste->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Cliente/Index',
        'X-Inertia-Partial-Data' => 'tab_counts',
        'Accept' => 'text/html, application/xhtml+xml',
    ])->get('/cliente?type=customer');
    $r->assertOk();

    $contadores = $r->json('props.tab_counts');
    expect($contadores)->toBeArray()->toHaveKey('customer');

    return $contadores;
}

it('UC-CIDX-36 · rascunho de "Novo cliente" nasce com o papel de cliente e entra na aba Clientes', function () {
    $antes = rascunhoContadoresAbas($this);

    $r = $this->postJson('/cliente/draft', ['type' => 'customer']);
    $r->assertStatus(201);
    $id = (int) $r->json('id');
    expect($id)->toBeGreaterThan(0);

    $linha = DB::table('contacts')->where('id', $id)->first();
    expect((int) $linha->business_id)->toBe((int) $this->business->id)
        ->and($linha->type)->toBe('customer')
        ->and((int) $linha->is_customer)->toBe(1)
        ->and((int) $linha->is_supplier)->toBe(0);

    $depois = rascunhoContadoresAbas($this);
    expect($depois['customer'])->toBe($antes['customer'] + 1)
        ->and($depois['all'])->toBe($antes['all'] + 1);
});

it('UC-CIDX-36 · rascunho de fornecedor ganha o papel de fornecedor, não o de cliente', function () {
    $antes = rascunhoContadoresAbas($this);

    $r = $this->postJson('/cliente/draft', ['type' => 'supplier']);
    $r->assertStatus(201);
    $linha = DB::table('contacts')->where('id', (int) $r->json('id'))->first();

    expect((int) $linha->is_supplier)->toBe(1)
        ->and((int) $linha->is_customer)->toBe(0);

    $depois = rascunhoContadoresAbas($this);
    expect($depois['customer'])->toBe($antes['customer'])
        ->and($depois['supplier'])->toBe($antes['supplier'] + 1);
});

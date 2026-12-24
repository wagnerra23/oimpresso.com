<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * A aba "Documentos e notas" (ficha antiga do cliente e tela do lead) carrega por
 * /get-document-note-page. A view terminava com um segundo bloco inacabado que incluía
 * `documents_and_notes.tabs`, arquivo que não existe: a página dava 500 e a aba ficava vazia
 * (log de produção de 30/07 e 01/12/2026).
 *
 * Tenant de teste (ADR 0358). Transação revertida.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('document_and_notes')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente — roda na lane cliente-pest.yml.');
    }
    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['customer.view'], $this->business);
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->business->id,
        'user.id' => $this->user->id,
        'business.id' => $this->business->id,
    ]);
});

function cadContato(int $biz, int $criadoPor): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'CAD '.uniqid(),
        'contact_status' => 'active', 'created_by' => $criadoPor,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cadAbrir(object $t, int $contato)
{
    return $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/get-document-note-page?notable_id='.$contato.'&notable_type='.urlencode('App\\Contact'));
}

it('a aba Documentos e notas abre com uma tabela só e a janela de cadastro', function () {
    $html = (string) cadAbrir($this, cadContato((int) $this->business->id, (int) $this->user->id))
        ->assertOk()
        ->getContent();

    // O documents_and_note.js liga a listagem por este id: dois iguais deixariam uma tabela morta.
    expect(substr_count($html, 'id="documents_and_notes_table"'))->toBe(1)
        ->and(substr_count($html, 'docus_note_modal'))->toBe(1);
});

it('[T0] a aba não abre para contato de outra empresa', function () {
    cadAbrir($this, cadContato(EstoqueFixture::secondBusinessId(), (int) $this->user->id))
        ->assertNotFound();
});

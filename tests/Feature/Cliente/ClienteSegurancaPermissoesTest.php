<?php

declare(strict_types=1);
// Cobre UC-CIDX-37, UC-CIDX-38, UC-CIDX-39 e UC-CIDX-40 (Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria de segurança da Lista e da Ficha de clientes (2026-12-06). Nenhum furo entre
 * empresas; os quatro abaixo eram dentro da mesma empresa:
 *
 *  - UC-CIDX-37 Exportar: quem via só os próprios baixava o CSV com todos os clientes.
 *  - UC-CIDX-38 Anexos: .html/.svg subiam para public/uploads e abriam como página do sistema.
 *  - UC-CIDX-39 Quem só vê fornecedores abria vendas, pagamentos e histórico de cliente.
 *  - UC-CIDX-40 Excluir, restaurar e ativar/desativar ignoravam o papel do contato e o
 *    "só os próprios".
 *
 * Cada recusa tem o controle do lado aceito, para um 403 em tudo não passar.
 * Tenant de teste 98 (ADR 0358). Transação revertida por caso.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('user_contact_access')) {
        $this->markTestSkipped('Schema UltimatePOS + Spatie exigem MySQL (ADR 0358).');
    }

    $this->business = $this->seededTenant();
    $this->marca = 'CSG' . random_int(10000, 99999);
});

function csgContato($teste, int $criadoPor, string $type, string $sufixo, bool $excluido = false): int
{
    $linha = [
        'business_id' => $teste->business->id, 'type' => $type, 'name' => "{$teste->marca} {$sufixo}",
        'mobile' => '00000000000', 'contact_status' => 'active',
        'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
        'deleted_at' => $excluido ? now()->subDay() : null,
    ];
    if (Schema::hasColumn('contacts', 'is_customer')) {
        $linha['is_customer'] = $type === 'customer' ? 1 : 0;
        $linha['is_supplier'] = $type === 'supplier' ? 1 : 0;
    }

    return (int) DB::table('contacts')->insertGetId($linha);
}

function csgEntrar($teste, array $permissoes): \App\User
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id]);

    return $user;
}

function csgXhr($teste)
{
    return $teste->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
}

// ── UC-CIDX-37 · Exportar respeita "só os próprios" ─────────────────────────────

test('UC-CIDX-37 quem vê só os próprios exporta só os próprios clientes', function () {
    $outro = $this->usuarioComPermissoes(['customer.view'], $this->business);
    $vendedor = csgEntrar($this, ['customer.view_own']);
    csgContato($this, (int) $vendedor->id, 'customer', 'Meu');
    csgContato($this, (int) $outro->id, 'customer', 'DoOutro');

    $r = $this->get('/cliente/export');
    $csv = $r->streamedContent();

    expect($r->status())->toBe(200)
        ->and($csv)->toContain("{$this->marca} Meu")
        ->and($csv)->not->toContain("{$this->marca} DoOutro");
});

test('UC-CIDX-37 controle: quem vê todos exporta os dois', function () {
    $outro = $this->usuarioComPermissoes(['customer.view'], $this->business);
    $quem = csgEntrar($this, ['customer.view']);
    csgContato($this, (int) $quem->id, 'customer', 'Meu');
    csgContato($this, (int) $outro->id, 'customer', 'DoOutro');

    $csv = $this->get('/cliente/export')->streamedContent();

    expect($csv)->toContain("{$this->marca} Meu")
        ->and($csv)->toContain("{$this->marca} DoOutro");
});

// ── UC-CIDX-38 · Anexo só aceita documento e imagem ─────────────────────────────

test('UC-CIDX-38 anexo .html e .svg é recusado e nada é gravado', function () {
    Storage::fake(config('filesystems.default'));
    $user = csgEntrar($this, ['customer.view']);
    $id = csgContato($this, (int) $user->id, 'customer', 'Anexo');

    foreach (['pagina.html' => 'text/html', 'desenho.svg' => 'image/svg+xml', 'falso.pdf.html' => 'text/html'] as $nome => $mime) {
        $r = csgXhr($this)->post("/cliente/{$id}/anexos", ['file' => UploadedFile::fake()->create($nome, 1, $mime)]);

        expect($r->status())->toBe(422, "deveria recusar: {$nome}")
            ->and($r->json('errors.file.0'))->toContain('Tipo de arquivo não aceito');
    }

    expect(DB::table('document_and_notes')->where('notable_type', \App\Contact::class)->where('notable_id', $id)->count())->toBe(0);
});

test('UC-CIDX-38 controle: anexo .pdf é aceito', function () {
    Storage::fake(config('filesystems.default'));
    $user = csgEntrar($this, ['customer.view']);
    $id = csgContato($this, (int) $user->id, 'customer', 'Anexo');

    $r = csgXhr($this)->post("/cliente/{$id}/anexos", ['file' => UploadedFile::fake()->create('contrato.pdf', 1, 'application/pdf')]);

    expect($r->status())->toBe(201)
        ->and(DB::table('document_and_notes')->where('notable_type', \App\Contact::class)->where('notable_id', $id)->count())->toBe(1);
});

// ── UC-CIDX-39 · Permissão de fornecedor não abre cliente ───────────────────────

test('UC-CIDX-39 quem só vê fornecedores não abre a ficha de um cliente', function () {
    $user = csgEntrar($this, ['supplier.view']);
    $cliente = csgContato($this, (int) $user->id, 'customer', 'Cliente');

    foreach (['sales-json', 'payments-json', 'anexos', 'auditoria'] as $aba) {
        expect(csgXhr($this)->get("/cliente/{$cliente}/{$aba}")->status())->toBe(403, "deveria recusar: {$aba}");
    }
});

test('UC-CIDX-39 controle: quem só vê fornecedores abre o fornecedor', function () {
    $user = csgEntrar($this, ['supplier.view']);
    $fornecedor = csgContato($this, (int) $user->id, 'supplier', 'Fornecedor');

    expect(csgXhr($this)->get("/cliente/{$fornecedor}/anexos")->status())->toBe(200)
        ->and(csgXhr($this)->get("/cliente/{$fornecedor}/auditoria")->status())->toBe(200);
});

// ── UC-CIDX-40 · Excluir, restaurar e ativar/desativar ──────────────────────────

test('UC-CIDX-40 quem vê só os próprios não exclui nem restaura o cliente de outro vendedor', function () {
    $outro = $this->usuarioComPermissoes(['customer.view'], $this->business);
    csgEntrar($this, ['customer.view_own', 'customer.delete']);
    $ativo = csgContato($this, (int) $outro->id, 'customer', 'Ativo');
    $excluido = csgContato($this, (int) $outro->id, 'customer', 'Excluido', true);

    expect(csgXhr($this)->delete("/contacts/{$ativo}")->status())->toBe(403)
        ->and(csgXhr($this)->post("/contacts/{$excluido}/restore")->status())->toBe(403)
        ->and(DB::table('contacts')->where('id', $ativo)->value('deleted_at'))->toBeNull()
        ->and(DB::table('contacts')->where('id', $excluido)->value('deleted_at'))->not->toBeNull();
});

test('UC-CIDX-40 controle: o vendedor exclui e restaura o próprio cliente', function () {
    $vendedor = csgEntrar($this, ['customer.view_own', 'customer.delete']);
    $ativo = csgContato($this, (int) $vendedor->id, 'customer', 'Ativo');
    $excluido = csgContato($this, (int) $vendedor->id, 'customer', 'Excluido', true);

    expect(csgXhr($this)->delete("/contacts/{$ativo}")->json('success'))->toBeTrue()
        ->and(csgXhr($this)->post("/contacts/{$excluido}/restore")->json('success'))->toBeTrue()
        ->and(DB::table('contacts')->where('id', $ativo)->value('deleted_at'))->not->toBeNull()
        ->and(DB::table('contacts')->where('id', $excluido)->value('deleted_at'))->toBeNull();
});

test('UC-CIDX-40 permissão de editar fornecedor não desativa cliente', function () {
    $user = csgEntrar($this, ['supplier.view', 'supplier.update']);
    $cliente = csgContato($this, (int) $user->id, 'customer', 'Cliente');

    expect(csgXhr($this)->post("/contacts/update-status/{$cliente}", ['status' => 'inactive'])->status())->toBe(403)
        ->and(DB::table('contacts')->where('id', $cliente)->value('contact_status'))->toBe('active');
});

test('UC-CIDX-40 controle: permissão de editar cliente desativa o cliente', function () {
    $user = csgEntrar($this, ['customer.view', 'customer.update']);
    $cliente = csgContato($this, (int) $user->id, 'customer', 'Cliente');

    expect(csgXhr($this)->post("/contacts/update-status/{$cliente}", ['status' => 'inactive'])->status())->toBe(200)
        ->and(DB::table('contacts')->where('id', $cliente)->value('contact_status'))->toBe('inactive');
});

<?php

declare(strict_types=1);
// Cobre UC-CIDX-54 (Index.casos.md) — a ficha pedida em `?contact_id=` vem do servidor.

use App\Http\Controllers\ContactController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * `/cliente/{id}` redireciona para `/cliente?contact_id={id}`, e a tela não lia o número: abria só
 * a lista. O servidor passa a mandar a linha do contato pedido, mesmo fora da página e da aba
 * atuais, com as travas da ficha (empresa, papel do contato e "só os próprios").
 *
 * Tenant 98 contra a segunda empresa fictícia (ADR 0358). Transação revertida.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente — roda na lane cliente-pest.yml.');
    }
    $this->bizId = EstoqueFixture::businessId();
    expect($this->bizId)->toBe(98);
    $this->outroBizId = EstoqueFixture::secondBusinessId();
    $this->dono = $this->usuarioComPermissoes(['customer.view'], $this->seededTenant());
});

function cplContato(int $biz, int $criadoPor, string $type = 'customer'): int
{
    $linha = [
        'business_id' => $biz, 'type' => $type, 'name' => 'CPL '.uniqid(),
        'contact_status' => 'active', 'created_by' => $criadoPor,
        'created_at' => now(), 'updated_at' => now(),
    ];
    foreach (['is_customer' => $type === 'customer', 'is_supplier' => $type === 'supplier'] as $coluna => $valor) {
        if (Schema::hasColumn('contacts', $coluna)) {
            $linha[$coluna] = (int) $valor;
        }
    }

    return (int) DB::table('contacts')->insertGetId($linha);
}

/** A linha que a tela recebe em `contatoDoLink` para o usuário dado, ou null. */
function cplLinha(object $t, $user, int $id): ?array
{
    $t->actingAs($user);
    session(['user.business_id' => $t->bizId, 'user.id' => $user->id]);
    $m = new ReflectionMethod(ContactController::class, 'contatoDoLink');

    return $m->invoke(app(ContactController::class), $t->bizId, $id);
}

it('UC-CIDX-54 · a ficha do link vem mesmo com a lista em outra página, busca, aba ou filtro de excluídos', function () {
    $id = cplContato($this->bizId, (int) $this->dono->id);
    request()->merge(['page' => 9, 'q' => 'nada-casa-com-isto', 'type' => 'supplier', 'excluidos' => 1]);

    expect(cplLinha($this, $this->dono, $id)['id'] ?? null)->toBe($id);
});

it('[T0] UC-CIDX-54 · contato de outra empresa não vem pelo link', function () {
    $alheio = cplContato($this->outroBizId, (int) $this->dono->id);
    $meu = cplContato($this->bizId, (int) $this->dono->id);

    expect(cplLinha($this, $this->dono, $alheio))->toBeNull()
        ->and(cplLinha($this, $this->dono, $meu)['id'] ?? null)->toBe($meu);
});

it('[T0] UC-CIDX-54 · quem só vê fornecedores não recebe a ficha de um cliente', function () {
    $soFornecedor = $this->usuarioComPermissoes(['supplier.view'], $this->seededTenant());
    $cliente = cplContato($this->bizId, (int) $this->dono->id);
    $fornecedor = cplContato($this->bizId, (int) $this->dono->id, 'supplier');

    expect(cplLinha($this, $soFornecedor, $cliente))->toBeNull()
        ->and(cplLinha($this, $soFornecedor, $fornecedor)['id'] ?? null)->toBe($fornecedor);
});

it('[T0] UC-CIDX-54 · quem só vê os próprios recebe o seu e não o do colega', function () {
    $soProprios = $this->usuarioComPermissoes(['customer.view_own'], $this->seededTenant());
    $doColega = cplContato($this->bizId, (int) $this->dono->id);
    $dele = cplContato($this->bizId, (int) $soProprios->id);

    expect(cplLinha($this, $soProprios, $doColega))->toBeNull()
        ->and(cplLinha($this, $soProprios, $dele)['id'] ?? null)->toBe($dele);
});

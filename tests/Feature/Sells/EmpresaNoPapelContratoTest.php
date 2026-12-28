<?php
// @covers-us US-SELL-014

declare(strict_types=1);
// Cobre UC-VSHOW-43 (resources/js/Pages/Sells/Show.casos.md).

use App\Services\Sells\EmpresaNoPapel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

/**
 * UC-VSHOW-43 — o alto do resumo, do recibo de 80mm e do orçamento A4 traz o cadastro da empresa e da loja da venda.
 *
 * Âncora: ADR 0093 (a loja de outra empresa nunca entra) e o próprio papel, que é entregue ao cliente.
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL / CT 100.');
    }
    $this->bizId = EstoqueFixture::businessId();
    $this->lojaId = EstoqueFixture::locationId($this->bizId);
    $this->user = $this->usuarioComPermissoes(['sell.view', 'direct_sell.view'], \App\Business::findOrFail($this->bizId));
    $this->actingAs($this->user);
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id]);

    DB::table('business')->where('id', $this->bizId)->update(['name' => 'Papelaria Fictícia', 'tax_number_1' => null, 'cnpj' => null]);
    DB::table('business_locations')->where('id', $this->lojaId)->update([
        'cnpj' => null, 'inscricao_estadual' => null, 'landmark' => null, 'city' => '', 'state' => '', 'zip_code' => '',
        'mobile' => null, 'alternate_number' => null, 'email' => null, 'website' => null,
    ]);
});

it('UC-VSHOW-43 · cadastro vazio não vira linha no papel', function () {
    expect(EmpresaNoPapel::de($this->bizId, $this->lojaId))->toBe([
        'nome' => 'Papelaria Fictícia', 'cnpj' => null, 'ie' => null, 'endereco' => null, 'telefone' => null, 'email' => null, 'site' => null,
    ]);
});

it('UC-VSHOW-43 · sai o cadastro da loja, e o CNPJ da empresa quando a loja não tem o dela', function () {
    DB::table('business')->where('id', $this->bizId)->update(['cnpj' => '11222333000181']);
    DB::table('business_locations')->where('id', $this->lojaId)->update([
        'inscricao_estadual' => '250.000.001', 'landmark' => 'Rua das Provas, 5', 'city' => 'Tubarão', 'state' => 'SC', 'zip_code' => '88700-000',
        'mobile' => '(48) 0000-0000', 'email' => 'loja@exemplo.test',
    ]);

    expect(EmpresaNoPapel::de($this->bizId, $this->lojaId))->toMatchArray([
        'cnpj' => '11.222.333/0001-81', 'ie' => '250.000.001', 'endereco' => 'Rua das Provas, 5 · Tubarão/SC · 88700-000', // pii-allowlist (número fictício de teste)
        'telefone' => '(48) 0000-0000', 'email' => 'loja@exemplo.test',
    ]);

    DB::table('business_locations')->where('id', $this->lojaId)->update(['cnpj' => '11222333000262']);
    expect(EmpresaNoPapel::de($this->bizId, $this->lojaId)['cnpj'])->toBe('11.222.333/0002-62'); // pii-allowlist (número fictício de teste)
});

it('UC-VSHOW-43 · loja de outra empresa não entra', function () {
    $outra = DB::table('business_locations')->where('business_id', '!=', $this->bizId)->value('id');
    if (! $outra) {
        $this->markTestSkipped('Sem segunda empresa no banco de teste.');
    }
    DB::table('business_locations')->where('id', $outra)->update(['landmark' => 'Endereço da outra empresa']);

    expect(EmpresaNoPapel::de($this->bizId, (int) $outra)['endereco'])->toBeNull();
});

it('UC-VSHOW-43 · a página da venda e a gaveta entregam a empresa ao papel', function () {
    $produto = EstoqueFixture::singleProduct($this->bizId);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $this->lojaId, 2.0, 50.0)['transaction_id'];
    DB::table('transactions')->where('id', $venda)->update(['created_by' => $this->user->id]);
    DB::table('business_locations')->where('id', $this->lojaId)->update(['landmark' => 'Rua das Provas, 5']);

    $manifest = public_path('build-inertia/manifest.json');
    $pagina = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail',
    ])->get("/sells/{$venda}")->assertStatus(200);
    expect($pagina->json('props.detail.empresa_no_papel.nome'))->toBe('Papelaria Fictícia')
        ->and($pagina->json('props.detail.empresa_no_papel.endereco'))->toBe('Rua das Provas, 5');

    $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->assertStatus(200);
    expect($gaveta->json('empresa_no_papel.nome'))->toBe('Papelaria Fictícia')
        ->and($gaveta->json('vendedor'))->toBe($this->user->fresh()->nome_exibicao);
});

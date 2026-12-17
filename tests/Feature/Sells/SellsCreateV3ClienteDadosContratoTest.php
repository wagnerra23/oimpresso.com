<?php

declare(strict_types=1);
// Cobre UC-V428 (resources/js/Pages/Sells/CreateV3.casos.md).

use App\Http\Controllers\SellsV3Controller;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Venda V3 · detalhe do destinatário: os dados fiscais do cliente vêm de uma rota só de leitura
 * da V3 (UC-V428). A busca de clientes (`/contacts/customers`) não os traz e não muda.
 *
 * O que se prova: a rota lê CPF/CNPJ, IE, inscrição municipal, ICMS, e-mails e ISS retido de um
 * cliente do business da sessão; cliente de outra empresa, ou contato que não é cliente, é 404
 * (Tier 0, ADR 0093). Documentos fictícios.
 *
 * ⛔ Tenant fictício 98 (ADR 0358) contra o 2º business semeado. Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId(); // 98
    $this->outroBizId = EstoqueFixture::secondBusinessId();
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user || ! $this->outroBizId) {
        $this->markTestSkipped('Sem user no business 98 ou sem segundo business semeado.');
    }
    $this->actingAs($this->user);
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('sell.create', 'web');
    $this->user->givePermissionTo('sell.create');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

/** Contato do business com os campos fiscais que existirem no schema. */
function v3cliContato(int $businessId, string $tipo, array $fiscais = []): int
{
    $linha = [
        'business_id' => $businessId,
        'type' => $tipo,
        'name' => 'Cliente Fixture V3 ' . bin2hex(random_bytes(3)),
        'contact_id' => 'FX' . strtoupper(bin2hex(random_bytes(3))),
        'created_by' => EstoqueFixture::userId($businessId),
        'created_at' => now(),
        'updated_at' => now(),
    ];
    foreach ($fiscais as $coluna => $valor) {
        if (Schema::hasColumn('contacts', $coluna)) {
            $linha[$coluna] = $valor;
        }
    }

    return (int) DB::table('contacts')->insertGetId($linha);
}

it('UC-V428 — lê os dados fiscais de um cliente do business da sessão', function () {
    $id = v3cliContato($this->bizId, 'customer', [
        'tax_number' => '11.111.111/0001-11',
        'inscricao_estadual' => '000.000.000',
        'inscricao_municipal' => '12345',
        'indicador_ie' => 1,
        'email' => 'compras@exemplo.test',
        'email_nfe' => 'nfe@exemplo.test',
        'iss_retido' => 1,
    ]);

    $r = $this->getJson("/sells/create-v3/clientes/{$id}/dados")->assertOk()->json();

    expect($r['doc'])->toBe('11.111.111/0001-11')
        ->and($r['ie'])->toBe('000.000.000')
        ->and($r['contrib'])->toBe('sim')
        ->and($r['email'])->toBe('compras@exemplo.test');
    if (Schema::hasColumn('contacts', 'inscricao_municipal')) {
        expect($r['im'])->toBe('12345');
    }
    if (Schema::hasColumn('contacts', 'email_nfe')) {
        expect($r['emailNfe'])->toBe('nfe@exemplo.test');
    }
    if (Schema::hasColumn('contacts', 'iss_retido')) {
        expect($r['issRetido'])->toBeTrue();
    }
});

it('UC-V428 — Tier 0: cliente de outra empresa é 404, e o documento dele não vaza', function () {
    $alheio = v3cliContato($this->outroBizId, 'customer', ['tax_number' => '22.222.222/0001-22']);

    $resposta = $this->getJson("/sells/create-v3/clientes/{$alheio}/dados");

    $resposta->assertNotFound();
    expect((string) $resposta->getContent())->not->toContain('22.222.222/0001-22');
});

it('UC-V428 — contato que é só fornecedor é 404', function () {
    $fornecedor = v3cliContato($this->bizId, 'supplier');

    $this->getJson("/sells/create-v3/clientes/{$fornecedor}/dados")->assertNotFound();
});

it('UC-V428 — campo vazio vira travessão e o indicador de IE segue a NF-e', function () {
    expect(SellsV3Controller::dadosFiscaisDoContato([]))->toBe([
        'doc' => '—', 'ie' => '—', 'im' => '—', 'contrib' => 'nao', 'email' => '—', 'emailNfe' => '—', 'issRetido' => null,
    ]);
    expect(SellsV3Controller::dadosFiscaisDoContato(['indicador_ie' => 2])['contrib'])->toBe('isento')
        ->and(SellsV3Controller::dadosFiscaisDoContato(['indicador_ie' => 9])['contrib'])->toBe('nao')
        ->and(SellsV3Controller::dadosFiscaisDoContato(['iss_retido' => 0])['issRetido'])->toBeFalse();
});

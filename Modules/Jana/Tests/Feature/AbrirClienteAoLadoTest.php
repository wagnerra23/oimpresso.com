<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre o cliente ao lado (UC-JUNICA-31): a busca aplica "só os próprios" e a ficha do
 * cliente confere de novo. Passa pela etiqueta, como a ferramenta. Empresas fictícias 98 e 99 (ADR 0358).
 * Tabelas sintéticas: só no sqlite em memória.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    session()->flush();
    foreach (['contacts', 'transactions', 'user_contact_access'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        foreach (['type', 'name', 'supplier_business_name', 'mobile', 'city', 'state', 'contato', 'cargo', 'obs_comercial'] as $c) {
            $t->string($c)->nullable();
        }
        $t->unsignedInteger('created_by')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id');
        $t->string('type');
        $t->string('status');
        $t->string('sub_type')->nullable();
        $t->dateTime('transaction_date');
        $t->softDeletes();
    });
    Schema::create('user_contact_access', function ($t) {
        $t->unsignedInteger('user_id');
        $t->unsignedInteger('contact_id');
    });
    // Toda linha com as mesmas colunas: o insert em lote do SQLite recusa linhas com número de colunas diferente.
    $base = ['business_id' => 98, 'type' => 'customer', 'created_by' => 10, 'supplier_business_name' => null, 'deleted_at' => null];
    DB::table('contacts')->insert([
        ['id' => 1, 'name' => 'Padaria Central'] + $base,
        ['id' => 2, 'name' => 'Padaria Central Filial'] + $base,
        ['id' => 3, 'name' => 'Padaria Nova', 'created_by' => 11] + $base,
        ['id' => 4, 'name' => 'Padaria Sul', 'business_id' => 99] + $base,
        ['id' => 5, 'name' => 'Padaria Fornecedora', 'type' => 'supplier'] + $base,
        ['id' => 6, 'name' => 'Mercado Ana', 'supplier_business_name' => 'Ana Comércio Ltda', 'type' => 'both'] + $base,
        ['id' => 7, 'name' => 'Padaria Apagada', 'deleted_at' => '2026-12-01 10:00:00'] + $base,
        ['id' => 8, 'name' => 'Padaria 100% Pão'] + $base,
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (['contacts', 'transactions', 'user_contact_access'] as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas. */
function aclUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

function aclAchar(string $pedido, User $u, int $empresa = 98): array
{
    return array_column(app(EncontrarAoLado::class)->procurar($u, $empresa, 'cliente', $pedido), 'id');
}

it('UC-JUNICA-31: o nome igual ao pedido vem sozinho, com o título da ficha', function () {
    expect(app(EncontrarAoLado::class)->procurar(aclUsuario('customer.view'), 98, 'cliente', 'o cliente Padaria Central'))
        ->toBe([['tipo' => 'cliente', 'id' => 1, 'titulo' => 'Padaria Central']])
        // Pela razão social também.
        ->and(aclAchar('a ficha da Ana Comércio Ltda', aclUsuario('customer.view')))->toBe([6]);
});

it('UC-JUNICA-31: parte do nome devolve a lista para a pessoa escolher, sem fornecedor nem apagado', function () {
    expect(aclAchar('Padaria', aclUsuario('customer.view')))->toBe([8, 3, 2, 1]);
});

it('UC-JUNICA-31 [T0]: só os próprios, outra empresa ou sem permissão não trazem o cliente', function () {
    expect(aclAchar('Padaria', aclUsuario('customer.view_own')))->toBe([8, 2, 1])
        ->and(aclAchar('Padaria Sul', aclUsuario('customer.view')))->toBe([])
        ->and(aclAchar('Padaria Central', aclUsuario('customer.view'), 99))->toBe([])
        ->and(aclAchar('Padaria', aclUsuario('supplier.view')))->toBe([])
        ->and(aclAchar('a', aclUsuario('customer.view')))->toBe([]);
});

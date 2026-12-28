<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * O cliente ao lado da conversa da Jana (ADR 0501 · UC-JUNICA-17). Passa pela etiqueta, como a rota.
 * Empresas fictícias 98 e 99 (ADR 0358).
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
    $base = ['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente Fictício', 'mobile' => '48 00000-0000', 'city' => 'Cidade', 'state' => 'SC',
        'contato' => 'Ana', 'cargo' => 'financeiro', 'obs_comercial' => 'Só depois das 10h', 'created_by' => 10];
    DB::table('contacts')->insert([
        ['id' => 1] + $base,
        ['id' => 2, 'business_id' => 99] + $base,
        ['id' => 3, 'created_by' => 11, 'mobile' => '', 'city' => null, 'state' => null, 'contato' => null, 'cargo' => null, 'obs_comercial' => null] + $base,
        ['id' => 4, 'type' => 'supplier'] + $base,
        ['id' => 5, 'created_by' => 11] + $base,
    ]);
    DB::table('user_contact_access')->insert(['user_id' => 10, 'contact_id' => 5]);
    $venda = fn (string $dia, array $p = []) => $p + ['business_id' => 98, 'contact_id' => 1, 'type' => 'sell', 'status' => 'final', 'transaction_date' => $dia.' 10:00:00'];
    foreach ([$venda('2024-03-05'), $venda('2026-12-02'), $venda('2026-12-10', ['status' => 'draft']), $venda('2026-12-11', ['type' => 'purchase']), $venda('2026-12-12', ['business_id' => 99])] as $v) {
        DB::table('transactions')->insert($v);
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (['contacts', 'transactions', 'user_contact_access'] as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário 10, só com as permissões dadas. */
function calUsuario(string ...$pode): User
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

function calAbrirFicha(int $id, User $u, int $empresa = 98): ?array
{
    return app(FichasAoLado::class)->abrir($u, $empresa, 'cliente', $id)?->paraTela();
}

it('UC-JUNICA-17: mostra contato e compras; rascunho, compra e venda de outra empresa não contam', function () {
    $f = calAbrirFicha(1, calUsuario('customer.view'));

    expect($f['titulo'])->toBe('Cliente Fictício')
        ->and($f['href'])->toBe('/cliente/1')
        ->and(array_column($f['campos'], 'valor', 'chave'))->toBe([
            'contato' => 'Ana, financeiro', 'celular' => '48 00000-0000', 'cidade' => 'Cidade/SC',
            'primeira_compra' => '05/03/2024', 'ultima_compra' => '02/12/2026', 'cuidado' => 'Só depois das 10h',
        ]);
});

it('UC-JUNICA-17: campo vazio não aparece', function () {
    expect(calAbrirFicha(3, calUsuario('customer.view'))['campos'])->toBe([]);
});

it('UC-JUNICA-17 [T0]: outra empresa, sem permissão ou só fornecedor dão a mesma resposta', function () {
    $tudo = calUsuario('customer.view', 'supplier.view', 'superadmin');

    expect(calAbrirFicha(1, $tudo))->not->toBeNull()
        ->and(calAbrirFicha(2, $tudo))->toBeNull()
        ->and(calAbrirFicha(1, $tudo, 99))->toBeNull()
        ->and(calAbrirFicha(4, $tudo))->toBeNull()
        ->and(calAbrirFicha(1, calUsuario()))->toBeNull()
        ->and(calAbrirFicha(1, calUsuario('supplier.view')))->toBeNull();
});

it('UC-JUNICA-17 [T0]: quem só vê os próprios abre o seu e o compartilhado, e não o de outro vendedor', function () {
    $vendedor = calUsuario('customer.view_own');

    expect(calAbrirFicha(1, $vendedor))->not->toBeNull()
        ->and(calAbrirFicha(5, $vendedor))->not->toBeNull()
        ->and(calAbrirFicha(3, $vendedor))->toBeNull();
});

<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre a venda ao lado (UC-JUNICA-31): a busca parte da regra da lista de Pedidos e a
 * ficha da venda confere de novo. Passa pela etiqueta, como a ferramenta. Empresas fictícias 98 e 99
 * (ADR 0358). Tabelas sintéticas: só no sqlite em memória.
 */
const AVL_TABELAS = [
    'contacts' => ['business_id', 'name', 'supplier_business_name'],
    'products' => ['business_id', 'name'],
    'transactions' => ['business_id', 'contact_id', 'type', 'sub_type', 'status', 'invoice_no', 'final_total', 'payment_status', 'transaction_date', 'created_by', 'commission_agent', 'location_id', 'current_stage_id'],
    'transaction_sell_lines' => ['transaction_id', 'product_id', 'parent_sell_line_id'],
    'sale_process_stages' => ['key', 'name', 'is_terminal', 'is_cancelled'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    // A venda procura o rascunho aberto em toda empresa desde 2026-12-17 (sem chave): a tabela real dos rascunhos.
    Schema::dropIfExists('jana_rascunhos');
    (require base_path('database/migrations/2026_12_19_100000_create_jana_rascunhos_table.php'))->up();
    foreach (AVL_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                str_ends_with($c, '_id') || in_array($c, ['created_by', 'commission_agent'], true)
                    ? $t->unsignedInteger($c)->nullable()
                    : $t->string($c)->nullable();
            }
        });
    }

    DB::table('contacts')->insert([
        ['id' => 5, 'business_id' => 98, 'name' => 'Cliente Fictício'],
        ['id' => 6, 'business_id' => 98, 'name' => 'Padaria Abrir'],
        ['id' => 7, 'business_id' => 99, 'name' => 'Padaria Abrir'],
    ]);
    $venda = ['business_id' => 98, 'contact_id' => 5, 'type' => 'sell', 'status' => 'final', 'final_total' => '100.00', 'payment_status' => 'due',
        'transaction_date' => '2026-12-02 10:00:00', 'created_by' => 10, 'commission_agent' => null, 'location_id' => 1, 'current_stage_id' => null];
    foreach ([
        ['id' => 1, 'invoice_no' => '1164'],
        ['id' => 2, 'invoice_no' => '0045'],
        ['id' => 3, 'invoice_no' => '1045'],
        ['id' => 4, 'invoice_no' => '45', 'business_id' => 99, 'contact_id' => 7],
        ['id' => 5, 'invoice_no' => '508', 'status' => 'draft'],
        ['id' => 6, 'invoice_no' => '1170', 'contact_id' => 6],
        ['id' => 7, 'invoice_no' => '1171', 'contact_id' => 6],
        ['id' => 8, 'invoice_no' => '1172', 'contact_id' => 6, 'created_by' => 11],
        ['id' => 9, 'invoice_no' => '1173', 'location_id' => 2],
        ['id' => 10, 'invoice_no' => 'C9', 'type' => 'purchase'],
    ] as $v) {
        DB::table('transactions')->insert($v + $venda);
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(AVL_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
        Schema::dropIfExists('jana_rascunhos');
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas e o local 1. */
function avlUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }

        public function hasAnyPermission(...$permissions): bool
        {
            return array_intersect(\Illuminate\Support\Arr::flatten($permissions), $this->pode) !== [];
        }

        public function permitted_locations($business_id = null)
        {
            return [1];
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

function avlAchar(string $pedido, User $u, int $empresa = 98): array
{
    return app(EncontrarAoLado::class)->procurar($u, $empresa, 'venda', $pedido);
}

it('UC-JUNICA-31: "venda 45" acha a 0045 desta empresa e não a 1045; o número como está também acha', function () {
    $u = avlUsuario('direct_sell.view');

    expect(avlAchar('venda 45', $u))->toBe([['tipo' => 'venda', 'id' => 2, 'titulo' => 'Venda 0045']])
        ->and(avlAchar('#0045', $u))->toBe([['tipo' => 'venda', 'id' => 2, 'titulo' => 'Venda 0045']])
        ->and(avlAchar('pedido 1164', $u))->toBe([['tipo' => 'venda', 'id' => 1, 'titulo' => 'Venda 1164']])
        // O orçamento de venda também abre, com o título de orçamento.
        ->and(avlAchar('508', $u))->toBe([['tipo' => 'venda', 'id' => 5, 'titulo' => 'Orçamento 508']]);
});

it('UC-JUNICA-31: pelo nome do cliente, várias vendas viram a lista para a pessoa escolher', function () {
    expect(array_column(avlAchar('a venda da Padaria Abrir', avlUsuario('direct_sell.view')), 'id'))->toBe([8, 7, 6])
        // Quem só vê as próprias vendas não recebe a do outro vendedor na lista.
        ->and(array_column(avlAchar('Padaria Abrir', avlUsuario('view_own_sell_only')), 'id'))->toBe([7, 6]);
});

it('UC-JUNICA-31 [T0]: outra empresa, outro local, compra, sem permissão ou número sem venda não acham nada', function () {
    $u = avlUsuario('direct_sell.view');

    expect(avlAchar('venda 45', $u, 99))->toBe([])
        ->and(avlAchar('1173', $u))->toBe([])
        ->and(avlAchar('C9', $u))->toBe([])
        ->and(avlAchar('venda 45', avlUsuario('customer.view')))->toBe([])
        ->and(avlAchar('9999', $u))->toBe([])
        // A venda 45 da empresa 99 nunca entra, nem pelo cliente de mesmo nome.
        ->and(array_column(avlAchar('Padaria Abrir', $u), 'id'))->not->toContain(4);
});

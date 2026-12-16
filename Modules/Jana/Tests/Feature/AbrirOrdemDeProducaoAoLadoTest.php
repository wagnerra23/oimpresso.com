<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre a OS por item da Produção ao lado (UC-JUNICA-31): pelo número, pela venda ou pelo
 * cliente, com o pacote e a permissão da Produção, e a ficha da OP confere de novo. Passa pela etiqueta,
 * como a ferramenta. Empresas fictícias 98 e 99 (ADR 0358). Tabelas sintéticas: só no sqlite em memória.
 */
const AOP_TABELAS = [
    'contacts' => ['business_id', 'name', 'supplier_business_name'],
    'products' => ['business_id', 'name'],
    'transactions' => ['business_id', 'contact_id', 'invoice_no'],
    'sale_process_stages' => ['key', 'name'],
    'users' => ['business_id', 'first_name', 'last_name'],
    'pcp_ordens' => ['business_id', 'transaction_id', 'product_id', 'quantidade', 'prazo_prometido', 'current_stage_id'],
    'pcp_postos' => ['business_id', 'nome', 'setor'],
    'pcp_programacoes' => ['business_id', 'os_tipo', 'os_id', 'nome', 'status', 'bloco', 'trilha', 'ordem', 'junta', 'posto_id', 'user_id', 'inicio_previsto', 'fim_previsto'],
    'pcp_apontamentos' => ['business_id', 'tipo', 'os_tipo', 'os_id', 'programacao_id', 'inicio_id', 'momento'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    session()->flush();
    foreach (AOP_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                str_ends_with($c, '_id') || in_array($c, ['bloco', 'trilha', 'ordem'], true)
                    ? $t->unsignedInteger($c)->nullable()
                    : $t->string($c)->nullable();
            }
        });
    }
    $this->pacotes = ['producao_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $modulo) => in_array($modulo, $this->pacotes, true)));

    DB::table('contacts')->insert([
        ['id' => 5, 'business_id' => 98, 'name' => 'Padaria Central', 'supplier_business_name' => null],
        ['id' => 6, 'business_id' => 98, 'name' => 'Mercado Ana', 'supplier_business_name' => null],
        ['id' => 7, 'business_id' => 99, 'name' => 'Padaria Sul', 'supplier_business_name' => null],
    ]);
    DB::table('products')->insert(['id' => 1, 'business_id' => 98, 'name' => 'Banner']);
    DB::table('sale_process_stages')->insert(['id' => 1, 'key' => 'em_execucao', 'name' => 'Em execução']);
    DB::table('transactions')->insert([
        ['id' => 1, 'business_id' => 98, 'contact_id' => 5, 'invoice_no' => '1164'],
        ['id' => 2, 'business_id' => 98, 'contact_id' => 6, 'invoice_no' => '1165'],
        ['id' => 3, 'business_id' => 99, 'contact_id' => 7, 'invoice_no' => '1164'],
    ]);
    $op = ['business_id' => 98, 'product_id' => 1, 'quantidade' => '1', 'prazo_prometido' => '2026-12-20', 'current_stage_id' => 1];
    DB::table('pcp_ordens')->insert([
        ['id' => 11, 'transaction_id' => 1] + $op,
        ['id' => 12, 'transaction_id' => 1] + $op,
        ['id' => 13, 'transaction_id' => 2] + $op,
        ['id' => 14, 'transaction_id' => 3, 'business_id' => 99] + $op,
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(AOP_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas. */
function aopUsuario(string ...$pode): User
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

function aopAchar(string $pedido, User $u, int $empresa = 98): array
{
    return array_column(app(EncontrarAoLado::class)->procurar($u, $empresa, 'op', $pedido), 'id');
}

it('UC-JUNICA-31: o número da OP vem sozinho, com o título da ficha', function () {
    expect(app(EncontrarAoLado::class)->procurar(aopUsuario('producao.access'), 98, 'op', 'a OP 12'))
        ->toBe([['tipo' => 'op', 'id' => 12, 'titulo' => 'OP 12']])
        ->and(aopAchar('ordem de produção nº 13', aopUsuario('producao.access')))->toBe([13])
        ->and(aopAchar('OP13', aopUsuario('producao.access')))->toBe([13]);
});

it('UC-JUNICA-31: pela venda ou pelo cliente vem a lista, as mais novas primeiro', function () {
    expect(aopAchar('a OP da venda 1164', aopUsuario('producao.access')))->toBe([12, 11])
        ->and(aopAchar('a OP do Mercado Ana', aopUsuario('producao.access')))->toBe([13])
        ->and(aopAchar('Padaria', aopUsuario('producao.access')))->toBe([12, 11])
        // Código solto que não é o número não vira busca por nome.
        ->and(aopAchar('OP X12', aopUsuario('producao.access')))->toBe([]);
});

it('UC-JUNICA-31 [T0]: outra empresa, sem permissão ou sem o pacote não trazem a OP', function () {
    expect(aopAchar('OP 14', aopUsuario('producao.access')))->toBe([])
        ->and(aopAchar('Padaria Sul', aopUsuario('producao.access')))->toBe([])
        ->and(aopAchar('OP 12', aopUsuario('producao.access'), 99))->toBe([])
        ->and(aopAchar('OP 12', aopUsuario('comvis.os.view')))->toBe([]);
    $this->pacotes = [];
    expect(aopAchar('OP 12', aopUsuario('producao.access')))->toBe([]);
});

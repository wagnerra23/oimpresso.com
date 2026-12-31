<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Compras\Services\ComprasService;

/**
 * UC-CMP-17: o rodapé do cockpit soma as mesmas compras que a busca lista, e a busca acha a nota.
 *
 * O rodapé (`calcularSummary`) só procurava na referência; a lista procurava também no fornecedor.
 * Buscar pelo fornecedor listava as compras dele com Total, Pago e A pagar zerados.
 *
 * Cada busca é conferida por dois caminhos: a conta feita à mão sobre a fixture, e a soma das
 * linhas que a própria lista devolve.
 *
 * Tenant fictício 98 (ADR 0358). Nomes e referências sorteados só com letras, para uma busca por
 * número não casar com eles nem com o que outro teste deixou no tenant.
 *
 * @see memory/requisitos/Compras/SDD-tela-cockpit-compras-v1.0.md §6 CU-COM-04 item 5
 * @see resources/js/Pages/Compras/Index.casos.md — UC-CMP-17
 * @covers-uc UC-CMP-17
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Exige o schema MySQL do UltimatePOS (lane compras-pest).');
    }

    $this->biz = (int) $this->seededTenant()->id;
    $this->user = $this->usuarioComPermissoes(['compras.view', 'access_all_locations']);
    $this->actingAs($this->user);

    $datas = ['created_at' => now(), 'updated_at' => now()];
    $scheme = DB::table('invoice_schemes')->value('id')
        ?? DB::table('invoice_schemes')->insertGetId(['business_id' => $this->biz, 'name' => 'CI Scheme busca', 'scheme_type' => 'blank'] + $datas);
    $layout = DB::table('invoice_layouts')->value('id')
        ?? DB::table('invoice_layouts')->insertGetId(['business_id' => $this->biz, 'name' => 'CI Layout busca'] + $datas);
    $loja = DB::table('business_locations')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Loja da busca', 'location_id' => 'LB'.substr(uniqid(), -6),
        'country' => 'BR', 'state' => 'SC', 'city' => 'Teste', 'zip_code' => '0000000',
        'invoice_scheme_id' => $scheme, 'invoice_layout_id' => $layout, 'is_active' => 1,
    ] + $datas);

    $letras = fn (int $n = 12) => implode('', array_map(fn () => chr(random_int(65, 90)), range(1, $n)));
    $fornecedor = fn (int $biz, string $nome, string $empresa = '') => DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'supplier', 'name' => $nome, 'supplier_business_name' => $empresa,
        'contact_id' => 'CB-'.Str::random(10), 'mobile' => '', 'created_by' => $this->user->id,
    ] + $datas);
    $this->compra = function (int $contato, float $total, string $status, string $chave = '', array $pagos = []) use ($loja, $letras, $datas): object {
        $ref = 'REF'.$letras();
        $id = DB::table('transactions')->insertGetId([
            'business_id' => $this->biz, 'location_id' => $loja, 'type' => 'purchase', 'status' => $status,
            'payment_status' => $pagos === [] ? 'due' : 'partial', 'contact_id' => $contato,
            'transaction_date' => now(), 'ref_no' => $ref, 'chave_entrada' => $chave,
            'final_total' => $total, 'total_before_tax' => $total, 'created_by' => $this->user->id,
            'essentials_duration' => 0,
        ] + $datas);
        foreach ($pagos as $valor) {
            DB::table('transaction_payments')->insert([
                'business_id' => $this->biz, 'transaction_id' => $id, 'amount' => $valor, 'is_return' => 0,
                'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id,
            ] + $datas);
        }

        return (object) ['id' => $id, 'ref' => $ref];
    };

    // Chave de 44 dígitos com o número da nota nas posições 26 a 34.
    $chave = fn (string $numero) => str_repeat('9', 25).$numero.str_repeat('9', 10);
    $this->chaveA = $chave('000918273');

    $this->nome = 'FORN'.$letras();
    $this->empresa = 'EMPRESA'.$letras();
    $this->nomeAlheio = 'ALHEIO'.$letras();
    $um = $fornecedor($this->biz, $this->nome, $this->empresa);
    $outro = $fornecedor($this->biz, 'OUTRO'.$letras());
    $alheio = $fornecedor(99, $this->nomeAlheio);

    // Do fornecedor buscado: 300 (pagos 100 + 50, em duas vezes) e 200 (nada pago).
    $this->a = ($this->compra)($um, 300.00, 'received', $this->chaveA, [100.00, 50.00]);
    $this->b = ($this->compra)($um, 200.00, 'ordered');
    // Não podem entrar: outro fornecedor, e um contato que pertence a outra empresa.
    $this->c = ($this->compra)($outro, 900.00, 'received', $chave('918273000'));
    $this->d = ($this->compra)($alheio, 700.00, 'received');

    // [ids da lista, total da lista, rodapé] de uma busca.
    $this->buscar = function (array $filtros): array {
        $svc = app(ComprasService::class);
        $linhas = $svc->listarCompras($this->biz, $filtros)->get();

        return [
            $linhas->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            round((float) $linhas->sum('final_total'), 2),
            array_map(fn ($v) => round((float) $v, 2), $svc->calcularSummary($this->biz, $filtros)),
        ];
    };
});

it('UC-CMP-17 · buscar pelo fornecedor traz no rodapé a soma das compras listadas', function () {
    // À mão: 300 + 200 = 500 de total; 100 + 50 = 150 pagos; 500 - 150 = 350 a pagar.
    // Os dois pagamentos da mesma compra provam que o filtro não multiplica a soma.
    foreach ([$this->nome, $this->empresa] as $q) {
        [$ids, $daLista, $rodape] = ($this->buscar)(['q' => $q]);
        expect($ids)->toBe([$this->a->id, $this->b->id])
            ->and($daLista)->toBe(500.0)
            ->and($rodape)->toBe(['total' => 500.0, 'pago' => 150.0, 'a_pagar' => 350.0, 'reembolso' => 0.0]);
    }

    // Busca e estágio juntos: só a compra recebida do fornecedor.
    [$ids, $daLista, $rodape] = ($this->buscar)(['q' => $this->nome, 'stage' => 'received']);
    expect($ids)->toBe([$this->a->id])
        ->and($daLista)->toBe(300.0)
        ->and($rodape)->toBe(['total' => 300.0, 'pago' => 150.0, 'a_pagar' => 150.0, 'reembolso' => 0.0]);
});

it('UC-CMP-17 · a compra é achada pela chave e pelo número da nota, na lista e no rodapé', function () {
    $doisJeitosDaChave = [$this->chaveA, implode(' ', str_split($this->chaveA, 4))];
    foreach ([...$doisJeitosDaChave, '918273', '000.918.273'] as $q) {
        [$ids, $daLista, $rodape] = ($this->buscar)(['q' => $q]);
        // A nota 918273000 contém os mesmos algarismos e não é a mesma nota.
        expect($ids)->toBe([$this->a->id])
            ->and($daLista)->toBe(300.0)
            ->and($rodape['total'])->toBe(300.0);
    }

    // Texto com número não é nota: não traz a compra da NF-e 918273.
    [$ids, , $rodape] = ($this->buscar)(['q' => 'XQZ 918273']);
    expect($ids)->toBe([])->and($rodape['total'])->toBe(0.0);
});

it('UC-CMP-17 · a referência continua achando, e o contato de outra empresa não acha nada', function () {
    [$ids, , $rodape] = ($this->buscar)(['q' => $this->d->ref]);
    expect($ids)->toBe([$this->d->id])->and($rodape['total'])->toBe(700.0);

    // A mesma compra, procurada pelo nome do contato que é da empresa 99.
    [$ids, , $rodape] = ($this->buscar)(['q' => $this->nomeAlheio]);
    expect($ids)->toBe([])->and($rodape['total'])->toBe(0.0);
});

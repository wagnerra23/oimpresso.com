<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Manufacturing\Services\ProductionService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-OP-25 — a lista de ordens vem em páginas e o rodapé soma o filtro inteiro.
 *
 * O valor é conferido por dois caminhos (regra mestre de valor): a conta à mão da fixture e a soma do
 * `summary()`, que tem consulta própria. Tenant 98 (fictício, ADR 0358), 99 é a outra empresa; NUNCA
 * biz=4. Tudo em transação desfeita. ⚠️ SKIP em SQLite: leia assertions, não "0 failed".
 *
 * @see Modules/Manufacturing/Services/ProductionService::paginarProductions()
 */
require_once __DIR__.'/../Support/receita-empresa-fixtures.php';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: a ordem depende do schema MySQL UltimatePOS.');
    }
    foreach (['business', 'business_locations', 'invoice_schemes', 'invoice_layouts', 'users', 'transactions'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }

    $this->local = function (int $biz): int {
        $esq = DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
        $lay = DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'Lay '.uniqid()]);

        return (int) DB::table('business_locations')->insertGetId([
            'business_id' => $biz, 'name' => 'Local PAG '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Teste',
            'zip_code' => '88000000', 'invoice_scheme_id' => $esq, 'invoice_layout_id' => $lay, 'is_active' => 1,
        ]);
    };
    // Todas no MESMO instante: é o empate que faria uma ordem repetir ou sumir entre as páginas.
    $this->ordens = fn (int $biz, int $userId, int $local, int $quantas, float $valor) => DB::table('transactions')->insert(
        array_map(fn (int $i) => [
            'business_id' => $biz, 'location_id' => $local, 'type' => 'production_purchase', 'status' => 'received',
            'transaction_date' => '2026-09-10 10:00:00', 'created_by' => $userId, 'essentials_duration' => 0,
            'ref_no' => "OP-PAG-{$local}-{$i}", 'final_total' => $valor, 'mfg_is_final' => $i % 2, 'mfg_wasted_units' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], range(1, $quantas))
    );
});

it('UC-OP-25 60 ordens saem em 3 páginas sem repetir nem perder, e a soma é das 60', function () {
    $svc = new ProductionService();
    $user = mfgEmpUsuario('mfg_paginas_test');
    mfgEmpNegocio(MFG_EMP_OUTRO);
    $local = ($this->local)(MFG_EMP_BIZ);
    ($this->ordens)(MFG_EMP_BIZ, $user->id, $local, 60, 10.5);
    ($this->ordens)(MFG_EMP_OUTRO, $user->id, ($this->local)(MFG_EMP_OUTRO), 3, 500);
    $filtro = ['location_id' => $local];

    $paginas = array_map(fn (int $n) => $svc->paginarProductions(MFG_EMP_BIZ, $filtro, $n), [1, 2, 3]);

    expect(array_map(fn (array $p) => count($p['pagina']->items()), $paginas))->toBe([25, 25, 10]);
    $ids = array_merge(...array_map(fn (array $p) => $p['pagina']->getCollection()->pluck('id')->all(), $paginas));
    expect(array_unique($ids))->toHaveCount(60);

    foreach ($paginas as $p) {
        expect($p['pagina']->total())->toBe(60);
        expect($p['total_value'])->toEqualWithDelta(630.0, 0.0001); // à mão: 60 × 10,50
    }
    expect((float) $svc->summary(MFG_EMP_BIZ, $filtro)['total_value'])->toEqualWithDelta(630.0, 0.0001);

    // Página que não existe cai na última, em vez de dizer que não há ordem.
    expect($svc->paginarProductions(MFG_EMP_BIZ, $filtro, 9)['pagina']->currentPage())->toBe(3);
    // "Só finalizadas" recorta a lista e a soma: 30 ordens ímpares × 10,50.
    expect($svc->paginarProductions(MFG_EMP_BIZ, $filtro + ['is_final' => true], 1)['total_value'])->toEqualWithDelta(315.0, 0.0001);
});

it('UC-OP-25 quem só pode um local não soma a ordem dos outros', function () {
    $svc = new ProductionService();
    $user = mfgEmpUsuario('mfg_paginas_local_test');
    [$a, $b] = [($this->local)(MFG_EMP_BIZ), ($this->local)(MFG_EMP_BIZ)];
    ($this->ordens)(MFG_EMP_BIZ, $user->id, $a, 2, 10);
    ($this->ordens)(MFG_EMP_BIZ, $user->id, $b, 1, 900);

    $lista = $svc->paginarProductions(MFG_EMP_BIZ, ['locais_permitidos' => [$a]], 1);

    expect($lista['pagina']->total())->toBe(2);
    expect($lista['total_value'])->toEqualWithDelta(20.0, 0.0001);
});

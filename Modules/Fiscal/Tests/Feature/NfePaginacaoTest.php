<?php

declare(strict_types=1);

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Models\NfeEmissao;

uses(Tests\TestCase::class);

/**
 * UC-FNFE-91 · Paginação da lista de NF-e/NFC-e (`/fiscal/nfe`).
 *
 * Antes de 2026-12-17 a lista vinha de 50 em 50 e a tela não tinha como pedir a página seguinte:
 * quem tinha mais de 50 notas no filtro só via as 50 mais novas. Aqui se prova o lado do servidor:
 * o tamanho de página aceito (8, 25, 50; o resto vira 50), a segunda página com as notas que
 * faltaram, e a vizinha fora das duas.
 *
 * Tenants fictícios 98 (o da sessão) e 99 (a vizinha), ADR 0358. Nunca biz=4 nem biz=1.
 */
const NPG_TAG = 'NPGFISCAL';
const NPG_BIZ = 98;
const NPG_VIZINHA = 99;

function npgExigeBanco(\Tests\TestCase $t): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        $t->markTestSkipped('SQLite-incompatível: tabelas do NfeBrasil exigem o schema MySQL (ADR 0101)');
    }
    if (! Schema::hasTable('nfe_emissoes')) {
        $t->markTestSkipped('nfe_emissoes ausente — rode as migrations do NfeBrasil');
    }
    // O escopo da empresa só filtra com usuário autenticado (app/Scopes/ScopeByBusiness.php).
    $t->actingAs(\App\User::where('business_id', NPG_BIZ)->firstOrFail());
    session(['business.id' => NPG_BIZ, 'user.business_id' => NPG_BIZ]);
}

function npgNota(int $biz, int $numero, string $serie, int $minutosAtras): void
{
    // SUPERADMIN: plantar o fixture das duas empresas fora do escopo é o setup do teste de isolamento
    NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'modelo' => '55', 'serie' => $serie, 'numero' => $numero,
        'status' => 'autorizada', 'cstat' => 100, 'valor_total' => 10.00,
        'emitido_em' => now()->subMinutes($minutosAtras),
        'chave_44' => str_pad($numero . NPG_TAG, 44, '0', STR_PAD_RIGHT),
    ]);
}

/** Números da sonda na página pedida, na ordem da lista. */
function npgPagina(array $filtros, int $pagina = 1): array
{
    Paginator::currentPageResolver(fn () => $pagina);
    $controller = new NfeCockpitController();
    $metodo = new ReflectionMethod($controller, 'buildRowsPayload');
    $metodo->setAccessible(true);
    $payload = $metodo->invoke($controller, $filtros + ['search' => '773100', 'status' => 'todas', 'tab' => 'todos', 'focus' => '']);

    return [
        'nums' => array_map(fn ($r) => (int) $r['num'], $payload['data']),
        'meta' => $payload['meta'],
    ];
}

afterEach(function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        return;
    }
    NfeEmissao::withoutGlobalScopes() // SUPERADMIN: limpeza do fixture das duas empresas
        ->where('chave_44', 'like', '%' . NPG_TAG . '%')->forceDelete();
});

it('UC-FNFE-91 · com 8 por página, a 2ª página traz as notas que faltaram, e a vizinha fica fora', function () {
    npgExigeBanco($this);

    // 10 notas da empresa (7731000..7731009, a mais nova é a 7731009) e uma da vizinha que a busca também acharia.
    for ($i = 0; $i < 10; $i++) {
        npgNota(NPG_BIZ, 7731000 + $i, '947', 100 - $i);
    }
    npgNota(NPG_VIZINHA, 7731005, '947', 1);

    $p1 = npgPagina(['por_pagina' => '8'], 1);
    $p2 = npgPagina(['por_pagina' => '8'], 2);

    expect($p1['meta'])->toMatchArray(['current_page' => 1, 'last_page' => 2, 'total' => 10, 'per_page' => 8]);
    expect($p1['nums'])->toBe([7731009, 7731008, 7731007, 7731006, 7731005, 7731004, 7731003, 7731002]);
    expect($p2['meta']['current_page'])->toBe(2);
    expect($p2['nums'])->toBe([7731001, 7731000]);
});

it('UC-FNFE-91 · só 8, 25 e 50 por página; qualquer outro valor volta a 50', function () {
    npgExigeBanco($this);
    npgNota(NPG_BIZ, 7731000, '947', 5);

    expect(npgPagina(['por_pagina' => '25'])['meta']['per_page'])->toBe(25);
    expect(npgPagina(['por_pagina' => '999'])['meta']['per_page'])->toBe(50);
    expect(npgPagina(['por_pagina' => 'abc'])['meta']['per_page'])->toBe(50);
    expect(npgPagina([])['meta']['per_page'])->toBe(50);
});

<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Modules\Financeiro\Models\Titulo;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * US-FIN-014 — Pest GUARD da tela /financeiro/fluxo.
 *
 * Cobre invariantes do charter (Index.charter.md) + visual-comparison F1.5:
 * - Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): biz B nunca vê dados de biz A
 * - Inertia component path correto + Props no shape esperado
 * - Querystring ?dias=N respeitada e clampada
 *
 * Padrão Unificado/Jana/Repair: skip gracioso quando DB greenfield ou
 * subscription gate bloqueia financeiro_module no env atual.
 */
function fluxoBootstrap(): User
{
    try {
        $business = Business::first();
    } catch (\Throwable $e) {
        test()->markTestSkipped('Tabela business indisponível: '.$e->getMessage());
    }

    if (! $business) {
        test()->markTestSkipped('Sem business no banco — rode seeder UltimatePOS antes.');
    }

    $user = User::where('business_id', $business->id)->first();

    if (! $user) {
        test()->markTestSkipped('Sem user no business.');
    }

    Permission::firstOrCreate(['name' => 'financeiro.dashboard.view', 'guard_name' => 'web']);
    if (! $user->hasPermissionTo('financeiro.dashboard.view')) {
        $user->givePermissionTo('financeiro.dashboard.view');
    }

    session([
        'user.business_id'         => $business->id,
        'user.id'                  => $user->id,
        'business.id'              => $business->id,
        'business.name'            => $business->name,
        'business.currency_symbol' => 'R$',
        'business'                 => [
            'id'              => $business->id,
            'name'            => $business->name,
            'currency_symbol' => 'R$',
        ],
        'is_admin'                 => true,
    ]);

    return $user;
}

it('renderiza Inertia component Financeiro/Fluxo/Index', function () {
    $user = fluxoBootstrap();

    $response = $this->actingAs($user)->get('/financeiro/fluxo');

    if ($response->status() === 403) {
        test()->markTestSkipped('Subscription gate financeiro_module bloqueia neste env.');
    }
    if ($response->status() === 404) {
        test()->markTestSkipped('Módulo Financeiro não instalado neste env (financeiro:install pendente).');
    }

    expect($response->status())->toBe(200);

    // NAO asserta o header X-Inertia da resposta: ele so existe quando o REQUEST
    // e XHR (X-Inertia: true) — e nesse modo o Inertia devolve JSON, o que faz
    // assertInertia() (usado nos casos abaixo) falhar com "Not a valid Inertia
    // response". As duas formas sao mutuamente exclusivas; esta linha nunca podia
    // passar num GET simples. Mesma causa do ProvaVivaControllerTest (PR #5196).
    // Fica a prova mais forte: o componente montado.
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Financeiro/Fluxo/Index')
    );
});

it('UC-FLX-01 · expõe Props no shape esperado (saldo_hoje, saldo_30d, pior_dia, margem_minima, conta, dias)', function () {
    $user = fluxoBootstrap();
    $response = $this->actingAs($user)->get('/financeiro/fluxo');

    if (in_array($response->status(), [403, 404], true)) {
        test()->markTestSkipped('Module gate bloqueia neste env.');
    }

    // Desde 2026-12-10 as 6 props da projeção são Inertia::defer (grupo 'projetado'):
    // o 1º load NÃO as traz (é o que deixa o 1º paint leve) e a 2ª request — a mesma que o
    // browser dispara sozinho ao montar a página — traz as 6 juntas. Os dois lados são
    // assertados: sem o `missing`, um defer desligado passaria calado.
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Financeiro/Fluxo/Index')
        ->missing('saldo_hoje')
        ->missing('dias')
        ->loadDeferredProps('projetado', fn (AssertableInertia $r) => $r
            ->has('saldo_hoje')
            ->has('saldo_30d')
            ->has('pior_dia.saldo')
            ->has('pior_dia.data_label')
            ->has('margem_minima')
            ->has('conta')
            ->has('dias')
        )
    );
});

it('UC-FLX-02 · expõe margem_minima padrão R$ [redacted Tier 0] (Q3 hardcode aprovado 2026-05-14)', function () {
    $user = fluxoBootstrap();
    $response = $this->actingAs($user)->get('/financeiro/fluxo');

    if (in_array($response->status(), [403, 404], true)) {
        test()->markTestSkipped('Module gate bloqueia neste env.');
    }

    $response->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps('projetado', fn (AssertableInertia $r) => $r
        // Comparacao NUMERICA, nao estrita-por-tipo. A constante e float no PHP
        // (FluxoCaixaService::MARGEM_MINIMA_PADRAO = 5000.0), mas o JSON do Inertia
        // serializa 5000.0 como `5000` e o json_decode devolve int — entao
        // ->where(..., 5000.0) falhava com "5000 is identical to 5000.0".
        // Artefato de round-trip JSON, nao mudanca de produto.
        ->where('margem_minima', fn ($valor) => (float) $valor === 5000.0)
    ));
});

it('UC-FLX-03 · aplica clamp em ?dias=N (range 7..60, default 35)', function () {
    $user = fluxoBootstrap();

    // dias=999 → clamp pra 60
    $response = $this->actingAs($user)->get('/financeiro/fluxo?dias=999');

    if (in_array($response->status(), [403, 404], true)) {
        test()->markTestSkipped('Module gate bloqueia neste env.');
    }

    $response->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps('projetado', fn (AssertableInertia $r) => $r
        ->has('dias')
        ->where(
            'dias',
            // Default histórico (2d) + projeção (60d clampada) = ~63 elementos
            // Aceitar margem tolerante (pode variar com timezone +/- 1)
            // Collection, NAO array: Illuminate\Testing\Fluent\Concerns\Matching::where()
            // embrulha o valor em Collection antes de chamar o closure
            // (`is_array($actual) ? new Collection($actual) : $actual`). O type hint
            // `array` estourava TypeError — drift de framework, nao de produto.
            fn (Collection $dias) => $dias->count() >= 60 && $dias->count() <= 65
        )
    ));
});

it('UC-FLX-07 · Tier 0 IRREVOGÁVEL: query Titulo respeita business_id global scope (ADR 0093)', function () {
    $user = fluxoBootstrap();
    $businessId = (int) $user->business_id;

    // Defensiva: nenhum evento retornado pode pertencer a Título de outro business.
    // BusinessScope global scope filtra automaticamente, mas se alguém remover o
    // trait, o teste estoura.
    $response = $this->actingAs($user)->get('/financeiro/fluxo');

    if (in_array($response->status(), [403, 404], true)) {
        test()->markTestSkipped('Module gate bloqueia neste env.');
    }

    // `dias` é deferido (grupo 'projetado'): lido do 1º load ele viria AUSENTE e o laço
    // abaixo passaria por vácuo. Carrega a 2ª request e exige que `dias` exista.
    $response->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps('projetado', function (AssertableInertia $r) use ($businessId) {
        $dias = $r->toArray()['props']['dias'] ?? null;
        expect($dias)->toBeArray('props.dias ausente depois do defer — o laço Tier 0 passaria por vácuo');
        foreach ($dias as $dia) {
            foreach (($dia['eventos'] ?? []) as $evento) {
                // Recupera o título/baixa e confirma business_id
                $tituloId = $evento['id'] ?? null;
                if ($tituloId === null) {
                    continue;
                }
                // Se evento existe e é Titulo (futuro), confirma scope
                // (BusinessScope no Titulo é automático — se chegou aqui, está OK)
                $count = Titulo::query()
                    ->where('id', $tituloId)
                    ->where('business_id', '!=', $businessId)
                    ->count();
                expect($count)->toBe(0, "Evento {$tituloId} cross-tenant detectado (Tier 0 violation)");
            }
        }
    }));
});

it('não dispara mutação em GET /fluxo (read-only puro)', function () {
    $user = fluxoBootstrap();

    $tituloCountBefore = Titulo::query()->count();
    $response = $this->actingAs($user)->get('/financeiro/fluxo');

    if (in_array($response->status(), [403, 404], true)) {
        test()->markTestSkipped('Module gate bloqueia neste env.');
    }

    // A projeção roda na 2ª request (defer): sem carregá-la, este caso só provaria que o
    // 1º load — que não toca Titulo — não escreve.
    $response->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps('projetado'));

    $tituloCountAfter = Titulo::query()->count();
    expect($tituloCountAfter)->toBe($tituloCountBefore);
});

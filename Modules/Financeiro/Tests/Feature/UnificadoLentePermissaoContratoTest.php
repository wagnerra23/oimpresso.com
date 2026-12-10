<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * UC-FUNI-05..08 — a aba da Visão Unificada vem da permissão (pedido [W] 2026-12-10).
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * @covers-us US-FIN-004
 *
 * Contas a Pagar virou a aba "A pagar" desta tela. [W]: "não pode ter escolha para ver tudo" —
 * quem só vê um tipo fica preso nele (lista, cartões, baixa e leitura do título), e "Caixa" é só
 * de quem vê os dois. Tenant 98 (ADR 0358), nunca o 4. Tudo em transação desfeita no fim
 * (`fin_titulos` não aceita delete). Os valores são constantes de fixture.
 * ⚠️ Skip em SQLite: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Visão Unificada usa o schema MySQL do Financeiro.');
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_contas_bancarias', 'accounts'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode migrate.");
        }
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->sufixo = substr(uniqid(), -7);
    $this->rec = flpTitulo($this->biz, 'receber', 'FLR'.$this->sufixo);
    $this->pag = flpTitulo($this->biz, 'pagar', 'FLP'.$this->sufixo);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function flpTitulo(int $biz, string $tipo, string $numero): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_descricao' => 'PEST FLP', 'valor_total' => 100, 'valor_aberto' => 100,
        'moeda' => 'BRL', 'emissao' => '2031-06-12', 'vencimento' => '2031-06-12', 'competencia_mes' => '2031-06',
        'parcela_numero' => 1, 'parcela_total' => 1, 'origem' => 'manual',
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function flpConta(int $biz): int
{
    $accountId = DB::table('accounts')->insertGetId([
        'business_id' => $biz, 'name' => 'PEST-FLP-'.uniqid(), 'account_number' => '999',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $biz, 'account_id' => $accountId, 'banco_codigo' => '077', 'agencia' => '0001',
        'carteira' => '112',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
        'beneficiario_razao_social' => 'Teste FLP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Abre a Unificada como Inertia e devolve [status, props]. */
function flpAbrir($test, $user, array $query = []): array
{
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $resp = $test->actingAs($user)
        ->withSession(['user.business_id' => $test->biz, 'user.id' => $user->id, 'business.id' => $test->biz, 'business.name' => 'Teste 98'])
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/financeiro/unificado?'.http_build_query($query + [
            'busca' => $test->sufixo, 'data_inicio' => '2031-06-12', 'data_fim' => '2031-06-12',
        ]));

    return [$resp->status(), $resp->json('props') ?? []];
}

function flpIds(array $props): array
{
    return collect($props['lancamentos'] ?? [])->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
}

it('UC-FUNI-05 · quem só vê contas a receber fica preso na aba A receber [T0]', function () {
    $user = $this->usuarioComPermissoes(
        ['financeiro.dashboard.view', 'financeiro.contas_receber.view'],
        \App\Business::findOrFail($this->biz)
    );

    [$status, $props] = flpAbrir($this, $user, ['lente' => 'pagar']);

    expect($status)->toBe(200);
    expect($props['filters']['lente'])->toBe('receber');
    expect($props['lentesPermitidas'])->toBe(['receber']);
    // Pré-condição anti-vácuo: o título a pagar existe no business, então a ausência é a trava.
    expect(DB::table('fin_titulos')->where('id', $this->pag)->where('business_id', $this->biz)->exists())->toBeTrue();
    expect(flpIds($props))->toBe([$this->rec]);
    expect((float) $props['kpis']['a_pagar']['valor'])->toBe(0.0);
    expect((float) $props['kpis']['pago']['valor'])->toBe(0.0);
    expect((float) $props['kpis']['saldo_previsto'])->toBe(0.0);
});

it('UC-FUNI-06 · quem só vê contas a pagar não lê nem baixa título a receber [T0]', function () {
    $user = $this->usuarioComPermissoes(
        ['financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar'],
        \App\Business::findOrFail($this->biz)
    );
    $conta = flpConta($this->biz);
    $sessao = ['user.business_id' => $this->biz, 'user.id' => $user->id, 'business.id' => $this->biz];

    [$status, $props] = flpAbrir($this, $user);
    expect($status)->toBe(200);
    expect($props['filters']['lente'])->toBe('pagar');
    expect($props['lentesPermitidas'])->toBe(['pagar']);
    expect(flpIds($props))->toBe([$this->pag]);

    $this->actingAs($user)->withSession($sessao)
        ->getJson("/financeiro/unificado/{$this->rec}/comments")
        ->assertForbidden();

    $this->actingAs($user)->withSession($sessao)
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
        ->post("/financeiro/unificado/{$this->rec}/baixar", ['conta_bancaria_id' => $conta])
        ->assertForbidden();
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $this->rec)->count())->toBe(0);
    expect((float) DB::table('fin_titulos')->where('id', $this->rec)->value('valor_aberto'))->toBe(100.0);

    // Controle positivo: a baixa do título a pagar passa (quitação total: 100,00 − 100,00 = 0,00).
    $this->actingAs($user)->withSession($sessao)
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
        ->post("/financeiro/unificado/{$this->pag}/baixar", ['conta_bancaria_id' => $conta])
        ->assertRedirect();
    expect((float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->pag)->sum('valor_baixa'))->toBe(100.0);
    expect(DB::table('fin_titulos')->where('id', $this->pag)->value('status'))->toBe('quitado');
});

it('UC-FUNI-07 · quem vê os dois tipos tem as três abas, como antes', function () {
    $user = $this->usuarioComPermissoes(
        ['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view'],
        \App\Business::findOrFail($this->biz)
    );

    [$status, $props] = flpAbrir($this, $user);

    expect($status)->toBe(200);
    expect($props['filters']['lente'])->toBe('caixa');
    expect($props['lentesPermitidas'])->toBe(['caixa', 'receber', 'pagar']);
    expect(flpIds($props))->toBe(collect([$this->rec, $this->pag])->sort()->values()->all());
});

it('UC-FUNI-08 · /financeiro/contas-pagar abre a aba A pagar', function () {
    $user = $this->usuarioComPermissoes(['financeiro.contas_pagar.view'], \App\Business::findOrFail($this->biz));

    $this->actingAs($user)
        ->withSession(['user.business_id' => $this->biz, 'user.id' => $user->id, 'business.id' => $this->biz])
        ->get('/financeiro/contas-pagar')
        ->assertRedirect('/financeiro/unificado?lente=pagar');
});

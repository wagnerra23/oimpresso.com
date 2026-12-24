<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Segurança do Financeiro do app: cada rota que o app usa × cada perfil. A tabela de `perfisEsperado()` é o contrato
 * (tela-06-financeiro.md e tela-15-pagamentos.md): 2xx/409/422 = o servidor deixou a pessoa chegar à ação;
 * 403 = sem permissão; 404 = título de outra empresa, como se não existisse (Tier 0, ADR 0093); 401 = sem login.
 *
 * As lacunas conhecidas ficam no fim com `->fails()`: passam enquanto o defeito existe e ficam vermelhas no dia do
 * conserto, para a marca sair junto. Relatadas ao [W] em 2026-12-23, sem conserto pedido.
 */
uses(DatabaseTransactions::class);

const PERFIS = ['dono', 'financeiro', 'so_receber', 'so_pagar', 'so_ve', 'sem_permissao', 'outra_empresa', 'sem_login'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_anexos', 'cobrancas', 'app_idempotencia'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    Storage::fake('local');
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) (\App\Business::where('id', '!=', $this->biz)->orderBy('id')->value('id') ?? 0);
    if ($this->outra === 0) {
        $this->markTestSkipped('Lane sem 2º business — contrato cross-tenant não exercitável.');
    }
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(ModuleUtil::class, $mu);

    $lado = fn (string $l, string $baixar) => ["financeiro.contas_{$l}.view", "financeiro.contas_{$l}.create", "financeiro.contas_{$l}.{$baixar}"];
    $todas = [...$lado('receber', 'baixar'), ...$lado('pagar', 'pagar'), 'financeiro.access', 'financeiro.lancamentos.create',
        'financeiro.cobranca.cancelar', 'direct_sell.view', 'access_all_locations'];
    $this->perfis = [
        'dono' => perfisUsuario($this->biz, $todas, dono: true),
        'financeiro' => perfisUsuario($this->biz, $todas),
        'so_receber' => perfisUsuario($this->biz, ['financeiro.access', ...$lado('receber', 'baixar')]),
        'so_pagar' => perfisUsuario($this->biz, ['financeiro.access', ...$lado('pagar', 'pagar')]),
        'so_ve' => perfisUsuario($this->biz, ['financeiro.access', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view']),
        'sem_permissao' => perfisUsuario($this->biz, []),
        'outra_empresa' => perfisUsuario($this->outra, $todas, dono: true),
        'sem_login' => null,
    ];
    foreach (['receber' => 'receita', 'pagar' => 'despesa'] as $l => $tipo) {
        DB::table('fin_planos_conta')->insert(['business_id' => $this->biz, 'codigo' => "97{$l}", 'nome' => "Perfis {$l}", 'tipo' => $tipo, 'nivel' => 1,
            'natureza' => 'credito', 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param list<string> $perms */
function perfisUsuario(int $biz, array $perms, bool $dono = false): User
{
    foreach ($perms as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $u = User::findOrFail(DB::table('users')->insertGetId(['first_name' => 'APP Perfil', 'username' => 'app_perfil_' . uniqid(), 'password' => 'x',
        'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]));
    $u->givePermissionTo($perms);
    if ($dono) {
        $u->assignRole(Role::firstOrCreate(['name' => "Admin#{$biz}", 'business_id' => $biz, 'guard_name' => 'web']));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($u->id);
}

/** @param array<string, mixed> $extra */
function perfisTitulo($test, string $lado, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $test->biz, 'numero' => 'APPPF-' . Str::random(8), 'tipo' => $lado,
        'status' => 'aberto', 'valor_total' => 100, 'valor_aberto' => 100, 'emissao' => '2026-12-01', 'vencimento' => now()->toDateString(),
        'competencia_mes' => '2026-12', 'origem' => 'manual', 'created_by' => $test->perfis['dono']->id, 'metadata' => json_encode(['descricao' => 'Perfis']),
        'created_at' => now(), 'updated_at' => now()]);
}

function perfisPede($test, string $perfil, string $metodo, string $caminho, array $corpo = [])
{
    app('auth')->forgetGuards();
    if ($test->perfis[$perfil] !== null) {
        Passport::actingAs($test->perfis[$perfil], [], 'api');
    }

    return $test->json($metodo, '/api/app/' . $caminho, $corpo, ['Idempotency-Key' => (string) Str::uuid()]);
}

/** Ações sobre um título: ação => [método, sufixo, corpo, como o título nasce]. */
function perfisAcoes(string $lado): array
{
    $corpo = ['descricao' => 'Perfis 2', 'valor' => 100, 'vencimento' => '2027-01-10', 'emissao' => '2026-12-01', 'competencia' => '2026-12', 'plano_codigo' => "97{$lado}"];

    return [
        'ver' => ['GET', '', [], []],
        'recibo' => ['GET', '/recibo', [], ['status' => 'quitado', 'valor_aberto' => 0]],
        'comprovantes' => ['GET', '/anexos', [], []],
        'enviar comprovante' => ['POST', '/anexos', [], []], // sem arquivo: 422 = a pessoa poderia enviar
        'alterar' => ['PATCH', '', $corpo, []],
        'baixar' => ['POST', '/baixar', ['valor_pago' => 100, 'pago_em' => now()->toDateString()], []],
        'estornar' => ['POST', '/estornar', [], ['status' => 'quitado', 'valor_aberto' => 0]],
        'excluir' => ['POST', '/excluir', [], []],
        'reativar' => ['POST', '/reativar', [], ['status' => 'cancelado', 'metadata' => json_encode(['descricao' => 'Perfis', 'status_antes_exclusao' => 'aberto'])]],
        'pedir aprovação' => ['POST', '/pedir-aprovacao', [], []],
    ];
}

/** Na ordem de PERFIS. */
function perfisEsperado(string $acao, string $lado): array
{
    $r = $lado === 'receber';
    $escreve = [200, 200, $r ? 200 : 403, $r ? 403 : 200, 403, 403, 404, 401];

    return match ($acao) {
        'ver', 'recibo' => [200, 200, 200, 200, 200, 403, 404, 401], // ver do outro lado é a lacuna do fim do arquivo
        'comprovantes' => [200, 200, $r ? 200 : 403, $r ? 403 : 200, 200, 403, 404, 401],
        'enviar comprovante' => [422, 422, $r ? 422 : 403, $r ? 403 : 422, 403, 403, 404, 401],
        'pedir aprovação' => $r ? [409, 409, 409, 409, 409, 403, 404, 401] : [200, 200, 403, 200, 200, 403, 404, 401],
        default => $escreve,
    };
}

it('ações do lançamento: cada perfil só faz o que pode, e a outra empresa recebe 404 sem mudar nada', function (string $lado) {
    foreach (perfisAcoes($lado) as $acao => [$metodo, $sufixo, $corpo, $nasce]) {
        $obtido = [];
        foreach (PERFIS as $perfil) {
            $id = perfisTitulo($this, $lado, $nasce);
            $antes = DB::table('fin_titulos')->find($id);
            $obtido[] = $st = perfisPede($this, $perfil, $metodo, "financeiro/lancamentos/{$id}{$sufixo}", $corpo)->status();
            if ($st >= 400) {
                expect(DB::table('fin_titulos')->find($id))->toEqual($antes, "{$acao} {$lado} por {$perfil} foi recusado e mesmo assim mudou o título");
                expect(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count())->toBe(0);
            }
        }
        expect(array_combine(PERFIS, $obtido))->toBe(array_combine(PERFIS, perfisEsperado($acao, $lado)), "{$acao} · a {$lado}");
    }
})->with(['receber', 'pagar']);

it('criar: só no lado que a pessoa pode; plano de contas da outra empresa não serve', function () {
    $obtido = [];
    foreach (['receber', 'pagar'] as $lado) {
        foreach (PERFIS as $perfil) {
            $obtido[$lado][] = perfisPede($this, $perfil, 'POST', 'financeiro/lancamentos', ['tipo' => $lado, 'descricao' => "Criado {$perfil}", 'valor' => 10,
                'vencimento' => '2027-01-10', 'emissao' => '2026-12-01', 'competencia' => '2026-12', 'plano_codigo' => "97{$lado}"])->status();
        }
    }
    expect($obtido)->toBe(['receber' => [201, 201, 201, 403, 403, 403, 422, 401], 'pagar' => [201, 201, 403, 201, 403, 403, 422, 401]]);
    expect(DB::table('fin_titulos')->where('business_id', $this->outra)->where('metadata', 'like', '%Criado outra_empresa%')->count())->toBe(0);
});

it('telas de leitura: quem entra, e a outra empresa nunca vê número nem nome desta', function () {
    $marca = 'Marca ' . Str::random(10);
    foreach (['receber', 'pagar'] as $lado) {
        perfisTitulo($this, $lado, ['cliente_descricao' => $marca, 'vencimento' => '2000-01-01', 'metadata' => json_encode(['descricao' => $marca])]);
        perfisTitulo($this, $lado, ['cliente_descricao' => $marca, 'metadata' => json_encode(['descricao' => $marca])]);
    }
    DB::table('cobrancas')->insert(['business_id' => $this->biz, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 100, 'vencimento' => now()->toDateString(),
        'descricao' => $marca, 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);

    foreach (['financeiro?situacao=a_receber,a_pagar', 'financeiro/hoje', 'financeiro/recorrencias', 'pagamentos', 'pagamentos/referencias'] as $rota) {
        $st = [];
        foreach (PERFIS as $perfil) {
            $r = perfisPede($this, $perfil, 'GET', $rota);
            $st[] = $r->status();
            if ($perfil === 'outra_empresa') {
                expect($r->getContent())->not->toContain($marca);
            }
            if ($perfil === 'dono' && in_array($rota, ['financeiro?situacao=a_receber,a_pagar', 'financeiro/hoje', 'pagamentos'], true)) {
                expect($r->getContent())->toContain($marca); // controle: a marca aparece para quem é da empresa
            }
        }
        expect($st)->toBe([200, 200, 200, 200, 200, 403, 200, 401], $rota);
    }
    $lados = fn (string $p) => array_map(fn ($l) => perfisPede($this, $p, 'GET', 'financeiro/hoje')->json($l) !== null, ['receber', 'pagar']);
    expect([$lados('so_receber'), $lados('so_pagar'), $lados('so_ve')])->toBe([[true, false], [false, true], [true, true]]);
});

it('cobranças: consultar e cancelar são por empresa, e cancelar pede permissão própria', function () {
    $st = ['consultar' => [], 'cancelar' => []];
    foreach (PERFIS as $perfil) {
        foreach (['consultar' => [], 'cancelar' => ['motivo' => 'teste de perfil']] as $acao => $corpo) {
            $id = DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'tipo' => 'boleto', 'status' => 'cancelada', 'valor_centavos' => 100,
                'vencimento' => now()->toDateString(), 'descricao' => 'Perfis', 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
            $st[$acao][] = perfisPede($this, $perfil, 'POST', "pagamentos/{$id}/{$acao}", $corpo)->status();
        }
    }
    expect($st)->toBe(['consultar' => [200, 200, 200, 200, 200, 403, 404, 401], 'cancelar' => [200, 200, 403, 403, 403, 403, 404, 401]]);
});

it('comprovante: o endereço assinado de uma empresa não abre o arquivo com a empresa trocada, nem sem assinatura', function () {
    $id = perfisTitulo($this, 'pagar');
    Passport::actingAs($this->perfis['dono'], [], 'api');
    $png = \Illuminate\Http\UploadedFile::fake()->createWithContent('r.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $url = $this->post("/api/app/financeiro/lancamentos/{$id}/anexos", ['arquivo' => $png], ['Idempotency-Key' => (string) Str::uuid(), 'Accept' => 'application/json'])->assertStatus(201)->json('url');
    app('auth')->forgetGuards();
    $this->get($url)->assertOk();
    $this->get(str_replace("biz={$this->biz}", "biz={$this->outra}", $url))->assertStatus(403);
    $this->get(strtok($url, '?'))->assertStatus(403);
    $this->travel(11)->minutes();
    $this->get($url)->assertStatus(403);
});

// ── Lacunas conhecidas (relatadas, sem conserto pedido) ─────────────────────

it('LACUNA · quem só vê contas a receber não abre conta a pagar pelo número', function () {
    perfisPede($this, 'so_receber', 'GET', 'financeiro/lancamentos/' . perfisTitulo($this, 'pagar'))->assertStatus(403);
})->fails();

it('LACUNA · quem só vê contas a receber não recebe conta a pagar na lista', function () {
    perfisTitulo($this, 'pagar', ['vencimento' => '1999-01-01']);
    expect(collect(perfisPede($this, 'so_receber', 'GET', 'financeiro?situacao=a_pagar')->json('itens'))->pluck('tipo')->all())->not->toContain('pagar');
})->fails();

it('LACUNA · recebimento confirmado pelo banco não se retorna à mão pelo app', function () {
    $id = perfisTitulo($this, 'receber', ['status' => 'quitado', 'valor_aberto' => 0]);
    $cobranca = DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'tipo' => 'pix_cobv', 'status' => 'paga', 'valor_centavos' => 10000, 'vencimento' => now()->toDateString(),
        'descricao' => 'Perfis', 'origem_type' => 'fin_titulo', 'origem_id' => $id, 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $id, 'valor_baixa' => 100, 'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) Str::uuid(), 'cobranca_id' => $cobranca, 'created_by' => $this->perfis['dono']->id, 'created_at' => now()]);
    perfisPede($this, 'financeiro', 'POST', "financeiro/lancamentos/{$id}/estornar")->assertStatus(409);
})->fails();

it('LACUNA · depois de mudar o valor, o Pix da cobrança antiga não é oferecido', function () {
    $id = perfisTitulo($this, 'receber');
    DB::table('cobrancas')->insert(['business_id' => $this->biz, 'tipo' => 'pix_cobv', 'status' => 'emitida', 'valor_centavos' => 10000, 'vencimento' => now()->toDateString(), 'descricao' => 'Perfis',
        'origem_type' => 'fin_titulo', 'origem_id' => $id, 'pix_emv' => 'PIX-DE-100', 'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
    $corpo = ['valor' => 350] + perfisAcoes('receber')['alterar'][2];
    expect(perfisPede($this, 'dono', 'PATCH', "financeiro/lancamentos/{$id}", $corpo)->assertOk()->json('meio_de_pagar'))->toBeNull();
})->fails();

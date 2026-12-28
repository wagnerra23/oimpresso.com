<?php
// @covers-us US-CONN-013

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Connector\Services\DocumentacaoDaApi;
use Spatie\Permission\Models\Role;

/** /connector/documentacao: descreve todas as chamadas, em português, a partir das rotas. Empresa de teste 98 (ADR 0358). */
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Só lê rota e anotação: roda em qualquer driver. */
it('UC-CONN-51 toda chamada tem explicação, e todo campo diz o que é', function () {
    $chamadas = collect(app(DocumentacaoDaApi::class)->chamadas());
    $sem = $chamadas->filter(fn (array $c) => $c['faz'] === '')->pluck('chave')
        ->merge($chamadas->flatMap(fn (array $c) => collect($c['campos'])->where('significa', '')->map(fn (array $f) => $c['chave'].' > '.$f['nome'])));
    expect($sem->all())->toBe([], 'Escreva o texto em Modules/Connector/Config/documentacao.php')
        ->and($chamadas->count())->toBeGreaterThan(60)
        ->and($chamadas->whereNull('resposta')->pluck('chave')->all())->toBe([]);

    // Explicação de chamada que saiu do sistema também sai daqui.
    $textos = require module_path('Connector', 'Config/documentacao.php');
    expect(array_values(array_diff(array_keys($textos['chamadas']), $chamadas->pluck('chave')->all())))->toBe([]);

    $venda = collect($chamadas->firstWhere('chave', 'POST sell')['campos'])->keyBy('nome');
    expect($venda['sells.*.contact_id']['obrigatorio'])->toBeTrue()->and($venda['sells.*.contact_id']['onde'])->toBe('corpo');
    // A conversa com o programa instalado no cliente não é assunto de quem integra.
    expect($chamadas->pluck('caminho')->filter(fn (string $c) => str_contains($c, 'salvar-') || str_contains($c, 'processa-'))->all())->toBe([]);
});

it('UC-CONN-51 toda rota da API aponta para uma ação que existe', function () {
    $mortas = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'connector/api'))
        ->map(fn ($r) => $r->getActionName())->filter(fn (string $a) => str_contains($a, '@') && ! method_exists(...explode('@', $a)))->values()->all();
    expect($mortas)->toBe([]);
});

it('UC-CONN-52 o arquivo descreve as mesmas chamadas, com listas dentro de listas', function () {
    $doc = app(DocumentacaoDaApi::class);
    $api = $doc->openApi('https://exemplo.test');
    expect($api['openapi'])->toBe('3.0.3')
        ->and(collect($api['paths'])->sum(fn (array $c) => count($c)))->toBe(count($doc->chamadas()))
        ->and(collect($api['paths'])->flatten(1)->pluck('operationId')->duplicates()->all())->toBe([]);
    $venda = $api['paths']['/connector/api/sell']['post']['requestBody']['content']['application/json']['schema']['properties']['sells']['items'];
    expect($venda['properties']['products']['items']['properties']['quantity']['type'])->toBe('number')
        ->and($venda['required'])->toContain('contact_id');
    foreach ($api['paths'] as $caminho => $metodos) {
        preg_match_all('/\{(\w+)\}/', $caminho, $m);
        foreach ($metodos as $uma) {
            expect(collect($uma['parameters'] ?? [])->where('in', 'path')->pluck('name')->all())->toBe($m[1]);
        }
    }
});

it('UC-CONN-53 o administrador abre a tela e baixa o arquivo; a equipe não', function () {
    if (! Schema::hasTable('acesso_regras') || ! Schema::hasTable('users')) {
        $this->markTestSkipped('Schema MySQL ausente — rode com DB_CONNECTION=mysql.');
    }
    $this->seededTenant();
    $this->withoutVite();
    $entrar = function (bool $admin): void {
        $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'doc'.uniqid()]);
        $admin && $u->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
        $this->actingAs(User::findOrFail($u->id));
        session(['user.business_id' => 98, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => 98], 'business.id' => 98]);
    };

    $entrar(true);
    $this->get('/connector/documentacao')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Api/Documentacao', false)->has('avisos')->has('endereco'));
    $this->get('/connector/documentacao/openapi.json')->assertOk()->assertJsonPath('info.title', 'API do oimpresso')->assertDownload('oimpresso-api.json');
    $this->get('/seguranca')->assertInertia(fn (AssertableInertia $p) => $p->where('documentacao_da_api', true));

    $entrar(false);
    $this->get('/connector/documentacao')->assertForbidden();
    $this->get('/connector/documentacao/openapi.json')->assertForbidden();
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * NfseCockpitController — bug 500 documentado + regression test.
 *
 * STATUS (2026-05-25): ROTA QUEBRADA EM PROD.
 *
 * Bug: schema race entre 2 migrations duplicadas pra `nfse_emissoes`:
 *   - Batch 69 (2026-05-01_000003_create_nfse_emissoes_table) — schema VELHO
 *     (`tomador_cnpj`, `valor_servicos`, `created_at`) — ATIVO em prod
 *   - Batch 106 (2026-05-11_150001_create_nfse_emissoes_table) — schema NOVO
 *     (`cpf_cnpj_tomador`, `value_servico`, `emitted_at`) — NÃO RODOU pq tabela já existia
 *
 * Controller `NfseCockpitController` + Model `NfseEmissao` foram escritos pro
 * schema NOVO. Query em prod retorna `SQLSTATE[42S22]: Column not found:
 * 'emitted_at'` (linha 55 NfseCockpitController::computeCounts).
 *
 * Fix opções (decisão Wagner, fora do escopo deste PR):
 *  - A) Reverter Controller/Model pro schema velho (compat)
 *  - B) Criar migration RENAME 13 colunas + add emitted_at (schema migration)
 *  - C) Drop + recreate (perda de dados nfse_emissoes em prod — risco)
 *
 * Tests aqui assertem o comportamento ESPERADO. Ficaram SKIPPED pelo guard de
 * `emitted_at` (task #12) até 2026-11-06: o controller passou a ler `created_at`
 * (schema velho, ver docblock de NfseCockpitController), então o guard saiu.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: NfseEmissao requer schema MySQL UltimatePOS (ADR 0101)');
    }
    if (! Schema::hasTable('nfse_emissoes')) {
        $this->markTestSkipped('nfse_emissoes table missing — rode Modules/NfeBrasil migrate primeiro');
    }
});

it('UC-FNFSE-02 · GET /fiscal/nfse aborta 403 sem permission superadmin nem fiscal.nfse.view', function () {
    $user = \App\User::factory()->create(['business_id' => 98]);
    $this->actingAs($user);

    $response = $this->get('/fiscal/nfse');
    $response->assertStatus(403);
});

it('UC-FNFSE-04 · GET /fiscal/nfse renderiza Inertia Fiscal/Nfse com filters/counts canon', function () {
    $user = \App\User::factory()->create(['business_id' => 98]);
    $user->givePermissionTo('superadmin');
    $this->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);

    $response = $this->get('/fiscal/nfse');
    $response->assertStatus(200);
    $response->assertInertia(
        fn ($page) => $page
            ->component('Fiscal/Nfse')
            ->has('filters', fn ($f) => $f->hasAll(['search', 'status', 'mes']))
            ->has('counts')
    );
});

it('UC-FNFSE-04 · counts shape canon — 6 chaves obrigatorias', function () {
    $user = \App\User::factory()->create(['business_id' => 98]);
    $user->givePermissionTo('superadmin');
    $this->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);

    $response = $this->get('/fiscal/nfse');
    $response->assertInertia(
        fn ($page) => $page->where(
            'counts',
            fn ($c) => collect(['total', 'autorizadas', 'rejeitadas', 'processando', 'canceladas', 'faturamento'])
                ->every(fn ($k) => collect($c)->has($k)) // o Inertia entrega a prop como Collection
        )
    );
});

it('UC-FNFSE-03 · filtro mes invalido nao crasha (ignora silenciosamente)', function () {
    $user = \App\User::factory()->create(['business_id' => 98]);
    $user->givePermissionTo('superadmin');
    $this->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);

    $response = $this->get('/fiscal/nfse?mes=INVALIDO');
    $response->assertStatus(200);
});

/**
 * UC-FNFSE-13..15 — o que a lista deferida devolve com cada filtro.
 * Lê o `buildRowsPayload` de verdade (reflection), com duas empresas: a da sessão (98) e a
 * vizinha (99), que nunca pode aparecer. Números 9_771_xxx reservados para este bloco.
 */
function nfseLinha(int $biz, string $numero, string $status, string $criadaEm, array $extra = []): void
{
    DB::table('nfse_emissoes')->insert($extra + [
        'business_id' => $biz, 'competencia' => substr($criadaEm, 0, 7) . '-01', 'numero' => $numero,
        'tomador_nome' => 'Tomador ' . $numero, 'descricao' => 'Serviço de teste', 'valor_servicos' => 100.00,
        'idempotency_key' => 'uc-fnfse-' . $numero, 'status' => $status,
        'created_at' => $criadaEm, 'updated_at' => $criadaEm,
    ]);
}

function nfseNumeros(array $filtros): array
{
    $m = new ReflectionMethod(Modules\Fiscal\Http\Controllers\NfseCockpitController::class, 'buildRowsPayload');
    $m->setAccessible(true);
    $payload = $m->invoke(new Modules\Fiscal\Http\Controllers\NfseCockpitController(), $filtros + ['search' => '', 'status' => 'todas', 'mes' => '2026-10']);

    return array_values(array_filter(
        array_map(fn ($r) => (string) $r['num'], $payload['data']),
        fn ($n) => str_starts_with($n, '9771'),
    ));
}

function nfseSemear(): void
{
    DB::table('nfse_emissoes')->where('numero', 'like', '9771%')->delete();
    nfseLinha(98, '9771001', 'emitida', '2026-10-05 10:00:00', ['tomador_cnpj' => '11222333000181', 'provider_codigo_verificacao' => 'ABC123XYZ']);
    nfseLinha(98, '9771002', 'erro', '2026-10-06 10:00:00', ['tomador_nome' => 'Grafica Alfa']);
    nfseLinha(98, '9771003', 'rascunho', '2026-10-07 10:00:00');
    nfseLinha(98, '9771004', 'processando', '2026-10-08 10:00:00', ['tomador_cpf' => '12345678909']);
    nfseLinha(98, '9771005', 'cancelada', '2026-10-09 10:00:00');
    nfseLinha(98, '9771006', 'emitida', '2026-09-20 10:00:00');
    nfseLinha(99, '9771007', 'emitida', '2026-10-10 10:00:00', ['tomador_nome' => 'Grafica Alfa']);

    $user = \App\User::factory()->create(['business_id' => 98]);
    test()->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);
}

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' && Schema::hasTable('nfse_emissoes')) {
        DB::table('nfse_emissoes')->where('numero', 'like', '9771%')->delete();
    }
});

it('UC-FNFSE-13 · os chips filtram pela situação da nota de serviço, só da empresa', function () {
    nfseSemear();

    expect(nfseNumeros([]))->toBe(['9771005', '9771004', '9771003', '9771002', '9771001']); // mais nova primeiro
    expect(nfseNumeros(['status' => 'autorizadas']))->toBe(['9771001']);
    expect(nfseNumeros(['status' => 'rejeitadas']))->toBe(['9771002']);
    expect(nfseNumeros(['status' => 'processando']))->toBe(['9771004', '9771003']);       // rascunho + processando
    expect(nfseNumeros(['status' => 'canceladas']))->toBe(['9771005']);
});

it('UC-FNFSE-14 · a busca acha por número, código de verificação, nome e documento do tomador', function () {
    nfseSemear();

    expect(nfseNumeros(['search' => '9771001']))->toBe(['9771001']);
    expect(nfseNumeros(['search' => 'ABC123']))->toBe(['9771001']);
    expect(nfseNumeros(['search' => 'Grafica Alfa']))->toBe(['9771002']);   // a da vizinha, com o mesmo nome, não entra
    expect(nfseNumeros(['search' => '11222333000181']))->toBe(['9771001']);
    expect(nfseNumeros(['search' => '12345678909']))->toBe(['9771004']);
});

it('UC-FNFSE-14 · o documento acha a nota com ou sem pontuação, dos dois lados', function () {
    nfseSemear();
    nfseLinha(98, '9771008', 'emitida', '2026-10-11 10:00:00', ['tomador_cnpj' => '11.222.333/0001-81']); // pii-allowlist (documento fictício)
    nfseLinha(98, '9771009', 'emitida', '2026-10-12 10:00:00', ['tomador_cpf' => '123.456.789-09']); // pii-allowlist (documento fictício)

    expect(nfseNumeros(['search' => '11222333000181']))->toBe(['9771008', '9771001']);
    expect(nfseNumeros(['search' => '11.222.333/0001-81']))->toBe(['9771008', '9771001']); // pii-allowlist (documento fictício)
    expect(nfseNumeros(['search' => '12345678909']))->toBe(['9771009', '9771004']);
    expect(nfseNumeros(['search' => '123.456.789-09']))->toBe(['9771009', '9771004']); // pii-allowlist (documento fictício)
    expect(nfseNumeros(['search' => './-']))->toBe([]);          // só pontuação não traz tudo
    expect(nfseNumeros(['search' => 'sala 11222']))->toBe([]);   // texto com número não vira documento
});

it('UC-FNFSE-26 · a segunda página traz as notas que faltam, sem repetir, mesmo com a mesma hora', function () {
    nfseSemear();
    foreach (range(1, 55) as $i) {
        nfseLinha(98, (string) (9771100 + $i), 'emitida', '2026-08-05 10:00:00');
    }

    $pagina = function (int $n): array {
        \Illuminate\Pagination\Paginator::currentPageResolver(fn () => $n);

        return nfseNumeros(['mes' => '2026-08']);
    };

    try {
        [$primeira, $segunda] = [$pagina(1), $pagina(2)];
    } finally {
        \Illuminate\Pagination\Paginator::currentPageResolver(fn () => 1);
    }

    expect($primeira)->toHaveCount(50);
    expect([...$primeira, ...$segunda])->toBe(array_map('strval', range(9771155, 9771101))); // da mais nova para a mais antiga
});

it('UC-FNFSE-28 · os chips contam o que a busca acha; o cabeçalho segue com o mês inteiro', function () {
    nfseSemear();
    nfseLinha(98, '9771010', 'cancelada', '2026-10-13 10:00:00', ['tomador_nome' => 'Grafica Alfa']);
    auth()->user()->givePermissionTo('superadmin');

    $props = function (string $url): array {
        $resposta = test()->get($url)->assertOk();

        return $resposta->viewData('page')['props'];
    };

    $com = $props('/fiscal/nfse?mes=2026-10&search=Grafica+Alfa');
    expect(collect($com['chips'])->except('faturamento')->all())
        ->toBe(['total' => 2, 'autorizadas' => 0, 'rejeitadas' => 1, 'processando' => 0, 'canceladas' => 1]); // sem a da vizinha

    $sem = $props('/fiscal/nfse?mes=2026-10');
    expect($sem['chips'])->toBe($sem['counts']);
    expect($com['counts'])->toBe($sem['counts']);
});

it('UC-FNFSE-15 · a competência escolhida restringe as linhas ao mês', function () {
    nfseSemear();

    expect(nfseNumeros(['mes' => '2026-09']))->toBe(['9771006']);
    expect(nfseNumeros(['mes' => '2026-10']))->not->toContain('9771006');
});

/**
 * UC-FNFSE-16/17 — XML e PDF na linha (decisão 2026-12-02). Números 97719xx: a limpeza do
 * `afterEach` acima (`9771%`) também os apaga. Duas notas da empresa 98 — uma com o XML da nota
 * e PDF, outra com o corpo JSON da resposta (que NÃO é o XML da nota) e sem PDF — e uma da 99.
 */
function nfseAcoesSemear(bool $comPermissao): array
{
    DB::table('nfse_emissoes')->where('numero', 'like', '9771%')->delete();
    nfseLinha(98, '9771901', 'emitida', '2026-10-05 10:00:00', [
        'xml_retorno' => '<?xml version="1.0" encoding="UTF-8"?><NFSe><infNFSe><nNFSe>9771901</nNFSe></infNFSe></NFSe>',
        'pdf_url'     => 'https://provedor.exemplo/nfse/9771901.pdf',
    ]);
    nfseLinha(98, '9771902', 'emitida', '2026-10-06 10:00:00', ['xml_retorno' => '{"erro":"sem nota no retorno"}']);
    nfseLinha(99, '9771903', 'emitida', '2026-10-07 10:00:00', ['xml_retorno' => '<NFSe><vizinha/></NFSe>']);

    $user = \App\User::factory()->create(['business_id' => 98]);
    if ($comPermissao) {
        $user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('nfse.view', 'web'));
    }
    test()->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);

    return collect(['9771901', '9771902', '9771903'])
        ->mapWithKeys(fn ($n) => [$n => (int) DB::table('nfse_emissoes')->where('numero', $n)->value('id')])
        ->all();
}

function nfseLinhasPorNumero(): array
{
    $m = new ReflectionMethod(Modules\Fiscal\Http\Controllers\NfseCockpitController::class, 'buildRowsPayload');
    $m->setAccessible(true);
    $payload = $m->invoke(new Modules\Fiscal\Http\Controllers\NfseCockpitController(), ['search' => '', 'status' => 'todas', 'mes' => '2026-10']);

    return collect($payload['data'])->keyBy(fn ($r) => (string) $r['num'])->all();
}

it('UC-FNFSE-16 · a linha oferece XML e PDF só quando a nota os tem e a pessoa pode abrir', function () {
    $ids = nfseAcoesSemear(true);
    $linhas = nfseLinhasPorNumero();

    expect($linhas['9771901']['xmlUrl'])->toBe(route('nfse.xml', $ids['9771901']));
    expect($linhas['9771901']['pdfUrl'])->toBe(route('nfse.pdf', $ids['9771901']));
    expect($linhas['9771902']['xmlUrl'])->toBeNull();   // corpo JSON da resposta não é o XML da nota
    expect($linhas['9771902']['pdfUrl'])->toBeNull();   // provedor não devolveu PDF
    expect($linhas)->not->toHaveKey('9771903');         // a da vizinha nem aparece
});

it('UC-FNFSE-16 · sem nfse.view a linha não oferece XML nem PDF', function () {
    nfseAcoesSemear(false);
    $linhas = nfseLinhasPorNumero();

    expect($linhas['9771901']['xmlUrl'])->toBeNull();
    expect($linhas['9771901']['pdfUrl'])->toBeNull();
});

it('UC-FNFSE-17 · o XML baixa só a nota da empresa, e só quando é o XML da nota', function () {
    $ids = nfseAcoesSemear(true);

    $ok = $this->get('/nfse/' . $ids['9771901'] . '/xml');
    $ok->assertStatus(200);
    expect($ok->headers->get('Content-Disposition'))->toContain('attachment; filename="nfse-9771901.xml"');
    expect($ok->getContent())->toContain('<nNFSe>9771901</nNFSe>');

    $this->get('/nfse/' . $ids['9771902'] . '/xml')->assertStatus(404);   // retorno JSON
    $this->get('/nfse/' . $ids['9771903'] . '/xml')->assertStatus(404);   // nota da vizinha
});

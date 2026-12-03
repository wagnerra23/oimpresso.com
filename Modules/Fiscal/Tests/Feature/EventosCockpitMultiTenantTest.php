<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Models\NfeEvento;

uses(Tests\TestCase::class);

/**
 * PR #2 Wave Eventos Fiscal — isolation Tier 0 + mapeamento de tipos canônicos SEFAZ.
 *
 * NfeEvento = append-only log (UPDATED_AT = null). HasBusinessScope ADR 0093.
 *
 * ⚠️ 2026-07-17 — o guard de isolamento passava VÁCUO (falso-verde). Setava
 * session sem actingAs, então ScopeByBusiness no-opava (early-return
 * `! auth()->check()`, ScopeByBusiness.php:26) e a contagem cross-tenant dava 0
 * por AUSÊNCIA de dado (nfe_eventos vazia), NÃO por filtro. Fix (espelha
 * Modules/NfeBrasil/Tests/Feature/NfeBrasilMultiTenantIsolationTest): actingAs(user
 * biz=98) + CRIA uma linha biz=99 real (bypass do scope) pra o scope ter o que
 * excluir, MAIS um controle positivo biz=98 (garante que o filtro é por-tenant, não
 * "esconde tudo"). ADR 0093 (multi-tenant Tier 0) + ADR 0358 (tenant 98).
 *
 * @covers-us US-FISCAL-007
 * (ADR 0273/0303 — este arquivo esta na allowlist da lane que emite JUnit,
 *  entao o "verde" declarado aqui e alcancavel; ver SDD Fiscal §8.1.)
 */

const EVENTOS_BIZ_TENANT   = 98;
const EVENTOS_BIZ_FICTICIO = 99; // nfe_eventos→nfe_emissoes (SEM FK a business) ⇒ biz fictício OK
const EVENTOS_TAG_TEST     = 'FISCAL-EVENTOS-ISO-TEST';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: NfeEvento requer schema MySQL (ADR 0101)');
    }
    if (! Schema::hasTable('nfe_eventos') || ! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('nfe_eventos/nfe_emissoes table missing');
    }

    // O global scope ScopeByBusiness só filtra com usuário AUTENTICADO — faz early-return
    // em `! auth()->check()` (ScopeByBusiness.php:26) e lê a business ativa de
    // session('user.business_id') (NÃO 'business.id'). Sem actingAs o scope no-opa e o
    // guard de isolamento passa vácuo. Autenticamos um usuário do biz=98 (semeado pelo
    // pest-mysql-setup; sem role → não é superadmin). ADR 0093.
    $this->actingAs(\App\User::where('business_id', EVENTOS_BIZ_TENANT)->firstOrFail());
});

afterEach(function () {
    // Cleanup defensivo — só os registros marcados pelo teste (tag específica),
    // em qualquer business (biz=98 do controle positivo + biz=99 cross-tenant).
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    if (! Schema::hasTable('nfe_eventos') || ! Schema::hasTable('nfe_emissoes')) {
        return;
    }
    try {
        // Evento primeiro (FK ON DELETE CASCADE cobriria, mas explícito é seguro).
        DB::table('nfe_eventos')
            ->where('justificativa', 'like', '%' . EVENTOS_TAG_TEST . '%')
            ->delete();
        DB::table('nfe_emissoes')
            ->whereJsonContains('metadata->tag', EVENTOS_TAG_TEST)
            ->delete();
        if (Schema::hasTable('nfe_inutilizacoes')) {
            DB::table('nfe_inutilizacoes')
                ->where('justificativa', 'like', '%' . EVENTOS_TAG_TEST . '%')
                ->delete();
        }
    } catch (\Throwable) {
        // Cleanup best-effort; falha aqui não invalida assertions.
    }
});

it('UC-FEVT-03 · mapa de TIPOS cobre os 7 códigos SEFAZ canônicos esperados pelo cockpit', function () {
    $tipos = \Modules\Fiscal\Http\Controllers\EventosController::TIPOS;

    expect($tipos)
        ->toHaveKeys(['110110', '110111', '110140', '210200', '210210', '210220', '210240'])
        ->and($tipos['110110']['kind'])->toBe('cce')
        ->and($tipos['110111']['kind'])->toBe('cancel')
        ->and($tipos['110140']['kind'])->toBe('epec')
        ->and($tipos['210200']['kind'])->toBe('manifest');
});

it('UC-FEVT-01 · NfeEvento HasBusinessScope esconde cross-tenant — listagem timeline scoped', function () {
    // Emissão pai + evento CROSS-TENANT (biz=99). nfe_emissoes NÃO tem FK a business ⇒
    // biz fictício OK. numero randômico evita colisão do UNIQUE (business_id,modelo,serie,numero).
    $emissaoCross = DB::table('nfe_emissoes')->insertGetId([
        'business_id' => EVENTOS_BIZ_FICTICIO,
        'modelo'      => '55',
        'serie'       => '9',
        'numero'      => random_int(900000, 999999),
        'status'      => 'autorizada',
        'valor_total' => 10.00,
        'metadata'    => json_encode(['tag' => EVENTOS_TAG_TEST]),
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    $eventoCross = DB::table('nfe_eventos')->insertGetId([
        'business_id'   => EVENTOS_BIZ_FICTICIO,
        'emissao_id'    => $emissaoCross,
        'tipo'          => '110111', // cancelamento
        'justificativa' => 'cross-tenant ' . EVENTOS_TAG_TEST,
        'status'        => 'autorizado',
        'created_at'    => now(),
    ]);

    // Emissão pai + evento do PRÓPRIO tenant (biz=98) — controle positivo.
    $emissaoOwn = DB::table('nfe_emissoes')->insertGetId([
        'business_id' => EVENTOS_BIZ_TENANT,
        'modelo'      => '55',
        'serie'       => '9',
        'numero'      => random_int(800000, 899999),
        'status'      => 'autorizada',
        'valor_total' => 20.00,
        'metadata'    => json_encode(['tag' => EVENTOS_TAG_TEST]),
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    $eventoOwn = DB::table('nfe_eventos')->insertGetId([
        'business_id'   => EVENTOS_BIZ_TENANT,
        'emissao_id'    => $emissaoOwn,
        'tipo'          => '110111',
        'justificativa' => 'own-tenant ' . EVENTOS_TAG_TEST,
        'status'        => 'autorizado',
        'created_at'    => now(),
    ]);

    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    // (1) A timeline scoped de biz=98 NÃO enxerga o evento biz=99.
    expect(NfeEvento::where('id', $eventoCross)->first())->toBeNull();

    // (2) Mas o registro EXISTE (bypass do scope) — sem isso o passo (1) seria vácuo
    //     (0 por ausência de dado, não por filtro).
    $real = NfeEvento::withoutGlobalScopes()->where('id', $eventoCross)->first(); // SUPERADMIN: provar existência cross-tenant
    expect($real)->not->toBeNull();
    expect((int) $real->business_id)->toBe(EVENTOS_BIZ_FICTICIO);

    // (3) Controle positivo: o evento do PRÓPRIO tenant (biz=98) É visível sob o scope —
    //     prova que o filtro é por-tenant e não "esconde tudo" (over-scoping).
    expect(NfeEvento::where('id', $eventoOwn)->first())->not->toBeNull();
});

it('UC-FEVT-02 · NfeEvento é append-only (UPDATED_AT = null) — eventos não devem ser editados', function () {
    expect(NfeEvento::UPDATED_AT)->toBeNull();
});

/**
 * Onda 7 — export CSV da timeline.
 *
 * Os dois UC abaixo moram NESTE arquivo, e não num `EventosExportCsvTest.php`
 * novo, por uma razão medida: a allowlist da lane required
 * (`.github/workflows/nfebrasil-pest.yml:245-284`) lista os testes UM A UM. Um
 * arquivo novo não seria executado, e o UC nasceria mudo — verde por
 * NÃO-EXECUÇÃO. Este arquivo já está na allowlist e já é o dono do tema
 * "Eventos + isolamento".
 */

/**
 * biz=98 com `fiscal.access` — o `beforeEach` autentica um user SEM permissão.
 *
 * `findOrCreate` em vez de `givePermissionTo` direto: os testes fiscais vizinhos
 * assumem que a permission já foi semeada, e aqui isso seria uma dependência
 * silenciosa de ambiente — se `fiscal.access` não existisse na base da lane, o
 * Spatie lançaria `PermissionDoesNotExist` e o UC morreria por erro de setup, não
 * por regressão. É idempotente: reusa a permission quando ela já existe.
 */
function eventosUserComAcessoFiscal(): \App\User
{
    $u = \App\User::factory()->create(['business_id' => EVENTOS_BIZ_TENANT]);
    // `fiscal.nfe.view` desde o lote 1.3 (2026-11-05): é o gate da timeline e do export.
    $u->givePermissionTo(
        \Spatie\Permission\Models\Permission::findOrCreate('fiscal.access', 'web'),
        \Spatie\Permission\Models\Permission::findOrCreate('fiscal.nfe.view', 'web')
    );

    return $u;
}

/** Cria emissão + evento de um business, sem passar pelo global scope. */
function eventosSemearEvento(int $businessId, string $tipo, string $marcador): int
{
    $emissaoId = DB::table('nfe_emissoes')->insertGetId([
        'business_id' => $businessId,
        'modelo'      => '55',
        'serie'       => '9',
        'numero'      => random_int(700000, 799999),
        'status'      => 'autorizada',
        'valor_total' => 30.00,
        'metadata'    => json_encode(['tag' => EVENTOS_TAG_TEST]),
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    return DB::table('nfe_eventos')->insertGetId([
        'business_id'   => $businessId,
        'emissao_id'    => $emissaoId,
        'tipo'          => $tipo,
        'justificativa' => $marcador . ' ' . EVENTOS_TAG_TEST,
        'status'        => 'autorizado',
        'cstat_evento'  => '135',
        'created_at'    => now(),
    ]);
}

it('UC-FEVT-05 · o CSV exportado nunca traz evento de outro business', function () {
    eventosSemearEvento(EVENTOS_BIZ_FICTICIO, '110111', 'VAZAMENTO-CROSS-TENANT');
    eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'LINHA-DO-PROPRIO-TENANT');

    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $response = $this->get('/fiscal/eventos/export?kind=todos&dias=30');
    $response->assertOk();

    $csv = $response->streamedContent();

    // (1) O arquivo abre no Excel pt-BR: BOM UTF-8 + separador `;`.
    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF");
    expect((string) $response->headers->get('Content-Type'))->toContain('text/csv');
    expect($csv)->toContain('Quando;Tipo;Sequência;Documento;Justificativa;Autor;cstat');

    // (2) Controle positivo — a linha do PRÓPRIO tenant ESTÁ no arquivo. Sem ele,
    //     o passo (3) passaria vácuo (ausência por CSV vazio, não por filtro).
    expect($csv)->toContain('LINHA-DO-PROPRIO-TENANT');

    // (3) Tier 0 — a linha do biz=99 NÃO está no arquivo.
    expect($csv)->not->toContain('VAZAMENTO-CROSS-TENANT');
});

it('UC-FEVT-06 · o CSV respeita o filtro de tipo ativo — exporta o recorte, não a timeline inteira', function () {
    eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'EVENTO-DE-CANCELAMENTO');
    eventosSemearEvento(EVENTOS_BIZ_TENANT, '110110', 'EVENTO-DE-CARTA-CORRECAO');

    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $csv = $this->get('/fiscal/eventos/export?kind=cancel&dias=30')->assertOk()->streamedContent();

    // Filtrou cancelamento: leva cancelamento, não leva carta de correção.
    expect($csv)->toContain('EVENTO-DE-CANCELAMENTO');
    expect($csv)->not->toContain('EVENTO-DE-CARTA-CORRECAO');

    // Controle do filtro oposto — prova que o recorte é POR TIPO e não
    // "esconde tudo menos o primeiro".
    $csvCce = $this->get('/fiscal/eventos/export?kind=cce&dias=30')->assertOk()->streamedContent();
    expect($csvCce)->toContain('EVENTO-DE-CARTA-CORRECAO');
    expect($csvCce)->not->toContain('EVENTO-DE-CANCELAMENTO');
});

it('UC-FEVT-07 · a janela do CSV é clampada nas opções da tela — `?dias` arbitrário não vira varredura', function () {
    $controller = new \Modules\Fiscal\Http\Controllers\EventosController();
    $parseDias = (new ReflectionClass($controller))->getMethod('parseDias');
    $parseDias->setAccessible(true);

    // As três janelas que a UI oferece passam intactas.
    expect($parseDias->invoke($controller, '7'))->toBe(7)
        ->and($parseDias->invoke($controller, '30'))->toBe(30)
        ->and($parseDias->invoke($controller, '90'))->toBe(90);

    // Qualquer outra coisa cai no default — `?dias=99999` não varre a tabela.
    expect($parseDias->invoke($controller, '99999'))->toBe(30)
        ->and($parseDias->invoke($controller, '-1'))->toBe(30)
        ->and($parseDias->invoke($controller, 'abc'))->toBe(30)
        ->and($parseDias->invoke($controller, null))->toBe(30);
});

/** O que a tela recebe em `rows`, para um filtro. */
function eventosRows(string $kind, int $dias): array
{
    $controller = new \Modules\Fiscal\Http\Controllers\EventosController();

    return (fn () => $this->buildRowsPayload(['kind' => $kind, 'dias' => $dias]))->call($controller)['data'];
}

it('UC-FEVT-09 · a justificativa exibida é cortada em 200 caracteres', function () {
    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $id = eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'CORTE-INICIO ' . str_repeat('x', 250) . ' CAUDA-QUE-NAO-APARECE');

    $linha = collect(eventosRows('todos', 30))->firstWhere('id', $id);

    expect($linha)->not->toBeNull('o evento do fixture não voltou')
        ->and(mb_strlen($linha['justificativa']))->toBe(200)
        ->and($linha['justificativa'])->toStartWith('CORTE-INICIO')
        ->and(str_contains($linha['justificativa'], 'CAUDA-QUE-NAO-APARECE'))->toBeFalse();
});

it('UC-FEVT-10 · filtro por categoria e por janela de 7, 30 ou 90 dias, com 30 de padrão', function () {
    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $hoje = eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'CANCEL-HOJE');
    $antigo = eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'CANCEL-40-DIAS');
    DB::table('nfe_eventos')->where('id', $antigo)->update(['created_at' => now()->subDays(40)]);
    $cce = eventosSemearEvento(EVENTOS_BIZ_TENANT, '110110', 'CCE-HOJE');

    $ids = fn (string $kind, int $dias) => collect(eventosRows($kind, $dias))->pluck('id')->all();

    expect($ids('todos', 30))->toContain($hoje)->toContain($cce)->not->toContain($antigo)
        ->and($ids('todos', 90))->toContain($antigo)
        ->and($ids('cancel', 90))->toContain($hoje)->toContain($antigo)->not->toContain($cce)
        ->and($ids('cce', 90))->toContain($cce)->not->toContain($hoje);

    // Sem `?dias`, a tela abre em 30.
    $this->get('/fiscal/eventos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Fiscal/Eventos')->where('filters.dias', 30));
});

it('UC-FEVT-11 · a nota de origem vem junto numa consulta só, não uma por evento', function () {
    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $ids = [
        eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'ORIGEM-A'),
        eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'ORIGEM-B'),
        eventosSemearEvento(EVENTOS_BIZ_TENANT, '110110', 'ORIGEM-C'),
    ];

    DB::flushQueryLog();
    DB::enableQueryLog();
    $rows = collect(eventosRows('todos', 30));
    $consultas = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $minhas = $rows->whereIn('id', $ids);
    expect($minhas)->toHaveCount(3);
    foreach ($minhas as $r) {
        expect($r['emissao'])->not->toBeNull('a nota de origem não veio junto');
    }
    expect($consultas->filter(fn ($q) => str_contains($q, 'nfe_emissoes'))->count())->toBe(1);
});

/** Cria uma faixa inutilizada de um business, sem passar pelo global scope. */
function eventosSemearFaixa(int $businessId, int $de, int $ate, string $marcador): int
{
    return DB::table('nfe_inutilizacoes')->insertGetId([
        'business_id'   => $businessId,
        'modelo'        => '55',
        'serie'         => '9',
        'numero_de'     => $de,
        'numero_ate'    => $ate,
        'justificativa' => $marcador . ' ' . EVENTOS_TAG_TEST,
        'status'        => 'autorizado',
        'cstat'         => '102',
        'created_at'    => now(),
        'updated_at'    => now(),
    ]);
}

/** Contagens que a tela recebe, para um filtro. */
function eventosCounts(string $kind, int $dias): array
{
    $controller = new \Modules\Fiscal\Http\Controllers\EventosController();

    return (fn () => $this->computeCounts(['kind' => $kind, 'dias' => $dias]))->call($controller);
}

it('UC-FEVT-12 · a faixa inutilizada aparece na timeline e no chip Inutilização, só da própria empresa', function () {
    if (! Schema::hasTable('nfe_inutilizacoes')) {
        $this->markTestSkipped('nfe_inutilizacoes ausente — rode as migrations do NfeBrasil');
    }
    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $antes = eventosCounts('todos', 30);

    $propria = eventosSemearFaixa(EVENTOS_BIZ_TENANT, 981201, 981202, 'FAIXA-PROPRIA');
    $vizinha = eventosSemearFaixa(EVENTOS_BIZ_FICTICIO, 991201, 991203, 'FAIXA-VIZINHA');
    $evento  = eventosSemearEvento(EVENTOS_BIZ_TENANT, '110111', 'EVENTO-AO-LADO');

    // A vizinha existe de fato — sem isto a ausência dela abaixo seria vácuo.
    expect(DB::table('nfe_inutilizacoes')->where('id', $vizinha)->value('business_id'))->toBe(EVENTOS_BIZ_FICTICIO);

    $ids = fn (string $kind) => collect(eventosRows($kind, 30))->pluck('id')->all();

    expect($ids('inutilizacao'))->toContain('inut-' . $propria)->not->toContain('inut-' . $vizinha)->not->toContain($evento)
        ->and($ids('todos'))->toContain('inut-' . $propria)->toContain($evento)->not->toContain('inut-' . $vizinha)
        ->and($ids('cancel'))->toContain($evento)->not->toContain('inut-' . $propria);

    $linha = collect(eventosRows('inutilizacao', 30))->firstWhere('id', 'inut-' . $propria);
    expect($linha['kind'])->toBe('inutilizacao')
        ->and($linha['cstatEvento'])->toBe(102)
        ->and($linha['emissao'])->toBeNull()
        ->and($linha['faixa'])->toBe(['modelo' => 55, 'serie' => '9', 'de' => 981201, 'ate' => 981202]);

    // Contagem: +1 no chip e no total pela faixa própria; a vizinha não conta.
    $depois = eventosCounts('todos', 30);
    expect($depois['inutilizacao'] - $antes['inutilizacao'])->toBe(1)
        ->and($depois['total'] - $antes['total'])->toBe(2); // faixa + evento
});

it('UC-FEVT-12 · o CSV leva a faixa inutilizada da própria empresa e nunca a da vizinha', function () {
    if (! Schema::hasTable('nfe_inutilizacoes')) {
        $this->markTestSkipped('nfe_inutilizacoes ausente — rode as migrations do NfeBrasil');
    }
    eventosSemearFaixa(EVENTOS_BIZ_TENANT, 981301, 981305, 'CSV-FAIXA-PROPRIA');
    eventosSemearFaixa(EVENTOS_BIZ_FICTICIO, 991301, 991301, 'CSV-FAIXA-VIZINHA');
    eventosSemearEvento(EVENTOS_BIZ_TENANT, '110110', 'CSV-CCE-AO-LADO');

    $this->actingAs(eventosUserComAcessoFiscal());
    session(['business.id' => EVENTOS_BIZ_TENANT, 'user.business_id' => EVENTOS_BIZ_TENANT]);

    $csv = $this->get('/fiscal/eventos/export?kind=inutilizacao&dias=30')->assertOk()->streamedContent();
    expect($csv)->toContain('CSV-FAIXA-PROPRIA')
        ->and($csv)->toContain('NF-e série 9 · 981301 a 981305')
        ->and($csv)->not->toContain('CSV-FAIXA-VIZINHA')
        ->and($csv)->not->toContain('CSV-CCE-AO-LADO');

    $csvCce = $this->get('/fiscal/eventos/export?kind=cce&dias=30')->assertOk()->streamedContent();
    expect($csvCce)->toContain('CSV-CCE-AO-LADO')
        ->and($csvCce)->not->toContain('CSV-FAIXA-PROPRIA');
});

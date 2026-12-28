<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\CacheSemantico;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\MemoriaGabarito;
use Modules\Jana\Entities\MemoriaMetrica;
use Modules\Jana\Services\Cache\SemanticCacheService;
use Modules\Jana\Services\Memoria\ProfileDistiller;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento entre empresas (ADR 0093 + ADR 0358) das tabelas da Jana que tinham `business_id` e
 * nenhum teste de comportamento 98×99. Auditoria Jana 2026-12-22, lote L3 (eixo de testes, §5):
 *   jana_cache_semantico · jana_memoria_gabarito · jana_memoria_metricas · jana_business_profile
 *
 * Cada caso grava uma linha no 98 e outra no 99 e lê como o 98. O braço do 99 aparecer é a falha;
 * o braço do 98 aparecer é o controle (sem ele, "não vi o 99" passaria com a leitura quebrada).
 *
 * `jana_negative_cache` fica de fora: a tabela existe, mas o NegativeCacheService guarda em
 * Cache (chave com business_id), não nela. Não há leitura dela para testar.
 *
 * Sem RefreshDatabase/migrate:fresh: roda na lane jana-pest sobre o banco compartilhado e limpa
 * por rollback (DatabaseTransactions). TENANT: 98, adversário 99. NUNCA biz=4, NUNCA biz=1.
 */

function isoTenants(): array
{
    if (DB::getDriverName() !== 'mysql') {
        test()->markTestSkipped('Precisa do schema MySQL (business/users e tabelas jana_*).');
    }

    try {
        $b98 = test()->seededTenant();
        $b99 = test()->seededSupportClientTenant();
    } catch (\Throwable $e) {
        test()->markTestSkipped('Tenants 98/99 indisponíveis: '.$e->getMessage());
    }

    $u98 = User::factory()->create(['business_id' => $b98->id]);
    $u99 = User::factory()->create(['business_id' => $b99->id]);

    return [$b98, $b99, $u98, $u99];
}

/** Loga como o usuário do 98, com a sessão da empresa dele (o que o escopo global lê). */
function isoComo98(User $u98): void
{
    isoComo($u98);
}

function isoComo(User $u): void
{
    test()->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id]);
}

function isoCache(int $businessId, int $userId, string $marca): int
{
    return (int) DB::table('jana_cache_semantico')->insertGetId([
        'cache_key' => hash('sha256', $marca.uniqid('', true)),
        'business_id' => $businessId,
        'user_id' => $userId,
        'query_original' => $marca,
        'query_normalizada' => $marca,
        'resposta' => 'resposta '.$marca,
        'expira_em' => now()->addHour(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('jana_cache_semantico: o escopo global do 98 não mostra a linha do 99', function () {
    [$b98, $b99, $u98] = isoTenants();
    $marca = 'iso-cache-'.uniqid();
    $id98 = isoCache($b98->id, $u98->id, $marca);
    $id99 = isoCache($b99->id, $u98->id, $marca);
    isoComo98($u98);

    $ids = CacheSemantico::query()->whereIn('id', [$id98, $id99])->pluck('id')->all();

    expect($ids)->toContain($id98)->not->toContain($id99);
});

it('jana_cache_semantico: a busca do cache do 98 não devolve a resposta guardada pelo 99', function () {
    [$b98, $b99, $u98, $u99] = isoTenants();
    $svc = app(SemanticCacheService::class);
    $mensagem = 'qual o faturamento de teste '.uniqid();

    $conv99 = (new Conversa())->forceFill(['business_id' => $b99->id, 'user_id' => $u98->id]);
    $conv98 = (new Conversa())->forceFill(['business_id' => $b98->id, 'user_id' => $u98->id]);
    isoComo($u99);
    $svc->gravar($conv99, $mensagem, 'resposta do 99');

    isoComo($u98);
    expect($svc->buscar($conv98, $mensagem))->toBeNull();

    // controle: a mesma busca feita pelo 99 acha a resposta (a busca funciona; o 98 é que não a vê)
    isoComo($u99);
    expect($svc->buscar($conv99, $mensagem)?->resposta)->toBe('resposta do 99');
});

it('jana_cache_semantico: invalidar o cache do 98 não expira o do 99', function () {
    [$b98, $b99, $u98] = isoTenants();
    $marca = 'iso-inval-'.uniqid();
    $id98 = isoCache($b98->id, $u98->id, $marca);
    $id99 = isoCache($b99->id, $u98->id, $marca);
    isoComo98($u98);

    app(SemanticCacheService::class)->invalidarPorBusiness($b98->id);

    $expira = DB::table('jana_cache_semantico')->whereIn('id', [$id98, $id99])->pluck('expira_em', 'id');
    expect(now()->lt($expira[$id99]))->toBeTrue('o cache do 99 foi expirado pela invalidação do 98')
        ->and(now()->gte($expira[$id98]))->toBeTrue('o cache do 98 não foi expirado (controle)');
});

it('jana_memoria_gabarito: o 98 vê o próprio gabarito e o da plataforma, nunca o do 99', function () {
    [$b98, $b99, $u98] = isoTenants();
    $marca = 'iso-gab-'.uniqid();
    $ins = fn (?int $biz) => (int) DB::table('jana_memoria_gabarito')->insertGetId([
        'business_id' => $biz,
        'categoria' => 'teste',
        'pergunta' => "{$marca} ".($biz ?? 'plataforma'),
        'memoria_esperada_keys' => json_encode(['x']),
        'ativo' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $id98 = $ins($b98->id);
    $id99 = $ins($b99->id);
    $idPlat = $ins(null);
    isoComo98($u98);

    $escopo = MemoriaGabarito::query()->whereIn('id', [$id98, $id99, $idPlat])->pluck('id')->all();
    expect($escopo)->toContain($id98)->not->toContain($id99);

    $doBusiness = MemoriaGabarito::query()->withoutGlobalScopes()
        ->doBusiness($b98->id)->whereIn('id', [$id98, $id99, $idPlat])->pluck('id')->all();
    expect($doBusiness)->toContain($id98)->toContain($idPlat)->not->toContain($id99);
});

it('jana_memoria_metricas: o escopo do 98 e o filtro por empresa não trazem a métrica do 99', function () {
    [$b98, $b99, $u98] = isoTenants();
    $dia = '2001-01-15';
    $ins = fn (int $biz) => (int) DB::table('jana_memoria_metricas')->insertGetId([
        'apurado_em' => $dia,
        'business_id' => $biz,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $id98 = $ins($b98->id);
    $id99 = $ins($b99->id);
    isoComo98($u98);

    $escopo = MemoriaMetrica::query()->whereIn('id', [$id98, $id99])->pluck('id')->all();
    expect($escopo)->toContain($id98)->not->toContain($id99);

    $filtro = MemoriaMetrica::query()->withoutGlobalScopes()
        ->doBusinessOuPlataforma($b98->id)->whereIn('id', [$id98, $id99])->pluck('id')->all();
    expect($filtro)->toBe([$id98]);
});

it('jana_business_profile: o perfil lido para o 98 é o do 98, não o do 99', function () {
    [$b98, $b99] = isoTenants();
    foreach ([$b98->id, $b99->id] as $biz) {
        Cache::forget("copiloto:profile:{$biz}");
        DB::table('jana_business_profile')->updateOrInsert(
            ['business_id' => $biz],
            ['profile_text' => "perfil de teste da empresa {$biz}", 'created_at' => now(), 'updated_at' => now()],
        );
    }

    $perfil = app(ProfileDistiller::class)->obter($b98->id);

    expect($perfil)->toBe("perfil de teste da empresa {$b98->id}");
});

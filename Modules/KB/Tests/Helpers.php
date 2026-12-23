<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Pest.php — Module KB
|--------------------------------------------------------------------------
|
| Contrato: memory/requisitos/KB/SCHEMA-DB-V1.md
| Tier 0 IRREVOGÁVEL: tests biz=1 OR biz=99 — NUNCA biz=4 (ROTA LIVRE prod)
| ADR 0093 multi-tenant + ADR 0101 biz=1 em tests.
|
| Estratégia de schema:
|   - SQLite in-memory (phpunit.xml DB_CONNECTION=sqlite, DB_DATABASE=:memory:)
|   - Dependências externas (business, users, mcp_memory_documents) montadas
|     inline como tabelas mínimas — só o necessário pra FKs e queries.
|   - Migrations KB de Modules/KB/Database/Migrations/* são carregadas via
|     require/up() — TODO[CL]: Agent A pode criar Schema::createKb() helper
|     se preferir bootstrap mais limpo.
|
| Helpers expostos:
|   - kbBootstrapSchema()  → cria deps externas + roda migrations KB
|   - kbTeardownSchema()   → dropIfExists em ordem reversa
|   - kbActAsUser($bizId, $userId=42, array $permissions=[])  → autentica + session()
|   - kbCreateBusinessRow($bizId)
|   - kbCreateMcpDoc($bizId, $type='adr', array $overrides=[])
|
| Carregado via composer autoload-dev.files (Pest discovery não sobe acima
| do testsuite root no phpunit.xml — `Modules/KB/Tests/Feature` + `/Unit`).
| `uses(...)->in(__DIR__)` foi movido pra Pest.php dentro de cada subdir.
*/

/**
 * Cria as tabelas mínimas necessárias pros tests do KB.
 *
 * Inclui:
 *   - business           (FK target de todas kb_*.business_id)
 *   - users              (FK target de author_user_id e kb_favorites)
 *   - mcp_memory_documents (FK target de kb_nodes.source_doc_id)
 *   - permissions/roles/model_has_* (Spatie — pra middleware can:kb.*)
 *   - kb_* (carregadas via Modules/KB/Database/Migrations/2026_05_15_1000*.php)
 *
 * Idempotente — chama Schema::dropIfExists antes pra suportar reuso entre tests.
 *
 * MySQL-safe (era-sqlite floor fix 2026-06-13): em sqlite :memory: a DB nasce
 * vazia por processo, então dropar/criar tabelas CORE COMPARTILHADAS (business,
 * users, mcp_memory_documents, permissions/roles/model_has_*) era benigno. Na
 * full-suite contra MySQL PERSISTENTE (nightly CT 100) esses drops DESTROEM o
 * schema real compartilhado e estouram "Base table not found" em centenas de
 * testes alheios. Regra: tabela CORE (sem prefixo de módulo) NUNCA é dropada;
 * o create vira condicional via Schema::hasTable() → no-op no MySQL já-migrado,
 * cria no sqlite fresco. Tabelas kb_* (módulo-prefixadas) seguem drop+create
 * idempotente — não são compartilhadas. Ver ADR 0093 + ADR 0101.
 */
function kbBootstrapSchema(): void
{
    // kb_* (módulo-prefixadas, NÃO compartilhadas): drop+create idempotente OK.
    //
    // FK-cycle fix (2026-07-20): os drops rodam com FK checks DESLIGADOS porque
    // kb_decision_tree_steps participa de dois laços que NENHUMA ordem de drop
    // resolve — (1) FK AUTO-referencial (yes_next_step_id/no_next_step_id →
    // kb_decision_tree_steps.id) e (2) ciclo com kb_decision_trees
    // (steps.tree_id → trees.id  ×  trees.root_step_id → steps.id via
    // fk_kb_dt_root_step, ALTER delayed na migration 100008). No MySQL real
    // (CT 100 oimpresso-staging) dropar o "pai" estoura 1451/3730 "Cannot delete
    // parent row"; em sqlite o FK enforcement é frouxo, então passava
    // despercebido no CI. withoutForeignKeyConstraints restaura o check no fim
    // (try/finally) mesmo em erro. Só afeta os drops kb_* — CORE nunca é dropada.
    Schema::withoutForeignKeyConstraints(function () {
        Schema::dropIfExists('kb_health_history');
        Schema::dropIfExists('kb_bridge_state');
        Schema::dropIfExists('kb_comments');
        Schema::dropIfExists('kb_favorites');
        Schema::dropIfExists('kb_node_versions');
        Schema::dropIfExists('kb_decision_tree_steps');
        Schema::dropIfExists('kb_decision_trees');
        Schema::dropIfExists('kb_path_steps');
        Schema::dropIfExists('kb_paths');
        Schema::dropIfExists('kb_edges');
        Schema::dropIfExists('kb_nodes');
        Schema::dropIfExists('kb_subcategories');
        Schema::dropIfExists('kb_categories');
    });

    // Externals CORE COMPARTILHADAS — NUNCA dropar. Create só condicional:
    // sqlite fresco cria; MySQL persistente (já migrado) vira no-op.
    if (! Schema::hasTable('business')) {
        Schema::create('business', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name', 200)->nullable();
            $t->timestamps();
        });
    }

    if (! Schema::hasTable('users')) {
        Schema::create('users', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('username')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->integer('business_id')->unsigned()->nullable();
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });
    }

    if (! Schema::hasTable('mcp_memory_documents')) {
        Schema::create('mcp_memory_documents', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->integer('business_id')->unsigned()->nullable();
            $t->string('type', 40)->nullable();
            $t->string('slug', 180)->nullable();
            $t->string('title', 255)->nullable();
            $t->longText('content_md')->nullable();
            $t->json('metadata')->nullable();
            $t->string('git_sha', 64)->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
    }

    // Limpeza cirúrgica dos docs de TESTE em mcp_memory_documents (CORE COMPARTILHADA,
    // NÃO dropada). kbCreateMcpDoc carimba git_sha = str_repeat('a',40) (sha sintético —
    // NENHUM doc real tem 40 chars idênticos), então deletar só esses remove APENAS o que
    // testes criaram e NUNCA toca dados reais do staging (CT 100). Roda no bootstrap
    // (beforeEach) pra zerar rows STALE deixadas por runs antigas ANTES do insert deste run
    // → evita 1062 no unique de slug (ex: 'biz1-adr' re-inserido) e acumulação within-run.
    // Ver ADR 0093 (multi-tenant) + ADR 0101 (biz=1/biz=99). Casa com o teardown simétrico.
    if (Schema::hasTable('mcp_memory_documents')) {
        \DB::table('mcp_memory_documents')->where('git_sha', str_repeat('a', 40))->delete();
    }

    // Spatie tables CORE COMPARTILHADAS (pra middleware can:* nos Controllers).
    foreach (['permissions', 'roles'] as $tbl) {
        if (! Schema::hasTable($tbl)) {
            Schema::create($tbl, function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('name');
                $t->string('guard_name');
                $t->unsignedInteger('business_id')->nullable();
                $t->timestamps();
                $t->unique(['name', 'guard_name']);
            });
        }
    }
    if (! Schema::hasTable('model_has_roles')) {
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['role_id', 'model_id', 'model_type'], 'mhr_pk');
        });
    }
    if (! Schema::hasTable('model_has_permissions')) {
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type'], 'mhp_pk');
        });
    }
    if (! Schema::hasTable('role_has_permissions')) {
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
            $t->primary(['permission_id', 'role_id']);
        });
    }

    // Roda TODAS as migrations KB em ordem (as 12 de criação 2026_05_15_1000*
    // + ALTERs posteriores, ex: code_drift_state 2026_07_23). Todas são
    // idempotentes (guard hasTable/hasColumn), então re-run é seguro. O glob
    // largo evita editar este helper a cada migration nova.
    $kbMigrationDir = realpath(__DIR__ . '/../Database/Migrations');
    if ($kbMigrationDir === false) {
        throw new \RuntimeException('Modules/KB/Database/Migrations não encontrado — Agent A já criou? cwd='.getcwd());
    }
    $files = glob($kbMigrationDir . '/2026_*.php') ?: [];
    sort($files);
    foreach ($files as $f) {
        (require $f)->up();
    }
}

/**
 * Drop em ordem reversa pra respeitar FKs.
 *
 * MySQL-safe (era-sqlite floor fix 2026-06-13): só dropa tabelas kb_*
 * (módulo-prefixadas, não compartilhadas). As CORE COMPARTILHADAS
 * (mcp_memory_documents, users, business, permissions/roles/model_has_*)
 * NÃO são dropadas — em MySQL persistente isso destruía o schema real
 * compartilhado e quebrava centenas de testes alheios. Ver ADR 0093 + 0101.
 */
function kbTeardownSchema(): void
{
    // FK-cycle fix (2026-07-20): drops com FK checks desligados — mesmo motivo
    // de kbBootstrapSchema (ciclo kb_decision_trees ↔ kb_decision_tree_steps +
    // self-FK). Ver comentário lá. Restaura o check no fim (try/finally).
    Schema::withoutForeignKeyConstraints(function () {
        foreach (['kb_health_history', 'kb_bridge_state', 'kb_comments', 'kb_favorites', 'kb_node_versions',
                  'kb_decision_tree_steps', 'kb_decision_trees',
                  'kb_path_steps', 'kb_paths',
                  'kb_edges', 'kb_nodes',
                  'kb_subcategories', 'kb_categories'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    });

    // Limpeza cirúrgica simétrica ao bootstrap: remove os docs de TESTE
    // (git_sha sintético str_repeat('a',40)) de mcp_memory_documents (CORE, não dropada)
    // pra não vazar acumulação entre testes/runs. NUNCA toca dados reais (sha real ≠ 'aaa…').
    if (Schema::hasTable('mcp_memory_documents')) {
        \DB::table('mcp_memory_documents')->where('git_sha', str_repeat('a', 40))->delete();
    }
}

/**
 * Cria row business com id especificado (ou padrão biz=1). Idempotente.
 *
 * MySQL-real fix (2026-07-20): a tabela `business` REAL do UltimatePOS (staging
 * oimpresso-staging, clone anonimizado de prod) tem colunas NOT NULL + FK sem
 * default — `currency_id`→currencies, `owner_id`→users, `stop_selling_before`,
 * `weighing_scale_setting` (text), `certificado` (blob), `officeimpresso_numerodemaquinas`.
 * O SQL mode do staging é NÃO-estrito (NO_ENGINE_SUBSTITUTION), então as NOT NULL
 * viram default implícito (0/''), mas os FK `currency_id=0`/`owner_id=0` NÃO existem
 * nas tabelas-pai → o INSERT estoura FK. Com `insertOrIgnore` esse erro era ENGOLIDO
 * silenciosamente → o business fictício (ex: biz=99) NUNCA era criado → FK 1452
 * (`fk_kb_nodes_business`) nos `kb_*` downstream de TODO teste cross-tenant.
 *
 * Solução robusta a drift de schema: CLONAR uma row-modelo já válida (biz=1 do
 * clone de prod) trocando só `id`/`name`/`uuid` — satisfaz TODA NOT NULL e TODO FK
 * sem enumerar colunas (imune a colunas NOT NULL futuras). Única unique além do PK
 * é `uuid` (nullable) → nulamos pra não colidir com a row-modelo. Trocamos o
 * `insertOrIgnore` por checagem `exists()` + `insert()` puro: idempotente igual,
 * mas SEM engolir erro — qualquer problema futuro FALHA alto, não silencioso.
 *
 * SQLite (CI/local, tabela `business` mínima de kbBootstrapSchema): quando não há
 * row-modelo (banco fresco), cai no insert mínimo de 4 colunas — comportamento
 * idêntico ao anterior. Ver ADR 0093 (multi-tenant) + ADR 0101 (biz=1) + ADR 0062.
 */
function kbCreateBusinessRow(int $bizId = 1): void
{
    if ($bizId === 4) {
        throw new \LogicException('ADR 0101: biz=4 (ROTA LIVRE prod) NUNCA em tests. Use biz=1 OR biz=99.');
    }

    // Idempotente: biz=1 já vem do clone de prod no staging MySQL; recall é no-op.
    if (\DB::table('business')->where('id', $bizId)->exists()) {
        return;
    }

    // Row-modelo válida (biz=1 no staging; qualquer row no sqlite). null = banco fresco.
    $template = \DB::table('business')->orderBy('id')->first();

    if ($template !== null) {
        $row = (array) $template;
        $row['id']         = $bizId;
        $row['name']       = "Test Business {$bizId}";
        $row['created_at'] = now();
        $row['updated_at'] = now();
        if (array_key_exists('uuid', $row)) {
            $row['uuid'] = null; // unique index — evita colisão com a row-modelo
        }
        \DB::table('business')->insert($row);

        return;
    }

    // Fallback banco fresco (sqlite :memory: — tabela mínima id/name/timestamps).
    \DB::table('business')->insert([
        'id'         => $bizId,
        'name'       => "Test Business {$bizId}",
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Cria user de teste + autentica + popula session canônica UltimatePOS.
 *
 * @param  int          $bizId        business_id da sessão (1 ou 99 — NUNCA 4 ROTA LIVRE)
 * @param  int          $userId       id (default 42)
 * @param  string[]     $permissions  ex: ['kb.write', 'kb.publish.path']
 */
function kbActAsUser(int $bizId = 1, int $userId = 42, array $permissions = []): \Illuminate\Contracts\Auth\Authenticatable
{
    if ($bizId === 4) {
        throw new \LogicException('ADR 0101: biz=4 (ROTA LIVRE prod) NUNCA em tests. Use biz=1 OR biz=99.');
    }

    kbCreateBusinessRow($bizId);

    // Tenta App\User canônico UltimatePOS; fallback pra App\Models\User Laravel padrão.
    $userClass = class_exists(\App\User::class) ? \App\User::class : \App\Models\User::class;

    $user = $userClass::query()->find($userId);
    if (!$user) {
        $user = new $userClass();
        $user->id = $userId;
        $user->username = "test_user_{$userId}";
        $user->email = "test_{$userId}@test.local";
        $user->password = bcrypt('test');
        $user->business_id = $bizId;
        $user->save();

        // CAUSA-RAIZ do "403 intermitente" da lane (medida 2026-08-11, run 31519646171).
        // NÃO era flake, NÃO era Spatie, NÃO era ordem de execução: era ESTE ramo.
        //
        // `save()` faz o INSERT e o MySQL aplica os DEFAULTs das colunas que não
        // enumeramos (`users.user_type` DEFAULT 'user', `users.allow_login` DEFAULT 1) —
        // mas o Eloquent NÃO recarrega o modelo. A instância em memória fica com
        // user_type=null e allow_login=null, e é ELA que o `actingAs()` abaixo põe no
        // guard. O middleware `CheckUserLogin` (app/Http/Middleware/CheckUserLogin.php:18,
        // roda ANTES do `can:` na stack) lê do MODELO, não do banco:
        //     if ($request->user()->user_type != 'user' || $request->user()->allow_login != 1)
        //         abort(403, 'Unauthorized action.');
        // → null != 'user' → 403 no PRIMEIRO request autenticado desse usuário.
        //
        // O ramo `find()` acima nunca sofria (traz a linha inteira do banco), então o bug
        // dispara UMA vez por banco — e o banco da lane é efêmero por run. A aparência de
        // flake vinha de QUEM leva o golpe: `MultiTenantTraitTest` chama kbActAsUser SEM
        // fazer request, então quando ele sorteia primeiro o user nasce aqui e o bug é
        // consumido em silêncio (run verde); quando quem sorteia primeiro é um teste HTTP,
        // ele toma o 403 (6/6 das falhas 31425398494 · 31482695145 · 31491029075 ·
        // 31513833674 · 31514548359 · 31517070137).
        //
        // Recibo do probe (job probe-403, 25 processos por braço):
        //   braço A (usuário já existia) ...... 0/25 != 200
        //   braço B (usuário recriado a cada) . 25/25 != 200
        // Diagnóstico capturado: exception "HttpException: Unauthorized action." (mensagem
        // do CheckUserLogin), com a linha do banco JÁ correta (user_type='user',
        // allow_login=1) — a divergência era só banco × memória.
        //
        // `refresh()` em vez de setar as 2 colunas à mão: imune a QUALQUER coluna futura
        // com DEFAULT que outro middleware venha a ler (mesmo raciocínio "robusto a drift
        // de schema" que kbCreateBusinessRow já usa ao clonar a row-modelo).
        //
        // NÃO é bug de produção: em prod o guard resolve o usuário do banco, com a linha
        // inteira. É defeito de test-infra — o helper entregava um modelo pela metade.
        $user->refresh();
    } elseif ((int) $user->business_id !== $bizId) {
        // BLOQUEADOR 3 (flaky 403 da lane KB, catalogado 2026-07-29): o `business_id` só era
        // setado no ramo de CRIAÇÃO. Reutilizando o MESMO $userId em outro $bizId, o usuário
        // ficava com o tenant da PRIMEIRA chamada enquanto a session() abaixo passava a dizer
        // o tenant NOVO — usuário pertencendo a um business e sessão afirmando outro, que o
        // `can:` do KbController resolvia como 403.
        //
        // Vazava porque o $userId default é 42 e DUAS chamadas usam `bizId: 99` sem userId
        // explícito, em arquivos DIFERENTES: KbIndexV2ContractTest:131 (V5) e
        // MultiTenantTraitTest:91. Sob executionOrder="random" (phpunit.xml:7), qualquer uma
        // rodando antes de um teste de biz=1 contaminava o user 42 → 403 caindo em testes
        // DIFERENTES a cada run (V4 num, V7 em outro), mesmo `403 ≠ 200`, mesmo placar
        // `1 failed/14 skipped/101 passed`. Assinatura de flaky, não de regressão — e por
        // isso sobreviveu aos BLOQUEADORES 1 e 2, que tratam o registry de PERMISSÕES e
        // nunca alcançaram o tenant do próprio usuário.
        //
        // Contrato restaurado: kbActAsUser(bizId: N) devolve usuário DO business N. É
        // contrato de TESTE — em produção usuário não troca de business.
        // Bite-test: Modules/KB/Tests/Unit/KbActAsUserTenantTest.php
        $user->business_id = $bizId;
        $user->save();
    }

    // Isolamento do cache de DISCO do Spatie: CACHE_STORE=file → o PermissionRegistrar
    // cacheia o mapa de permissões EM DISCO e ele PERSISTE entre testes do mesmo run. Sob
    // executionOrder="random", o `can:jana.mcp.memory.manage` do KbController via um
    // registry STALE de outro teste → 403 intermitente na MESMA coarse (V2b no #4725, V2c
    // no run 30033223397, PUT do GovernanceInvariantsTest no run 30036318814). Prender o
    // registry no store `array` (por-app-instance, ZERADO a cada refresh de app = 1×/teste
    // via TestCase) + forgetInstance pra reconstruir o registrar já lendo o store novo → o
    // `can:` sempre relê fresco do DB, imune à ordem e ao disco herdado. Test-only, NÃO muda
    // authz de prod.
    config(['permission.cache.store' => 'array']);
    app()->forgetInstance(\Spatie\Permission\PermissionRegistrar::class);

    foreach ($permissions as $perm) {
        \Spatie\Permission\Models\Permission::firstOrCreate([
            'name' => $perm,
            'guard_name' => 'web',
        ]);
    }
    // `sync`, não `give`: o usuário fica com EXATAMENTE estas permissões. As tabelas do Spatie não
    // são limpas entre testes, então o user 42 somava as permissões dos testes anteriores e o caso
    // "sem permissão → 403" recebia 201 (job 158261883575, 4 testes).
    $user->syncPermissions($permissions);

    // BLOQUEADOR 2 (lane, phpunit.xml executionOrder="random"): as tabelas Spatie
    // (permissions/model_has_*) são CORE COMPARTILHADAS e NÃO são resetadas por
    // kbTeardownSchema, então o PermissionRegistrar acumula estado entre testes no
    // MySQL persistente-no-run. Em ordem aleatória isso deixava o `can:` middleware
    // ver um mapa de permissões STALE → 403 intermitente (ex: V2b do KbIndexV2ContractTest,
    // mesma perm coarse que V3/V4/V5/V6 resolviam OK). Forçar o flush do cache aqui —
    // depois de conceder — garante que o próximo `->can()` releia fresco do DB. Barato e
    // idempotente (Spatie já faz isso internamente em cada mutação; aqui blinda a ordem).
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    test()->actingAs($user);
    session([
        'user.business_id'         => $bizId,
        'user.id'                  => $user->id,
        'business.id'              => $bizId,
        'business'                 => ['id' => $bizId],
    ]);

    return $user;
}

/**
 * Cria row em mcp_memory_documents pra simular fotografia git canônica.
 */
function kbCreateMcpDoc(int $bizId = 1, string $type = 'adr', array $overrides = []): int
{
    static $autoslug = 0;
    $autoslug++;
    $slug = $overrides['slug'] ?? sprintf('%04d-test-doc-%s-%d', $autoslug, $type, $bizId);

    $id = \DB::table('mcp_memory_documents')->insertGetId(array_merge([
        'business_id' => $bizId,
        'type'        => $type,
        'slug'        => $slug,
        'title'       => $overrides['title'] ?? "Test {$type} {$autoslug}",
        'content_md'  => $overrides['content_md'] ?? "# Test {$type}\n\nConteúdo de teste.",
        'metadata'    => isset($overrides['metadata']) ? json_encode($overrides['metadata']) : null,
        'git_sha'     => $overrides['git_sha'] ?? str_repeat('a', 40),
        'deleted_at'  => $overrides['deleted_at'] ?? null,
        'created_at'  => now(),
        'updated_at'  => now(),
    ], array_diff_key($overrides, ['metadata' => null])));

    return $id;
}

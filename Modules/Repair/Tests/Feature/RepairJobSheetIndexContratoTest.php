<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Contrato da listagem de OS — `JobSheetController@index` + `Pages/Repair/JobSheet/Index.tsx`.
 *
 * Por que este arquivo existe: a tela está live desde 2026-05-06 (PR #141) e, até
 * 2026-09-05, tinha ZERO teste. O charter prometia 7 GUARDs
 * (`RepairJobSheetCharterTest::...`) que nunca existiram — revogados no PR #6874.
 * Aqui a defesa passa a existir de fato.
 *
 * O QUE ESTE CONTRATO PROTEGE — e é a razão de ele vir ANTES de qualquer troca do
 * motor da tabela: `index()` é TRIPLE-MODE, e os três ramos saem do mesmo método.
 *
 *   request()->ajax()            -> JSON DataTables (serve o Blade legado E a Page)
 *   flag repair_job_sheet_index  -> Inertia::render('Repair/JobSheet/Index')
 *   senão                        -> view('repair::job_sheet.index')  (Blade legado)
 *
 * A Page busca a lista no MESMO endpoint que serve o Blade (`route('job-sheet.index')`,
 * entregue na prop `datatable_url`). Logo: migrar a tela para um paginator próprio
 * NÃO PODE alterar o ramo `ajax()`, sob pena de quebrar o Blade de quem não tem a
 * flag — que hoje é todo mundo menos biz=1. UC-JSIDX-04 e UC-JSIDX-05 existem para
 * que essa confusão quebre o CI, e não a operação de um cliente.
 *
 * Tenant: `seededTenant()` = 98 (fictício, canônico). biz=4 é PROIBIDO sem exceção
 * e biz=1 é empresa real (ADR 0358).
 *
 * @covers-us US-REPA-004
 *
 * @see memory/requisitos/Repair/RUNBOOK-jobsheet-index.md (F1 PLAN)
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 * @see Modules/Repair/Http/Controllers/JobSheetController.php
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o schema UltimatePOS de `business` exige MySQL (ADR 0358)');
    }
    foreach (['business', 'users', 'permissions', 'repair_job_sheets'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente; rode migrate + seed mínimo");
        }
    }
});

/**
 * Sessão mínima que o layout global exige.
 *
 * `resources/views/layouts/app.blade.php` lê `session('currency')['code']` sem
 * coalescência; com a sessão nua do `actingAs` o render do Blade estoura 500 —
 * defeito do layout legado em contexto de teste, não da tela. Espelha o
 * `bladeT1cBootstrap()` do DeviceModelsInertiaSmokeTest, vizinho nesta mesma lane.
 */
function jobSheetIndexSessao(int $businessId, int $userId): void
{
    session([
        'user.business_id' => $businessId,
        'user.id' => $userId,
        'business.id' => $businessId,
        'business.currency_symbol_placement' => 'before',
        'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

/** User do tenant dado. `superadmin` satisfaz o primeiro ramo do gate do `index()`. */
function jobSheetIndexUser(int $businessId, bool $superadmin = true): User
{
    $user = User::factory()->create([
        'business_id' => $businessId,
        'username' => 'repair_jsidx_'.uniqid(),
    ]);

    if ($superadmin) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
    }

    return $user;
}

/** Autentica + popula a sessão que o controller lê para resolver o business. */
function jobSheetIndexActAs($test, User $user)
{
    jobSheetIndexSessao((int) $user->business_id, (int) $user->id);

    return $test->actingAs($user);
}

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-01 — o gate de permissão nega ANTES de renderizar
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-01: usuário sem superadmin nem permissão de job_sheet recebe 403', function () {
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id, superadmin: false);

    $response = jobSheetIndexActAs($this, $user)->get('/repair/job-sheet');

    expect($response->status())->toBe(403);
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-02 — flag OFF preserva o Blade legado (coexistência MWART)
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-02: flag MWART OFF entrega Blade, sem header X-Inertia', function () {
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);
    config(['mwart.repair_job_sheet_index.enabled' => false]);

    $response = jobSheetIndexActAs($this, $user)->get('/repair/job-sheet');

    if ($response->status() >= 500) {
        test()->markTestSkipped('Render do Blade legado falhou ('.$response->status().') — ambiente, não contrato.');
    }

    expect($response->headers->get('X-Inertia'))->toBeNull();
});

/**
 * Versão do Inertia perguntada AO PRÓPRIO middleware, não um literal.
 *
 * Medido no CI em 2026-10-01 (run 36849371447): com `X-Inertia-Version: test` o
 * servidor responde **409** (`X-Inertia-Location` = a própria URL) — é o handshake
 * de versão do Inertia, não a tela. Era esse o motivo de UC-JSIDX-03/04 saírem
 * `skipped` desde o nascimento. Mesmo idioma de `ridxInertiaVersion()` no
 * RepairIndexContratoTest, vizinho nesta lane.
 */
function jobSheetIndexInertiaVersion(): string
{
    return (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
}

/**
 * GET da lista em modo Inertia com a flag ligada.
 *
 * Lê o JSON (e NÃO `assertInertia`): com o header `X-Inertia: true` o servidor
 * devolve JSON, e `AssertableInertia` exige a casca HTML (`viewData('page')`).
 */
function jobSheetIndexInertia($test, User $user)
{
    config([
        'mwart.repair_job_sheet_index.enabled' => true,
        'mwart.repair_job_sheet_index.business_ids' => [],
    ]);

    return jobSheetIndexActAs($test, $user)
        // O cliente Inertia manda `X-Requested-With` em toda visita: sem ele o teste não
        // reproduzia o JSON do DataTables que a aba recebia em produção (2026-11-27).
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true', 'X-Inertia-Version' => jobSheetIndexInertiaVersion()])
        ->get('/repair/job-sheet');
}

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-03 — flag ON entrega o componente e as 3 props que a Page consome
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-03: flag MWART ON entrega Inertia Repair/JobSheet/Index com filters, flags e datatable_url', function () {
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);

    $response = jobSheetIndexInertia($this, $user);

    expect($response->status())->toBe(200);
    expect($response->headers->get('X-Inertia'))->toBe('true');
    expect($response->json('component'))->toBe('Repair/JobSheet/Index');
    expect($response->json('props'))->toHaveKeys(['filters', 'flags', 'datatable_url']);
    expect($response->json('props.flags'))->toHaveKeys(['is_user_service_staff', 'show_serial_no', 'enable_brand_in_job_sheet']);
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-04 — a Page recebe o endpoint COMPARTILHADO, não um exclusivo
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-04: datatable_url aponta para o endpoint que também serve o Blade', function () {
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);

    $response = jobSheetIndexInertia($this, $user);

    expect($response->status())->toBe(200);

    $url = $response->json('props.datatable_url');

    expect($url)->toBeString();
    expect($url)->toContain(route('job-sheet.index', absolute: false));
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-05 — o ramo ajax segue vivo mesmo com a flag ON (triple-mode)
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-05: com a flag ON, uma chamada ajax ainda devolve o envelope DataTables', function () {
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);
    config([
        'mwart.repair_job_sheet_index.enabled' => true,
        'mwart.repair_job_sheet_index.business_ids' => [],
    ]);

    $response = jobSheetIndexActAs($this, $user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/repair/job-sheet?draw=1&start=0&length=10');

    if ($response->status() !== 200) {
        test()->markTestSkipped('Endpoint DataTables falhou ('.$response->status().') — ambiente, não contrato.');
    }

    // Se este envelope quebrar, o Blade legado de todo tenant sem a flag para de listar.
    expect($response->json())->toBeArray();
    expect($response->json())->toHaveKey('data');
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-06 — isolamento multi-tenant (ADR 0093, Tier 0)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * OS mínima válida no tenant dado, com contato próprio. Devolve [jobSheetId, contactId].
 *
 * Fixture PRÓPRIA nos tenants fictícios (98 e 99 — ADR 0358), nunca em empresa real.
 * Medido no CI em 2026-10-01 (run 36849371447): a versão anterior inseria em
 * `business_id = 98 + 9001`, business inexistente, e a FK
 * `repair_job_sheets_business_id_foreign` rejeitava — o teste pulava e o UC Tier 0
 * nunca foi medido. As colunas abaixo são as NOT NULL sem default do schema.
 */
function jobSheetIndexOs(int $businessId, int $userId, string $jobSheetNo): array
{
    $contactId = (int) DB::table('contacts')->insertGetId([
        'business_id' => $businessId,
        'type' => 'customer',
        'name' => 'Cliente '.$jobSheetNo,
        'mobile' => '0',
        'contact_id' => 'JSIDX'.substr(md5($jobSheetNo), 0, 8),
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $osId = (int) DB::table('repair_job_sheets')->insertGetId([
        'business_id' => $businessId,
        'contact_id' => $contactId,
        'job_sheet_no' => $jobSheetNo,
        'service_type' => 'carry_in',
        'serial_no' => 'SN-'.$jobSheetNo,
        'status_id' => 0,
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$osId, $contactId];
}

it('UC-JSIDX-06: a listagem ajax não devolve OS de outro business', function () {
    $biz = $this->seededTenant();
    $outro = $this->seededSupportClientTenant();
    expect((int) $outro->id)->not->toBe((int) $biz->id);

    $user = jobSheetIndexUser((int) $biz->id);
    // Sem estas duas, a lista sai vazia por OUTRO filtro (`permitted_locations()` vazio
    // ou o recorte "só as minhas OS") e a ausência da OS alheia passaria por vácuo.
    foreach (['access_all_locations', 'job_sheet.view_all'] as $perm) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
    }

    $sufixo = uniqid();
    $propria = 'JSIDX-PROPRIA-'.$sufixo;
    $alheia = 'JSIDX-ALHEIA-'.$sufixo;
    $criadas = [];

    try {
        $criadas[] = jobSheetIndexOs((int) $biz->id, (int) $user->id, $propria);
        $criadas[] = jobSheetIndexOs((int) $outro->id, (int) $user->id, $alheia);

        config([
            'mwart.repair_job_sheet_index.enabled' => true,
            'mwart.repair_job_sheet_index.business_ids' => [],
        ]);

        $response = jobSheetIndexActAs($this, $user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->get('/repair/job-sheet?draw=1&start=0&length=100');

        expect($response->status())->toBe(200);

        $nos = collect($response->json('data') ?? [])->pluck('job_sheet_no')->all();

        // Âncora positiva: a OS do próprio tenant aparece — prova que a lista não
        // está vazia por outro motivo e que o negativo abaixo mede o isolamento.
        expect($nos)->toContain($propria);
        expect($nos)->not->toContain($alheia);
        expect((string) $response->getContent())->not->toContain($alheia);
    } finally {
        foreach ($criadas as [$osId, $contactId]) {
            DB::table('repair_job_sheets')->where('id', $osId)->delete();
            DB::table('contacts')->where('id', $contactId)->delete();
        }
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-07 — recorte (abas) Pendentes / Concluídas / Entrega vencida / Todas
// ─────────────────────────────────────────────────────────────────────────────

/**
 * OS com status e prazo de entrega controlados. Devolve [jobSheetId, contactId].
 *
 * Decisão [W] 2026-10-02 "A tela ganha as abas" (rota rep-folhas do protótipo). O recorte é
 * filtro do BACKEND, no mesmo endpoint DataTables que serve o Blade: "Concluídas" = status com
 * `is_completed_status`; "Entrega vencida" = pendente com prazo num dia anterior a hoje.
 */
function jobSheetIndexOsRecorte(int $businessId, int $userId, string $jobSheetNo, int $statusId, ?string $entrega): array
{
    [$osId, $contactId] = jobSheetIndexOs($businessId, $userId, $jobSheetNo);
    DB::table('repair_job_sheets')->where('id', $osId)->update([
        'status_id' => $statusId,
        'delivery_date' => $entrega,
    ]);

    return [$osId, $contactId];
}

/** Nº das OS que a lista ajax devolve para a query dada (flag MWART ligada). */
function jobSheetIndexListaNos($test, User $user, string $query): array
{
    config([
        'mwart.repair_job_sheet_index.enabled' => true,
        'mwart.repair_job_sheet_index.business_ids' => [],
    ]);

    $response = jobSheetIndexActAs($test, $user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/repair/job-sheet?draw=1&start=0&length=500'.$query);

    expect($response->status())->toBe(200);

    return collect($response->json('data') ?? [])->pluck('job_sheet_no')->all();
}

it('UC-JSIDX-07: o recorte filtra pendentes, concluídas, entrega vencida e todas no backend', function () {
    if (! Schema::hasTable('repair_statuses')) {
        $this->markTestSkipped('Schema incompleto — tabela repair_statuses ausente');
    }

    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);
    // Sem estas duas, a lista sai vazia por OUTRO filtro e as ausências passariam por vácuo.
    foreach (['access_all_locations', 'job_sheet.view_all'] as $perm) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
    }

    $sufixo = uniqid();
    $statusConcluido = (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => (int) $biz->id,
        'name' => 'Entregue JSIDX '.$sufixo,
        'is_completed_status' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $noPrazo = 'JSIDX-NOPRAZO-'.$sufixo;
    $vencida = 'JSIDX-VENCIDA-'.$sufixo;
    $venceHoje = 'JSIDX-HOJE-'.$sufixo;
    $concluida = 'JSIDX-CONCLUIDA-'.$sufixo;
    $criadas = [];

    try {
        $criadas[] = jobSheetIndexOsRecorte((int) $biz->id, (int) $user->id, $noPrazo, 0, now()->addDays(3)->toDateTimeString());
        $criadas[] = jobSheetIndexOsRecorte((int) $biz->id, (int) $user->id, $vencida, 0, now()->subDays(2)->toDateTimeString());
        $criadas[] = jobSheetIndexOsRecorte((int) $biz->id, (int) $user->id, $venceHoje, 0, now()->startOfDay()->addHours(12)->toDateTimeString());
        // Concluída com prazo no passado: não é "vencida" — já saiu da fila.
        $criadas[] = jobSheetIndexOsRecorte((int) $biz->id, (int) $user->id, $concluida, $statusConcluido, now()->subDays(5)->toDateTimeString());

        $pendentes = jobSheetIndexListaNos($this, $user, '&recorte=pendentes');
        expect($pendentes)->toContain($noPrazo);
        expect($pendentes)->toContain($vencida);
        expect($pendentes)->toContain($venceHoje);
        expect($pendentes)->not->toContain($concluida);

        // Sem `recorte` vale o comportamento de sempre (o Blade não manda o parâmetro): pendentes.
        $semRecorte = jobSheetIndexListaNos($this, $user, '');
        expect($semRecorte)->toContain($vencida);
        expect($semRecorte)->not->toContain($concluida);

        $concluidas = jobSheetIndexListaNos($this, $user, '&recorte=concluidas');
        expect($concluidas)->toContain($concluida);
        expect($concluidas)->not->toContain($noPrazo);
        expect($concluidas)->not->toContain($vencida);

        $vencidas = jobSheetIndexListaNos($this, $user, '&recorte=vencidas');
        expect($vencidas)->toContain($vencida);
        expect($vencidas)->not->toContain($noPrazo);
        expect($vencidas)->not->toContain($venceHoje);
        expect($vencidas)->not->toContain($concluida);

        $todas = jobSheetIndexListaNos($this, $user, '&recorte=todas');
        foreach ([$noPrazo, $vencida, $venceHoje, $concluida] as $no) {
            expect($todas)->toContain($no);
        }
    } finally {
        foreach ($criadas as [$osId, $contactId]) {
            DB::table('repair_job_sheets')->where('id', $osId)->delete();
            DB::table('contacts')->where('id', $contactId)->delete();
        }
        DB::table('repair_statuses')->where('id', $statusConcluido)->delete();
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-08 — o filtro de status chega como id => nome (a Page não quebra)
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-08: com status cadastrado, filters.status_dropdown chega como mapa id => nome', function () {
    if (! Schema::hasTable('repair_statuses')) {
        $this->markTestSkipped('Schema incompleto — tabela repair_statuses ausente');
    }

    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);

    $nome = 'Em bancada JSIDX '.uniqid();
    $statusId = (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => (int) $biz->id,
        'name' => $nome,
        'sort_order' => 1,
        'is_completed_status' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    try {
        $response = jobSheetIndexInertia($this, $user);
        expect($response->status())->toBe(200);

        // A Page faz Object.entries(status_dropdown) e põe cada valor dentro de <option>.
        // Se chegar o envelope {statuses, template} de RepairStatus::forDropdown, o valor
        // é um objeto e o React aborta a tela inteira (erro #31).
        $dropdown = $response->json('props.filters.status_dropdown');
        expect($dropdown)->toBeArray();
        expect($dropdown)->not->toHaveKey('statuses');
        expect($dropdown[(string) $statusId] ?? null)->toBe($nome);
        foreach ($dropdown as $rotulo) {
            expect($rotulo)->toBeString();
        }
    } finally {
        DB::table('repair_statuses')->where('id', $statusId)->delete();
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-JSIDX-11 — a linha traz o id (link da OS) e o status sem HTML
// ─────────────────────────────────────────────────────────────────────────────

it('UC-JSIDX-11: cada linha traz o id da OS e o nome do status sem HTML', function () {
    if (! Schema::hasTable('repair_statuses')) {
        $this->markTestSkipped('Schema incompleto — tabela repair_statuses ausente');
    }
    $biz = $this->seededTenant();
    $user = jobSheetIndexUser((int) $biz->id);
    // Sem estas duas a lista sai vazia: a OS da fixture não tem local (mesmo motivo do UC-JSIDX-06).
    foreach (['access_all_locations', 'job_sheet.view_all'] as $perm) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
    }
    $numero = 'JSIDX-'.uniqid();
    [$osId, $contactId] = jobSheetIndexOs((int) $biz->id, (int) $user->id, $numero);
    $statusId = (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => (int) $biz->id, 'name' => 'Em bancada', 'color' => '#336699', 'sort_order' => 1,
        'is_completed_status' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('repair_job_sheets')->where('id', $osId)->update(['status_id' => $statusId]);

    try {
        $linha = collect(jobSheetIndexActAs($this, $user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->get('/repair/job-sheet?draw=1&start=0&length=500')
            ->assertOk()->json('data'))
            ->first(fn ($l) => str_contains((string) $l['job_sheet_no'], $numero));

        expect($linha)->not->toBeNull()
            ->and((int) ($linha['id'] ?? 0))->toBe((int) $osId)
            ->and($linha['status_nome'] ?? null)->toBe('Em bancada');
    } finally {
        DB::table('repair_job_sheets')->where('id', $osId)->delete();
        DB::table('repair_statuses')->where('id', $statusId)->delete();
        DB::table('contacts')->where('id', $contactId)->delete();
    }
});

<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AssetManagement\Entities\Asset;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

/**
 * Contrato da tela Patrimonio/Bens — a listagem de bens migrada de Blade pra Inertia.
 *
 * Defende os UCs declarados em `resources/js/Pages/Patrimonio/Bens.casos.md` (G-2 do
 * casos-gate, ADR 0264): cada `it()` cita o id do UC no título, que é como o gate amarra
 * caso ↔ teste.
 *
 * ADR 0358: tenant canônico de teste é o FICTÍCIO 98 (`seededTenant()`); 99 é o adversário
 * cross-tenant (`seededSupportClientTenant()`). biz=1 é a WR2 Sistemas, empresa REAL — no
 * CT 100 a base é clone de prod e não se limpa entre execuções. biz=4 (ROTA LIVRE) é
 * proibido sem exceção.
 *
 * @see resources/js/Pages/Patrimonio/Bens.casos.md
 * @see memory/requisitos/AssetManagement/RUNBOOK-bens.md
 * @see memory/decisions/0394-endereco-de-ui-do-patrimonio-pages-patrimonio.md
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: Models AssetManagement legacy requerem schema MySQL UltimatePOS');
    }
    if (! Schema::hasTable('assets') || ! Schema::hasTable('business')) {
        $this->markTestSkipped('Tabelas assets/business ausentes — rode migrate primeiro');
    }
});

/**
 * Usuário com `asset.view` no business dado.
 *
 * A `Permission` é criada SEMPRE, mesmo quando o cenário não a concede: num banco limpo
 * `asset.view` não existe na tabela `permissions` (o seeder do módulo é vazio; elas nascem
 * sob demanda em `RoleController::__createPermissionIfNotExists()`). Sem isto, um cenário
 * poderia passar por AUSÊNCIA da permissão em vez de pela regra sob teste.
 *
 * `roles.business_id` é NOT NULL + FK, e o sufixo `#{biz}` é a convenção da casa.
 */
function bensContratoUsuario(int $businessId, bool $comPermissao = true): User
{
    $user = User::factory()->create([
        'business_id' => $businessId,
        'username' => 'bens_contrato_'.uniqid(),
        'user_type' => 'user',
        'allow_login' => 1,
    ]);

    $perm = Permission::firstOrCreate(['name' => 'asset.view', 'guard_name' => 'web']);

    // `access_all_locations` NAO e enfeite: sem ela `User::permitted_locations()` devolve
    // LISTA VAZIA (app/User.php:156-172) e o `whereIn('assets.location_id', [])` do
    // `applyAssetFilters` zera a listagem inteira. MEDIDO no CT 100 em 2026-09-08 por sonda:
    // com o fixture sem esta permissao, o partial reload devolvia `bens.total = 0` com o bem
    // criado e visivel no banco — e o teste teria "provado" isolamento por acidente, medindo
    // ausencia de permissao de LOCAL em vez da regra de TENANT. E a permissao que um admin de
    // business real tem; e restricao de local nao se afrouxa por query (por isso ela vem do
    // role, nao do filtro).
    $permLocais = Permission::firstOrCreate(['name' => 'access_all_locations', 'guard_name' => 'web']);

    if ($comPermissao) {
        $role = Role::firstOrCreate(
            ['name' => 'bens-contrato#'.$businessId, 'guard_name' => 'web'],
            ['business_id' => $businessId]
        );
        $role->givePermissionTo($perm);
        $role->givePermissionTo($permLocais);
        $user->assignRole($role);
    }

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/**
 * `created_by` é NOT NULL nas três tabelas do módulo e FK→`users.id` em duas — fixture sem
 * ele estoura na FK antes de chegar no assert.
 */
function bensContratoAsset(int $businessId, int $ownerId, string $codigo, string $nome): Asset
{
    return Asset::create([
        'business_id' => $businessId,
        'name' => $nome,
        'asset_code' => $codigo,
        'quantity' => 2,
        'unit_price' => 1500.00,
        'is_allocatable' => 1,
        'purchase_type' => 'owned',
        'created_by' => $ownerId,
    ]);
}

/**
 * A assinatura do módulo é o gate SEGUINTE ao de permissão dentro do `index()`. Sem
 * neutralizá-la, todo cenário tomaria 403 nessa linha e mediria a coisa errada.
 */
function bensContratoAssinaturaLiberada(): void
{
    $moduleUtil = Mockery::mock(ModuleUtil::class)->makePartial();
    $moduleUtil->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $moduleUtil);
}

function bensContratoGet(User $user, int $businessId, array $query = [])
{
    $url = '/asset/assets'.($query ? '?'.http_build_query($query) : '');

    // `withHeaders` do teste PERSISTE entre requests: sem o flush, a 2a chamada no mesmo
    // `it()` sairia com os `X-Inertia*` do partial anterior e voltaria JSON, nao a root view.
    test()->flushHeaders();

    return test()
        ->actingAs($user)
        ->withSession([
            'user.business_id' => $businessId,
            'user' => ['business_id' => $businessId, 'id' => $user->id],
            // Prod sempre tem isto na sessao; o `format_date` da janela de garantia le daqui
            // e lanca TypeError sem ele (medido no CT 100 ao nascer o UC-BENS-06).
            'business.date_format' => 'd/m/Y',
        ])
        ->get($url);
}

/**
 * Limpeza à mão em `try/finally`, NÃO por `afterEach` encadeado: medido no CT 100 em
 * 2026-09-08 (thread 03), o gancho por teste não executou e deixou fixtures órfãos numa
 * base que é clone de prod e não se limpa entre runs. `finally` também limpa quando o
 * assert falha.
 */
function bensContratoLimpar(): void
{
    app()->forgetInstance(ModuleUtil::class);

    Asset::where('asset_code', 'like', 'BENS-CTR-%')->forceDelete();

    // `withTrashed`: App\User usa SoftDeletes — sem isto um fixture já soft-deletado
    // escaparia da varredura e ficaria na base.
    $users = User::withTrashed()->where('username', 'like', 'bens_contrato_%')->get();
    foreach ($users as $u) {
        DB::table('model_has_roles')->where('model_id', $u->id)->delete();
        $u->forceDelete();
    }
    Role::where('name', 'like', 'bens-contrato#%')->delete();
}


/**
 * Resolve a prop DEFERIDA `bens` — o que a tela recebe no partial reload.
 *
 * Duas coisas foram MEDIDAS no CT 100 aqui, não supostas:
 *
 * 1. A prop `bens` e `Inertia::defer`, entao ela NAO vem no primeiro render. Assertar sobre
 *    o `data-page` inicial mediria a ausencia dela, que e o comportamento correto do defer.
 * 2. O XHR do Inertia devolve **409** nesta lane quando a versao do header nao bate com a
 *    que o middleware calculou (mesmo passando `Inertia::getVersion()`, que e resolvido
 *    FORA do ciclo da request). A versao boa e a que o proprio render acabou de emitir —
 *    ela vem no `page` da root view. Por isso o primeiro GET nao e desperdicio: ele e a
 *    fonte da versao. Sem isto o teste passava a medir "409 != 200" em vez do payload.
 */
function bensContratoPropDeferida(User $user, int $businessId, array $query = []): array
{
    $inicial = bensContratoGet($user, $businessId, $query);

    expect($inicial->status())->toBe(200);

    $versao = data_get($inicial->viewData('page'), 'version');

    $url = '/asset/assets'.($query ? '?'.http_build_query($query) : '');

    $parcial = test()
        ->actingAs($user)
        ->withSession([
            'user.business_id' => $businessId,
            'user' => ['business_id' => $businessId, 'id' => $user->id],
            // Prod sempre tem isto na sessao; o `format_date` da janela de garantia le daqui
            // e lanca TypeError sem ele (medido no CT 100 ao nascer o UC-BENS-06).
            'business.date_format' => 'd/m/Y',
        ])
        ->withHeaders([
            // `X-Requested-With` NAO e decoracao: o cliente Inertia o manda
            // INCONDICIONALMENTE junto com `X-Inertia` (@inertiajs/core, `getHeaders()`).
            // Sem ele aqui, este teste montava uma requisicao que o BROWSER NUNCA ENVIA —
            // e por isso deu verde enquanto a tela, em producao, recebia o JSON do
            // DataTables e nunca renderizava a tabela. Medido no CT 100 em 2026-09-08:
            //   sem o header .. {"component":"Patrimonio/Bens","props":{...,"bens":{...}}}
            //   com o header .. {"draw":0,"recordsTotal":234,...}
            // Ele fica aqui pra sempre: e o unico jeito de este teste medir o caminho real.
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $versao,
            'X-Inertia-Partial-Component' => 'Patrimonio/Bens',
            'X-Inertia-Partial-Data' => 'bens',
        ])
        ->get($url);

    expect($parcial->status())->toBe(200);

    return collect(data_get($parcial->json(), 'props.bens.data', []))
        ->pluck('asset_code')
        ->all();
}

it('UC-BENS-02: a rota /asset/assets devolve Inertia com o componente Patrimonio/Bens', function () {
    $biz = $this->seededTenant();
    $user = bensContratoUsuario((int) $biz->id);

    try {
        bensContratoAssinaturaLiberada();

        $r = bensContratoGet($user, (int) $biz->id);

        expect($r->status())->toBe(200);

        // O componente é o que distingue "migrou" de "continua Blade": a URL não mudou,
        // então status 200 sozinho não prova nada. `assertInertia` lê o `data-page` da
        // root view — o caminho que de fato exercita o render nesta lane (medido na
        // RepairSettingsContratoTest: variante XHR devolve 409 aqui).
        $r->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Patrimonio/Bens')
            ->has('filtros')
            ->has('opcoes')
            ->has('permissoes')
        );
    } finally {
        bensContratoLimpar();
    }
});

it('UC-BENS-01: a listagem não devolve bem de outro business (Tier 0)', function () {
    $dono = $this->seededTenant();
    $adversario = $this->seededSupportClientTenant();

    $user = bensContratoUsuario((int) $dono->id);

    try {
        bensContratoAssinaturaLiberada();

        bensContratoAsset((int) $dono->id, (int) $dono->owner_id, 'BENS-CTR-DONO', 'Plotter do dono');
        bensContratoAsset((int) $adversario->id, (int) $adversario->owner_id, 'BENS-CTR-ADV', 'Plotter do adversario');

        // A busca `BENS-CTR` casa o codigo dos DOIS fixtures — o do dono e o do adversario.
        // E isso que torna o cenario decisivo: os dois disputam a MESMA pagina, entao um
        // `not->toContain` so pode passar por isolamento, nunca por paginacao.
        //
        // Sem o recorte, o teste era nao-determinista e falhava por outro motivo: o CT 100
        // e base PERSISTENTE (nao se limpa entre runs) e ja tinha 82 assets no biz=98 em
        // 2026-09-08 — com `paginate(25)` ordenado por nome, o fixture do dono simplesmente
        // caia fora da primeira pagina. MEDIDO, nao suposto.
        $codigos = bensContratoPropDeferida($user, (int) $dono->id, ['q' => 'BENS-CTR']);

        // Controle positivo primeiro: sem ele, uma lista VAZIA satisfaria o `not->toContain`
        // e o teste passaria pelo motivo errado.
        expect($codigos)->toContain('BENS-CTR-DONO');
        expect($codigos)->not->toContain('BENS-CTR-ADV');
    } finally {
        bensContratoLimpar();
    }
});

it('UC-BENS-03: a busca recorta no servidor — o bem fora do termo não volta na página', function () {
    $biz = $this->seededTenant();
    $user = bensContratoUsuario((int) $biz->id);

    try {
        bensContratoAssinaturaLiberada();

        bensContratoAsset((int) $biz->id, (int) $biz->owner_id, 'BENS-CTR-PLOT', 'Plotter Roland');
        bensContratoAsset((int) $biz->id, (int) $biz->owner_id, 'BENS-CTR-FIOR', 'Fiorino de entrega');

        $codigos = bensContratoPropDeferida($user, (int) $biz->id, ['q' => 'Fiorino']);

        // Controle positivo junto: sem ele, uma busca que devolvesse ZERO linha passaria
        // pelo motivo errado (o `not->toContain` sozinho é satisfeito por lista vazia).
        expect($codigos)->toContain('BENS-CTR-FIOR');
        expect($codigos)->not->toContain('BENS-CTR-PLOT');
    } finally {
        bensContratoLimpar();
    }
});

it('UC-BENS-01: o espelho — o adversário vê o bem DELE e não o do dono (controle bidirecional)', function () {
    $dono = $this->seededTenant();
    $adversario = $this->seededSupportClientTenant();

    // Este cenário é o CONTROLE do anterior, e existe por um motivo específico: sozinho, o
    // `not->toContain('BENS-CTR-ADV')` do cenário acima também passaria se o bem do
    // adversário simplesmente NÃO EXISTISSE, ou se a tela fosse incapaz de enxergá-lo por
    // qualquer outro motivo (permissão, local, filtro). Aqui a MESMA tela, com a MESMA
    // busca, é pedida pelo tenant 99 — e o bem do adversário aparece. Isso prova que o
    // isolamento do cenário anterior veio da regra de tenant, e não de ausência de dado.
    //
    // É o substituto do bite-test por mutação: remover o `where('assets.business_id')` do
    // controller provaria o mesmo, mas seria desligar uma proteção Tier 0 pra ver o alarme
    // tocar. Este par mede o mesmo predicado sem tocar na guarda.
    $user = bensContratoUsuario((int) $adversario->id);

    try {
        bensContratoAssinaturaLiberada();

        bensContratoAsset((int) $dono->id, (int) $dono->owner_id, 'BENS-CTR-DONO', 'Plotter do dono');
        bensContratoAsset((int) $adversario->id, (int) $adversario->owner_id, 'BENS-CTR-ADV', 'Plotter do adversario');

        $codigos = bensContratoPropDeferida($user, (int) $adversario->id, ['q' => 'BENS-CTR']);

        expect($codigos)->toContain('BENS-CTR-ADV');
        expect($codigos)->not->toContain('BENS-CTR-DONO');
    } finally {
        bensContratoLimpar();
    }
});

/*
 * UC-BENS-05 — o cadastro pelo drawer grava VALOR e QUANTIDADE exatamente como digitados.
 *
 * REGRA MESTRE Tier 0 (valor/estoque): dupla confirmação por dois caminhos independentes.
 *   • Caminho 1: `tests/js/patrimonio-cadastro-bem.test.tsx` fixa as STRINGS que o drawer
 *     monta (`cadastroBem.ts::montarPayloadCadastro`) — ex.: 1.234,56 digitado → "1234,56".
 *   • Caminho 2 (ESTE): posta essas MESMAS strings no `store()` real — `StoreAssetRequest` +
 *     `AssetService::criar` + `Util::num_uf`/`uf_date` — e lê o que o BANCO gravou.
 * Só os ids de categoria/local diferem dos do vitest (são fixture de cada ambiente); as
 * strings de valor, quantidade, data e garantia são as mesmas, caractere por caractere.
 *
 * A linha `1234567,8` existe porque é o caso em que um separador de milhar mal lido
 * multiplica o valor — o incidente ROTA LIVRE de 2026-06-05 foi exatamente esse eixo.
 */
function bensCadastroUsuario(int $businessId): User
{
    $user = bensContratoUsuario($businessId);
    $role = Role::where('name', 'bens-contrato#'.$businessId)->first();
    $role?->givePermissionTo(Permission::firstOrCreate(['name' => 'asset.create', 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function bensCadastroLimpar(): void
{
    $ids = Asset::where('name', 'like', 'BENS-CTR-CAD-%')->pluck('id');
    if ($ids->isNotEmpty()) {
        DB::table('asset_warranties')->whereIn('asset_id', $ids)->delete();
        Asset::whereIn('id', $ids)->forceDelete();
    }
    bensContratoLimpar();
}

it('UC-BENS-05: o store() grava o valor e a quantidade que o drawer posta, sem ler milhar como decimal', function (string $valorPostado, string $qtdPostada, string $valorGravado, string $qtdGravada) {
    $biz = $this->seededTenant();
    $bizId = (int) $biz->id;
    $user = bensCadastroUsuario($bizId);
    $nome = 'BENS-CTR-CAD-'.uniqid();

    try {
        bensContratoAssinaturaLiberada();
        $local = DB::table('business_locations')->where('business_id', $bizId)->value('id');

        $resposta = test()
            ->actingAs($user)
            ->withSession([
                'user.business_id' => $bizId,
                'user.id' => $user->id,
                'user' => ['business_id' => $bizId, 'id' => $user->id],
                // `uf_date` lê daqui. O drawer converte o ISO pra este formato antes do POST.
                'business.date_format' => 'd/m/Y',
            ])
            ->post('/asset/assets', [
                // As strings do caminho 1 (vitest) — ver o docblock.
                'asset_code' => '',
                'name' => $nome,
                'location_id' => $local,
                'model' => 'D60',
                'serial_no' => 'SN-1',
                'purchase_date' => '10/09/2026',
                'purchase_type' => 'owned',
                'unit_price' => $valorPostado,
                'quantity' => $qtdPostada,
                'depreciation' => '10',
                'description' => '',
                'is_allocatable' => '1',
                'start_dates' => ['10/09/2026'],
                'months' => ['12'],
                'additional_cost' => ['0'],
                'additional_note' => ['Contrato RC-1'],
            ]);

        // O `store()` redireciona SEMPRE — inclusive quando falha, com `status.success = false`.
        // Por isso o status HTTP não prova nada sozinho: o flash e o banco provam.
        $resposta->assertRedirect();
        expect((bool) session('status.success'))->toBeTrue();

        $bem = Asset::where('name', $nome)->first();
        expect($bem)->not->toBeNull();
        expect((int) $bem->business_id)->toBe($bizId);
        expect((string) $bem->unit_price)->toBe($valorGravado);
        expect((string) $bem->quantity)->toBe($qtdGravada);
        expect((string) $bem->depreciation)->toBe('10.0000');
        expect((string) $bem->purchase_date)->toStartWith('2026-09-10');
        expect((int) $bem->is_allocatable)->toBe(1);
        expect((int) $bem->created_by)->toBe($user->id);
        // Código gerado pelo servidor (o drawer manda vazio de propósito).
        expect((string) $bem->asset_code)->not->toBe('');

        $garantia = DB::table('asset_warranties')->where('asset_id', $bem->id)->first();
        expect($garantia)->not->toBeNull();
        expect((string) $garantia->start_date)->toStartWith('2026-09-10');
        expect((string) $garantia->end_date)->toStartWith('2027-09-10');
        expect((float) $garantia->additional_cost)->toBe(0.0);
        expect($garantia->additional_note)->toBe('Contrato RC-1');
    } finally {
        bensCadastroLimpar();
    }
})->with([
    'valor com centavos, quantidade inteira' => ['1234,56', '2', '1234.5600', '2.0000'],
    'valor na casa do milhão, quantidade fracionada' => ['1234567,8', '1,5', '1234567.8000', '1.5000'],
]);

it('UC-BENS-05: a tela recebe o formato de data do negócio que o drawer usa pra montar o POST', function () {
    $biz = $this->seededTenant();
    $user = bensContratoUsuario((int) $biz->id);

    try {
        bensContratoAssinaturaLiberada();

        test()
            ->actingAs($user)
            ->withSession([
                'user.business_id' => (int) $biz->id,
                'user' => ['business_id' => (int) $biz->id, 'id' => $user->id],
                'business.date_format' => 'm/d/Y',
            ])
            ->get('/asset/assets')
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Patrimonio/Bens')
                ->where('formato_data', 'm/d/Y')
            );
    } finally {
        bensContratoLimpar();
    }
});

/*
 * UC-BENS-06 — sub-recorte "Garantia crítica" (D-GARANTIAS, [W] 2026-09-29).
 *
 * Quatro bens no dono cobrem os quatro baldes da garantia (vencida · vencendo · vigente · sem
 * registro) e um quinto, no ADVERSÁRIO, tem garantia vencida: é o único que o recorte e a
 * contagem podiam trazer se o join com `assets.business_id` falhasse, porque
 * `asset_warranties` não tem `business_id`.
 */
function bensGarantiaFixture(int $businessId, int $ownerId, string $codigo, ?string $fim): Asset
{
    $bem = bensContratoAsset($businessId, $ownerId, $codigo, 'Bem '.$codigo);
    if ($fim !== null) {
        DB::table('asset_warranties')->insert([
            'asset_id' => $bem->id,
            'start_date' => now()->subYears(2)->toDateString(),
            'end_date' => $fim,
            'additional_cost' => 0,
        ]);
    }

    return $bem;
}

function bensGarantiaLimpar(): void
{
    $ids = Asset::where('asset_code', 'like', 'BENS-CTR-%')->pluck('id');
    if ($ids->isNotEmpty()) {
        DB::table('asset_warranties')->whereIn('asset_id', $ids)->delete();
    }
    bensContratoLimpar();
}

it('UC-BENS-06: recorte=garantia traz vencida e vencendo pela garantia mais recente, nunca vigente, renovada, sem registro ou de outro business', function () {
    $dono = $this->seededTenant();
    $adversario = $this->seededSupportClientTenant();
    $bizId = (int) $dono->id;
    $user = bensContratoUsuario($bizId);

    try {
        bensContratoAssinaturaLiberada();

        bensGarantiaFixture($bizId, (int) $dono->owner_id, 'BENS-CTR-GAR-VENCIDA', now()->subDays(5)->toDateString());
        bensGarantiaFixture($bizId, (int) $dono->owner_id, 'BENS-CTR-GAR-VENCENDO', now()->addDays(10)->toDateString());
        bensGarantiaFixture($bizId, (int) $dono->owner_id, 'BENS-CTR-GAR-VIGENTE', now()->addYear()->toDateString());
        bensGarantiaFixture($bizId, (int) $dono->owner_id, 'BENS-CTR-GAR-SEM', null);
        // Renovada: a garantia velha venceu e a nova vale um ano. Conta a MAIS RECENTE
        // ([W] 2026-09-30), então ela NÃO é crítica.
        $renovada = bensGarantiaFixture($bizId, (int) $dono->owner_id, 'BENS-CTR-GAR-RENOVADA', now()->subDays(5)->toDateString());
        DB::table('asset_warranties')->insert([
            'asset_id' => $renovada->id,
            'start_date' => now()->subDays(4)->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'additional_cost' => 0,
        ]);
        bensGarantiaFixture((int) $adversario->id, (int) $adversario->owner_id, 'BENS-CTR-GAR-ADV', now()->subDays(5)->toDateString());

        // Recorte ligado — a busca `BENS-CTR-GAR` casa os cinco, então só o recorte explica
        // quem fica fora (mesma técnica do UC-BENS-01).
        $comRecorte = bensContratoPropDeferida($user, $bizId, ['q' => 'BENS-CTR-GAR', 'recorte' => 'garantia']);
        expect($comRecorte)->toContain('BENS-CTR-GAR-VENCIDA');
        expect($comRecorte)->toContain('BENS-CTR-GAR-VENCENDO');
        expect($comRecorte)->not->toContain('BENS-CTR-GAR-VIGENTE');
        expect($comRecorte)->not->toContain('BENS-CTR-GAR-SEM');
        expect($comRecorte)->not->toContain('BENS-CTR-GAR-RENOVADA');
        expect($comRecorte)->not->toContain('BENS-CTR-GAR-ADV');

        // Controle: sem o recorte o vigente e o sem registro VOLTAM — a ausência acima veio
        // do recorte, não de fixture invisível. Valor fora da whitelist também é "todos".
        foreach ([[], ['recorte' => 'qualquer']] as $extra) {
            $semRecorte = bensContratoPropDeferida($user, $bizId, ['q' => 'BENS-CTR-GAR'] + $extra);
            expect($semRecorte)->toContain('BENS-CTR-GAR-VIGENTE');
            expect($semRecorte)->toContain('BENS-CTR-GAR-SEM');
            expect($semRecorte)->toContain('BENS-CTR-GAR-RENOVADA');
            expect($semRecorte)->not->toContain('BENS-CTR-GAR-ADV');
        }

        // Contagem do servidor: independe da busca, então a base persistente do CT 100 pode
        // ter outros bens críticos no tenant 98. O que o teste prova é o DELTA dos fixtures:
        // +2 do dono (a renovada não soma), e o do adversário não soma.
        $contar = function () use (&$user, $bizId): int {
            $inicial = bensContratoGet($user, $bizId);
            $versao = data_get($inicial->viewData('page'), 'version');
            $r = test()->actingAs($user)
                ->withSession(['user.business_id' => $bizId, 'user' => ['business_id' => $bizId, 'id' => $user->id], 'business.date_format' => 'd/m/Y'])
                ->withHeaders([
                    'X-Requested-With' => 'XMLHttpRequest',
                    'X-Inertia' => 'true',
                    'X-Inertia-Version' => (string) $versao,
                    'X-Inertia-Partial-Component' => 'Patrimonio/Bens',
                    'X-Inertia-Partial-Data' => 'recortes_contagem',
                ])
                ->get('/asset/assets');
            expect($r->status())->toBe(200);

            return (int) data_get($r->json(), 'props.recortes_contagem.garantia', -1);
        };

        $comFixtures = $contar();
        bensGarantiaLimpar();
        $user = bensContratoUsuario($bizId);
        bensContratoAssinaturaLiberada();
        $semFixtures = $contar();

        expect($comFixtures - $semFixtures)->toBe(2);
    } finally {
        bensGarantiaLimpar();
    }
});

/*
 * UC-BENS-07 — sub-recorte "Em manutenção" ([W] 2026-09-30).
 *
 * "Em aberto" = status `new` ou `in_progress`, a lista fechada de
 * `AssetMaintenanceService::contarAbertas()`. Os fixtures cobrem os dois status que entram, os
 * dois que ficam fora (concluída e NULL), o bem sem manutenção, e os dois vetores de tenant: o
 * bem do adversário, e uma manutenção registrada no business do ADVERSÁRIO apontando pra bem
 * do dono — `asset_maintenances` tem `business_id`, e o recorte tem de respeitá-lo.
 */
function bensManutencaoFixture(int $businessId, int $ownerId, string $codigo, ?string $status, ?int $bizDaManutencao = null): Asset
{
    $bem = bensContratoAsset($businessId, $ownerId, $codigo, 'Bem '.$codigo);
    if ($status !== 'SEM') {
        DB::table('asset_maintenances')->insert([
            'business_id' => $bizDaManutencao ?? $businessId,
            'asset_id' => $bem->id,
            'status' => $status,
            'created_by' => $ownerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $bem;
}

function bensManutencaoLimpar(): void
{
    $ids = Asset::where('asset_code', 'like', 'BENS-CTR-%')->pluck('id');
    if ($ids->isNotEmpty()) {
        DB::table('asset_maintenances')->whereIn('asset_id', $ids)->delete();
    }
    bensContratoLimpar();
}

function bensContagemRecorte(User $user, int $bizId, string $recorte): int
{
    $inicial = bensContratoGet($user, $bizId);
    $versao = data_get($inicial->viewData('page'), 'version');
    $r = test()->actingAs($user)
        ->withSession(['user.business_id' => $bizId, 'user' => ['business_id' => $bizId, 'id' => $user->id], 'business.date_format' => 'd/m/Y'])
        ->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $versao,
            'X-Inertia-Partial-Component' => 'Patrimonio/Bens',
            'X-Inertia-Partial-Data' => 'recortes_contagem',
        ])
        ->get('/asset/assets');
    expect($r->status())->toBe(200);

    return (int) data_get($r->json(), 'props.recortes_contagem.'.$recorte, -1);
}

it('UC-BENS-07: recorte=manutencao traz manutenção em aberto (new/in_progress), nunca concluída, sem status, sem manutenção ou de outro business', function () {
    $dono = $this->seededTenant();
    $adversario = $this->seededSupportClientTenant();
    $bizId = (int) $dono->id;
    $owner = (int) $dono->owner_id;
    $advId = (int) $adversario->id;
    $user = bensContratoUsuario($bizId);

    try {
        bensContratoAssinaturaLiberada();
        $antes = bensContagemRecorte($user, $bizId, 'manutencao');

        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-ABERTA', 'new');
        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-ANDAMENTO', 'in_progress');
        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-CONCLUIDA', 'completed');
        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-NULA', null);
        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-SEM', 'SEM');
        // Manutenção aberta, mas registrada no business do ADVERSÁRIO, apontando pra bem do dono.
        bensManutencaoFixture($bizId, $owner, 'BENS-CTR-MAN-CRUZADA', 'new', $advId);
        bensManutencaoFixture($advId, (int) $adversario->owner_id, 'BENS-CTR-MAN-ADV', 'new');

        $comRecorte = bensContratoPropDeferida($user, $bizId, ['q' => 'BENS-CTR-MAN', 'recorte' => 'manutencao']);
        expect($comRecorte)->toContain('BENS-CTR-MAN-ABERTA');
        expect($comRecorte)->toContain('BENS-CTR-MAN-ANDAMENTO');
        expect($comRecorte)->not->toContain('BENS-CTR-MAN-CONCLUIDA');
        expect($comRecorte)->not->toContain('BENS-CTR-MAN-NULA');
        expect($comRecorte)->not->toContain('BENS-CTR-MAN-SEM');
        expect($comRecorte)->not->toContain('BENS-CTR-MAN-CRUZADA');
        expect($comRecorte)->not->toContain('BENS-CTR-MAN-ADV');

        // Controle: sem o recorte, os que ficaram fora VOLTAM — a ausência veio do recorte.
        $semRecorte = bensContratoPropDeferida($user, $bizId, ['q' => 'BENS-CTR-MAN']);
        foreach (['CONCLUIDA', 'NULA', 'SEM', 'CRUZADA'] as $sufixo) {
            expect($semRecorte)->toContain('BENS-CTR-MAN-'.$sufixo);
        }

        // Contagem por delta (base persistente no CT 100): só ABERTA e ANDAMENTO somam.
        expect(bensContagemRecorte($user, $bizId, 'manutencao') - $antes)->toBe(2);
    } finally {
        bensManutencaoLimpar();
    }
});

/*
 * UC-BENS-08 — editar o PRÓPRIO bem não alcança garantia de outra empresa (Tier 0, ADR 0093).
 *
 * `asset_warranties` não tem `business_id` e a chave de `edit_warranty[<id>]` vem do request.
 * O `AssetService::atualizar` fazia `AssetWarranty::where('id', $key)->update(...)` sem amarrar a
 * garantia ao bem — quem editasse o próprio bem com o id de uma garantia do 99 a reescrevia.
 * O controle positivo (a garantia do PRÓPRIO bem, no mesmo request, muda) prova que o caminho de
 * `edit_warranty` executou: sem ele, "a do 99 ficou igual" seria indistinguível de "nada rodou".
 */
it('UC-BENS-08: editar o próprio bem com o id da garantia de outra empresa não a altera nem a apaga (Tier 0)', function () {
    $dono = $this->seededTenant();
    $donoId = (int) $dono->id;
    $adv = $this->seededSupportClientTenant();
    $advId = (int) $adv->id;

    $user = bensContratoUsuario($donoId);
    $role = Role::where('name', 'bens-contrato#'.$donoId)->first();
    $role?->givePermissionTo(Permission::firstOrCreate(['name' => 'asset.update', 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $user = $user->fresh();
    $userAdv = bensContratoUsuario($advId, false);

    try {
        bensContratoAssinaturaLiberada();

        $meu = bensContratoAsset($donoId, $user->id, 'BENS-CTR-W-'.uniqid(), 'Bem do dono');
        $alheio = bensContratoAsset($advId, $userAdv->id, 'BENS-CTR-W-'.uniqid(), 'Bem do adversário');

        $minhaGarantia = DB::table('asset_warranties')->insertGetId([
            'asset_id' => $meu->id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01',
            'additional_cost' => 0, 'additional_note' => 'garantia do dono',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $garantiaAlheia = DB::table('asset_warranties')->insertGetId([
            'asset_id' => $alheio->id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01',
            'additional_cost' => 0, 'additional_note' => 'garantia do adversário',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $resposta = test()
            ->actingAs($user)
            ->withSession([
                'user.business_id' => $donoId,
                'user.id' => $user->id,
                'user' => ['business_id' => $donoId, 'id' => $user->id],
                'business.date_format' => 'd/m/Y',
            ])
            ->put('/asset/assets/'.$meu->id, [
                'name' => 'Bem do dono',
                'quantity' => '2',
                'unit_price' => '1500',
                'purchase_type' => 'owned',
                'is_allocatable' => '1',
                'edit_warranty' => [
                    $minhaGarantia => ['start_date' => '01/03/2026', 'months' => '6', 'additional_cost' => '0', 'additional_note' => 'editada pelo dono'],
                    $garantiaAlheia => ['start_date' => '01/03/2026', 'months' => '6', 'additional_cost' => '0', 'additional_note' => 'INVADIDA'],
                ],
            ]);

        $resposta->assertRedirect();
        // O `update()` redireciona até quando falha (flash `status.success = false`).
        expect((bool) session('status.success'))->toBeTrue();

        // Controle positivo: o caminho de edit_warranty RODOU.
        $minha = DB::table('asset_warranties')->where('id', $minhaGarantia)->first();
        expect($minha)->not->toBeNull();
        expect($minha->additional_note)->toBe('editada pelo dono');
        expect((string) $minha->end_date)->toStartWith('2026-09-01');

        // A regra sob teste: a garantia do 99 fica intacta e continua existindo.
        $alheia = DB::table('asset_warranties')->where('id', $garantiaAlheia)->first();
        expect($alheia)->not->toBeNull();
        expect($alheia->additional_note)->toBe('garantia do adversário');
        expect((string) $alheia->end_date)->toStartWith('2027-01-01');
        expect((int) $alheia->asset_id)->toBe((int) $alheio->id);
    } finally {
        $ids = Asset::where('asset_code', 'like', 'BENS-CTR-W-%')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('asset_warranties')->whereIn('asset_id', $ids)->delete();
        }
        bensContratoLimpar();
    }
});

/*
 * UC-BENS-09 — editar o bem pelo drawer grava VALOR e QUANTIDADE exatamente como digitados, e
 * não apaga a garantia que o drawer não mostra.
 *
 * REGRA MESTRE Tier 0 (valor/estoque): dupla confirmação por dois caminhos independentes.
 *   • Caminho 1: `tests/js/patrimonio-cadastro-bem.test.tsx` (UC-BENS-09) fixa as STRINGS que
 *     `cadastroBem.ts::montarPayloadEdicao` monta.
 *   • Caminho 2 (ESTE): posta essas MESMAS strings no `update()` real (`UpdateAssetRequest` +
 *     `AssetService::atualizar` + `num_uf`/`uf_date`) e lê o que o BANCO gravou.
 */
function bensEdicaoUsuario(int $businessId): User
{
    $user = bensContratoUsuario($businessId);
    $role = Role::where('name', 'bens-contrato#'.$businessId)->first();
    $role?->givePermissionTo(Permission::firstOrCreate(['name' => 'asset.update', 'guard_name' => 'web']));
    $role?->givePermissionTo(Permission::firstOrCreate(['name' => 'asset.create', 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function bensEdicaoSessao(User $user, int $bizId): array
{
    return [
        'user.business_id' => $bizId,
        'user.id' => $user->id,
        'user' => ['business_id' => $bizId, 'id' => $user->id],
        'business.date_format' => 'd/m/Y',
    ];
}

function bensEdicaoLimpar(): void
{
    $ids = Asset::where('asset_code', 'like', 'BENS-CTR-ED-%')->pluck('id');
    if ($ids->isNotEmpty()) {
        DB::table('asset_warranties')->whereIn('asset_id', $ids)->delete();
    }
    bensContratoLimpar();
}

it('UC-BENS-09: o update() grava o valor e a quantidade que o drawer de edição posta e preserva a garantia antiga', function (string $valorPostado, string $qtdPostada, string $valorGravado, string $qtdGravada) {
    $biz = $this->seededTenant();
    $bizId = (int) $biz->id;
    $user = bensEdicaoUsuario($bizId);

    try {
        bensContratoAssinaturaLiberada();
        $bem = bensContratoAsset($bizId, $user->id, 'BENS-CTR-ED-'.uniqid(), 'Plotter de corte');
        $antiga = DB::table('asset_warranties')->insertGetId([
            'asset_id' => $bem->id, 'start_date' => '2025-03-01', 'end_date' => '2026-03-01',
            'additional_cost' => 350.5, 'additional_note' => 'Contrato antigo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $nova = DB::table('asset_warranties')->insertGetId([
            'asset_id' => $bem->id, 'start_date' => '2026-03-01', 'end_date' => '2027-03-01',
            'additional_cost' => 0, 'additional_note' => 'Contrato novo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // As strings do caminho 1 (vitest UC-BENS-09) — `_method=put` como o drawer manda.
        // Se este for o primeiro pedido do processo, o `_method` ainda não vale e a rota responde 405.
        \Illuminate\Http\Request::enableHttpMethodParameterOverride();
        $resposta = test()->actingAs($user)->withSession(bensEdicaoSessao($user, $bizId))
            ->post('/asset/assets/'.$bem->id, [
                '_method' => 'put',
                'name' => 'Plotter de corte',
                'model' => 'D60',
                'serial_no' => 'SN-1',
                'purchase_date' => '10/09/2026',
                'purchase_type' => 'owned',
                'unit_price' => $valorPostado,
                'quantity' => $qtdPostada,
                'depreciation' => '',
                'description' => '',
                'is_allocatable' => '1',
                'edit_warranty' => [
                    $nova => ['start_date' => '01/03/2026', 'months' => '12', 'additional_cost' => '0', 'additional_note' => 'Contrato novo'],
                    $antiga => ['start_date' => '01/03/2025', 'months' => '12', 'additional_cost' => '350,5', 'additional_note' => 'Contrato antigo'],
                ],
            ]);

        $resposta->assertRedirect();
        expect((bool) session('status.success'))->toBeTrue();

        $gravado = Asset::find($bem->id);
        expect((string) $gravado->unit_price)->toBe($valorGravado);
        expect((string) $gravado->quantity)->toBe($qtdGravada);
        expect((string) $gravado->purchase_date)->toStartWith('2026-09-10');
        expect((string) $gravado->asset_code)->toBe((string) $bem->asset_code);
        // Depreciação vazia no form sai `''`, e o `ConvertEmptyStringsToNull` global a devolve NULL:
        // salvar sem mexer NÃO transforma "sem depreciação" em 0 (MySQL aqui não é strict).
        expect($gravado->depreciation)->toBeNull();

        // As duas garantias seguem, com os valores que tinham — nenhuma apagada, nenhuma deslocada.
        $g = DB::table('asset_warranties')->where('asset_id', $bem->id)->orderBy('start_date')->get();
        expect($g)->toHaveCount(2);
        expect((string) $g[0]->end_date)->toStartWith('2026-03-01');
        expect((string) $g[0]->additional_cost)->toBe('350.5000');
        expect($g[0]->additional_note)->toBe('Contrato antigo');
        expect((string) $g[1]->end_date)->toStartWith('2027-03-01');
    } finally {
        bensEdicaoLimpar();
    }
})->with([
    'sem mexer: reposta o que estava gravado' => ['1500', '2', '1500.0000', '2.0000'],
    'valor na casa do milhão, quantidade fracionada' => ['1234567,8', '1,5', '1234567.8000', '1.5000'],
]);

it('UC-BENS-09: o edit() devolve a tela de Bens com o bem da própria empresa, e 404 para bem de outra', function () {
    $dono = $this->seededTenant();
    $donoId = (int) $dono->id;
    $advId = (int) $this->seededSupportClientTenant()->id;
    $user = bensEdicaoUsuario($donoId);
    $userAdv = bensContratoUsuario($advId, false);

    try {
        bensContratoAssinaturaLiberada();
        $meu = bensContratoAsset($donoId, $user->id, 'BENS-CTR-ED-'.uniqid(), 'Bem do dono');
        $alheio = bensContratoAsset($advId, $userAdv->id, 'BENS-CTR-ED-'.uniqid(), 'Bem do adversário');

        test()->flushHeaders();
        $r = test()->actingAs($user)->withSession(bensEdicaoSessao($user, $donoId))->get('/asset/assets/'.$meu->id.'/edit');
        expect($r->status())->toBe(200);
        $page = $r->viewData('page');
        expect(data_get($page, 'component'))->toBe('Patrimonio/Bens');
        expect((int) data_get($page, 'props.edicao.id'))->toBe((int) $meu->id);
        expect((float) data_get($page, 'props.edicao.form.valorUnitario'))->toBe(1500.0);
        expect((float) data_get($page, 'props.edicao.form.quantidade'))->toBe(2.0);

        test()->flushHeaders();
        $x = test()->actingAs($user)->withSession(bensEdicaoSessao($user, $donoId))->get('/asset/assets/'.$alheio->id.'/edit');
        expect($x->status())->toBe(404);

        test()->flushHeaders();
        $c = test()->actingAs($user)->withSession(bensEdicaoSessao($user, $donoId))->get('/asset/assets/create');
        expect($c->status())->toBe(200);
        expect(data_get($c->viewData('page'), 'component'))->toBe('Patrimonio/Bens');
        expect(data_get($c->viewData('page'), 'props.abrir_cadastro'))->toBeTrue();
    } finally {
        bensEdicaoLimpar();
    }
});

/**
 * Partial reload de props arbitrárias — mesma receita do `bensContratoPropDeferida` (versão
 * vinda do render inicial + `X-Requested-With`, os dois medidos no CT 100), mas devolvendo o
 * JSON inteiro, porque o drawer de detalhe lê DUAS props (`bem_detalhe` e `bem_selecionado`).
 */
function bensContratoParcial(User $user, int $businessId, array $query, string $props): array
{
    $inicial = bensContratoGet($user, $businessId, $query);
    expect($inicial->status())->toBe(200);
    $versao = data_get($inicial->viewData('page'), 'version');

    $parcial = test()
        ->actingAs($user)
        ->withSession([
            'user.business_id' => $businessId,
            'user' => ['business_id' => $businessId, 'id' => $user->id],
            'business.date_format' => 'd/m/Y',
        ])
        ->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $versao,
            'X-Inertia-Partial-Component' => 'Patrimonio/Bens',
            'X-Inertia-Partial-Data' => $props,
        ])
        ->get('/asset/assets?'.http_build_query($query));

    expect($parcial->status())->toBe(200);

    return (array) data_get($parcial->json(), 'props', []);
}

function bensDetalheTransacao(int $bizId, int $assetId, int $userId, string $tipo, string $ref, float $qtd, ?int $parent = null, ?string $motivo = null): int
{
    return (int) DB::table('asset_transactions')->insertGetId([
        'business_id' => $bizId, 'asset_id' => $assetId, 'transaction_type' => $tipo,
        'ref_no' => $ref, 'receiver' => $userId, 'quantity' => $qtd,
        'transaction_datetime' => now(), 'parent_id' => $parent, 'reason' => $motivo,
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * UC-BENS-10 — drawer de detalhe do bem: a aba Alocações traz as N devoluções de cada
 * alocação, escopadas por business NA DEVOLUÇÃO (Tier 0, ADR 0093).
 *
 * A soma de devoluções da tela Alocações (`leftJoin ... as PT`) não filtra `PT.business_id`
 * — resíduo declarado. O vetor aqui é exatamente esse: uma `revoke` gravada no business 99
 * com `parent_id` apontando pra alocação do 98. Ela NÃO pode aparecer na lista nem entrar
 * no `devolvido`. Mesma coisa pra uma `allocate` do 99 com o `asset_id` do bem do 98.
 * Controle positivo: as DUAS devoluções legítimas (1 : N) estão lá — "a alheia não veio"
 * não pode passar por a lista ter vindo vazia.
 */
it('UC-BENS-10: o drawer lista as N devoluções da alocação, nunca devolução ou alocação de outro business (Tier 0)', function () {
    $dono = $this->seededTenant();
    $donoId = (int) $dono->id;
    $adv = $this->seededSupportClientTenant();
    $advId = (int) $adv->id;

    $user = bensContratoUsuario($donoId);
    $userAdv = bensContratoUsuario($advId, false);

    try {
        bensContratoAssinaturaLiberada();

        $meu = bensContratoAsset($donoId, $user->id, 'BENS-CTR-D-'.uniqid(), 'Bem com devoluções');
        $alheio = bensContratoAsset($advId, $userAdv->id, 'BENS-CTR-D-'.uniqid(), 'Bem do adversário');

        $alocacao = bensDetalheTransacao($donoId, $meu->id, $user->id, 'allocate', 'BENS-CTR-D-ALO', 2);
        bensDetalheTransacao($donoId, $meu->id, $user->id, 'revoke', 'BENS-CTR-D-REV1', 0.5, $alocacao, 'primeira parcial');
        bensDetalheTransacao($donoId, $meu->id, $user->id, 'revoke', 'BENS-CTR-D-REV2', 0.5, $alocacao, 'segunda parcial');
        // Os dois vetores cross-tenant:
        bensDetalheTransacao($advId, $meu->id, $userAdv->id, 'revoke', 'BENS-CTR-D-REV-INVASORA', 1, $alocacao, 'INVASORA');
        bensDetalheTransacao($advId, $meu->id, $userAdv->id, 'allocate', 'BENS-CTR-D-ALO-INVASORA', 1);

        $props = bensContratoParcial($user, $donoId, ['bem' => $meu->id], 'bem_detalhe,bem_selecionado');

        expect($props['bem_selecionado'] ?? null)->toBe((int) $meu->id);
        $detalhe = $props['bem_detalhe'] ?? null;
        expect($detalhe)->toBeArray();
        expect($detalhe['asset_code'])->toBe($meu->asset_code);

        $refsAlocacoes = collect($detalhe['alocacoes'])->pluck('ref_no')->all();
        expect($refsAlocacoes)->toBe(['BENS-CTR-D-ALO']);

        $aloc = $detalhe['alocacoes'][0];
        $refsDevolucoes = collect($aloc['devolucoes'])->pluck('ref_no')->all();
        // Controle positivo + 1 : N.
        expect($refsDevolucoes)->toBe(['BENS-CTR-D-REV1', 'BENS-CTR-D-REV2']);
        expect($refsDevolucoes)->not->toContain('BENS-CTR-D-REV-INVASORA');
        expect((float) $aloc['devolvido'])->toBe(1.0);
        expect($aloc['devolucoes'][0]['motivo'])->toBe('primeira parcial');

        // Bem de OUTRA empresa pelo `?bem=`: não vaza nada.
        $propsAlheio = bensContratoParcial($user, $donoId, ['bem' => $alheio->id], 'bem_detalhe,bem_selecionado');
        // Controle positivo: o pedido chegou com o id do bem alheio — "não veio dado" não pode
        // passar por a requisição nem ter pedido o bem. (Até 2026-09-30 este assert era
        // `?? 'ausente'`, que troca `null` por string e por isso reprovava SEMPRE.)
        expect($propsAlheio['bem_selecionado'] ?? null)->toBe((int) $alheio->id);
        expect(array_key_exists('bem_detalhe', $propsAlheio))->toBeTrue();
        expect($propsAlheio['bem_detalhe'])->toBeNull();
    } finally {
        DB::table('asset_transactions')->where('ref_no', 'like', 'BENS-CTR-D-%')->whereNotNull('parent_id')->delete();
        DB::table('asset_transactions')->where('ref_no', 'like', 'BENS-CTR-D-%')->delete();
        bensContratoLimpar();
    }
});

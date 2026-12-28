<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

// @covers-us US-SUPER-001

/**
 * Contrato da tela `/superadmin/business` (lista de negócios) — onda SA-O2.
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/Index.casos.md
 *   memory/requisitos/Superadmin/RUNBOOK-negocios.md
 *
 * ⚠️ SKIP em SQLite: a tela precisa do schema UltimatePOS real. Em sqlite estes casos PULAM e
 * o arquivo sai exit 0 sem provar nada — leia *assertions*, não "0 failed" (LC-13).
 *
 * @see Modules/Superadmin/Http/Controllers/BusinessController::index()
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md §exceções Superadmin
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: /superadmin/business requer schema MySQL UltimatePOS.');
    }
    if (! Schema::hasTable('users') || ! Schema::hasTable('business') || ! Schema::hasTable('permissions')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode migrations primeiro.');
    }

    // O gate de ROTA é o middleware `Superadmin`, que compara o USERNAME com
    // `config('constants.administrator_usernames')` — não é Spatie nem Bouncer.
    config(['constants.administrator_usernames' => 'neg_superadmin_test']);
});

/** Tenant do teste. NUNCA biz=4 (ROTA LIVRE, produção) — ADR 0358. */
const BIZ_NEG = 98;

function negOperadora(): int
{
    return app(\App\Services\Support\SupportAccessService::class)->operatorBusinessId();
}

function negSuperadmin(): User
{
    Business::firstOrCreate(['id' => BIZ_NEG], ['name' => 'Tenant fictício negócios', 'currency_id' => 1]);

    $user = User::firstOrCreate(
        ['username' => 'neg_superadmin_test'],
        [
            'email' => 'neg_superadmin@test.local',
            'password' => bcrypt('secret'),
            'business_id' => BIZ_NEG,
            'first_name' => 'Neg',
            'last_name' => 'Superadmin',
        ]
    );

    $permission = Permission::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);

    if (! $user->hasPermissionTo('superadmin')) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

function negAdminDeNegocio(): User
{
    Business::firstOrCreate(['id' => BIZ_NEG], ['name' => 'Tenant fictício negócios', 'currency_id' => 1]);

    $user = User::firstOrCreate(
        ['username' => 'neg_admin_test'],
        [
            'email' => 'neg_admin@test.local',
            'password' => bcrypt('secret'),
            'business_id' => BIZ_NEG,
            'first_name' => 'Admin',
            'last_name' => 'Negocio',
        ]
    );

    $user->syncRoles([]);
    $user->syncPermissions([]);

    return $user;
}

// ── UC-SANEG-01 · responde Inertia, não DataTables ──────────────────────────

it('UC-SANEG-01 · /superadmin/business responde Inertia com o componente da tela nova', function () {
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('superadmin/Negocios/Index')
            ->has('filtros')
        );
});

// ── UC-SANEG-02 · 1 negócio = 1 linha, e o total não mente ──────────────────

it('UC-SANEG-02 · o total da lista bate com a contagem real de negócios', function () {
    // O payload é privado; o contrato observável é a prop. Pede a página deferred.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $resposta = $this->actingAs(negSuperadmin())->get('/superadmin/business', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'negocios',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ]);

    $resposta->assertOk();

    $total = $resposta->json('props.negocios.total');
    $linhas = $resposta->json('props.negocios.linhas');

    // Sem filtro, o total tem que ser a contagem CRUA de clientes (toda empresa menos a operadora). Se alguém reintroduzir um
    // join 1-para-N sem subquery, o número infla e este caso cai.
    expect($total)->toBe(DB::table('business')->where('id', '!=', negOperadora())->count());

    // E a página não repete negócio — a assinatura entra pela mais recente, não por todas.
    $ids = collect($linhas)->pluck('id');
    expect($ids->unique()->count())->toBe($ids->count());
});

// ── UC-SANEG-03 · admin barrado ENQUANTO superadmin passa ───────────────────

it('UC-SANEG-03 · admin de negócio é barrado enquanto o superadmin passa', function () {
    $barrado = $this->actingAs(negAdminDeNegocio())->get('/superadmin/business');
    expect($barrado->getStatusCode())->toBeIn([302, 403]);

    $this->actingAs(negSuperadmin())->get('/superadmin/business')->assertOk();
});

// ── UC-SANEG-04 · cross-tenant intencional ──────────────────────────────────

it('UC-SANEG-04 · a lista cobre negócio de todos os business, não só o do usuário', function () {
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $resposta = $this->actingAs(negSuperadmin())->get('/superadmin/business', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'negocios',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ]);

    $resposta->assertOk();

    // Cross-tenant é INTENCIONAL aqui (ADR 0093 §exceções). Este caso impede que alguém
    // "conserte" a tela aplicando escopo de tenant: com escopo, o total cairia pra 1.
    expect($resposta->json('props.negocios.total'))->toBe(DB::table('business')->where('id', '!=', negOperadora())->count())
        ->and($resposta->json('props.negocios.total'))->toBeGreaterThanOrEqual(2);
});

// ── UC-SANEG-05 · filtro fora da lista não chega na query ───────────────────

it('UC-SANEG-05 · valor de filtro fora da lista é descartado', function () {
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business?sistema=DROP&contrato=qualquer&uso=x&ordem=id')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filtros.sistema', null)
            ->where('filtros.contrato', null)
            ->where('filtros.uso', null)
            ->where('filtros.ordem', 'uso')
        );
});

// ── UC-SANEG-06 · busca por número só com dígito puro ───────────────────────

it('UC-SANEG-06 · a busca preserva o termo digitado nos filtros', function () {
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business?q=12+anos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filtros.q', '12 anos'));

    // Dígito puro é o único caso em que o id entra na comparação (ctype_digit no controller).
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business?q=12')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filtros.q', '12'));
});

// ── UC-SANEG-07 · o drawer é estado da lista, não outra tela ────────────────

it('UC-SANEG-07 · o detalhe vem por partial reload, sem rota de pagina nova', function () {
    $negocio = DB::table('business')->orderBy('id')->first();

    if ($negocio === null) {
        $this->markTestSkipped('sem negocio pra abrir.');
    }

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    // O drawer e a MESMA rota da lista com `?negocio=<id>` — se virar rota propria, o
    // componente muda e este caso cai.
    $resposta = $this->actingAs(negSuperadmin())->get('/superadmin/business?negocio='.$negocio->id, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'detalhe,aberto',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ]);

    $resposta->assertOk();

    expect($resposta->json('props.aberto'))->toBe((int) $negocio->id)
        ->and($resposta->json('props.detalhe.id'))->toBe((int) $negocio->id)
        ->and($resposta->json('props.detalhe.historico'))->toBeArray();

    // Sem `?negocio`, nao ha detalhe — e o que o `esc` produz ao fechar.
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('aberto', null));
});

// ── UC-SANEG-08 · o drawer não inventa o que o dado não liga ────────────────

it('UC-SANEG-08 · o detalhe nao traz valor recorrente e trata teto 0 como ilimitado', function () {
    $negocio = DB::table('business')->orderBy('id')->first();

    if ($negocio === null) {
        $this->markTestSkipped('sem negocio pra abrir.');
    }

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $resposta = $this->actingAs(negSuperadmin())->get('/superadmin/business?negocio='.$negocio->id, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ]);

    $resposta->assertOk();
    $detalhe = $resposta->json('props.detalhe');

    // NAO existe FK ligando a cobranca (rb_subscriptions -> contacts do biz=1) ao business.
    // Casar por nome acerta 4 de 109 — entao o payload nao carrega valor nenhum. Se alguem
    // adicionar um campo de valor aqui sem resolver o vinculo, este caso cai.
    foreach (['mrr', 'valor', 'recorrencia', 'valor_mensal'] as $proibido) {
        expect($detalhe)->not->toHaveKey($proibido);
    }

    // O uso vem sempre com os 3 eixos, e `teto` distingue os tres estados possiveis:
    // null = sem pacote vigente · 0 = ILIMITADO (convencao UltimatePOS) · >0 = teto real.
    expect($detalhe['uso'])->toBeArray()->toHaveCount(3);

    foreach ($detalhe['uso'] as $eixo) {
        expect($eixo)->toHaveKeys(['rotulo', 'usado', 'teto'])
            ->and($eixo['usado'])->toBeInt();

        if ($eixo['teto'] !== null) {
            expect($eixo['teto'])->toBeInt()->toBeGreaterThanOrEqual(0);
        }
    }
});

// ── UC-SANEG-09 · a página show virou o drawer ─────────────────────────────

it('UC-SANEG-09 · /superadmin/business/{id} redireciona para o drawer da lista', function () {
    negSuperadmin();

    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business/'.BIZ_NEG)
        ->assertRedirect('/superadmin/business?negocio='.BIZ_NEG);
});

// ── UC-SANEG-10 · o drawer carrega o que a página show mostrava ─────────────

it('UC-SANEG-10 · o detalhe traz cadastro, locais e usuarios, sem o superadmin logado nem agente de comissao', function () {
    $superadmin = negSuperadmin();

    $comum = User::firstOrCreate(
        ['username' => 'neg_usuario_comum_test'],
        ['email' => 'neg_comum@test.local', 'password' => bcrypt('secret'), 'business_id' => BIZ_NEG, 'first_name' => 'Comum', 'is_cmmsn_agnt' => 0]
    );
    $agente = User::firstOrCreate(
        ['username' => 'neg_agente_test'],
        ['email' => 'neg_agente@test.local', 'password' => bcrypt('secret'), 'business_id' => BIZ_NEG, 'first_name' => 'Agente', 'is_cmmsn_agnt' => 1]
    );
    DB::table('users')->where('id', $agente->id)->update(['is_cmmsn_agnt' => 1, 'business_id' => BIZ_NEG]);
    DB::table('users')->where('id', $comum->id)->update(['is_cmmsn_agnt' => 0, 'business_id' => BIZ_NEG]);

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $detalhe = $this->actingAs($superadmin)->get('/superadmin/business?negocio='.BIZ_NEG, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ])->assertOk()->json('props.detalhe');

    expect($detalhe)->toHaveKeys(['cadastro', 'locais', 'usuarios'])
        ->and($detalhe['cadastro'])->toHaveKeys(['moeda', 'imposto_1', 'imposto_2', 'fuso', 'criado_por', 'logo'])
        ->and($detalhe['locais'])->toHaveCount(DB::table('business_locations')->where('business_id', BIZ_NEG)->count())
        ->and($detalhe['usuarios']['pode_agir'])->toBeBool();

    $ids = array_column($detalhe['usuarios']['lista'], 'id');

    // Pré-condição anti-vácuo: a lista não está vazia, senão as ausências abaixo não provam nada.
    expect($ids)->toContain($comum->id);
    expect(in_array($superadmin->id, $ids, true))->toBeFalse();
    expect(in_array($agente->id, $ids, true))->toBeFalse();

    foreach ($detalhe['historico'] as $h) {
        expect($h)->toHaveKeys(['fim_teste', 'pago_via', 'transacao', 'lancada_em', 'lancada_por']);
    }
});

// ── UC-SANEG-11 · criar é o drawer da lista ─────────────────────────────────

it('UC-SANEG-11 · /superadmin/business/create redireciona para o drawer Novo negocio', function () {
    $this->actingAs(negSuperadmin())
        ->get('/superadmin/business/create')
        ->assertRedirect('/superadmin/business?novo=1');
});

// ── UC-SANEG-12 · as opções do formulário só vêm com o drawer aberto ───────

it('UC-SANEG-12 · formNovo so e montado com ?novo=1 e traz moedas, fusos, pacotes e gateways', function () {
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $cabecalhos = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'novo,formNovo',
        'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ];

    $fechado = $this->actingAs(negSuperadmin())->get('/superadmin/business', $cabecalhos)->assertOk();
    expect($fechado->json('props.novo'))->toBeFalse()
        ->and($fechado->json('props.formNovo'))->toBeNull();

    $aberto = $this->actingAs(negSuperadmin())->get('/superadmin/business?novo=1', $cabecalhos)->assertOk();
    $form = $aberto->json('props.formNovo');

    expect($aberto->json('props.novo'))->toBeTrue()
        ->and($form)->toHaveKeys(['moedas', 'moeda_padrao', 'fusos', 'fuso_padrao', 'pacotes', 'gateways'])
        ->and($form['moedas'])->not->toBeEmpty()
        ->and($form['fusos'])->toContain('America/Sao_Paulo');
});

// ── UC-SANEG-13 · duplicado e assinatura sem "pago via" voltam como erro do campo ─

it('UC-SANEG-13 · store recusa usuario e e-mail ja existentes e pacote sem pago via, sem criar nada', function () {
    $superadmin = negSuperadmin();
    $antes = DB::table('business')->count();
    $pacote = DB::table('packages')->value('id');
    // Só precisa passar no min:8 — a validação recusa antes por usuário/e-mail duplicado.
    // Em variável: o literal na linha de 'password' era lido pelo gitleaks como chave de API.
    $senhaFicticia = str_repeat('x', 12);

    $payload = [
        'name' => 'Negocio duplicado teste',
        'currency_id' => DB::table('currencies')->value('id'),
        'first_name' => 'Dono',
        'username' => $superadmin->username,
        'email' => $superadmin->email,
        'password' => $senhaFicticia,
        'city' => 'Cidade', 'state' => 'SC', 'zip_code' => '8800000', 'country' => 'Brasil',
    ];
    if ($pacote !== null) {
        $payload['package_id'] = $pacote;
    }

    $resposta = $this->actingAs($superadmin)->from('/superadmin/business?novo=1')->post('/superadmin/business', $payload);

    $erros = ['username', 'email'];
    if ($pacote !== null) {
        $erros[] = 'paid_via';
    }
    $resposta->assertRedirect('/superadmin/business?novo=1')->assertSessionHasErrors($erros);

    expect(DB::table('business')->count())->toBe($antes);
});

// ── UC-SANEG-14 · "Adicionar assinatura" do drawer grava pelo store() ───────

/** Pacote de fixture, criado e apagado pelo próprio caso (a base do CT 100 persiste). */
function negPacote(string $nome, bool $ativo): \Modules\Superadmin\Entities\Package
{
    return \Modules\Superadmin\Entities\Package::create([
        'name' => $nome, 'description' => 'fixture UC-SANEG-14',
        'location_count' => 1, 'user_count' => 3, 'product_count' => 0, 'invoice_count' => 0,
        'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0,
        'price' => 37.5, 'created_by' => 1, 'sort_order' => 999, 'is_active' => $ativo ? 1 : 0,
    ]);
}

it('UC-SANEG-14 · adicionar assinatura grava no negocio com o preco do pacote; pacote inativo e quem nao e superadmin sao barrados', function () {
    if (! Schema::hasTable('packages') || ! Schema::hasTable('subscriptions') || ! Schema::hasTable('system')) {
        $this->markTestSkipped('schema Superadmin ausente.');
    }

    $superadmin = negSuperadmin();
    $ativo = negPacote('Pacote UC-SANEG-14 ativo', true);
    $inativo = negPacote('Pacote UC-SANEG-14 inativo', false);
    $offlineAntes = DB::table('system')->where('key', 'enable_offline_payment')->value('value');
    DB::table('system')->updateOrInsert(['key' => 'enable_offline_payment'], ['value' => 1]);

    try {
        // O drawer recebe as opções: pacote ativo sim, inativo não, e a forma "offline".
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $detalhe = $this->actingAs($superadmin)->get('/superadmin/business?negocio='.BIZ_NEG, [
            'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
            'X-Inertia-Partial-Data' => 'detalhe', 'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
        ])->assertOk()->json('props.detalhe.opcoes_assinatura');
        $ids = array_column($detalhe['pacotes'], 'id');
        expect($ids)->toContain($ativo->id)->not->toContain($inativo->id)
            ->and(array_column($detalhe['gateways'], 'id'))->toContain('offline');

        $antes = DB::table('subscriptions')->where('business_id', BIZ_NEG)->count();

        // Recusas: pacote inativo, e admin de negócio. Nada é gravado.
        $this->actingAs($superadmin)->from('/superadmin/business?negocio='.BIZ_NEG)
            ->post('/superadmin/superadmin-subscription', ['business_id' => BIZ_NEG, 'package_id' => $inativo->id, 'paid_via' => 'offline'])
            ->assertSessionHasErrors(['package_id']);
        $barrado = $this->actingAs(negAdminDeNegocio())
            ->post('/superadmin/superadmin-subscription', ['business_id' => BIZ_NEG, 'package_id' => $ativo->id, 'paid_via' => 'offline']);
        expect($barrado->getStatusCode())->toBeIn([302, 403])
            ->and(DB::table('subscriptions')->where('business_id', BIZ_NEG)->count())->toBe($antes);

        // Gravação: o valor vem do pacote, não da tela. O grupo /superadmin não passa pelo
        // SetSessionData; em produção `user.id` vem da sessão do login (created_id), e o teste a monta
        // como o SuperadminPacotesContratoTest já faz.
        $this->actingAs($superadmin)->withSession(['user.id' => $superadmin->id])->from('/superadmin/business?negocio='.BIZ_NEG)
            ->post('/superadmin/superadmin-subscription', [
                'business_id' => BIZ_NEG, 'package_id' => $ativo->id, 'paid_via' => 'offline', 'payment_transaction_id' => 'UC-SANEG-14',
            ])->assertRedirect('/superadmin/business?negocio='.BIZ_NEG)->assertSessionHasNoErrors();

        $nova = DB::table('subscriptions')->where('business_id', BIZ_NEG)->where('payment_transaction_id', 'UC-SANEG-14')->first();
        expect($nova)->not->toBeNull()
            ->and((int) $nova->package_id)->toBe($ativo->id)
            ->and((float) $nova->package_price)->toBe((float) DB::table('packages')->where('id', $ativo->id)->value('price'))
            ->and((int) $nova->created_id)->toBe($superadmin->id)
            ->and($nova->status)->toBe('approved')
            ->and($nova->start_date)->not->toBeNull()
            ->and(DB::table('subscriptions')->where('business_id', BIZ_NEG)->count())->toBe($antes + 1);
    } finally {
        DB::table('subscriptions')->whereIn('package_id', [$ativo->id, $inativo->id])->delete();
        $ativo->forceDelete();
        $inativo->forceDelete();
        $offlineAntes === null
            ? DB::table('system')->where('key', 'enable_offline_payment')->delete()
            : DB::table('system')->where('key', 'enable_offline_payment')->update(['value' => $offlineAntes]);
    }
});

// ── UC-SANEG-15 a 18 · Office e online (lista única, [W] 2026-12-22) ─────────

/** Props deferidas, como o navegador pede. */
function negProps($t, string $url, string $props): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return (array) $t->actingAs(negSuperadmin())->get($url, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $props, 'X-Inertia-Partial-Component' => 'superadmin/Negocios/Index',
    ])->assertOk()->json('props');
}

/** Roda o caso com a empresa 98 sem máquina e sem venda, e desfaz tudo no fim (a base do CT 100 persiste). */
function negSemRastro(callable $caso): void
{
    negSuperadmin();
    DB::beginTransaction();
    try {
        DB::table('licenca_computador')->where('business_id', BIZ_NEG)->delete();
        DB::table('transactions')->where('business_id', BIZ_NEG)->where('type', 'sell')->update(['type' => 'draft_neg']);
        DB::table('business')->where('id', BIZ_NEG)->update(['is_officeimpresso' => 0, 'officeimpresso_bloqueado' => 0, 'is_active' => 1]);
        $caso();
    } finally {
        DB::rollBack();
    }
}

function negMaquina(int $dias, string $versao): void
{
    DB::table('licenca_computador')->insert([
        'business_id' => BIZ_NEG, 'hd' => 'NEG-'.$dias, 'versao_exe' => $versao,
        'dt_ultimo_acesso' => now()->subDays($dias), 'bloqueado' => 0,
    ]);
}

/** A linha da empresa 98 na lista com esses filtros, ou null se ela não veio. */
function negLinha($t, string $filtros = ''): ?array
{
    return collect(negProps($t, '/superadmin/business?q='.BIZ_NEG.$filtros, 'negocios')['negocios']['linhas'])->firstWhere('id', BIZ_NEG);
}

it('UC-SANEG-15 · Office e online sao listas separadas, e as contagens das abas batem com o banco', function () {
    negSemRastro(function () {
        expect(negLinha($this, '&sistema=online'))->not->toBeNull()
            ->and(negLinha($this, '&sistema=office'))->toBeNull();

        DB::table('business')->where('id', BIZ_NEG)->update(['is_officeimpresso' => 1]);
        expect(negLinha($this, '&sistema=office')['sistema'])->toBe('office')
            ->and(negLinha($this, '&sistema=online'))->toBeNull();

        $c = negProps($this, '/superadmin/business', 'contagens')['contagens'];
        $clientes = fn () => DB::table('business')->where('id', '!=', negOperadora());
        expect($c['office']['total'])->toBe($clientes()->where('is_officeimpresso', 1)->count())
            ->and($c['todos']['total'])->toBe($clientes()->count())
            ->and($c['office']['total'] + $c['online']['total'])->toBe($c['todos']['total'])
            ->and($c['todos']['em_uso'])->toBe(negProps($this, '/superadmin/business?uso=em', 'negocios')['negocios']['total']);
    });
});

it('UC-SANEG-16 · o uso do Office vem do programa e o do online vem da venda; online que abre o programa vai para conferir', function () {
    negSemRastro(function () {
        // Office sem venda online nenhuma, com o programa aberto no 30º dia: em uso. No 31º, não.
        DB::table('business')->where('id', BIZ_NEG)->update(['is_officeimpresso' => 1]);
        negMaquina(31, '1.0.0.1');
        expect(negLinha($this)['uso']['em_uso'])->toBeFalse()
            ->and(negLinha($this, '&uso=sem'))->not->toBeNull()
            ->and(negLinha($this, '&uso=em'))->toBeNull();

        negMaquina(30, '2.0.0.2');
        $linha = negLinha($this, '&uso=em');
        expect($linha['uso'])->toBe(['em_uso' => true, 'conferir' => false, 'programa' => 30, 'venda' => null])
            // A versão é a da máquina que abriu por último.
            ->and($linha['maquinas'])->toBe(['total' => 2, 'versao' => '2.0.0.2'])
            ->and(negLinha($this, '&uso=conferir'))->toBeNull();

        // A mesma empresa marcada online: o uso do programa vira aviso de marcação.
        DB::table('business')->where('id', BIZ_NEG)->update(['is_officeimpresso' => 0]);
        expect(negLinha($this, '&uso=conferir')['uso']['conferir'])->toBeTrue();

        // Quem nunca usou nada não some: aparece em "sem uso".
        DB::table('licenca_computador')->where('business_id', BIZ_NEG)->delete();
        expect(negLinha($this, '&uso=sem')['uso'])->toBe(['em_uso' => false, 'conferir' => false, 'programa' => null, 'venda' => null]);
    });
});

it('UC-SANEG-18 · o filtro de contrato e do sistema do cliente: licenca no Office, assinatura no online', function () {
    negSemRastro(function () {
        DB::table('subscriptions')->where('business_id', BIZ_NEG)->delete();
        expect(negLinha($this, '&contrato=sem')['assinatura'])->toBe('Sem assinatura')
            ->and(negLinha($this, '&contrato=liberado'))->toBeNull();

        DB::table('business')->where('id', BIZ_NEG)->update(['is_officeimpresso' => 1, 'officeimpresso_bloqueado' => 1]);
        expect(negLinha($this, '&contrato=bloqueado')['bloqueado'])->toBeTrue()
            ->and(negLinha($this, '&contrato=liberado'))->toBeNull()
            // Cliente do Office sem assinatura online não é "sem assinatura".
            ->and(negLinha($this, '&contrato=sem'))->toBeNull();
    });
});

it('UC-SANEG-19 · o cadastro novo grava se o cliente e do Office ou do online', function () {
    negSuperadmin();
    // Permissões que a empresa nova dá ao papel Caixa (BusinessUtil::newBusinessDefaultResources).
    // Em produção vêm do seeder e da migration do caixa; o seed do CI não cria as duas do caixa.
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $perm) {
        Permission::findOrCreate($perm, 'web');
    }
    foreach (['office' => 1, 'online' => 0] as $sistema => $marca) {
        DB::beginTransaction();
        try {
            $sufixo = $sistema.'_'.uniqid();
            $this->actingAs(negSuperadmin())->withSession(['user.id' => negSuperadmin()->id])->post('/superadmin/business', [
                'sistema' => $sistema, 'name' => 'Cliente '.$sufixo, 'currency_id' => DB::table('currencies')->value('id'),
                'time_zone' => 'America/Sao_Paulo', 'first_name' => 'Dono', 'username' => 'neg_'.$sufixo, 'email' => $sufixo.'@test.local',
                'password' => 'Cadastro-novo-98', 'city' => 'Cidade', 'state' => 'SC', 'zip_code' => '8800000', 'country' => 'Brasil',
            ])->assertSessionHasNoErrors();
            $criado = DB::table('business')->where('name', 'Cliente '.$sufixo)->first();
            expect($criado)->not->toBeNull()->and((int) $criado->is_officeimpresso)->toBe($marca);
        } finally {
            DB::rollBack();
        }
    }
});

it('UC-SANEG-20 · a empresa de demonstracao nasce sem senha conhecida, com pacote a preco zero e fora dos numeros', function () {
    negSuperadmin();
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $perm) {
        Permission::findOrCreate($perm, 'web');
    }
    DB::beginTransaction();
    try {
        $numeros = fn () => [app(\Modules\Superadmin\Services\SuperadminDashboardService::class)->countBusinessesByStatus(), app(\Modules\Superadmin\Services\SuperadminDashboardService::class)->statsForPeriod(now()->toDateString(), now()->toDateString()),
            app(\Modules\Superadmin\Services\SuperadminDashboardService::class)->countNotSubscribedBusinesses()];
        $pacote = negPacote('Demonstracao '.uniqid(), true);
        $base = ['sistema' => 'online', 'currency_id' => DB::table('currencies')->value('id'), 'time_zone' => 'America/Sao_Paulo', 'first_name' => 'Demonstração',
            'city' => 'Cidade', 'state' => 'SC', 'zip_code' => '8800000', 'country' => 'Brasil'];
        $criar = fn (array $x) => $this->actingAs(negSuperadmin())->withSession(['user.id' => negSuperadmin()->id])->post('/superadmin/business', $x + $base);

        // Sem a marca, senha, e-mail e "pago via" seguem obrigatorios. Com ela, o pacote e que e.
        $criar(['name' => 'Comum', 'username' => 'neg_c'.uniqid(), 'package_id' => $pacote->id])->assertSessionHasErrors(['email', 'password', 'paid_via']);
        $criar(['name' => 'Demo', 'username' => 'neg_d'.uniqid(), 'demonstracao' => true])->assertSessionHasErrors(['package_id']);

        $antes = $numeros();
        $usuario = 'neg_demo_'.uniqid();
        $tentada = str_repeat('x', 12); // senha mandada por engano nao vale
        $criar(['name' => 'Clínica Exemplo', 'username' => $usuario, 'demonstracao' => true, 'package_id' => $pacote->id, 'password' => $tentada])->assertSessionHasNoErrors();
        $dono = \App\User::where('username', $usuario)->firstOrFail();
        $empresa = DB::table('business')->where('id', $dono->business_id)->first();
        expect($empresa->name)->toBe('Clínica Exemplo (demonstração)')->and((bool) $empresa->demonstracao)->toBeTrue()
            ->and($dono->email)->toBeNull()->and(\Illuminate\Support\Facades\Hash::check($tentada, $dono->password))->toBeFalse();
        $assinaturas = DB::table('subscriptions')->where('business_id', $empresa->id)->get();
        expect($assinaturas)->toHaveCount(1)->and((float) $assinaturas[0]->package_price)->toBe(0.0)->and($assinaturas[0]->status)->toBe('approved')
            ->and($assinaturas[0]->end_date > now()->addYears(9)->toDateString())->toBeTrue()
            ->and($numeros())->toEqual($antes);
    } finally {
        DB::rollBack();
    }
});

it('UC-SANEG-21 · a empresa nova nasce em portugues e com a data no formato do Brasil', function () {
    negSuperadmin();
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $perm) {
        Permission::findOrCreate($perm, 'web');
    }
    DB::beginTransaction();
    try {
        $usuario = 'neg_pt_'.uniqid();
        $this->actingAs(negSuperadmin())->withSession(['user.id' => negSuperadmin()->id])->post('/superadmin/business', [
            'sistema' => 'online', 'name' => 'Cliente '.$usuario, 'currency_id' => DB::table('currencies')->value('id'),
            'time_zone' => 'America/Sao_Paulo', 'first_name' => 'Dono', 'username' => $usuario, 'email' => $usuario.'@test.local',
            'password' => \Illuminate\Support\Str::password(16), 'city' => 'Cidade', 'state' => 'SC', 'zip_code' => '8800000', 'country' => 'Brasil',
        ])->assertSessionHasNoErrors();
        $dono = \App\User::where('username', $usuario)->firstOrFail();
        expect($dono->language)->toBe('pt')
            ->and(DB::table('business')->where('id', $dono->business_id)->value('date_format'))->toBe('d/m/Y');
    } finally {
        DB::rollBack();
    }
});

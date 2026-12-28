<?php

declare(strict_types=1);

/*
 * Contrato de tela — RecurringBilling/Index (criar assinatura pelo drawer).
 *
 * @covers-us US-RB-002
 *
 * UC (resources/js/Pages/RecurringBilling/Index.casos.md · CU-RB-02 do SDD §6.1):
 *   UC-RBSUB-01 — cria assinatura mapeando forma de pagamento PT → payment_method
 *   UC-RBSUB-02 — validação recusa contato ausente, enum inválido e data no passado
 *   UC-RBSUB-03 — busca de cliente não vaza outro business nem tipo errado [T0]
 *   UC-RBSUB-09 — criar assinatura recusa contato de outra empresa ou excluído [T0]
 */

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * Wave 21 v9,75 — ativa o botão "Nova assinatura" (drawer de criação).
 *
 * Cobre o que mudou nesta onda:
 *  - StoreAssinaturaRequest aceita plan_id (nullable) + contrato required.
 *  - RecurringBillingController::store cria Subscription mapeando campos PT→DB.
 *  - RecurringBillingController::searchContacts scopa por business_id (Tier 0).
 *
 * SQLite in-memory (espelha Wave6PlanCrudTest) — migrations legadas UltimatePOS
 * usam sintaxe MySQL-only. Auth: usuário biz=1 autenticado no beforeEach (obrigatório —
 * `authorize()` exige `$this->user() !== null`) + `Gate::before` pra dispensar a permission
 * Spatie. Ver o comentário longo no beforeEach: só o `Gate::before` NÃO basta, e a redação
 * anterior desta linha ("bypassado via Gate::before") era falsa.
 *
 * Multi-tenant Tier 0 (ADR 0093) + biz=1 (ADR 0101): NUNCA biz=4.
 */

beforeEach(function () {
    if (config('database.default') !== 'sqlite'
        || ! str_contains((string) config('database.connections.sqlite.database'), ':memory:')) {
        $this->markTestSkipped('Smoke test rodado apenas em SQLite in-memory.');
    }

    Schema::dropIfExists('contacts');
    Schema::create('contacts', function ($t) {
        $t->id();
        $t->unsignedInteger('business_id')->nullable()->index();
        $t->string('name')->nullable();
        $t->string('mobile', 50)->nullable();
        $t->string('landline', 50)->nullable();
        $t->string('email')->nullable();
        $t->string('tax_number', 50)->nullable();
        $t->string('contact_type', 20)->default('customer');
        $t->string('type', 20)->default('customer');
        $t->timestamps();
        $t->softDeletes();
    });

    Schema::dropIfExists('rb_plans');
    Schema::create('rb_plans', function ($t) {
        $t->id();
        $t->unsignedInteger('business_id')->index();
        $t->string('name', 150);
        $t->string('slug', 80)->nullable();
        $t->string('descricao_curta', 200)->nullable();
        $t->decimal('valor', 15, 2);
        $t->string('ciclo', 20);
        $t->boolean('ativo')->default(true);
        $t->string('fiscal_type', 10)->default('none');
        $t->json('metadata')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });

    Schema::dropIfExists('activity_log');
    Schema::create('activity_log', function ($t) {
        $t->id();
        $t->string('log_name')->nullable();
        $t->text('description')->nullable();
        $t->nullableMorphs('subject');
        $t->string('event')->nullable();
        $t->nullableMorphs('causer');
        $t->json('properties')->nullable();
        $t->uuid('batch_uuid')->nullable();
        $t->timestamps();
    });

    Schema::dropIfExists('rb_subscriptions');
    Schema::create('rb_subscriptions', function ($t) {
        $t->id();
        $t->unsignedInteger('business_id')->index();
        $t->unsignedBigInteger('plan_id')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('status', 20)->default('active');
        $t->date('start_date')->nullable();
        $t->date('next_due_date')->nullable();
        $t->date('billing_anchor_date')->nullable();
        $t->dateTime('canceled_at')->nullable();
        $t->dateTime('paused_at')->nullable();
        $t->unsignedInteger('conta_bancaria_id')->nullable();
        $t->string('payment_method', 20)->nullable();
        $t->unsignedSmallInteger('total_paid_cached')->default(0);
        $t->unsignedSmallInteger('failed_count_cached')->default(0);
        $t->decimal('total_revenue_cached', 14, 2)->default(0);
        $t->date('paused_until')->nullable();
        $t->string('churn_reason', 64)->nullable();
        $t->string('contact_phone_cached', 32)->nullable();
        $t->json('metadata')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });

    // Criar o contrato grava a primeira linha do histórico.
    Schema::dropIfExists('rb_subscription_events');
    Schema::create('rb_subscription_events', function (Blueprint $t) {
        $t->id();
        $t->unsignedInteger('business_id')->index();
        $t->unsignedBigInteger('subscription_id');
        $t->string('kind', 20);
        $t->string('by_actor', 64);
        $t->text('body');
        $t->dateTime('occurred_at');
        $t->timestamps();
    });

    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $t) {
        $t->increments('id');
        $t->string('username')->unique();
        $t->string('password');
        $t->integer('business_id')->nullable();
        $t->rememberToken();
        $t->softDeletes();
        $t->timestamps();
    });

    // Tabelas Spatie — o PermissionServiceProvider registra um `Gate::before` no boot
    // que consulta `permissions`. Ele roda ANTES do nosso (ordem de registro), então
    // sem estas tabelas o `Gate::authorize` do controller morre em
    // "no such table: permissions" em vez de ser dispensado. Padrão idêntico ao do
    // RefundCobrancaAsaasJobTest; sufixo dos índices é por-arquivo (identificador
    // MySQL é global).
    foreach (['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'] as $tbl) {
        Schema::dropIfExists($tbl);
    }
    Schema::create('permissions', function (Blueprint $t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name');
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('roles', function (Blueprint $t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name');
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('model_has_permissions', function (Blueprint $t) {
        $t->unsignedBigInteger('permission_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['permission_id', 'model_id', 'model_type'], 'mhp_pk_rbw21');
    });
    Schema::create('model_has_roles', function (Blueprint $t) {
        $t->unsignedBigInteger('role_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['role_id', 'model_id', 'model_type'], 'mhr_pk_rbw21');
    });
    Schema::create('role_has_permissions', function (Blueprint $t) {
        $t->unsignedBigInteger('permission_id');
        $t->unsignedBigInteger('role_id');
        $t->primary(['permission_id', 'role_id']);
    });

    // AUTENTICAR É OBRIGATÓRIO, não opcional (fix 2026-08-03).
    //
    // A redação anterior era `Gate::before(fn () => true)` sozinho, com o comentário
    // "Bypass auth/Gate — qualquer authorize() passa". Era FALSO, por dois motivos
    // independentes, e o arquivo inteiro morria em AuthorizationException:
    //
    //  1. `StoreAssinaturaRequest::authorize()` devolve `$this->user() !== null` —
    //     exige USUÁRIO, não permissão. Nenhum before-callback do Gate satisfaz isso.
    //  2. `Gate::before(fn () => true)` tem ZERO parâmetros, e o Laravel só invoca
    //     before-callback para visitante anônimo quando o callback declara o 1º
    //     parâmetro aceitando null (Gate::callbackAllowsGuests usa
    //     `isset($reflection->getParameters()[0])`). Sem usuário logado o callback
    //     NUNCA dispara — então o `Gate::authorize('create', Subscription::class)`
    //     do RecurringBillingController::store/searchContacts negava.
    //
    // Autenticar resolve os dois de uma vez: `$this->user()` deixa de ser null E os
    // before-callbacks passam a ser invocados. Padrão vivo do módulo:
    // RefundCobrancaAsaasJobTest (verde na lane sqlite).
    //
    // biz=1 sempre — NUNCA biz=4, que é cliente real (ADR 0101).
    $this->actingAs(User::forceCreate([
        'username' => 'rbw21_biz1_' . uniqid(),
        'password' => bcrypt('x'),
        'business_id' => 1,
    ]));
    Gate::before(fn () => true);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => 1]);
});

afterEach(function () {
    session()->flush();
    // rb_subscriptions/rb_plans são reais-migradas; o afterEach roda mesmo em teste
    // pulado (PHPUnit 12: tearDown gated só por hasMetRequirements), então dropá-las no
    // MySQL persistente do nightly corromperia testes irmãos do módulo. DDL só em
    // sqlite :memory: (espelha o skip-guard do beforeEach).
    if (config('database.default') === 'sqlite'
        && str_contains((string) config('database.connections.sqlite.database'), ':memory:')) {
        Schema::dropIfExists('rb_subscription_events');
        Schema::dropIfExists('rb_subscriptions');
        Schema::dropIfExists('rb_plans');
        foreach (['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions', 'users'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function validateStoreAssinatura(array $payload): \Illuminate\Contracts\Validation\Validator
{
    $req = new StoreAssinaturaRequest();

    return Validator::make($payload, $req->rules(), $req->messages());
}

function validPayload(array $override = []): array
{
    return array_merge([
        'contact_id'            => 1,
        'plan_id'               => null,
        'valor'                 => 199.90,
        'ciclo'                 => 'mensal',
        'data_proxima_cobranca' => now()->addMonth()->toDateString(),
        'gateway'               => 'inter',
        'forma_pagamento'       => 'boleto',
        'descricao'             => 'Mensalidade teste',
    ], $override);
}

// ─── Validação do FormRequest ──────────────────────────────────────────

// Desde UC-RBSUB-09 o contact_id precisa existir na empresa da sessão (biz=1 aqui).
it('R-RB-WAVE21-1 — request aceita payload completo válido (com plan_id null)', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Cliente Teste', 'type' => 'customer']);
    expect(validateStoreAssinatura(validPayload())->passes())->toBeTrue();
});

it('R-RB-WAVE21-2 — request aceita plan_id inteiro (campo novo da Onda 21)', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Cliente Teste', 'type' => 'customer']);
    expect(validateStoreAssinatura(validPayload(['plan_id' => 7]))->passes())->toBeTrue();
});

it('UC-RBSUB-02 · R-RB-WAVE21-3 — request rejeita contact_id ausente', function () {
    $v = validateStoreAssinatura(validPayload(['contact_id' => null]));
    expect($v->fails())->toBeTrue()
        ->and($v->errors()->has('contact_id'))->toBeTrue();
});

it('UC-RBSUB-02 · R-RB-WAVE21-4 — request rejeita ciclo/gateway/forma fora do enum + data no passado', function () {
    $v = validateStoreAssinatura(validPayload([
        'ciclo'                 => 'quinzenal',
        'gateway'               => 'paypal',
        'forma_pagamento'       => 'cripto',
        'data_proxima_cobranca' => now()->subDay()->toDateString(),
    ]));
    expect($v->fails())->toBeTrue()
        ->and($v->errors()->has('ciclo'))->toBeTrue()
        ->and($v->errors()->has('gateway'))->toBeTrue()
        ->and($v->errors()->has('forma_pagamento'))->toBeTrue()
        ->and($v->errors()->has('data_proxima_cobranca'))->toBeTrue();
});

// ─── store() cria Subscription ─────────────────────────────────────────

it('UC-RBSUB-01 · R-RB-WAVE21-5 — store cria Subscription biz=1 mapeando forma_pagamento→payment_method', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Cliente Teste', 'type' => 'customer']);

    $controller = new RecurringBillingController(new SubscriptionRepository());
    $request = StoreAssinaturaRequest::create('/recurring-billing', 'POST', validPayload([
        'contact_id'      => 1,
        'forma_pagamento' => 'pix',
        'valor'           => 250.00,
        'ciclo'           => 'mensal',
    ]));
    // setUserResolver é OBRIGATÓRIO num FormRequest sintético: `Request::create()` não
    // herda o usuário do `actingAs`, então `authorize()` (`$this->user() !== null`)
    // veria null e lançaria AuthorizationException antes de qualquer regra de negócio.
    $request->setUserResolver(fn () => auth()->user());
    $request->setContainer(app())->validateResolved();

    $controller->store($request);

    $sub = Subscription::query()->where('business_id', 1)->first();
    expect($sub)->not->toBeNull()
        ->and((int) $sub->contact_id)->toBe(1)
        ->and($sub->status)->toBe('active')
        ->and($sub->payment_method)->toBe('pix')
        ->and((float) ($sub->metadata['valor'] ?? 0))->toBe(250.0)
        ->and($sub->metadata['created_via'] ?? null)->toBe('recurring-billing.store');
});

// ─── searchContacts() scoping Tier 0 ───────────────────────────────────

it('UC-RBSUB-03 · R-RB-WAVE21-6 — searchContacts só retorna contatos do business da sessão', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Larissa Costa', 'type' => 'customer']);
    \App\Contact::create(['business_id' => 99, 'name' => 'Larissa Outra Empresa', 'type' => 'customer']);

    $controller = new RecurringBillingController(new SubscriptionRepository());
    $request = \Illuminate\Http\Request::create('/recurring-billing/contacts/search', 'GET', ['q' => 'Larissa']);

    $json = $controller->searchContacts($request)->getData(true);

    expect($json['contacts'])->toHaveCount(1)
        ->and($json['contacts'][0]['name'])->toBe('Larissa Costa');
});

it('UC-RBSUB-03 · R-RB-WAVE21-7 — searchContacts ignora query < 2 chars', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Ab', 'type' => 'customer']);

    $controller = new RecurringBillingController(new SubscriptionRepository());
    $request = \Illuminate\Http\Request::create('/recurring-billing/contacts/search', 'GET', ['q' => 'a']);

    $json = $controller->searchContacts($request)->getData(true);

    expect($json['contacts'])->toBe([]);
});

it('UC-RBSUB-03 · R-RB-WAVE21-8 — searchContacts exclui type=lead/supplier (só customer/both)', function () {
    \App\Contact::create(['business_id' => 1, 'name' => 'Lead Frio', 'type' => 'lead']);
    \App\Contact::create(['business_id' => 1, 'name' => 'Lead Ambos', 'type' => 'both']);

    $controller = new RecurringBillingController(new SubscriptionRepository());
    $request = \Illuminate\Http\Request::create('/recurring-billing/contacts/search', 'GET', ['q' => 'Lead']);

    $json = $controller->searchContacts($request)->getData(true);

    expect($json['contacts'])->toHaveCount(1)
        ->and($json['contacts'][0]['name'])->toBe('Lead Ambos');
});

// ─── store() recusa contato de outra empresa — Tier 0 (auditoria 2026-11-19, achado a1) ──
//
// Antes: contact_id era só `integer`, App\Contact não tem escopo global e o store() gravava
// o id cru. A empresa 98 conseguia criar assinatura apontando para o cliente da 99, e a lista
// devolvia nome, documento e telefone dele. Tenants 98 (sessão) e 99 (adversário), ADR 0358.

/** Monta o FormRequest como o Laravel faria e roda store() com a sessão da empresa dada. */
function rbStoreComo(int $businessId, int $contactId): void
{
    session(['user.business_id' => $businessId]);
    $request = StoreAssinaturaRequest::create('/recurring-billing', 'POST', validPayload([
        'contact_id' => $contactId,
    ]));
    $request->setUserResolver(fn () => auth()->user());
    // setRedirector é OBRIGATÓRIO aqui: quando a validação FALHA, o FormRequest monta a
    // ValidationException com a URL de volta (getRedirectUrl), e o `Request::create()`
    // sintético não traz redirector — sem isto a recusa vira `Error: getUrlGenerator() on
    // null` em vez de 422. O caso de sucesso (R-RB-WAVE21-5) nunca passa por esse caminho.
    $request->setRedirector(app('redirect'));
    $request->setContainer(app())->validateResolved();

    (new RecurringBillingController(new SubscriptionRepository()))->store($request);
}

it('UC-RBSUB-09 — empresa 98 não cria assinatura com contato da 99 (422 no contact_id)', function () {
    $contatoDa99 = \App\Contact::create(['business_id' => 99, 'name' => 'Cliente da 99', 'type' => 'customer']);

    $erro = null;
    try {
        rbStoreComo(98, (int) $contatoDa99->id);
    } catch (\Illuminate\Validation\ValidationException $e) {
        $erro = $e;
    }

    expect($erro)->not->toBeNull()
        ->and($erro->status)->toBe(422)
        ->and(array_keys($erro->errors()))->toContain('contact_id');
    // Nada gravado em empresa nenhuma com aquele contato: a lista da 98 não tem como mostrá-lo.
    expect(Subscription::withoutGlobalScopes()->where('contact_id', $contatoDa99->id)->count())->toBe(0)
        ->and(Subscription::withoutGlobalScopes()->where('business_id', 98)->count())->toBe(0);
});

it('UC-RBSUB-09 — controle positivo: empresa 98 cria assinatura com contato dela', function () {
    $contatoDa98 = \App\Contact::create(['business_id' => 98, 'name' => 'Cliente da 98', 'type' => 'customer']);

    rbStoreComo(98, (int) $contatoDa98->id);

    $sub = Subscription::withoutGlobalScopes()->where('business_id', 98)->first();
    expect($sub)->not->toBeNull()
        ->and((int) $sub->contact_id)->toBe((int) $contatoDa98->id);
});

it('UC-RBSUB-09 — contato excluído da própria empresa também é recusado', function () {
    $excluido = \App\Contact::create(['business_id' => 98, 'name' => 'Cliente excluído', 'type' => 'customer']);
    $excluido->delete();

    expect(fn () => rbStoreComo(98, (int) $excluido->id))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(Subscription::withoutGlobalScopes()->where('business_id', 98)->count())->toBe(0);
});

<?php

// @covers-us US-SELL-059

declare(strict_types=1);
// Cobre UC-SEDIT-01, UC-SEDIT-02, UC-SEDIT-03, UC-SEDIT-04, UC-SEDIT-05, UC-SEDIT-06,
// UC-SEDIT-07, UC-SEDIT-10, UC-SEDIT-11, UC-SEDIT-54 (resources/js/Pages/Sells/Edit.casos.md) — G-2 rastreabilidade caso↔teste.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

/**
 * Contrato de COMPORTAMENTO do editor de venda (`GET /sells/{id}/edit` → `Sells/Edit`).
 *
 * ÂNCORA (contrato, NÃO implementação) — ordem de fonte canônica (memory/how-trabalhar.md):
 *   1. CANON — `Edit.charter.md` §Goals (form deferido via `Inertia::defer()` · FSM safety:
 *      NUNCA setar `current_stage_id`) + §Non-Goals (❌ venda com return → 422 · ❌ prazo
 *      expirado → 422 · ❌ venda doutra biz → 404) + §Endpoints alimentadores +
 *      `RUNBOOK-edit.md` §2 pré-condições / §5 estados / §9 DoD / §10 pegadinhas +
 *      `SDD-tela-venda-v1.0.md` §3.1 (Tier 0) e §3.2 (incidente `num_uf`, contrato de
 *      não-regressão de VALOR) + ADR 0093 (Tier 0) · ADR 0143 (FSM trait-protected) ·
 *      ADR 0358 (tenant fictício 98 — biz=4 proibido).
 *   2. CÓDIGO — `SellController@edit` (:2636) lido só pra CONFIRMAR o comportamento; nenhum
 *      assert daqui foi derivado dele (teste derivado do código é tautológico — proibicoes §5
 *      2026-06-05).
 *   3. DELPHI — sem `ANTI-REGRESSAO-*` pra Sells no canon (varrido: só existe pro Produto).
 *      Sem contrato de paridade, nenhum caso aqui alega paridade legada.
 *
 * POR QUE ESTE TESTE EXISTE
 * ─────────────────────────────────────────────────────────────────────────────────────────
 * `Sells/Edit.tsx` **edita venda** — toca VALOR e ESTOQUE no mesmo request (REGRA MESTRE de
 * `memory/proibicoes.md`) — e está viva em produção (`route-hits:14hit@2026-08-22`). Os
 * arquivos que pareciam cobri-la (`Wave1EditBaselineTest`, `Wave1EditInertiaTest`,
 * `SellsEditCoworkTest`, `SellsEditParkingLotP1P2P3Test`, `CommissionSplitEditorTest`) são
 * ESTRUTURAIS: leem o `.tsx`/Controller com `file_get_contents` e casam string. Provam que o
 * código está ESCRITO; nenhum prova que a resposta HTTP faz o que o charter promete.
 *
 * NÃO DUPLICA o `SellsEditPrefillContractTest`: aquele congela a FORMA do payload deferido
 * (aliases flat, lista sequencial, linha filha excluída); o UC-SEDIT-07 daqui cobre o VALOR
 * que chega nesses campos. Propriedades diferentes do mesmo payload.
 *
 * ⚠️ Failing-first (proibicoes §5, 2026-06-05): os asserts saem do contrato, não do código.
 *    Vermelho aqui É o achado — não se ajusta o teste ao comportamento observado.
 *
 * ⚠️ ANTI-VÁCUO (proibicoes §5, 2026-07-24): todo caso que afirma "X não aparece / nada mudou"
 *    carrega pré-condição provando que a operação ACONTECEU (200 + component + prop esperada).
 *
 * ⛔ Multi-tenant Tier 0: tenant canônico **98** (fictício, ADR 0358); cross-tenant contra o 2º
 *    business semeado. NUNCA biz=4 (ROTA LIVRE, cliente real).
 *
 * @see app/Http/Controllers/SellController.php::edit (branch X-Inertia :2949)
 * @see resources/js/Pages/Sells/Edit.tsx
 * @see resources/js/Pages/Sells/Edit.charter.md · Edit.casos.md
 */
uses(DatabaseTransactions::class);

/** Mesma version que o servidor calcula — evita o 409 antes de o controller rodar. */
function sellsEditInertiaVersion(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** GET do editor pelo caminho Inertia (o que o botão "Editar" da lista faz). */
function sellsEditGet(object $test, int $saleId, array $extraHeaders = [])
{
    return $test->withHeaders(array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => sellsEditInertiaVersion(),
    ], $extraHeaders))->get("/sells/{$saleId}/edit");
}

/** Venda `final` do business com 1 linha — estado inicial por INSERT, não pelo fluxo sob teste. */
function sellsEditVenda(int $bizId, float $qty = 2.0, float $preco = 50.0): array
{
    $produto = EstoqueFixture::singleProduct($bizId);
    $locationId = EstoqueFixture::locationId($bizId);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $locationId, $qty, $preco);

    // Venda real tem cliente; reusa um contato já semeado do business (sem inventar INSERT novo).
    $contactId = DB::table('contacts')->where('business_id', $bizId)->orderBy('id')->value('id');
    if ($contactId) {
        DB::table('transactions')->where('id', $venda['transaction_id'])->update(['contact_id' => $contactId]);
    }

    return $venda;
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL / CT 100.');
    }

    foreach (['transactions', 'transaction_sell_lines', 'business_locations'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema UltimatePOS ausente ({$t}) — rode migrations base.");
        }
    }

    $this->bizId = EstoqueFixture::businessId(); // tenant 98 (ADR 0358 — nunca biz=4).

    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }

    $this->actingAs($this->user);
    // O `SetSessionData` só reconstrói a sessão quando `user` está ausente/sem business_id —
    // com o bloco abaixo presente, ele NÃO sobrescreve o `business.*` declarado aqui.
    // `transaction_edit_days` é pré-condição do RUNBOOK-edit §2 e o insumo do UC-SEDIT-04.
    session([
        'user.business_id' => $this->bizId,
        'user.id' => $this->user->id,
        'business.transaction_edit_days' => 30,
        'business.date_format' => 'd/m/Y',
        'business.time_format' => 24,
        // `enabled_modules` é lido por `Util::allModulesEnabled` (app/Utils/Util.php:253) via
        // `session('business')['enabled_modules']` — acesso DIRETO por chave, sem `??`. Como o
        // bloco `business` acima existe, o `has('business')` é true e o fallback por
        // `Business::find()` (:254) nunca roda: sem esta chave o `edit()` morre em
        // `Undefined array key`. Vem do banco, como o `currency` abaixo — não inventado.
        // (Medido no CI em 2026-08-31: era a causa das 4 falhas dos UC-SEDIT-04/05/06/07.)
        'business.enabled_modules' => (array) json_decode(
            (string) DB::table('business')->where('id', $this->bizId)->value('enabled_modules'),
            true
        ),
    ]);

    // `currency` é o que o SetSessionData põe em produção e o que `Util::num_f` lê
    // (`session('currency')['thousand_separator']`) ao formatar `formatted_qty_available`
    // dentro do `edit()`. Sem este bloco a sessão de teste fica MENOS populada que a real e
    // o caminho sob teste roda em condição que produção nunca tem. Vem do banco, não inventado.
    $currency = DB::table('currencies')
        ->where('id', DB::table('business')->where('id', $this->bizId)->value('currency_id'))
        ->first();
    session(['currency' => [
        'id' => (int) ($currency->id ?? 1),
        'code' => (string) ($currency->code ?? 'BRL'),
        'symbol' => (string) ($currency->symbol ?? 'R$'),
        'thousand_separator' => (string) ($currency->thousand_separator ?? '.'),
        'decimal_separator' => (string) ($currency->decimal_separator ?? ','),
    ]]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    // O user do seed da lane MySQL NÃO tem a role `Admin#{biz}` (o `Gate::before` do
    // AuthServiceProvider:41 só libera geral pra ela), então a permissão de edição entra
    // explícita. O caso 02 cria user PRÓPRIO — não herda isto.
    Permission::findOrCreate('direct_sell.update', 'web');
    $this->user->givePermissionTo('direct_sell.update');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

// =============================================================================
// UC-SEDIT-01 — charter §Non-Goals "❌ Edição de venda doutra biz (Tier 0 firstOrFail → 404)"
//   + RUNBOOK-edit §10 ("NÃO usar Transaction::find sem scope business_id").
// =============================================================================

it('UC-SEDIT-01 · venda de outro business não abre pra edição em qualquer prazo', function (int $dias) {
    $outroBizId = EstoqueFixture::secondBusinessId();
    if ($outroBizId === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant pra provar isolamento.');
    }

    $alheia = sellsEditVenda($outroBizId);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO (a): a venda alheia EXISTE (senão o 404 seria "id inexistente",
    // não "isolamento de tenant" — verde por não haver o que vazar).
    expect(DB::table('transactions')->where('id', $alheia['transaction_id'])->exists())->toBeTrue();

    DB::table('transactions')->where('id', $alheia['transaction_id'])->update([
        'transaction_date' => now()->subDays($dias),
    ]);
    sellsEditGet($this, $alheia['transaction_id'])->assertStatus(404);
})->with(['dentro do prazo' => 0, 'fora do prazo' => 90]);

// =============================================================================
// UC-SEDIT-02 — RUNBOOK-edit §2 pré-condições / §9 DoD: "Permission gate direct_sell.update
//   OU so.update". Sem NENHUMA das duas, o editor não abre.
// =============================================================================

it('UC-SEDIT-02 · sem direct_sell.update nem so.update, o editor é negado', function () {
    $venda = sellsEditVenda($this->bizId);

    // User limpo do MESMO business: sem role Admin#{biz} (senão `Gate::before` do
    // AuthServiceProvider:41 devolve true pra tudo e o caso mediria o cenário errado).
    $semPermissao = User::factory()->create([
        'business_id' => $this->bizId,
        'user_type' => 'user',
        'username' => 'sedit-sem-perm-' . uniqid(),
    ]);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: as 2 permissões EXISTEM no registrar (senão o `can()` daria
    // false por elas não existirem, e o caso mediria "permissão inexistente", não "user sem
    // direito") e o user realmente não tem nenhuma delas.
    foreach (['direct_sell.update', 'so.update'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['direct_sell.update', 'so.update'] as $p) {
        expect($semPermissao->can($p))->toBeFalse("User de teste veio COM {$p} — cenário inválido.");
    }

    $this->actingAs($semPermissao);
    session(['user.business_id' => $this->bizId, 'user.id' => $semPermissao->id]);

    $status = sellsEditGet($this, $venda['transaction_id'])->status();

    // 403 (gate do controller) ou 302/401 (camada de auth) — o contrato é NÃO ENTREGAR o editor.
    expect($status)->not->toBe(200,
        'O editor abriu para usuário sem direct_sell.update / so.update — o gate do RUNBOOK §2 '
        . 'não está valendo, e quem não pode alterar venda chegou na tela que reescreve preço.');
});

// =============================================================================
// UC-SEDIT-03 — charter §Non-Goals "❌ Edição de venda com return associada → backend 422"
//   + RUNBOOK-edit §5 (estado `bloqueado return_exist`) / §10.
// =============================================================================

it('UC-SEDIT-03 · venda com devolução associada não é editável (422)', function () {
    $venda = sellsEditVenda($this->bizId);
    $saleId = $venda['transaction_id'];

    // Fato independente por INSERT: a devolução existe ANTES da leitura.
    DB::table('transactions')->insert([
        'business_id' => $this->bizId,
        'location_id' => EstoqueFixture::locationId($this->bizId),
        'type' => 'sell_return',
        'status' => 'final',
        'payment_status' => 'paid',
        'return_parent_id' => $saleId,
        'transaction_date' => now(),
        'total_before_tax' => 0,
        'final_total' => 0,
        'created_by' => $this->user->id,
        'essentials_duration' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: a devolução foi mesmo gravada apontando pra esta venda.
    expect(DB::table('transactions')->where('return_parent_id', $saleId)->exists())->toBeTrue();

    $response = sellsEditGet($this, $saleId);

    $response->assertStatus(422);
    expect($response->json('success'))->toBe(0);
    expect((string) $response->json('msg'))->not->toBeEmpty(
        'O 422 do guard de devolução veio sem mensagem — o front não tem o que mostrar no toast '
        . '(RUNBOOK-edit §5, estado `bloqueado return_exist`).');
});

// =============================================================================
// UC-SEDIT-04 — charter §Non-Goals "❌ Edição após transaction_edit_days expirar → 422"
//   + RUNBOOK-edit §5 (estado `bloqueado edit_days`).
// =============================================================================

it('UC-SEDIT-04 · passado o transaction_edit_days, a venda trava (422) — e a de hoje abre', function () {
    // Metade A — venda velha: fora da janela de 30 dias declarada no beforeEach.
    $velha = sellsEditVenda($this->bizId);
    DB::table('transactions')->where('id', $velha['transaction_id'])
        ->update(['transaction_date' => now()->subDays(90)]);

    $bloqueado = sellsEditGet($this, $velha['transaction_id']);
    $bloqueado->assertStatus(422);
    expect($bloqueado->json('success'))->toBe(0);

    // Metade B — venda de hoje abre. Sem ela, o caso passaria se alguém travasse a tela pra
    // TODO MUNDO: prova que o bloqueio é do PRAZO, não da tela.
    $nova = sellsEditVenda($this->bizId);
    $liberado = sellsEditGet($this, $nova['transaction_id']);
    $liberado->assertStatus(200);
    expect(json_decode($liberado->getContent(), true)['component'])->toBe('Sells/Edit');
});

// =============================================================================
// UC-SEDIT-05 — charter §Goals "Form deferred via Inertia::defer()" + §UX Targets
//   (p95 first-paint < 800ms) + RUNBOOK-edit §9 DoD ("Defer payload + Deferred wrap").
// =============================================================================

it('UC-SEDIT-05 · o formulário pesado não viaja na primeira resposta (defer)', function () {
    $venda = sellsEditVenda($this->bizId);

    $response = sellsEditGet($this, $venda['transaction_id']);
    $response->assertStatus(200);
    $page = json_decode($response->getContent(), true);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: a tela renderizou de verdade — "form ausente" só significa
    // "deferido" se o resto do payload CHEGOU.
    expect($page['component'])->toBe('Sells/Edit');
    expect($page['props'])->toHaveKey('headline');
    expect($page['props'])->toHaveKey('permissions');
    expect($page['props'])->toHaveKey('urls');

    // O CONTRATO: `form` fica de fora do primeiro response...
    expect($page['props'])->not->toHaveKey('form');

    // ...e chega quando o front o pede (o `<Deferred data="form">` do Edit.tsx). Sem esta
    // segunda metade, o caso passaria se alguém simplesmente DELETASSE a prop.
    $deferido = sellsEditGet($this, $venda['transaction_id'], [
        'X-Inertia-Partial-Component' => 'Sells/Edit',
        'X-Inertia-Partial-Data' => 'form',
    ]);
    $deferido->assertStatus(200);
    $paginaForm = json_decode($deferido->getContent(), true);

    expect($paginaForm['props'])->toHaveKey('form');
    expect($paginaForm['props']['form'])->toHaveKey('sellDetails');
    expect(count($paginaForm['props']['form']['sellDetails']))->toBeGreaterThanOrEqual(1);
});

// =============================================================================
// UC-SEDIT-06 — charter §Goals "FSM safety: NUNCA setar current_stage_id" + §Non-Goals
//   ("❌ Mudança de status pra cancelled/completed direto") + ADR 0143 + REGRA MESTRE.
// =============================================================================

it('UC-SEDIT-06 · abrir o editor não altera a venda (GET é leitura pura)', function () {
    $venda = sellsEditVenda($this->bizId);
    $saleId = $venda['transaction_id'];

    $temFsm = Schema::hasColumn('transactions', 'current_stage_id');
    $colunas = array_filter(['updated_at', 'final_total', 'payment_status', 'status', $temFsm ? 'current_stage_id' : null]);
    $antes = DB::table('transactions')->where('id', $saleId)->first($colunas);

    // Percorre o caminho INTEIRO — inclusive o payload deferido, que é onde mora a lógica pesada.
    $response = sellsEditGet($this, $saleId, [
        'X-Inertia-Partial-Component' => 'Sells/Edit',
        'X-Inertia-Partial-Data' => 'form',
    ]);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: sem isto, "nada mudou" seria verdade só porque a request
    // abortou antes de tocar em qualquer coisa.
    $response->assertStatus(200);
    $page = json_decode($response->getContent(), true);
    expect($page['component'])->toBe('Sells/Edit');
    expect($page['props'])->toHaveKey('form');

    $depois = DB::table('transactions')->where('id', $saleId)->first($colunas);

    expect((array) $depois)->toBe((array) $antes,
        'Abrir o editor escreveu na transação — o charter §Non-Goals proíbe mudar status direto '
        . 'e a ADR 0143 protege current_stage_id (só via ExecuteStageActionService).');
});

// =============================================================================
// UC-SEDIT-07 — REGRA MESTRE valor/estoque + SDD §3.2 (incidente num_uf) + charter §Goals
//   (pre-fill). O que o formulário mostra é o que está gravado.
// =============================================================================

it('UC-SEDIT-07 · o pré-fill traz os valores do banco, sem fallback', function () {
    // 3 × 49,90 = 149,70 — fracionário de propósito (a família do incidente num_uf).
    $venda = sellsEditVenda($this->bizId, 3.0, 49.90);
    $saleId = $venda['transaction_id'];

    // Fato independente: o que o banco tem ANTES da leitura.
    $noBanco = DB::table('transactions')->where('id', $saleId)->first(['final_total']);
    expect(round((float) $noBanco->final_total, 2))->toBe(149.70);

    $response = sellsEditGet($this, $saleId, [
        'X-Inertia-Partial-Component' => 'Sells/Edit',
        'X-Inertia-Partial-Data' => 'form',
    ]);
    $response->assertStatus(200);
    $form = json_decode($response->getContent(), true)['props']['form'];

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: o payload chegou com a linha da venda.
    expect($form)->toHaveKey('transaction');
    expect($form)->toHaveKey('sellDetails');
    expect(count($form['sellDetails']))->toBe(1);

    // O CONTRATO: total e linha batem com o banco. Tolerância de centavo pelo decimal(22,4).
    expect(round((float) $form['transaction']['final_total'], 2))->toBe(149.70,
        'O total pré-preenchido divergiu do gravado — Larissa "corrige" em cima de número errado '
        . 'e salva o número errado (SDD §3.2, incidente num_uf).');

    $linha = $form['sellDetails'][0];
    expect(round((float) $linha['quantity_ordered'], 2))->toBe(3.0,
        'A quantidade pré-preenchida não é a da venda — pré-fill em fallback (incidente "venda em branco").');
    expect(round((float) $linha['sell_price_inc_tax'], 2))->toBe(49.90,
        'O preço unitário pré-preenchido não é o da venda — pré-fill em fallback.');
});

// =============================================================================
// UC-SEDIT-08 — a tela React é o padrão. O paliativo de 2026-10-01 (navegação React → 409 → Blade)
//   saiu em 2026-10-02; em 2026-12-17 ([W], grupo D das telas duplicadas) o link direto e o F5
//   deixaram de cair no Blade. `?classico=1` ainda abre o Blade, que salva pelo mesmo
//   SellPosController@update.
// =============================================================================

it('UC-SEDIT-08 · a navegação React, o link direto e o F5 abrem a tela React; ?classico abre o Blade', function () {
    $venda = sellsEditVenda($this->bizId);
    $id = $venda['transaction_id'];

    // Navegação React (X-Inertia): a tela Sells/Edit, que salva desde o UC-SEDIT-09.
    $react = sellsEditGet($this, $id);
    $react->assertOk();
    expect($react->json('component'))->toBe('Sells/Edit');
    expect($react->headers->get('X-Inertia-Location'))->toBeNull();

    // Visita de página inteira (link aberto direto, F5): a mesma tela React, não mais o Blade.
    $inteira = $this->flushHeaders()->get("/sells/{$id}/edit");
    $inteira->assertOk();
    $inteira->assertInertia(fn ($page) => $page->component('Sells/Edit', false));

    // Saída temporária: ?classico=1 segue no formulário Blade, que grava no mesmo update.
    $blade = $this->flushHeaders()->get("/sells/{$id}/edit?classico=1");
    $blade->assertOk();
    $blade->assertViewIs('sell.edit');
    expect($blade->getContent())->toContain(action([\App\Http\Controllers\SellPosController::class, 'update'], ['po' => $id]));
});

// =============================================================================
// UC-SEDIT-09 — a edição React SALVA, e salvar sem mexer não muda nada.
//   Âncora: REGRA MESTRE valor/estoque (proibicoes.md) + decisão [W] 2026-10-01 (opção B).
//   O payload abaixo é o que `edicaoVenda.ts::linhaParaEnvio` produz (números em pt-BR,
//   linha não mexida com os valores GRAVADOS) — os casos espelham tests/js/sells-edicao-venda.test.ts.
// =============================================================================

/** Venda com 3 linhas e total gravado "estranho" (210,1234) — o resíduo tem que sobreviver. */
function sedit9Venda(object $test): array
{
    $loc = EstoqueFixture::locationId($test->bizId);
    $produtos = [];
    foreach (['A', 'B', 'C'] as $k) {
        $p = EstoqueFixture::singleProduct($test->bizId);
        EstoqueFixture::setStock($p, 0, $loc, 10);
        $compra = (int) DB::table('transactions')->insertGetId([
            'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $loc,
            'payment_status' => 'paid', 'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0,
            'created_by' => $test->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);
        DB::table('purchase_lines')->insert([
            'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
            'quantity' => 10, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
            'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);
        $produtos[$k] = $p;
    }
    $contato = (int) DB::table('contacts')->where('business_id', $test->bizId)->orderBy('id')->value('id');

    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'location_id' => $loc, 'contact_id' => $contato, 'type' => 'sell', 'status' => 'final',
        'is_direct_sale' => 1, 'payment_status' => 'due', 'transaction_date' => now()->subDay()->startOfMinute(),
        'discount_type' => 'percentage', 'discount_amount' => 10, 'shipping_charges' => 0,
        'total_before_tax' => 265, 'final_total' => 210.1234, 'created_by' => $test->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // A: 100 com 10% → 90, qtd 2 · B: 50 com 5 fixo/un → 45, qtd 1
    // C: inconsistente como a criação React — inc gravado SEM o desconto de 10% (40, não 36)
    $linhas = [
        // `unit_price` = preço DEPOIS do desconto, sem imposto — o que createOrUpdateSellLines grava.
        'A' => ['qtd' => 2, 'antes' => 100, 'desc' => 10, 'tipo' => 'percentage', 'unit' => 90, 'inc' => 90],
        'B' => ['qtd' => 1, 'antes' => 50, 'desc' => 5, 'tipo' => 'fixed', 'unit' => 45, 'inc' => 45],
        'C' => ['qtd' => 1, 'antes' => 40, 'desc' => 10, 'tipo' => 'percentage', 'unit' => 36, 'inc' => 40],
    ];
    $ids = [];
    foreach ($linhas as $k => $l) {
        $ids[$k] = (int) DB::table('transaction_sell_lines')->insertGetId([
            'transaction_id' => $venda, 'product_id' => $produtos[$k]->productId,
            'variation_id' => $produtos[$k]->variations[0]['variation_id'], 'quantity' => $l['qtd'], 'quantity_returned' => 0,
            'unit_price_before_discount' => $l['antes'], 'unit_price' => $l['unit'], 'line_discount_type' => $l['tipo'],
            'line_discount_amount' => $l['desc'], 'unit_price_inc_tax' => $l['inc'], 'item_tax' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('variation_location_details')
            ->where('variation_id', $produtos[$k]->variations[0]['variation_id'])->where('location_id', $loc)
            ->update(['qty_available' => 10 - $l['qtd']]);
    }

    return ['id' => $venda, 'loc' => $loc, 'contato' => $contato, 'produtos' => $produtos, 'linhas' => $linhas, 'ids' => $ids];
}

/** O payload da tela React (edicaoVenda.ts), com as quantidades dadas. */
function sedit9Payload(array $v, array $qtd): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $produtos = [];
    foreach ($v['linhas'] as $k => $l) {
        $produtos[] = [
            'transaction_sell_lines_id' => $v['ids'][$k],
            'product_id' => $v['produtos'][$k]->productId,
            'variation_id' => $v['produtos'][$k]->variations[0]['variation_id'],
            'quantity' => $pt($qtd[$k] ?? $l['qtd']),
            'unit_price' => $pt($l['antes']),
            'unit_price_inc_tax' => $pt($l['inc']), // linha não mexida: valor GRAVADO
            'item_tax' => $pt(0),
            'tax_id' => null,
            'line_discount_amount' => $pt($l['desc']),
            'line_discount_type' => $l['tipo'],
            'imei_number' => '',
        ];
    }
    $data = (string) DB::table('transactions')->where('id', $v['id'])->value('transaction_date'); // ISO cru, como a tela manda

    return [
        '_method' => 'PUT', 'transaction_date' => $data, 'contact_id' => $v['contato'], 'location_id' => $v['loc'],
        'status' => 'final', 'discount_type' => 'percentage', 'discount_amount' => $pt(10), 'tax_rate_id' => null,
        'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1, 'products' => $produtos,
    ];
}

function sedit9Estado(array $v): array
{
    return [
        'final_total' => (string) DB::table('transactions')->where('id', $v['id'])->value('final_total'),
        'linhas' => DB::table('transaction_sell_lines')->where('transaction_id', $v['id'])->orderBy('id')
            ->get(['quantity', 'unit_price_before_discount', 'unit_price', 'unit_price_inc_tax', 'line_discount_amount'])
            ->map(fn ($r) => array_map('strval', (array) $r))->all(),
        'estoque' => collect($v['produtos'])->map(fn ($p) => EstoqueFixture::currentStock($p, 0, $v['loc']))->all(),
    ];
}

/** O update grava com a sessão de produção: `business` é o MODELO (SetSessionData), não array. */
function sedit9Sessao(object $test): void
{
    $business = \App\Business::findOrFail($test->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    session(['business' => $business]);
    foreach (['sell.update', 'direct_sell.access'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $test->user->givePermissionTo($perm);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

it('UC-SEDIT-09 · salvar pela tela React SEM mexer não muda total, linhas nem estoque', function () {
    sedit9Sessao($this);
    $v = sedit9Venda($this);
    $antes = sedit9Estado($v);

    $resposta = $this->put("/pos/{$v['id']}", sedit9Payload($v, []));
    $resposta->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(
        1,
        (int) data_get(session('status'), 'success', 0),
        'update não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE)
    );

    expect(sedit9Estado($v))->toBe($antes);
    expect($antes['final_total'])->toBe('210.1234');
});

it('UC-SEDIT-09 · mudar uma quantidade aplica só a diferença, na regra do servidor', function () {
    sedit9Sessao($this);
    $v = sedit9Venda($this);

    $this->put("/pos/{$v['id']}", sedit9Payload($v, ['A' => 3]))->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(1, (int) data_get(session('status'), 'success', 0), json_encode(session('status')));

    // 210,1234 gravado + 1 unidade de A (90) com o desconto de 10% do pedido = + 81
    expect((string) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe('291.1234');
    expect(EstoqueFixture::currentStock($v['produtos']['A'], 0, $v['loc']))->toBe(7.0); // 10 − 3
    expect(EstoqueFixture::currentStock($v['produtos']['B'], 0, $v['loc']))->toBe(9.0); // intacto
});

it('UC-SEDIT-09 · a tela React envia pra SellPosController@update (/pos/{id}), não pro /sells/{id} sem método', function () {
    $venda = sellsEditVenda($this->bizId);
    // `urls` é prop de 1º nível (não está no `form` deferido): visita completa, sem partial.
    $r = sellsEditGet($this, $venda['transaction_id']);
    $r->assertOk();
    expect($r->json('props.urls.submit'))->toBe('/pos/'.$venda['transaction_id']);
});

// =============================================================================
// UC-SEDIT-10 — o alerta "Cliente vencido" mostra a dívida do cliente no valor certo.
//   Smoke prod 2026-10-02 (biz=1): a tela React mostrava 100× a dívida que o Blade mostrava,
//   porque `dues_total` re-parseava o texto pt-BR e a vírgula decimal sumia.
// =============================================================================

/** Contato próprio do caso: a dívida dele é só a venda que o teste cria (sem herdar o seed). */
function sedit10Contato(object $test): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $test->bizId,
        'type' => 'customer',
        'name' => 'SEDIT10-'.uniqid(),
        'mobile' => '',
        'created_by' => $test->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('UC-SEDIT-10 · o alerta de cliente vencido traz a dívida no valor certo', function (float $preco, bool $quitada, float $esperado) {
    $venda = sellsEditVenda($this->bizId, 1.0, $preco);
    $saleId = $venda['transaction_id'];
    $contato = sedit10Contato($this);
    DB::table('transactions')->where('id', $saleId)->update(['contact_id' => $contato]);

    if ($quitada) {
        DB::table('transaction_payments')->insert([
            'transaction_id' => $saleId, 'payment_for' => $contato, 'business_id' => $this->bizId,
            'amount' => $preco, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(),
            'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Fato independente: a dívida pela mesma conta que o Blade usa (Util::getContactDue).
    $noBanco = round((float) app(\App\Utils\TransactionUtil::class)->getContactDue($contato, $this->bizId), 2);
    expect($noBanco)->toBe($esperado);

    $response = sellsEditGet($this, $saleId, [
        'X-Inertia-Partial-Component' => 'Sells/Edit',
        'X-Inertia-Partial-Data' => 'form',
    ]);
    $response->assertStatus(200);
    $form = json_decode($response->getContent(), true)['props']['form'];

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: o cliente do payload é o contato do caso.
    expect($form['customer']['id'])->toBe($contato);

    \PHPUnit\Framework\Assert::assertSame(
        $esperado,
        round((float) $form['customer']['dues_total'], 2),
        'dues_total diverge da dívida do cliente — o alerta "Cliente vencido" mostra outro valor que o Blade.'
    );
})->with([
    'dívida 500,00' => [500.0, false, 500.0],
    'dívida 1.234,56 (milhar)' => [1234.56, false, 1234.56],
    'dívida zero (quitada)' => [500.0, true, 0.0],
]);

// =============================================================================
// UC-SEDIT-11 — editar uma venda de REPARO pela lista de vendas não apaga as datas do reparo.
//   Âncora: Modules/Repair DataController::after_sale_saved — grava os campos de reparo só se
//   vierem no request, mas zerava entrega/conclusão quando NÃO vinham. A edição pela lista
//   (Sells/Edit React e sell.edit Blade) não manda campo de reparo nenhum.
// =============================================================================

it('UC-SEDIT-11 · salvar a venda de reparo sem campos de reparo preserva entrega e conclusão; enviados vazios, limpam', function () {
    if (! Schema::hasColumn('transactions', 'repair_due_date')) {
        $this->markTestSkipped('colunas do Repair ausentes neste banco');
    }
    sedit9Sessao($this);
    $v = sedit9Venda($this);
    DB::table('transactions')->where('id', $v['id'])->update([
        'sub_type' => 'repair',
        'repair_serial_no' => 'SN-ANTES',
        'repair_due_date' => '2026-10-10 14:00:00',
        'repair_completed_on' => '2026-10-05 09:30:00',
    ]);
    $ler = fn () => DB::table('transactions')->where('id', $v['id'])
        ->first(['repair_serial_no', 'repair_due_date', 'repair_completed_on']);

    // 1) Como a edição pela lista manda: nenhum campo de data. O serial vai junto só para provar
    //    que o hook do Repair RODOU neste ambiente — sem isso, "não apagou" passaria vazio.
    $this->put("/pos/{$v['id']}", sedit9Payload($v, []) + ['repair_serial_no' => 'SN-DEPOIS'])
        ->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(1, (int) data_get(session('status'), 'success', 0), json_encode(session('status')));
    $depois = $ler();
    expect($depois->repair_serial_no)->toBe('SN-DEPOIS');
    expect((string) $depois->repair_due_date)->toBe('2026-10-10 14:00:00');
    expect((string) $depois->repair_completed_on)->toBe('2026-10-05 09:30:00');

    // 2) Como o PDV de reparo manda quando a pessoa apaga as datas: chave presente e vazia.
    $this->put("/pos/{$v['id']}", sedit9Payload($v, []) + ['repair_due_date' => '', 'repair_completed_on' => ''])
        ->assertSessionHasNoErrors();
    $limpo = $ler();
    expect($limpo->repair_due_date)->toBeNull();
    expect($limpo->repair_completed_on)->toBeNull();
});

// =============================================================================
// UC-SEDIT-12 — a edição de uma venda de reparo traz a seção Reparo com o que está gravado.
//   Âncora: decisão [W] 2026-10-01 (reparo é um TIPO de venda) + UC-S05 do Sells/Create (as
//   mesmas opções do PDV de reparo). Venda comum não ganha a seção.
// =============================================================================

it('UC-SEDIT-12 · venda de reparo abre a edição com as opções do Repair e os valores gravados; venda comum vem sem', function () {
    if (! Schema::hasTable('repair_statuses') || ! Schema::hasColumn('transactions', 'repair_due_date')) {
        $this->markTestSkipped('tabelas/colunas do Repair ausentes neste banco');
    }
    $status = (int) DB::table('repair_statuses')->insertGetId([
        'name' => 'Em bancada UC-SEDIT-12', 'color' => '#2563eb', 'sort_order' => 1,
        'business_id' => $this->bizId, 'is_completed_status' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pedirForm = fn (int $id) => json_decode(sellsEditGet($this, $id, [
        'X-Inertia-Partial-Component' => 'Sells/Edit',
        'X-Inertia-Partial-Data' => 'form',
    ])->getContent(), true)['props']['form'];

    $comum = sellsEditVenda($this->bizId);
    expect($pedirForm($comum['transaction_id'])['reparo'])->toBeNull();

    $reparo = sellsEditVenda($this->bizId);
    DB::table('transactions')->where('id', $reparo['transaction_id'])->update([
        'sub_type' => 'repair',
        'repair_status_id' => $status,
        'repair_serial_no' => 'SN-EDIT',
        'repair_due_date' => '2026-10-10 14:00:00',
        'repair_completed_on' => null,
        'repair_defects' => '[{"value":"tela"},{"value":"bateria"}]',
        'repair_checklist' => '{"Liga":"yes"}',
    ]);
    $secao = $pedirForm($reparo['transaction_id'])['reparo'];

    expect($secao)->not->toBeNull();
    // Opções do PRÓPRIO business (o status criado acima está na lista).
    expect(collect($secao['opcoes']['statuses'])->pluck('id')->all())->toContain($status);
    expect($secao['opcoes']['osOrigem'])->toBeNull();
    // Valores gravados, no formato do ReparoForm — data crua do banco, sem formato da empresa.
    expect($secao['valor']['repair_status_id'])->toBe($status);
    expect($secao['valor']['repair_serial_no'])->toBe('SN-EDIT');
    expect($secao['valor']['repair_due_date'])->toBe('2026-10-10T14:00');
    expect($secao['valor']['repair_completed_on'])->toBe('');
    expect($secao['valor']['defeitos'])->toBe(['tela', 'bateria']);
    expect($secao['valor']['checklist'])->toBe(['Liga' => 'yes']);
});

it('UC-SEDIT-03 · devolução de outro business não bloqueia venda desta empresa', function () {
    $outro = EstoqueFixture::secondBusinessId();
    if ($outro === null) {
        $this->markTestSkipped('Segundo business fictício ausente.');
    }
    $venda = sellsEditVenda($this->bizId);
    DB::table('transactions')->insert([
        'business_id' => $outro, 'location_id' => EstoqueFixture::locationId($outro),
        'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'paid',
        'return_parent_id' => $venda['transaction_id'], 'transaction_date' => now(),
        'total_before_tax' => 0, 'final_total' => 0, 'created_by' => $this->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(DB::table('transactions')->where('business_id', $outro)
        ->where('return_parent_id', $venda['transaction_id'])->exists())->toBeTrue();
    sellsEditGet($this, $venda['transaction_id'])->assertOk();
});
it('UC-SEDIT-09/16 · base V3 salva sem mexer e preserva pagamentos mesmo com sell.payments', function () {
    sedit9Sessao($this);
    Permission::findOrCreate('sell.payments', 'web');
    $this->user->givePermissionTo('sell.payments');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $v = sedit9Venda($this);
    DB::table('transactions')->where('id', $v['id'])->update(['custom_field_1' => 'Pedido fictício', 'staff_note' => 'Texto original']);
    DB::table('transaction_payments')->insert([
        'transaction_id' => $v['id'], 'payment_for' => $v['contato'], 'business_id' => $this->bizId,
        'amount' => 30, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(),
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pagamentos = fn () => DB::table('transaction_payments')->where('transaction_id', $v['id'])->orderBy('id')->get()->toJson();
    $antesPagamentos = $pagamentos();
    $antes = sedit9Estado($v);
    $transacao = \App\Transaction::where('business_id', $this->bizId)->findOrFail($v['id']);
    $base = app(\App\Services\Sells\BaseEdicaoVendaV3::class)->daVenda($transacao);
    $payload = array_replace($base, sedit9Payload($v, []), ['is_credit_sale' => 1]);
    $this->put("/pos/{$v['id']}", $payload)->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status')));
    expect(sedit9Estado($v))->toBe($antes);
    expect($pagamentos())->toBe($antesPagamentos);
    expect(DB::table('transactions')->where('id', $v['id'])->value('custom_field_1'))->toBe('Pedido fictício');
    expect(DB::table('transactions')->where('id', $v['id'])->value('staff_note'))->toBe('Texto original');
});
// =============================================================================
// UC-SEDIT-19 — item vendido em unidade secundária (caixa de 12) sobrevive à edição React.
//   Antes a tela não mandava a unidade: salvar sem mexer gravava 2 unidades no lugar de 24,
//   devolvia 22 ao estoque e apagava a unidade da linha. O payload abaixo é o de
//   `edicaoVenda.ts::linhaParaEnvio` (tests/js/sells-edicao-venda.test.ts, mesmo caso).
// =============================================================================

/** Venda de 24 unidades a 5,00 com 0,50 fixo/un de desconto (= 108), gravada como 2 caixas. */
function sedit19Venda(object $test): array
{
    $loc = EstoqueFixture::locationId($test->bizId);
    $p = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($p, 0, $loc, 100);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $loc,
        'payment_status' => 'paid', 'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => 100, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);
    $caixa = (int) DB::table('units')->insertGetId([
        'business_id' => $test->bizId, 'actual_name' => 'Caixa SEDIT19', 'short_name' => 'cx', 'allow_decimal' => 0,
        'base_unit_id' => $p->unitId, 'base_unit_multiplier' => 12, 'created_by' => $test->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $contato = (int) DB::table('contacts')->where('business_id', $test->bizId)->orderBy('id')->value('id');
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'location_id' => $loc, 'contact_id' => $contato, 'type' => 'sell', 'status' => 'final',
        'is_direct_sale' => 1, 'payment_status' => 'due', 'transaction_date' => now()->subDay()->startOfMinute(),
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0,
        'total_before_tax' => 108, 'final_total' => 108, 'created_by' => $test->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => 24, 'quantity_returned' => 0, 'unit_price_before_discount' => 5, 'unit_price' => 4.5,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0.5, 'unit_price_inc_tax' => 4.5, 'item_tax' => 0,
        'sub_unit_id' => $caixa, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('variation_location_details')->where('variation_id', $p->variations[0]['variation_id'])
        ->where('location_id', $loc)->update(['qty_available' => 76]);

    return ['id' => $venda, 'loc' => $loc, 'contato' => $contato, 'p' => $p, 'caixa' => $caixa, 'linha' => $linha];
}

/** O que a tela manda para a linha em caixas (quantidade em caixas, preços da caixa). */
function sedit19Payload(array $v, float $caixas): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');

    return [
        '_method' => 'PUT', 'transaction_date' => (string) DB::table('transactions')->where('id', $v['id'])->value('transaction_date'),
        'contact_id' => $v['contato'], 'location_id' => $v['loc'], 'status' => 'final', 'discount_type' => 'fixed',
        'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'products' => [[
            'transaction_sell_lines_id' => $v['linha'], 'product_id' => $v['p']->productId,
            'variation_id' => $v['p']->variations[0]['variation_id'], 'quantity' => $pt($caixas),
            'unit_price' => $pt(60), 'unit_price_inc_tax' => $pt(54), 'item_tax' => $pt(0), 'tax_id' => null,
            'line_discount_amount' => $pt(6), 'line_discount_type' => 'fixed', 'imei_number' => '',
            'sub_unit_id' => $v['caixa'], 'product_unit_id' => $v['p']->unitId, 'base_unit_multiplier' => 12,
        ]],
    ];
}

function sedit19Linha(array $v): array
{
    return array_map('strval', (array) DB::table('transaction_sell_lines')->where('id', $v['linha'])
        ->first(['quantity', 'unit_price_before_discount', 'unit_price', 'line_discount_amount', 'unit_price_inc_tax', 'sub_unit_id']));
}

it('UC-SEDIT-19 · o editor entrega a linha em caixas, com a unidade e o multiplicador', function () {
    $v = sedit19Venda($this);
    $r = sellsEditGet($this, $v['id'], ['X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form']);
    $r->assertOk();
    $linha = json_decode($r->getContent(), true)['props']['form']['sellDetails'][0];

    expect((int) $linha['sub_unit_id'])->toBe($v['caixa']);
    expect((int) $linha['unit_id'])->toBe($v['p']->unitId);
    expect((float) $linha['sub_unit_multiplier'])->toBe(12.0);
    expect((float) $linha['quantity_ordered'])->toBe(2.0);        // 24 / 12
    expect((float) $linha['unit_price_before_discount'])->toBe(60.0); // 5 × 12
    expect((float) $linha['sell_price_inc_tax'])->toBe(54.0);     // 4,5 × 12
    expect((float) $linha['line_discount_amount'])->toBe(0.5);    // o edit não converte o fixo: a tela multiplica
});

it('UC-SEDIT-19 · salvar sem mexer não muda a linha, a unidade, o total nem o estoque', function () {
    sedit9Sessao($this);
    $v = sedit19Venda($this);
    $antes = sedit19Linha($v);

    $this->put("/pos/{$v['id']}", sedit19Payload($v, 2))->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(1, (int) data_get(session('status'), 'success', 0), json_encode(session('status')));

    expect(sedit19Linha($v))->toBe($antes);
    expect((float) $antes['quantity'])->toBe(24.0);
    expect((string) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe('108.0000');
    expect(EstoqueFixture::currentStock($v['p'], 0, $v['loc']))->toBe(76.0);
});

it('UC-SEDIT-19 · uma caixa a mais grava 36 unidades, tira 12 do estoque e soma 54 ao total', function () {
    sedit9Sessao($this);
    $v = sedit19Venda($this);

    $this->put("/pos/{$v['id']}", sedit19Payload($v, 3))->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(1, (int) data_get(session('status'), 'success', 0), json_encode(session('status')));

    $linha = sedit19Linha($v);
    expect((float) $linha['quantity'])->toBe(36.0);
    expect((int) $linha['sub_unit_id'])->toBe($v['caixa']);
    expect((float) $linha['unit_price_inc_tax'])->toBe(4.5);
    expect((string) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe('162.0000'); // 108 + 54
    expect(EstoqueFixture::currentStock($v['p'], 0, $v['loc']))->toBe(64.0); // 76 − 12
});

// =============================================================================
// UC-SEDIT-20 — kit (combo) e adicional sobrevivem à edição React. Antes a tela não mandava as linhas
//   filhas: o servidor apagava as peças do kit (devolvendo-as ao estoque) e os adicionais. Payload =
//   `edicaoVenda.ts::linhaParaEnvio` (tests/js/sells-edicao-venda.test.ts, mesmos casos).
// =============================================================================

/** Venda de 2 kits a 30,00 (cada kit = 3 peças a 10,00) e um adicional de 2 × 3,00. Total 66,00. */
function sedit20Venda(object $test): array
{
    $loc = EstoqueFixture::locationId($test->bizId);
    $kit = EstoqueFixture::singleProduct($test->bizId);
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    $peca = EstoqueFixture::singleProduct($test->bizId);
    $extra = EstoqueFixture::singleProduct($test->bizId, false);
    EstoqueFixture::setStock($peca, 0, $loc, 100);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $loc,
        'payment_status' => 'paid', 'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $peca->productId, 'variation_id' => $peca->variations[0]['variation_id'],
        'quantity' => 100, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);
    $contato = (int) DB::table('contacts')->where('business_id', $test->bizId)->orderBy('id')->value('id');
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'location_id' => $loc, 'contact_id' => $contato, 'type' => 'sell', 'status' => 'final',
        'is_direct_sale' => 1, 'payment_status' => 'due', 'transaction_date' => now()->subDay()->startOfMinute(),
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0,
        'total_before_tax' => 66, 'final_total' => 66, 'created_by' => $test->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = fn (EstoqueProduto $p, float $qtd, float $preco, ?int $pai = null, ?string $tipo = null) => (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price_before_discount' => $preco, 'unit_price' => $preco,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'unit_price_inc_tax' => $preco, 'item_tax' => 0,
        'parent_sell_line_id' => $pai, 'children_type' => $tipo ?? '', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $kitId = $linha($kit, 2, 30);
    $pecaId = $linha($peca, 6, 10, $kitId, 'combo');
    $extraId = $linha($extra, 2, 3, $kitId, 'modifier');
    DB::table('variation_location_details')->where('variation_id', $peca->variations[0]['variation_id'])
        ->where('location_id', $loc)->update(['qty_available' => 94]);

    return compact('venda', 'loc', 'contato', 'kit', 'peca', 'extra', 'kitId', 'pecaId', 'extraId');
}

function sedit20Payload(array $v, float $kits, float $pecas, bool $comFilhas = true): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $linha = [
        'transaction_sell_lines_id' => $v['kitId'], 'product_id' => $v['kit']->productId,
        'variation_id' => $v['kit']->variations[0]['variation_id'], 'quantity' => $pt($kits),
        'unit_price' => $pt(30), 'unit_price_inc_tax' => $pt(30), 'item_tax' => $pt(0), 'tax_id' => null,
        'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '',
    ];
    if ($comFilhas) {
        $linha += [
            'product_type' => 'combo',
            'combo' => [['transaction_sell_lines_id' => $v['pecaId'], 'product_id' => $v['peca']->productId,
                'variation_id' => $v['peca']->variations[0]['variation_id'], 'quantity' => $pecas]],
            'modifier' => [$v['extra']->variations[0]['variation_id']], 'modifier_sell_line_id' => [$v['extraId']],
            'modifier_quantity' => [2], 'modifier_price' => [$pt(3)], 'modifier_set_id' => [$v['extra']->productId],
        ];
    }

    return [
        '_method' => 'PUT', 'transaction_date' => (string) DB::table('transactions')->where('id', $v['venda'])->value('transaction_date'),
        'contact_id' => $v['contato'], 'location_id' => $v['loc'], 'status' => 'final', 'discount_type' => 'fixed',
        'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'products' => [$linha],
    ];
}

/** Sessão do update com o módulo de adicionais ligado (o servidor só guarda adicional com ele). */
function sedit20Sessao(object $test): void
{
    sedit9Sessao($test);
    $business = session('business');
    $business->enabled_modules = array_values(array_unique(array_merge((array) $business->enabled_modules, ['modifiers'])));
    // No banco também: o SetSessionData pode recarregar a empresa no request (rollback no fim do teste).
    DB::table('business')->where('id', $test->bizId)->update(['enabled_modules' => json_encode($business->enabled_modules)]);
    session(['business' => $business]);
}

function sedit20Salvar(object $test, array $payload): void
{
    $test->put("/pos/{$payload['_v']}", array_diff_key($payload, ['_v' => 1]))->assertSessionHasNoErrors();
    \PHPUnit\Framework\Assert::assertSame(1, (int) data_get(session('status'), 'success', 0), json_encode(session('status')));
}

it('UC-SEDIT-20 · o editor entrega o kit com as peças', function () {
    $v = sedit20Venda($this);
    $r = sellsEditGet($this, $v['venda'], ['X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form']);
    $r->assertOk();
    $detalhes = json_decode($r->getContent(), true)['props']['form']['sellDetails'];

    expect(count($detalhes))->toBe(1); // as filhas não viram linha da tela
    expect($detalhes[0]['product_type'])->toBe('combo');
    expect((int) $detalhes[0]['combo_products'][0]['id'])->toBe($v['pecaId']);
    expect((float) $detalhes[0]['combo_products'][0]['quantity'])->toBe(6.0);
});

it('UC-SEDIT-20 · salvar sem mexer mantém peças, adicional, total e estoque', function () {
    sedit20Sessao($this);
    $v = sedit20Venda($this);

    sedit20Salvar($this, sedit20Payload($v, 2, 6) + ['_v' => $v['venda']]);

    expect((float) DB::table('transaction_sell_lines')->where('id', $v['pecaId'])->value('quantity'))->toBe(6.0);
    expect((float) DB::table('transaction_sell_lines')->where('id', $v['extraId'])->value('quantity'))->toBe(2.0);
    expect((string) DB::table('transactions')->where('id', $v['venda'])->value('final_total'))->toBe('66.0000');
    expect(EstoqueFixture::currentStock($v['peca'], 0, $v['loc']))->toBe(94.0);
});

it('UC-SEDIT-20 · sem as filhas no envio (o defeito) as peças somem e voltam ao estoque', function () {
    sedit20Sessao($this);
    $v = sedit20Venda($this);

    sedit20Salvar($this, sedit20Payload($v, 2, 6, false) + ['_v' => $v['venda']]);

    expect(DB::table('transaction_sell_lines')->where('id', $v['pecaId'])->exists())->toBeFalse();
    expect(EstoqueFixture::currentStock($v['peca'], 0, $v['loc']))->toBe(100.0);
});

it('UC-SEDIT-20 · 3 kits levam as peças para 9, tiram 3 do estoque e somam 30 ao total', function () {
    sedit20Sessao($this);
    $v = sedit20Venda($this);

    sedit20Salvar($this, sedit20Payload($v, 3, 9) + ['_v' => $v['venda']]);

    expect((float) DB::table('transaction_sell_lines')->where('id', $v['pecaId'])->value('quantity'))->toBe(9.0);
    expect((string) DB::table('transactions')->where('id', $v['venda'])->value('final_total'))->toBe('96.0000'); // 66 + 30
    expect(EstoqueFixture::currentStock($v['peca'], 0, $v['loc']))->toBe(91.0); // 94 − 3
});

// UC-SEDIT-31 — a tela de editar em português (VendaEmPortugues) muda rótulo, nunca o que volta gravado.
it('UC-SEDIT-31 · abrir a edição com o usuário em inglês traz os mesmos dados para gravar que em português, e salvar sem mexer não muda a venda', function () {
    sedit9Sessao($this);
    $v = sedit9Venda($this);
    DB::table('transactions')->where('id', $v['id'])->update(['payment_status' => 'partial', 'staff_note' => 'Default', 'additional_notes' => 'Walk-In Customer', 'custom_field_1' => 'Bank Transfer']);
    DB::table('transaction_payments')->insert(['transaction_id' => $v['id'], 'payment_for' => $v['contato'], 'business_id' => $this->bizId, 'amount' => 30, 'method' => 'custom_pay_1',
        'note' => 'Custom Payment 1', 'is_return' => 0, 'paid_on' => now()->startOfDay(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('business_locations')->where('id', $v['loc'])->update(['default_payment_accounts' => json_encode(['custom_pay_1' => ['is_enabled' => 1], 'bank_transfer' => ['is_enabled' => 1]])]);
    $abrir = function (string $idioma) use ($v): array {
        session(['user.language' => $idioma]);
        $props = sellsEditGet($this, $v['id'], ['X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])->assertOk()->json('props.form');

        return $props;
    };
    $linhas = fn (string $tabela): string => DB::table($tabela)->where($tabela === 'transactions' ? 'id' : 'transaction_id', $v['id'])->orderBy('id')->get()
        ->map(fn ($l) => array_diff_key((array) $l, ['updated_at' => 1]))->toJson(JSON_PRETTY_PRINT);
    $antes = [$linhas('transactions'), $linhas('transaction_sell_lines'), $linhas('transaction_payments')];

    $ingles = $abrir('en');
    expect($ingles)->toEqual($abrir('pt'))->and($ingles['paymentTypes']['custom_pay_1'])->toBe('PIX');
    expect(json_encode($ingles['paymentLines']))->toContain('Custom Payment 1'); // texto escrito por alguém não é traduzido

    session(['user.language' => 'en']);
    $this->put("/pos/{$v['id']}", sedit9Payload($v, ['staff_note' => 'Default', 'sale_note' => 'Walk-In Customer', 'custom_field_1' => 'Bank Transfer']))->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status')));
    expect([$linhas('transactions'), $linhas('transaction_sell_lines'), $linhas('transaction_payments')])->toBe($antes);
});

// UC-SEDIT-54 — com o endereço digitado ou o F5, a página anterior é a própria edição: back() voltava para ela sem parar.
it('UC-SEDIT-54 · a venda que não pode ser editada leva à lista com o motivo, sem ficar voltando para si mesma', function (string $endereco, string $causa) {
    sedit9Sessao($this);
    session(['business.transaction_edit_days' => 30, 'user.language' => 'pt']);
    $id = sellsEditVenda($this->bizId)['transaction_id'];
    if ($causa === 'prazo') {
        DB::table('transactions')->where('id', $id)->update(['transaction_date' => now()->subDays(90)]);
    } else {
        DB::table('transactions')->where('id', $id)->update(['status' => 'cancelled']);
    }
    $edicao = url(str_replace('{id}', (string) $id, $endereco));

    $this->flushHeaders()->from($edicao)->get($edicao)->assertRedirect(url('/sells'));
    expect((int) session('status.success'))->toBe(0)
        ->and((string) session('status.msg'))->toContain($causa === 'prazo' ? 'prazo de 30 dias' : 'cancelada');

    // Quem veio de outra tela volta para ela, com os filtros.
    $this->flushHeaders()->from(url('/sells?status=paid'))->get($edicao)->assertRedirect(url('/sells?status=paid'));
})->with([
    'editor atual, fora do prazo' => ['/sells/{id}/edit', 'prazo'],
    'editor atual, cancelada' => ['/sells/{id}/edit', 'cancelada'],
    'editor novo, fora do prazo' => ['/sells/{id}/edit-v3', 'prazo'],
    'PDV, fora do prazo' => ['/pos/{id}/edit', 'prazo'],
]);

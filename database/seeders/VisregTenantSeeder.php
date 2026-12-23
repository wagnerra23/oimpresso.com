<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder MINIMAL de tenant pro gate de regressão visual autenticado (US-GOV-013 Fase B).
 *
 * Substitui o DummyBusinessSeeder (demo UltimatePOS de 2018, 1464 linhas) que estava
 * PODRE contra o schema atual: inseria em `contacts.first_name` (coluna removida) →
 * "Unknown column" → sem business → AuthBridgeSmokeTest skipava → telas autenticadas
 * (99% do app, onde mora o risco visual) ficavam fora do gate.
 *
 * Em vez de caçar drift coluna-a-coluna nas ~30 tabelas do demo, este seeder cria o
 * MÍNIMO bootável pro smoke renderizar `/financeiro/unificado` e `/sells`:
 *
 *   - 1 currency (reusa a 1ª de CurrenciesTableSeeder, ou cria BRL fallback)
 *   - business 1 + business_location 1 + invoice_scheme 1 + invoice_layout 1
 *   - admin (user id=1, business_id=1) com role spatie `Admin#1`
 *   - 1 contato default "Walk-In Customer" (POS/Sells referencia)
 *
 * Por que role `Admin#1` basta (sem enumerar permissões): o Gate::before em
 * AuthServiceProvider concede TODAS as abilities a quem `hasRole('Admin#'.$business_id)`.
 *
 * ⚠️ PONTO CEGO DECLARADO (medido 2026-08-11) — o que as baselines NÃO fotografam:
 * "todas as abilities" vale pra PERMISSÃO (camada 3), e NÃO instala MÓDULO (camada 1).
 * Este seeder tem ZERO ocorrência de package_details/subscription/enabled_modules, e o
 * `Gate::before` só concede `superadmin` por USERNAME (config/constants.php →
 * ADMINISTRATOR_USERNAMES, ausente no workflow) — o `visreg_admin` não é superadmin.
 * Logo, em 25 módulos o `DataController` cai em `hasThePermissionInSubscription(...)`
 * = false e NUNCA injeta a entrada no `shell.menu`. Consequência medida:
 *   - a SUB-NAV de área some (ex.: `JanaSubNav` faz `return null` sem ghosts) —
 *     10 das 15 telas do manifesto visreg;
 *   - a SIDEBAR sai sem as entradas desses módulos — 15 de 15.
 * A página ABRE (permissão comum basta) e o pixel-diff é estável, então isto NÃO é
 * falso-verde: é BURACO DE COBERTURA. O gate protege o miolo da Page e não vê o chrome
 * derivado de `shell.menu`. Um PR que quebre as abas passa verde.
 *
 * NÃO semeie assinaturas "pra consertar" sem decidir o rebaseline: ligar módulos muda as
 * 15 baselines DE UMA VEZ, e rebaseline em massa é exatamente quando regressão real entra
 * sem ser vista. Se for feito, uma tela por PR, com o diff olhado. Decisão [W].
 *
 * Por que só colunas existentes + as NOT-NULL-sem-default: o gate roda MySQL com
 * `'strict' => false` (config/database.php) → colunas omitidas ganham default implícito.
 *
 * IDEMPOTENTE: re-rodar é no-op (browser tests NÃO usam RefreshDatabase — Pest.php).
 *
 * @see tests/Browser/CoreScreens/AuthBridgeSmokeTest.php
 * @see .github/workflows/visual-regression.yml
 * @see app/Providers/AuthServiceProvider.php (Gate::before — Admin#N = tudo)
 * @see app/Http/Middleware/SetSessionData.php (exige business + currency)
 */
class VisregTenantSeeder extends Seeder
{
    public function run(): void
    {
        // Tier 0 · repo PUBLICO: este seeder cria login com senha CONHECIDA no codigo-fonte.
        // Rodar em producao publicaria uma porta de entrada (a senha esta no GitHub, aberta).
        // CI usa APP_ENV=testing e o CT100 usa staging — ambos passam. So producao aborta.
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture com senha publica NAO roda em producao (APP_ENV=production).');
        }

        if (DB::table('business')->where('id', 1)->exists()) {
            $this->ensureAdminRole();
            $this->ensureManageModulesPermission();
            $this->ensureGovernancePermissions();
            $this->ensureProduct();
            $this->ensurePontoSubscription();
            $this->ensureAsset();

            return;
        }

        $currencyId = DB::table('currencies')->min('id');
        if (! $currencyId) {
            $currencyId = DB::table('currencies')->insertGetId([
                'country' => 'Brasil', 'currency' => 'Real', 'code' => 'BRL',
                'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',',
            ]);
        }

        // FK circular: business.owner_id → users.id e users.business_id → business.id.
        // Mesma saída do DummyBusinessSeeder legacy: desliga checagem durante o bootstrap.
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            DB::table('business')->insert([
                'id' => 1,
                'name' => 'Tenant Visual Regression',
                'currency_id' => $currencyId,
                'owner_id' => 1,
                'time_zone' => 'America/Sao_Paulo',
            ]);

            DB::table('users')->insert([
                'id' => 1,
                'user_type' => 'user',
                'surname' => 'Sr.',
                'first_name' => 'Admin',
                'last_name' => 'Visreg',
                'username' => 'visreg_admin',
                'email' => 'visreg-admin@example.test',
                'password' => Hash::make('visreg-secret-not-for-prod'),
                'language' => 'pt',
                'business_id' => 1,
                'status' => 'active',
                'allow_login' => 1,
            ]);

            DB::table('invoice_schemes')->insert([
                'id' => 1, 'business_id' => 1, 'name' => 'Default', 'scheme_type' => 'blank',
            ]);

            DB::table('invoice_layouts')->insert([
                'id' => 1, 'business_id' => 1, 'name' => 'Default',
            ]);

            DB::table('business_locations')->insert([
                'id' => 1,
                'business_id' => 1,
                'name' => 'Matriz',
                'country' => 'Brasil',
                'state' => 'SP',
                'city' => 'Sao Paulo',
                'zip_code' => '0000000',
                'invoice_scheme_id' => 1,
                'invoice_layout_id' => 1,
            ]);

            DB::table('contacts')->insert([
                'business_id' => 1,
                'type' => 'customer',
                'name' => 'Walk-In Customer',
                'contact_id' => 'CO0001',
                'mobile' => '',
                'created_by' => 1,
                'is_default' => 1,
            ]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $this->ensureAdminRole();
        $this->ensureManageModulesPermission();
        $this->ensureGovernancePermissions();
        $this->ensureProduct();
        $this->ensurePontoSubscription();
        $this->ensureAsset();
    }

    /**
     * Um bem do Patrimônio (2026-09-30, decisão [W] — "inclua um bem no seed do tenant e
     * recapture"). Sem ele a evidência visual de `Patrimonio/Bens` só fotografava o estado
     * VAZIO: a tabela com linha ficava fora do gate.
     *
     * Escolhas pra a captura ser DETERMINÍSTICA:
     *   - SEM garantia: o selo mostra dias restantes contados de hoje, então qualquer garantia
     *     mudaria a foto a cada dia. Sem registro o selo diz "Sem garantia vigente", fixo.
     *   - SEM categoria: `categories` do tipo `asset` não existe neste tenant; a coluna mostra
     *     "—". Criar categoria mudaria o dropdown de filtro de outras telas.
     *   - `purchase_date`/`created_at` literais; id fixo 900001 (não colide com dado real),
     *     IDEMPOTENTE por id.
     *
     * ⚠️ Muda também o PAINEL (`Patrimonio/Index`): KPIs, "Patrimônio por categoria" e
     * "Situação da garantia" passam a contar este bem. A evidência dele foi recapturada no
     * mesmo PR, com o diff olhado — ver o corpo do PR.
     */
    private function ensureAsset(): void
    {
        if (! Schema::hasTable('assets') || DB::table('assets')->where('id', 900001)->exists()) {
            return;
        }

        DB::table('assets')->insert([
            'id' => 900001,
            'business_id' => 1,
            'asset_code' => 'AST-VR-0001',
            'name' => 'Plotter de recorte',
            'model' => 'CE7000',
            'quantity' => 1,
            'unit_price' => 1500,
            'location_id' => 1,
            'purchase_date' => '2026-01-15',
            'purchase_type' => 'owned',
            'is_allocatable' => 1,
            'created_by' => 1,
            'created_at' => '2026-01-15 09:00:00',
            'updated_at' => '2026-01-15 09:00:00',
        ]);
    }

    /**
     * Assinatura com o módulo Ponto (2026-09-29, decisão [W]) — fecha, SÓ para o Ponto, o
     * "PONTO CEGO DECLARADO" do docblock do topo.
     *
     * Sem assinatura, `hasThePermissionInSubscription($biz, 'ponto_module')` é falso, o
     * `Ponto/DataController::modifyAdminMenu` não injeta a entrada no `shell.menu` e as telas
     * do Ponto são fotografadas SEM a faixa de abas e sem RH → Ponto na sidebar. Um PR que
     * quebrasse as abas passava verde.
     *
     * Só `ponto_module` no `package_details`: os outros módulos seguem desligados, como antes.
     * Contagens 0 = ilimitado (é a leitura do `ModuleUtil::isQuotaAvailable`). ⚠️ Ter
     * assinatura ativa muda também o `isQuotaAvailable`, que sem ela devolvia false — por
     * isso a regeneração das baselines foi conferida tela a tela, e o PR diz o que mudou fora
     * do Ponto.
     *
     * Ids fixos (900001) e datas literais: a assinatura precisa valer no dia do run sem
     * depender do relógio, e o id não pode colidir com dado real. IDEMPOTENTE por id.
     */
    private function ensurePontoSubscription(): void
    {
        if (! Schema::hasTable('packages') || ! Schema::hasTable('subscriptions')) {
            return;
        }

        // A assinatura SOZINHA não basta — medido no run 36580216511: assinatura ativa na tela
        // de Assinaturas e, ainda assim, nenhuma aba e nenhum RH → Ponto. O `ModuleUtil` só
        // chama o `DataController` de módulo INSTALADO (`isModuleInstalled` lê a linha
        // `ponto_version` da tabela `system`, que o InstallController grava e o banco de CI não
        // tem). Sem ela o `modifyAdminMenu` do Ponto nem roda, e o `superadmin_package` não
        // declara `ponto_module`, então a assinatura é ignorada. Mesmo valor do instalador.
        if (Schema::hasTable('system') && ! DB::table('system')->where('key', 'ponto_version')->exists()) {
            DB::table('system')->insert([
                'key' => 'ponto_version',
                'value' => (string) config('pontowr2.module_version', '0.1'),
            ]);
        }

        $quando = '2026-01-01 00:00:00';

        if (! DB::table('packages')->where('id', 900001)->exists()) {
            DB::table('packages')->insert([
                'id' => 900001,
                'name' => 'Visreg Ponto',
                'description' => 'Fixture do gate visual: liga só o módulo Ponto.',
                'location_count' => 0,
                'user_count' => 0,
                'product_count' => 0,
                'invoice_count' => 0,
                'interval' => 'years',
                'interval_count' => 1,
                'trial_days' => 0,
                'price' => 0,
                'created_by' => 1,
                'is_active' => 1,
                'custom_permissions' => json_encode(['ponto_module' => '1']),
                'created_at' => $quando,
                'updated_at' => $quando,
            ]);
        }

        if (! DB::table('subscriptions')->where('id', 900001)->exists()) {
            DB::table('subscriptions')->insert([
                'id' => 900001,
                'business_id' => 1,
                'package_id' => 900001,
                'start_date' => '2026-01-01',
                'end_date' => '2099-12-31',
                'package_price' => 0,
                'package_details' => json_encode([
                    'location_count' => 0,
                    'user_count' => 0,
                    'product_count' => 0,
                    'invoice_count' => 0,
                    'name' => 'Visreg Ponto',
                    'ponto_module' => '1',
                ]),
                'created_id' => 1,
                'status' => 'approved',
                'created_at' => $quando,
                'updated_at' => $quando,
            ]);
        }
    }

    /**
     * Produto mínimo vendável (Onda Q2 — UC-S01 venda balcão a prazo no e2e-gate).
     *
     * O `/products/list` (ProductUtil::filterProduct) exige products+variations
     * (joins de unit/estoque são LEFT) com is_inactive=0, not_for_selling=0 e
     * type != modifier. `enable_stock=0` evita exigir variation_location_details.
     * Estrutura UltimatePOS single: products 1—1 product_variations(DUMMY) 1—1 variations.
     * IDEMPOTENTE pela sku E2E-0001.
     */
    private function ensureProduct(): void
    {
        if (DB::table('products')->where('business_id', 1)->where('sku', 'E2E-0001')->exists()) {
            return;
        }

        $unitId = DB::table('units')->where('business_id', 1)->value('id');
        if (! $unitId) {
            $unitId = DB::table('units')->insertGetId([
                'business_id' => 1, 'actual_name' => 'Unidade', 'short_name' => 'Un',
                'allow_decimal' => 0, 'created_by' => 1,
            ]);
        }

        $productId = DB::table('products')->insertGetId([
            'name' => 'Produto E2E Balcão', 'business_id' => 1, 'type' => 'single',
            'unit_id' => $unitId, 'sku' => 'E2E-0001', 'barcode_type' => 'C128',
            'enable_stock' => 0, 'not_for_selling' => 0, 'is_inactive' => 0,
            'tax_type' => 'exclusive', 'created_by' => 1,
        ]);

        $pvId = DB::table('product_variations')->insertGetId([
            'product_id' => $productId, 'name' => 'DUMMY', 'is_dummy' => 1,
        ]);

        DB::table('variations')->insert([
            'name' => 'DUMMY', 'product_id' => $productId, 'product_variation_id' => $pvId,
            'sub_sku' => 'E2E-0001',
            'default_purchase_price' => 50, 'dpp_inc_tax' => 50, 'profit_percent' => 0,
            'default_sell_price' => 100, 'sell_price_inc_tax' => 100,
        ]);

        // Sem esta linha o produto NÃO aparece no /products/list: filterProduct
        // aplica ->ForLocation($location_id) → whereHas product_locations
        // (run 27368277842 — "Nenhum produto encontrado").
        DB::table('product_locations')->insert([
            'product_id' => $productId, 'location_id' => 1,
        ]);
    }

    /**
     * Role spatie `Admin#1` (guard web) + vínculo com o admin (model_has_roles).
     * Insert direto (sem o model spatie) pra controlar `roles.business_id` (NOT NULL)
     * e o morph `model_type` = App\User (sem morphMap no projeto).
     */
    private function ensureAdminRole(): void
    {
        $roleId = DB::table('roles')->where('name', 'Admin#1')->where('guard_name', 'web')->value('id');
        if (! $roleId) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => 'Admin#1',
                'guard_name' => 'web',
                'business_id' => 1,
            ]);
        }

        $linked = DB::table('model_has_roles')
            ->where('role_id', $roleId)
            ->where('model_type', \App\User::class)
            ->where('model_id', 1)
            ->exists();

        if (! $linked) {
            DB::table('model_has_roles')->insert([
                'role_id' => $roleId,
                'model_type' => \App\User::class,
                'model_id' => 1,
            ]);
        }
    }
    /**
     * Permissao spatie `manage_modules` (guard web) + vinculo direto com o admin.
     *
     * POR QUE NAO BASTA A ROLE `Admin#1`: o `Gate::before` do AuthServiceProvider trata
     * `backup`, `superadmin` e `manage_modules` como abilities de SUPERADMIN — o atalho
     * "tem Admin#<biz> => pode tudo" esta no `else` e NAO se aplica a elas. Para essas tres
     * o Gate so concede por USERNAME (`ADMINISTRATOR_USERNAMES`, ausente no workflow — o
     * ponto cego que o docblock do topo ja declarava). Sem esta concessao a tela `/modulos`
     * responde 403 no harness e nao pode ter baseline de pixel.
     *
     * POR QUE PERMISSAO E NAO A ENV: setar `ADMINISTRATOR_USERNAMES=visreg_admin` tambem
     * concederia `superadmin` e `backup`, o que muda o que OUTRAS telas do manifesto
     * renderizam — e mexeria em baselines que este PR nao toca. A permissao e o corte
     * estreito: da exatamente a ability da tela onboardada.
     *
     * Insert direto (sem o model spatie) pra manter o estilo do `ensureAdminRole` e o
     * morph `model_type` = App\User (sem morphMap no projeto).
     */
    private function ensureManageModulesPermission(): void
    {
        $this->ensurePermission('manage_modules');
        // `backup` — onboarda /backup no gate visual. Sem ela a rota devolve 403 e a
        // baseline nunca nasce (mesmo sintoma medido no /superadmin em 2026-08-19).
        $this->ensurePermission('backup');
    }

    /**
     * As três `governance.*` ligadas DIRETO ao visreg_admin (ADR 0508, 2026-12-22).
     *
     * O Governance é só da plataforma: `Admin#1` não passa mais pelo `Gate::before` nelas, e
     * as telas `/governance/*` do manifesto visreg e do E2E responderiam 403. A concessão
     * nominal é o mesmo caminho de quem usa o módulo em produção sem estar em
     * `administrator_usernames`, e mantém o menu e as baselines como estavam. O 403 do dono de
     * empresa é provado em `GovernanceTenantIsolationTest`, com usuário sem esta concessão.
     */
    private function ensureGovernancePermissions(): void
    {
        foreach (['governance.dashboard.view', 'governance.policies.edit', 'governance.audit.view'] as $nome) {
            $this->ensurePermission($nome);
        }
    }

    /** Cria a permission se faltar e liga ao visreg_admin (model_id 1). */
    private function ensurePermission(string $nome): void
    {
        $permId = DB::table('permissions')
            ->where('name', $nome)->where('guard_name', 'web')->value('id');

        if (! $permId) {
            $permId = DB::table('permissions')->insertGetId([
                'name' => $nome,
                'guard_name' => 'web',
            ]);
        }

        $linked = DB::table('model_has_permissions')
            ->where('permission_id', $permId)
            ->where('model_type', \App\User::class)
            ->where('model_id', 1)
            ->exists();

        if (! $linked) {
            DB::table('model_has_permissions')->insert([
                'permission_id' => $permId,
                'model_type' => \App\User::class,
                'model_id' => 1,
            ]);
        }
    }
}

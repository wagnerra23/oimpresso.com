<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountReportsController;
use App\Http\Controllers\AccountTypeController;
// use App\Http\Controllers\Auth;
use App\Http\Controllers\BackUpController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessLocationController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CombinedPurchaseReturnController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\DashboardConfiguratorController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\DocumentAndNoteController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GroupTaxController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportOpeningStockController;
use App\Http\Controllers\ImportProductsController;
use App\Http\Controllers\ImportSalesController;
use App\Http\Controllers\Install;
use App\Http\Controllers\InvoiceLayoutController;
use App\Http\Controllers\InvoiceSchemeController;
use App\Http\Controllers\LabelsController;
use App\Http\Controllers\LedgerDiscountController;
use App\Http\Controllers\LocationSettingsController;
use App\Http\Controllers\ManageUserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationTemplateController;
use App\Http\Controllers\OpeningStockController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequisitionController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Restaurant;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesCommissionAgentController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SellController;
use App\Http\Controllers\SellingPriceGroupController;
use App\Http\Controllers\SellPosController;
use App\Http\Controllers\SellReturnController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\TaxonomyController;
use App\Http\Controllers\TaxRateController;
use App\Http\Controllers\TransactionPaymentController;
use App\Http\Controllers\TypesOfServiceController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VariationTemplateController;
use App\Http\Controllers\WarrantyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

include_once 'install_r.php';

// US-GOV-013 Fase A — probe público do gate visual (ADR 0108). Bloco de rotas de TESTE:
// `_smoke-probe`, `_visreg-login/{id}` e `_visreg-state/{tela}/{estado}`. As duas últimas
// chamam `Auth::loginUsingId()` SEM autenticar — só podem existir onde o Pest roda.
//
// ⚠️ ALLOWLIST, NUNCA denylist. Este guard era `! app()->isProduction()`, que compara com
// a string literal `production` (Application::isProduction() — `$this['env'] === 'production'`).
// O instalador do UltimatePOS grava `APP_ENV = 'live'` (Install/InstallController.php:189),
// então `isProduction()` era FALSO em produção e o bloco inteiro ficava REGISTRADO lá.
// Medido em 2026-08-26 contra oimpresso.com: `GET /_smoke-probe` → 200 com o corpo da view
// (rota inexistente dá 404, controle), e `GET /_visreg-state/financeiro-unificado/default`
// → 302 pro `route` do manifesto — destino só alcançável DEPOIS do `loginUsingId`.
//
// A allowlist abaixo cobre os consumidores reais e fecha `live` e `production`:
// `.github/workflows/visual-regression.yml` e `e2e-gate.yml` setam `APP_ENV=testing`, e
// `phpunit.xml` idem. Ambiente novo entra aqui de propósito — se esquecerem, o bloco some
// (fail-closed) em vez de vazar.
//
// ⚠️ `staging` ENTROU em 2026-09-08 por decisão [W], para destravar a medição de paridade
// da Onda 7 (o `design-diff-lote` precisa autenticar no alvo). MAS a redação anterior tinha
// razão em fechá-lo, e o motivo é medido: `staging.oimpresso.com` é PÚBLICO na internet
// (HTTP 200 sem VPN), enquanto `local`/`testing` não são. Bypass de login sem senha exposto
// na internet aberta seria o mesmo incidente de 2026-08-26, só que em outro host.
// Por isso as DUAS rotas que chamam `loginUsingId()` exigem, EM STAGING, o segredo
// `VISREG_LOGIN_TOKEN` (`?t=…`), comparado com `hash_equals` e respondendo 404 — não 403 —
// para não confirmar que a rota existe. Sem o segredo no `.env`, elas seguem fechadas lá.
// `local`/`testing` NÃO pedem o token: o CI usa `APP_ENV=testing` e não pode quebrar.
// `_smoke-probe` fica livre nos três (é uma view estática, não autentica ninguém).
if (app()->environment(['local', 'testing', 'staging'])) {
    /** Em staging (público) o bypass exige segredo; em local/testing é livre. 404 = não confirma a rota. */
    $exigeSegredoDoVisreg = static function (\Illuminate\Http\Request $request): void {
        if (! app()->environment('staging')) {
            return;
        }
        $esperado = (string) config('app.visreg_login_token', '');
        $recebido = (string) $request->query('t', '');
        abort_if($esperado === '' || ! hash_equals($esperado, $recebido), 404);
    };
    Route::get('/_smoke-probe', fn () => view('_smoke-probe'))->name('smoke.probe');

    $seedFinanceiroVisregFlow = static function (int $businessId, int $userId, string $to): void {
        if (! str_starts_with($to, '/financeiro/unificado')) {
            return;
        }

        // NUNCA derivar de now(): esta closure roda no processo do SERVIDOR, enquanto
        // outros escritores da MESMA chave rodam no processo do Pest — relogios distintos
        // gravavam dias distintos e os modos update/verify fotografavam dados diferentes.
        $dia = (string) config('visreg.fixture_date');

        \Illuminate\Support\Facades\DB::table('fin_titulos')->updateOrInsert(
            ['business_id' => $businessId, 'origem' => 'manual', 'origem_id' => 987654, 'parcela_numero' => 1],
            [
                'numero' => 'VISREG-FIN-001',
                'tipo' => 'receber',
                'status' => 'aberto',
                'cliente_descricao' => 'Cliente de prova visual',
                'valor_total' => 1500.00,
                'valor_aberto' => 1500.00,
                'moeda' => 'BRL',
                'emissao' => $dia,
                'vencimento' => $dia,
                'competencia_mes' => substr($dia, 0, 7),
                'parcela_total' => 1,
                'created_by' => $userId,
                'updated_by' => $userId,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    };

    /**
     * Semeia UMA venda VENCIDA no tenant do VRT — o lever do estado `danger` do Painel da Jana.
     *
     * POR QUE EXISTE (medido em 2026-08-27, e o buraco é maior que a Jana): o
     * `VisregTenantSeeder` NÃO cria transaction nenhuma — `grep -qEi "transaction"` nele sai
     * rc=1, com controle positivo. Logo `overdueValue = 0`, logo o `JanaCockpit:662`
     * (`tone={overdueValue > 0 ? 'danger' : 'default'}`) resolve SEMPRE pra `default`, e
     * NENHUMA baseline do VRT jamais fotografou um KpiCard `danger`. O gate não está mudo —
     * ele mede o que captura; o que falta é o estado entrar no denominador.
     *
     * Isso ficou visível quando um ajuste na cor do valor `danger` passou com
     * `visual-regression` VERDE: verde ali provava que os estados saudáveis não regrediram,
     * não que o estado de alerta estivesse certo. Mesmo padrão em 8 outras telas
     * (`tone={cond ? 'danger' : ...}` em Backup, governance/Dashboard, Ponto/BancoHoras…).
     *
     * DETERMINISMO — a data é FIXA e antiga de propósito. O predicado do overdue é
     * `DATE_ADD(transaction_date, INTERVAL pay_term_number DAY) < CURDATE()`
     * (`SellsCockpitAggregator::buildInsightsAggregates`, :209-243 — este bloco citava
     * `buildSellKpis` (:47), que usa o MESMO predicado mas NÃO é quem alimenta o
     * `overdueValue` do Painel; corrigido 2026-08-27), e `CURDATE()` é do BANCO: derivar de `now()`
     * aqui repetiria o defeito que a closure do Financeiro documenta (`:101-103` — processos
     * distintos, relógios distintos, dias distintos gravados). Data fixa em 2020 vence sempre,
     * em qualquer dia de execução, sem depender de relógio nenhum.
     *
     * VALOR: fixo (4.500,00) porque o número APARECE no snapshot — valor derivado tornaria o
     * pixel não-determinístico. Não é cálculo: é constante de fixture. Roda só sob
     * `app()->environment(['local','testing'])` (allowlist fail-closed do bloco acima) e
     * escreve exclusivamente no tenant do VRT.
     *
     * IDEMPOTENTE pelo `invoice_no`.
     */
    $seedJanaVisregFlow = static function (int $businessId, int $userId, string $to): void {
        if (! str_starts_with($to, '/ia')) {
            return;
        }

        // METAS — a seção que o `default` fotografava VAZIA. Medido 2026-09-21: este lever
        // semeia a venda vencida e ZERO metas, e nenhum dos 9 seeders `Visreg*` semeia meta
        // (`rg -l -e jana_metas -e MetaPeriodo -e 'Entities.Meta' database/seeders/` → rc=1,
        // com controle positivo em `business_id` → 18). Como o `Index.tsx` decide por
        // `metas.length === 0` e cai no MESMO card `painel-metas-vazio` do estado `empty`,
        // o `default` era indistinguível do `empty` naquela seção — e regressão em card,
        // grade, farol ou projeção não tinha baseline pra quebrar.
        //
        // ⚠️ ANTES do early-return do `$jaExiste` abaixo, e isso é load-bearing: aquele
        // return sai quando a venda vencida já existe, então metas penduradas depois dele
        // só seriam semeadas na PRIMEIRA execução. As duas fixtures são independentes e
        // cada uma tem a própria idempotência.
        //
        // Por que AQUI e não no step "Seed demo tenant" do workflow: semear metas
        // globalmente as faria aparecer também no L1 (`PixelBaselineTest`), cuja baseline
        // da Jana já existe — regravar baseline pra acomodar fixture nova é a inversão que
        // o §5 de 2026-08-26 proíbe, e é a mesma razão registrada logo abaixo pro
        // `$seedJanaVisregFlow` não entrar no `/_visreg-login`. Vivendo no lever, a fixture
        // alcança só `default` e `dark` do L2 (o `empty` é excluído no call-site, que é
        // biz=98) e é desfeita pelo `visregLimparFixturesDeEstado()`.
        //
        // O guard de tenant é explícito de propósito: o seeder é biz=1 por construção
        // (⛔ nunca 98, que é o tenant do estado `empty`; ⛔ nunca 4, cliente real).
        if ($businessId === \Database\Seeders\VisregJanaMetasSeeder::BUSINESS_ID) {
            app(\Database\Seeders\VisregJanaMetasSeeder::class)->run();
        }

        $invoiceNo = 'VISREG-JANA-OVERDUE-001';

        $jaExiste = \Illuminate\Support\Facades\DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('invoice_no', $invoiceNo)
            ->exists();

        if ($jaExiste) {
            return;
        }

        $locationId = \Illuminate\Support\Facades\DB::table('business_locations')
            ->where('business_id', $businessId)
            ->orderBy('id')
            ->value('id');

        $contactId = \Illuminate\Support\Facades\DB::table('contacts')
            ->where('business_id', $businessId)
            ->where('type', 'customer')
            ->orderBy('id')
            ->value('id');

        // Sem location ou sem cliente o insert violaria FK — some em silêncio em vez de
        // derrubar o request do harness.
        //
        // ⚠️ CORRIGIDO 2026-08-27: este comentário dizia "o snapshot sai sem o estado, e o L2
        // acusa". FALSO — não há sonda nenhuma. Se o guard disparasse, a tela renderizaria com
        // `overdueValue = 0` (KPI em `default`) e a primeira run CARIMBARIA esse snapshot vazio
        // como a baseline correta do estado `danger`. É o "defeito 2" que o próprio workflow
        // documenta. Hoje não dispara — o `VisregTenantSeeder` cria location (:119) e contact
        // `type=customer` (:131) —, mas isso é sorte de seeder, não garantia.
        // O padrão do repo pros casos irmãos (`VisregOficinaBoardSeeder`, `VisregJanaChatSeeder`)
        // é seeder versionado + SONDA DE CONTAGEM no workflow, com o comentário "GATE REAL — se
        // quebrar, o job falha". Este lever não tem sonda: se o estado virar required, ela vem
        // antes.
        if ($locationId === null || $contactId === null) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('transactions')->insert([
            'business_id' => $businessId,
            'location_id' => $locationId,
            'type' => 'sell',
            'status' => 'final',
            'payment_status' => 'due',
            'contact_id' => $contactId,
            'invoice_no' => $invoiceNo,
            'ref_no' => $invoiceNo,
            // Vencida por construção: 2020-01-01 + 30 dias << CURDATE() em qualquer execução.
            'transaction_date' => '2020-01-01 10:00:00',
            'pay_term_number' => 30,
            'pay_term_type' => 'days',
            'total_before_tax' => 4500.00,
            'final_total' => 4500.00,
            'created_by' => $userId,
            // essentials_duration é NOT NULL sem default no schema UPOS (mesmo motivo
            // declarado no VisregTenantBLeakSeeder).
            'essentials_duration' => 0,
        ]);
    };

    /**
     * Semeia UMA falta do dia no tenant do VRT — o lever do estado `danger` do Painel do Ponto.
     *
     * POR QUE EXISTE: o `VisregPontoSeeder` semeia SÓ `ponto_colaborador_config` (o docblock
     * dele declara isso: "SEM MARCAÇÕES, DE PROPÓSITO"). Logo `faltas_hoje = 0`, logo o
     * `Ponto/Dashboard/Index.tsx:277` (`tone={(kpis?.faltas_hoje ?? 0) > 0 ? 'danger' : 'default'}`)
     * resolve pra `default`. E a tela inteira estava em `UNCOVERED_SCREENS` no run 33099391123
     * — ela roda no smoke de console (`it Ponto/Dashboard renderiza AUTENTICADA` ✓) mas não
     * tinha baseline de pixel nenhuma. Este lever fecha as duas coisas de uma vez: dá a
     * PRIMEIRA baseline da tela, e a dá já com o KpiCard em `danger`.
     *
     * ⚠️ DATA: `config('visreg.fixture_date')`, e a razão é o OPOSTO da do `$seedJanaVisregFlow`
     * logo acima — os dois predicados leem RELÓGIOS DIFERENTES. O da Jana é
     * `DATE_ADD(...) < CURDATE()`, e `CURDATE()` é do BANCO, que o `setTestNow` não governa
     * (está escrito em AppServiceProvider.php:59-62) → lá a data tem de ser fixa e antiga.
     * O daqui é `->where('data', $hoje)` com `$hoje = now()->toDateString()`
     * (DashboardController.php:20+78), e `now()` no processo do SERVIDOR ESTÁ congelado
     * (AppServiceProvider.php:64-68, sob `VISREG_FREEZE_CLOCK`) → aqui a data tem de ser
     * EXATAMENTE a do relógio congelado, que é o que `visreg.fixture_date` deriva da mesma env.
     * Copiar a estratégia da Jana aqui produziria fixture que nunca casa o predicado.
     *
     * RAIO MEDIDO — só `faltas_hoje` muda. Os vizinhos que leem a mesma tabela ficam em zero
     * por construção: `he_mes_minutos` soma `he_diurna+he_noturna` (0), `divergencias_mes`
     * conta `estado = DIVERGENCIA` (gravamos `CALCULADO`), e a série de 7 dias soma
     * `realizada_trabalhada_minutos` (0). O que aparece a mais é o alerta "Faltas hoje" no
     * inbox (`coletarAlertas`, :357-361) — que é parte do estado sendo fotografado, e é
     * determinístico: renderiza `first_name` do colaborador seedado, sem tempo relativo.
     *
     * ⚠️ ESTE FIXTURE VAZA PRO L1 SE NÃO FOR LIMPO. O `EspelhoController` lê a MESMA tabela
     * pelo MESMO `colaborador_config_id` (:106 e :137), e a baseline `Ponto/Espelho/Show` do
     * L1 fotografa `?mes=2026-06` — que contém 2026-06-11. A limpeza vive no
     * `visregLimparFixturesDeEstado()` do IsolatedStatesBaselineTest (beforeEach E afterEach),
     * onde o lever da Jana já registrou o vetor: a suíte não usa `RefreshDatabase` e o
     * `visreg-flake-retry.sh:59` re-roda o arquivo inteiro.
     *
     * IDEMPOTENTE pela UNIQUE `(colaborador_config_id, data)` do schema.
     *
     * `$userId` não é usado: `ponto_apuracao_dia` não tem coluna de autoria. Fica na
     * assinatura pra que o call site invoque os três levers com a MESMA forma.
     */
    $seedPontoVisregFlow = static function (int $businessId, int $userId, string $to): void {
        // Match EXATO, não prefixo: `/ponto/espelho/...` é a rota do L1 e NUNCA pode receber
        // esta fixture. O lever da Jana usa prefixo porque `/ia` não tem irmão no L2; aqui tem.
        if ($to !== '/ponto') {
            return;
        }

        $colaboradorId = \Database\Seeders\VisregPontoSeeder::COLABORADOR_ID;

        $existe = \Illuminate\Support\Facades\DB::table('ponto_colaborador_config')
            ->where('id', $colaboradorId)
            ->where('business_id', $businessId)
            ->exists();

        // Sem o colaborador do seeder o insert violaria a FK. Sai em silêncio — mas, ao
        // contrário do lever da Jana, aqui isso NÃO produziria baseline enganosa em silêncio:
        // o `assertSee` da âncora ainda passa, e o snapshot sairia com o KPI em `default`.
        // Se este estado virar required, a sonda de contagem vem antes (mesmo padrão que o
        // step "Seed demo tenant" usa pro `oficina_stages_biz1=`).
        if (! $existe) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('ponto_apuracao_dia')->updateOrInsert(
            ['colaborador_config_id' => $colaboradorId, 'data' => config('visreg.fixture_date')],
            [
                'business_id' => $businessId,
                // 480 = jornada inteira perdida. Constante de fixture, não cálculo — o KPI
                // mostra a CONTAGEM (`faltas_hoje`), não os minutos, mas o alerta do inbox
                // deriva do registro e um valor derivado tornaria o pixel não-determinístico.
                'falta_minutos' => 480,
                'atraso_minutos' => 0,
                'he_diurna_minutos' => 0,
                'he_noturna_minutos' => 0,
                'realizada_trabalhada_minutos' => 0,
                // CALCULADO, não DIVERGENCIA: `divergencias_mes` alimenta a nota "o que trava
                // o fechamento" e mexer nela alargaria o raio sem necessidade.
                'estado' => 'CALCULADO',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    };

    // US-GOV-013 Fase B — auth bridge cross-process pro Pest 4 Browser (visual-regression).
    // O browser Playwright roda em SUBPROCESSO: a sessão do test process NÃO cruza pra ele.
    // Esta rota loga um user por id DENTRO do subprocesso do server → seta o cookie de
    // sessão no browser → as visits seguintes ficam autenticadas. Persistência exige
    // SESSION_DRIVER não-array (file/database) no .env do gate. NUNCA em produção
    // (isProduction guard) — destrava o smoke das telas autenticadas que vinha bloqueado.
    Route::get('/_visreg-login/{id}', function (int $id, \Illuminate\Http\Request $request) use ($seedFinanceiroVisregFlow, $exigeSegredoDoVisreg) {
        $exigeSegredoDoVisreg($request);
        $request->session()->forget(['user', 'business', 'business_timezone', 'currency', 'financial_year']);
        \Illuminate\Support\Facades\Auth::loginUsingId($id);
        $request->session()->forget(\App\Http\Middleware\VisregStateMiddleware::SESSION_KEY);

        // `to` = tela alvo (1 visit só: loga + redireciona). Só path relativo (anti
        // open-redirect, ainda que env-guarded). Default '/'.
        $to = (string) $request->query('to', '/');
        $to = str_starts_with($to, '/') ? $to : '/';

        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user !== null) {
            $seedFinanceiroVisregFlow((int) $user->business_id, (int) $user->id, $to);
            // ⚠️ O `$seedJanaVisregFlow` NÃO entra aqui, e a razão foi MEDIDA (2026-08-27):
            // esta rota alimenta o L1 (PixelBaselineTest), cuja baseline da Jana já existe.
            // Ligado aqui, o seed fez a venda vencida aparecer no `default` do L1 → o KPI
            // renderizou `danger` → o pixel mudou → `it Jana bate com a baseline` FALHOU
            // (as outras 25 telas passaram, Jana/Pro · Jana/Memoria · Jana/Chat inclusas).
            // Isso PROVOU que o lever funciona — e provou que ele estava no lugar errado:
            // o objetivo é criar um estado NOVO no L2, não reescrever a baseline existente
            // do L1. Regravar baseline pra acomodar fixture nova é a inversão que o §5 de
            // 2026-08-26 proíbe. O seed vive só no `/_visreg-state`, abaixo.
        }

        return redirect($to);
    })->middleware('web')->name('visreg.login');

    // GATE L2 — ESTADOS ISOLADOS do VRT (snapshot de empty/loading/dark/error por tela).
    // Espelha o /_visreg-login (loga + redireciona), mas FORCA um estado isolado da tela
    // antes do snapshot, fechando o maior gap de cobertura visual: hoje so o estado seedado
    // (default) e snapshotado, entao regressao em empty/loading/dark/error passa batido.
    //
    // FONTE UNICA do mapa tela→{rota,estados}: tests/Browser/visreg-states.json (mesmo JSON
    // que o IsolatedStatesBaselineTest e o scripts/visreg-states-lint.mjs leem — sem drift).
    //
    // Cada estado vem de um LEVER deterministico, SEM tocar controller/Page (mesmo principio
    // nao-invasivo do L3 Tier0RenderIsolation — o estado vem do tenant logado + flag de
    // sessao lida pelo VisregStateMiddleware):
    //   - default    → admin do biz=1 (VisregTenantSeeder)
    //   - empty      → admin do biz=98 (VisregEmptyTenantSeeder — tenant vazio por construcao)
    //   - dark       → admin do biz=1 + flag 'dark' → middleware seta ui_theme=dark em memoria
    //   - loading    → admin do biz=1 + flag 'loading' → middleware congela o Inertia::defer
    //   - error      → admin do biz=1 + redirect()->with('error') → toast.error (app.tsx 8s)
    //   - long-data  → admin do biz=1 (reservado; nenhuma tela declara no v1)
    // NUNCA em producao (isProduction guard acima). `to` so path relativo (anti open-redirect).
    Route::get('/_visreg-state/{tela}/{estado}', function (string $tela, string $estado, \Illuminate\Http\Request $request) use ($seedJanaVisregFlow, $seedPontoVisregFlow, $exigeSegredoDoVisreg) {
        $exigeSegredoDoVisreg($request);
        $manifestPath = base_path('tests/Browser/visreg-states.json');
        if (! is_file($manifestPath)) {
            abort(404); // manifesto ausente (ex: tests/ nao deployado) — rota inerte.
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $screen = $manifest['screens'][$tela] ?? null;
        if (! is_array($screen) || ! in_array($estado, $screen['states'] ?? [], true)) {
            abort(404); // tela desconhecida ou estado nao declarado pra ela.
        }

        // Resolve o admin do tenant certo (mesmo idioma skip-graceful dos browser tests):
        // empty usa o biz=98 (tenant vazio); os demais usam o biz=1 (self seedado).
        $businessId = $estado === 'empty'
            ? \Database\Seeders\VisregEmptyTenantSeeder::BIZ_EMPTY
            : 1;
        $admin = \App\User::where('business_id', $businessId)->orderBy('id')->first();
        if ($admin === null) {
            abort(409, "Tenant biz={$businessId} nao seedado pro estado '{$estado}'.");
        }

        \Illuminate\Support\Facades\Auth::loginUsingId($admin->id);
        $request->session()->forget(['user', 'business', 'business_timezone', 'currency', 'financial_year']);

        // Flag de estado pro VisregStateMiddleware (dark/loading). Sempre (re)grava — pra
        // estados sem lever de middleware (default/empty) ela so sobrescreve flag stale de
        // um teste anterior na mesma sessao do browser (auto-cura entre testes).
        $request->session()->put(\App\Http\Middleware\VisregStateMiddleware::SESSION_KEY, $estado);

        // Fixture de DADO do estado. Até 2026-08-27 esta rota não semeava NADA — só o
        // `/_visreg-login` chamava seed —, então todo estado do L2 fotografava o tenant cru.
        // Pro `empty` (biz=98) isso é correto por construção e o seed sai sozinho pelo guard
        // de prefixo de rota; pros demais, dado ausente vira snapshot de tela vazia com nome
        // de "default". Semear ANTES do redirect: a tela carrega no request seguinte.
        if ($estado !== 'empty') {
            $seedJanaVisregFlow($businessId, (int) $admin->id, (string) $screen['route']);
            $seedPontoVisregFlow($businessId, (int) $admin->id, (string) $screen['route']);
        }

        $redirect = redirect((string) $screen['route']);

        // error: flasheia a mensagem → HandleInertiaRequests expoe flash.error → toast.
        if ($estado === 'error') {
            $redirect->with('error', 'Falha ao carregar os dados (estado de teste do VRT — L2).');
        }

        return $redirect;
    })->middleware('web')->name('visreg.state');
}

// Uniafibro (União das Associações de Fibromiálgicos de Santa Catarina) — página da associação em
// https://uniafibro.com.br, servida por este mesmo app (domínio-alias no hPanel). Sem login,
// sem banco. Fica ANTES do `/` sem domínio: o roteador devolve a 1ª rota registrada que casa.
// O portal do paciente continua em oimpresso.com/fisio — nada do Fisio vem para cá.
// Ver memory/requisitos/Site/RUNBOOK-uniafibro.md.
// Dois sites, as mesmas páginas (decisão [W] 2026-12-01): uniafibro.com.br (institucional) e
// vivafibro.com.br (comercial). A marca de cada um vem do domínio (App\Support\Uniafibro\Marca);
// os nomes de rota levam o prefixo da marca (uniafibro.* e vivafibro.*). O www responde 301.
foreach ((array) config('uniafibro.redirecionar', []) as $deDominio => $paraDominio) {
    Route::domain((string) $deDominio)->group(function () use ($deDominio, $paraDominio) {
        Route::get('/{caminho?}', function (?string $caminho = null) use ($paraDominio) {
            $q = request()->getQueryString();

            return redirect()->away('https://'.$paraDominio.'/'.ltrim((string) $caminho, '/').($q ? '?'.$q : ''), 301);
        })->where('caminho', '.*')->name('site.redirecionar.'.str_replace('.', '-', (string) $deDominio));
    });
}
foreach ((array) config('uniafibro.sites', ['vivafibro.com.br' => 'vivafibro', 'uniafibro.com.br' => 'uniafibro']) as $siteDominio => $siteMarca) {
Route::domain((string) $siteDominio)->middleware('throttle:60,1')->name($siteMarca.'.')->group(function () use ($siteDominio) {
    Route::get('/', [\App\Http\Controllers\UniafibroSiteController::class, 'home'])
        ->name('home');
    // Área da associada (ADR 0451 D6 · US-ASSOC-005): abre aqui, no site da rede, com o link do app do
    // paciente (o link antigo da área, com PIN próprio, saiu em 2026-12-05).
    // Mesmo caminho e mesmo controller da rota do módulo (que o app segue usando), então a tela
    // não muda. Fica ANTES do caminho genérico abaixo, senão ele captura o link.
    Route::prefix('associacoes/m/{token}')
        ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
        ->group(function () {
            Route::get('/', [\Modules\Associacoes\Http\Controllers\PortalAssociadaController::class, 'show'])
                ->name('membro.show');
            Route::delete('consentimentos/{finalidade}', [\Modules\Associacoes\Http\Controllers\PortalAssociadaController::class, 'revogarConsentimento'])
                ->where('finalidade', '[a-z_]{1,40}')
                ->name('membro.consentimentos.destroy');
            // C2 (US-ASSOC-027): o associado também DÁ a autorização pelo site, não só retira.
            Route::post('consentimentos/{finalidade}', [\Modules\Associacoes\Http\Controllers\PortalAssociadaController::class, 'aceitarConsentimento'])
                ->where('finalidade', '[a-z_]{1,40}')
                ->name('membro.consentimentos.store');
            // ADR 0470: "Vou participar" da próxima assembleia. Sem esta linha o POST caía no
            // `Route::redirect('/{caminho}')` abaixo (que casa qualquer método) e o botão do site
            // não gravava nada (AssociadoJornadaCompletaContratoTest, UC-AMB-07 · UC-ASSOCG-10).
            Route::post('assembleias/{assembleia}/confirmar', [\Modules\Associacoes\Http\Controllers\PortalAssociadaController::class, 'confirmarAssembleia'])
                ->whereNumber('assembleia')
                ->name('membro.assembleias.confirmar');
            // PR C4 · ADR 0474: "Meus profissionais" (mesmo controller da rota do módulo).
            Route::get('profissionais', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'show'])
                ->name('membro.profissionais.show');
            Route::post('profissionais/convites', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'convidar'])
                ->middleware('throttle:10,60')->name('membro.profissionais.convidar');
            Route::delete('profissionais/convites/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'cancelarConvite'])
                ->whereNumber('id')->name('membro.profissionais.convites.destroy');
            Route::patch('profissionais/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'alterar'])
                ->whereNumber('id')->name('membro.profissionais.alterar');
            Route::delete('profissionais/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'revogar'])
                ->whereNumber('id')->name('membro.profissionais.revogar');
        });
    // C2 (US-ASSOC-027): o QR da carteirinha digital abre no site da rede, como o link do portal.
    Route::get('associacoes/carteirinha/{codigo}', [\Modules\Associacoes\Http\Controllers\ConferirCarteirinhaController::class, 'show'])
        ->where('codigo', '[A-Za-z0-9_\-]{1,120}\.[a-f0-9]{32}')
        ->middleware('throttle:30,1')
        ->name('carteirinha.conferir');
    // Seus Direitos + Guias Práticos: páginas geradas de resources/uniafibro/direitos/*.md.
    // O slug só aceita [a-z0-9-]; slug sem arquivo volta para /direitos (RUNBOOK §6).
    Route::get('/direitos', [\App\Http\Controllers\UniafibroConteudoController::class, 'indice'])
        ->name('direitos');
    // Biblioteca de leis, páginas das associações e notícias/agenda (RUNBOOK §7). Antes de
    // /direitos/{slug}, senão "leis" cairia como slug sem arquivo.
    Route::get('/direitos/leis', [\App\Http\Controllers\UniafibroRedeController::class, 'leis'])
        ->name('leis');
    Route::get('/direitos/leis/{cidade}', [\App\Http\Controllers\UniafibroRedeController::class, 'cidade'])
        ->where('cidade', \App\Http\Controllers\UniafibroRedeController::SLUG)
        ->name('leis.cidade');
    Route::get('/rede', [\App\Http\Controllers\UniafibroRedeController::class, 'rede'])
        ->name('rede');
    Route::get('/rede/{associacao}', [\App\Http\Controllers\UniafibroRedeController::class, 'associacao'])
        ->where('associacao', \App\Http\Controllers\UniafibroRedeController::SLUG)
        ->name('rede.associacao');
    Route::get('/noticias', [\App\Http\Controllers\UniafibroRedeController::class, 'noticias'])
        ->name('noticias');
    Route::get('/oportunidades', [\App\Http\Controllers\UniafibroRedeController::class, 'oportunidades'])
        ->name('oportunidades');
    Route::get('/direitos/{slug}.pdf', [\App\Http\Controllers\UniafibroConteudoController::class, 'pdf'])
        ->where('slug', \App\Support\Uniafibro\Conteudo::SLUG)
        ->middleware('throttle:10,1')
        ->name('direitos.pdf');
    Route::get('/direitos/{slug}', [\App\Http\Controllers\UniafibroConteudoController::class, 'pagina'])
        ->where('slug', \App\Support\Uniafibro\Conteudo::SLUG)
        ->name('direitos.pagina');
    // PR C1 (ADR 0476 D4 · C1-08): termos, privacidade, contrato de operador e RIPD publicados.
    Route::get('/documentos/{documento}', [\App\Http\Controllers\VivaFibroDocumentosController::class, 'mostrar'])
        ->where('documento', \App\Http\Controllers\VivaFibroDocumentosController::SLUG)
        ->name('documentos');
    // Qualquer outro caminho no domínio da associação volta para a página inicial, em vez de
    // cair numa tela do ERP. Fora daqui: o app do paciente (`/paciente/{token}`) e o portal do Fisio que ele
    // abre (`/fisio/p/{token}`). O link que a associação entrega é `{url_base}/paciente/{token}` (ADR 0488)
    // e, sem esta exceção, ele caía aqui e levava para a página inicial. Esses caminhos seguem para as
    // rotas do NucleoPaciente e do Fisio, sem domínio, que valem em qualquer host. `/paciente` sozinho é a
    // entrada do app VivaFibro da Play (abre sem token); `/.well-known/` traz o assetlinks.json do app.
    // Também passam os links que a associação divulga com `url_base`: o cadastro pelo QR (`entrar`), a
    // confirmação com PIN que chega no WhatsApp (`confirmar`) e o voucher de parceiro. Sem a exceção, os três
    // caíam na página inicial (visto em produção em 2026-12-14, link da AGFESC).
    Route::redirect('/{caminho}', 'https://'.$siteDominio.'/')
        ->where('caminho', '(?!paciente(?:/|$)|fisio/p/|associacoes/(?:entrar|confirmar|voucher)/|\\.well-known/).*')
        ->name('outros');
});
}

// Anexos e arquivos enviados: o servidor web repassa para cá (`public/.htaccess`) e a tela confere o dono.
// Sem `auth` porque a foto de produto da vitrine é aberta; o resto pede login.
Route::get('/uploads/{pasta}/{arquivo}', \App\Http\Controllers\ArquivoEnviadoController::class)
    ->where('arquivo', '.*')->name('arquivo.enviado');

// Política de privacidade PÚBLICA do app oimpresso (ERP + ponto) — sem login. As lojas
// (Google Play / App Store) exigem URL estável. Só texto: não lê banco nem sessão.
// Ver memory/requisitos/Site/RUNBOOK-privacidade.md.
Route::middleware(['web', 'throttle:60,1'])->group(function () {
    Route::get('/privacidade', [\App\Http\Controllers\PrivacidadePublicaController::class, 'app'])
        ->name('publico.privacidade');
    // Portal do Paciente do Fisio + app Uniafibro (com.oimpresso.fisio): dado de saúde, política própria.
    Route::get('/fisio/privacidade', [\App\Http\Controllers\PrivacidadePublicaController::class, 'fisio'])
        ->name('publico.privacidade.fisio');
    // "Ajuda" do topo e do rodapé do site: ainda não há central de ajuda pública, então leva ao
    // Fale conosco. 302 (temporário) porque a central vai existir — decisão [W] 2026-11-14.
    Route::redirect('/ajuda', '/c/contact-us', 302)->name('publico.ajuda');
});

Route::middleware(['setData'])->group(function () {
    Route::get('/', function () {
        // app.vivafibro.com.br não tem vitrine (a vitrine é o vivafibro.com.br): abre direto o sistema.
        if (\App\Support\Uniafibro\MarcaDoApp::doHost(request()->getHost()) !== null) {
            return redirect(auth()->check() ? '/home' : '/login');
        }

        return view('welcome');
    });

    Auth::routes();

    // Entre a senha e o sistema: código do aplicativo, primeira configuração ou senha vencida.
    Route::middleware('throttle:20,1')->controller(\App\Http\Controllers\Auth\ConviteController::class)->group(function () {
        Route::get('acesso/convite/{user}', 'ver')->whereNumber('user')->name('acesso.convite');
        Route::post('acesso/convite/{user}', 'salvar')->whereNumber('user');
    });
    // Situação do sistema: pública. Publicar e encerrar aviso é da equipe da plataforma.
    Route::middleware('throttle:60,1')->get('situacao', [\App\Http\Controllers\SituacaoController::class, 'ver'])->name('situacao');
    Route::middleware('auth')->post('situacao/avisos', [\App\Http\Controllers\SituacaoController::class, 'publicar'])->name('situacao.publicar');
    Route::middleware('auth')->put('situacao/regras', [\App\Http\Controllers\RegrasDaPlataformaController::class, 'salvar'])->name('situacao.regras');
    Route::middleware('auth')->put('situacao/avisos/{id}', [\App\Http\Controllers\SituacaoController::class, 'resolver'])->whereNumber('id')->name('situacao.resolver');
    Route::middleware('auth')->get('confirmar-senha', [\App\Http\Controllers\Auth\ConfirmarSenhaController::class, 'ver'])->name('acesso.senha.ver');
    Route::middleware('auth')->post('confirmar-senha', [\App\Http\Controllers\Auth\ConfirmarSenhaController::class, 'confirmar'])->name('acesso.senha.confirmar');
    Route::middleware('auth')->prefix('acesso/confirmar')->name('acesso.passo.')->controller(\App\Http\Controllers\Auth\PassoDeAcessoController::class)->group(function () {
        Route::get('/', 'ver')->name('ver');
        Route::post('/codigo', 'codigo')->name('codigo');
        Route::post('/configurar', 'configurar')->name('configurar');
        Route::post('/senha', 'senha')->name('senha');
    });

    // Entrada com a marca VivaFibro (US-ASSOC-017 · [W] 2026-12-02): mesma autenticação, pele da
    // associação. O "Entrar" do vivafibro.com.br aponta para cá.
    Route::get('/entrar/vivafibro', [\App\Http\Controllers\Auth\LoginController::class, 'showLoginVivaFibro'])
        ->middleware('guest')
        ->name('login.vivafibro');

    // PR C1 (ADR 0476 · C1-01/02/08): a associação se cadastra sozinha, com teste grátis (prazo em
    // config/vivafibro.php) e sem cartão. Mesmo caminho de criação de empresa do superadmin (EmpresaDaAssociacao).
    Route::get('/cadastro/vivafibro', [\Modules\Associacoes\Http\Controllers\CadastroVivaFibroController::class, 'create'])
        ->middleware('guest')
        ->name('vivafibro.cadastro');
    Route::post('/cadastro/vivafibro', [\Modules\Associacoes\Http\Controllers\CadastroVivaFibroController::class, 'store'])
        ->middleware(['guest', 'throttle:5,10'])
        ->name('vivafibro.cadastro.store');

    // PR3: login social via Socialite (Google + Microsoft).
    // throttle:10,1 — anti-bruteforce no callback OAuth (state token guessing).
    Route::get('/auth/{provider}/redirect', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirect'])
        ->where('provider', 'google|microsoft')
        ->middleware('throttle:10,1')
        ->name('auth.social.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\SocialAuthController::class, 'callback'])
        ->where('provider', 'google|microsoft')
        ->middleware('throttle:10,1')
        ->name('auth.social.callback');

    // /business/register — registro público novo business; alvo de enum/bruteforce + spam.
    // throttle:5,1 no POST (cria business); throttle:30,1 nas checagens AJAX (UX permite mais).
    Route::get('/business/register', [BusinessController::class, 'getRegister'])->name('business.getRegister');
    Route::post('/business/register', [BusinessController::class, 'postRegister'])
        ->middleware('throttle:5,1')
        ->name('business.postRegister');
    Route::post('/business/register/check-username', [BusinessController::class, 'postCheckUsername'])
        ->middleware('throttle:30,1')
        ->name('business.postCheckUsername');
    Route::post('/business/register/check-email', [BusinessController::class, 'postCheckEmail'])
        ->middleware('throttle:30,1')
        ->name('business.postCheckEmail');

    // Rotas públicas com token (vulneráveis a enum de tokens). throttle:30,1 — limite UX gentil + freio enum.
    Route::get('/invoice/{token}', [SellPosController::class, 'showInvoice'])
        ->middleware('throttle:30,1')
        ->name('show_invoice');
    Route::get('/quote/{token}', [SellPosController::class, 'showInvoice'])
        ->middleware('throttle:30,1')
        ->name('show_quote');
    // UC-V448: o mesmo link do orçamento, no PDF com medidas e acabamentos.
    Route::get('/quote/{token}/orcamento.pdf', [\App\Http\Controllers\Sells\OrcamentoPdfController::class, 'paraCliente'])
        ->middleware('throttle:30,1')
        ->name('show_quote_pdf');

    Route::get('/pay/{token}', [SellPosController::class, 'invoicePayment'])
        ->middleware('throttle:30,1')
        ->name('invoice_payment');
    // /confirm-payment — manipula pagamento; throttle:10,1 mais conservador.
    Route::post('/confirm-payment/{token}', [SellPosController::class, 'confirmPayment'])
        ->middleware('throttle:10,1')
        ->name('confirm_payment');

    // ADR 0191 — banner LGPD consent (pré-requisito Microsoft Clarity).
    // Público (sem auth) — banner aparece pra anônimo na landing tambem.
    // throttle:30,1 — UX gentil + freio contra abuso.
    Route::post('/api/consent', [\App\Http\Controllers\ConsentController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('consent.store');
});

// UC-VLOJ-680 a 687 — terminal de autoatendimento da loja (chave `autoatendimento`). Sem login de propósito: o aparelho se
// identifica pelo cookie que o código da gerente gravou, e só alcança a sacola dele. O limite por aparelho está no controller;
// aqui é por internet da loja, com nome próprio para os terminais não gastarem o limite do login.
Route::controller(\App\Http\Controllers\Loja\AutoatendimentoController::class)->prefix('loja/autoatendimento')->group(function () {
    Route::get('/', 'index')->middleware('throttle:120,1,auto-tela')->name('loja.autoatendimento');
    Route::post('/ativar', 'ativar')->middleware('throttle:10,1,auto-ativar');
    Route::get('/estado', 'estado')->middleware('throttle:1200,1,auto-uso');
    foreach (['ler', 'tirar', 'chamar', 'fechar', 'pix', 'recomecar'] as $acao) {
        Route::post('/'.$acao, $acao)->middleware('throttle:1200,1,auto-uso');
    }
});

//Routes for authenticated users only
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])->group(function () {
    Route::get('pos/payment/{id}', [SellPosController::class, 'edit'])->name('edit-pos-payment');
    Route::get('service-staff-availability', [SellPosController::class, 'showServiceStaffAvailibility']);
    Route::get('pause-resume-service-staff-timer/{user_id}', [SellPosController::class, 'pauseResumeServiceStaffTimer']);
    Route::get('mark-as-available/{user_id}', [SellPosController::class, 'markAsAvailable']);

    // Onda E parte 3: o cartão "repor estoque" do gerente na tela de requisições. Antes do resource:
    // senão `purchase-requisition/{id}` (show) captura a rota.
    Route::get('purchase-requisition/cartoes-do-gerente', [\App\Http\Controllers\Purchase\CartoesDoGerenteDasComprasController::class, 'estoque'])
        ->name('purchase-requisition.cartoes-do-gerente');
    Route::resource('purchase-requisition', PurchaseRequisitionController::class)->except(['edit', 'update'])->middlewareFor('store', 'envio.unico');
    Route::post('/get-requisition-products', [PurchaseRequisitionController::class, 'getRequisitionProducts'])->name('get-requisition-products');
    Route::get('get-purchase-requisitions/{location_id}', [PurchaseRequisitionController::class, 'getPurchaseRequisitions']);
    Route::get('get-purchase-requisition-lines/{purchase_requisition_id}', [PurchaseRequisitionController::class, 'getPurchaseRequisitionLines']);

    Route::get('/sign-in-as-user/{id}', [ManageUserController::class, 'signInAsUser'])->name('sign-in-as-user');

    // Uso real das tarefas principais (coletor resources/js/Lib/usabilidade/coletor.ts,
    // enviado por sendBeacon). Só contagens e tempos; business_id vem da sessão.
    // Chave: config('usabilidade.telemetria.ligada'). throttle:30,1 por usuário.
    Route::post('/usabilidade/eventos', [\App\Http\Controllers\UsabilidadeEventoController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('usabilidade.eventos.store');

    // Design System — showcase dos componentes shared (dev/design review)
    Route::get('/showcase/components', fn () => inertia('_Showcase/Components'))
        ->middleware('superadmin')
        ->name('showcase.components');

    // Wagner 2026-05-22: /home redireciona pra hub IA/Jana — sidebar v3 ADR 0180.
    // Wagner 2026-05-25: alvo passou de /ia (chat) pra /ia/dashboard (Dashboard
    // Jana = primeira aba canon, com farol das metas + KPIs do business). Chat
    // continua entry-point IA conversacional via aba 2 e FAB. Dashboard legacy
    // UltimatePOS (HomeController@index com cards Total Vendas/Líquido/A
    // Receber) ainda acessível via /dashboard-legacy se precisar. Name `home`
    // preservado pra compat com `route('home')` chamado em ~30 lugares
    // (post-login redirect, breadcrumbs, links externos UltimatePOS core).
    //
    // ── PORTA DE ENTRADA NÃO PODE ESTAR ATRÁS DE PERMISSÃO DE FEATURE ──────────
    // Incidente 2026-07-28 (Maiara trancada em 403 logo após o login): o #4859
    // ligou `can:jana.access` no grupo `/ia` (Modules/Jana/Http/routes.php:50) e a
    // permissão nasce `default => false`. Como `/home` — alvo do post-login
    // (`LoginController::redirectTo()`) e de `route('home')` — redirecionava
    // INCONDICIONALMENTE pra dentro do grupo gateado, quem não tinha o checkbox
    // não "perdia a Jana" (alcance que o #4859 previu): perdia o ERP INTEIRO,
    // porque a única porta que o login abre caía em 403. Dono do negócio não
    // sentia — `Gate::before` (AuthServiceProvider:34-47) devolve `true` pra
    // `Admin#{business_id}`; só funcionário via o 403.
    //
    // O gate do #4859 fica de pé (é o que [W] pediu: nível do usuário decide o
    // acesso à IA). O que muda é só o DESTINO: quem não tem `jana.access` cai no
    // dashboard legado UltimatePOS, que não tem `can:` nenhum — some o 403, e
    // ninguém ganha acesso que não tinha.
    // Onda 3 da fusão (US-COPI-148, 2026-08-07): o destino passou de
    // `/ia/dashboard` pra `/ia` — a MESMA tela, que mudou de endereço.
    //
    // ── 2026-09-08 [W]: o destino é a VISÃO GERAL, pra TODO MUNDO ─────────────
    // Reportado por [W] a partir da ROTA LIVRE: "o login da Larissa está
    // bloqueado (...) acho que deveria ser o dashboard Visão geral".
    //
    // Medido em produção ANTES de mexer — não era permissão: a usuária da
    // biz=4 tem o papel `Admin#4`, então `Gate::before` devolve `true` pra
    // `jana.access`, ela caía em `/ia`, e o Painel da Jana RESOLVE 200 pra ela
    // (exercitado no host, `IndexController@index` + `toResponse`). O que ela
    // via era uma tela VAZIA: metas ativas visíveis pra biz=4 = 0, e o farol
    // das metas é o conteúdo primário do Painel.
    //
    // O ramo condicional também contradizia o canon do próprio shell: o
    // `LANDING_GROUP` do `Sidebar.tsx` ([W] 2026-08-28) declara que a Visão
    // geral "é o destino pós-login (/dashboard-legacy)" — e a rota mandava todo
    // admin pra outro lugar. Dois artefatos, uma pergunta, respostas opostas.
    //
    // Bônus estrutural: some o ÚLTIMO ramo em que a porta de entrada depende de
    // uma permissão de feature — que é o que o bloco acima já pedia desde o
    // incidente da Maiara. A Jana não perde nada: `/ia` segue de pé, com o gate
    // `can:jana.access` intacto, e é o PRIMEIRO item do sidebar.
    //
    // ── 2026-10-29 [W]: a Visão geral volta a MORAR em `/home` ────────────────
    // [W]: "/dashboard-legacy pode passar para home como era antes?". A tela é a
    // mesma (HomeController@index); só o endereço volta a ser `/home`, que é o
    // que o login e `route('home')` já abrem — some o 302 do meio do caminho.
    // `/dashboard-legacy` fica como redirect (preserva a query, ex. `?aba=caixa`)
    // pra link salvo/favorito não quebrar; o name `home.legacy` segue com ele.
    // Os parágrafos acima ficam como estão: eram verdade nas datas deles.
    Route::get('/home', [HomeController::class, 'index'])->name('home');
    Route::get('/dashboard-legacy', function (\Illuminate\Http\Request $request) {
        $query = $request->getQueryString();

        return redirect('/home'.($query ? '?'.$query : ''), 302);
    })->name('home.legacy');
    Route::get('/home/get-totals', [HomeController::class, 'getTotals'])->middleware('confere.leitura:home');
    // Onboarding guiado (US-SUPER-012) — pular/voltar passo, dispensar/retomar o card. Flag onboardingPrimeirosPassos.
    Route::post('/home/primeiros-passos', [HomeController::class, 'primeirosPassos'])->name('home.primeiros-passos');
    Route::get('/home/product-stock-alert', [HomeController::class, 'getProductStockAlert']);
    Route::get('/home/purchase-payment-dues', [HomeController::class, 'getPurchasePaymentDues'])->middleware('confere.leitura:home');
    Route::get('/home/sales-payment-dues', [HomeController::class, 'getSalesPaymentDues'])->middleware('confere.leitura:home');
    Route::post('/attach-medias-to-model', [HomeController::class, 'attachMediasToGivenModel'])->name('attach.medias.to.model');
    Route::get('/calendar', [HomeController::class, 'getCalendar'])->name('calendar');

    Route::post('/test-email', [BusinessController::class, 'testEmailConfiguration']);
    Route::post('/test-sms', [BusinessController::class, 'testSmsConfiguration']);
    Route::get('/business/settings', [BusinessController::class, 'getBusinessSettings'])->name('business.getBusinessSettings');
    Route::post('/business/update', [BusinessController::class, 'postBusinessSettings'])->name('business.postBusinessSettings');
    Route::get('/user/profile', [UserController::class, 'getProfile'])->name('user.getProfile');
    Route::post('/user/update', [UserController::class, 'updateProfile'])->name('user.updateProfile');
    Route::post('/user/update-password', [UserController::class, 'updatePassword'])->name('user.updatePassword');

    // Meu perfil — tela Inertia nova (redesign ComVis). Legado /user/profile (Blade) intacto.
    // Segurança da empresa: regras de acesso, conexões, histórico de entradas e nota. Só administrador.
    Route::prefix('seguranca')->name('seguranca.')->controller(\App\Http\Controllers\SegurancaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/regras', 'salvar')->name('regras');
        Route::post('/previa', 'previa')->name('previa');
        Route::get('/quem-mudaria', 'quemMudaria')->name('quem-mudaria');
        Route::post('/suporte', 'liberarSuporte')->name('suporte');
        Route::get('/entradas.csv', 'exportar')->name('exportar');
        Route::post('/copias', 'pedirCopia')->middleware('throttle:6,1')->name('copias');
        Route::get('/copias/{id}', 'baixarCopia')->whereUuid('id')->name('copias.baixar');
        Route::get('/permissoes.csv', 'exportarPermissoes')->name('exportar-permissoes');
        Route::delete('/conexoes/{id}', 'encerrar')->where('id', '(web|app)-[A-Za-z0-9]+')->name('encerrar');
        Route::delete('/pessoas/{user}/conexoes', 'encerrarPessoa')->whereNumber('user')->name('encerrar-pessoa');
        Route::put('/pessoas/{user}', 'pessoa')->whereNumber('user')->name('pessoa');
    });
    Route::prefix('seguranca')->name('seguranca.')->controller(\App\Http\Controllers\GovernancaDeAcessoController::class)->group(function () {
        Route::put('/pessoas/{user}/alcance', 'alcance')->whereNumber('user')->name('alcance');
        Route::put('/pessoas/{user}/substituicao', 'substituir')->whereNumber('user')->name('substituir');
        Route::post('/revisoes', 'abrirRevisao')->name('revisoes.abrir');
        Route::put('/revisoes/{id}', 'decidir')->whereNumber('id')->name('revisoes.decidir');
        Route::post('/revisoes/{id}/fechar', 'fecharRevisao')->whereNumber('id')->name('revisoes.fechar');
        Route::get('/revisoes/{id}.csv', 'planilhaDaRevisao')->whereNumber('id')->name('revisoes.planilha');
        Route::post('/dono', 'trocarDono')->middleware('throttle:6,1')->name('dono');
        Route::get('/funcoes.json', 'baixarFuncoes')->name('funcoes.baixar');
        Route::post('/funcoes', 'importarFuncoes')->name('funcoes.importar');
        Route::post('/excluidos', 'trazerDeVolta')->name('excluidos.voltar');
    });

    Route::get('/perfil', [UserController::class, 'perfil'])->name('perfil');
    Route::post('/perfil/update', [UserController::class, 'perfilUpdate'])->name('perfil.update');
    Route::post('/perfil/password', [UserController::class, 'perfilPassword'])->name('perfil.password');
    Route::prefix('minhas-empresas')->name('minhas-empresas.')->controller(\App\Http\Controllers\MinhasEmpresasController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'ligar')->middleware('throttle:10,1')->name('ligar');
        Route::delete('/{vinculo}', 'desligar')->whereNumber('vinculo')->name('desligar');
        Route::post('/{empresa}/entrar', 'entrar')->whereNumber('empresa')->name('entrar');
    });
    Route::prefix('perfil/segundo-fator')->name('perfil.fator.')->controller(\App\Http\Controllers\MeuSegundoFatorController::class)->group(function () {
        Route::post('/preparar', 'preparar')->name('preparar');
        Route::post('/ligar', 'ligar')->name('ligar');
        Route::post('/codigos', 'novosCodigos')->name('codigos');
        Route::post('/desligar', 'desligar')->name('desligar');
    });

    Route::resource('brands', BrandController::class);

    Route::resource('tax-rates', TaxRateController::class);

    Route::resource('units', UnitController::class);

    Route::resource('ledger-discount', LedgerDiscountController::class)->only('edit', 'destroy', 'store', 'update');

    Route::post('check-mobile', [ContactController::class, 'checkMobile']);
    Route::get('/get-contact-due/{contact_id}', [ContactController::class, 'getContactDue'])->middleware('confere.leitura:devido');
    Route::get('/contacts/payments/{contact_id}', [ContactController::class, 'getContactPayments'])->middleware('confere.leitura:devido');
    Route::get('/contacts/map', [ContactController::class, 'contactMap']);
    Route::get('/contacts/update-status/{id}', [ContactController::class, 'updateStatus']);
    // A ficha React ativa/desativa por POST (com CSRF) mandando o estado pedido; o GET fica
    // para o botão da lista Blade antiga, que só inverte.
    Route::post('/contacts/update-status/{id}', [ContactController::class, 'updateStatus'])->whereNumber('id');
    // UC-CIDX-16 — restaura cadastro excluído (filtro "Excluídos" da lista de clientes).
    Route::post('/contacts/{id}/restore', [ContactController::class, 'restore'])->whereNumber('id');
    Route::get('/contacts/stock-report/{supplier_id}', [ContactController::class, 'getSupplierStockReport'])->middleware('confere.leitura:devido');
    Route::get('/contacts/ledger', [ContactController::class, 'getLedger'])->middleware('confere.leitura:devido');
    Route::post('/contacts/send-ledger', [ContactController::class, 'sendLedger'])->middleware('confere.leitura:devido');
    Route::get('/contacts/import', [ContactController::class, 'getImportContacts'])->name('contacts.import');
    Route::post('/contacts/import', [ContactController::class, 'postImportContacts']);
    Route::post('/contacts/check-contacts-id', [ContactController::class, 'checkContactId']);
    Route::get('/contacts/customers', [ContactController::class, 'getCustomers']);
    Route::get('/contacts/create-page', [ContactController::class, 'createPage']);

    // Slice 5a — BrasilAPI lookup CNPJ. Proxy AJAX informativo (gov.br público).
    // Permission check + Rule\BR\CpfCnpj (mod-11) no controller.
    // Mantido ANTES de `Route::resource('contacts', …)` pra evitar match em /contacts/{id}.
    Route::get(
        '/contacts/lookup/cnpj/{cnpj}',
        [\App\Http\Controllers\Cliente\ContactLookupController::class, 'cnpj']
    )->where('cnpj', '[0-9./\\-]+');

    Route::resource('contacts', ContactController::class);

    // Wagner 2026-05-21 Fase 2 deprecação legacy Cliente — URLs canon /cliente.
    // INDEX+SHOW canary (read-only). Wrappers thin que reusam ContactController.
    // Multi-tenant Tier 0: type=customer injetado pra Index; guard customer/both
    // pra Show (supplier NUNCA cai aqui). Ver app/Http/Middleware/RedirectLegacyContacts.php.
    //
    // ADR 0188 (2026-05-24) — Slot 2 PT-01 multi-type: `/cliente?type=X` aceita
    // whitelist 6 valores (customer/supplier/employee/representative/other/all). Default
    // 'customer' se ausente ou inválido pra retrocompat com bookmarks/links externos.
    // ADR 0246 (2026-06-03) — `other` (aba "Outros") incluído: o frontend (Index.tsx
    // SLOT2_TABS) + controller ($types/$inertiaTypes) já aceitavam, mas esta whitelist
    // ficou pra trás → `?type=other` caía no fallback `customer` (aba abria em Clientes).
    Route::get('/cliente', function (ContactController $c) {
        $allowed = ['customer', 'supplier', 'employee', 'representative', 'other', 'all'];
        $type = (string) request()->query('type', 'customer');
        if (! in_array($type, $allowed, true)) {
            $type = 'customer';
        }
        request()->merge(['type' => $type]);
        return $c->index();
    })->name('cliente.index');

    // Wave G (ADR 0179) — Export CSV da listagem.
    // Multi-tenant Tier 0 scope automático via session('user.business_id') no controller.
    // Mantido ANTES de `/cliente/{id}` pra evitar match (`export` cair em {id} regex).
    Route::get('/cliente/export', [ContactController::class, 'clienteExport'])
        ->name('cliente.export');

    Route::get('/cliente/{id}', function (int $id, ContactController $c) {
        $bizId = (int) session('user.business_id');
        $ok = \App\Contact::where('business_id', $bizId)
            ->where('id', $id)
            ->whereIn('type', ['customer', 'both'])
            ->exists();
        if (! $ok) {
            abort(404);
        }

        // Wave B ADR 0179: paradigma drawer 760px substitui Show.tsx full-page.
        // Quando cliente_index liga, /cliente/{id} redirect 302 -> Index com
        // deeplink ?contact_id={id}&tab=identificacao (drawer abre on-load).
        // Tab opcional via ?tab= preserva navegacao especifica do Copiloto/Slack.
        // Fallback legacy (canary biz=1 rollback): cliente_show liga -> Show.tsx.
        if (config('mwart.cliente_index.enabled')) {
            $tab = (string) (request()->query('tab') ?: 'identificacao');
            return redirect()->to("/cliente?contact_id={$id}&tab={$tab}");
        }

        return $c->show($id);
    })->name('cliente.show')->whereNumber('id');

    // Wagner 2026-06-01 — anexos do cliente (drawer Operações → Documentos). JSON.
    // Tier 0 multi-tenant: scope business_id no controller (ContactController::anexos).
    Route::get('/cliente/{id}/anexos', [ContactController::class, 'anexos'])
        ->name('cliente.anexos.index')->whereNumber('id');
    Route::post('/cliente/{id}/anexos', [ContactController::class, 'storeAnexo'])
        ->name('cliente.anexos.store')->whereNumber('id');
    Route::delete('/cliente/{id}/anexos/{mediaId}', [ContactController::class, 'destroyAnexo'])
        ->name('cliente.anexos.destroy')->whereNumber('id')->whereNumber('mediaId');

    // Fix 2026-06-08 — vendas do cliente (drawer Operações → Vendas). JSON.
    // Bug: SalesTab no drawer recebia sales=undefined e nunca buscava → skeleton
    // infinito ("as vendas não aparecem no cadastro de cliente"). Endpoint dá o
    // self-fetch que faltava. Tier 0 multi-tenant: scope no ContactController::salesJson.
    Route::get('/cliente/{id}/sales-json', [ContactController::class, 'salesJson'])
        ->name('cliente.sales.json')->whereNumber('id')->middleware('confere.leitura:devido');

    // Fix 2026-06-08 — pagamentos/pontos/assinaturas do cliente (drawer Operações). JSON.
    // Mesmas abas que ficavam vazias/"aguardando wiring" no drawer por falta de fonte
    // self-fetch (recebiam prop undefined). Tier 0 multi-tenant: scope no controller.
    Route::get('/cliente/{id}/payments-json', [ContactController::class, 'paymentsJson'])
        ->name('cliente.payments.json')->whereNumber('id')->middleware('confere.leitura:devido');
    Route::get('/cliente/{id}/rewards-json', [ContactController::class, 'rewardsJson'])
        ->name('cliente.rewards.json')->whereNumber('id')->middleware('confere.leitura:devido');
    Route::get('/cliente/{id}/subscriptions-json', [ContactController::class, 'subscriptionsJson'])
        ->name('cliente.subscriptions.json')->whereNumber('id')->middleware('confere.leitura:devido');
    Route::get('/cliente/{id}/mensalidades-json', [ContactController::class, 'mensalidadesJson'])
        ->name('cliente.mensalidades.json')->whereNumber('id')->middleware('confere.leitura:devido');
    // Pessoas de contato da gaveta (Operações › Pessoas) — antes presa em "Carregando…" (A-02).
    Route::get('/cliente/{id}/pessoas-json', [ContactController::class, 'pessoasJson'])
        ->name('cliente.pessoas.json')->whereNumber('id');
    // Quem pode comprar na ficha (chave `crediario`). A busca da venda usa a mesma lista.
    Route::get('/cliente/{id}/autorizados', [\App\Http\Controllers\AutorizadosDaClienteController::class, 'index'])
        ->name('cliente.autorizados.index')->whereNumber('id');
    Route::post('/cliente/{id}/autorizados', [\App\Http\Controllers\AutorizadosDaClienteController::class, 'store'])
        ->name('cliente.autorizados.store')->whereNumber('id');
    Route::delete('/cliente/{id}/autorizados/{pessoa}', [\App\Http\Controllers\AutorizadosDaClienteController::class, 'destroy'])
        ->name('cliente.autorizados.destroy')->whereNumber('id')->whereNumber('pessoa');
    // Consentimento e pedido de apagar dados (UC-VLOJ-379 a 382).
    Route::get('/cliente/{id}/dados-pessoais', [\App\Http\Controllers\Loja\DadosDoClienteController::class, 'show'])->name('cliente.dados.show')->whereNumber('id');
    Route::post('/cliente/{id}/dados-pessoais/consentimento', [\App\Http\Controllers\Loja\DadosDoClienteController::class, 'consentir'])->name('cliente.dados.consentir')->whereNumber('id');
    Route::post('/cliente/{id}/dados-pessoais/apagar', [\App\Http\Controllers\Loja\DadosDoClienteController::class, 'apagar'])->name('cliente.dados.apagar')->whereNumber('id');
    Route::get('/cliente/{id}/dados-pessoais/copia', [\App\Http\Controllers\Loja\DadosDoClienteController::class, 'copia'])->name('cliente.dados.copia')->whereNumber('id');

    Route::get('taxonomies-ajax-index-page', [TaxonomyController::class, 'getTaxonomyIndexPage']);
    Route::resource('taxonomies', TaxonomyController::class);

    Route::resource('variation-templates', VariationTemplateController::class);

    Route::get('/products/download-excel', [ProductController::class, 'downloadExcel']);

    // A Consulta de Produtos (/products/unificado) foi apagada em 2026-11-19 [F]: era o protótipo
    // da lista, substituído por /products. Quem tiver o endereço salvo cai na lista; sem isto o
    // `products/{product}` do resource tentaria abrir um produto com id "unificado".
    Route::redirect('/products/unificado', '/products', 301);

    Route::get('/products/stock-history/{id}', [ProductController::class, 'productStockHistory']);
    // CU-PROD-20 (#10765): só os locais de armazenagem; product.update ou product.armazenagem.
    Route::patch('/products/{id}/armazenagem', [ProductController::class, 'atualizarArmazenagem'])->whereNumber('id');
    // UC-PEDIT-29: imagem e folheto do produto, gravados na hora pelo Editar React.
    Route::post('/products/{id}/midia', [ProductController::class, 'atualizarMidia'])->whereNumber('id');
    // UC-PIDX-58: marca um aviso "a conferir" do produto como conferido (product.update no controller).
    Route::post('/products/{id}/conferencias/{conferencia}/conferir', [ProductController::class, 'conferirAviso'])
        ->whereNumber('id')->whereNumber('conferencia');
    Route::get('/delete-media/{media_id}', [ProductController::class, 'deleteMedia']);
    Route::post('/products/mass-deactivate', [ProductController::class, 'massDeactivate']);
    Route::get('/products/activate/{id}', [ProductController::class, 'activate']);
    Route::get('/products/view-product-group-price/{id}', [ProductController::class, 'viewGroupPrice']);
    Route::get('/products/add-selling-prices/{id}', [ProductController::class, 'addSellingPrices']);
    Route::post('/products/save-selling-prices', [ProductController::class, 'saveSellingPrices']);
    Route::post('/products/mass-delete', [ProductController::class, 'massDestroy']);
    // UC-PIDX-45: devolve o produto excluído (AR-PROD-022).
    Route::post('/products/restaurar/{id}', [ProductController::class, 'restaurar']);
    Route::get('/products/view/{id}', [ProductController::class, 'view']);
    Route::get('/products/list', [ProductController::class, 'getProducts']);
    Route::get('/products/list-no-variation', [ProductController::class, 'getProductsWithoutVariations']);
    Route::post('/products/bulk-edit', [ProductController::class, 'bulkEdit']);
    // Recarregar a tela do lote (que abre por POST) volta para a lista, e não para "produto bulk-edit".
    Route::get('/products/bulk-edit', [ProductController::class, 'bulkEdit']);
    Route::get('/products/bulk-update', [ProductController::class, 'bulkEdit']);
    Route::post('/products/bulk-update', [ProductController::class, 'bulkUpdate']);
    Route::post('/products/bulk-update-location', [ProductController::class, 'updateProductLocation']);
    // UC-PIDX-43: o mesmo NCM em vários produtos selecionados na consulta de produto.
    Route::post('/products/bulk-update-ncm', [ProductController::class, 'bulkUpdateNcm']);
    Route::get('/products/get-product-to-edit/{product_id}', [ProductController::class, 'getProductToEdit']);

    Route::post('/products/get_sub_categories', [ProductController::class, 'getSubCategories']);
    Route::get('/products/get_sub_units', [ProductController::class, 'getSubUnits']);
    Route::post('/products/product_form_part', [ProductController::class, 'getProductVariationFormPart']);
    Route::post('/products/get_product_variation_row', [ProductController::class, 'getProductVariationRow']);
    Route::post('/products/get_variation_template', [ProductController::class, 'getVariationTemplate']);
    Route::get('/products/get_variation_value_row', [ProductController::class, 'getVariationValueRow']);
    Route::post('/products/check_product_sku', [ProductController::class, 'checkProductSku']);
    Route::post('/products/validate_variation_skus', [ProductController::class, 'validateVaritionSkus']); //validates multiple skus at once
    Route::get('/products/quick_add', [ProductController::class, 'quickAdd']);
    Route::post('/products/save_quick_product', [ProductController::class, 'saveQuickProduct'])->middleware('aviso.mes.entregue');
    // Cadastro rápido da lista de produtos (React): monta o pedido e entrega ao saveQuickProduct.
    Route::post('/products/cadastro-rapido', [ProductController::class, 'cadastroRapido']);
    Route::get('/products/get-combo-product-entry-row', [ProductController::class, 'getComboProductEntryRow']);
    Route::post('/products/toggle-woocommerce-sync', [ProductController::class, 'toggleWooCommerceSync']);

    Route::resource('products', ProductController::class);

    // US-INV-001 — endpoints CRUD BOM (Bill of Materials).
    // Multi-tenant Tier 0 + permission product.update enforced no Controller.
    Route::get('/api/products/{id}/bom', [\App\Http\Controllers\Inventory\ProductBomController::class, 'index'])
        ->whereNumber('id')
        ->name('products.bom.index');
    Route::post('/api/products/{id}/bom', [\App\Http\Controllers\Inventory\ProductBomController::class, 'store'])
        ->whereNumber('id')
        ->name('products.bom.store');
    Route::delete('/api/products/{id}/bom/{bom_id}', [\App\Http\Controllers\Inventory\ProductBomController::class, 'destroy'])
        ->whereNumber('id')->whereNumber('bom_id')
        ->name('products.bom.destroy');

    Route::get('/toggle-subscription/{id}', [SellPosController::class, 'toggleRecurringInvoices']);
    Route::post('/sells/pos/get-types-of-service-details', [SellPosController::class, 'getTypesOfServiceDetails']);
    Route::get('/sells/subscriptions', [SellPosController::class, 'listSubscriptions']);
    Route::get('/sells/duplicate/{id}', [SellController::class, 'duplicateSell']);
    Route::get('/sells/drafts', [SellController::class, 'getDrafts']);
    Route::get('/sells/convert-to-draft/{id}', [SellPosController::class, 'convertToInvoice']);
    Route::get('/sells/convert-to-proforma/{id}', [SellPosController::class, 'convertToProforma']);
    Route::get('/sells/quotations', [SellController::class, 'getQuotations']);
    Route::get('/sells/draft-dt', [SellController::class, 'getDraftDatables']);
    // US-SELL-008 — Sells/Index.tsx Inertia endpoints (lista JSON + drawer detail).
    Route::get('/sells-list-json', [SellController::class, 'inertiaList']);
    Route::get('/sells/pos-clientes', [SellController::class, 'posClientes']); // busca do filtro Cliente em /pos
    Route::get('/sells/{id}/sheet-data', [SellController::class, 'sheetData']);
    // Onda 6 (ADR 0192 A1 KB-9.75) — Caixa do dia Inertia em rota nova.
    // COEXISTE com /cash-register/* Blade legacy (decisão Wagner 2026-05-25 ~15h).
    // Permission gate dentro do controller (direct_sell.view + variants).
    Route::get('/vendas/caixa', [SellController::class, 'inertiaCaixa'])->name('vendas.caixa');
    // UC-VLOJ-36 — saldo de cada tamanho em todas as lojas da empresa, para quem vende (só leitura).
    Route::get('/vendas/saldo-nas-lojas/{produto}', \App\Http\Controllers\SaldoNasLojasController::class)
        ->whereNumber('produto')->name('vendas.saldo-nas-lojas');
    Route::post('/sells/{id}/quick-payment', [SellController::class, 'quickPayment']);
    Route::get('/sells/{id}/a-receber', [SellController::class, 'aReceber'])->whereNumber('id'); // UC-VLOJ-592
    // Onda 4d.5 — Wire-up emissão real via PaymentGatewayContract::emitirX().
    // Chip "Emitir cobrança" no footer drawer Sells (ADR 0144 + 0170).
    // US-SELL-078 — ICMS-ST do carrinho pela mesma conta da NF-e (a tela mostra no total).
    Route::post('/sells/icms-st', [\App\Http\Controllers\SellIcmsStController::class, 'calcular'])->name('sells.icms-st');
    // US-SELL-076 — cupom por código no caixa (só avalia; flag SELLS_CUPOM).
    Route::post('/sells/cupom', [\App\Http\Controllers\SellCupomController::class, 'avaliar'])->name('sells.cupom');
    // UC-VLOJ-235 e 236 — a gerente libera a venda recusada pelo limite de desconto (chave `desconto_do_item_no_limite`).
    Route::post('/sells/liberar-desconto', \App\Http\Controllers\Loja\LiberacaoDaGerenteController::class)->middleware('throttle:30,1')->name('sells.liberar-desconto');
    // UC-VLOJ-200 a 214 — leve N pague M e cupom: a conta do carrinho e o cadastro (chaves `leve_pague` e `cupom`).
    Route::controller(\App\Http\Controllers\DescontosDaLojaController::class)->group(function () {
        Route::post('/sells/descontos-da-loja', 'calcular')->name('sells.descontos-da-loja');
        Route::get('/descontos/loja', 'index')->name('descontos.loja');
        Route::get('/descontos/loja/pecas', 'pecas');
        Route::post('/descontos/loja/campanhas', 'salvarCampanha');
        Route::post('/descontos/loja/cupons', 'salvarCupom');
        Route::post('/descontos/loja/{qual}/{id}/alternar', 'alternar')->whereIn('qual', ['campanha', 'cupom'])->whereNumber('id');
    });
    Route::post('/sells/{id}/emitir-cobranca', [SellController::class, 'emitirCobranca'])
        ->whereNumber('id')
        ->name('sells.emitir-cobranca');
    // US-SELL-COWORK-R2-IA — Cowork KB-9.75 Onda 2: painel ✦ IA no drawer SaleSheet.
    // 3 modos: summary|history|suggest. Stub determinístico nesta Onda; Onda 2.5
    // integra Modules/Jana/Ai/Agents/ real.
    Route::post('/sells/{id}/ai-ask', [SellController::class, 'aiAsk']);
    // US-OFICINA-OS-LINK — Criar OS a partir da venda (modos: auto/single/per_line).
    Route::post('/sells/{id}/create-os', [SellController::class, 'createOs'])->name('sells.create-os');
    // Venda V3 — PREVIEW DE DESIGN, paralelo. Rota NOVA + controller NOVO.
    // Existe porque a tela viva (/pos/create → Sells/Create.tsx) não pode mudar:
    // ROTA LIVRE (biz=4) opera nela. Só GET, não grava, não calcula valor.
    // Ver app/Http/Controllers/SellsV3Controller.php pro racional completo.
    Route::get('/sells/create-v3', [\App\Http\Controllers\SellsV3Controller::class, 'create'])
        ->name('sells.create-v3');
    // Consulta F3 da V3 (UC-V426): só lê a categoria dos produtos que a busca achou, do business
    // da sessão. A busca segue no /products/list de sempre, que a tela viva também usa.
    Route::get('/sells/create-v3/categorias-de-produtos', [\App\Http\Controllers\SellsV3Controller::class, 'categoriasDosProdutos'])
        ->name('sells.create-v3.categorias');
    // Peça reservada na venda (US-SELL-088): só lê, para o PDV e a V3, o disponível e o reservado das peças do carrinho.
    Route::get('/sells/pecas-reservadas', \App\Http\Controllers\Sells\PecasReservadasController::class)
        ->name('sells.pecas-reservadas');
    // Detalhe do destinatário da V3 (UC-V428): só lê os dados fiscais de um cliente do business
    // da sessão. A busca de clientes segue no /contacts/customers de sempre.
    Route::get('/sells/create-v3/clientes/{id}/dados', [\App\Http\Controllers\SellsV3Controller::class, 'dadosDoCliente'])
        ->whereNumber('id')
        ->name('sells.create-v3.cliente-dados');
    // Aba Tributação do detalhe do item (UC-V407): só lê a prévia dos impostos do produto do
    // business da sessão, pela mesma montagem da NF-e. Não grava e não muda o total da venda.
    Route::get('/sells/create-v3/produtos/{id}/impostos', [\App\Http\Controllers\SellsV3Controller::class, 'impostosDoItem'])
        ->whereNumber('id')
        ->name('sells.create-v3.impostos-do-item');
    // Núcleo da gráfica V3: F1 — orçamento com medidas reaberto na V3 (US-SELL-081, UC-V419/V420).
    // Só GET: a tela grava pelo PUT /pos/{id} de sempre (SellPosController@update, origem_tela).
    // Sem flag: ligado para todas as empresas ([W] 2026-12-13).
    Route::get('/sells/{id}/edit-v3', [\App\Http\Controllers\SellsV3Controller::class, 'editar'])
        ->whereNumber('id')
        ->name('sells.edit-v3');
    // US-SELL-COWORK-R4-C1 — Transcript PDF server-side via Browsershot Chrome headless.
    // Substitui window.print() do modal SaleTranscriptPDF.tsx por download forçado.
    // Fallback 503 estruturado em runtimes sem Chrome (Hostinger shared) — frontend
    // degrada gracefully ocultando botão (graceful degradation).
    Route::get('/sells/{sale}/transcript.pdf', [\App\Http\Controllers\SellTranscriptPdfController::class, 'show'])
        ->whereNumber('sale')
        ->name('sells.transcript-pdf')->middleware('confere.leitura:vendas');
    // Crediário da loja (chave `crediario`): papel das parcelas da venda.
    Route::get('/sells/{id}/carne', [\App\Http\Controllers\Sells\CarneController::class, 'carne'])->whereNumber('id')->name('sells.carne')->middleware('confere.leitura:vendas');
    Route::get('/sells/{id}/promissoria', [\App\Http\Controllers\Sells\CarneController::class, 'promissoria'])->whereNumber('id')->name('sells.promissoria')->middleware('confere.leitura:vendas');
    // US-SELL-016 — Bulk actions (Grade Avançada — multiseleção).
    Route::post('/sells/bulk-print', [SellController::class, 'bulkPrint'])->name('sells.bulk-print');
    Route::post('/sells/bulk-export', [SellController::class, 'bulkExport'])->name('sells.bulk-export');
    // US-SELL-035 — Timeline FSM (sale_stage_history) pra drawer e auditoria.
    Route::get('/api/sells/{id}/history', [\App\Http\Controllers\SaleHistoryController::class, 'index'])
        ->name('sells.history');
    // P4 parking lot pós-PR #1663 (gap #11 r4 visual-comparison) — timeline
    // cross-source: FSM + payments + activities + comments + audit_log num
    // único stream cronológico reverso pra Sells/Show + drawer.
    Route::get('/api/sells/{id}/timeline-unified', [\App\Http\Controllers\SaleHistoryController::class, 'timelineUnified'])
        ->name('sells.timeline-unified');
    // US-SELL-COWORK-R3-CURADORIA Onda 3.5 — Audit Trail FSM real (formato flat
    // amigável pro componente SaleAuditTrail.tsx). Multi-tenant Tier 0.
    Route::get('/sells/{sale}/audit', [\App\Http\Controllers\SellAuditController::class, 'show'])
        ->name('sells.audit');
    // Wire-up UI FSM — actions disponíveis no stage atual + execute transição.
    Route::get('/api/sells/{id}/fsm-actions', [\App\Http\Controllers\SaleFsmActionController::class, 'actions'])
        ->name('sells.fsm-actions');
    Route::post('/sells/{id}/fsm-action', [\App\Http\Controllers\SaleFsmActionController::class, 'execute'])
        ->middleware('um.por.vez:json')->name('sells.fsm-execute');
    Route::post('/sells/{id}/fsm-start-pipeline', [\App\Http\Controllers\SaleFsmActionController::class, 'startPipeline'])
        ->middleware('um.por.vez:json')->name('sells.fsm-start-pipeline');
    // US-SELL-074 — link para o cliente aprovar o orçamento (flag sells.orcamento_aceite.enabled).
    Route::post('/sells/{id}/orcamento-link', [\App\Http\Controllers\Sells\OrcamentoAceiteLinkController::class, 'gerar'])
        ->whereNumber('id')
        ->name('sells.orcamento-link');
    // US-SELL-087 — o orçamento em PDF, com medidas e acabamentos de cada peça. Só leitura.
    Route::get('/sells/{id}/orcamento.pdf', \App\Http\Controllers\Sells\OrcamentoPdfController::class)
        ->whereNumber('id')
        ->name('sells.orcamento-pdf')->middleware('confere.leitura:vendas');
    // US-SELL-081 — ordem de entrega com parcelas e caixa (função `ordem_de_entrega`, desligada por padrão). Só leitura.
    Route::get('/sells/{id}/ordem-de-entrega.pdf', \App\Http\Controllers\Sells\OrdemDeEntregaPdfController::class)
        ->whereNumber('id')
        ->name('sells.ordem-de-entrega-pdf')->middleware('confere.leitura:vendas');
    // ADR 0192 Onda 2 follow-up — Editor UI do split de comissão (mecânico/balcão).
    // Endpoint dedicado pra preservar SoC (não cruza com SellPosController::update).
    Route::patch('/sells/{id}/commission-split', [\App\Http\Controllers\SellCommissionSplitController::class, 'update'])
        ->whereNumber('id')
        ->name('sells.commission-split.update');
    // US-COMM-015 — comissão por regra da venda (só cálculo; flag SELLS_COMISSAO_POR_REGRA).
    Route::get('/sells/{id}/comissao-por-regra', [\App\Http\Controllers\SellComissaoPorRegraController::class, 'show'])
        ->whereNumber('id')
        ->name('sells.comissao-por-regra');
    Route::resource('sells', SellController::class)->except(['show'])->middlewareFor(['update', 'destroy'], ['um.por.vez', 'periodo.fechado:venda']);
    Route::get('/sells/copy-quotation/{id}', [SellPosController::class, 'copyQuotation']);

    // Núcleo da gráfica V3: painel da produção
    // US-SELL-083 — a gaveta da venda mostra as OS do PCP (etapa, prova da arte, material, Entregue
    // travado) e o cartão do gerente. Só leitura: o link da prova é o endpoint da Produção.
    Route::get('/sells/{id}/producao', [\App\Http\Controllers\Sells\ProducaoDaVendaController::class, 'producao'])
        ->whereNumber('id')
        ->name('sells.producao');
    Route::get('/sells/{id}/cartoes-do-gerente', [\App\Http\Controllers\Sells\ProducaoDaVendaController::class, 'cartoes'])
        ->whereNumber('id')
        ->name('sells.cartoes-do-gerente');
    // Núcleo da gráfica V3: faturar e receber
    // US-SELL-084 — bloco "Pronto para faturar" da gaveta da venda: checklist + a receber do Financeiro.
    // Só leitura; receber é a baixa do Financeiro (POST /financeiro/unificado/{id}/baixar).
    Route::get('/sells/{id}/faturar-receber', [\App\Http\Controllers\Sells\FaturarReceberController::class, 'show'])
        ->whereNumber('id')
        ->name('sells.faturar-receber');

    Route::post('/import-purchase-products', [PurchaseController::class, 'importPurchaseProducts']);
    Route::post('/purchases/update-status', [PurchaseController::class, 'updateStatus'])->middleware(['um.por.vez', 'periodo.fechado']);
    Route::get('/purchases/get_products', [PurchaseController::class, 'getProducts']);
    Route::get('/purchases/get_suppliers', [PurchaseController::class, 'getSuppliers']);
    Route::post('/purchases/get_purchase_entry_row', [PurchaseController::class, 'getPurchaseEntryRow']);
    Route::post('/purchases/check_ref_number', [PurchaseController::class, 'checkRefNumber']);
    // US-COM-005 — layout da grade tam×cor pra produto variável (Tier 0 via business_id da sessão).
    Route::get('/purchases/grade-matrix', [PurchaseController::class, 'gradeMatrix'])->name('purchases.grade-matrix');
    // US-COM-013 — pedidos de compra abertos do fornecedor, para receber em partes.
    Route::get('/purchases/pedidos-abertos', [PurchaseController::class, 'pedidosAbertos'])->name('purchases.pedidos-abertos');
    // envio.unico: o clique duplo em Salvar grava uma vez só (US-ESTOQUE-006).
    Route::resource('purchases', PurchaseController::class)->except(['show'])->middlewareFor('store', ['envio.unico', 'um.por.vez:purchase_order_ids', 'periodo.fechado'])->middlewareFor(['update', 'destroy'], ['um.por.vez', 'periodo.fechado'])->middlewareFor('index', 'filtro.simples');

    // As rotas /sells (subscriptions, drafts, quotations, duplicate, convert-to-draft,
    // convert-to-proforma, draft-dt, get-types-of-service-details, toggle-subscription)
    // e Route::resource('sells') já estão declaradas ACIMA, antes do resource. O bloco
    // que existia aqui era duplicata byte-a-byte e, por ficar APÓS o resource, suas rotas
    // GET eram sombreadas por /sells/{id}; redeclarar o resource aqui quebrava route:cache
    // ("Another route has already been assigned name [sells.index]"). Bloco removido.

    Route::get('/import-sales', [ImportSalesController::class, 'index']);
    Route::post('/import-sales/preview', [ImportSalesController::class, 'preview']);
    Route::post('/import-sales', [ImportSalesController::class, 'import']);
    Route::get('/revert-sale-import/{batch}', [ImportSalesController::class, 'revertSaleImport']);

    Route::get('/sells/pos/get_product_row/{variation_id}/{location_id}', [SellPosController::class, 'getProductRow']);
    Route::post('/sells/pos/get_payment_row', [SellPosController::class, 'getPaymentRow']);
    Route::post('/sells/pos/get-reward-details', [SellPosController::class, 'getRewardDetails']);
    Route::get('/sells/pos/get-recent-transactions', [SellPosController::class, 'getRecentTransactions']);
    Route::get('/sells/pos/get-product-suggestion', [SellPosController::class, 'getProductSuggestion']);
    Route::get('/sells/pos/get-featured-products/{location_id}', [SellPosController::class, 'getFeaturedProducts']);
    Route::get('/reset-mapping', [SellController::class, 'resetMapping']);

    Route::resource('pos', SellPosController::class)->middlewareFor('store', [\App\Http\Middleware\VendaSoDaPropriaEmpresa::class, 'periodo.fechado:venda'])->middlewareFor('update', ['um.por.vez', \App\Http\Middleware\VendaSoDaPropriaEmpresa::class, 'periodo.fechado:venda'])->middlewareFor('destroy', ['um.por.vez', 'periodo.fechado:venda']);

    Route::resource('roles', RoleController::class);

    Route::post('users/planilha', [\App\Http\Controllers\PessoasPorPlanilhaController::class, 'importar'])->middleware('throttle:20,1')->name('users.planilha');
    Route::post('users/{user}/convite', [\App\Http\Controllers\PessoasPorPlanilhaController::class, 'convite'])->whereNumber('user')->name('users.convite');
    Route::resource('users', ManageUserController::class);

    Route::resource('group-taxes', GroupTaxController::class);

    Route::get('/barcodes/set_default/{id}', [BarcodeController::class, 'setDefault']);
    Route::post('/barcodes/modelos-prontos', [BarcodeController::class, 'modelosProntos']); // UC-VLOJ-711
    Route::resource('barcodes', BarcodeController::class)->except(['create', 'show', 'edit']);

    //Invoice schemes..
    Route::get('/invoice-schemes/set_default/{id}', [InvoiceSchemeController::class, 'setDefault']);
    Route::resource('invoice-schemes', InvoiceSchemeController::class);

    //Print Labels
    Route::get('/labels/show', [LabelsController::class, 'show']);
    Route::get('/labels/add-product-row', [LabelsController::class, 'addProductRow']);
    Route::get('/labels/preview', [LabelsController::class, 'preview']);

    //Reports...
    Route::get('/reports/gst-purchase-report', [ReportController::class, 'gstPurchaseReport']);
    Route::get('/reports/gst-sales-report', [ReportController::class, 'gstSalesReport']);
    Route::get('/reports/get-stock-by-sell-price', [ReportController::class, 'getStockBySellingPrice']);
    Route::get('/reports/purchase-report', [ReportController::class, 'purchaseReport']);
    Route::get('/reports/sale-report', [ReportController::class, 'saleReport']);
    Route::get('/reports/service-staff-report', [ReportController::class, 'getServiceStaffReport']);
    Route::get('/reports/service-staff-line-orders', [ReportController::class, 'serviceStaffLineOrders']);
    Route::get('/reports/table-report', [ReportController::class, 'getTableReport']);
    Route::get('/reports/profit-loss', [ReportController::class, 'getProfitLoss']);
    Route::get('/reports/purchase-sell', [ReportController::class, 'getPurchaseSell']);
    Route::get('/reports/customer-supplier', [ReportController::class, 'getCustomerSuppliers']);
    Route::get('/reports/stock-report', [ReportController::class, 'getStockReport']);
    Route::get('/reports/stock-details', [ReportController::class, 'getStockDetails']);
    Route::get('/reports/tax-report', [ReportController::class, 'getTaxReport']);
    Route::get('/reports/tax-details', [ReportController::class, 'getTaxDetails']);
    Route::get('/reports/trending-products', [ReportController::class, 'getTrendingProducts']);
    Route::get('/reports/expense-report', [ReportController::class, 'getExpenseReport']);
    Route::get('/reports/stock-adjustment-report', [ReportController::class, 'getStockAdjustmentReport']);
    Route::get('/reports/register-report', [ReportController::class, 'getRegisterReport']);
    Route::get('/reports/sales-representative-report', [ReportController::class, 'getSalesRepresentativeReport']);
    Route::get('/reports/sales-representative-total-expense', [ReportController::class, 'getSalesRepresentativeTotalExpense']);
    Route::get('/reports/sales-representative-total-sell', [ReportController::class, 'getSalesRepresentativeTotalSell']);
    Route::post('/reports/sales-representative-regras', [ReportController::class, 'salvarRegrasDeComissao']);
    Route::get('/reports/sales-representative-total-commission', [ReportController::class, 'getSalesRepresentativeTotalCommission']);
    // P-156 — comissão do representante por cliente, liberada por parcela recebida (só cálculo).
    Route::get('/reports/comissao-por-cliente', [\App\Http\Controllers\ComissaoPorClienteController::class, 'index'])
        ->name('reports.comissao-por-cliente');
    Route::get('/reports/stock-expiry', [ReportController::class, 'getStockExpiryReport']);
    Route::get('/reports/stock-expiry-edit-modal/{purchase_line_id}', [ReportController::class, 'getStockExpiryReportEditModal']);
    Route::post('/reports/stock-expiry-update', [ReportController::class, 'updateStockExpiryReport'])->name('updateStockExpiryReport');
    Route::get('/reports/customer-group', [ReportController::class, 'getCustomerGroup']);
    Route::get('/reports/product-purchase-report', [ReportController::class, 'getproductPurchaseReport']);
    Route::get('/reports/product-sell-grouped-by', [ReportController::class, 'productSellReportBy']);
    Route::get('/reports/product-sell-report', [ReportController::class, 'getproductSellReport']);
    Route::get('/reports/product-sell-report-with-purchase', [ReportController::class, 'getproductSellReportWithPurchase']);
    Route::get('/reports/product-sell-grouped-report', [ReportController::class, 'getproductSellGroupedReport']);
    Route::get('/reports/lot-report', [ReportController::class, 'getLotReport']);
    Route::get('/reports/purchase-payment-report', [ReportController::class, 'purchasePaymentReport']);
    Route::get('/reports/sell-payment-report', [ReportController::class, 'sellPaymentReport']);
    Route::get('/reports/product-stock-details', [ReportController::class, 'productStockDetails']);
    Route::get('/reports/adjust-product-stock', [ReportController::class, 'adjustProductStock']);
    Route::get('/reports/get-profit/{by?}', [ReportController::class, 'getProfit']);
    Route::get('/reports/items-report', [ReportController::class, 'itemsReport'])->middleware('confere.leitura:itens');
    Route::get('/reports/get-stock-value', [ReportController::class, 'getStockValue']);

    Route::get('business-location/activate-deactivate/{location_id}', [BusinessLocationController::class, 'activateDeactivateLocation']);

    //Business Location Settings...
    // Gestão da empresa: cada função nasce desligada e só existe para a empresa que a ligou (404 sem ela).
    Route::prefix('gestao')->name('gestao.')->group(function () {
        Route::get('funcoes', [\App\Http\Controllers\Gestao\FuncoesController::class, 'index'])->name('funcoes');
        Route::post('funcoes', [\App\Http\Controllers\Gestao\FuncoesController::class, 'update'])->name('funcoes.update');
        Route::post('limite', [\App\Http\Controllers\Gestao\FuncoesController::class, 'limite'])->middleware('gestao:pessoas')->name('limite');
        Route::post('acessos', [\App\Http\Controllers\Gestao\DadosController::class, 'criar'])->middleware('gestao:dados')->name('acessos.criar');
        Route::delete('acessos/{id}', [\App\Http\Controllers\Gestao\DadosController::class, 'cortar'])->whereNumber('id')->middleware('gestao:dados')->name('acessos.cortar');
        Route::prefix('comissao')->name('comissao')->middleware('gestao:comissao')->controller(\App\Http\Controllers\Gestao\ComissaoController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('csv', 'planilha')->name('.csv');
            Route::post('fechar', 'fechar')->name('.fechar');
            Route::post('ajustes', 'ajustar')->name('.ajustar');
            Route::post('contestar', 'contestar')->name('.contestar');
            Route::post('contestar/{id}', 'responder')->whereNumber('id')->name('.responder');
            Route::post('regras', 'salvarRegra')->name('.regras');
            Route::delete('regras/{tipo}/{id}', 'apagarRegra')->where('tipo', 'regra|faixa')->whereNumber('id')->name('.regras.apagar');
        });
        Route::prefix('metas')->name('metas')->middleware('gestao:metas')->controller(\App\Http\Controllers\Gestao\MetasController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'salvar')->name('.criar');
            Route::put('{id}', 'salvar')->whereNumber('id')->name('.salvar');
            Route::delete('{id}', 'apagar')->whereNumber('id')->name('.apagar');
            Route::post('{id}/andamento', 'andar')->whereNumber('id')->name('.andar');
        });
        Route::prefix('lucro-por-cliente')->name('lucro')->middleware('gestao:lucro_cliente')->controller(\App\Http\Controllers\Gestao\LucroClienteController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('csv', 'planilha')->name('.csv');
            Route::post('custos', 'custo')->name('.custos');
            Route::delete('custos/{id}', 'apagarCusto')->whereNumber('id')->name('.custos.apagar');
            Route::post('horas', 'horas')->name('.horas');
            Route::post('encargos', 'encargos')->name('.encargos');
        });
        Route::prefix('horas')->name('horas')->middleware('gestao:lucro_cliente')->controller(\App\Http\Controllers\Gestao\LucroClienteController::class)->group(function () {
            Route::get('/', 'verHoras');
            Route::delete('{id}', 'apagarHoras')->whereNumber('id')->name('.apagar');
        });
        Route::prefix('folha')->name('folha')->middleware('gestao:folha')->controller(\App\Http\Controllers\Gestao\FolhaController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('csv/{formato}', 'planilha')->where('formato', 'resumo|rubricas')->name('.csv');
            Route::post('fechar', 'fechar')->name('.fechar');
            Route::post('rubricas', 'rubricas')->name('.rubricas');
        });
        Route::prefix('painel')->name('painel')->middleware('gestao:painel')->controller(\App\Http\Controllers\Gestao\PainelController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('cartoes', 'escolher')->name('.cartoes');
        });
        Route::prefix('pessoas')->name('pessoas')->middleware('gestao:pessoas')->controller(\App\Http\Controllers\Gestao\PessoasController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('registros', 'registrar')->name('.registrar');
            Route::post('registros/{id}/concluir', 'concluir')->whereNumber('id')->name('.concluir');
            Route::get('registros/{id}/arquivo', 'arquivo')->whereNumber('id')->name('.arquivo');
            Route::post('pedidos', 'pedir')->name('.pedir');
            Route::post('pedidos/{id}', 'decidir')->whereNumber('id')->name('.decidir');
            Route::post('equipe/{tipo}/{id}', 'decidirDaEquipe')->whereIn('tipo', ['licenca', 'ponto'])->name('.equipe');
            Route::post('listas', 'lista')->name('.lista');
            Route::post('cargo', 'cargo')->name('.cargo');
            Route::put('setores/{id}', 'setor')->whereNumber('id')->name('.setor');
            Route::post('ferias/venda', 'vender')->name('.ferias.venda');
            Route::post('ferias/coletivas', 'coletivas')->name('.ferias.coletivas');
            Route::get('{id}/dados', 'copia')->whereNumber('id')->name('.dados');
            Route::delete('{id}/dados', 'apagarDados')->whereNumber('id')->name('.dados.apagar');
            Route::post('vagas', 'vaga')->name('.vagas');
            Route::post('vagas/{id}/candidatos', 'candidato')->whereNumber('id')->name('.candidatos');
            Route::post('candidatos/{id}', 'etapa')->whereNumber('id')->name('.etapa');
            Route::post('pesquisas', 'pesquisa')->name('.pesquisas');
            Route::post('pesquisas/{id}', 'responder')->whereNumber('id')->name('.pesquisas.responder');
        });
    });

    Route::prefix('business-location/{location_id}')->name('location.')->group(function () {
        Route::get('settings', [LocationSettingsController::class, 'index'])->name('settings');
        Route::post('settings', [LocationSettingsController::class, 'updateSettings'])->name('settings_update');
    });

    //Business Locations...
    Route::post('business-location/check-location-id', [BusinessLocationController::class, 'checkLocationId']);
    Route::resource('business-location', BusinessLocationController::class)->except(['create', 'show', 'edit']);

    //Invoice layouts..
    Route::resource('invoice-layouts', InvoiceLayoutController::class);

    Route::post('get-expense-sub-categories', [ExpenseCategoryController::class, 'getSubCategories']);

    //Expense Categories...
    Route::resource('expense-categories', ExpenseCategoryController::class);

    //Expenses...
    Route::resource('expenses', ExpenseController::class);

    //Transaction payments...
    // Route::get('/payments/opening-balance/{contact_id}', 'TransactionPaymentController@getOpeningBalancePayments');
    Route::get('/payments/show-child-payments/{payment_id}', [TransactionPaymentController::class, 'showChildPayments']);
    Route::get('/payments/view-payment/{payment_id}', [TransactionPaymentController::class, 'viewPayment']);
    Route::get('/payments/add_payment/{transaction_id}', [TransactionPaymentController::class, 'addPayment']);
    Route::get('/payments/pay-contact-due/{contact_id}', [TransactionPaymentController::class, 'getPayContactDue']);
    Route::post('/payments/pay-contact-due', [TransactionPaymentController::class, 'postPayContactDue']);

    // MWART · /payments/v2 — Inertia coexiste com Blade /payments (Wave Blade T1 Migration B)
    Route::get('/payments/v2', [TransactionPaymentController::class, 'indexInertia'])->name('payments.v2.index');
    Route::get('/payments/v2/{id}/edit', [TransactionPaymentController::class, 'editInertia'])->name('payments.v2.edit');
    Route::get('/payments/v2/{id}', [TransactionPaymentController::class, 'showInertia'])->name('payments.v2.show');

    Route::resource('payments', TransactionPaymentController::class);

    //Printers...
    Route::resource('printers', PrinterController::class)->except(['create', 'show', 'edit']);

    // US-ESTOQUE-011: consultas de estoque, só leitura.
    Route::get('/estoque/consultas', [\App\Http\Controllers\Estoque\ConsultasController::class, 'index'])->name('estoque.consultas');
    // US-ESTOQUE-012: controles de compra, estoque e fabricação, cada um com a própria chave por empresa.
    Route::prefix('suprimentos/{grupo}')->name('suprimentos.')->whereIn('grupo', array_keys(\App\Services\Suprimentos\Painel\Catalogo::GRUPOS))
        ->controller(\App\Http\Controllers\Suprimentos\PainelController::class)->group(function () {
            Route::get('/{assunto?}', 'show')->where('assunto', '[a-z\-]+')->name('show');
            Route::post('/{assunto}', 'store')->where('assunto', '[a-z\-]+')->middleware('envio.unico')->name('store');
            Route::post('/{assunto}/{id}/{acao}', 'agir')->where(['assunto' => '[a-z\-]+', 'id' => '[0-9A-Za-z\-]+', 'acao' => '[a-z_]+'])->middleware('envio.unico')->name('agir');
        });
    // US-AP-016 a 019: consultas e anotações do balcão de peças dentro da venda. Cada uma com a regra da empresa; desligada: 404.
    Route::prefix('balcao-de-pecas')->name('balcao-de-pecas.')->controller(\App\Http\Controllers\BalcaoDePecasController::class)->group(function () {
        Route::get('/similares', 'similares')->name('similares');
        Route::get('/pelo-carro', 'peloCarro')->name('pelo-carro');
        Route::get('/cascos', 'cascos')->name('cascos');
        Route::post('/venda-perdida', 'vendaPerdida')->middleware('envio.unico')->name('venda-perdida');
    });
    // US-ESTOQUE-015: quem cuida da plataforma liga as regras por empresa. A empresa vem no endereço, não da sessão.
    Route::middleware(['superadmin', 'throttle:60,1'])->prefix('suprimentos/regras')->name('suprimentos.regras.')->controller(\App\Http\Controllers\Suprimentos\RegrasPorEmpresaController::class)->group(function () {
        Route::get('/', 'pagina')->name('pagina');
        Route::post('/{empresa}', 'mudar')->whereNumber('empresa')->name('mudar');
    });
    Route::get('/stock-adjustments/remove-expired-stock/{purchase_line_id}', [StockAdjustmentController::class, 'removeExpiredStock']);
    Route::post('/stock-adjustments/get_product_row', [StockAdjustmentController::class, 'getProductRow']);
    Route::resource('stock-adjustments', StockAdjustmentController::class)->middlewareFor('store', ['envio.unico', 'periodo.fechado'])->middlewareFor('destroy', ['um.por.vez', 'periodo.fechado'])->middlewareFor('index', 'filtro.simples');

    Route::get('/cash-register/register-details', [CashRegisterController::class, 'getRegisterDetails']);
    Route::get('/cash-register/close-register/{id?}', [CashRegisterController::class, 'getCloseRegister']);
    Route::post('/cash-register/close-register', [CashRegisterController::class, 'postCloseRegister']);
    Route::resource('cash-register', CashRegisterController::class);

    //Import products
    Route::get('/import-products', [ImportProductsController::class, 'index']);
    Route::post('/import-products/store', [ImportProductsController::class, 'store'])->middleware('aviso.mes.entregue');

    //Sales Commission Agent
    Route::resource('sales-commission-agents', SalesCommissionAgentController::class)->except(['create', 'show', 'edit']);

    //Stock Transfer
    Route::get('stock-transfers/print/{id}', [StockTransferController::class, 'printInvoice']);
    Route::post('stock-transfers/update-status/{id}', [StockTransferController::class, 'updateStatus'])->middleware(['um.por.vez', 'periodo.fechado']);
    // UC-VLOJ-163 a 169: desempenho da coleção, remanejamento e recolhimento (chaves `colecao` e `remanejamento`); desligadas: 404.
    Route::get('loja/colecao', [\App\Http\Controllers\Loja\ColecaoController::class, 'index'])->name('loja.colecao');
    // UC-VLOJ-175 a 178: mínimo e máximo por loja, tamanho e cor (chave `minimo_maximo`); desligada: 404.
    Route::get('loja/minimo-maximo', [\App\Http\Controllers\Loja\MinimoMaximoController::class, 'index'])->name('loja.minimo-maximo');
    Route::post('loja/minimo-maximo', [\App\Http\Controllers\Loja\MinimoMaximoController::class, 'store'])->name('loja.minimo-maximo.store');
    // Antes do resource: senão `stock-transfers/{id}` (show) captura a rota.
    Route::get('stock-transfers/produto-linha', [StockTransferController::class, 'linhaDoProduto']);
    Route::resource('stock-transfers', StockTransferController::class)->middlewareFor('store', ['envio.unico', 'periodo.fechado'])->middlewareFor(['update', 'destroy'], ['um.por.vez', 'periodo.fechado'])->middlewareFor('index', 'filtro.simples');

    Route::get('/opening-stock/add/{product_id}', [OpeningStockController::class, 'add']);
    Route::post('/opening-stock/save', [OpeningStockController::class, 'save'])->middleware(['periodo.fechado', 'aviso.mes.entregue']);
    // Estoque inicial em janela, na lista de produtos (React): lê os dados e entrega o pedido ao save().
    Route::get('/opening-stock/dados/{product_id}', [OpeningStockController::class, 'dadosDaJanela']);
    Route::post('/opening-stock/salvar-da-janela', [OpeningStockController::class, 'salvarDaJanela'])->middleware(['envio.unico', 'periodo.fechado', 'aviso.mes.entregue']);

    //Customer Groups
    Route::resource('customer-group', CustomerGroupController::class)->except(['create', 'show', 'edit']);

    //Import opening stock
    Route::get('/import-opening-stock', [ImportOpeningStockController::class, 'index']);
    Route::post('/import-opening-stock/store', [ImportOpeningStockController::class, 'store'])->middleware(['periodo.fechado', 'aviso.mes.entregue']);

    //Sell return
    Route::get('validate-invoice-to-return/{invoice_no}', [SellReturnController::class, 'validateInvoiceToReturn']);
    // service staff replacement
    Route::get('validate-invoice-to-service-staff-replacement/{invoice_no}', [SellPosController::class, 'validateInvoiceToServiceStaffReplacement']);
    Route::put('change-service-staff/{id}', [SellPosController::class, 'change_service_staff'])->name('change_service_staff');

    Route::resource('sell-return', SellReturnController::class)->middlewareFor(['store', 'update', 'destroy'], ['um.por.vez', 'periodo.fechado:venda']);
    Route::get('sell-return/get-product-row', [SellReturnController::class, 'getProductRow']);
    Route::get('/sell-return/print/{id}', [SellReturnController::class, 'printInvoice'])->middleware('confere.leitura:vendas');
    Route::get('/sell-return/add/{id}', [SellReturnController::class, 'add']);
    // US-VEST-021 — vale-troca: o valor da devolução vira saldo de Adiantamento do cliente.
    Route::post('/sell-return/{id}/vale-troca', [SellReturnController::class, 'valeTroca'])->whereNumber('id');
    Route::post('/sell-return/vale-troca-da-venda/{vendaId}', [SellReturnController::class, 'valeTrocaDaVenda'])->whereNumber('vendaId');
    Route::post('/sell-return/previa-financeira/{vendaId}', [SellReturnController::class, 'previaFinanceira'])->whereNumber('vendaId');

    // UC-VLOJ-215 a 219 — cupom de presente e troca de presente (chave `cupom_de_presente`; desligada: 404).
    Route::controller(\App\Http\Controllers\TrocaDePresenteController::class)->group(function () {
        Route::get('/vendas/{venda}/cupom-de-presente', 'cupom')->whereNumber('venda')->name('vendas.cupom-de-presente');
        Route::get('/vendas/troca-de-presente', 'index')->name('vendas.troca-de-presente');
        Route::post('/vendas/troca-de-presente/achar', 'achar')->middleware('throttle:60,1');
        Route::post('/vendas/troca-de-presente/{venda}/credito', 'credito')->whereNumber('venda');
        Route::post('/vendas/troca-de-presente/{venda}', 'trocar')->whereNumber('venda');
    });

    // UC-VLOJ-220 a 226 — vale-presente (chave `vale_presente`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\ValePresenteController::class)->prefix('loja/vales-presente')->group(function () {
        Route::get('/', 'index')->name('loja.vales-presente');
        Route::post('/', 'vender');
        Route::post('/saldo', 'saldo')->middleware('throttle:30,1');
        Route::get('/{id}/papel', 'papel')->whereNumber('id');
        Route::get('/{id}/extrato', 'extrato')->whereNumber('id');
        Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id');
    });

    // UC-VLOJ-450 a 454 — ligar e desligar as regras da loja, com histórico (sem chave: é a tela que liga as chaves).
    Route::controller(\App\Http\Controllers\Loja\RegrasController::class)->prefix('loja/regras')->group(function () {
        Route::get('/', 'index')->name('loja.regras');
        Route::post('/', 'definir');
        Route::post('/desfazer', 'desfazer');
        Route::post('/ligar-pecas', 'ligarPecas');
    });

    // UC-VLOJ-330 a 333 — dividir a compra entre as lojas (chave `distribuir_compra`; desligada: 404).
    Route::get('/loja/distribuir-compra', [\App\Http\Controllers\Loja\DistribuirCompraController::class, 'index'])->name('loja.distribuir-compra');
    Route::post('/loja/distribuir-compra/{compra}', [\App\Http\Controllers\Loja\DistribuirCompraController::class, 'gerar'])->whereNumber('compra');

    // UC-VLOJ-325 a 329 — consignado do fornecedor (chave `consignado_do_fornecedor`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\ConsignadoController::class)->prefix('loja/consignados')->group(function () {
        Route::get('/', 'index')->name('loja.consignados');
        Route::post('/', 'receber');
        Route::post('/{entrada}/acertar', 'acertar')->whereNumber('entrada');
        Route::post('/{entrada}/devolver', 'devolver')->whereNumber('entrada');
    });

    // UC-VLOJ-315 a 319 — packs de fábrica da compra (chave `pack_na_compra`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\PacksController::class)->prefix('loja/packs')->group(function () {
        Route::get('/', 'index')->name('loja.packs');
        Route::post('/', 'gravar');
        Route::post('/{id}', 'gravar')->whereNumber('id');
        Route::post('/{id}/excluir', 'excluir')->whereNumber('id');
    });

    // UC-VLOJ-455 a 459 — funções de IA paga da loja (cada uma com a sua chave; desligada: 404) atrás do limite de IA da empresa.
    Route::controller(\App\Http\Controllers\Loja\IaController::class)->prefix('loja/ia')->group(function () {
        Route::get('/', 'index')->name('loja.ia');
        Route::get('/pecas', 'pecas');
        Route::post('/texto', 'texto')->middleware('throttle:20,1');
        Route::post('/texto/salvar', 'salvarDescricao');
        Route::post('/peca', 'peca')->middleware('throttle:20,1');
        Route::post('/compra', 'lerCompra')->middleware('throttle:20,1');
        Route::post('/compra/gravar', 'gravarCompra');
        Route::post('/resposta', 'resposta')->middleware('throttle:20,1');
    });

    // UC-VLOJ-680 a 687 — o lado da loja do autoatendimento: liberar, conferir, receber e ligar terminal (chave `autoatendimento`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\AutoatendimentoPainelController::class)->prefix('loja/autoatendimento/painel')->group(function () {
        Route::get('/', 'index')->name('loja.autoatendimento.painel');
        Route::get('/sacolas', 'sacolas');
        Route::post('/terminais', 'criar');
        Route::post('/terminais/{terminal}', 'mudar')->whereNumber('terminal');
        Route::post('/terminais/{terminal}/codigo', 'codigo')->whereNumber('terminal');
        Route::post('/terminais/{terminal}/revogar', 'revogar')->whereNumber('terminal');
        Route::post('/terminais/{terminal}/atender', 'atender')->whereNumber('terminal');
        Route::post('/retiradas/{item}', 'retirada')->whereNumber('item');
        Route::post('/pedidos/{pedido}/conferir', 'conferir')->whereNumber('pedido');
        Route::post('/pedidos/{pedido}/receber', 'receber')->whereNumber('pedido');
        Route::post('/pedidos/{pedido}/pix', 'pix')->whereNumber('pedido')->middleware('throttle:30,1');
        Route::get('/pedidos/{pedido}/situacao', 'situacao')->whereNumber('pedido');
        Route::post('/pedidos/{pedido}/cancelar', 'cancelar')->whereNumber('pedido');
    });

    // UC-VLOJ-688 a 697 — franqueados, pedido de mercadoria e royalties do mês (chave `franquia`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\FranquiasController::class)->prefix('loja/franquias')->group(function () {
        Route::get('/', 'index')->name('loja.franquias');
        Route::get('/clientes', 'clientes')->middleware('throttle:60,1');
        Route::get('/pecas', 'pecas');
        Route::post('/', 'salvar');
        Route::post('/{franqueado}', 'salvar')->whereNumber('franqueado');
        Route::get('/{franqueado}/grade/{produto}', 'grade')->whereNumber('franqueado')->whereNumber('produto');
        Route::post('/{franqueado}/relatorio', 'relatorio')->whereNumber('franqueado');
        Route::post('/{franqueado}/fechar', 'fechar')->whereNumber('franqueado');
        Route::post('/fechamentos/{fechamento}/desfazer', 'desfazer')->whereNumber('fechamento');
        Route::post('/pedidos', 'pedir');
        foreach (['aprovar', 'separar', 'concluir', 'encerrar'] as $acao) {
            Route::post('/pedidos/{pedido}/'.$acao, $acao)->whereNumber('pedido');
        }
    });

    // UC-VLOJ-698 a 706 — tendência lida das fotos que a compradora separou (chave `tendencia_por_foto`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\TendenciasController::class)->prefix('loja/tendencias')->group(function () {
        Route::get('/', 'index')->name('loja.tendencias');
        Route::post('/', 'criar');
        Route::post('/{tendencia}/fotos', 'enviar')->whereNumber('tendencia')->middleware('throttle:60,1');
        Route::post('/{tendencia}/ler', 'ler')->whereNumber('tendencia')->middleware('throttle:40,1');
        Route::post('/{tendencia}/excluir', 'excluir')->whereNumber('tendencia');
        Route::get('/fotos/{foto}', 'foto')->whereNumber('foto');
        Route::post('/fotos/{foto}/tirar', 'tirar')->whereNumber('foto');
    });

    // UC-VLOJ-460 a 465 — resumo do dia, tamanhos acabando, mais vendidas e encalhadas (cada um com a sua chave; desligada: 404).
    Route::get('/loja/resumo', \App\Http\Controllers\Loja\ResumoController::class)->name('loja.resumo');
    Route::get('/loja/mais-vendidas', \App\Http\Controllers\Loja\MaisVendidasController::class)->name('loja.mais-vendidas');

    // UC-VLOJ-466 e 467 — ajuda no atendimento: o que combina e o tamanho da cliente (cada um com a sua chave; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\AtendimentoController::class)->prefix('loja/atendimento')->group(function () {
        Route::get('/', 'index')->name('loja.atendimento');
        Route::get('/pecas', 'pecas');
        Route::get('/clientes', 'clientes');
        Route::get('/sugestao', 'sugestao');
    });

    // UC-VLOJ-470 a 473 — remarcação programada pelo giro (chave `remarcacao_programada`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\RemarcacaoProgramadaController::class)->prefix('loja/remarcacao-programada')->group(function () {
        Route::get('/', 'index')->name('loja.remarcacao-programada');
        Route::post('/', 'aprovar');
        Route::post('/faixas', 'faixas');
        Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id');
    });

    // UC-VLOJ-474 a 477 — orçamento por coleção e previsão de compra (cada um com a sua chave; desligada: 404).
    Route::get('/loja/orcamento', [\App\Http\Controllers\Loja\OrcamentoController::class, 'index'])->name('loja.orcamento');
    Route::post('/loja/orcamento', [\App\Http\Controllers\Loja\OrcamentoController::class, 'salvar']);
    Route::get('/loja/previsao', [\App\Http\Controllers\Loja\PrevisaoController::class, 'index'])->name('loja.previsao');
    Route::get('/loja/previsao/pecas', [\App\Http\Controllers\Loja\PrevisaoController::class, 'pecas']);
    Route::get('/loja/previsao/parecida', [\App\Http\Controllers\Loja\PrevisaoController::class, 'parecida']);

    // UC-VLOJ-478 a 482 — grupos de lojas com sortimento, e comparação na mesma base (cada um com a sua chave; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\GruposController::class)->prefix('loja/grupos')->group(function () {
        Route::get('/', 'index')->name('loja.grupos');
        Route::post('/', 'salvar');
        Route::get('/sugestao', 'sugestao');
        Route::post('/{id}', 'salvar')->whereNumber('id');
        Route::post('/{id}/excluir', 'excluir')->whereNumber('id');
        Route::get('/{id}/sortimento', 'sortimento')->whereNumber('id');
        Route::post('/{id}/sortimento', 'aplicar')->whereNumber('id');
    });
    Route::get('/loja/comparar', \App\Http\Controllers\Loja\CompararController::class)->name('loja.comparar');

    // UC-VLOJ-660 a 667 — nota de transferência entre CNPJs, em rascunho (chave `transferencia_com_nota`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\NotasDeTransferenciaController::class)->prefix('loja/notas-de-transferencia')->group(function () {
        Route::get('/', 'index')->name('loja.notas-de-transferencia');
        Route::post('/{id}', 'preparar')->whereNumber('id');
    });

    // UC-VLOJ-670 a 679 — quanto uma loja deve à outra e o fechamento do período (chave `acerto_entre_lojas`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\AcertoEntreLojasController::class)->prefix('loja/acerto-entre-lojas')->group(function () {
        Route::get('/', 'index')->name('loja.acerto-entre-lojas');
        Route::post('/', 'acertar');
        Route::post('/{id}/desfazer', 'desfazer')->whereNumber('id');
    });

    // UC-VLOJ-500 a 505 — pedido de atacado pela grade e preço por quantidade (chave `pedido_por_grade`; desligada: 404).
    Route::controller(\App\Http\Controllers\Loja\PedidoPorGradeController::class)->prefix('loja')->group(function () {
        Route::get('/preco-por-quantidade', 'index')->name('loja.preco-por-quantidade');
        Route::post('/preco-por-quantidade', 'salvar');
        Route::get('/pedido-por-grade/pecas', 'pecas');
        Route::get('/pedido-por-grade/{produto}', 'grade')->whereNumber('produto');
    });

    // UC-VLOJ-510 a 514 — fidelidade por nível (chave `fidelidade_por_nivel`; desligada: 404).
    Route::get('/loja/fidelidade', [\App\Http\Controllers\Loja\FidelidadeController::class, 'index'])->name('loja.fidelidade');
    Route::post('/loja/fidelidade', [\App\Http\Controllers\Loja\FidelidadeController::class, 'salvar']);

    // UC-VLOJ-520 a 526 — segmentos, campanhas e lista do dia (chave `campanhas_da_loja`; desligada: 404). Nada é enviado daqui.
    Route::controller(\App\Http\Controllers\Loja\CampanhasController::class)->prefix('loja/campanhas')->group(function () {
        Route::get('/', 'index')->name('loja.campanhas');
        Route::post('/', 'salvar');
        Route::post('/previa', 'previa');
        Route::get('/{id}', 'lista')->whereNumber('id');
        Route::post('/{id}/excluir', 'excluir')->whereNumber('id');
        Route::post('/chamei', 'chamei');
    });

    // UC-VLOJ-227 a 230 — metas do mês por vendedora e por loja (chave `metas_da_loja`; desligada: 404).
    Route::get('/loja/metas', [\App\Http\Controllers\Loja\MetasController::class, 'index'])->name('loja.metas');
    Route::post('/loja/metas', [\App\Http\Controllers\Loja\MetasController::class, 'salvar']);

    // UC-VLOJ-231 a 234 — lista da vez (chave `lista_da_vez`; desligada: 404).
    Route::get('/loja/lista-da-vez', [\App\Http\Controllers\Loja\ListaDaVezController::class, 'index'])->name('loja.lista-da-vez');
    Route::get('/loja/lista-da-vez/pecas', [\App\Http\Controllers\Loja\ListaDaVezController::class, 'pecas']);
    Route::post('/loja/lista-da-vez/{acao}', [\App\Http\Controllers\Loja\ListaDaVezController::class, 'mover'])->whereIn('acao', ['entrar', 'pausar', 'sair', 'atender', 'terminar']);

    // UC-VLOJ-400 a 449 — rede de lojas e canais de venda (cada uma com a sua chave; desligada: 404).
    Route::prefix('loja')->group(function () {
        Route::controller(\App\Http\Controllers\Loja\RecebimentoController::class)->prefix('receber-transferencias')->group(function () {
            Route::get('/', 'index')->name('loja.receber-transferencias');
            Route::post('/{id}', 'receber')->whereNumber('id');
            Route::post('/faltas/{falta}', 'decidir')->whereNumber('falta');
        });
        Route::get('/troca-de-outra-loja', [\App\Http\Controllers\Loja\TrocaDeOutraLojaController::class, 'index'])->name('loja.troca-de-outra-loja');
        Route::post('/troca-de-outra-loja', [\App\Http\Controllers\Loja\TrocaDeOutraLojaController::class, 'achar'])->middleware('throttle:20,1');
        Route::controller(\App\Http\Controllers\Loja\SeparacaoController::class)->prefix('separacao')->group(function () {
            Route::get('/', 'index')->name('loja.separacao');
            Route::get('/pecas', 'pecas');
            Route::get('/lojas/{variacao}', 'lojas')->whereNumber('variacao');
            Route::post('/reservas', 'reservar');
            Route::post('/pedidos/{venda}', 'pedido')->whereNumber('venda');
            Route::post('/{id}/{acao}', 'mover')->whereNumber('id')->whereIn('acao', ['pronta', 'nao-achei', 'entregar', 'trocar-loja', 'cancelar']);
        });
        Route::get('/fechamento', [\App\Http\Controllers\Loja\FechamentoController::class, 'index'])->name('loja.fechamento');
        Route::post('/fechamento', [\App\Http\Controllers\Loja\FechamentoController::class, 'fechar']);
        Route::get('/vendas-divididas', [\App\Http\Controllers\Loja\VendaDivididaController::class, 'index'])->name('loja.vendas-divididas');
        Route::post('/vendas-divididas/{venda}', [\App\Http\Controllers\Loja\VendaDivididaController::class, 'dividir'])->whereNumber('venda');
        Route::get('/fora-do-padrao', [\App\Http\Controllers\Loja\ForaDoPadraoController::class, 'index'])->name('loja.fora-do-padrao');
        Route::get('/fora-do-padrao/vendas', [\App\Http\Controllers\Loja\ForaDoPadraoController::class, 'vendas']);
        Route::controller(\App\Http\Controllers\Loja\CanaisController::class)->prefix('canais')->group(function () {
            Route::get('/', 'index')->name('loja.canais');
            Route::post('/anuncios', 'ligarAnuncio');
            Route::post('/anuncios/{id}/enviar', 'enviar')->whereNumber('id')->middleware('throttle:30,1');
            Route::post('/anuncios/{id}/desligar', 'desligarAnuncio')->whereNumber('id');
            Route::post('/{canal}', 'salvar')->whereIn('canal', ['woocommerce', 'mercado_livre']);
        });
        Route::controller(\App\Http\Controllers\Loja\DevolucaoPeloCorreioController::class)->prefix('devolucao-pelo-correio')->group(function () {
            Route::get('/', 'index')->name('loja.devolucao-pelo-correio');
            Route::post('/achar', 'achar')->middleware('throttle:60,1');
            Route::post('/', 'autorizar');
            Route::post('/{id}/{acao}', 'mover')->whereNumber('id')->whereIn('acao', ['postada', 'receber', 'cancelar', 'reembolsada']);
        });
        Route::controller(\App\Http\Controllers\Loja\SalaoController::class)->prefix('salao')->group(function () {
            Route::get('/', 'index')->name('loja.salao');
            Route::post('/{variacao}/levar', 'levar')->whereNumber('variacao');
            Route::post('/{variacao}/contar', 'contar')->whereNumber('variacao');
        });
        // UC-VLOJ-562 a 565 — conferir o repasse do marketplace pelo extrato (chave `repasse_do_marketplace`; desligada: 404).
        Route::controller(\App\Http\Controllers\Loja\RepassesController::class)->prefix('repasses')->group(function () {
            Route::get('/', 'index')->name('loja.repasses');
            Route::post('/ler', 'ler')->middleware('throttle:30,1');
            Route::post('/importar', 'importar')->middleware('throttle:30,1');
            Route::post('/combinado', 'combinar');
            Route::post('/importacoes/{importacao}/desfazer', 'desfazer')->whereNumber('importacao');
        });
        // UC-VLOJ-569 a 571 — pessoas por hora e conversão (chave `entradas_na_loja`; desligada: 404). O contador manda pela API do Connector.
        Route::get('/entradas', [\App\Http\Controllers\Loja\EntradasController::class, 'index'])->name('loja.entradas');
        Route::post('/entradas', [\App\Http\Controllers\Loja\EntradasController::class, 'gravar']);
        Route::post('/entradas/importar', [\App\Http\Controllers\Loja\EntradasController::class, 'importar'])->middleware('throttle:30,1');
        // UC-VLOJ-572 a 576 — ordem com a grade inteira, tecido na facção, retorno e mão de obra (chave `faccao`; desligada: 404).
        Route::controller(\App\Http\Controllers\Loja\FaccaoController::class)->prefix('faccao')->group(function () {
            Route::get('/', 'index')->name('loja.faccao');
            Route::get('/pecas', 'pecas');
            Route::get('/grade/{produto}', 'grade')->whereNumber('produto');
            Route::post('/', 'criar');
            Route::post('/{ordem}/enviar', 'enviar')->whereNumber('ordem');
            Route::post('/{ordem}/retorno', 'retorno')->whereNumber('ordem');
            Route::post('/{ordem}/cancelar', 'cancelar')->whereNumber('ordem');
        });
        // UC-VLOJ-579 a 581 — arrumar a foto da peça no navegador, sem serviço de fora (chave `foto_da_peca`; desligada: 404).
        Route::controller(\App\Http\Controllers\Loja\FotoDaPecaController::class)->prefix('foto-da-peca')->group(function () {
            Route::get('/', 'index')->name('loja.foto-da-peca');
            Route::get('/pecas', 'pecas');
            Route::post('/{produto}', 'trocar')->whereNumber('produto')->middleware('throttle:30,1');
            Route::post('/{produto}/voltar', 'voltar')->whereNumber('produto');
        });
        // fim: rede de lojas
    });

    // Ocorrências de devolução de venda (ADR 0465, onda 1, passo 3): lista com abas por estado,
    // registro com saldo por linha, rascunho no servidor, motivo e depósito por item, e a
    // configuração "motivo → depósito". Permissão checada no controller (access_sell_return /
    // access_own_sell_return; a configuração exige também business_settings.access).
    Route::prefix('vendas/devolucoes')->name('vendas.devolucoes.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DevolucaoVendaController::class, 'index'])->name('index');
        Route::get('/configuracao', [\App\Http\Controllers\DevolucaoDestinoController::class, 'edit'])->name('configuracao');
        Route::put('/configuracao', [\App\Http\Controllers\DevolucaoDestinoController::class, 'update'])->name('configuracao.salvar');
        // Onda 5 · RMA: envio ao fabricante (um RMA por fornecedor, itens das ocorrências efetivadas).
        Route::get('/rma', [\App\Http\Controllers\DevolucaoRmaController::class, 'index'])->name('rma.index');
        Route::post('/rma', [\App\Http\Controllers\DevolucaoRmaController::class, 'abrir'])->name('rma.abrir');
        Route::post('/rma/{rma}/enviar', [\App\Http\Controllers\DevolucaoRmaController::class, 'enviar'])->whereNumber('rma')->name('rma.enviar');
        Route::post('/rma/{rma}/resolver', [\App\Http\Controllers\DevolucaoRmaController::class, 'resolver'])->whereNumber('rma')->name('rma.resolver');
        Route::post('/rma/{rma}/cancelar', [\App\Http\Controllers\DevolucaoRmaController::class, 'cancelar'])->whereNumber('rma')->name('rma.cancelar');
        // Relatório por causa (setor responsável), só leitura: período × causa, ocorrências e valor.
        Route::get('/por-causa', [\App\Http\Controllers\DevolucaoPorCausaController::class, 'index'])->name('por_causa');
        Route::get('/venda/{venda}', [\App\Http\Controllers\DevolucaoVendaController::class, 'registrar'])->whereNumber('venda')->name('registrar');
        Route::get('/venda/{venda}/pecas', [\App\Http\Controllers\DevolucaoVendaController::class, 'pecas'])->whereNumber('venda')->name('pecas');
        Route::post('/venda/{venda}/rascunho', [\App\Http\Controllers\DevolucaoVendaController::class, 'salvarRascunho'])->whereNumber('venda')->name('rascunho');
        Route::post('/venda/{venda}/concluir', [\App\Http\Controllers\DevolucaoVendaController::class, 'concluir'])->whereNumber('venda')->middleware('um.por.vez:json')->name('concluir');
        // Passo 4: prévia financeira do registro e vale-troca pela gaveta (vinham das telas antigas).
        Route::post('/venda/{venda}/previa', [\App\Http\Controllers\DevolucaoVendaController::class, 'previa'])->whereNumber('venda')->name('previa');
        Route::post('/{ocorrencia}/vale-troca', [\App\Http\Controllers\DevolucaoVendaController::class, 'valeTroca'])->whereNumber('ocorrencia')->name('vale_troca');
        // Onda 3 · financeiro da devolução: reembolso ao cliente (aposenta o modal antigo) e boleto da parcela abatida.
        Route::post('/{ocorrencia}/reembolso', [\App\Http\Controllers\DevolucaoVendaController::class, 'reembolso'])->whereNumber('ocorrencia')->name('reembolso');
        Route::post('/{ocorrencia}/boleto/{titulo}', [\App\Http\Controllers\DevolucaoVendaController::class, 'reemitirBoleto'])->whereNumber('ocorrencia')->whereNumber('titulo')->middleware('throttle:10,1')->name('boleto.reemitir');
        Route::post('/{ocorrencia}/confirmar', [\App\Http\Controllers\DevolucaoVendaController::class, 'confirmar'])->whereNumber('ocorrencia')->name('confirmar');
        Route::post('/{ocorrencia}/receber', [\App\Http\Controllers\DevolucaoVendaController::class, 'receber'])->whereNumber('ocorrencia')->name('receber');
        Route::post('/{ocorrencia}/cancelar', [\App\Http\Controllers\DevolucaoVendaController::class, 'cancelar'])->whereNumber('ocorrencia')->name('cancelar');
        // Onda 5: aprovação por valor (alçada) do rascunho acima do limite da empresa.
        Route::post('/{ocorrencia}/aprovar', [\App\Http\Controllers\DevolucaoVendaController::class, 'aprovar'])->whereNumber('ocorrencia')->name('aprovar');
        Route::delete('/{ocorrencia}', [\App\Http\Controllers\DevolucaoVendaController::class, 'excluir'])->whereNumber('ocorrencia')->name('excluir');
        // Onda 2: NF-e de devolução por ocorrência (prévia e emissão). Atrás de
        // nfebrasil.devolucao_pela_venda (desligada: 404) e da permissão fiscal.nfe.acoes.
        Route::get('/{ocorrencia}/nfe/previa', [\App\Http\Controllers\DevolucaoVendaController::class, 'previaNfe'])->whereNumber('ocorrencia')->middleware('throttle:30,1')->name('nfe.previa');
        Route::post('/{ocorrencia}/nfe', [\App\Http\Controllers\DevolucaoVendaController::class, 'emitirNfe'])->whereNumber('ocorrencia')->middleware('throttle:30,1')->name('nfe.emitir');
        // Onda 4: documentos que ficaram pendentes depois da conclusão (Nota de Crédito do "Abater",
        // OS de retrabalho e venda em rascunho do "Refazer"). Idempotente: só cria o que falta.
        Route::post('/{ocorrencia}/documentos', [\App\Http\Controllers\DevolucaoVendaController::class, 'documentos'])->whereNumber('ocorrencia')->middleware('throttle:30,1')->name('documentos');
    });

    // Onda 8 do roteiro Devolução V3.2 (Vendas › consignação): remessa ao revendedor e acerto.
    // Atrás de sells.consignacao (VENDAS_CONSIGNACAO, desligada: 404). Permissões no controller
    // (sell.view / sell.create / sell.delete).
    Route::prefix('vendas/consignacoes')->name('vendas.consignacoes.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ConsignacaoController::class, 'index'])->name('index');
        Route::get('/produtos', [\App\Http\Controllers\ConsignacaoController::class, 'produtos'])->middleware('throttle:60,1')->name('produtos');
        Route::get('/revendedores', [\App\Http\Controllers\ConsignacaoController::class, 'revendedores'])->middleware('throttle:60,1')->name('revendedores');
        Route::post('/', [\App\Http\Controllers\ConsignacaoController::class, 'store'])->name('store');
        Route::post('/{remessa}/cancelar', [\App\Http\Controllers\ConsignacaoController::class, 'cancelarRemessa'])->whereNumber('remessa')->name('cancelar');
        Route::get('/{remessa}/acerto', [\App\Http\Controllers\ConsignacaoController::class, 'acerto'])->whereNumber('remessa')->name('acerto');
        Route::post('/{remessa}/acerto', [\App\Http\Controllers\ConsignacaoController::class, 'fecharAcerto'])->whereNumber('remessa')->name('acerto.fechar');
        Route::post('/acertos/{ocorrencia}/cancelar', [\App\Http\Controllers\ConsignacaoController::class, 'cancelarAcerto'])->whereNumber('ocorrencia')->name('acerto.cancelar');
    });

    // Condicional da loja (UC-VLOJ-100 a 115): o tipo condicional da mesma remessa. Chave da empresa `condicional`
    // (RegrasDaLoja), desligada: 404. As permissões são as da consignação.
    Route::prefix('vendas/condicionais')->name('vendas.condicionais.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CondicionalController::class, 'index'])->name('index');
        Route::get('/produtos', [\App\Http\Controllers\CondicionalController::class, 'produtos'])->middleware('throttle:60,1')->name('produtos');
        Route::get('/clientes', [\App\Http\Controllers\CondicionalController::class, 'revendedores'])->middleware('throttle:60,1')->name('clientes');
        Route::post('/', [\App\Http\Controllers\CondicionalController::class, 'store'])->name('store');
        Route::get('/{remessa}/comprovante', [\App\Http\Controllers\CondicionalController::class, 'comprovante'])->whereNumber('remessa')->name('comprovante');
        Route::post('/{remessa}/nota', [\App\Http\Controllers\CondicionalController::class, 'nota'])->whereNumber('remessa')->name('nota'); // UC-VLOJ-655 (chave `nota_da_condicional`)
        Route::post('/{remessa}/cancelar', [\App\Http\Controllers\CondicionalController::class, 'cancelarRemessa'])->whereNumber('remessa')->name('cancelar');
        Route::get('/{remessa}/acerto', [\App\Http\Controllers\CondicionalController::class, 'acerto'])->whereNumber('remessa')->name('acerto');
        Route::post('/{remessa}/acerto', [\App\Http\Controllers\CondicionalController::class, 'fecharAcerto'])->whereNumber('remessa')->name('acerto.fechar');
        Route::post('/acertos/{ocorrencia}/cancelar', [\App\Http\Controllers\CondicionalController::class, 'cancelarAcerto'])->whereNumber('ocorrencia')->name('acerto.cancelar');
    });

    // Reserva com sinal e pedido de WhatsApp/Instagram (UC-VLOJ-350 a 357). Chaves `reserva_com_sinal` e `pedido_online`; as duas desligadas: 404.
    Route::prefix('loja/pedidos')->name('loja.pedidos.')->controller(\App\Http\Controllers\Loja\PedidosDaLojaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/produtos', 'produtos')->middleware('throttle:60,1')->name('produtos');
        Route::get('/clientes', 'revendedores')->middleware('throttle:60,1')->name('clientes');
        Route::post('/', 'store')->name('store');
        Route::post('/ler-mensagem', 'lerMensagem')->middleware('throttle:60,1')->name('ler');
        Route::get('/links', 'links')->name('links');
        Route::post('/links/{vendedora}', 'gerarLink')->whereNumber('vendedora')->name('links.gerar');
        Route::post('/links/{vendedora}/desligar', 'desligarLink')->whereNumber('vendedora')->name('links.desligar');
        Route::get('/{remessa}/comprovante', 'comprovante')->whereNumber('remessa')->name('comprovante');
        foreach (['separar', 'concluir', 'entregue', 'desfazer', 'cancelar', 'sinal'] as $acao) {
            Route::post('/{remessa}/'.$acao, $acao)->whereNumber('remessa')->name($acao);
        }
    });

    // Vender sem internet (UC-VLOJ-368 a 371). Chave `venda_sem_internet`, desligada: 404.
    Route::get('/loja/venda-sem-internet', \App\Http\Controllers\Loja\VendaSemInternetController::class)->name('loja.venda-sem-internet');

    // Frente de caixa (US-SELL-090). Chave `frente_de_caixa`, desligada: 404. A venda continua em POST /pos.
    Route::prefix('loja/frente-de-caixa')->name('loja.frente-de-caixa.')->controller(\App\Http\Controllers\Loja\FrenteDeCaixaController::class)->group(function () {
        Route::get('/produtos', 'produtos')->name('produtos');
        Route::get('/turno', 'turno')->name('turno');
        Route::get('/recentes', 'recentes')->name('recentes');
        Route::get('/clientes/{id}', 'cliente')->whereNumber('id')->name('cliente');
        Route::get('/suspensas', 'suspensas')->name('suspensas');
        Route::post('/suspensas', 'suspender')->name('suspender');
        Route::post('/suspensas/{id}/retomar', 'retomar')->whereNumber('id')->name('retomar');
    });

    // Pix do caixa com confirmação do banco (UC-VLOJ-372 a 375). Chave `pix_confirmado_no_caixa`, desligada: 404.
    Route::prefix('loja/pix-no-caixa')->name('loja.pix-no-caixa.')->controller(\App\Http\Controllers\Loja\PixNoCaixaController::class)->group(function () {
        Route::post('/', 'cobrar')->middleware('throttle:30,1')->name('cobrar');
        Route::get('/sobras', 'sobras')->name('sobras');
        Route::get('/{id}', 'situacao')->whereNumber('id')->name('situacao');
        Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id')->name('cancelar');
    });

    // Compra da funcionária (UC-VLOJ-363 a 367). Chave `compra_da_funcionaria`, desligada: 404.
    Route::prefix('loja/compra-da-funcionaria')->name('loja.compra-da-funcionaria.')->controller(\App\Http\Controllers\Loja\CompraDaFuncionariaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/clientes', 'clientes')->middleware('throttle:60,1')->name('clientes');
        Route::get('/pecas', 'pecas')->middleware('throttle:60,1')->name('pecas');
        Route::post('/regras', 'definir')->name('regras');
        Route::post('/', 'comprar')->name('comprar');
    });

    // Ajuste e bainha (UC-VLOJ-358 a 362). Chave `ajuste_de_peca`, desligada: 404.
    Route::prefix('loja/ajustes')->name('loja.ajustes.')->controller(\App\Http\Controllers\Loja\AjustesController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'mandar')->name('mandar');
        Route::post('/{id}/situacao', 'situacao')->whereNumber('id')->name('situacao');
        Route::post('/{id}/entregar', 'entregar')->whereNumber('id')->name('entregar');
        Route::get('/{id}/papel', 'papel')->whereNumber('id')->name('papel');
    });

    // Contagem de estoque (UC-VLOJ-116 a 129). Chave da empresa `contagem_de_estoque`, desligada: 404. Permissões:
    // estoque.contar e estoque.aprovar_contagem.
    Route::prefix('estoque/contagens')->name('estoque.contagens.')->controller(\App\Http\Controllers\ContagemDeEstoqueController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{contagem}', 'show')->whereNumber('contagem')->name('show');
        Route::post('/{contagem}/leituras', 'ler')->whereNumber('contagem')->name('ler');
        Route::post('/{contagem}/rfid', 'lerRfid')->whereNumber('contagem')->middleware('throttle:60,1')->name('rfid');
        Route::post('/{contagem}/rfid/ligar', 'ligarRfid')->whereNumber('contagem')->middleware('throttle:60,1')->name('rfid.ligar');
        Route::put('/{contagem}/itens/{variacao}', 'corrigir')->whereNumber('contagem')->whereNumber('variacao')->name('corrigir');
        Route::delete('/{contagem}/itens/{variacao}', 'recontar')->whereNumber('contagem')->whereNumber('variacao')->name('recontar');
        Route::post('/{contagem}/zerar-faltantes', 'zerarFaltantes')->whereNumber('contagem')->name('zerar');
        Route::post('/{contagem}/fechar', 'fechar')->whereNumber('contagem')->name('fechar');
        Route::post('/{contagem}/reabrir', 'reabrir')->whereNumber('contagem')->name('reabrir');
        Route::post('/{contagem}/cancelar', 'cancelar')->whereNumber('contagem')->name('cancelar');
        Route::post('/{contagem}/aprovar', 'aprovar')->whereNumber('contagem')->name('aprovar');
    });

    //Backup
    Route::get('backup/download/{file_name}', [BackUpController::class, 'download']);
    Route::delete('backup/{file_name}', [BackUpController::class, 'delete'])->name('backup.destroy');
    Route::resource('backup', BackUpController::class)->only('index', 'store');

    Route::get('selling-price-group/activate-deactivate/{id}', [SellingPriceGroupController::class, 'activateDeactivate']);
    Route::get('update-product-price', [SellingPriceGroupController::class, 'updateProductPrice'])->name('update-product-price');
    Route::get('export-product-price', [SellingPriceGroupController::class, 'export']);
    Route::post('import-product-price', [SellingPriceGroupController::class, 'import']);

    Route::resource('selling-price-group', SellingPriceGroupController::class);

    // P6 — "Enviar teste pra mim". O destino é SEMPRE o e-mail do usuário logado; a rota
    // não aceita destinatário do request (seria relay aberto). throttle:6,1 limita a 6 por
    // minuto por usuário, que é folgado pra conferir um texto e apertado pra abuso.
    Route::post('notification-templates/test', [NotificationTemplateController::class, 'test'])
        ->middleware('throttle:6,1')
        ->name('notification-templates.test');
    // UC-NOT-09 — prévia do e-mail passa pelo MESMO HtmlSanitizer do envio. Não grava nada;
    // o throttle cobre a digitação (o front espera o usuário parar antes de pedir).
    Route::post('notification-templates/previa', [NotificationTemplateController::class, 'previa'])
        ->middleware('throttle:120,1')
        ->name('notification-templates.previa');
    Route::resource('notification-templates', NotificationTemplateController::class)->only(['index', 'store']);
    Route::get('notification/get-template/{transaction_id}/{template_for}', [NotificationController::class, 'getTemplate']);
    Route::post('notification/send', [NotificationController::class, 'send']);

    // Onda 5 do roteiro Devolução V3.2 (Compras › Devoluções): devolução ao fornecedor no React,
    // várias parciais por compra (DC-0001) e a NF-e do fornecedor ligada à compra. Antes do
    // Route::resource, para `nova`, `compra`, `notas` e `ocorrencia` não caírem no show.
    // Nome fora de `compras.*`: essas rotas são do /purchase-return do núcleo, não do pacote Compras
    // (ComprasPacoteGateTest exige o gate do pacote em toda rota `compras.*`).
    Route::prefix('purchase-return')->name('purchase-return.dc.')->group(function () {
        Route::get('/nova', [\App\Http\Controllers\DevolucaoCompraController::class, 'nova'])->name('nova');
        Route::get('/notas', [\App\Http\Controllers\DevolucaoCompraController::class, 'buscarNotas'])->middleware('throttle:60,1')->name('notas');
        Route::post('/notas/xml', [\App\Http\Controllers\DevolucaoCompraController::class, 'lerXml'])->middleware('throttle:20,1')->name('notas.xml');
        Route::get('/compra/{compra}', [\App\Http\Controllers\DevolucaoCompraController::class, 'registrar'])->whereNumber('compra')->name('registrar');
        Route::post('/compra/{compra}/rascunho', [\App\Http\Controllers\DevolucaoCompraController::class, 'salvarRascunho'])->whereNumber('compra')->name('rascunho');
        Route::post('/compra/{compra}/concluir', [\App\Http\Controllers\DevolucaoCompraController::class, 'concluir'])->whereNumber('compra')->middleware('um.por.vez:json')->name('concluir');
        Route::post('/compra/{compra}/previa', [\App\Http\Controllers\DevolucaoCompraController::class, 'previa'])->whereNumber('compra')->name('previa');
        Route::post('/compra/{compra}/nota', [\App\Http\Controllers\DevolucaoCompraController::class, 'vincularNota'])->whereNumber('compra')->name('nota');
        Route::post('/ocorrencia/{ocorrencia}/cancelar', [\App\Http\Controllers\DevolucaoCompraController::class, 'cancelar'])->whereNumber('ocorrencia')->name('cancelar');
        Route::delete('/ocorrencia/{ocorrencia}', [\App\Http\Controllers\DevolucaoCompraController::class, 'excluir'])->whereNumber('ocorrencia')->name('excluir');
        // Onda 7: saída registrada à mão (nota emitida fora daqui, ou sem nota). Chave desligada = 404.
        Route::post('/ocorrencia/{ocorrencia}/saida', [\App\Http\Controllers\DevolucaoCompraController::class, 'registrarSaida'])->whereNumber('ocorrencia')->middleware('throttle:20,1')->name('saida');
        // Onda 6: NF-e de devolução de compra (flag NFEBRASIL_DEVOLUCAO_COMPRA; desligada = 404).
        Route::post('/compra/{compra}/xml', [\App\Http\Controllers\DevolucaoCompraController::class, 'guardarXml'])->whereNumber('compra')->middleware('throttle:20,1')->name('xml');
        Route::post('/ocorrencia/{ocorrencia}/fiscal', [\App\Http\Controllers\DevolucaoCompraController::class, 'parametrosNfe'])->whereNumber('ocorrencia')->name('fiscal');
        Route::get('/ocorrencia/{ocorrencia}/nfe/previa', [\App\Http\Controllers\DevolucaoCompraController::class, 'previaNfe'])->whereNumber('ocorrencia')->middleware('throttle:60,1')->name('nfe.previa');
        Route::post('/ocorrencia/{ocorrencia}/nfe', [\App\Http\Controllers\DevolucaoCompraController::class, 'emitirNfe'])->whereNumber('ocorrencia')->middleware('throttle:10,1')->name('nfe');
        Route::post('/ocorrencia/{ocorrencia}/nfe/cancelar', [\App\Http\Controllers\DevolucaoCompraController::class, 'cancelarNfe'])->whereNumber('ocorrencia')->middleware('throttle:10,1')->name('nfe.cancelar');
    });
    Route::post('/purchase-return/update', [CombinedPurchaseReturnController::class, 'update'])->middleware(['um.por.vez', 'periodo.fechado']);
    Route::get('/purchase-return/edit/{id}', [CombinedPurchaseReturnController::class, 'edit']);
    Route::post('/purchase-return/save', [CombinedPurchaseReturnController::class, 'save'])->middleware('periodo.fechado');
    Route::post('/purchase-return/get_product_row', [CombinedPurchaseReturnController::class, 'getProductRow']);
    Route::get('/purchase-return/create', [CombinedPurchaseReturnController::class, 'create']);
    Route::get('/purchase-return/add/{id}', [PurchaseReturnController::class, 'add']);
    Route::resource('/purchase-return', PurchaseReturnController::class)->except('create')->middlewareFor('store', 'um.por.vez')->middlewareFor(['update', 'destroy'], ['um.por.vez', 'periodo.fechado']);

    Route::get('/discount/activate/{id}', [DiscountController::class, 'activate']);
    Route::post('/discount/mass-deactivate', [DiscountController::class, 'massDeactivate']);
    Route::resource('discount', DiscountController::class);
    // Sistema › Fluxos e regras (ADR 0435): modelos de fluxo por porte × atividade.
    // O controller checa fluxos.ver; aplicar modelo e mudar regra exigem fluxos.configurar.
    Route::get('/fluxos', [\App\Http\Controllers\FluxosController::class, 'index'])->name('fluxos.index');
    Route::post('/fluxos/modelo', [\App\Http\Controllers\FluxosController::class, 'aplicar'])->name('fluxos.modelo.aplicar');
    Route::patch('/fluxos/regra', [\App\Http\Controllers\FluxosController::class, 'regra'])->name('fluxos.regra');
    Route::patch('/fluxos/compra', [\App\Http\Controllers\FluxosController::class, 'compra'])->name('fluxos.compra');
    Route::patch('/fluxos/margem', [\App\Http\Controllers\FluxosController::class, 'margem'])->name('fluxos.margem');
    Route::patch('/fluxos/sinal', [\App\Http\Controllers\FluxosController::class, 'sinal'])->name('fluxos.sinal');
    Route::patch('/fluxos/reserva', [\App\Http\Controllers\FluxosController::class, 'reserva'])->name('fluxos.reserva');
    Route::patch('/fluxos/aguarda-material', [\App\Http\Controllers\FluxosController::class, 'aguardaMaterial'])->name('fluxos.aguarda_material');
    Route::patch('/fluxos/requisicao-estoque-minimo', [\App\Http\Controllers\FluxosController::class, 'requisicaoEstoqueMinimo'])->name('fluxos.requisicao_estoque_minimo');
    Route::post('/fluxos/assistente', [\App\Http\Controllers\FluxosController::class, 'assistente'])->middleware('throttle:20,1')->name('fluxos.assistente');

    Route::prefix('account')->group(function () {
        Route::resource('/account', AccountController::class);
        Route::get('/fund-transfer/{id}', [AccountController::class, 'getFundTransfer']);
        Route::post('/fund-transfer', [AccountController::class, 'postFundTransfer']);
        Route::get('/deposit/{id}', [AccountController::class, 'getDeposit']);
        Route::post('/deposit', [AccountController::class, 'postDeposit']);
        Route::get('/close/{id}', [AccountController::class, 'close']);
        Route::get('/activate/{id}', [AccountController::class, 'activate']);
        Route::get('/delete-account-transaction/{id}', [AccountController::class, 'destroyAccountTransaction']);
        Route::get('/edit-account-transaction/{id}', [AccountController::class, 'editAccountTransaction']);
        Route::post('/update-account-transaction/{id}', [AccountController::class, 'updateAccountTransaction']);
        Route::get('/get-account-balance/{id}', [AccountController::class, 'getAccountBalance']);
        Route::get('/balance-sheet', [AccountReportsController::class, 'balanceSheet']);
        Route::get('/trial-balance', [AccountReportsController::class, 'trialBalance']);
        Route::get('/payment-account-report', [AccountReportsController::class, 'paymentAccountReport']);
        Route::get('/link-account/{id}', [AccountReportsController::class, 'getLinkAccount']);
        Route::post('/link-account', [AccountReportsController::class, 'postLinkAccount']);
        Route::get('/cash-flow', [AccountController::class, 'cashFlow']);
    });

    Route::resource('account-types', AccountTypeController::class);

    // Restaurante: as telas (cozinha, pedidos, mesas, modificadores e reservas) moram no
    // Modules/Restaurante atrás do pacote restaurante_module, com as mesmas URLs (ADR 0503).
    // Ficam aqui só os endpoints que o PDV e o cadastro de produto usam.
    Route::prefix('modules')->group(function () {
        //Map modifier to products
        Route::get('/product-modifiers/{id}/edit', [Restaurant\ProductModifierSetController::class, 'edit']);
        Route::post('/product-modifiers/{id}/update', [Restaurant\ProductModifierSetController::class, 'update']);
        Route::get('/product-modifiers/product-row/{product_id}', [Restaurant\ProductModifierSetController::class, 'product_row']);

        Route::get('/add-selected-modifiers', [Restaurant\ProductModifierSetController::class, 'add_selected_modifiers']);

        Route::get('/data/get-pos-details', [Restaurant\DataController::class, 'getPosDetails']);
        Route::get('/data/check-staff-pin', [Restaurant\DataController::class, 'checkStaffPin']);
    });

    Route::resource('types-of-service', TypesOfServiceController::class);
    Route::get('sells/edit-shipping/{id}', [SellController::class, 'editShipping']);
    Route::put('sells/update-shipping/{id}', [SellController::class, 'updateShipping']);
    Route::get('shipments', [SellController::class, 'shipments']);
    Route::get('shipments/clientes', [SellController::class, 'shipmentsClientes']);

    Route::post('upload-module', [Install\ModulesController::class, 'uploadModule']);
    // /manage-modules: só o GET, que redireciona para /modulos (playbook modulos/04).
    // Fica porque os InstallController de módulo voltam para cá por action(...@index).
    Route::get('manage-modules', [Install\ModulesController::class, 'index']);
    Route::get('regenerate', [Install\ModulesController::class, 'regenerate']);

    Route::resource('warranties', WarrantyController::class);

    Route::resource('dashboard-configurator', DashboardConfiguratorController::class)
    ->only(['edit', 'update']);

    Route::get('view-media/{model_id}', [SellController::class, 'viewMedia']);

    //common controller for document & note
    Route::get('get-document-note-page', [DocumentAndNoteController::class, 'getDocAndNoteIndexPage']);
    Route::post('post-document-upload', [DocumentAndNoteController::class, 'postMedia']);
    Route::resource('note-documents', DocumentAndNoteController::class);
    // Onda E parte 3: os cartões "cobrar o fornecedor" dos pedidos atrasados. Antes do resource (show).
    Route::get('purchase-order/cartoes-do-gerente', [\App\Http\Controllers\Purchase\CartoesDoGerenteDasComprasController::class, 'pedidos'])
        ->name('purchase-order.cartoes-do-gerente');
    Route::resource('purchase-order', PurchaseOrderController::class)->middlewareFor('store', ['envio.unico', 'um.por.vez:purchase_requisition_ids,suprimentos'])->middlewareFor('update', 'um.por.vez:suprimentos')->middlewareFor('destroy', 'um.por.vez')->middlewareFor('index', 'filtro.simples');
    Route::post('purchase-order/{id}/encerrar', [\App\Http\Controllers\Purchase\EncerrarPedidoController::class, 'encerrar'])->whereNumber('id')->name('purchase-order.encerrar');
    Route::post('purchase-order/{id}/reabrir', [\App\Http\Controllers\Purchase\EncerrarPedidoController::class, 'reabrir'])->whereNumber('id')->name('purchase-order.reabrir');
    Route::get('get-purchase-orders/{contact_id}', [PurchaseOrderController::class, 'getPurchaseOrders']);
    Route::get('get-purchase-order-lines/{purchase_order_id}', [PurchaseController::class, 'getPurchaseOrderLines']);
    Route::get('edit-purchase-orders/{id}/status', [PurchaseOrderController::class, 'getEditPurchaseOrderStatus']);
    Route::put('update-purchase-orders/{id}/status', [PurchaseOrderController::class, 'postEditPurchaseOrderStatus']);
    Route::resource('sales-order', SalesOrderController::class)->only(['index']);
    Route::get('get-sales-orders/{customer_id}', [SalesOrderController::class, 'getSalesOrders']);
    Route::get('get-sales-order-lines', [SellPosController::class, 'getSalesOrderLines']);
    Route::get('edit-sales-orders/{id}/status', [SalesOrderController::class, 'getEditSalesOrderStatus']);
    Route::put('update-sales-orders/{id}/status', [SalesOrderController::class, 'postEditSalesOrderStatus']);
    Route::get('reports/activity-log', [ReportController::class, 'activityLog']);
    Route::get('user-location/{latlng}', [HomeController::class, 'getUserLocation']);
});

// Route::middleware(['EcomApi'])->prefix('api/ecom')->group(function () {
//     Route::get('products/{id?}', [ProductController::class, 'getProductsApi']);
//     Route::get('categories', [CategoryController::class, 'getCategoriesApi']);
//     Route::get('brands', [BrandController::class, 'getBrandsApi']);
//     Route::post('customers', [ContactController::class, 'postCustomersApi']);
//     Route::get('settings', [BusinessController::class, 'getEcomSettings']);
//     Route::get('variations', [ProductController::class, 'getVariationsApi']);
//     Route::post('orders', [SellPosController::class, 'placeOrdersApi']);
// });

//common route
Route::middleware(['auth'])->group(function () {
    Route::get('/logout', [App\Http\Controllers\Auth\LoginController::class, 'logout']);

    // Preferências de UI do usuário (tema, sidebar colapsado). Qualquer request
    // autenticada pode atualizar — não depende de SetSessionData/business_id.
    Route::post('/user/preferences/theme',
        [\App\Http\Controllers\UserPreferencesController::class, 'updateTheme']
    )->name('user.preferences.theme');
    Route::post('/user/preferences/presence',
        [\App\Http\Controllers\UserPreferencesController::class, 'updatePresence']
    )->name('user.preferences.presence');
    Route::post('/user/preferences/sidebar',
        [\App\Http\Controllers\UserPreferencesController::class, 'updateSidebarCollapsed']
    )->name('user.preferences.sidebar');

    // SÓ NÍVEL INTERNO: o DocumentacaoController recusa (403) quem não tem `documentacao.interno.ver`,
    // em todas as rotas dele. `casos-por-tela` tem permissão própria.
    //
    // Documentação do sistema: a capa (/documentacao) migrou pra Inertia e mora no grupo de
    // stack completo logo abaixo deste. As rotas daqui também são Inertia (US-DOC-001) e levam o
    // stack de sessão na própria declaração, para não sair da ordem em relação ao {slug}.

    // Busca no acervo — usa o FULLTEXT que JÁ existe em `mcp_memory_documents`
    // (índice `mcp_md_fulltext_idx`), a tabela sincronizada do git por webhook.
    // Nenhum índice novo foi criado pra esta página.
    //
    // Inertia desde a US-DOC-001 (onda 4): stack de sessão NA ROTA, mesmo padrão de /programa.
    Route::get('/documentacao/buscar',
        [\App\Http\Controllers\DocumentacaoController::class, 'buscar']
    )->middleware(['setData', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
        ->name('documentacao.buscar');

    // Programa de documentação (Trilha D) — vista estruturada do PLANO-MESTRE.
    // Mesma razão de ordem que /buscar abaixo: precisa vir ANTES de /{slug}, senão
    // "programa" casaria como nome de documento e daria 404.
    //
    // Inertia desde a US-DOC-002: o stack de sessão vai NA ROTA, não num grupo novo, porque
    // mudar a rota de grupo a declararia depois do {slug} e ela viraria 404 de documento.
    // Mesmo stack da capa (/documentacao) — o AppShellV2 lê menu e cockpit da sessão.
    Route::get('/documentacao/programa',
        [\App\Http\Controllers\DocumentacaoController::class, 'programa']
    )->middleware(['setData', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
        ->name('documentacao.programa');

    // Casos de uso do catálogo de fluxos (UC-FLX-NN), derivados de CasosDoPrototipo em runtime.
    // Antes de /{slug} pelo mesmo motivo de /programa.
    Route::get('/documentacao/casos-de-uso',
        [\App\Http\Controllers\DocumentacaoController::class, 'casos']
    )->middleware(['setData', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
        ->name('documentacao.casos');

    // Casos de uso por tela: pedidos de clientes e contrato de cada tela, lidos dos *.casos.md
    // a cada acesso. Antes de /{slug} pelo mesmo motivo de /programa. Acesso da equipe da
    // plataforma (CasosPorTelaController::pode), não do dono de cada empresa.
    Route::get('/documentacao/casos-por-tela',
        [\App\Http\Controllers\CasosPorTelaController::class, 'index']
    )->middleware(['setData', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
        ->name('documentacao.casos-por-tela');
    Route::post('/documentacao/casos-por-tela/conferencia/{pedido}',
        [\App\Http\Controllers\CasosPorTelaController::class, 'conferir']
    )->where('pedido', 'P-[0-9]{3}')->name('documentacao.casos-por-tela.conferir');
    Route::post('/documentacao/casos-por-tela/decisao/{decisao}',
        [\App\Http\Controllers\CasosPorTelaController::class, 'responder']
    )->where('decisao', 'D-[0-9]{2}')->name('documentacao.casos-por-tela.responder');

    // Documento do acervo. Declarada DEPOIS de /buscar e /programa — sem essa ordem,
    // ambas casariam aqui primeiro e virariam 404 de "documento não encontrado".
    //
    // O regex aceita `:` e `/` porque o SLUG do indexador os usa: `briefing:<mod>`,
    // `charter:<Mod>/<Tela>`, `casos:<Mod>/<Tela>` (IndexarMemoryGitParaDb — o `:`
    // separa o tipo e a `/` preserva o caminho da tela, que não pode virar `-` porque
    // há 438 `.tsx` em Pages e muitos se chamam `Index`).
    //
    // Fato datado: até 2026-08-25 o regex era `[A-Za-z0-9._-]+`, que rejeita os dois.
    // Consequência medida em produção nesse dia, com a rota exigindo login (302 = a
    // rota casou; 404 = o regex recusou antes do auth):
    //     /documentacao/qualquer-slug        302   ← controle positivo
    //     /documentacao/buscar               302   ← controle positivo
    //     /documentacao/briefing:Arquivos    404   ← o `:` derrubava
    // Ou seja: os briefings entraram no acervo em 2026-08-05 e ficaram 20 dias
    // aparecendo na BUSCA com link que dava 404. Ninguém viu porque nenhum caso de
    // teste exercia slug com `:` — o `DocumentacaoRouteTest` cobria só a ORDEM das
    // rotas. Agora cobre os dois (ver "slug com : e / casa a rota").
    //
    // A `/` fazer o {slug} casar mais de um segmento é intencional e contido: quem
    // precisa de precedência (/buscar, /programa) está declarado ACIMA e casa antes.
    //
    // Inertia desde a US-DOC-001 (onda 3): o stack de sessão vai NA ROTA, mesmo padrão de
    // /programa — o AppShellV2 lê menu e cockpit da sessão, e a rota fica onde está na ordem.
    Route::get('/documentacao/{slug}',
        [\App\Http\Controllers\DocumentacaoController::class, 'documento']
    )->where('slug', '[A-Za-z0-9._:/-]+')
        ->middleware(['setData', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
        ->name('documentacao.documento');
});

// Documentação do sistema — capa em Inertia (US-DOC-001, onda 2b). Renderiza
// memory/GUIA-DO-SISTEMA.md em runtime.
//
// Stack COMPLETO, não mais `auth`-only: o AppShellV2 lê o menu e o cockpit de shared props
// que vêm da SESSÃO (SetSessionData + AdminSidebarMenu), precedente da rota /modulos logo
// abaixo. Consequência aceita por [W] em 2026-08-06 (AR-DOC-050): quem não tem business em
// sessão deixa de ler a documentação. Até 2026-09-24 este comentário dizia "só `auth`, leitura
// pura, não depende de business_id" — verdade para a Blade, falsa a partir daqui.
//
// NÃO usa /docs de propósito: aquele caminho já é servido por arquivo estático no servidor,
// que tem precedência sobre rota do Laravel — a rota nunca seria alcançada.
Route::middleware(['web', 'setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->group(function () {
        Route::get('/documentacao',
            [\App\Http\Controllers\DocumentacaoController::class, 'index']
        )->name('documentacao');
    });

// Gerenciador de Módulos — substituto React do /manage-modules (AdminLTE quebrado).
// Precisa de SetSessionData p/ ter business_id + is_admin na sessão, e
// AdminSidebarMenu p/ popular o menu do shell (33 módulos).
Route::middleware(['web', 'setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->group(function () {
        Route::get('/modulos',
            [\App\Http\Controllers\ModuleManagementController::class, 'index']
        )->name('modules.index');
        Route::post('/modulos/{name}/toggle',
            [\App\Http\Controllers\ModuleManagementController::class, 'toggle']
        )->name('modules.toggle');
        Route::post('/modulos/{name}/install',
            [\App\Http\Controllers\ModuleManagementController::class, 'install']
        )->name('modules.install');
        Route::post('/modulos/{name}/uninstall',
            [\App\Http\Controllers\ModuleManagementController::class, 'uninstall']
        )->name('modules.uninstall');
    });

Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone'])->group(function () {
    Route::get('/load-more-notifications', [HomeController::class, 'loadMoreNotifications']);
    Route::get('/get-total-unread', [HomeController::class, 'getTotalUnreadNotifications']);
    // Sino do layout em React: as mesmas notificações do Laravel que o sino antigo lê.
    Route::get('/sino', [\App\Http\Controllers\SinoController::class, 'index'])->name('sino.index');
    Route::post('/sino/lidas', [\App\Http\Controllers\SinoController::class, 'lerTudo'])->name('sino.lidas');
    Route::get('/purchases/print/{id}', [PurchaseController::class, 'printInvoice']);
    Route::get('/purchases/{id}', [PurchaseController::class, 'show'])->middleware('AdminSidebarMenu');
    Route::get('/download-purchase-order/{id}/pdf', [PurchaseOrderController::class, 'downloadPdf'])->name('purchaseOrder.downloadPdf');
    Route::get('/sells/{id}', [SellController::class, 'show'])->middleware('AdminSidebarMenu');
    Route::get('/sells/{transaction_id}/print', [SellPosController::class, 'printInvoice'])->name('sell.printInvoice')->middleware('confere.leitura:vendas');
    Route::get('/download-sells/{transaction_id}/pdf', [SellPosController::class, 'downloadPdf'])->name('sell.downloadPdf');
    Route::get('/download-quotation/{id}/pdf', [SellPosController::class, 'downloadQuotationPdf'])
        ->name('quotation.downloadPdf')->middleware('confere.leitura:vendas');
    Route::get('/download-packing-list/{id}/pdf', [SellPosController::class, 'downloadPackingListPdf'])
        ->name('packing.downloadPdf')->middleware('confere.leitura:vendas');
    Route::get('/sells/invoice-url/{id}', [SellPosController::class, 'showInvoiceUrl'])->middleware('confere.leitura:vendas');
    Route::get('/show-notification/{id}', [HomeController::class, 'showNotification']);
});

// Modo Suporte — empresas-cliente acessíveis (exceto a operadora). Read-only (ADR 0305) +
// fase A "Acessar como" (login-as guardado, ADR 0308). Autorização nível-empresa + auditoria
// de entrada no middleware support.access (que lê {business}); a impersonação re-checa no controller.
// AdminSidebarMenu popula a instância 'admin-sidebar-menu' (ShellMenuBuilder lê dela) — sem ele
// o sidebar renderiza "Menu vazio" dentro do Modo Suporte (o agente perde a nav lateral).
Route::middleware(['auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'support.access'])
    ->prefix('suporte')
    ->group(function () {
        Route::get('empresas', [\App\Http\Controllers\Support\SupportController::class, 'index'])
            ->name('suporte.empresas');
        // Log de acessos (support_access_logs, append-only) — só GET, sem {business}: o
        // middleware exige agente ativo e não audita a leitura da própria trilha.
        Route::get('log', [\App\Http\Controllers\Support\SupportController::class, 'log'])
            ->name('suporte.log');
        Route::get('empresas/{business}', [\App\Http\Controllers\Support\SupportController::class, 'show'])
            ->whereNumber('business')
            ->name('suporte.empresas.show');
        // POST (não GET): "Acessar como" é escrita (troca a identidade) — exige CSRF.
        Route::post('empresas/{business}/acessar-como/{user}', [\App\Http\Controllers\Support\SupportController::class, 'acessarComo'])
            ->whereNumber(['business', 'user'])
            ->name('suporte.empresas.acessar-como');
    });

// PR U2 — busca global de pessoas (nome, CPF ou telefone) do espaço da empresa e o hub da
// PLATAFORMA (só o superadmin, só agregados: Painel · Clientes; Indicações, Leis e mapa, Acessos e
// Suporte são as telas que já existem, ligadas pelas abas).
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])->group(function () {
    Route::get('busca/pessoas', \App\Http\Controllers\Busca\BuscaPessoasController::class)
        ->middleware('throttle:60,1')->name('busca.pessoas');
    Route::get('plataforma', [\App\Http\Controllers\Plataforma\PlataformaController::class, 'painel'])->name('plataforma.painel');
    Route::get('plataforma/clientes', [\App\Http\Controllers\Plataforma\PlataformaController::class, 'clientes'])->name('plataforma.clientes');
});

/*
|--------------------------------------------------------------------------
| Compat `/memcofre/*` — Modules/SRS removido na E5 (ADR 0357)
|--------------------------------------------------------------------------
| O módulo servia 7 telas em produção e o DEPRECATION-PLAN exige preservar os
| bookmarks (risco R5). Sem estes 301 as URLs virariam 404 no primeiro deploy.
|
| Cada destino foi MEDIDO em `route:list` de produção — nenhum inventado:
|
|   /memcofre/chat            -> /ia                             Jana\ChatController@index
|   /memcofre/memoria         -> /ia/memoria                     KB\MemoriaController@index
|   /memcofre/inbox|ingest    -> /kb                             KB\KbController@index
|   /memcofre/modulos/{x}     -> (removido 2026-09-15 — ver abaixo)
|   /memcofre                 -> /governance                     ⚠️ que por sua vez faz 302 -> /ia
|                                                                (Governance/routes.php:31, desde 2026-05-22 —
|                                                                 o dashboard vive em /governance/dashboard)
|
| `/memcofre/install*` e `/srs/install*` NÃO ganham 301: instalar/desinstalar
| um módulo que não existe mais não tem destino equivalente.
|
| `/memcofre/modulos/{x}` tinha 301 e PERDEU em 2026-09-15, pelo mesmo critério:
| a [ADR 0399](memory/decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md)
| aposentou a rubrica `module-grade` e a Onda 2 deletou `ModuleGradeController` e as
| 2 Pages, então o destino virou 404. O 301 continuava respondendo e mandava o
| usuário para um 404 — medido em produção antes do fix:
|
|   GET /memcofre/modulos/Crm          -> 301 -> /governance/module-grades/Crm -> 404
|
| Não ganhou destino novo porque não existe equivalente: a tela mostrava a NOTA de
| um módulo, e não há mais nota. Mandar para `/governance` ou `/ia` seria levar a
| lugar nenhum com aparência de acerto. Agora responde 404 direto, igual ao
| `/memcofre/install*` (medido: 404 em produção) — o mesmo "404 por decisão" que o
| parágrafo seguinte já declarava.
|
| Não há catch-all `/memcofre/*` — cada rota é declarada explicitamente, e o
| que não está aqui (ex.: `/memcofre/install*`) passa a 404 por decisão.
*/
Route::redirect('/memcofre/memoria', '/ia/memoria', 301);
Route::redirect('/memcofre/chat', '/ia', 301);
Route::redirect('/memcofre/inbox', '/kb', 301);
Route::redirect('/memcofre/ingest', '/kb', 301);
Route::redirect('/memcofre', '/governance', 301);

// Dados da gestão para planilha e BI: sem login, com a chave do acesso (404 sem ela). Só leitura.
Route::get('gestao/dados/{conjunto}.csv', [\App\Http\Controllers\Gestao\DadosController::class, 'ler'])->whereIn('conjunto', ['vendas', 'lucro_por_cliente', 'metas'])->middleware('throttle:30,1')->name('gestao.dados');

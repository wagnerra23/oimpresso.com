<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E de render da tela `Repair/Dashboard/Index` (painel do Repair).
 *
 * O buraco: até 2026-12-22 o único E2E do Repair era o da ProducaoOficina. O painel está ligado
 * em produção por empresa (TelaReactPorEmpresa) e nenhum teste o abria num navegador. O contrato
 * de servidor já está nos `RepairDashboard*ContratoTest` (UC-RDSH-01..11); este arquivo cobre só
 * o que eles não alcançam: o que a pessoa vê, a largura de 1280 e o axe.
 *
 * Independente de dado: o tenant do gate pode ter ou não OS. Os três rótulos de KPI e o título
 * existem nos dois casos; nenhum caso crava número.
 *
 * Tenant: `Business::orderBy('id')->first()` = tenant fictício do VisregTenantSeeder no MySQL
 * `oimpresso_test`. biz=4 é proibido em teste (ADR 0358). O teste não escreve no banco.
 *
 * A tela só serve React com `MWART_REPAIR_DASHBOARD_INDEX=true` (config/mwart.php), que o
 * `scripts/tests/visreg-ci-setup.sh` liga no runner. Sem ela a rota serve o Blade e o assertSee
 * do título React reprova — falha alta, não verde silencioso.
 *
 * Execução: só CI (visual-regression.yml, step advisory). Pest Browser não roda no CT 100
 * (sem node/chromium, medido em 2026-09-05 no ProducaoOficinaIndexTest).
 *
 * @see resources/js/Pages/Repair/Dashboard/Index.tsx
 * @see resources/js/Pages/Repair/Dashboard/Index.casos.md (UC-RDSH-12, UC-RDSH-13)
 * @see tests/Browser/Repair/ProducaoOficinaIndexTest.php (harness imitado)
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

const REPAIR_DASH_ROTA = '/repair/dashboard';

/** Pronto = os três rótulos de KPI renderizados (existem com ou sem OS). */
const REPAIR_DASH_JS_PRONTO = <<<'JS'
(() => {
  const t = (document.body.innerText || '').replace(/\s+/g, ' ');
  const ok = ['Folhas pendentes', 'Concluídas', 'Entrega vencida'].every((r) => t.includes(r));
  return ok ? 'PRONTO' : 'ESPERANDO';
})()
JS;

/** `scrollWidth|clientWidth` do documento. Overflow horizontal = scrollWidth > clientWidth. */
const REPAIR_DASH_JS_OVERFLOW = <<<'JS'
(() => {
  const d = document.documentElement;
  return String(d.scrollWidth) + '|' + String(d.clientWidth);
})()
JS;

beforeEach(function () {
    // Mesmo realinhamento cross-process do ProducaoOficinaIndexTest: o browser usa o MySQL do .env.
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');
});

function repairDashAdmin(): User
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        throw new RuntimeException('Sem business seedado: o VisregTenantSeeder nao rodou.');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        throw new RuntimeException('Sem user no business seedado: nao da pra autenticar.');
    }

    return $admin;
}

function repairDashAbrir(int $largura = 1280, int $altura = 800)
{
    $admin = repairDashAdmin();

    $page = visit('/_visreg-login/'.$admin->id.'?to='.urlencode(REPAIR_DASH_ROTA))
        ->resize($largura, $altura)
        // Título da Page React: no Blade ou em 403/login ele não existe.
        ->assertSee('Dashboard Repair');

    $ultimo = null;
    for ($i = 0; $i < 24; $i++) {
        $ultimo = (string) $page->script(REPAIR_DASH_JS_PRONTO);
        if ($ultimo === 'PRONTO') {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("Nao estabilizou: os 3 KPIs do painel — ultimo '{$ultimo}'.");
}

it('UC-RDSH-12 · render — o painel monta com os três KPIs e cabe em 1280 sem scroll horizontal', function (int $w, int $h) {
    $page = repairDashAbrir($w, $h);

    [$scrollWidth, $clientWidth] = array_map('intval', explode('|', (string) $page->script(REPAIR_DASH_JS_OVERFLOW)));

    // Controle positivo: viewport que não mediu (0) não passa por "sem overflow".
    expect($clientWidth)->toBeGreaterThan(0);
    expect($scrollWidth)->toBeLessThanOrEqual($clientWidth);

    $page->assertNoConsoleLogs();
})->with([[1280, 800], [1440, 900]]);

it('UC-RDSH-13 · a11y — o painel não tem violação axe CRITICAL', function () {
    $page = repairDashAbrir();

    // Mesmo piso do A11yAxeBrowserTest e do UC-RPOE-05: level 0 = CRITICAL.
    $page->assertNoAccessibilityIssues(level: 0);
});

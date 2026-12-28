<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E de render da tela `Repair/JobSheet/Index` (lista de ordens de serviço).
 *
 * O buraco: a lista de OS está ligada em produção por empresa e nenhum teste a abria num
 * navegador. O contrato de servidor está no `casos.md` (UC-JSIDX-01..11, testes de Feature); este
 * arquivo cobre o que eles não alcançam: a lista carrega pelo endpoint compartilhado DENTRO do
 * browser e termina num estado válido (tabela ou vazio), não no estado de erro; as quatro abas do
 * recorte aparecem; cabe em 1280; axe.
 *
 * Independente de dado: o tenant do gate pode ter ou não OS. O estado final aceito é "tabela" ou
 * "vazio" — os dois são válidos — e nenhum caso crava contagem. O estado "erro" reprova.
 *
 * Tenant: `Business::orderBy('id')->first()` = tenant fictício do VisregTenantSeeder no MySQL
 * `oimpresso_test`. biz=4 é proibido em teste (ADR 0358). O teste não escreve no banco.
 *
 * A tela só serve React com `MWART_REPAIR_JOB_SHEET_INDEX=true`, já ligado no
 * `scripts/tests/visreg-ci-setup.sh` desde 2026-10-02.
 *
 * Execução: só CI (visual-regression.yml, step advisory).
 *
 * @see resources/js/Pages/Repair/JobSheet/Index.tsx
 * @see resources/js/Pages/Repair/JobSheet/Index.casos.md (UC-JSIDX-12, UC-JSIDX-13)
 * @see tests/Browser/Repair/ProducaoOficinaIndexTest.php (harness imitado)
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

const REPAIR_FOLHAS_ROTA = '/repair/job-sheet';

/**
 * Estado da lista: CARREGANDO (skeleton aria-busy) · ERRO · VAZIO · TABELA:<n linhas>.
 * Ancorado no `data-contract` da lista e no título do estado vazio/erro, nunca em classe.
 */
const REPAIR_FOLHAS_JS_ESTADO = <<<'JS'
(() => {
  const lista = document.querySelector('[data-contract="repair-jobsheet-lista"]');
  if (!lista) return 'SEM-LISTA';
  if (lista.querySelector('[aria-busy="true"]')) return 'CARREGANDO';
  const t = (lista.textContent || '').replace(/\s+/g, ' ');
  if (t.includes('Não foi possível carregar as OS')) return 'ERRO';
  if (t.includes('Nenhuma ordem de serviço') || t.includes('Nenhuma OS no filtro')) return 'VAZIO';
  const linhas = lista.querySelectorAll('table tbody tr').length;
  return linhas > 0 ? 'TABELA:' + linhas : 'INDEFINIDO';
})()
JS;

/** Rótulos das abas do recorte, na ordem do DOM. */
const REPAIR_FOLHAS_JS_ABAS = <<<'JS'
(() => {
  const r = document.querySelector('[data-contract="repair-jobsheet-recorte"]');
  if (!r) return 'SEM-RECORTE';
  const t = (r.textContent || '').replace(/\s+/g, ' ');
  return ['Pendentes', 'Concluídas', 'Entrega vencida', 'Todas'].filter((x) => t.includes(x)).join('|');
})()
JS;

const REPAIR_FOLHAS_JS_OVERFLOW = <<<'JS'
(() => {
  const d = document.documentElement;
  return String(d.scrollWidth) + '|' + String(d.clientWidth);
})()
JS;

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');
});

function repairFolhasAdmin(): User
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

/** Abre a lista e espera ela sair do skeleton. Devolve [$page, $estadoFinal]. */
function repairFolhasAbrir(int $largura = 1280, int $altura = 800): array
{
    $admin = repairFolhasAdmin();

    $page = visit('/_visreg-login/'.$admin->id.'?to='.urlencode(REPAIR_FOLHAS_ROTA))
        ->resize($largura, $altura)
        ->assertSee('Ordens de serviço');

    $ultimo = null;
    for ($i = 0; $i < 40; $i++) {
        $ultimo = (string) $page->script(REPAIR_FOLHAS_JS_ESTADO);
        if (! in_array($ultimo, ['CARREGANDO', 'SEM-LISTA', 'INDEFINIDO'], true)) {
            return [$page, $ultimo];
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("Nao estabilizou: a lista de OS sair do carregando — ultimo '{$ultimo}'.");
}

it('UC-JSIDX-12 · render — a lista carrega no browser, mostra as 4 abas do recorte e cabe em 1280', function (int $w, int $h) {
    [$page, $estado] = repairFolhasAbrir($w, $h);

    // Tabela ou vazio são válidos; o estado de erro é a regressão que este caso defende
    // (o endpoint compartilhado com o Blade quebrando só no browser).
    expect($estado === 'VAZIO' || str_starts_with($estado, 'TABELA:'))->toBeTrue("estado final da lista: {$estado}");

    expect((string) $page->script(REPAIR_FOLHAS_JS_ABAS))->toBe('Pendentes|Concluídas|Entrega vencida|Todas');

    [$scrollWidth, $clientWidth] = array_map('intval', explode('|', (string) $page->script(REPAIR_FOLHAS_JS_OVERFLOW)));
    expect($clientWidth)->toBeGreaterThan(0);
    expect($scrollWidth)->toBeLessThanOrEqual($clientWidth);

    $page->assertNoConsoleLogs();
})->with([[1280, 800], [1440, 900]]);

it('UC-JSIDX-13 · a11y — a lista de OS não tem violação axe CRITICAL', function () {
    [$page] = repairFolhasAbrir();

    $page->assertNoAccessibilityIssues(level: 0);
});

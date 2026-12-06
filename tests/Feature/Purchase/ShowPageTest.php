<?php

declare(strict_types=1);

/**
 * Pest test estrutural — Pages/Purchase/Show.tsx + PurchaseController@show dual path.
 *
 * Piloto MWART migracao-blade-react v0.1.0 — PR2 (show DETAIL).
 * Mata bug 500 em prod (show_details.blade.php:430 DNS1D::getBarcodePNG).
 *
 * Snapshot: memory/mwart-inventory/purchase/show.snapshot.md
 * Visual:   memory/requisitos/Compras/_telas/show-visual-comparison.md
 *
 * ── Rastreabilidade (casos-gate G-2 · ADR 0264) ────────────────────────────
 * Contrato: resources/js/Pages/Purchase/Show.casos.md
 *   @covers-uc UC-PURSHW-01  Tier 0 — showInertia recebe a transação já scopada
 *   @covers-uc UC-PURSHW-02  dual path — AJAX puro recebe Blade, navegação recebe Inertia
 *   @covers-uc UC-PURSHW-03  a tela NÃO renderiza barcode (mata o 500 do DNS1D legado)
 *   @covers-uc UC-PURSHW-04  Editar/Excluir só renderizam com a permissão
 *   @covers-uc UC-PURSHW-05  a tela formata, não recalcula totais
 *   @covers-uc UC-PURSHW-06  Tier 0 — a Page não hardcoda business_id
 *
 * ⚠️ NATUREZA DA COBERTURA — este arquivo é ESTRUTURAL (o cabeçalho acima já o diz):
 * 44 asserts de casamento de texto no fonte, ZERO requests HTTP. Exceções legítimas:
 * UC-PURSHW-03 e -06, cujo contrato É a ausência de um literal no arquivo — ali o
 * presence-gate é o instrumento certo. Os demais ficam "⚠️ estrutural" no casos.md.
 * Classe LC-11 (presence-gate) do memory/LICOES_CODE.md.
 */

const PURCHASE_SHOW_PATH = 'resources/js/Pages/Purchase/Show.tsx';
const PURCHASE_SHOW_SNAPSHOT = 'memory/mwart-inventory/purchase/show.snapshot.md';
const PURCHASE_SHOW_VISUAL = 'memory/requisitos/Compras/_telas/show-visual-comparison.md';

function readPurchaseShow(): string
{
    return file_get_contents(base_path(PURCHASE_SHOW_PATH));
}

function readPurchaseControllerShow(): string
{
    return file_get_contents(base_path('app/Http/Controllers/PurchaseController.php'));
}

// ─── STEP 1: SNAPSHOT existe ────────────────────────────────────────────────

it('snapshot show existe', function () {
    expect(file_exists(base_path(PURCHASE_SHOW_SNAPSHOT)))->toBeTrue();
    $content = file_get_contents(base_path(PURCHASE_SHOW_SNAPSHOT));
    expect($content)->toContain('tipo: DETAIL');
    expect($content)->toContain('bug_critico');
});

// ─── STEP 2: Page Inertia ───────────────────────────────────────────────────

it('Page Show.tsx existe', function () {
    expect(file_exists(base_path(PURCHASE_SHOW_PATH)))->toBeTrue();
});

it('Page importa AppShellV2 (Persistent Layout)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('@/Layouts/AppShellV2');
    expect($source)->toMatch('/PurchaseShow\\.layout\\s*=\\s*\\(page/');
});

// 2026-10-21: o detalhe da compra saiu do header antigo (shared/PageHeader, congelado em F4)
// para o canon — ADR 0409, tela com dívida tocada cura no mesmo PR (#9714).
it('Page importa o PageHeader canon (ADR 0189/0409), não o shared antigo', function () {
    $source = readPurchaseShow();
    expect($source)->toContain("from '@/Components/PageHeader'");
    expect($source)->not->toContain('@/Components/shared/PageHeader');
});

it('Page declara interfaces TS canônicas (PurchaseDetail + PurchaseLine + PaymentLine + Permissions)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('interface PurchaseDetail');
    expect($source)->toContain('interface PurchaseLine');
    expect($source)->toContain('interface PaymentLine');
    expect($source)->toContain('interface Permissions');
});

it('Page tem StatusPill 3 estados (received/pending/ordered) — paridade Blade', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('received:');
    expect($source)->toContain('pending:');
    expect($source)->toContain('ordered:');
});

it('Page tem PaymentPill 4 estados (paid/due/partial/overdue) — paridade Blade', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('paid:');
    expect($source)->toContain('due:');
    expect($source)->toContain('partial:');
    expect($source)->toContain('overdue:');
});

it('UC-PURSHW-04 · Page respeita permissions (update/delete renderizam condicionalmente)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('permissions.update');
    expect($source)->toContain('permissions.delete');
});

it('UC-PURSHW-03 · Page NÃO renderiza barcode (bug-fix por omissão — linha 430 Blade DNS1D)', function () {
    // Mede o CÓDIGO, não o comentário. O assert original varria o fonte cru e, por isso,
    // casava a própria linha que DOCUMENTA o fix (`Show.tsx:9` — "Mata bug 500 em prod
    // (DNS1D::getBarcodePNG linha 430 quebrada)"): o teste ficava vermelho porque alguém
    // explicou a correção. Presença de texto não é comportamento (LC-11).
    //
    // Descarta só LINHAS que são comentário inteiro (`//` ou `*`), nunca fatia linha de
    // código — cortar no `//` truncaria uma URL dentro de string e poderia ESCONDER uma
    // ocorrência real depois dela.
    $codigo = implode("\n", array_filter(
        explode("\n", readPurchaseShow()),
        fn ($linha) => ! preg_match('#^\s*(//|\*|/\*)#', $linha)
    ));

    expect($codigo)->not->toContain('Barcode');
    expect($codigo)->not->toContain('DNS1D');
});

it('Page tem 3 Cards top (Fornecedor/Empresa/Resumo) e 2 Cards mid (Pagamentos/Totais)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('Fornecedor');
    expect($source)->toContain('Empresa');
    expect($source)->toContain('Resumo');
    expect($source)->toContain('Pagamentos');
    expect($source)->toContain('Totais');
});

it('Page tem Total geral (PT-BR — não "Totalmente grande" do Blade)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('Total geral');
    // Anti-regressão do bug i18n no Blade
    expect($source)->not->toContain('Totalmente grande');
});

it('Page formata BRL (Intl.NumberFormat pt-BR)', function () {
    $source = readPurchaseShow();
    expect($source)->toContain("'pt-BR'");
    expect($source)->toContain("'BRL'");
});

it('Page tem botões ação Voltar/Imprimir/Editar/Excluir', function () {
    $source = readPurchaseShow();
    expect($source)->toContain('Voltar');
    expect($source)->toContain('Imprimir');
    expect($source)->toContain('Editar');
    expect($source)->toContain('Excluir');
});

// ─── STEP 3: Controller dual path ───────────────────────────────────────────

it('Controller@show tem permission re-adicionada (não comentada)', function () {
    $source = readPurchaseControllerShow();
    // Antes: comentada nas linhas 557-559
    expect($source)->toMatch("/if\\s*\\(!?\\s*auth\\(\\)->user\\(\\)->can\\('purchase\\.view'\\)/");
    expect($source)->toContain('view_own_purchase');
});

it('UC-PURSHW-02 · Controller@show abre sempre a Page React (cutover 2026-10-27, sem dual path)', function () {
    $source = readPurchaseControllerShow();
    expect($source)->toContain('return $this->showInertia($purchase, $taxes, $payment_methods, $purchase_taxes);');
    expect($source)->toContain("Inertia::render('Purchase/Show'");
});

it('Controller@showInertia PRESERVA Tier 0 (recebe $purchase já scopado por business_id)', function () {
    $source = readPurchaseControllerShow();
    // showInertia recebe $purchase como parâmetro (não faz query nova sem scope)
    expect($source)->toMatch('/private function showInertia\\(\\$purchase/');
    // Query original @show já faz scope (Transaction::where('business_id'...))
    expect($source)->toMatch("/Transaction::where\\('business_id', \\\$business_id\\)/");
});

it('Controller@showInertia retorna permissions completas', function () {
    $source = readPurchaseControllerShow();
    expect($source)->toContain("\$user->can('purchase.update')");
    expect($source)->toContain("\$user->can('purchase.delete')");
});

it('Controller@show não tem mais a Blade do modal (cutover 2026-10-27)', function () {
    $source = readPurchaseControllerShow();
    expect($source)->not->toContain("view('purchase.show')");
    expect(file_exists(resource_path('views/purchase/show.blade.php')))->toBeFalse();
    // show_details segue: é a impressão da compra e o show do pedido de compra.
    expect(file_exists(resource_path('views/purchase/partials/show_details.blade.php')))->toBeTrue();
});

// ─── STEP 4: visual-comparison existe ───────────────────────────────────────

it('visual-comparison.md existe', function () {
    expect(file_exists(base_path(PURCHASE_SHOW_VISUAL)))->toBeTrue();
    $content = file_get_contents(base_path(PURCHASE_SHOW_VISUAL));
    // Não fixar o status do documento: ele muda a cada medição (#10617 passou para `medido`).
    expect($content)->toContain('15 dimensões comparativas');
});

// ─── Anti-padrões (ADR 0093 + ADR 0094) ─────────────────────────────────────

it('UC-PURSHW-06 · Page NÃO tem business_id hardcoded (vem das props via Controller)', function () {
    expect(readPurchaseShow())->not->toMatch('/business_id\\s*=\\s*[0-9]+/');
});

it('Controller@showInertia NÃO usa withoutGlobalScopes sem comentário SUPERADMIN', function () {
    $source = readPurchaseControllerShow();
    if (str_contains($source, 'withoutGlobalScopes')) {
        expect($source)->toMatch('/SUPERADMIN/');
    } else {
        expect(true)->toBeTrue();
    }
});

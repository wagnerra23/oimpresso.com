<?php

declare(strict_types=1);

/**
 * Pest STRUCTURAL — KB-9.75 P2 batch (Cowork bundle 2026-05-26).
 *
 * Cobre os gaps #8 (Recibo térmico 80mm) e #9 (Orçamento A4) do
 * `memory/requisitos/Sells/Sells-r4-cowork-kb975-2026-05-26-visual-comparison.md`.
 *
 * Refs:
 *  - resources/js/Pages/Sells/_components/SaleReciboPrint80mm.tsx (NOVO)
 *  - resources/js/Pages/Sells/_components/SaleOrcamentoA4.tsx (NOVO)
 *  - resources/css/sells-kb975-print.css (aparência) · resources/css/sells-folha.css (papel)
 *  - resources/js/Pages/Sells/Show.tsx (wire-up — dropdown + state printMode)
 */

const KB975_PRINT_RECIBO_PATH = 'resources/js/Pages/Sells/_components/SaleReciboPrint80mm.tsx';
const KB975_PRINT_ORCAMENTO_PATH = 'resources/js/Pages/Sells/_components/SaleOrcamentoA4.tsx';
const KB975_PRINT_CSS_PATH = 'resources/css/sells-kb975-print.css';
const KB975_PRINT_INERTIA_CSS = 'resources/css/inertia.css';
const KB975_PRINT_SHOW_PAGE = 'resources/js/Pages/Sells/Show.tsx';

it('SaleReciboPrint80mm.tsx existe', function () {
    expect(file_exists(base_path(KB975_PRINT_RECIBO_PATH)))->toBeTrue();
});

it('SaleReciboPrint80mm declara interface Props TS strict com headline + detail + onClose', function () {
    $source = file_get_contents(base_path(KB975_PRINT_RECIBO_PATH));
    expect($source)->toContain('interface Props');
    expect($source)->toContain('headline: Headline');
    expect($source)->toContain('detail: Detail');
    expect($source)->toContain('onClose: () => void');
});

it('SaleReciboPrint80mm dispara window.print() no botão Imprimir', function () {
    $source = file_get_contents(base_path(KB975_PRINT_RECIBO_PATH));
    expect($source)->toContain('window.print()');
});

it('UC-VSHOW-42 · recibo, orçamento e resumo vão para o papel pela FolhaParaImprimir, filha direta do body', function () {
    foreach ([KB975_PRINT_RECIBO_PATH => 'bobina', KB975_PRINT_ORCAMENTO_PATH => 'a4',
        'resources/js/Pages/Sells/_components/SaleTranscriptPDF.tsx' => 'a4'] as $arquivo => $papel) {
        expect(file_get_contents(base_path($arquivo)))->toContain("<FolhaParaImprimir papel=\"{$papel}\">");
    }
    expect(file_get_contents(base_path('resources/js/Pages/Sells/_components/FolhaParaImprimir.tsx')))
        ->toContain('createPortal(')->toContain('document.body');
});

it('SaleReciboPrint80mm renderiza estrutura canon vd-receipt-paper + vd-rcp-*', function () {
    $source = file_get_contents(base_path(KB975_PRINT_RECIBO_PATH));
    expect($source)->toContain('vd-receipt-paper');
    expect($source)->toContain('vd-rcp-brand');
    expect($source)->toContain('vd-rcp-itens');
    expect($source)->toContain('vd-rcp-row-total');
    expect($source)->toContain('vd-rcp-thanks');
});

it('UC-VSHOW-43 · nenhum dado de empresa nem condição comercial fica escrito no código', function () {
    foreach ([KB975_PRINT_RECIBO_PATH, KB975_PRINT_ORCAMENTO_PATH] as $arquivo) {
        $source = file_get_contents(base_path($arquivo));
        expect($source)->toContain('empresa: EmpresaNoPapel');
        foreach (['DEFAULT_COMPANY', 'Rua Exemplo', '4002-8922', '123.456.789', 'OIMPRESSO', 'dias úteis', 'revisão inclusa', 'já incluem impostos'] as $inventado) {
            expect($source)->not->toContain($inventado);
        }
    }
});

it('SaleOrcamentoA4.tsx existe', function () {
    expect(file_exists(base_path(KB975_PRINT_ORCAMENTO_PATH)))->toBeTrue();
});

it('SaleOrcamentoA4 declara interface Props TS strict', function () {
    expect(file_get_contents(base_path(KB975_PRINT_ORCAMENTO_PATH)))->toContain('interface Props');
});

it('SaleOrcamentoA4 deriva número Q-XXXX do invoice_no da venda', function () {
    $source = file_get_contents(base_path(KB975_PRINT_ORCAMENTO_PATH));
    expect($source)->toContain('orcNum');
    expect($source)->toContain("'Q-'");
});

it('SaleOrcamentoA4 renderiza estrutura canon vd-orc-page + tabela + assinaturas + footer', function () {
    $source = file_get_contents(base_path(KB975_PRINT_ORCAMENTO_PATH));
    expect($source)->toContain('vd-orc-page');
    expect($source)->toContain('vd-orc-brand');
    expect($source)->toContain('vd-orc-tbl');
    expect($source)->toContain('vd-orc-sign');
    expect($source)->toContain('vd-orc-ft');
});

it('UC-VSHOW-43 · as condições do orçamento são a observação gravada na venda', function () {
    $source = file_get_contents(base_path(KB975_PRINT_ORCAMENTO_PATH));
    expect($source)->toContain('vd-orc-cond');
    expect($source)->toContain('{detail.notes && (');
});

it('sells-kb975-print.css existe', function () {
    expect(file_exists(base_path(KB975_PRINT_CSS_PATH)))->toBeTrue();
});

it('sells-kb975-print.css escopa em .sells-cowork (coexiste com legacy printSaleReceipt.ts)', function () {
    $source = file_get_contents(base_path(KB975_PRINT_CSS_PATH));
    expect($source)->toContain('.sells-cowork .vd-receipt-paper');
    expect($source)->toContain('.sells-cowork .vd-orc-page');
});

it('UC-VSHOW-42 · o tamanho do papel tem nome: vale para a folha, não para as outras telas do sistema', function () {
    $source = file_get_contents(base_path('resources/css/sells-folha.css'));
    expect($source)->toContain('@page vd-a4 { size: A4;')->toContain('@page vd-bobina { size: auto;');
    expect(file_get_contents(base_path(KB975_PRINT_CSS_PATH)))->not->toContain('@page');
});

it('UC-VSHOW-42 · o resto do sistema só se esconde com a folha aberta', function () {
    $source = file_get_contents(base_path('resources/css/sells-folha.css'));
    expect($source)->toContain('html body:has(> .vd-folha) > *:not(.vd-folha) { display: none !important; }');
});

it('sells-kb975-print.css e sells-folha.css importadas em inertia.css', function () {
    $source = file_get_contents(base_path(KB975_PRINT_INERTIA_CSS));
    expect($source)->toContain('sells-kb975-print.css')->toContain('sells-folha.css');
});

it('Show.tsx importa SaleReciboPrint80mm + SaleOrcamentoA4', function () {
    $source = file_get_contents(base_path(KB975_PRINT_SHOW_PAGE));
    expect($source)->toContain("from './_components/SaleReciboPrint80mm'");
    expect($source)->toContain("from './_components/SaleOrcamentoA4'");
});

it('Show.tsx declara state printMode com type CoworkPrintMode', function () {
    $source = file_get_contents(base_path(KB975_PRINT_SHOW_PAGE));
    expect($source)->toContain('CoworkPrintMode');
    expect($source)->toContain('useState<CoworkPrintMode>(null)');
});

it('Show.tsx tem dropdown items "Recibo térmico (80mm)" e "Orçamento A4"', function () {
    $source = file_get_contents(base_path(KB975_PRINT_SHOW_PAGE));
    expect($source)->toContain('Recibo térmico (80mm)');
    expect($source)->toContain('Orçamento A4');
    expect($source)->toContain("handleCoworkPrint('recibo-80mm')");
    expect($source)->toContain("handleCoworkPrint('orcamento-a4')");
});

it('Show.tsx conditional render dos overlays (não bloqueia legacy printSaleReceipt)', function () {
    $source = file_get_contents(base_path(KB975_PRINT_SHOW_PAGE));
    // Modal só renderiza quando user pediu E detail deferred já chegou
    expect($source)->toContain("printMode === 'recibo-80mm' && props.detail");
    expect($source)->toContain("printMode === 'orcamento-a4' && props.detail");
    // Legacy NÃO removido — convive
    expect($source)->toContain('printSaleReceipt');
});

it('Show.tsx mantém atalhos E/P/Esc + dropdown legacy invoice/packing/delivery (sem regressão)', function () {
    $source = file_get_contents(base_path(KB975_PRINT_SHOW_PAGE));
    expect($source)->toContain("if (e.key === 'p' && permissions.print)");
    expect($source)->toContain("handlePrint('invoice')");
    expect($source)->toContain("handlePrint('packing_slip')");
    expect($source)->toContain("handlePrint('delivery_note')");
});

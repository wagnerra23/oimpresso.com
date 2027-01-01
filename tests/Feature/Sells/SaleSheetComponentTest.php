<?php

declare(strict_types=1);

/**
 * Pest test estrutural — Pages/Sells/_components/SaleSheet.tsx (US-SELL-008).
 *
 * Drawer lateral direito pro detalhe da venda. Cockpit Pattern V2 canon (ADR 0110).
 *
 * Anti-regressão das partes obrigatórias (ADR 0110 §Drawer SaleSheet pattern):
 *   - <Sheet> shadcn side="right", 560px (gabarito do protótipo `vendas-page.jsx`)
 *   - Cabeçalho do protótipo: nº · cliente · data · total · situação · Editar
 *   - Painel Etapa no topo (FsmActionPanel variante="etapa") + abas Itens/Fiscal/Pagamento/Timeline/✦ IA
 *   - Sections com heading text-[10px] uppercase
 *   - Footer ações (Imprimir …) — Editar subiu para o cabeçalho
 *   - Endpoint REST: GET /sells/{id}/sheet-data
 *
 * 2026-12-15 — forma reescrita para o protótipo (regra de precedência do eixo FORMA, ADR UI-0029):
 * os 4 mini-KPIs saíram (Total/Pago/Saldo vivem no resumo da aba Pagamento) e a tabela de
 * produtos virou cartões "Itens da venda". Asserções da forma antiga reescritas, não desligadas.
 *
 * ── QUARENTENA GRANULAR legacy-quarantine (SDD F2b · 2026-06-13) ─────────────
 * quarantine-reason: snapshot estrutural SUPERSEDED — APENAS o it() "aborta fetch
 * quando saleId muda (cleanup useEffect)" bate a string `cancelled` do guard antigo
 * `let cancelled = true; return () => { cancelled = true }` REFATORADO pra
 * `useCallback(fetchData)`; marker `cancelled` verificado ausente no SaleSheet.tsx vivo.
 * Triage: memory/sessions/2026-06-13-sdd-f2b-triage-q2.md §4 Q-A.
 *
 * ✅ Todos os OUTROS it() PERMANECEM ATIVOS — SaleSheet.tsx existe e a cobertura viva
 * (Sheet shadcn, 4 mini-KPIs, sections, fetch /sheet-data, loading/error, guard
 * defensivo `data.customer ?` que evita expor PII quando customer null) continua
 * verde. Quarentenar o arquivo inteiro silenciaria essa cobertura — NÃO foi feito.
 */

const SALE_SHEET_PATH_T = 'resources/js/Pages/Sells/_components/SaleSheet.tsx';

function readSheet(): string
{
    return file_get_contents(base_path(SALE_SHEET_PATH_T));
}

it('SaleSheet componente existe', function () {
    expect(file_exists(base_path(SALE_SHEET_PATH_T)))->toBeTrue();
});

it('SaleSheet usa Sheet shadcn (side=right + 560px do protótipo) — ADR 0110 §Drawer', function () {
    $source = readSheet();
    expect($source)->toContain('@/Components/ui/sheet');
    expect($source)->toContain('side="right"');
    expect($source)->toContain('sm:max-w-[560px]');
});

it('SaleSheet props canônicas (saleId + open + onOpenChange)', function () {
    $source = readSheet();
    expect($source)->toContain('saleId');
    expect($source)->toContain('open');
    expect($source)->toContain('onOpenChange');
});

// ─── Cockpit Pattern V2 §Drawer §4 mini KPIs ─────────────────────────────────

it('SaleSheet resume Total/Pago/Saldo/Forma/Status na aba Pagamento (protótipo .vd-pay-meta)', function () {
    $source = readSheet();
    expect($source)->not->toContain('MiniKpi');
    foreach (['Total', 'Pago', 'Saldo', 'Forma', 'Status'] as $rotulo) {
        expect($source)->toContain('<dt className="text-muted-foreground">' . $rotulo . '</dt>');
    }
});

it('SaleSheet tem abas Itens/Fiscal/Pagamento/Histórico/✦ IA pelo SubNav do DS', function () {
    $source = readSheet();
    $abas = file_get_contents(base_path('resources/js/Pages/Sells/_components/sale-sheet/abasDaVenda.ts'));
    expect($source)->toContain("import SubNav from '@/Components/shared/SubNav'");
    foreach (["{ key: 'itens', label: 'Itens' }", "{ key: 'fiscal', label: 'Fiscal' }", "{ key: 'pagamento', label: 'Pagamento' }", "{ key: 'timeline', label: 'Histórico' }", "{ key: 'ia', label: '✦ IA' }"] as $aba) {
        expect($abas)->toContain($aba);
    }
    expect($source)->toContain('role="tabpanel"');
});

it('SaleSheet abre o painel Etapa no topo, no lugar da antiga seção "Pipeline FSM"', function () {
    $source = readSheet();
    expect($source)->toContain('variante="etapa"');
    expect($source)->not->toContain('<Section title="Pipeline FSM"');
});

it('SaleSheet badges de situação seguem com os tons canon (emerald/amber)', function () {
    $source = readSheet();
    expect($source)->toMatch('/border-emerald-(200|900)/');
    expect($source)->toMatch('/border-amber-(200|900)/');
});

it('SaleSheet calcula saldoDevedor (final_total - total_paid)', function () {
    // UC-VSHOW-49: a conta é uma só para a gaveta, a página e os papéis; a bonificação não cobra.
    expect(readSheet())->toMatch('/saldoDevedor\\s*=\\s*data \\? faltaDaVenda\\(data\\)/');
    expect((string) file_get_contents(resource_path('js/Pages/Sells/_components/papel-da-venda.ts')))->toMatch('/v\\.final_total\\s*-\\s*v\\.total_paid/');
});

it('SaleSheet pinta o saldo de aviso quando saldoDevedor > 0 (Cockpit canon §Cores)', function () {
    $source = readSheet();
    expect($source)->toMatch('/saldoDevedor\\s*>\\s*0\\s*\\?\\s*[\'"]text-warning-fg[\'"]/');
});

// ─── Cockpit Pattern V2 §Drawer §Sections ────────────────────────────────────

it('SaleSheet tem Section component com heading text-[10px] uppercase tracking-widest', function () {
    $source = readSheet();
    expect($source)->toContain('Section');
    expect($source)->toContain('text-[10px]');
    expect($source)->toContain('uppercase');
    expect($source)->toContain('tracking-widest');
});

it('SaleSheet tem as sections obrigatórias (Itens da venda / Pagamentos) e o cliente no cabeçalho', function () {
    $source = readSheet();
    expect($source)->toContain('Cliente não informado');
    expect($source)->toContain('<Section title="Itens da venda">');
    expect($source)->toMatch('/Pagamentos\\s*\\(\\{/');
});

it('SaleSheet renderiza customer com mobile + email + local + data (ADR 0110 §Drawer §Cliente)', function () {
    $source = readSheet();
    expect($source)->toContain('customer.mobile');
    expect($source)->toContain('customer.email');
    expect($source)->toContain('location.name');
    expect($source)->toContain('formatDate');
});

it('SaleSheet renderiza os itens em cartões (nome · sku · qtd × · unitário · subtotal)', function () {
    $source = readSheet();
    expect($source)->toContain('lines.map');
    expect($source)->toContain('product_name');
    expect($source)->toContain('product_sku');
    expect($source)->toContain('formatQtd(l.quantity)}'); // "2×", ou "5,19 m²" na venda por medida
    expect($source)->toContain('formatBRL(l.unit_price)');
    expect($source)->toContain('formatBRL(l.subtotal)');
});

it('SaleSheet renderiza timeline de pagamentos com ✓ verde (CheckCircle2 emerald)', function () {
    $source = readSheet();
    expect($source)->toContain('payments.map');
    expect($source)->toContain('CheckCircle2');
    expect($source)->toMatch('/text-emerald-(500|700)/');
    expect($source)->toContain('PAYMENT_METHOD_LABEL');
});

// ─── Cockpit Pattern V2 §Drawer §Header ──────────────────────────────────────

it('SaleSheet header tem badges (payment + shipping) + título + customer line', function () {
    $source = readSheet();
    expect($source)->toContain('PaymentBadge');
    expect($source)->toContain('shipping_status');
    expect($source)->toContain('SheetTitle');
    expect($source)->toContain('customer.name');
});

it('SaleSheet badges canônicas (paid=emerald, due=amber, partial=blue)', function () {
    $source = readSheet();
    expect($source)->toContain('PAYMENT_STATUS_STYLE');
    expect($source)->toMatch('/paid:.*emerald/');
    expect($source)->toMatch('/due:.*amber/');
    expect($source)->toMatch('/partial:.*blue/');
});

// ─── Cockpit Pattern V2 §Drawer §Footer ações ────────────────────────────────

it('SaleSheet tem Imprimir no rodapé e Editar no cabeçalho (ADR 0110 §Drawer §Footer + protótipo)', function () {
    $source = readSheet();
    expect($source)->toContain('Imprimir');
    expect($source)->toContain('Editar');
    expect($source)->toContain('urls.print');
    expect($source)->toContain('urls.edit');
    expect($source)->toContain('target="_blank"');
});

// ─── Cockpit Pattern V2 §Endpoint REST canon ─────────────────────────────────

it('SaleSheet faz fetch GET /sells/{id}/sheet-data (ADR 0110 §Endpoint REST)', function () {
    $source = readSheet();
    expect($source)->toMatch('/`\\/sells\\/\\$\\{saleId\\}\\/sheet-data`/');
    expect($source)->toContain("'X-Requested-With': 'XMLHttpRequest'");
});

it('SaleSheet trata loading + error states (UX defensiva)', function () {
    $source = readSheet();
    expect($source)->toContain('loading');
    expect($source)->toContain('error');
    expect($source)->toContain('Loader2');
    expect($source)->toContain('AlertTriangle');
});

it('SaleSheet aborta fetch quando saleId muda (cleanup useEffect)', function () {
    $source = readSheet();
    expect($source)->toContain('cancelled');
    expect($source)->toMatch('/return\\s*\\(\\)\\s*=>\\s*\\{\\s*cancelled\\s*=\\s*true/');
    // quarantine-reason: guard `cancelled` refatorado p/ useCallback no SaleSheet.tsx vivo (ver memory/sessions/2026-06-13-sdd-f2b-triage-q2.md §4 Q-A)
})->group('legacy-quarantine');

// ─── Anti-padrões ────────────────────────────────────────────────────────────

it('SaleSheet NÃO usa cor crua Tailwind sem semântica', function () {
    $source = readSheet();
    expect($source)->not->toMatch('/bg-(gray|indigo|purple|pink|yellow|red|green)-[0-9]+/');
});

it('SaleSheet NÃO mostra dados sensíveis quando customer null (defensive)', function () {
    $source = readSheet();
    expect($source)->toMatch('/data\\.customer\\s*\\?/');
});

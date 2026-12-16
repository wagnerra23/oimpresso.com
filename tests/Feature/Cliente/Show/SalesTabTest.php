<?php

declare(strict_types=1);
// Cobre UC-CSHW-02 (Show.casos.md) - G-2 rastreabilidade caso-teste.

// Wave C — US-CRM-065 Tab Vendas DataTable
// Restrição Tier 0 ADR 0093: backend SellController filtra business_id global scope.
// Teste estrutural — integração HTTP cobre SellsIndexTest.

test('SalesTab.tsx — estrutura mínima componente', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    expect($tsxPath)->toBeReadableFile();

    $contents = file_get_contents($tsxPath);
    expect($contents)
        ->toContain('export default function SalesTab')
        ->toContain('data-testid="sales-tab-root"')
        ->toContain('data-testid="sales-tab-skeleton"')
        ->toContain('SalesPaginator')
        ->not->toContain(': any');
});

test('UC-CSHW-02 · SalesTab.tsx — todas 7 colunas requisitadas', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain('Data')
        ->toContain('Nº Fatura')
        ->toContain('>Total<')
        ->toContain('>Pago<')
        ->toContain('Pendente')
        ->toContain('>Status<')
        ->toContain('Ações');
});

test('SalesTab.tsx — filtros range datas + status pagamento + busca', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain('data-testid="sales-start-date"')
        ->toContain('data-testid="sales-end-date"')
        ->toContain('data-testid="sales-payment-status"')
        ->toContain('data-testid="sales-search"')
        ->toContain('data-testid="sales-apply-btn"')
        ->toContain('data-testid="sales-clear-btn"')
        ->toContain("'paid'")
        ->toContain("'due'")
        ->toContain("'partial'")
        ->toContain("'overdue'");
});

test('SalesTab.tsx — status pagamento PT-BR + dark mode tokens', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        // G-18 (2026-12-16, UC-CIDX-50): a pílula usa a palavra do protótipo (`.cd-st`), a mesma
        // do Extrato da gaveta, e Parcial deixa o azul cru pelo token de "em aberto". Os tokens do
        // DS carregam o tema escuro (desde o #2666, 2026-06-13).
        ->toContain("paid: 'paga'")
        ->toContain("due: 'em aberto'")
        ->toContain("partial: 'parcial'")
        ->toContain("overdue: 'vencida'")
        ->toContain("paid: 'bg-success-soft")
        ->toContain("due: 'bg-warning-soft")
        ->toContain("partial: 'bg-warning-soft")
        ->not->toContain('bg-blue-')
        ->toContain("overdue: 'bg-destructive-soft");
});

test('SalesTab.tsx — paginação server-side com only: sales (Inertia partial reload)', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain("only: ['sales']")
        ->toContain('preserveScroll')
        ->toContain('preserveState')
        ->toContain('current_page')
        ->toContain('last_page')
        ->toContain('router.visit');
});

test('SalesTab.tsx — totals tfoot somente quando há dados', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain('Totais (')
        ->toContain('final_total')
        ->toContain('total_paid')
        ->toContain('total_due')
        ->toContain('tfoot');
});

test('SalesTab.tsx — empty state PT-BR', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        // G-18 (2026-12-16, UC-CIDX-50): vazio do protótipo (`.cd-empty`); com filtro, a frase diz
        // que foi o filtro que esvaziou a lista.
        ->toContain('Nenhuma venda registrada.')
        ->toContain('Nenhuma venda com esses filtros.')
        ->toContain('data-testid="sales-empty"');
});

test('SalesTab.tsx — duplo-clique na linha abre a venda', function () {
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain('onDoubleClick={() => router.visit(`/sells/${s.id}`)}')
        ->toContain('cursor-pointer')
        ->toContain('Duplo-clique para abrir a venda');
});

test('SalesTab.tsx — abre a venda via Inertia (X-Inertia → Sells/Show estilizada), não <a> cru', function () {
    // SellController@show só renderiza a tela moderna Sells/Show quando há header
    // X-Inertia; `<a href>`/window.location caem no partial Blade legado cru.
    // Por isso link da fatura + ícone Ações + duplo-clique usam navegação Inertia.
    $tsxPath = __DIR__ . '/../../../../resources/js/Pages/Cliente/_show/SalesTab.tsx';
    $contents = file_get_contents($tsxPath);

    expect($contents)
        ->toContain("import { Link, router } from '@inertiajs/react'")
        ->toContain('<Link href={`/sells/${s.id}`}')
        ->toContain('router.visit(`/sells/${s.id}`)')
        // Não pode voltar pro <a href> cru nem window.location (partial feio).
        ->not->toContain('<a href={`/sells/${s.id}`}')
        ->not->toContain('window.location.href = `/sells/${s.id}`');
});

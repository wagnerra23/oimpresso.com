<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

/**
 * Pest GUARDs estruturais — ADR 0192 · Integração Vendas × Oficina (OficinaAuto).
 *
 * Rodam SEMPRE (não dependem de schema DB · sobrevivem a refactor).
 * Garantem que VendaDerivadaCard shared existe + OficinaAuto está cabeado.
 *
 * Pareado com ServiceOrderSheetVendaDerivadaTest.php (feature tests · skipam em SQLite).
 *
 * Refs:
 *  - resources/js/Components/shared/VendaDerivadaCard.tsx (shared cross-módulo)
 *  - resources/js/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet.tsx (consumidor)
 *    O consumidor original, ServiceOrders/_components/ServiceOrderSheet.tsx, foi removido no
 *    #2544 (2026-06-11, "UNIFICA a tela de OS"); o drawer da OS passou a ser o RichSheet do
 *    workspace, e o mesmo PR repontou o ServiceOrderSheetSmokeTest para ele. Desde 2026-12-22 o
 *    card fica na aba Aprovação do detalhe (ServiceOrders/_components/detalhe/AbaAprovacao.tsx).
 *  - Modules/OficinaAuto/Http/Controllers/ServiceOrderController.php (backend payload)
 *  - memory/decisions/0192-auto-faturar-os-venda-jobsheet-observer.md
 */

const SHARED_VENDA_CARD_TSX = 'resources/js/Components/shared/VendaDerivadaCard.tsx';
const OFICINA_ABA_TSX = 'resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/AbaAprovacao.tsx';
const OFICINA_TIPOS_TS = 'resources/js/Pages/OficinaAuto/ServiceOrders/_components/detalhe/tipos.ts';
const OFICINA_CONTROLLER_PHP = 'Modules/OficinaAuto/Http/Controllers/ServiceOrderController.php';

function vendaDerivadaGuardReadFile(string $relativePath): string
{
    // __DIR__ resolve relativo ao próprio teste — funciona em worktree OU root
    // (base_path() resolveria pro root sempre, quebrando lookup em worktrees novas).
    $worktreeRoot = realpath(__DIR__.'/../../../../');
    return file_get_contents($worktreeRoot.DIRECTORY_SEPARATOR.$relativePath);
}

it('GUARD: VendaDerivadaCard shared existe + exporta interfaces canon ADR 0192', function () {
    $src = vendaDerivadaGuardReadFile(SHARED_VENDA_CARD_TSX);
    expect($src)
        ->toContain('export interface VendaItem {')
        ->toContain('export interface VendaItemsSummary {')
        ->toContain('export interface VendaFiscal {')
        ->toContain('export interface VendaDerivada {')
        ->toContain('export default function VendaDerivadaCard(');
});

it('GUARD: a aba Aprovação do detalhe da OS mostra o VendaDerivadaCard do shared', function () {
    expect(vendaDerivadaGuardReadFile(OFICINA_TIPOS_TS))->toContain('venda_derivada?: VendaDerivada | null;');
    expect(vendaDerivadaGuardReadFile(OFICINA_ABA_TSX))
        ->toContain("from '@/Components/shared/VendaDerivadaCard'")
        // Card SÓ quando a OS gerou venda: a condição e o card são casados juntos.
        ->toMatch('/\{os\.venda_derivada && \(\s*<div[^>]*>\s*<VendaDerivadaCard venda=\{os\.venda_derivada\} \/>/');
});

it('GUARD: OficinaAuto ServiceOrderController eager-loads transaction + entrega venda_derivada', function () {
    $src = vendaDerivadaGuardReadFile(OFICINA_CONTROLLER_PHP);
    expect($src)
        ->toContain("'transaction:id,business_id,invoice_no,final_total,transaction_date'")
        ->toContain("'venda_derivada' => \$order->transaction")
        ->toContain('private function shapeVendaDerivada(\\App\\Transaction $t): array')
        ->toContain("'invoice_no'       => (string) (\$t->invoice_no ?? \$t->id)");
});

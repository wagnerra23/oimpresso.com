<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;

/**
 * SellTranscriptPdfController — PDF server-side do Transcript de venda (Onda 4 R4 C1).
 *
 * Substitui `window.print()` do modal SaleTranscriptPDF.tsx por download PDF real
 * via Spatie Browsershot (Chrome headless). O modal HTML continua existindo no
 * SaleSheet pra preview rápido; este endpoint serve o complementar "Baixar PDF".
 *
 * RESTRIÇÕES Tier 0 (memory/proibicoes.md):
 *  - business_id global scope OBRIGATÓRIO (ADR 0093) — query filtra explicitamente
 *    por business_id antes de findOrFail pra blindar contra cross-tenant.
 *  - Browsershot exige Chrome headless instalado. Hostinger shared NÃO suporta;
 *    fallback 503 estruturado quando classe Browsershot ausente OU PDF render
 *    falhar. Frontend trata 503 ocultando botão (graceful degradation).
 *
 * Refs:
 *  - resources/js/Pages/Sells/_components/SaleTranscriptPDF.tsx (espelho HTML/dados)
 *  - resources/views/sells/transcript.blade.php (template A4 print-friendly)
 *  - tests/Feature/Sells/SellsTranscriptPdfTest.php (cobertura estrutural)
 */
class SellTranscriptPdfController extends Controller
{
    /**
     * GET /sells/{sale}/transcript.pdf
     *
     * Renderiza Blade A4 -> Browsershot Chrome -> attachment download.
     */
    public function show(Request $request, int $saleId): Response|JsonResponse
    {
        // Multi-tenant Tier 0 IRREVOGÁVEL — business_id scope explícito (ADR 0093).
        // Mesmo que Transaction tenha global scope, dobrar a barreira aqui é defesa
        // em profundidade contra withoutGlobalScopes acidental upstream.
        $businessId = (int) ($request->session()->get('user.business_id') ?? 0);

        if ($businessId <= 0) {
            return response()->json([
                'error' => 'Sessão sem business_id — login expirado ou contexto inválido.',
            ], 403);
        }

        $sale = Transaction::where('business_id', $businessId)
            ->where('type', 'sell')
            ->queAListaMostraPara($request->user()) // UC-SIDX-15: mesma regra da lista
            ->with([
                'contact:id,name,supplier_business_name,mobile,tax_number',
                'sell_lines' => fn ($q) => $q->semInsumoDeAdicional(), // UC-MODIF-08
                'sell_lines.product:id,name,sku',
                'payment_lines',
            ])
            ->findOrFail($saleId);

        // Verificar disponibilidade do Browsershot. Hostinger shared não tem Chrome
        // headless; nesse runtime devolvemos 503 estruturado e o frontend esconde
        // o botão de download (degrada pro window.print() do modal HTML).
        if (! class_exists(\Spatie\Browsershot\Browsershot::class)) {
            Log::info('SellTranscriptPdfController: Browsershot indisponível neste runtime', [
                'business_id' => $businessId,
                'sale_id' => $saleId,
            ]);

            return response()->json([
                'error' => 'PDF rendering indisponível neste runtime — use Imprimir do modal Transcript.',
                'reason' => 'browsershot_not_installed',
            ], 503);
        }

        $payload = $this->buildPayload($sale);
        $html = View::make('sells.transcript', ['venda' => $payload])->render();

        try {
            /** @var class-string $browsershot */
            $browsershot = \Spatie\Browsershot\Browsershot::class;
            $pdf = $browsershot::html($html)
                ->format('A4')
                ->margins(20, 15, 20, 15)
                ->showBackground()
                ->emulateMedia('print')
                ->pdf();
        } catch (\Throwable $e) {
            Log::error('SellTranscriptPdfController: render Browsershot falhou', [
                'business_id' => $businessId,
                'sale_id' => $saleId,
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Falha ao gerar PDF — Chrome headless indisponível.',
                'reason' => 'browsershot_render_failed',
            ], 503);
        }

        $filename = 'venda-'.preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $sale->invoice_no).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Sale-Id' => (string) $sale->id,
        ]);
    }

    /**
     * Espelha o shape de TranscriptVenda em SaleTranscriptPDF.tsx pra reuso do mesmo template.
     *
     * @param  Transaction  $sale
     * @return array<string, mixed>
     */
    protected function buildPayload(Transaction $sale): array
    {
        $contact = $sale->contact ?? null;
        $businessId = (int) $sale->business_id;
        $empresa = \App\Services\Sells\EmpresaNoPapel::de($businessId, $sale->location_id ? (int) $sale->location_id : null);
        $forma = app(\App\Services\Sells\FormaDePagamento::class);
        $nomes = $forma->nomesDaEmpresa($businessId);
        $financeiro = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        $recebimentos = $financeiro->recebimentosForaDaVenda($businessId, [(int) $sale->id])[(int) $sale->id] ?? [];
        // `total_paid` não é coluna: o pago é o dos pagamentos, sem o troco, com o que entrou pelo Financeiro.
        $pago = $financeiro->pagoNaTela($businessId, (int) $sale->id,
            (float) collect($sale->payment_lines ?? [])->sum(fn ($p) => ($p->is_return ? -1 : 1) * (float) $p->amount), (float) $sale->final_total);

        $medidas = \App\Services\Sells\MedidasDaLinhaV3::textosDaVenda($businessId, (int) $sale->id); // UC-VSHOW-50
        $lines = collect($sale->sell_lines ?? [])->map(function ($line) use ($medidas) {
            $unit = (float) ($line->unit_price_inc_tax ?? $line->unit_price ?? 0);
            $qty = (float) ($line->quantity ?? 0);

            return [
                'id' => (int) $line->id,
                'product_name' => optional($line->product)->name,
                'product_sku' => optional($line->product)->sku,
                'medida' => $medidas[(int) $line->id] ?? null,
                'quantity' => $qty,
                'unit_price' => $unit,
                'subtotal' => \App\Services\Loja\PrecoPagoDaLinha::total($qty, $unit),
            ];
        })->values()->all();

        $payments = collect($sale->payment_lines ?? [])->map(function ($p) use ($nomes) {
            return [
                'id' => (int) $p->id,
                'amount' => (float) ($p->amount ?? 0),
                'method' => \App\Services\Sells\FormaDePagamento::forma((string) $p->method, (string) $p->transaction_no, $nomes) ?? '—',
                'paid_on' => $p->paid_on ? substr((string) $p->paid_on, 0, 10) : null, // a coluna vem como texto
            ];
        })->values()->all();

        return [
            'id' => (int) $sale->id,
            'invoice_no' => (string) $sale->invoice_no,
            'transaction_date' => (string) $sale->transaction_date,
            'final_total' => (float) $sale->final_total,
            'total_paid' => $pago,
            ...app(\App\Services\Sells\CobrancaDaVenda::class)->de($sale), // UC-VSHOW-49
            'forma_pagamento' => $forma->formas($sale->getRelationValue('payment_lines') ?? [], $recebimentos, $nomes),
            'payment_status' => (string) ($sale->payment_status ?? 'due'),
            'customer_name' => optional($contact)->name,
            'customer_secondary' => optional($contact)->supplier_business_name,
            'customer_doc' => optional($contact)->tax_number,
            'seller_name' => \App\User::find((int) $sale->getAttribute('created_by'))?->nome_exibicao ?: null,
            'lines' => $lines,
            'payments' => $payments,
            'fiscal_label' => null,
            'fiscal_numero' => null,
            'fiscal_serie' => null,
            'fiscal_chave' => null,
            'additional_notes' => (string) ($sale->additional_notes ?? ''),
            'business_name' => $empresa['nome'],
            'business_cnpj' => $empresa['cnpj'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\RecurringBilling\Events\InvoicePaid;
use Throwable;

/**
 * Mensalidade VivaFibro paga → NFS-e (C1-05/06 · ADR 0471 D2).
 *
 * Ouve o InvoicePaid do RecurringBilling (disparado pelo webhook Pix/boleto já validado e
 * deduplicado pelo PaymentGateway/RecurringBilling) e despacha a NFS-e pelo Modules/NFSe. Uma nota
 * por fatura: a marca `nfse_despachada_em` na própria fatura impede a segunda (webhook repetido).
 * Só fatura de assinatura VivaFibro da empresa vendedora; o resto do RecurringBilling não muda.
 * Sem configuração de NFS-e na vendedora, não emite e registra aviso (nunca inventa alíquota).
 */
class EmitirNfseDaMensalidadeVivaFibro
{
    public function __construct(private readonly NfseEmissaoService $nfse) {}

    public function handle(InvoicePaid $e): void
    {
        $vendedora = (int) config('vivafibro.empresa_vendedora');
        if ($vendedora <= 0 || $e->businessId !== $vendedora) {
            return;
        }

        $despachar = DB::transaction(function () use ($e) {
            $fatura = DB::table('rb_invoices')->where('business_id', $e->businessId)
                ->where('numero_documento', $e->invoiceRef)->lockForUpdate()->first();
            if ($fatura === null || $fatura->status !== 'paid' || empty($fatura->subscription_id)) {
                return null;
            }
            $meta = json_decode((string) ($fatura->metadata ?? '{}'), true) ?: [];
            if (! empty($meta['nfse_despachada_em'])) {
                return null; // C1-06: webhook repetido não emite a segunda nota
            }
            $sub = DB::table('rb_subscriptions')->where('business_id', $e->businessId)->where('id', (int) $fatura->subscription_id)->first(['metadata']);
            $subMeta = json_decode((string) ($sub->metadata ?? '{}'), true) ?: [];
            if (($subMeta['origem'] ?? null) !== 'vivafibro') {
                return null;
            }
            $meta['nfse_despachada_em'] = now()->toIso8601String();
            DB::table('rb_invoices')->where('id', $fatura->id)->update(['metadata' => json_encode($meta), 'updated_at' => now()]);

            return [$fatura, (int) ($subMeta['associacao_id'] ?? 0)];
        });
        if ($despachar === null) {
            return;
        }
        [$fatura, $associacaoId] = $despachar;

        $config = NfseProviderConfig::withoutGlobalScopes() // SUPERADMIN: listener fora de request; empresa explícita.
            ->where('business_id', $vendedora)->whereNull('deleted_at')->first();
        if ($config === null || $config->aliquota_iss === null) {
            Log::warning('vivafibro.nfse.sem_configuracao', ['business_id' => $vendedora, 'invoice_id' => (int) $fatura->id]);

            return;
        }
        $assoc = DB::table('assoc_associacoes')->where('business_id', $vendedora)->where('id', $associacaoId)->first(['nome', 'cnpj']);
        $cnpj = preg_replace('/\D/', '', (string) ($assoc->cnpj ?? ''));

        try {
            $payload = $this->nfse->montarPayload([
                'competencia' => now()->format('Y-m'),
                'tomador_nome' => (string) ($assoc->nome ?? 'Associação'),
                'tomador_cnpj' => $cnpj !== '' ? $cnpj : null,
                'descricao' => (string) config('vivafibro.nfse.descricao'),
                'lc116_codigo' => (string) ($config->lc116_codigo_default ?: config('vivafibro.nfse.item_lista_servico')),
                'valor_servicos' => (float) $fatura->valor,
                'aliquota_iss' => (float) $config->aliquota_iss,
                'iss_retido' => false,
            ], $vendedora);
            $this->nfse->despacharEmissaoAsync($payload);
        } catch (Throwable $t) {
            Log::error('vivafibro.nfse.falhou', ['business_id' => $vendedora, 'invoice_id' => (int) $fatura->id, 'erro' => $t->getMessage()]);
        }
    }
}

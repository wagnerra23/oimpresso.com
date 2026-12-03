<?php

declare(strict_types=1);

namespace Modules\Associacoes\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\RecurringBilling\Events\InvoicePaid;
use Throwable;

/**
 * Mensalidade VivaFibro paga → NFS-e (C1-05/06 · ADR 0476 D2).
 *
 * Ouve o InvoicePaid do RecurringBilling (disparado pelo webhook Pix/boleto já validado e
 * deduplicado pelo PaymentGateway/RecurringBilling) e despacha a NFS-e pelo Modules/NFSe. Uma nota
 * por fatura: a marca `nfse_despachada_em` na própria fatura impede a segunda (webhook repetido).
 * Só fatura de assinatura VivaFibro da empresa vendedora; o resto do RecurringBilling não muda.
 * A marca só é gravada DEPOIS de conferir a configuração e despachar com sucesso, sob o mesmo
 * lockForUpdate da fatura: sem configuração de NFS-e na vendedora (ou se o despacho falhar), não
 * emite, registra aviso e NÃO marca. A nova tentativa é real: o `vivafibro:ciclo` da madrugada chama
 * {@see self::reprocessarPendentes()}, que passa de novo por este mesmo handle (mesmo lock, mesma marca)
 * cada fatura paga de assinatura VivaFibro ainda sem `nfse_despachada_em`. Nunca inventa alíquota.
 *
 * Despachar não é emitir: a marca guarda também a chave de idempotência da nota (`nfse_idempotency`).
 * Se o job do NFSe falhar de vez (linha `erro` em nfse_emissoes com essa chave), o reprocessamento tira a
 * marca e tenta de novo — o NFSe reaproveita a mesma linha `erro` pela chave, então não nasce nota em
 * dobro. Linha `processando` (timeout: a nota pode ter sido aceita) ou `emitida` nunca é reenviada.
 */
class EmitirNfseDaMensalidadeVivaFibro
{
    public function __construct(private readonly NfseEmissaoService $nfse) {}

    /**
     * Nova tentativa das notas pendentes: fatura paga de assinatura VivaFibro sem a marca. Cada uma passa
     * pelo handle (lock + marca), então nunca sai a segunda nota da mesma fatura.
     *
     * @return int faturas reprocessadas
     */
    public function reprocessarPendentes(int $vendedora): int
    {
        if ($vendedora <= 0 || $vendedora !== (int) config('vivafibro.empresa_vendedora')) {
            return 0;
        }
        $assinaturas = DB::table('rb_subscriptions')->where('business_id', $vendedora)->get(['id', 'metadata'])
            ->filter(fn ($s) => ((json_decode((string) ($s->metadata ?? '{}'), true) ?: [])['origem'] ?? null) === 'vivafibro')
            ->pluck('id')->all();
        if ($assinaturas === []) {
            return 0;
        }
        $pendentes = DB::table('rb_invoices')->where('business_id', $vendedora)->where('status', 'paid')
            ->whereIn('subscription_id', $assinaturas)
            ->where(fn ($q) => $q->whereNull('metadata')->orWhere('metadata', 'not like', '%nfse_despachada_em%'))
            ->orderBy('id')->get(['numero_documento', 'valor', 'pago_em']);
        // marcadas cujo job falhou de vez: tira a marca e entram de novo
        $marcadas = DB::table('rb_invoices')->where('business_id', $vendedora)->where('status', 'paid')
            ->whereIn('subscription_id', $assinaturas)->where('metadata', 'like', '%nfse_idempotency%')
            ->get(['id', 'numero_documento', 'valor', 'pago_em', 'metadata']);
        $chaves = [];
        foreach ($marcadas as $f) {
            $chave = (string) ((json_decode((string) $f->metadata, true) ?: [])['nfse_idempotency'] ?? '');
            if ($chave !== '') {
                $chaves[$chave] = $f;
            }
        }
        $falhas = $chaves === [] ? [] : NfseEmissao::withoutGlobalScopes() // SUPERADMIN: cron da vendedora; empresa explícita.
            ->where('business_id', $vendedora)->where('status', 'erro')->whereIn('idempotency_key', array_keys($chaves))
            ->pluck('idempotency_key')->all();
        foreach ($falhas as $chave) {
            $f = $chaves[$chave];
            $meta = json_decode((string) $f->metadata, true) ?: [];
            unset($meta['nfse_despachada_em'], $meta['nfse_idempotency']);
            DB::table('rb_invoices')->where('id', $f->id)->update(['metadata' => json_encode($meta), 'updated_at' => now()]);
            $pendentes->push($f);
        }

        foreach ($pendentes as $f) {
            $this->handle(new InvoicePaid($vendedora, (string) $f->numero_documento, (float) $f->valor, $f->pago_em ? substr((string) $f->pago_em, 0, 10) : now()->toDateString()));
        }

        return $pendentes->count();
    }

    public function handle(InvoicePaid $e): void
    {
        $vendedora = (int) config('vivafibro.empresa_vendedora');
        if ($vendedora <= 0 || $e->businessId !== $vendedora) {
            return;
        }

        DB::transaction(function () use ($e, $vendedora): void {
            $fatura = DB::table('rb_invoices')->where('business_id', $e->businessId)
                ->where('numero_documento', $e->invoiceRef)->lockForUpdate()->first();
            if ($fatura === null || $fatura->status !== 'paid' || empty($fatura->subscription_id)) {
                return;
            }
            $meta = json_decode((string) ($fatura->metadata ?? '{}'), true) ?: [];
            if (! empty($meta['nfse_despachada_em'])) {
                return; // C1-06: webhook repetido não emite a segunda nota
            }
            $sub = DB::table('rb_subscriptions')->where('business_id', $e->businessId)->where('id', (int) $fatura->subscription_id)->first(['metadata']);
            $subMeta = json_decode((string) ($sub->metadata ?? '{}'), true) ?: [];
            if (($subMeta['origem'] ?? null) !== 'vivafibro') {
                return;
            }
            $associacaoId = (int) ($subMeta['associacao_id'] ?? 0);

            $config = NfseProviderConfig::withoutGlobalScopes() // SUPERADMIN: listener fora de request; empresa explícita.
                ->where('business_id', $vendedora)->whereNull('deleted_at')->first();
            if ($config === null || $config->aliquota_iss === null) {
                // sem marca: configurada a NFS-e, a próxima entrega do evento emite
                Log::warning('vivafibro.nfse.sem_configuracao', ['business_id' => $vendedora, 'invoice_id' => (int) $fatura->id]);

                return;
            }
            $assoc = DB::table('assoc_associacoes')->where('business_id', $vendedora)->where('id', $associacaoId)->first(['nome', 'cnpj']);
            $cnpj = preg_replace('/\D/', '', (string) ($assoc->cnpj ?? ''));

            try {
                $payload = $this->nfse->montarPayload([
                    // A idempotência do NFSe é hash(empresa, CNPJ do tomador, valor, descrição, competência):
                    // competência = mês do PAGAMENTO da fatura e descrição com o número da fatura, para que
                    // duas mensalidades de mesmo valor nunca colidam (reprocessadas no mesmo dia ou não).
                    'competencia' => Carbon::parse((string) ($fatura->pago_em ?: $e->paidAt))->format('Y-m'),
                    'tomador_nome' => (string) ($assoc->nome ?? 'Associação'),
                    'tomador_cnpj' => $cnpj !== '' ? $cnpj : null,
                    'descricao' => (string) config('vivafibro.nfse.descricao').' — fatura '.$fatura->numero_documento,
                    'lc116_codigo' => (string) ($config->lc116_codigo_default ?: config('vivafibro.nfse.item_lista_servico')),
                    'valor_servicos' => (float) $fatura->valor,
                    'aliquota_iss' => (float) $config->aliquota_iss,
                    'iss_retido' => false,
                ], $vendedora);
                $this->nfse->despacharEmissaoAsync($payload);
            } catch (Throwable $t) {
                Log::error('vivafibro.nfse.falhou', ['business_id' => $vendedora, 'invoice_id' => (int) $fatura->id, 'erro' => $t->getMessage()]);

                return; // sem marca: tenta de novo
            }

            // despachou: só agora a fatura fica marcada (uma NFS-e por fatura)
            $meta['nfse_despachada_em'] = now()->toIso8601String();
            $meta['nfse_idempotency'] = $payload->idempotencyKey();
            DB::table('rb_invoices')->where('id', $fatura->id)->update(['metadata' => json_encode($meta), 'updated_at' => now()]);
        });
    }
}

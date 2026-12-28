<?php

declare(strict_types=1);

namespace Modules\NFSe\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Support\DocumentoDoCliente;
use Modules\RecurringBilling\Services\NotaDaFatura;
use Modules\RecurringBilling\Services\RegistrosDaCobrancaRecorrente;
use Throwable;

/**
 * Fatura recorrente paga → NFS-e (US-RECURRINGBILLING-004), para qualquer empresa.
 *
 * Generaliza o desenho de `Modules/Associacoes/Listeners/EmitirNfseDaMensalidadeVivaFibro`:
 *   - qual nota sai é decidido por {@see NotaDaFatura} (a assinatura sobrepõe o plano; sem os
 *     dois, nada) — o MESMO resolvedor que a NF-e ao receber usa;
 *   - uma nota por fatura: sob `lockForUpdate` da fatura, a marca `nfse_despachada_em` +
 *     `nfse_idempotency` só é gravada DEPOIS de despachar; webhook repetido não emite a segunda;
 *   - nunca inventa alíquota nem código de serviço: sem alíquota na config de NFS-e da empresa,
 *     ou sem serviço (nem na assinatura, nem no plano, nem o padrão da config) → aviso e NÃO marca;
 *   - o que não saiu fica com `nfse_pendente_desde` e volta pelo {@see self::reprocessarPendentes()}
 *     (comando `nfse:fatura-recorrente-pendentes`, diário). Só essas voltam: ligar a flag NÃO emite
 *     nota retroativa de fatura paga antes dela.
 *
 * Assinatura de origem `vivafibro` é IGNORADA aqui: a VivaFibro tem listener próprio (empresa
 * vendedora, tomador = associação, não o contato). Dois listeners na mesma fatura dariam nota em dobro.
 *
 * Flag por empresa, padrão desligada: `fiscal.nfse_fatura_recorrente_business_ids` (env
 * `NFSE_FATURA_RECORRENTE_BIZ`, lista de business_id) ou a função `nota_automatica` da empresa. Ligar é decisão [W].
 */
class EmitirNfseDaFaturaRecorrente
{
    public const PENDENTE = 'nfse_pendente_desde';

    public function __construct(
        private readonly NfseEmissaoService $nfse,
        private readonly RegistrosDaCobrancaRecorrente $rb,
        private readonly NotaDaFatura $nota,
    ) {}

    public static function ligadaPara(int $businessId): bool
    {
        return $businessId > 0 && (in_array($businessId, array_map('intval', (array) config('fiscal.nfse_fatura_recorrente_business_ids', [])), true)
            || app(FuncoesDaMensalidade::class)->ligada($businessId, 'nota_automatica'));
    }

    /** @return list<int> as da lista do servidor e as que ligaram `nota_automatica` na tela da mensalidade. */
    public static function empresas(): array
    {
        return array_values(array_unique(array_merge(array_map('intval', (array) config('fiscal.nfse_fatura_recorrente_business_ids', [])),
            app(FuncoesDaMensalidade::class)->empresasCom('nota_automatica'))));
    }

    public function handle(InvoicePaid $e): void
    {
        if (! self::ligadaPara($e->businessId)) {
            return;
        }

        DB::transaction(function () use ($e): void {
            $fatura = $this->rb->faturaPorNumeroComTrava($e->businessId, $e->invoiceRef);
            if ($fatura === null || $fatura->status !== 'paid' || empty($fatura->subscription_id)) {
                return; // avulsa ou não paga: não é desta nota
            }
            $meta = json_decode((string) ($fatura->metadata ?? '{}'), true) ?: [];
            if (! empty($meta['nfse_despachada_em'])) {
                return; // webhook repetido não emite a segunda nota
            }
            $referencia = Carbon::parse((string) ($fatura->vencimento ?: $e->paidAt));
            $nota = $this->nota->daAssinatura($e->businessId, (int) $fatura->subscription_id, $referencia);
            if ($nota['tipo'] !== 'nfse' || $nota['origem_assinatura'] === 'vivafibro') {
                return;
            }

            $config = NfseProviderConfig::withoutGlobalScopes() // SUPERADMIN: listener fora de request; empresa explícita.
                ->where('business_id', $e->businessId)->whereNull('deleted_at')->first();
            $servico = $nota['servico'] ?? ($config?->lc116_codigo_default ?: null);
            if ($config === null || $config->aliquota_iss === null || $servico === null) {
                Log::warning('rb.nfse.sem_configuracao', ['business_id' => $e->businessId, 'invoice_id' => (int) $fatura->id]);
                $this->marcarPendente((int) $fatura->id, $meta);

                return;
            }

            $tomador = DB::table('contacts')->where('business_id', $e->businessId)
                ->where('id', $nota['contact_id'] ?? $fatura->contact_id)->first(['name', DB::raw(DocumentoDoCliente::sql().' as documento'), 'email']);
            $doc = preg_replace('/\D/', '', (string) ($tomador->documento ?? ''));
            $descricao = $nota['descricao'] ?? $this->nota->renderizar('Mensalidade de {mes} de {ano}', $referencia, '');

            try {
                $payload = $this->nfse->montarPayload([
                    // Idempotência do NFSe = hash(empresa, tomador, valor, descrição, competência): o número
                    // da fatura na descrição separa duas mensalidades de mesmo valor e mesmo mês.
                    'competencia' => Carbon::parse((string) ($fatura->pago_em ?: $e->paidAt))->format('Y-m'),
                    'tomador_nome' => (string) ($tomador->name ?? $nota['cliente'] ?? 'Cliente'),
                    'tomador_cnpj' => strlen($doc) === 14 ? $doc : null,
                    'tomador_cpf' => strlen($doc) === 11 ? $doc : null,
                    'tomador_email' => $tomador->email ?? null,
                    'descricao' => $descricao.' — fatura '.$fatura->numero_documento
                        // US-RB-072: o número do pedido do cliente, quando o contrato tem um, também sai na nota.
                        .(empty($meta['pedido_do_cliente']) ? '' : ' — pedido '.$meta['pedido_do_cliente']),
                    'lc116_codigo' => $servico,
                    'valor_servicos' => (float) $fatura->valor,
                    'aliquota_iss' => (float) $config->aliquota_iss,
                    'iss_retido' => false,
                ], $e->businessId);
                $this->nfse->despacharEmissaoAsync($payload);
            } catch (Throwable $t) {
                Log::error('rb.nfse.falhou', ['business_id' => $e->businessId, 'invoice_id' => (int) $fatura->id, 'erro' => $t->getMessage()]);
                $this->marcarPendente((int) $fatura->id, $meta);

                return;
            }

            unset($meta[self::PENDENTE]);
            $meta['nfse_despachada_em'] = now()->toIso8601String();
            $meta['nfse_idempotency'] = $payload->idempotencyKey();
            $this->rb->gravarMetadataDaFatura((int) $fatura->id, json_encode($meta));
        });
    }

    /**
     * Nova tentativa: faturas da empresa marcadas `nfse_pendente_desde` e as despachadas cujo job do
     * NFSe falhou de vez (linha `erro` com a mesma chave — o NFSe a reaproveita, não nasce nota em
     * dobro). `processando`/`emitida` nunca são reenviadas. Cada uma passa pelo handle (lock + marca).
     *
     * @return int faturas reprocessadas
     */
    public function reprocessarPendentes(int $businessId): int
    {
        if (! self::ligadaPara($businessId)) {
            return 0;
        }
        $assinaturas = $this->rb->assinaturasDaEmpresa($businessId, ['id'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($assinaturas === []) {
            return 0;
        }
        $pendentes = $this->rb->faturasPagasComTermoNoMetadata($businessId, $assinaturas, self::PENDENTE, ['id', 'numero_documento', 'valor', 'pago_em', 'metadata'])
            ->filter(fn ($f) => empty((json_decode((string) $f->metadata, true) ?: [])['nfse_despachada_em']));

        $chaves = [];
        foreach ($this->rb->faturasPagasComTermoNoMetadata($businessId, $assinaturas, 'nfse_idempotency', ['id', 'numero_documento', 'valor', 'pago_em', 'metadata']) as $f) {
            $chave = (string) ((json_decode((string) $f->metadata, true) ?: [])['nfse_idempotency'] ?? '');
            if ($chave !== '') {
                $chaves[$chave] = $f;
            }
        }
        $falhas = $chaves === [] ? [] : NfseEmissao::withoutGlobalScopes() // SUPERADMIN: comando por empresa; empresa explícita.
            ->where('business_id', $businessId)->where('status', 'erro')->whereIn('idempotency_key', array_keys($chaves))
            ->pluck('idempotency_key')->all();
        foreach ($falhas as $chave) {
            $f = $chaves[$chave];
            $meta = json_decode((string) $f->metadata, true) ?: [];
            unset($meta['nfse_despachada_em'], $meta['nfse_idempotency']);
            $this->rb->gravarMetadataDaFatura((int) $f->id, json_encode($meta));
            $pendentes->push($f);
        }

        foreach ($pendentes as $f) {
            $this->handle(new InvoicePaid($businessId, (string) $f->numero_documento, (float) $f->valor, $f->pago_em ? substr((string) $f->pago_em, 0, 10) : now()->toDateString()));
        }

        return $pendentes->count();
    }

    /** @param array<string, mixed> $meta */
    private function marcarPendente(int $faturaId, array $meta): void
    {
        if (empty($meta[self::PENDENTE])) {
            Log::warning('rb.nfse.pendente', ['invoice_id' => $faturaId]);
            $meta[self::PENDENTE] = now()->toIso8601String();
            $this->rb->gravarMetadataDaFatura($faturaId, json_encode($meta));
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Observers;

use App\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Services\UmaPorVez;

/**
 * ServiceOrderObserver — Auto-faturar OS OficinaAuto → Venda derivada quando status terminal.
 *
 * Extensão da integração Vendas × Oficina (ADR 0192 · A1 KB-9.75) pra cobrir
 * `Modules\OficinaAuto\Entities\ServiceOrder` (vertical caçamba/automotivo polido
 * nível 9.5) além do `Modules\Repair\Entities\JobSheet` (Repair shared genérico).
 *
 * Trigger: hook `updated` quando `status` transiciona pra `'concluida'` (terminal
 * de sucesso). NÃO dispara em `'cancelada'` (sem cobrança) nem `'recolhida'`
 * (apenas movimentação física da caçamba sem venda automática).
 *
 * Cria Transaction (type=sell · source='oficina' · os_ref='SO-{id}') herdando
 * business_id da OS (multi-tenant Tier 0 ADR 0093 IRREVOGÁVEL). Atualiza
 * `service_orders.transaction_id` pra completar o 1-1 ADR 0137 §"Escopo arquitetural V0".
 *
 * Idempotência (defesa-em-profundidade):
 *   (a) skip se `$so->transaction_id !== null` (já tem venda derivada)
 *   (b) skip se Transaction::where('os_ref', "SO-{id}")->where('business_id', X) existe
 *
 * Cálculo `final_total` (locação erradicada — ADR 0265, só fluxo de reparo):
 *   - manutenção (order_type='manutencao'): `sum(items.valor_total)` agregando peças +
 *     mão-de-obra + serviços terceiros via `ServiceOrder::items()` hasMany (US-OFICINA-027
 *     2026-05-26 · ADR 0194 §"Critério validação"). Backward compat: OS sem items lançados
 *     ainda gera Transaction com final_total=0 (Wagner edita manual — comportamento legacy).
 *
 * Distinção `os_ref` vs Repair JobSheet:
 *   - JobSheet (Repair shared): `os_ref="OS-{id}"`
 *   - ServiceOrder (OficinaAuto vertical): `os_ref="SO-{id}"`
 *   Permite frontend distinguir vertical OficinaAuto vs shared Repair se necessário.
 *
 * Registrado no boot do OficinaAutoServiceProvider:
 *   ServiceOrder::observe(ServiceOrderObserver::class);
 *
 * @see memory/decisions/0192-auto-faturar-os-venda-jobsheet-observer.md
 * @see memory/decisions/0137-modules-oficinaauto-qualificada.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see Modules/Repair/Observers/JobSheetObserver.php (pattern mãe)
 */
class ServiceOrderObserver
{
    public function __construct(private readonly \Modules\OficinaAuto\Services\Recursos\GanchosDaOs $ganchos) {}

    /** Funções por empresa (RecursosDaOficina): com tudo desligado, estes ganchos não fazem nada. */
    public function updating(ServiceOrder $so): void
    {
        UmaPorVez::antesDeGravar($so);
        $this->ganchos->antesDeSalvar($so);
    }

    public function created(ServiceOrder $so): void
    {
        $this->ganchos->aoCriar($so);
    }

    public function deleting(ServiceOrder $so): void
    {
        $this->ganchos->antesDeExcluir($so);
    }

    public function updated(ServiceOrder $so): void
    {
        // Só age quando status mudou (filtragem cedo · skip noise).
        if (! $so->wasChanged('status')) {
            return;
        }

        // Wave 4.2 US-OFICINA-014 — Quando OS entra em `orcamento`, dispara Job que envia
        // link público + PIN via WhatsApp pra cliente aprovar/rejeitar. Best-effort: falha
        // de Job NÃO bloqueia fluxo da oficina. Service+Controller+Page já existem desde
        // PR antecedente (US-OFICINA-006); este hook completa o wire-up automático.
        // Idempotência interna do Job (cache key) protege contra trigger duplo.
        if ($so->status === 'orcamento') {
            \Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob::dispatch(
                (int) $so->business_id,
                (int) $so->id,
            )->afterCommit(); // a OS pode estar sendo gravada numa transação: o envio lê o que ficou valendo
            // continua processando — não bloqueia outras transições subsequentes
        }

        // Só dispara auto-faturar Transaction em terminal de SUCESSO (`concluida`).
        // NÃO em cancelada/recolhida/orcamento.
        if ($so->status === 'aprovada') {
            $this->ganchos->aoAprovar($so);
        }

        if ($so->status === 'concluida') {
            DB::transaction(fn () => $this->gerarVenda($so));
        }
    }

    /** Uma venda por OS, também quando várias telas concluem no mesmo instante. */
    private function gerarVenda(ServiceOrder $so): void
    {
        // Idempotência (a): a venda já ligada, lida com a OS travada até a venda desta tela ficar gravada.
        $jaLigada = ServiceOrder::query()->where('business_id', $so->business_id)->whereKey($so->id)->lockForUpdate()->value('transaction_id');
        if ($so->transaction_id !== null || $jaLigada !== null) {
            $so->transaction_id ??= $jaLigada;
            $so->syncOriginalAttribute('transaction_id');

            return;
        }

        // Idempotência (b): defesa-em-profundidade via os_ref.
        $osRef = $this->buildOsRef($so);
        $exists = Transaction::where('business_id', $so->business_id)
            ->where('os_ref', $osRef)
            ->when($this->ganchos->controla($so), fn ($q) => $q->where('status', '!=', 'cancelled')) // venda desfeita não conta
            ->exists();

        if ($exists) {
            Log::info('ServiceOrderObserver: skip · Transaction derivada já existe', [
                'os_ref' => $osRef,
                'service_order_id' => $so->id,
                'business_id' => $so->business_id,
            ]);

            return;
        }

        // Resolve contact_id: prefere SO direto · fallback Vehicle owner.
        $contactId = $so->contact_id ?? $so->vehicle?->contact_id;
        if ($contactId === null) {
            Log::warning('ServiceOrderObserver: skip · sem contact_id resolvível (SO+Vehicle ambos NULL)', [
                'service_order_id' => $so->id,
                'vehicle_id' => $so->vehicle_id,
            ]);

            return;
        }

        // Função `venda`/`cobranca` por empresa: venda com as peças em linha, no mesmo valor.
        if ($this->ganchos->cobrar($so, [
            'business_id' => $so->business_id, 'contact_id' => $contactId, 'type' => 'sell', 'status' => 'final',
            'sub_type' => null, 'payment_status' => 'due', 'source' => 'oficina', 'os_ref' => $osRef,
            'transaction_date' => $so->delivered_at ?? $so->completed_at ?? Carbon::now(),
            'created_by' => $this->quemConcluiu((int) $so->business_id),
        ])) {
            return;
        }

        // Compute final_total: reparo soma items (peças + mão-de-obra); 0 se sem items (manual depois).
        $finalTotal = $this->computeFinalTotal($so);

        try {
            $tx = Transaction::create([
                'business_id' => $so->business_id,
                'location_id' => null,
                'contact_id' => $contactId,
                'type' => 'sell',
                'status' => 'final',
                'sub_type' => null,
                'payment_status' => 'due',
                'source' => 'oficina',
                'os_ref' => $osRef,
                'final_total' => $finalTotal,
                'total_before_tax' => $finalTotal,
                'transaction_date' => $so->delivered_at ?? $so->completed_at ?? Carbon::now(),
                'created_by' => $this->quemConcluiu((int) $so->business_id),
            ]);

            // Completa o 1-1 ADR 0137 §"Escopo arquitetural V0".
            $so->transaction_id = $tx->id;
            $so->saveQuietly(); // saveQuietly evita re-trigger Observer (infinite loop guard)

            // P0-2 — baixa de estoque das peças da OS (análise tela-venda × oficina 2026-06-04).
            // Ancorado no mesmo caminho once-only do faturamento (transaction_id agora linkado),
            // então uma 2ª conclusão não re-baixa. Falha de baixa NÃO desfaz o faturamento.
            try {
                $itens = app(\Modules\OficinaAuto\Services\ServiceOrderItemService::class);
                $baixados = $itens->baixarEstoqueConclusao((int) $so->business_id, (int) $so->id);
                $this->ganchos->depoisDaVenda($so, $tx, $itens);

                if ($baixados > 0) {
                    Log::info('ServiceOrderObserver: estoque baixado na conclusão da OS', [
                        'service_order_id' => $so->id,
                        'business_id' => $so->business_id,
                        'itens_baixados' => $baixados,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('ServiceOrderObserver: falha ao baixar estoque na conclusão (faturamento preservado)', [
                    'service_order_id' => $so->id,
                    'business_id' => $so->business_id,
                    'error' => $e->getMessage(),
                ]);
            }

            Log::info('ServiceOrderObserver: Transaction derivada criada · transaction_id linkado', [
                'transaction_id' => $tx->id,
                'os_ref' => $osRef,
                'service_order_id' => $so->id,
                'business_id' => $so->business_id,
                'contact_id' => $contactId,
                'final_total' => $finalTotal,
                'order_type' => $so->order_type,
            ]);
        } catch (\Throwable $e) {
            // Não bloqueia transição status se Transaction create falhar.
            Log::error('ServiceOrderObserver: falha ao criar Transaction derivada', [
                'os_ref' => $osRef,
                'service_order_id' => $so->id,
                'business_id' => $so->business_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildOsRef(ServiceOrder $so): string
    {
        return "SO-{$so->id}";
    }

    private function computeFinalTotal(ServiceOrder $so): float
    {
        // Locação erradicada (ADR 0265): só existe o caminho de reparo.
        // order_type='manutencao' (Martinho sub-vertical 4 mecânica pesada CNAE 4520 — ADR 0194):
        // soma valor_total de todos itens (peça + mão-de-obra + serviço terceiro) via
        // hasMany ServiceOrder::items() — schema oficina_service_order_items entregue em
        // Wave 27 G1 (migration 2026_05_17_000010). Accessor `total_items` retorna float
        // já arredondado decimal:2.
        //
        // OS sem items lançados retorna 0.0 — backward compat com comportamento legacy
        // (Wagner edita Transaction manual depois). Pós-UI Wave 2, mecânico lança peças
        // pela tela e o cálculo fecha automático.
        $total = $so->total_items;

        if ($total > 0) {
            Log::info('ServiceOrderObserver: final_total recalculado via items()', [
                'service_order_id' => $so->id,
                'business_id' => $so->business_id,
                'items_total' => $total,
            ]);
        }

        return $total;
    }

    /** Quem está logado, se for da empresa; em fila ou importação, o dono dela. Nunca usuário de outra empresa. */
    private function quemConcluiu(int $businessId): int
    {
        $user = auth()->user();
        if ($user instanceof \App\User && (int) $user->business_id === $businessId) {
            return (int) $user->id;
        }

        return (int) (\Illuminate\Support\Facades\DB::table('business')->where('id', $businessId)->value('owner_id') ?: 1);
    }
}

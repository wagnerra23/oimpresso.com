<?php

declare(strict_types=1);

namespace Modules\Repair\Observers;

use App\Domain\Fsm\SideEffects\LiberarReserva;
use App\Domain\Fsm\SideEffects\ReservarEstoque;
use App\Services\Sells\VendaNaoCancelavelException;
use App\Services\Suprimentos\SeriesDaOs;
use App\Transaction;
use App\Support\Privacy\PiiRedactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Entities\RepairStatus;
use Modules\Repair\Services\VendaDaOs;

/**
 * JobSheetObserver — Auto-faturar OS → Venda derivada quando OS entregue.
 *
 * Onda 2 do plano F3 Integração Vendas × Oficina (A1 KB-9.75).
 *
 * Trigger: hook `updated` quando `status_id` transiciona pra RepairStatus com
 * `is_completed_status === true` (canonical "Pronto/Entregue" multi-vertical).
 * Per ADR 0192 + decisão Wagner 2026-05-25, dispara apenas em conclusão
 * terminal (cliente buscou OS · dinheiro entrou) — conservador.
 *
 * Cria Transaction (type=sell · source='oficina' · os_ref='OS-{id}') herdando
 * business_id da OS (multi-tenant Tier 0 ADR 0093 IRREVOGÁVEL).
 *
 * Idempotência: skip se Transaction ATIVA já existe pra essa OS, via 2 chaves
 * (defesa-em-profundidade):
 *   (a) `repair_job_sheet_id = $jobSheet->id` (FK UPOS legacy desde 2020-08)
 *   (b) `os_ref = "OS-{$jobSheet->id}"` (string canonical UI cross-link · ADR 0192)
 * Ambas scopadas por `business_id` pra impedir cross-tenant.
 * Filtro `whereNull('cancelled_at')` ignora cancelamentos prévios (reverse hook)
 * pra permitir re-completion criar NOVA Transaction (ADR 0192 follow-up).
 *
 * Reverse hook (ADR 0192 follow-up · 2026-05-25 review trigger):
 *   OS terminal → não-terminal (reaberta) → marca Transaction derivada como
 *   cancelada (`cancelled_at = now()`) preservando audit trail · NÃO delete.
 *   Caminho B' (cancelled_at TIMESTAMP NULL) escolhido sobre Caminho A
 *   (SoftDeletes) porque `Transaction` UPOS legacy não usa trait e Caminho B
 *   (status='cancelled') exigiria ALTER TABLE no ENUM rígido.
 *   Desde 2026-12-21 o cancelamento é o do núcleo (`CancelamentoDaVenda`): além do
 *   `cancelled_at`, marca `status = cancelled`, devolve as peças e cancela o título.
 *
 * Valor e estoque da venda: `Modules\Repair\Services\VendaDaOs` (serviço + peças, com baixa).
 *
 * OS sem nota fiscal vira venda mesmo assim (`fiscal: {}` vazio · sem badge
 * SEFAZ na UI) — fluxo informal não bloqueia auto-faturar (Wagner 2026-05-25).
 *
 * Registrado no boot do RepairServiceProvider:
 *   JobSheet::observe(JobSheetObserver::class);
 *
 * @see memory/decisions/0192-auto-faturar-os-venda-jobsheet-observer.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/sessions/2026-05-25-plano-f3-integracao-vendas-oficina.md
 */
class JobSheetObserver
{
    public function updated(JobSheet $jobSheet): void
    {
        // UC-JSP-11: peça ou local mudou depois da aprovação; a reserva acompanha.
        if ($jobSheet->wasChanged(['parts', 'location_id'])) {
            app(ReservarEstoque::class)->ajustarPelaOs($jobSheet);
        }
        // UC-SUPRI-181: a peça tirada da OS não leva o número com ela.
        if ($jobSheet->wasChanged('parts') && ($sairam = app(SeriesDaOs::class)->acertar((int) $jobSheet->business_id, (int) $jobSheet->getKey(), $jobSheet->quantidadesDasPecas())) !== []) {
            $this->avisar('Com a mudança nas peças da OS, estes números de série voltaram a ficar livres: '.implode(', ', $sairam).'. Confira se é isso mesmo.');
        }

        // Só age quando status_id mudou (filtragem cedo · skip noise).
        if (! $jobSheet->wasChanged('status_id')) {
            return;
        }
        // Ajuste de peça da loja (UC-VLOJ-360): quem cobra, ou não, é App\Services\Loja\AjustesDaLoja, na entrega.
        if ($jobSheet->getAttribute('loja_linha_id') !== null) {
            return;
        }

        // Lookup do novo RepairStatus + check terminal.
        $newStatus = RepairStatus::where('business_id', $jobSheet->business_id)
            ->where('id', $jobSheet->status_id)
            ->first();

        $isTerminal = $newStatus && (bool) $newStatus->is_completed_status;

        // Lookup do status anterior pra detectar transição terminal → não-terminal (reverse).
        $oldStatusId = $jobSheet->getOriginal('status_id');
        $oldStatus = $oldStatusId
            ? RepairStatus::where('business_id', $jobSheet->business_id)
                ->where('id', $oldStatusId)
                ->first()
            : null;
        $wasTerminal = $oldStatus && (bool) $oldStatus->is_completed_status;

        // REVERSE hook (ADR 0192 follow-up): OS reaberta · marca Transaction como cancelada.
        if ($wasTerminal && ! $isTerminal) {
            $this->reverseTransaction($jobSheet);

            return;
        }

        // Nada a fazer se transição não termina em terminal (não-terminal → não-terminal).
        if (! $isTerminal) {
            return;
        }

        // Idempotência: skip se já existe Transaction derivada ATIVA (cancelled_at NULL).
        // Defesa-em-profundidade: 2 chaves (repair_job_sheet_id FK + os_ref string).
        // Filtro whereNull('cancelled_at') permite re-completion pós-cancelamento criar NOVA.
        $osRef = $this->buildOsRef($jobSheet);
        $exists = Transaction::where('business_id', $jobSheet->business_id)
            ->whereNull('cancelled_at')
            ->where(function ($q) use ($jobSheet, $osRef) {
                $q->where('repair_job_sheet_id', $jobSheet->id)
                    ->orWhere('os_ref', $osRef);
            })
            ->exists();

        if ($exists) {
            Log::info('JobSheetObserver: skip · Transaction derivada já existe', [
                'os_ref' => $osRef,
                'job_sheet_id' => $jobSheet->id,
                'business_id' => $jobSheet->business_id,
            ]);

            return;
        }

        try {
            $tx = app(VendaDaOs::class)->criar($jobSheet);

            Log::info('JobSheetObserver: Transaction derivada criada', [
                'transaction_id' => $tx->id,
                'os_ref' => $osRef,
                'job_sheet_id' => $jobSheet->id,
                'business_id' => $jobSheet->business_id,
                'final_total' => $tx->final_total,
            ]);
        } catch (\Throwable $e) {
            // Não bloqueia a mudança de status se a venda falhar. Mas o usuário PRECISA saber:
            // antes isto era só log, e a OS ficava "pronta" sem venda e sem ninguém perceber.
            Log::error('JobSheetObserver: falha ao criar Transaction derivada', [
                'os_ref' => $osRef,
                'job_sheet_id' => $jobSheet->id,
                'business_id' => $jobSheet->business_id,
                'error' => $this->semPii($e->getMessage()),
            ]);
            $this->avisar("A {$osRef} mudou de status, mas a venda dela não foi criada. Lance a venda à mão ou fale com o suporte.");
        }
    }

    /** OS excluída não segura peça (UC-JSP-12). */
    public function deleted(JobSheet $jobSheet): void
    {
        if (Schema::hasTable('stock_reservations')) {
            DB::transaction(fn () => app(LiberarReserva::class)->execute($jobSheet));
        }
        app(SeriesDaOs::class)->soltar((int) $jobSheet->business_id, (int) $jobSheet->getKey());
    }

    private function buildOsRef(JobSheet $jobSheet): string
    {
        return "OS-{$jobSheet->id}";
    }

    /**
     * Marca Transaction derivada como cancelada quando OS é reaberta.
     *
     * Estorno completo (`VendaDaOs::desfazer`): preserva row + audit trail
     * Spatie. Idempotente: já-cancelada vira no-op (whereNull filtra).
     * Multi-tenant Tier 0: filtro `business_id` impede cross-tenant.
     *
     * Não-bloqueante: erro vira Log::error (pattern existente · não interrompe FSM).
     */
    private function reverseTransaction(JobSheet $jobSheet): void
    {
        $osRef = $this->buildOsRef($jobSheet);

        try {
            $tx = Transaction::where('business_id', $jobSheet->business_id)
                ->whereNull('cancelled_at')
                ->where(function ($q) use ($jobSheet, $osRef) {
                    $q->where('repair_job_sheet_id', $jobSheet->id)
                        ->orWhere('os_ref', $osRef);
                })
                ->first();

            if (! $tx) {
                // A venda pode ter sido cancelada antes, pela tela de vendas: o ajuste lá embaixo vale do mesmo jeito.
                Log::info('JobSheetObserver: reverse skip · sem Transaction ativa pra cancelar', [
                    'os_ref' => $osRef,
                    'job_sheet_id' => $jobSheet->id,
                    'business_id' => $jobSheet->business_id,
                ]);
            } else {
                app(VendaDaOs::class)->desfazer($tx);

                Log::info('JobSheetObserver: Transaction derivada cancelada (OS reaberta)', [
                    'transaction_id' => $tx->id,
                    'os_ref' => $osRef,
                    'job_sheet_id' => $jobSheet->id,
                    'business_id' => $jobSheet->business_id,
                ]);
            }
        } catch (VendaNaoCancelavelException $e) {
            // Dinheiro recebido ou nota que não cancela: a venda continua valendo (e o estoque baixado).
            // Concluir de novo não cria outra, porque a venda segue ativa.
            Log::warning('JobSheetObserver: OS reaberta com venda que não cancela · venda mantida', [
                'os_ref' => $osRef,
                'job_sheet_id' => $jobSheet->id,
                'business_id' => $jobSheet->business_id,
            ]);
            $this->avisar("A {$osRef} foi reaberta, mas a venda dela continua valendo (já tem pagamento ou nota). Cancele a venda pela tela de vendas, se for o caso.");
        } catch (\Throwable $e) {
            Log::error('JobSheetObserver: falha ao cancelar Transaction derivada', [
                'os_ref' => $osRef,
                'job_sheet_id' => $jobSheet->id,
                'business_id' => $jobSheet->business_id,
                'error' => $this->semPii($e->getMessage()),
            ]);
            $this->avisar("A {$osRef} foi reaberta, mas a venda dela não foi cancelada. Cancele a venda à mão ou fale com o suporte.");

            return;
        }

        // Sem a venda, a OS aprovada no fluxo volta a segurar a peça, e a concluída a mantém baixada (UC-JSP-12).
        try {
            app(ReservarEstoque::class)->ajustarPelaOs($jobSheet, reaberta: true);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Aviso na próxima tela do usuário. Vai na chave `error` da sessão, que o toast global lê
     * (`HandleInertiaRequests` → `flash.error` → `app.tsx`) mesmo quando o controller também
     * devolve `status` de sucesso — e o erro ganha do sucesso no toast. Fora de requisição
     * (fila, console) não há sessão: fica só o log.
     */
    private function avisar(string $mensagem): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        if (! app()->bound('session')) {
            return;
        }
        session()->flash('error', $mensagem);
    }

    /** A mensagem da exceção pode carregar nome, documento ou telefone do cliente. */
    private function semPii(string $mensagem): string
    {
        return app(PiiRedactor::class)->redact($mensagem);
    }
}

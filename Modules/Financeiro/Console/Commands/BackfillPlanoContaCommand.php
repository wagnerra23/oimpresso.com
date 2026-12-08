<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\ContaAClassificar;

/**
 * Backfill plano_conta_id em fin_titulos NULL.
 *
 * Origem: 2026-05-20 — Wagner reportou DRE em prod zerada porque os 18.054
 * titulos do biz=4 ROTA LIVRE foram criados antes do schema fin_planos_conta
 * (campos plano_conta_id e categoria_id ficaram NULL em todos).
 *
 * Estratégia (Wagner aprovou):
 *  - tipo='receber' AND plano_conta_id IS NULL → '3.1.01.999 Vendas (a classificar)'
 *  - tipo='pagar'   AND plano_conta_id IS NULL → '5.1.99.999 Despesas (a classificar)'
 *
 * Cria as 2 contas idempotentes se não existirem pro biz (so attach se faltar).
 * DRE passa a mostrar dados em vez de R$ [redacted Tier 0] em tudo. Eliana reatribui plano
 * correto via UI quando souber (US-FIN-CATEGORIA-UX backlog).
 *
 * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): --business obrigatório, batch
 * SCOPED. Sem --business, recusa.
 *
 * Uso:
 *   php artisan financeiro:backfill-plano-conta --business=4 --dry
 *   php artisan financeiro:backfill-plano-conta --business=4
 *
 * Idempotente: re-roda só toca rows ainda NULL. Safe pra cron/CI.
 */
class BackfillPlanoContaCommand extends Command
{
    protected $signature = 'financeiro:backfill-plano-conta
        {--business= : ID do business (obrigatório — Tier 0 IRREVOGÁVEL)}
        {--dry : Mostra o que vai fazer sem aplicar}';

    protected $description = 'Backfill plano_conta_id em fin_titulos NULL (DRE depende disso)';

    public function handle(): int
    {
        $businessId = (int) $this->option('business');
        $dry = (bool) $this->option('dry');

        if ($businessId <= 0) {
            $this->error('--business=ID obrigatório (Tier 0 IRREVOGÁVEL — ADR 0093)');
            return self::FAILURE;
        }

        $this->info(($dry ? '[DRY-RUN] ' : '') . "Backfill plano_conta_id em business={$businessId}");

        // 1) Garantir/criar contas "(a classificar)"
        // Fonte única das contas "a classificar" (ADR 0482 D4) — a mesma que o Titulo::creating usa.
        $receitaId = $dry
            ? (ContaAClassificar::existente($businessId, ContaAClassificar::CODIGO_RECEITA) ?? 0)
            : ContaAClassificar::idParaTitulo($businessId, 'receber');
        $despesaId = $dry
            ? (ContaAClassificar::existente($businessId, ContaAClassificar::CODIGO_DESPESA) ?? 0)
            : ContaAClassificar::idParaTitulo($businessId, 'pagar');

        if ($dry) {
            $this->line("  → receita conta ID seria criada (ou existe): {$receitaId}");
            $this->line("  → despesa conta ID seria criada (ou existe): {$despesaId}");
        }

        // 2) Contar quantos titulos vão ser atualizados (sem mexer)
        $countReceber = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereNull('plano_conta_id')
            ->where('status', '!=', 'cancelado')
            ->count();

        $countPagar = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereNull('plano_conta_id')
            ->where('status', '!=', 'cancelado')
            ->count();

        $this->line("  Titulos a backfillar (NULL ainda):");
        $this->line("    receber → " . number_format($countReceber, 0, ',', '.') . " títulos");
        $this->line("    pagar   → " . number_format($countPagar, 0, ',', '.') . " títulos");
        $this->line('    TOTAL   → ' . number_format($countReceber + $countPagar, 0, ',', '.'));

        if ($dry) {
            $this->info('[DRY-RUN] nenhum UPDATE executado. Re-rode sem --dry pra aplicar.');
            return self::SUCCESS;
        }

        if ($countReceber + $countPagar === 0) {
            $this->info('Nada a fazer — todos titulos já têm plano_conta_id.');
            return self::SUCCESS;
        }

        // 3) UPDATE batch (transação)
        DB::transaction(function () use ($businessId, $receitaId, $despesaId) {
            DB::table('fin_titulos')
                ->where('business_id', $businessId)
                ->where('tipo', 'receber')
                ->whereNull('plano_conta_id')
                ->where('status', '!=', 'cancelado')
                ->update(['plano_conta_id' => $receitaId, 'updated_at' => now()]);

            DB::table('fin_titulos')
                ->where('business_id', $businessId)
                ->where('tipo', 'pagar')
                ->whereNull('plano_conta_id')
                ->where('status', '!=', 'cancelado')
                ->update(['plano_conta_id' => $despesaId, 'updated_at' => now()]);
        });

        $this->info("✓ Backfill concluído em business={$businessId}.");
        $this->info("  Eliana pode reatribuir plano correto via UI (/financeiro/plano-contas) ou query SQL.");

        return self::SUCCESS;
    }
}

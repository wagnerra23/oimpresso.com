<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * P-259 · marca para revisão do dono as parcelas a receber MIGRADAS do sistema antigo que, na
 * data do corte, estão em aberto e vencidas há mais de N dias (padrão 30, o corte do pedido P-259).
 *
 * Não muda valor, vencimento nem status: só grava `revisar_migrado_at`. Sem `--aplicar` só conta.
 * Migrado = tem `legacy_id` (o importador do Delphi grava o FINANCEIRO.CODIGO ali).
 */
class MarcarRevisaoMigradoCommand extends Command
{
    protected $signature = 'financeiro:marcar-revisao-migrado
        {--business= : business_id (obrigatório — Tier 0)}
        {--corte= : data do corte da migração (AAAA-MM-DD); padrão hoje}
        {--dias=30 : vencida há mais de N dias na data do corte}
        {--aplicar : grava a marca; sem isto só conta}';

    protected $description = 'Marca para revisão as parcelas migradas vencidas há mais de N dias no corte (P-259)';

    public function handle(): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório.');

            return self::FAILURE;
        }
        $dias = (int) $this->option('dias');
        if ($dias < 1) {
            $this->error('--dias precisa ser 1 ou mais.');

            return self::FAILURE;
        }
        $corte = Carbon::parse($this->option('corte') ?: now()->toDateString())->startOfDay();
        $limite = $corte->copy()->subDays($dias)->toDateString();

        $alvo = fn (): Builder => DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNotNull('legacy_id')
            ->whereNull('deleted_at')
            ->whereNull('revisar_migrado_at')
            ->where('vencimento', '<', $limite);

        $total = $alvo()->count();
        $this->info(sprintf('business %d · corte %s · vencidas antes de %s · %d parcela(s)%s',
            $businessId, $corte->toDateString(), $limite, $total, $this->option('aplicar') ? '' : ' · só contagem, nada gravado'));

        if (! $this->option('aplicar')) {
            return self::SUCCESS;
        }

        $marcadas = $alvo()->update(['revisar_migrado_at' => now(), 'updated_at' => now()]);
        $this->info("Marcadas para revisão: {$marcadas}");

        return self::SUCCESS;
    }
}

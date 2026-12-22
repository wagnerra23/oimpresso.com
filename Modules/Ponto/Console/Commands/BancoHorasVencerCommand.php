<?php

namespace Modules\Ponto\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Entities\BancoHorasMovimento;
use Modules\Ponto\Services\BancoHorasService;

/**
 * Vencimento do banco de horas (CLT Art. 59 §2º/§5º).
 *
 * Crédito mais velho que o prazo de compensação da empresa expira (FIFO), como movimento
 * EXPIRACAO novo no ledger, que é só de inclusão. Uma empresa por vez, com o business_id
 * passado explicitamente ao service (o cron não tem sessão — ADR 0093).
 *
 * Idempotente: o service marca cada expiração com o corte do dia ("FIFO-AAAAMMDD") e o
 * residual já desconta as expirações anteriores; rodar de novo não expira duas vezes.
 *
 * --dry-run faz tudo dentro de uma transação desfeita no fim e imprime, por empresa,
 * quantas expirações sairiam e o saldo (em minutos) antes → depois. Sem nome, sem valor.
 */
class BancoHorasVencerCommand extends Command
{
    protected $signature = 'ponto:banco-horas-vencer
        {--business= : só esta empresa}
        {--dry-run : mostra o impacto sem gravar}';

    protected $description = 'Expira créditos do banco de horas vencidos (FIFO, CLT Art. 59 §2º/§5º), por empresa. Idempotente; --dry-run mostra o impacto sem gravar.';

    public function handle(BancoHorasService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $empresas = $this->empresas($this->option('business') !== null ? (int) $this->option('business') : null);

        $this->line($dryRun ? '[DRY-RUN — nada será gravado] Vencimento do banco de horas' : 'Vencimento do banco de horas');

        $linhas = [];
        $falhas = 0;

        foreach ($empresas as $businessId) {
            $antes = $this->retrato($businessId);
            $minutos = 0;
            $erro = null;

            // Desfaz só a transação deste comando, nunca uma de quem o chamou.
            $nivel = DB::transactionLevel();
            if ($dryRun) {
                DB::beginTransaction();
            }

            try {
                $minutos = (int) $service->expirarSaldosAntigos($businessId);
                $depois = $this->retrato($businessId);
            } catch (\Throwable $e) {
                $erro = $e->getMessage();
                $depois = $antes;
                $falhas++;
                Log::error('ponto.banco_horas.vencer.falhou', [
                    'business_id' => $businessId,
                    'erro'        => $erro,
                ]);
            } finally {
                if ($dryRun) {
                    while (DB::transactionLevel() > $nivel) {
                        DB::rollBack();
                    }
                }
            }

            $expiracoes = $depois['expiracoes'] - $antes['expiracoes'];

            Log::info('ponto.banco_horas.vencer.empresa', [
                'business_id'      => $businessId,
                'dry_run'          => $dryRun,
                'expiracoes'       => $expiracoes,
                'minutos_expirados' => $minutos,
                'falhou'           => $erro !== null,
            ]);

            $linhas[] = [
                $businessId,
                $antes['com_saldo'],
                $expiracoes,
                $minutos,
                $antes['saldo'] . ' → ' . $depois['saldo'],
                $erro === null ? '' : 'falhou',
            ];
        }

        $this->table(
            ['empresa', 'colab. c/ saldo +', 'expirações', 'min. expirados', 'saldo total (min) antes → depois', ''],
            $linhas
        );

        if ($linhas === []) {
            $this->line('(nenhuma empresa com saldo positivo)');
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<int> */
    private function empresas(?int $businessId): array
    {
        if ($businessId !== null) {
            return [$businessId];
        }

        return DB::table('ponto_banco_horas_saldo')
            ->where('saldo_minutos', '>', 0)
            ->distinct()
            ->orderBy('business_id')
            ->pluck('business_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array{com_saldo:int, saldo:int, expiracoes:int} */
    private function retrato(int $businessId): array
    {
        $saldos = DB::table('ponto_banco_horas_saldo')->where('business_id', $businessId);

        return [
            'com_saldo'  => (int) (clone $saldos)->where('saldo_minutos', '>', 0)->count(),
            'saldo'      => (int) (clone $saldos)->sum('saldo_minutos'),
            'expiracoes' => (int) DB::table('ponto_banco_horas_movimentos')
                ->where('business_id', $businessId)
                ->where('tipo', BancoHorasMovimento::TIPO_EXPIRACAO)
                ->count(),
        ];
    }
}

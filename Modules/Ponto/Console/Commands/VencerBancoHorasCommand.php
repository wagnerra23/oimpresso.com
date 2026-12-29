<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Services\BancoHorasService;
use Modules\Ponto\Services\ParametrosDaEmpresa;

/**
 * `ponto:vencer-banco-horas` — tira do saldo o crédito que passou do prazo, nas empresas que ligaram
 * `banco_horas.vence_no_prazo`. Os minutos vencidos aparecem na folha do mês como hora a pagar.
 *
 * `--dry-run` mostra, por empresa, o que venceria hoje, sem gravar, e vale também para empresa
 * com a regra desligada, para ela ver antes de ligar. Cada empresa roda numa transação que é
 * desfeita no fim. A tabela tem só contagens e minutos: nenhum nome, nenhum valor em dinheiro.
 *
 * Tier 0 (ADR 0093): sem sessão, toda consulta leva o `business_id`.
 */
class VencerBancoHorasCommand extends Command
{
    protected $signature = 'ponto:vencer-banco-horas
        {--business-id= : Só esta empresa}
        {--dry-run : Mostra por empresa o que venceria, sem gravar (vale com a regra desligada)}';

    protected $description = 'Vence o crédito do banco de horas que passou do prazo de compensação.';

    public function handle(BancoHorasService $banco, ParametrosDaEmpresa $parametros): int
    {
        $so = $this->option('business-id');
        $so = $so !== null ? (int) $so : null;

        if (! $this->option('dry-run')) {
            $this->info("{$banco->expirarSaldosAntigos($so)} minuto(s) venceram e vão para a folha.");

            return self::SUCCESS;
        }

        // SUPERADMIN: rotina sem sessão; o filtro por empresa é explícito.
        $empresas = DB::table('ponto_banco_horas_saldo')->where('saldo_minutos', '>', 0)
            ->when($so !== null, fn ($q) => $q->where('business_id', $so))
            ->distinct()->orderBy('business_id')->pluck('business_id')->map(fn ($id) => (int) $id);

        $linhas = [];
        foreach ($empresas as $biz) {
            $nivel = DB::transactionLevel();
            DB::beginTransaction();
            try {
                [$pessoas, $antes] = $this->retrato($biz);
                $venceria = $banco->expirarSaldosAntigos($biz, true);
                [, $depois] = $this->retrato($biz);
            } finally {
                // Desfaz só a transação desta empresa: a de quem chamou (um teste, por exemplo) segue aberta.
                while (DB::transactionLevel() > $nivel) {
                    DB::rollBack();
                }
            }
            $ligada = (bool) $parametros->valor($biz, 'banco_horas.vence_no_prazo', false);
            $linhas[] = [$biz, $ligada ? 'sim' : 'não', $pessoas, $venceria, "{$antes} → {$depois}"];
            Log::info('ponto.banco_horas.vencer.ensaio', [
                'business_id' => $biz, 'ligada' => $ligada,
                'colaboradores_com_saldo' => $pessoas, 'minutos_que_venceriam' => $venceria,
            ]);
        }

        $this->info('Ensaio: nada foi gravado.');
        $this->table(['empresa', 'regra ligada', 'colab. c/ saldo +', 'min. que venceriam', 'saldo total (min) antes → depois'], $linhas);

        return self::SUCCESS;
    }

    /** @return array{0: int, 1: int} colaboradores com saldo positivo e saldo total em minutos */
    private function retrato(int $biz): array
    {
        $q = DB::table('ponto_banco_horas_saldo')->where('business_id', $biz);

        return [(int) (clone $q)->where('saldo_minutos', '>', 0)->count(), (int) (clone $q)->sum('saldo_minutos')];
    }
}

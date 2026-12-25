<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Gestao\FuncoesDaGestao;
use App\Services\Gestao\Metas;
use App\Services\Gestao\PainelDoDono;
use App\Services\Gestao\Pessoas;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Trabalho diário da gestão, só nas empresas que ligaram a função: aplica a mudança de cargo que
 * começa hoje, guarda o realizado das metas de meses terminados e prepara o resumo da semana e do mês.
 */
class GestaoDiarioCommand extends Command
{
    protected $signature = 'gestao:diario {--business-id= : Só esta empresa}';

    protected $description = 'Mudanças de cargo do dia, metas do mês terminado e resumos da semana e do mês.';

    public function handle(FuncoesDaGestao $funcoes, Pessoas $pessoas, Metas $metas, PainelDoDono $painel): int
    {
        $hoje = CarbonImmutable::now();
        $falhas = 0;
        // SUPERADMIN: CLI sem sessão; cada chamada leva o business_id.
        foreach (DB::table('business')->where('is_active', 1)->where('common_settings', 'like', '%"gestao"%')->when($this->option('business-id'), fn ($q, $id) => $q->where('id', $id))->pluck('id') as $biz) {
            try {
                $f = $funcoes->todas((int) $biz);
                if ($f['pessoas']) {
                    $pessoas->aplicarMudancas((int) $biz, $hoje);
                }
                if ($f['metas']) {
                    $metas->fecharMeses((int) $biz, $hoje);
                }
                if ($f['painel']) {
                    $painel->guardarResumo((int) $biz, 'semana', $hoje->subWeek());
                    if ($hoje->day >= 2) {
                        $painel->guardarResumo((int) $biz, 'mes', $hoje->subMonthNoOverflow());
                    }
                }
            } catch (\Throwable $e) {
                $falhas++;
                Log::error('gestao:diario falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
            }
        }

        return $falhas ? self::FAILURE : self::SUCCESS;
    }
}

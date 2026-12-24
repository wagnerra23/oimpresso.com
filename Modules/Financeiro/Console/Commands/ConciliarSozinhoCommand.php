<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;

/** US-FIN-099: baixa automática do extrato que chega pelo banco, só nas empresas que ligaram a função. */
final class ConciliarSozinhoCommand extends Command
{
    protected $signature = 'financeiro:conciliar-sozinho';

    protected $description = 'Dá baixa pelo extrato quando só há uma conta possível, nas empresas com a função ligada';

    public function handle(ConciliacaoComBaixa $conciliacao): int
    {
        $falhou = false;
        foreach (DB::table('fin_recursos')->where('recurso', 'baixa_automatica')->where('ligado', true)->pluck('business_id') as $biz) {
            try {
                $this->line("Empresa {$biz}: ".$conciliacao->automatica((int) $biz).' linha(s) conciliada(s).');
            } catch (\Throwable $e) { // uma empresa com problema não para as outras
                report($e);
                $this->error("Empresa {$biz}: falhou.");
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

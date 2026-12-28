<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;
use Modules\Financeiro\Services\Rotinas\RegraDoExtrato;

/** US-FIN-099: baixa automática do extrato que chega pelo banco, só nas empresas que ligaram a função. */
final class ConciliarSozinhoCommand extends Command
{
    protected $signature = 'financeiro:conciliar-sozinho';

    protected $description = 'Dá baixa pelo extrato quando só há uma conta possível, nas empresas com a função ligada';

    public function handle(ConciliacaoComBaixa $conciliacao): int
    {
        $falhou = false;
        if (! \Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::instalado()) {
            return self::SUCCESS;
        }
        foreach (DB::table('fin_recursos')->whereIn('recurso', ['baixa_automatica', 'regras_extrato'])->where('ligado', true)->get(['business_id', 'recurso'])->groupBy('business_id') as $biz => $ligadas) {
            try {
                $baixas = $ligadas->contains('recurso', 'baixa_automatica') ? $conciliacao->automatica((int) $biz) : 0;
                $lancadas = $ligadas->contains('recurso', 'regras_extrato') ? RegraDoExtrato::aplicar((int) $biz) : 0; // US-FIN-101
                $this->line("Empresa {$biz}: {$baixas} linha(s) conciliada(s), {$lancadas} lançada(s) pela regra.");
            } catch (\Throwable $e) { // uma empresa com problema não para as outras
                report($e);
                $this->error("Empresa {$biz}: falhou.");
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

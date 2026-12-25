<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\AvisoDoDia;

/** US-FIN-102: o aviso da manhã no sino, só nas empresas que ligaram a função e escolheram a pessoa. */
final class AvisoDoDiaCommand extends Command
{
    protected $signature = 'financeiro:aviso-do-dia';

    protected $description = 'Avisa no sino o que vence hoje e o que atrasou, nas empresas com a função ligada';

    public function handle(RecursosDoFinanceiro $recursos): int
    {
        $falhou = false;
        if (! \Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::instalado()) {
            return self::SUCCESS;
        }
        foreach (DB::table('fin_recursos')->where('recurso', 'aviso_do_dia')->where('ligado', true)->pluck('business_id') as $biz) {
            try {
                $enviado = AvisoDoDia::enviar((int) $biz, (int) ($recursos->opcoes((int) $biz, 'aviso_do_dia')['pessoa'] ?? 0), now()->toDateString());
                $this->line("Empresa {$biz}: ".($enviado === null ? 'nada a avisar.' : 'avisada.'));
            } catch (\Throwable $e) { // uma empresa com problema não para as outras
                report($e);
                $this->error("Empresa {$biz}: falhou.");
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

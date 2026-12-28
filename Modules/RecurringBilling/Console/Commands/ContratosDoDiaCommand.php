<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\RotinaDosContratos;

/** US-RB-072 — a rotina diária dos contratos, só nas empresas com alguma função ligada. */
final class ContratosDoDiaCommand extends Command
{
    protected $signature = 'rb:contratos-do-dia {--business= : só esta empresa}';

    protected $description = 'Teste que acabou, renovação, fim marcado, acordo, bloqueio por atraso e foto do mês';

    public function handle(RotinaDosContratos $rotina, FuncoesDaMensalidade $funcoes): int
    {
        $erros = 0;
        foreach ($this->option('business') ? [(int) $this->option('business')] : $funcoes->empresasComFuncao() as $biz) {
            $r = $rotina->rodar($biz);
            $erros += $r['erros'];
            $this->line("Empresa {$biz}: ".implode(', ', array_map(fn ($k, $n) => str_replace('_', ' ', $k)." {$n}", array_keys($r), $r)));
        }

        return $erros > 0 ? self::FAILURE : self::SUCCESS;
    }
}

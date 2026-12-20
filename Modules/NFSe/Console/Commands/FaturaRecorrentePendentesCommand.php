<?php

declare(strict_types=1);

namespace Modules\NFSe\Console\Commands;

use Illuminate\Console\Command;
use Modules\NFSe\Listeners\EmitirNfseDaFaturaRecorrente;

/**
 * Nova tentativa da NFS-e das faturas recorrentes pagas que ficaram pendentes (sem configuração
 * de NFS-e na hora, despacho que falhou, ou job do NFSe que falhou de vez). Só roda nas empresas
 * da flag `fiscal.nfse_fatura_recorrente_business_ids`; com a lista vazia não faz nada (US-RECURRINGBILLING-004).
 */
class FaturaRecorrentePendentesCommand extends Command
{
    protected $signature = 'nfse:fatura-recorrente-pendentes';

    protected $description = 'Tenta de novo a NFS-e das faturas recorrentes pagas que ficaram pendentes (empresas da flag).';

    public function handle(EmitirNfseDaFaturaRecorrente $listener): int
    {
        foreach (array_map('intval', (array) config('fiscal.nfse_fatura_recorrente_business_ids', [])) as $biz) {
            $n = $listener->reprocessarPendentes($biz);
            $this->line("empresa {$biz}: {$n} fatura(s) reprocessada(s)");
        }

        return self::SUCCESS;
    }
}

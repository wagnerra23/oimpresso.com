<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Modules\RecurringBilling\Services\IndicesDeReajuste;

/** US-RB-072 — busca IPCA e IGP-M no Banco Central. Sem agenda: roda quando alguém pede. */
final class AtualizarIndicesCommand extends Command
{
    protected $signature = 'rb:indices {--meses=24}';

    protected $description = 'Busca o IPCA e o IGP-M no Banco Central, mês a mês';

    public function handle(IndicesDeReajuste $indices): int
    {
        foreach (['ipca', 'igpm'] as $i) {
            $this->line("{$i}: {$indices->atualizar($i, max(12, (int) $this->option('meses')))} meses.");
        }

        return self::SUCCESS;
    }
}

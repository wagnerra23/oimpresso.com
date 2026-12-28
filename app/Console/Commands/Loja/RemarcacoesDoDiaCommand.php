<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Services\Loja\RemarcacaoProgramada;
use Illuminate\Console\Command;

/** Aplica as remarcações que alguém aprovou e cujo dia chegou (UC-VLOJ-472). Na mão: `php artisan loja:remarcacoes-do-dia --business=98`. */
class RemarcacoesDoDiaCommand extends Command
{
    protected $signature = 'loja:remarcacoes-do-dia {--business= : Só esta empresa}';

    protected $description = 'Muda o preço das remarcações programadas e aprovadas para hoje.';

    public function handle(RemarcacaoProgramada $remarcacoes): int
    {
        $r = $remarcacoes->doDia($this->option('business') ? (int) $this->option('business') : null);
        $this->line("{$r['aplicadas']} remarcação(ões) aplicada(s), {$r['recusadas']} sem peça para mudar.");

        return self::SUCCESS;
    }
}

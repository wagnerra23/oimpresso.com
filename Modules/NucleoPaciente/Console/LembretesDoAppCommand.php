<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Modules\NucleoPaciente\Entities\LembreteDoApp;
use Modules\NucleoPaciente\Jobs\EnviarLembretesDoAppJob;

/**
 * `nucleopaciente:lembretes` — um {@see EnviarLembretesDoAppJob} por empresa que tem alguém com lembrete
 * ligado (US-ASSOC-047). Mesmo desenho do `fisio:lembretes`. Idempotente: o job não repete no mesmo dia.
 */
class LembretesDoAppCommand extends Command
{
    protected $signature = 'nucleopaciente:lembretes';

    protected $description = 'Enfileira os lembretes do app do paciente (diário e remédio) para quem ligou.';

    public function handle(): int
    {
        if (! Schema::hasTable('np_lembretes')) {
            $this->info('Sem a tabela np_lembretes: nada a fazer.');

            return self::SUCCESS;
        }
        // SUPERADMIN: rotina sem sessão; só a lista de empresas, cada job filtra a sua.
        $empresas = LembreteDoApp::withoutGlobalScopes()->where('ligado', true)->distinct()->orderBy('business_id')->pluck('business_id')->map('intval');
        foreach ($empresas as $biz) {
            EnviarLembretesDoAppJob::dispatch($biz);
        }
        $this->info('Lembretes enfileirados: '.$empresas->count().' empresa(s).');

        return self::SUCCESS;
    }
}

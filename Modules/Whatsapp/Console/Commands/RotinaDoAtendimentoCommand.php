<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Console\Commands;

use Illuminate\Console\Command;
use Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento;

/** Prazo, mensagem agendada e conversa parada (US-WA-335). Só mexe em empresa que ligou a função. */
class RotinaDoAtendimentoCommand extends Command
{
    protected $signature = 'whatsapp:atendimento-rotina';

    protected $description = 'Avisa prazo de resposta, manda mensagem agendada e encerra conversa parada (empresas que ligaram)';

    public function handle(RotinaDoAtendimento $rotina): int
    {
        $this->info(collect($rotina->rodar())->map(fn ($n, $k) => "{$k}: {$n}")->implode(' · '));

        return self::SUCCESS;
    }
}

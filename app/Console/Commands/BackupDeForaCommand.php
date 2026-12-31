<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backup\CopiaDeFora;
use App\Listeners\AvisaFalhaDaCopia;
use Illuminate\Console\Command;

/** Confere se a cópia de segurança saiu do servidor, e se a das sessões do WhatsApp chegou, nas últimas horas; se não, avisa a equipe da plataforma no sino. */
class BackupDeForaCommand extends Command
{
    protected $signature = 'backup:de-fora';

    protected $description = 'Confere se a última cópia de segurança foi levada para fora do servidor';

    public function handle(): int
    {
        $whatsapp = CopiaDeFora::whatsappAtrasada();
        if ($whatsapp) {
            $this->error('Nenhuma cópia das sessões do WhatsApp chegou nas últimas '.CopiaDeFora::HORAS.' horas.');
            AvisaFalhaDaCopia::avisar('A cópia das sessões do WhatsApp não saiu do servidor do WhatsApp desde ontem.');
        }

        $e = CopiaDeFora::estado();
        if (! CopiaDeFora::atrasada()) {
            $this->info($e['quando'] === null ? 'Nenhuma cópia anotada ainda; a conta começa agora.' : "Levada para fora em {$e['quando']}: {$e['arquivo']}.");

            return $whatsapp ? self::FAILURE : self::SUCCESS;
        }
        $this->error('Nenhuma cópia saiu do servidor nas últimas '.CopiaDeFora::HORAS.' horas.');
        AvisaFalhaDaCopia::avisar('A cópia de segurança não foi levada para fora do servidor desde ontem.');

        return self::FAILURE;
    }
}

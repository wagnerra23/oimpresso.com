<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AvisosDoAssociado;

/**
 * Varredura diária dos avisos ao associado pelo WhatsApp (C2 · US-ASSOC-027): consultas de amanhã
 * e prazos do Direitos. Cada empresa com associadas e o pacote ligado, uma por vez, com o
 * `business_id` explícito (ADR 0093). Quem decide se sai é {@see AvisosDoAssociado::avisar()}:
 * aceite `whatsapp` do associado, `associacoes.avisos.ligado` e o contrato do Modules/Whatsapp.
 */
class AvisosDoAssociadoCommand extends Command
{
    protected $signature = 'associacoes:avisos-whatsapp {--business= : só esta empresa}';

    protected $description = 'Avisa associados pelo WhatsApp (consultas de amanhã e prazos do Direitos), só com o aceite deles.';

    public function handle(AvisosDoAssociado $avisos, AssociacoesAcesso $acesso): int
    {
        $empresas = DB::table('assoc_associadas')
            ->when($this->option('business') !== null, fn ($q) => $q->where('business_id', (int) $this->option('business')))
            ->distinct()
            ->pluck('business_id')
            ->map(static fn ($b) => (int) $b)
            ->all();

        foreach ($empresas as $biz) {
            if (! $acesso->pacoteAtivo($biz)) {
                continue;
            }
            $r = $avisos->varrer($biz, now());
            $this->line("empresa {$biz}: {$r['enviados']} enviado(s), {$r['barrados']} sem envio");
        }

        return self::SUCCESS;
    }
}

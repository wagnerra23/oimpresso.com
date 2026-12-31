<?php

declare(strict_types=1);

namespace Modules\KB\Console\Commands;

use Illuminate\Console\Command;
use Modules\KB\Services\KbOrganizador;

/**
 * kb:organizar — separa os documentos em seis categorias e traz os manuais do Essenciais.
 *
 * Sem `--apply` só mostra o que mudaria. `--business` é obrigatório (ADR 0093: não há sessão no terminal).
 */
class KbOrganizarCommand extends Command
{
    protected $signature = 'kb:organizar
        {--business= : empresa (obrigatório)}
        {--apply : grava (sem ela, só mostra)}';

    protected $description = 'Organiza a /kb em seis categorias e traz os manuais do Essenciais (sem --apply, só mostra).';

    public function handle(KbOrganizador $organizador): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('Informe --business=N.');

            return self::FAILURE;
        }

        $this->info("kb:organizar · empresa {$businessId} · ".($this->option('apply') ? 'GRAVA' : 'só mostra'));

        $destinos = $organizador->documentosPorDestino($businessId);
        $this->table(['Categoria', 'Documentos'], array_map(fn ($c, $n) => [$c, $n], array_keys($destinos), $destinos));

        $manuais = $organizador->manuais($businessId);
        $this->table(['#', 'Manual', 'Livro', 'Letras antes', 'Letras depois', 'Resultado'], array_map(fn (array $m) => [
            $m['id'], $m['titulo'], $m['livro'], $m['letras_origem'], $m['letras_destino'], $m['entra'] ? 'ENTRA' : 'fica: '.$m['motivo'],
        ], $manuais));
        $this->line('Manuais que entram: '.count(array_filter($manuais, fn (array $m) => $m['entra'])).' de '.count($manuais));

        if (! $this->option('apply')) {
            $this->comment('Nada foi gravado. Rode com --apply para gravar.');

            return self::SUCCESS;
        }

        $r = $organizador->aplicar($businessId);
        $this->info("Gravado: {$r['movidos']} documentos mudaram de categoria e {$r['manuais']} manuais entraram.");

        return self::SUCCESS;
    }
}

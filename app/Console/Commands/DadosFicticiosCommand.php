<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DadosFicticios\Carga;
use App\Services\DadosFicticios\Limpeza;
use App\Services\DadosFicticios\Recusado;
use Illuminate\Console\Command;

/**
 * Dados fictícios para teste, marcados e fáceis de apagar. Sem --gravar só mostra o que faria.
 *
 *   php artisan empresa:dados-ficticios 98                        mostra o plano e o que impede
 *   php artisan empresa:dados-ficticios 98 --gravar=98            cria
 *   php artisan empresa:dados-ficticios 98 --limpar               mostra o que sairia
 *   php artisan empresa:dados-ficticios 98 --limpar --gravar=98   apaga
 *
 * A empresa 1 só é aceita depois que o `empresa:migrar` levar os dados dela (ver `Trava`).
 */
class DadosFicticiosCommand extends Command
{
    protected $signature = 'empresa:dados-ficticios
        {empresa : business_id que recebe os dados}
        {--limpar : apaga os dados fictícios em vez de criar}
        {--gravar= : faz para valer; repita o número da empresa}';

    protected $description = 'Cria ou apaga dados fictícios marcados numa empresa liberada para teste (prévia por padrão)';

    public function handle(): int
    {
        $empresa = (int) $this->argument('empresa');
        $gravar = $this->option('gravar');
        if ($empresa <= 0 || ($gravar !== null && $gravar !== (string) $empresa)) {
            $this->error("Para gravar, repita o número da empresa: --gravar={$empresa}. Nada foi alterado.");

            return self::INVALID;
        }

        $limpar = (bool) $this->option('limpar');
        $limpeza = new Limpeza($empresa);
        $carga = new Carga($empresa);
        $quantos = $limpar ? $limpeza->marcados() : Carga::plano();
        $this->table([$limpar ? 'Sai' : 'Entra', 'Quantos'], array_map(null, array_keys($quantos), array_values($quantos)));

        if ($gravar === null) {
            $motivos = $limpar ? [] : $carga->impedimentos();
            foreach ($motivos as $m) {
                $this->warn("Impede: {$m}");
            }
            $this->info('Prévia: nada foi alterado.');

            return $motivos === [] ? self::SUCCESS : self::FAILURE;
        }

        try {
            $limpar ? $limpeza->apagar() : $carga->criar();
        } catch (Recusado $e) {
            $this->error('Recusado. Nada foi alterado:');
            foreach ($e->motivos as $m) {
                $this->line(" - {$m}");
            }

            return self::FAILURE;
        }
        $this->info($limpar ? 'Dados fictícios apagados.' : 'Dados fictícios criados.');

        return self::SUCCESS;
    }
}

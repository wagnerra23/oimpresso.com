<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Business;
use App\Services\Loja\AvisosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Console\Command;
use Throwable;

/** Aviso da manhã no sino, para as empresas com `resumo_da_loja` ou `aviso_de_tamanho`. Na mão: `php artisan loja:avisos --business=98`. */
class AvisosDaLojaCommand extends Command
{
    protected $signature = 'loja:avisos {--business= : Só esta empresa}';

    protected $description = 'Avisa no sino como foi ontem na loja e os tamanhos que acabaram.';

    public function handle(AvisosDaLoja $avisos): int
    {
        $empresas = $this->option('business') ? [(int) $this->option('business')]
            : Business::query()->where('is_active', 1)->where('common_settings', 'like', '%'.RegrasDaLoja::GRUPO.'%')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $falhou = false;
        foreach ($empresas as $empresa) {
            try {
                $this->line("Empresa {$empresa}: {$avisos->avisar($empresa, today())} pessoa(s) avisada(s).");
            } catch (Throwable $e) { // uma empresa com problema não deixa as outras sem aviso
                report($e);
                $falhou = true;
                $this->error("Empresa {$empresa}: não deu para avisar.");
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

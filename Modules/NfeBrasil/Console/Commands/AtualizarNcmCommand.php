<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Modules\NfeBrasil\Services\Tributacao\NcmOficial;
use RuntimeException;

/** Baixa a tabela NCM pública do Siscomex. Não manda dado de empresa nenhuma e não muda produto. */
class AtualizarNcmCommand extends Command
{
    protected $signature = 'fiscal:ncm-atualizar {--arquivo= : JSON já baixado, em vez de buscar no Siscomex}';

    protected $description = 'Atualiza a tabela NCM oficial usada para apontar produto com NCM fora da tabela';

    public function handle(): int
    {
        $arquivo = (string) $this->option('arquivo');
        try {
            $total = $arquivo === ''
                ? NcmOficial::atualizar()
                : NcmOficial::gravar((array) json_decode((string) @file_get_contents($arquivo), true));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Tabela NCM atualizada: {$total} códigos.");

        return self::SUCCESS;
    }
}

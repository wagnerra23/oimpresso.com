<?php

declare(strict_types=1);

namespace App\Console\Commands\Clinico;

use App\Casts\CifradoEmRepouso;
use App\Support\Clinico\CamposCifrados;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Cifra o texto clínico gravado ANTES da ADR 0472 (C1-09). Sem `--aplicar` só conta.
 *
 * Imprime só contagens, nunca conteúdo. Linha que o banco recusa alterar (trigger de imutabilidade
 * do prontuário assinado) fica como está e é contada como "travada": o cast lê o texto puro dela,
 * e a decisão sobre esse resto é do [W] (ADR 0472 §Legado). Nenhum trigger é removido.
 */
class CifrarLegadoCommand extends Command
{
    protected $signature = 'clinico:cifrar-legado {--aplicar : grava; sem isto só conta}';

    protected $description = 'Cifra campos clínicos em texto puro anteriores à ADR 0472 (só conta sem --aplicar).';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $linhas = [];
        foreach (CamposCifrados::MAPA as $mapa) {
            $tabela = $mapa['tabela'];
            if (! Schema::hasTable($tabela)) {
                continue;
            }
            foreach ($mapa['campos'] as $campo) {
                [$puro, $cifrados, $travadas] = $this->campo($tabela, $campo, $aplicar);
                $linhas[] = [$tabela, $campo, $puro, $cifrados, $travadas];
            }
        }
        $this->table(['tabela', 'campo', 'em texto puro', $aplicar ? 'cifrados agora' : '(simulação)', 'travadas pelo banco'], $linhas);

        return self::SUCCESS;
    }

    /** @return array{int, int, int} */
    private function campo(string $tabela, string $campo, bool $aplicar): array
    {
        $puro = 0;
        $cifrados = 0;
        $travadas = 0;
        DB::table($tabela)->select(['id', $campo])->whereNotNull($campo)->orderBy('id')
            ->chunkById(500, function ($rows) use ($tabela, $campo, $aplicar, &$puro, &$cifrados, &$travadas) {
                foreach ($rows as $r) {
                    $valor = (string) $r->{$campo};
                    if ($valor === '' || CifradoEmRepouso::pareceCifrado($valor)) {
                        continue;
                    }
                    $puro++;
                    if (! $aplicar) {
                        continue;
                    }
                    try {
                        DB::table($tabela)->where('id', $r->id)->update([$campo => Crypt::encryptString($valor)]);
                        $cifrados++;
                    } catch (Throwable) {
                        $travadas++;
                    }
                }
            });

        return [$puro, $cifrados, $travadas];
    }
}

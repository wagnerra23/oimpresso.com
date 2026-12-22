<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Console;

use App\Casts\CifradoEmRepouso;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `marketplaces:cifrar-pedidos` — cifra o comprador e o pedido bruto gravados em texto puro antes
 * do cast cifrado em `mkt_orders`. Sem `--aplicar` só conta. Imprime só contagens, nunca conteúdo.
 * Idempotente: linha já cifrada é pulada. Mesmo formato do cast (`Crypt::encryptString` do JSON).
 */
class CifrarPedidosCommand extends Command
{
    public const COLUNAS = ['buyer_external', 'raw_payload'];

    protected $signature = 'marketplaces:cifrar-pedidos {--aplicar : grava; sem isto só conta}';

    protected $description = 'Cifra comprador e pedido bruto em texto puro de mkt_orders (só conta sem --aplicar).';

    public function handle(): int
    {
        if (! Schema::hasTable('mkt_orders')) {
            $this->warn('mkt_orders não existe — nada a fazer.');

            return self::SUCCESS;
        }
        $aplicar = (bool) $this->option('aplicar');
        $linhas = [];
        foreach (self::COLUNAS as $coluna) {
            $linhas[] = [$coluna, ...$this->coluna($coluna, $aplicar)];
        }
        $this->table(['coluna', 'cifradas', 'em texto puro', $aplicar ? 'cifradas agora' : '(simulação)'], $linhas);

        return self::SUCCESS;
    }

    /** @return array{int, int, int} */
    private function coluna(string $coluna, bool $aplicar): array
    {
        $jaCifradas = 0;
        $puro = 0;
        $feitas = 0;
        // SUPERADMIN: rotina de plataforma sobre todas as empresas; só reescreve a própria coluna da linha.
        DB::table('mkt_orders')->select(['id', $coluna])->whereNotNull($coluna)->orderBy('id')
            ->chunkById(500, function ($rows) use ($coluna, $aplicar, &$jaCifradas, &$puro, &$feitas) {
                foreach ($rows as $r) {
                    $valor = (string) $r->{$coluna};
                    if ($valor === '' || CifradoEmRepouso::pareceCifrado($valor)) {
                        $jaCifradas++;

                        continue;
                    }
                    $puro++;
                    if ($aplicar) {
                        $feitas += DB::table('mkt_orders')->where('id', $r->id)->update([$coluna => Crypt::encryptString($valor)]);
                    }
                }
            });

        return [$jaCifradas, $puro, $feitas];
    }
}

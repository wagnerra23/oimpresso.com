<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Services\Recursos\EntregaDaOs;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/** Lista, liga e desliga as funções novas da oficina de uma empresa. Sem --ligar/--desligar, só mostra. */
class OficinaRecursosCommand extends Command
{
    protected $signature = 'oficinaauto:recursos {empresa : id da empresa} {--ligar=* : funções a ligar} {--desligar=* : funções a desligar}
        {--pesquisar : envia agora as pesquisas de satisfação das entregas, se a empresa ligou}';

    protected $description = 'Funções da oficina ligadas por empresa';

    public function handle(RecursosDaOficina $recursos, EntregaDaOs $entrega): int
    {
        $empresa = (int) $this->argument('empresa');
        if (DB::table('business')->where('id', $empresa)->doesntExist()) {
            $this->error('Empresa não encontrada.');

            return self::FAILURE;
        }
        if ($this->option('pesquisar')) {
            $r = $entrega->pesquisar($empresa);
            $this->info("Pesquisas enviadas: {$r['enviadas']}. Não enviadas: {$r['nao_enviadas']}.");

            return self::SUCCESS;
        }
        if ($this->option('ligar') !== [] || $this->option('desligar') !== []) {
            try {
                $recursos->definir($empresa, array_values(array_diff([...$recursos->ligados($empresa), ...$this->option('ligar')], $this->option('desligar'))));
            } catch (\InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }
        $ligados = $recursos->ligados($empresa);
        $this->table(['Função', 'Ligada', 'O que faz'], array_map(fn ($k, $v) => [$k, in_array($k, $ligados, true) ? 'sim' : 'não', $v],
            array_keys(RecursosDaOficina::RECURSOS), RecursosDaOficina::RECURSOS));

        return self::SUCCESS;
    }
}

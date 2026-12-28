<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/** Mostra, liga e desliga as funções do fiscal de uma empresa. Sem --ligar e --desligar, só mostra. */
class FuncoesDoFiscalCommand extends Command
{
    protected $signature = 'fiscal:funcoes {empresa : id da empresa} {--ligar=* : funções a ligar} {--desligar=* : funções a desligar}';

    protected $description = 'Funções do fiscal ligadas por empresa';

    public function handle(): int
    {
        $empresa = (int) $this->argument('empresa');
        if (DB::table('business')->where('id', $empresa)->doesntExist()) {
            $this->error('Empresa não encontrada.');

            return self::FAILURE;
        }
        if ($this->option('ligar') !== [] || $this->option('desligar') !== []) {
            try {
                FuncoesDoFiscal::definir($empresa, array_values(array_diff(
                    [...FuncoesDoFiscal::ligadas($empresa), ...$this->option('ligar')],
                    $this->option('desligar'),
                )));
            } catch (\InvalidArgumentException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }
        $ligadas = FuncoesDoFiscal::ligadas($empresa);
        $this->table(['Função', 'Ligada', 'O que faz'], array_map(
            fn ($k, $v) => [$k, in_array($k, $ligadas, true) ? 'sim' : 'não', $v],
            array_keys(FuncoesDoFiscal::disponiveis()),
            FuncoesDoFiscal::disponiveis(),
        ));

        return self::SUCCESS;
    }
}

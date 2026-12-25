<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

/** Lista, liga e desliga as funções novas do Financeiro de uma empresa. Sem --ligar nem --desligar, só mostra. */
final class RecursosDoFinanceiroCommand extends Command
{
    protected $signature = 'financeiro:recursos {empresa : id da empresa} {--ligar=* : funções a ligar} {--desligar=* : funções a desligar}';

    protected $description = 'Funções do Financeiro ligadas por empresa';

    public function handle(RecursosDoFinanceiro $recursos): int
    {
        $empresa = (int) $this->argument('empresa');
        if (DB::table('business')->where('id', $empresa)->doesntExist()) {
            $this->error('Empresa não encontrada.');

            return self::FAILURE;
        }
        try {
            DB::transaction(function () use ($recursos, $empresa): void {
                foreach (['ligar' => true, 'desligar' => false] as $opcao => $ligado) {
                    foreach ((array) $this->option($opcao) as $recurso) {
                        $recursos->definir($empresa, (string) $recurso, $ligado);
                    }
                }
            });
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $ligados = $recursos->daEmpresa($empresa);
        $this->table(['Função', 'Ligada', 'O que faz'], collect(RecursosDoFinanceiro::CATALOGO)
            ->map(fn (array $v, string $chave) => [$chave, $ligados[$chave] ? 'sim' : 'não', $v[1]])->values()->all());

        return self::SUCCESS;
    }
}

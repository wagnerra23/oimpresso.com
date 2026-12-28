<?php

declare(strict_types=1);

namespace Modules\Crm\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\RecursosDeVendas;

/** Mostra, liga ou desliga funções de venda e implantação de uma empresa (US-CRM-099). Sem opção, só mostra. */
class VendasFuncoesCommand extends Command
{
    protected $signature = 'crm:vendas-funcoes {--business= : empresa} {--ligar= : funções, separadas por vírgula} {--desligar= : funções, separadas por vírgula}';

    protected $description = 'Mostra, liga ou desliga as funções de venda e implantação de uma empresa';

    public function handle(RecursosDeVendas $recursos): int
    {
        $biz = (int) $this->option('business');
        if ($biz <= 0 || ! DB::table('business')->where('id', $biz)->exists()) {
            $this->error('Informe --business com uma empresa que existe.');

            return self::FAILURE;
        }
        $lista = fn (string $o) => array_filter(array_map('trim', explode(',', (string) $this->option($o))));
        if ($ruins = array_diff([...$lista('ligar'), ...$lista('desligar')], array_keys(RecursosDeVendas::CATALOGO))) {
            $this->error('Função desconhecida: '.implode(', ', $ruins));

            return self::FAILURE;
        }
        $this->line('Antes: '.json_encode(array_keys(array_filter($recursos->daEmpresa($biz)))));
        foreach (['ligar' => true, 'desligar' => false] as $o => $v) {
            foreach ($lista($o) as $r) {
                $recursos->definir($biz, $r, $v, null);
            }
        }
        $this->table(['Função', 'Ligada'], array_map(fn ($r) => [$r['recurso'], $r['ligado'] ? 'sim' : 'não'], $recursos->paraTela($biz)));

        return self::SUCCESS;
    }
}

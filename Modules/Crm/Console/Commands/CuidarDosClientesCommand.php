<?php

declare(strict_types=1);

namespace Modules\Crm\Console\Commands;

use Illuminate\Console\Command;
use Modules\Crm\Services\Vendas\EmpresaOperadora;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\SaudeDoCliente;

/** Uma vez por dia: cliente em risco vira um contato para o responsável (US-CRM-111). Não fala com o cliente. */
class CuidarDosClientesCommand extends Command
{
    protected $signature = 'crm:cuidar-dos-clientes';

    protected $description = 'Marca um contato para cada cliente em risco de parar de usar';

    public function handle(RecursosDeVendas $recursos, SaudeDoCliente $saude, ImplantacaoService $implantacao): int
    {
        $operadora = EmpresaOperadora::id();
        if (! $recursos->ligado($operadora, 'primeiros_90_dias')) {
            $this->line('Função desligada.');

            return self::SUCCESS;
        }
        $this->line($saude->avisar($operadora, $implantacao).' cliente(s) em risco avisado(s).');

        return self::SUCCESS;
    }
}

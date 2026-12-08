<?php

declare(strict_types=1);

namespace App\Console\Commands\Sells;

use App\Domain\Devolucao\Services\CreditoDoCliente;
use Illuminate\Console\Command;

/**
 * Vence os créditos de devolução que passaram da validade (Devolução V3.2, onda 3 · decisão 6).
 *
 * O que sobrou de cada crédito vencido sai do saldo do cliente (`contacts.balance`), nunca mais do
 * que o saldo tem. Só os créditos com validade (opção "Crédito do cliente com validade" ou a sobra
 * do abatimento) vencem; vale-troca e saldo de antes da onda 3 não.
 *
 * Roda todo dia pelo agendador. Uso manual:
 *   php artisan devolucao:vencer-creditos --dry-run               # o que venceria, sem gravar
 *   php artisan devolucao:vencer-creditos --business=98
 */
class DevolucaoVencerCreditosCommand extends Command
{
    protected $signature = 'devolucao:vencer-creditos
        {--business= : ID da empresa (padrão: todas)}
        {--dry-run : Só mostra quantos créditos e quanto venceria}';

    protected $description = 'Onda 3 da devolução: tira do saldo do cliente o que sobrou dos créditos vencidos.';

    public function handle(CreditoDoCliente $creditos): int
    {
        $business = $this->option('business');
        $businessId = $business !== null && $business !== '' ? (int) $business : null;
        $simular = (bool) $this->option('dry-run');

        $r = $creditos->vencer($businessId, null, $simular);
        $this->line(sprintf(
            '%s · %d crédito(s) vencido(s) · %s saindo do saldo dos clientes',
            $simular ? 'SIMULAÇÃO' : 'APLICADO',
            $r['creditos'],
            number_format($r['valor'], 2, ',', '.'),
        ));

        return self::SUCCESS;
    }
}

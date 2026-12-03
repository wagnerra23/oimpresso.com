<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use Illuminate\Console\Command;
use Modules\Associacoes\Listeners\EmitirNfseDaMensalidadeVivaFibro;
use Modules\Associacoes\Services\CobrancaVivaFibro;

/**
 * Virada de ciclo das assinaturas VivaFibro (C1-03 · ADR 0476 D2). Agendado às 02:30, antes do
 * rb:generate-invoices (03:00): fim do teste vira cobrança e a faixa é conferida antes de faturar.
 * Também tenta de novo a NFS-e das mensalidades pagas que ficaram sem nota (ex.: sem configuração de
 * NFS-e no momento do pagamento) — uma nota por fatura, pelo próprio listener.
 * Só a empresa vendedora de config('vivafibro.empresa_vendedora'); sem ela, não faz nada.
 */
class VivaFibroCicloCommand extends Command
{
    protected $signature = 'vivafibro:ciclo';

    protected $description = 'VivaFibro: fim do teste vira cobrança e a faixa de preço é conferida antes de faturar.';

    public function handle(CobrancaVivaFibro $cobranca, EmitirNfseDaMensalidadeVivaFibro $nfse): int
    {
        $vendedora = (int) config('vivafibro.empresa_vendedora');
        if ($vendedora <= 0) {
            $this->info('VIVAFIBRO_EMPRESA_VENDEDORA não configurada: nada a fazer.');

            return self::SUCCESS;
        }
        $r = $cobranca->virarCiclo($vendedora);
        $notas = $nfse->reprocessarPendentes($vendedora);
        $this->info("vivafibro:ciclo ativadas={$r['ativadas']} reajustadas={$r['reajustadas']} nfse_pendentes={$notas}");

        return self::SUCCESS;
    }
}

<?php

namespace Modules\Direitos\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\Direitos\Services\LembretesDePedido;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;

/**
 * `direitos:lembretes` (US-DIREITOS-008) — lembra pelo WhatsApp a perícia e o fim do prazo de recurso, uma
 * empresa por vez, só nas empresas com o pacote do Direitos e o do LinhaCuidado. Agendado diariamente pelo
 * `DireitosServiceProvider`. `--simular` lista o que sairia sem mandar nem registrar nada; `--data` troca o
 * "hoje" (conferência e testes).
 */
class LembretesCommand extends Command
{
    protected $signature = 'direitos:lembretes {--simular : lista os lembretes sem mandar nem registrar} {--data= : dia de referência (AAAA-MM-DD)}';

    protected $description = 'Lembra pelo WhatsApp a perícia e o fim do prazo de recurso dos pedidos acompanhados no Direitos.';

    public function handle(DireitosAcesso $acesso, LinhaCuidadoAcesso $linha, LembretesDePedido $lembretes): int
    {
        $hoje = $this->option('data') ? Carbon::parse((string) $this->option('data'))->startOfDay() : now()->startOfDay();
        $simular = (bool) $this->option('simular');

        // Só empresas com pedido no Direitos; o pacote é conferido uma a uma.
        $empresas = DB::table('dr_pedidos')->distinct()->orderBy('business_id')->pluck('business_id')->map('intval');
        $total = 0;
        foreach ($empresas as $biz) {
            if (! $acesso->pacoteAtivo($biz) || ! $linha->pacoteAtivo($biz)) {
                continue;
            }
            foreach ($lembretes->devidos($biz, $hoje) as $l) {
                $total++;
                if ($simular) {
                    $this->line("[simular] empresa {$biz} · pedido {$l['pedido']->id} · {$l['chave']}");

                    continue;
                }
                $r = $lembretes->enviar($l);
                $this->line("empresa {$biz} · pedido {$l['pedido']->id} · {$l['chave']} · ".($r['enviado'] ?? false ? 'enviado' : 'não enviado ('.($r['motivo'] ?? '-').')'));
            }
        }

        $this->info(($simular ? 'Lembretes que sairiam: ' : 'Lembretes processados: ').$total.'.');

        return self::SUCCESS;
    }
}

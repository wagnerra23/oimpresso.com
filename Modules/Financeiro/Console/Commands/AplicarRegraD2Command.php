<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Tenancy\ContextoEmpresa;
use App\Transaction;
use Illuminate\Console\Command;
use Modules\Financeiro\Services\Recursos\PagasSemConta;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * ADR 0482 D2, ligada POR EMPRESA (D-G6). Venda final ou compra recebida, paga e não desfeita, deixa de
 * ter o título cancelado ("quitado no caixa") e passa a ter título QUITADO, com a baixa de cada pagamento.
 *
 *   --dry-run   (padrão) lista, por mês, quantas transações e quanto volta; não grava nada.
 *   --apply     liga a chave da empresa e regulariza as transações do período. Só depois da simulação
 *               aprovada (Regra Mestre de valor). Idempotente: rodar de novo não duplica baixa.
 *   --desligar  desliga a chave (as próximas vendas pagas voltam a cancelar o título); o que já foi
 *               regularizado fica como está.
 *
 * O conjunto de transações é o MESMO do financeiro:simular-regras-dre (SimuladorRegrasDre::transacoesD2), menos as que um
 * fechamento de caixa lançado já conta: essas ficam como estão, e a tabela diz quantas são.
 * Valores saem só no terminal.
 */
class AplicarRegraD2Command extends Command
{
    protected $signature = 'financeiro:aplicar-regra-d2
        {--business= : business_id (obrigatório — Tier 0)}
        {--de= : primeiro mês, AAAA-MM}
        {--ate= : último mês, AAAA-MM (padrão: o mesmo de --de)}
        {--dry-run : só lista o que mudaria (padrão)}
        {--apply : liga a chave D2 da empresa e regulariza o período}
        {--desligar : desliga a chave D2 da empresa}';

    protected $description = 'ADR 0482 D2 por empresa: venda/compra paga fica quitada (dry-run por padrão)';

    public function handle(SimuladorRegrasDre $simulador, TituloAutoService $titulos, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }

        if ($this->option('desligar')) {
            RegrasDreDaEmpresa::definir($businessId, 'd2', false);
            $this->info("D2 DESLIGADA na empresa {$businessId}.");

            return self::SUCCESS;
        }

        $de = (string) $this->option('de');
        $ate = (string) ($this->option('ate') ?: $de);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $de) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ate) || $ate < $de) {
            $this->error('--de e --ate no formato AAAA-MM, com --ate igual ou depois de --de.');

            return self::FAILURE;
        }

        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s a %s · %s', $businessId, $de, $ate, $aplicar ? 'APPLY' : 'DRY-RUN, nada é gravado'));

        if ($aplicar) {
            RegrasDreDaEmpresa::definir($businessId, 'd2', true);
            $this->line('  chave D2 LIGADA nesta empresa.');
        }

        $linhas = [];
        $falhas = 0;
        foreach (SimuladorRegrasDre::meses($de, $ate) as $mes) {
            $txs = $contexto->comEmpresa($businessId, fn () => $simulador->transacoesD2($businessId, $mes));
            // O fechamento do caixa lançado já conta estas na DRE: com conta própria, a venda entraria duas vezes (US-FIN-115).
            $noCaixa = PagasSemConta::noCaixaLancado($businessId, $txs->pluck('id')->map(fn ($id) => (int) $id)->all());
            $txs = $txs->reject(fn (object $t) => in_array((int) $t->id, $noCaixa, true));
            $vendas = $txs->where('type', 'sell');
            $compras = $txs->where('type', 'purchase');

            if ($aplicar) {
                foreach ($txs as $linha) {
                    // SUPERADMIN: comando CLI sem sessão — a transação é buscada pela empresa do --business
                    $tx = Transaction::query()->where('business_id', $businessId)->find($linha->id);
                    if ($tx === null || $titulos->sincronizarDeTransacao($tx) === null) {
                        $falhas++;
                        $this->warn("  transação {$linha->id}: título não gerado");
                    }
                }
            }

            $linhas[] = [
                $mes,
                $vendas->count(),
                number_format((float) $vendas->sum('final_total'), 2, ',', '.'),
                $compras->count(),
                number_format((float) $compras->sum('final_total'), 2, ',', '.'),
                count($noCaixa),
            ];
        }

        $this->table(['mês', 'vendas pagas', 'valor das vendas', 'compras pagas', 'valor das compras', 'já no caixa lançado, ficam como estão'], $linhas);

        if (! $aplicar) {
            $this->line('Para aplicar (liga a chave e regulariza): repita com --apply no lugar de --dry-run.');
        }

        return $falhas > 0 ? 2 : self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;

/**
 * US-FIN-110 · ADR 0482 D9: o ICMS-ST cobrado na venda sai da receita bruta da DRE. LIGADA POR PADRÃO em todas (ADR 0513).
 *
 *   --dry-run   (padrão) mostra, por mês, a receita e o resultado antes → depois; não grava nada.
 *   --apply     mostra o mesmo e liga de novo a empresa que tinha sido desligada.
 *   --desligar  desliga a chave só desta empresa: a DRE dela volta a mostrar o ST como receita.
 *
 * Nenhum título, venda ou baixa é alterado em nenhum modo: a única escrita é a chave. A diferença entre as duas DREs é
 * conferida contra a soma do ST lida direto das vendas; se não bater, nada é ligado. Valores saem só no terminal.
 */
class AplicarRegraD9Command extends Command
{
    /** Status da tabela `transactions` (core), não do título do Financeiro. */
    private const VENDA_EFETIVADA = 'final';

    protected $signature = 'financeiro:aplicar-regra-d9
        {--business= : business_id (obrigatório — Tier 0)}
        {--de= : primeiro mês, AAAA-MM}
        {--ate= : último mês, AAAA-MM (padrão: o mesmo de --de)}
        {--dry-run : só mostra o antes e o depois (padrão)}
        {--apply : liga a chave D9 da empresa}
        {--desligar : desliga a chave D9 da empresa}';

    protected $description = 'ADR 0482 D9 por empresa: ICMS-ST cobrado na venda não é receita (dry-run por padrão)';

    public function handle(DreService $dre, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0 || ! DB::table('business')->where('id', $businessId)->exists()) {
            $this->error('--business=N é obrigatório e precisa existir (Tier 0 — ADR 0093).');

            return self::FAILURE;
        }
        if (count(array_filter([$this->option('dry-run'), $this->option('apply'), $this->option('desligar')])) > 1) {
            $this->error('Use só um: --dry-run, --apply ou --desligar.');

            return self::FAILURE;
        }
        if ($this->option('desligar')) {
            RegrasDreDaEmpresa::definir($businessId, 'd9', false);
            $this->info("D9 DESLIGADA na empresa {$businessId}.");

            return self::SUCCESS;
        }

        $de = (string) $this->option('de');
        $ate = (string) ($this->option('ate') ?: $de);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $de) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ate) || $ate < $de) {
            $this->error('--de e --ate no formato AAAA-MM, com --ate igual ou depois de --de.');

            return self::FAILURE;
        }
        if (! Schema::hasColumn('transactions', 'icms_st_valor')) {
            $this->error('A coluna transactions.icms_st_valor não existe neste banco: não dá para medir.');

            return self::FAILURE;
        }

        $aplicar = (bool) $this->option('apply');
        $this->info(sprintf('empresa %d · %s a %s · %s · chave D9 hoje: %s', $businessId, $de, $ate,
            $aplicar ? 'APPLY' : 'DRY-RUN, nada é gravado', RegrasDreDaEmpresa::ativa($businessId, 'd9') ? 'ligada' : 'desligada'));

        $f = fn (int $c): string => number_format($c / 100, 2, ',', '.');
        $linhas = [];
        $naoFecham = [];
        $foraTotal = 0;
        foreach (SimuladorRegrasDre::meses($de, $ate) as $mes) {
            [$antes, $depois] = $contexto->comEmpresa($businessId, fn () => [
                self::totais($dre->montar($businessId, 'mes', $mes, false)), self::totais($dre->montar($businessId, 'mes', $mes, true)),
            ]);
            $stDasVendas = $this->stDasVendasNaDre($businessId, $mes);
            [$qtd, $stDoMes] = $this->stDoMes($businessId, $mes);
            $foraTotal += $fora = $stDoMes - $stDasVendas;
            foreach (array_keys($antes) as $k) {
                if ($antes[$k] - $depois[$k] !== $stDasVendas) {
                    $naoFecham[$mes] = $mes;
                }
            }
            $linhas[] = [$mes, $qtd, $f($stDoMes), $f($antes['receita']), $f($depois['receita']), $f($antes['resultado']), $f($depois['resultado']), $f($fora)];
        }

        $this->table(['mês', 'vendas com ST', 'ST do mês', 'receita líquida antes', 'depois', 'resultado antes', 'depois', 'ST não alcançado'], $linhas);

        if ($foraTotal !== 0) {
            $this->warn('Há ST de venda sem título na receita (paga no caixa com a D2 desligada, por exemplo). A D9 não o alcança: confira esses meses antes de ligar.');
        }
        if ($naoFecham !== []) {
            $this->error('A diferença entre as duas DREs não bate com o ST das vendas ('.implode(', ', $naoFecham).'). Nada foi ligado.');

            return 2;
        }
        if ($aplicar) {
            RegrasDreDaEmpresa::definir($businessId, 'd9', true);
            $this->line('  chave D9 LIGADA nesta empresa. Vale para todos os meses da DRE, não só os da tabela.');
        } elseif (RegrasDreDaEmpresa::ativa($businessId, 'd9')) {
            $this->line('A regra já vale nesta empresa: a DRE dela mostra as colunas "depois". Para desligar só aqui, use --desligar.');
        } else {
            $this->line('Para ligar, depois da prévia aprovada: repita com --apply no lugar de --dry-run.');
        }

        return self::SUCCESS;
    }

    /** @return array{receita: int, resultado: int} centavos */
    private static function totais(array $dre): array
    {
        $v = array_column($dre['linhas'], 'v', 'key');

        return ['receita' => (int) round((float) $v['receita_liquida'] * 100), 'resultado' => (int) round((float) $v['resultado_operacional'] * 100)];
    }

    /**
     * Segundo caminho da conta (Regra Mestre): parte da VENDA, em SQL, sem usar o DreService. A regra de conta é a mesma
     * da DRE: de-para `receita_bruta`, ou sem de-para, conta de receita 3.1.01.*.
     */
    private function stDasVendasNaDre(int $businessId, string $mes): int
    {
        return (int) round((float) DB::table('transactions as tx')
            ->where('tx.business_id', $businessId)->where('tx.type', 'sell')->where('tx.icms_st_valor', '>', 0)
            ->whereExists(fn ($q) => $q->from('fin_titulos as t')->join('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')
                ->whereColumn('t.origem_id', 'tx.id')->where('t.business_id', $businessId)->where('p.business_id', $businessId)
                ->where('t.origem', 'venda')->where('t.tipo', 'receber')->whereNull('t.parcela_numero')
                ->where('t.competencia_mes', $mes)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
                ->where(fn ($r) => $r->where('p.dre_linha', 'receita_bruta')->orWhere(fn ($s) => $s
                    ->where(fn ($n) => $n->whereNull('p.dre_linha')->orWhere('p.dre_linha', ''))
                    ->where('p.codigo', 'like', '3.1.01.%')->where('p.tipo', 'receita'))))
            ->sum(DB::raw('ROUND(tx.icms_st_valor, 2)')) * 100);
    }

    /** @return array{0: int, 1: int} quantas vendas efetivadas do mês têm ST, e o ST delas em centavos */
    private function stDoMes(int $businessId, string $mes): array
    {
        $inicio = Carbon::parse($mes.'-01')->startOfDay();
        $r = DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')->where('status', self::VENDA_EFETIVADA)
            ->whereNull('cancelled_at')->where('icms_st_valor', '>', 0)
            ->where('transaction_date', '>=', $inicio->toDateTimeString())
            ->where('transaction_date', '<', $inicio->copy()->addMonthNoOverflow()->toDateTimeString())
            ->selectRaw('COUNT(*) as qtd, COALESCE(SUM(ROUND(icms_st_valor, 2)), 0) as st')->first();

        return [(int) $r->qtd, (int) round((float) $r->st * 100)];
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\TransactionPayment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * UC-SEDIT-23 · conta e lista as vendas que perderam pagamento ao salvar a edição (só leitura).
 *
 * Desde 02/10/2026 a tela Editar venda salvava sem mandar os pagamentos, e o servidor apagava os que existiam
 * (UC-SEDIT-22). A marca que sobra: o log de criação do pagamento continua lá, a linha não existe mais, e não há log de
 * exclusão, porque essa rotina apaga em bloco. Pagamento excluído pela tela de pagamentos deixa o log e fica de fora.
 *
 * O que entra e pode não ser o defeito: pagamento retirado de propósito na edição do PDV antigo, que usa a mesma rotina.
 * Por isso a coluna `situação hoje`: venda que voltou a ser paga provavelmente já foi acertada por alguém.
 *
 * Não grava nada e não tem modo de correção. Sai só empresa, número da venda, datas e valor do pagamento: sem cliente.
 * Rode no servidor; não ponha a saída em log público.
 *
 *   php artisan sells:pagamentos-apagados
 *   php artisan sells:pagamentos-apagados --business=98 --desde=2026-10-02 --json
 */
class SellsPagamentosApagadosCommand extends Command
{
    protected $signature = 'sells:pagamentos-apagados
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--desde=2026-10-02 : Só pagamentos de vendas mexidas a partir deste dia}
        {--json : Saída em JSON}';

    protected $description = 'Lista vendas que perderam pagamento ao salvar a edição (só leitura, sem correção).';

    public function handle(): int
    {
        $desde = (string) $this->option('desde');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) !== 1) {
            $this->error('Use --desde=AAAA-MM-DD.');

            return self::INVALID;
        }
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));
        $vendas = [];
        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa da venda.
        DB::table('activity_log as a')
            ->where('a.subject_type', (new TransactionPayment)->getMorphClass())->where('a.event', 'created')
            ->whereNotExists(fn ($q) => $q->from('transaction_payments as p')->whereColumn('p.id', 'a.subject_id'))
            ->whereNotExists(fn ($q) => $q->from('activity_log as d')->whereColumn('d.subject_id', 'a.subject_id')
                ->whereColumn('d.subject_type', 'a.subject_type')->where('d.event', 'deleted'))
            ->select(['a.id', 'a.subject_id', 'a.properties'])
            ->chunkById(500, function ($logs) use (&$vendas, $desde, $empresas): void {
                $porVenda = [];
                foreach ($logs as $log) {
                    $dados = json_decode((string) $log->properties, true)['attributes'] ?? [];
                    if (! empty($dados['transaction_id'])) {
                        $porVenda[(int) $dados['transaction_id']][] = round((float) ($dados['amount'] ?? 0), 2);
                    }
                }
                $achadas = DB::table('transactions')->whereIn('id', array_keys($porVenda))->where('type', 'sell')->where('status', 'final')
                    ->where('updated_at', '>=', $desde.' 00:00:00')->when($empresas !== [], fn ($q) => $q->whereIn('business_id', $empresas))
                    ->get(['id', 'business_id', 'invoice_no', 'payment_status', 'is_direct_sale', 'updated_at']);
                foreach ($achadas as $v) {
                    $vendas[(int) $v->id] ??= ['empresa' => (int) $v->business_id, 'venda' => (string) $v->invoice_no, 'mexida_em' => (string) $v->updated_at,
                        'venda_direta' => (bool) $v->is_direct_sale, 'pagamentos_apagados' => 0, 'valor_apagado' => 0.0, 'situacao_hoje' => (string) $v->payment_status];
                    $vendas[(int) $v->id]['pagamentos_apagados'] += count($porVenda[(int) $v->id]);
                    $vendas[(int) $v->id]['valor_apagado'] = round($vendas[(int) $v->id]['valor_apagado'] + array_sum($porVenda[(int) $v->id]), 2);
                }
            }, 'a.id', 'id');

        $linhas = collect($vendas)->sortBy([['empresa', 'asc'], ['mexida_em', 'asc']])->values();
        $resumo = $linhas->groupBy('empresa')->map(fn ($g, $empresa) => ['empresa' => (int) $empresa, 'vendas' => $g->count(),
            'sem_pagar_hoje' => $g->where('situacao_hoje', '!=', 'paid')->count()])->values();

        if ($this->option('json')) {
            $this->line((string) json_encode(['desde' => $desde, 'empresas' => $resumo->all(), 'vendas' => $linhas->all()], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        if ($linhas->isEmpty()) {
            $this->info("Nenhuma venda perdeu pagamento desde {$desde}.");

            return self::SUCCESS;
        }
        $this->table(['Empresa', 'Vendas', 'Sem pagar hoje'], $resumo->map(fn ($r) => array_values($r))->all());
        $this->table(['Empresa', 'Venda', 'Mexida em', 'Venda direta', 'Pagamentos', 'Valor', 'Situação hoje'], $linhas->map(fn ($l) => [
            $l['empresa'], $l['venda'], $l['mexida_em'], $l['venda_direta'] ? 'sim' : 'PDV', $l['pagamentos_apagados'],
            number_format($l['valor_apagado'], 2, ',', '.'), $l['situacao_hoje']])->all());

        return self::SUCCESS;
    }
}

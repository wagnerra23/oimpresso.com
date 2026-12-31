<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Business;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Pessoas\LojasDaPessoa;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Os números do Painel da Jana que a Visão geral não tinha (US-DASH-007).
 *
 * As vendas contadas aqui são as MESMAS do cartão "Vendas" (`TransactionUtil::getSellTotals`: venda final, sem bonificação,
 * das lojas da pessoa, na loja escolhida). Por isso a soma dos clientes nunca passa das vendas do cartão ao lado.
 *
 * Diferente do Painel, de propósito: ticket, clientes e formas de pagamento seguem o período escolhido (lá somavam desde o
 * começo da empresa), e o vencido conta só o que FALTA receber (lá a venda paga pela metade entrava inteira).
 */
final class NumerosDaVisaoGeral
{
    private const DIAS_SEM_COMPRAR = 90;

    private const LINHAS = 5;

    /** Nomes quando a empresa não deu o seu à forma de pagamento. Os mesmos do Painel da Jana. */
    private const FORMAS = ['cash' => 'Dinheiro', 'card' => 'Cartão', 'bank_transfer' => 'Transferência', 'cheque' => 'Cheque',
        'custom_pay_1' => 'PIX', 'custom_pay_2' => 'Boleto', 'custom_pay_3' => 'Crediário', 'advance' => 'Adiantamento', 'other' => 'Outro'];

    public function __construct(private readonly PagamentoDaVendaPeloFinanceiro $financeiro) {}

    /**
     * @param  bool  $comAnalises  clientes, formas de pagamento e quem parou de comprar: só com a Jana Pro e acesso à Jana
     * @return array{ticket: float|null, vendas: int, vencido: array{total: float, vendas: int, faixas: list<array{faixa: string, valor: float}>}, clientes: list<array{id: int, nome: string, total: float, parte: int}>|null, formas: list<array{forma: string, total: float, parte: int}>|null, sumidos: list<array{id: int, nome: string, total: float, dias: int}>|null}
     */
    public function montar(int $businessId, string $de, string $ate, ?int $loja, bool $comAnalises): array
    {
        $doPeriodo = $this->vendas($businessId, $loja)
            ->whereDate('transactions.transaction_date', '>=', $de)
            ->whereDate('transactions.transaction_date', '<=', $ate);
        $soma = (clone $doPeriodo)->toBase()->selectRaw('COUNT(*) as vendas, COALESCE(SUM(transactions.final_total), 0) as total')->first();
        $vendas = (int) ($soma->vendas ?? 0);
        $total = (float) ($soma->total ?? 0);

        return [
            'ticket' => $vendas > 0 ? round($total / $vendas, 2) : null,
            'vendas' => $vendas,
            'vencido' => $this->vencido($businessId, $loja),
            'clientes' => $comAnalises ? $this->clientes($businessId, $doPeriodo, $total) : null,
            'formas' => $comAnalises ? $this->formas($businessId, $doPeriodo) : null,
            'sumidos' => $comAnalises ? $this->sumidos($businessId, $loja) : null,
        ];
    }

    /** @return Builder<Transaction> */
    private function vendas(int $businessId, ?int $loja): Builder
    {
        $vendas = Transaction::query()
            ->where('transactions.business_id', $businessId)
            ->where('transactions.type', 'sell')
            ->where('transactions.status', 'final')
            ->when($loja !== null, fn ($q) => $q->where('transactions.location_id', $loja));
        LojasPermitidas::limite()($vendas);
        Transaction::filtrarSemBonificacao($vendas, 'transactions.sub_type');

        return $vendas;
    }

    /**
     * O que venceu e ainda não entrou, hoje: não depende do período. Só a dívida que a pessoa vê (US-FIN-102).
     *
     * @return array{total: float, vendas: int, faixas: list<array{faixa: string, valor: float}>}
     */
    private function vencido(int $businessId, ?int $loja): array
    {
        $vence = "IF(transactions.pay_term_type = 'days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY), DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH))";
        $faixas = ['Até 30 dias' => 0, '31 a 90 dias' => 0, '91 dias a 1 ano' => 0, 'Mais de 1 ano' => 0];
        $vendas = 0;

        $linhas = $this->vendas($businessId, $loja)->toBase()
            ->whereRaw(LojasDaPessoa::sql())
            ->whereIn('transactions.payment_status', ['due', 'partial'])
            ->whereNotNull('transactions.pay_term_number')
            ->whereNotNull('transactions.pay_term_type')
            ->whereRaw("DATE({$vence}) < ?", [now()->toDateString()])
            ->selectRaw("transactions.id as id, transactions.final_total as total, DATEDIFF(?, {$vence}) as dias,
                (SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = transactions.id) as pago", [now()->toDateString()])
            ->orderBy('transactions.id')
            ->get();

        foreach ($linhas->chunk(500) as $lote) {
            // O recebido só pelo Financeiro não tem pagamento na venda: a mesma regra das grades desta tela.
            $pagos = $this->financeiro->pagos($businessId, $lote->mapWithKeys(fn ($v) => [(int) $v->id => (int) round((float) $v->pago * 100)])->all());
            foreach ($lote as $v) {
                $falta = (int) round((float) $v->total * 100) - $pagos[(int) $v->id];
                if ($falta <= 0) {
                    continue;
                }
                $dias = (int) $v->dias;
                $faixas[match (true) {
                    $dias <= 30 => 'Até 30 dias',
                    $dias <= 90 => '31 a 90 dias',
                    $dias <= 365 => '91 dias a 1 ano',
                    default => 'Mais de 1 ano',
                }] += $falta;
                $vendas++;
            }
        }

        return [
            'total' => array_sum($faixas) / 100,
            'vendas' => $vendas,
            'faixas' => array_map(fn (string $faixa, int $centavos): array => ['faixa' => $faixa, 'valor' => $centavos / 100], array_keys($faixas), array_values($faixas)),
        ];
    }

    /**
     * @param  Builder<Transaction>  $vendas
     * @return list<array{id: int, nome: string, total: float, parte: int}>
     */
    private function clientes(int $businessId, Builder $vendas, float $totalDoPeriodo): array
    {
        return array_values($this->comContato($businessId, clone $vendas)
            ->orderByDesc('total')->orderBy('c.id')->limit(self::LINHAS)->get()
            ->map(fn ($c): array => ['id' => (int) $c->id, 'nome' => (string) $c->nome, 'total' => (float) $c->total, 'parte' => self::parte((float) $c->total, $totalDoPeriodo)])
            ->all());
    }

    /**
     * Quem mais comprou na vida entre os que não compram há mais de 90 dias. O cliente padrão do balcão fica fora:
     * ninguém liga para ele.
     *
     * @return list<array{id: int, nome: string, total: float, dias: int}>
     */
    private function sumidos(int $businessId, ?int $loja): array
    {
        return array_values($this->comContato($businessId, $this->vendas($businessId, $loja))
            ->where('c.is_default', 0)
            ->selectRaw('DATEDIFF(?, MAX(transactions.transaction_date)) as dias', [now()->toDateString()])
            ->havingRaw('dias > ?', [self::DIAS_SEM_COMPRAR])
            ->orderByDesc('total')->orderBy('c.id')->limit(self::LINHAS)->get()
            ->map(fn ($c): array => ['id' => (int) $c->id, 'nome' => (string) $c->nome, 'total' => (float) $c->total, 'dias' => (int) $c->dias])
            ->all());
    }

    /**
     * Contato de outra empresa num dado corrompido não aparece: o nome dele seria vazamento (Tier 0, ADR 0093).
     *
     * @param  Builder<Transaction>  $vendas
     */
    private function comContato(int $businessId, Builder $vendas): \Illuminate\Database\Query\Builder
    {
        return $vendas->toBase()
            ->join('contacts as c', 'c.id', '=', 'transactions.contact_id')
            ->where('c.business_id', $businessId)
            ->selectRaw("c.id as id, COALESCE(NULLIF(TRIM(c.supplier_business_name), ''), NULLIF(TRIM(c.name), ''), 'Cliente sem nome') as nome, SUM(transactions.final_total) as total")
            ->groupBy('c.id', 'c.name', 'c.supplier_business_name');
    }

    /**
     * Os pagamentos lançados nas vendas do período, já sem o troco. A parte é sobre todas as formas, não só as cinco mostradas.
     *
     * @param  Builder<Transaction>  $vendas
     * @return list<array{forma: string, total: float, parte: int}>
     */
    private function formas(int $businessId, Builder $vendas): array
    {
        $porForma = (clone $vendas)->toBase()
            ->join('transaction_payments as tp', 'tp.transaction_id', '=', 'transactions.id')
            ->selectRaw("COALESCE(tp.method, '') as forma, SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)) as total")
            ->groupBy(DB::raw("COALESCE(tp.method, '')"))
            ->orderByDesc('total')->get()
            ->filter(fn ($f): bool => (float) $f->total > 0);
        $tudo = (float) $porForma->sum(fn ($f): float => (float) $f->total);
        $daEmpresa = json_decode((string) Business::whereKey($businessId)->value('custom_labels'), true)['payments'] ?? [];

        return array_values($porForma->take(self::LINHAS)->map(fn ($f): array => [
            'forma' => (string) (($daEmpresa[$f->forma] ?? null) ?: (self::FORMAS[$f->forma] ?? 'Outra forma')),
            'total' => (float) $f->total,
            'parte' => self::parte((float) $f->total, $tudo),
        ])->all());
    }

    private static function parte(float $valor, float $total): int
    {
        return $total > 0 ? (int) round($valor / $total * 100) : 0;
    }
}

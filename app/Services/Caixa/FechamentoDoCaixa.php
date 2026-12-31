<?php

declare(strict_types=1);

namespace App\Services\Caixa;

use App\CashRegister;
use App\User;
use App\Utils\CashRegisterUtil;
use App\Utils\ModuleUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O fechamento de um caixa para a tela nova (/cash-register/{id}, /cash-register/register-details e a contagem em
 * /cash-register/close-register). Nenhuma consulta própria de valor: os números saem de `CashRegisterUtil`, os mesmos da janela
 * da clássica, e o esperado em dinheiro é a expressão com que ela preenche o campo que grava.
 *
 * Tier 0 (ADR 0093): só caixa da empresa da sessão.
 */
final class FechamentoDoCaixa
{
    private const FORMAS = ['cash', 'card', 'cheque', 'bank_transfer', 'advance', 'custom_pay_1', 'custom_pay_2', 'custom_pay_3',
        'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7', 'other'];

    private const ROTULOS = ['cash' => 'Dinheiro', 'card' => 'Cartão', 'cheque' => 'Cheque', 'bank_transfer' => 'Transferência', 'advance' => 'Adiantamento', 'other' => 'Outros'];

    public function __construct(private readonly CashRegisterUtil $caixas, private readonly ModuleUtil $modulos) {}

    /** O caixa pedido, ou o que a pessoa tem aberto. Null quando ela não tem nenhum aberto. */
    public function caixa(int $empresa, User $quem, ?int $id): ?CashRegister
    {
        if ($id === null) {
            return CashRegister::where('business_id', $empresa)->where('user_id', $quem->id)->where('status', 'open')->first();
        }

        return CashRegister::where('business_id', $empresa)->findOrFail($id);
    }

    /** US-FIN-117: o que o caixa recebeu pelo Financeiro, menos o que foi desfeito de lá. Não é venda, e o vale fica à parte. */
    public static function recebidoNoFinanceiro(int $caixa): float
    {
        $origem = fn ($q) => $q->from('cash_register_transactions as o')->whereNotNull('o.fin_baixa_id')
            ->where(fn ($w) => $w->whereColumn('o.id', 'crt.id')->orWhereColumn('o.id', 'crt.desfaz_linha_id'))->selectRaw('1');

        return round((float) DB::table('cash_register_transactions as crt')->where('crt.cash_register_id', $caixa)->whereExists($origem)
            ->whereIn('crt.transaction_type', ['sell', 'refund'])->selectRaw("SUM(IF(crt.transaction_type = 'sell', crt.amount, -1 * crt.amount)) as v")->value('v'), 2);
    }

    /** @return array<string, mixed> */
    public function resumo(CashRegister $caixa): array
    {
        $empresa = (int) $caixa->business_id;
        $d = $this->caixas->getRegisterDetails($caixa->id);
        $aberto = $caixa->status === 'open';
        $fim = $caixa->closed_at ?: Carbon::now()->toDateTimeString();
        $vendido = $this->caixas->getRegisterTransactionDetails($caixa->user_id, $d->open_time, $fim, (bool) $this->modulos->isModuleEnabled('types_of_service'));
        $nomes = $this->caixas->payment_types(null, true, $empresa);

        // Vale-presente, sinal e crédito têm linha própria (UC-VLOJ-800): dentro da forma, as linhas não somavam o total das vendas.
        $semVenda = DB::table('cash_register_transactions')->where('cash_register_id', $caixa->id)->whereNull('transaction_id')
            ->whereIn('transaction_type', ['sell', 'refund'])->groupBy('pay_method', 'transaction_type')
            ->selectRaw("CONCAT(pay_method, '|', transaction_type) as chave, SUM(amount) as valor")->pluck('valor', 'chave');
        $formas = [];
        foreach (self::FORMAS as $f) {
            $linha = [
                'chave' => $f,
                'rotulo' => self::ROTULOS[$f] ?? (string) ($nomes[$f] ?? $f),
                'vendas' => $this->centavos((float) $d->{"total_{$f}"} - (float) ($semVenda["{$f}|sell"] ?? 0)),
                'devolucoes' => $this->centavos((float) $d->{"total_{$f}_refund"} - (float) ($semVenda["{$f}|refund"] ?? 0)),
                'despesas' => $this->centavos((float) $d->{"total_{$f}_expense"}),
            ];
            if ($f === 'cash' || $linha['vendas'] != 0 || $linha['devolucoes'] != 0 || $linha['despesas'] != 0) {
                $formas[] = $linha;
            }
        }

        $t = $vendido['transaction_details'];
        $financeiro = self::recebidoNoFinanceiro((int) $caixa->id);
        $esperado = $this->centavos((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund
            - (float) $d->total_cash_expense + (float) $d->total_movimento_caixa);
        $informado = $aberto ? null : $this->centavos((float) $caixa->closing_amount);
        $somaDosProdutos = (float) $vendido['product_details']->sum('total_amount');

        return [
            'id' => (int) $caixa->id,
            'aberto' => $aberto,
            // A hora gravada, como a janela da clássica e a tela Caixa do dia; dia/mês/ano por extenso no padrão brasileiro.
            'aberto_em' => $this->quando($d->open_time),
            'fechado_em' => $aberto ? null : $this->quando($caixa->closed_at),
            'pessoa' => trim((string) preg_replace('/\s+/', ' ', (string) $d->user_name)),
            'email' => (string) $d->email,
            'loja' => (string) $d->location_name,
            'observacao' => (string) $d->closing_note,
            'formas' => $formas,
            'soma_das_formas' => array_map(fn (string $c) => $this->centavos(array_sum(array_column($formas, $c))),
                ['vendas' => 'vendas', 'devolucoes' => 'devolucoes', 'despesas' => 'despesas']),
            'totais' => [
                'troco_inicial' => $this->centavos((float) $d->cash_in_hand),
                'vendas' => $this->centavos((float) $d->total_sale),
                'sem_venda' => $this->centavos((float) $d->total_sem_venda - $financeiro),
                'do_financeiro' => $financeiro,
                'devolucoes' => $this->centavos((float) $d->total_refund),
                'despesas' => $this->centavos((float) $d->total_expense),
                'movimentos' => $this->centavos((float) $d->total_movimento_caixa),
                'vendido' => $this->centavos((float) $t->total_sales),
                // O devolvido não é venda a prazo: a clássica o soma aqui, porque desconta a devolução do recebido.
                'a_prazo' => $this->centavos((float) $t->total_sales - array_sum(array_column($formas, 'vendas'))),
                'dinheiro_vendas' => $this->centavos((float) $d->total_cash),
                'dinheiro_devolucoes' => $this->centavos((float) $d->total_cash_refund),
                'dinheiro_despesas' => $this->centavos((float) $d->total_cash_expense),
            ],
            'conferencia' => [
                'esperado' => $esperado,
                'informado' => $informado,
                'diferenca' => $informado === null ? null : $this->centavos($informado - $esperado),
                'cartoes' => (int) ($aberto ? $d->total_card_slips : $caixa->total_card_slips),
                'cheques' => (int) ($aberto ? $d->total_cheques : $caixa->total_cheques),
            ],
            'cedulas' => collect((array) $caixa->denominations)->filter(fn ($n) => (int) $n > 0)
                ->map(fn ($n, $valor) => ['valor' => (float) $valor, 'quantidade' => (int) $n, 'total' => $this->centavos((float) $valor * (int) $n)])
                ->sortByDesc('valor')->values()->all(),
            'produtos' => $vendido['product_details']->map(fn ($p) => [
                'sku' => (string) $p->sku,
                'nome' => $p->product_type === 'variable' ? "{$p->product_name} {$p->product_variation_name} - {$p->variation_name}" : (string) $p->product_name,
                'quantidade' => (float) $p->total_quantity,
                'total' => $this->centavos((float) $p->total_amount),
            ])->values()->all(),
            'marcas' => $vendido['product_details_by_brand']->map(fn ($m) => ['nome' => (string) ($m->brand_name ?? 'Sem marca'),
                'quantidade' => (float) $m->total_quantity, 'total' => $this->centavos((float) $m->total_amount)])->values()->all(),
            'tipos_de_servico' => $vendido['types_of_service_details']?->map(fn ($s) => ['nome' => (string) ($s->types_of_service_name ?? 'Sem tipo'),
                'total' => $this->centavos((float) $s->total_sales)])->values()->all(),
            'rodape' => [
                'quantidade' => (float) $vendido['product_details']->sum('total_quantity'),
                'produtos' => $this->centavos($somaDosProdutos),
                'imposto' => $this->centavos((float) $t->total_tax),
                'desconto' => $this->centavos((float) $t->total_discount),
                'frete' => $this->centavos((float) $t->total_shipping_charges),
                'total' => $this->centavos($somaDosProdutos + (float) $t->total_tax - (float) $t->total_discount + (float) $t->total_shipping_charges),
            ],
        ];
    }

    /**
     * O que a contagem do fechamento precisa além do resumo: as cédulas e moedas cadastradas em Configurações do PDV e, na empresa
     * que ligou a conferência por forma (US-FIN-099), as formas que também se contam.
     *
     * @param  array<string, mixed>  $resumo
     * @return array<string, mixed>
     */
    public function contagem(CashRegister $caixa, array $resumo, ?string $configuracaoDoPdv): array
    {
        $pdv = (array) json_decode((string) $configuracaoDoPdv, true);
        $porForma = app(\App\Contracts\Financeiro\ConferenciaDoCaixa::class)->ligada((int) $caixa->business_id);

        return [
            'user_id' => (int) $caixa->user_id,
            'cash_register_id' => (int) $caixa->id,
            'cedulas' => collect(explode(',', (string) ($pdv['cash_denominations'] ?? '')))->map(fn (string $c) => trim($c))
                ->filter(fn (string $c) => is_numeric($c) && (float) $c > 0)->unique()->sortByDesc(fn (string $c) => (float) $c)->values()->all(),
            'formas' => $porForma ? collect($resumo['formas'])->where('chave', '!=', 'cash')->where('chave', '!=', 'advance')
                ->map(fn (array $f) => ['chave' => $f['chave'], 'rotulo' => $f['rotulo']])->values()->all() : [],
        ];
    }

    private function quando(mixed $quando): string
    {
        return $quando ? Carbon::parse((string) $quando)->format('d/m/Y H:i') : '';
    }

    private function centavos(float $valor): float
    {
        $valor = round($valor, 2);

        return $valor == 0 ? 0.0 : $valor;
    }
}

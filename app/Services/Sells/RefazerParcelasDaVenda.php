<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\LojaException;
use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A venda com carnê (plano de parcelas gravado) que é editada depois (UC-VLOJ-597 a 599).
 *
 * ⚠️ TIER 0 — VALOR. Mudar o total sem mandar parcelas novas apagava as do carnê já entregue e deixava uma conta só. Agora
 * a edição é recusada com o motivo, e a tela oferece refazer: as parcelas com recebimento ficam como estão, e o que falta
 * (total − pago na venda − parcelas que ficam) é dividido nas novas, em centavos, com a diferença na última.
 *
 * Só com a chave `crediario` da empresa: desligada, a edição da venda em parcelas segue como sempre foi (UC-VLOJ-614).
 * Só olha venda com plano que ainda vale (o total do plano é o da venda). Sem plano, nada muda.
 */
final class RefazerParcelasDaVenda
{
    public function __construct(private readonly PlanoDeParcelasDaVenda $plano, private readonly RegrasDaLoja $regras) {}

    /**
     * Antes de gravar: por que esta edição não pode seguir. null = pode.
     *
     * @param  array<array-key, mixed>  $input  o pedido da tela
     */
    public function recusa(Transaction $antes, float $novoTotal, array $input): ?string
    {
        if (($input['status'] ?? 'final') !== 'final') {
            return $this->recusaDeixarDeValer($antes);
        }
        $plano = $this->vigente($antes, self::daV3($input));
        if ($plano === []) {
            return null;
        }
        if (! empty($input['refazer_parcelas'])) {
            try {
                $this->pedido($input['refazer_parcelas'], $antes);
            } catch (LojaException $e) {
                return $e->getMessage();
            }

            return null;
        }
        $novo = PlanoDeParcelasDaVenda::centavos($novoTotal);
        if ($novo === $plano[0]['total'] || ! empty($input['parcelas_plano'])) {
            return null;
        }
        $n = count($plano);

        return 'Esta venda tem carnê em '.$n.($n === 1 ? ' parcela' : ' parcelas').', '.self::rs($plano[0]['total']).' ao todo. Com a mudança o total vai para '
            .self::rs($novo).': refaça as parcelas.';
    }

    /**
     * UC-VLOJ-642: a venda com carnê já recebida, ou trocada por um acordo, não volta a rascunho. O dinheiro ficaria sem venda, e a
     * cliente pagaria parcela de uma compra que não existe mais.
     */
    private function recusaDeixarDeValer(Transaction $antes): ?string
    {
        $biz = (int) $antes->business_id;
        if ($antes->getRawOriginal('type') !== 'sell' || $antes->getRawOriginal('status') !== 'final' || ! $this->regras->ligada($biz, 'crediario')
            || PlanoDeParcelasDaVenda::daVenda($biz, (int) $antes->id) === []) {
            return null;
        }
        $acordo = app(PagamentoDaVendaPeloFinanceiro::class)->ondeReceber($biz, (int) $antes->id);
        if ($acordo !== null) {
            return 'As parcelas desta venda foram trocadas por um acordo, então ela não volta a rascunho. Desfaça o acordo no Financeiro antes.';
        }
        $pago = PlanoDeParcelasDaVenda::centavos(DB::table('transaction_payments')->where('business_id', $biz)->where('transaction_id', $antes->id)
            ->selectRaw('SUM(IF(is_return = 1, -1 * amount, amount)) AS pago')->value('pago'));
        $ids = array_column($this->titulos($antes), 'id');
        $baixado = $ids === [] ? 0 : PlanoDeParcelasDaVenda::centavos(DB::table('fin_titulo_baixas')->where('business_id', $biz)->whereIn('titulo_id', $ids)
            ->whereNull('transaction_payment_id')->sum('valor_baixa'));

        return $pago + $baixado > 0
            ? 'Esta venda tem carnê com '.self::rs($pago + $baixado).' já recebidos, então não volta a rascunho. Desfaça os recebimentos antes, ou faça a devolução.' : null;
    }

    /**
     * Depois de gravar os itens e os pagamentos, dentro da mesma transação.
     *
     * @param  list<array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null, total: int}>  $antes  de `vigente`, lido antes de gravar
     * @param  array<array-key, mixed>  $input
     */
    public function aplicar(Transaction $venda, array $antes, array $input): void
    {
        if ($antes === [] || $venda->getRawOriginal('status') !== 'final') {
            return;
        }
        $total = PlanoDeParcelasDaVenda::centavos($venda->final_total);
        if (empty($input['refazer_parcelas'])) {
            if ($total === $antes[0]['total']) {
                return;
            }
            if (empty($input['parcelas_plano']) || $this->comRecebimento($venda, $antes) !== []) {
                throw new LojaException('Esta venda tem carnê: refaça as parcelas para mudar o total.');
            }
            $this->plano->gravar($venda, $input['parcelas_plano']); // a Venda V3 manda o plano inteiro

            return;
        }
        ['quantidade' => $quantas, 'primeiro' => $primeiro] = $this->pedido($input['refazer_parcelas'], $venda);
        $ficam = $this->comRecebimento($venda, $antes);
        $pago = PlanoDeParcelasDaVenda::centavos(DB::table('transaction_payments')->where('business_id', $venda->business_id)
            ->where('transaction_id', $venda->id)->selectRaw('SUM(IF(is_return = 1, -1 * amount, amount)) AS pago')->value('pago'));
        $falta = $total - $pago - array_sum(array_column($ficam, 'centavos'));
        if ($falta < 0) {
            throw new LojaException('As parcelas já recebidas passam do novo total da venda em '.self::rs(-1 * $falta).'. Devolva a diferença ou estorne o recebimento antes.');
        }
        if ($falta === 0) {
            return; // tudo pago: o plano antigo deixa de valer e o Financeiro cancela as parcelas em aberto
        }
        $quantas = min($quantas, $falta); // nunca parcela de 0,00
        $modelo = array_values(array_filter($antes, fn (array $p) => ! isset($ficam[$p['numero']])))[0] ?? $antes[0];
        $novas = [];
        $base = intdiv($falta, $quantas);
        for ($i = 0; $i < $quantas; $i++) {
            $novas[] = ['centavos' => $i === $quantas - 1 ? $falta - $base * ($quantas - 1) : $base,
                'vencimento' => Carbon::parse($primeiro)->addMonthsNoOverflow($i)->toDateString(), 'forma' => $modelo['forma'], 'conta' => $modelo['conta']];
        }
        // A parcela com recebimento guarda o número dela; as novas ocupam os outros.
        $plano = [];
        for ($numero = 1; $novas !== [] || ($ficam !== [] && $numero <= max(array_keys($ficam))); $numero++) {
            $p = $ficam[$numero] ?? array_shift($novas);
            if ($p === null) {
                throw new LojaException('Use mais parcelas: a de número '.max(array_keys($ficam)).' já teve recebimento e fica onde está.');
            }
            $plano[] = ['valor' => PlanoDeParcelasDaVenda::reais($p['centavos']), 'vencimento' => $p['vencimento'], 'forma_pagamento' => $p['forma'], 'conta_bancaria_id' => $p['conta']];
        }
        $this->plano->gravar($venda, $plano);
    }

    /** O plano que ainda vale para esta venda (o mesmo teste do Financeiro e do carnê); vazio sem a chave `crediario`. @return list<array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null, total: int}> */
    public function vigente(Transaction $venda, bool $daV3 = false): array
    {
        $plano = $venda->getRawOriginal('type') === 'sell' && $venda->getRawOriginal('status') === 'final'
            && ($daV3 || $this->regras->ligada((int) $venda->business_id, 'crediario'))
            ? PlanoDeParcelasDaVenda::daVenda((int) $venda->business_id, (int) $venda->id) : [];

        return $plano !== [] && $plano[0]['total'] === PlanoDeParcelasDaVenda::centavos($venda->final_total) ? $plano : [];
    }

    /**
     * O carnê na tela Editar venda. null = venda sem carnê.
     *
     * @return array{parcelas: list<array{numero: int, valor: float, vencimento: string, recebida: bool}>, maxParcelas: int}|null
     */
    public function paraTela(Transaction $venda, bool $daV3 = false): ?array
    {
        $plano = $this->vigente($venda, $daV3);
        if ($plano === []) {
            return null;
        }
        $abertas = array_filter(array_map(fn (object $t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0.004 ? (int) ($t->parcela_numero ?? 1) : null,
            $this->titulos($venda)));

        return ['parcelas' => array_map(fn (array $p) => ['numero' => $p['numero'], 'valor' => $p['centavos'] / 100, 'vencimento' => $p['vencimento'],
            'recebida' => ! in_array($p['numero'], $abertas, true)], $plano), 'maxParcelas' => PlanoDeParcelasDaVenda::MAX_PARCELAS];
    }

    /**
     * Parcelas em que o Financeiro já mexeu (baixa, ou parte separada): ele não as reescreve, então aqui também ficam.
     * O pagamento lançado na venda não prende parcela: ele entra na conta como pago.
     *
     * @param  list<array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null, total: int}>  $plano
     * @return array<int, array{numero: int, centavos: int, vencimento: string, forma: string, conta: int|null, total: int}> por número
     */
    private function comRecebimento(Transaction $venda, array $plano): array
    {
        $presas = [];
        foreach ($this->titulos($venda) as $t) {
            $baixas = DB::table('fin_titulo_baixas')->where('business_id', $venda->business_id)->where('titulo_id', $t->id);
            // Na 1ª parcela (o título da venda) o pagamento da venda também é baixa; só conta o que veio de outro lugar.
            $temBaixa = $t->parcela_numero === null ? abs((float) $baixas->whereNull('transaction_payment_id')->sum('valor_baixa')) > 0.004 : $baixas->exists();
            $separada = DB::table('fin_titulos')->where('business_id', $venda->business_id)->where('titulo_pai_id', $t->id)->where('origem', 'manual')
                ->where('status', '!=', 'cancelado')->whereNull('deleted_at')->exists();
            if ($temBaixa || $separada) {
                $presas[(int) ($t->parcela_numero ?? 1)] = true;
            }
        }

        return array_intersect_key(array_column($plano, null, 'numero'), $presas);
    }

    /** @return list<object> os títulos da venda: o dela (1ª parcela) e um por parcela seguinte */
    private function titulos(Transaction $venda): array
    {
        return ! Schema::hasTable('fin_titulos') ? [] : DB::table('fin_titulos')->where('business_id', $venda->business_id)->where('origem', 'venda')
            ->where('origem_id', $venda->id)->whereNull('deleted_at')->where('status', '!=', 'cancelado')->get(['id', 'parcela_numero', 'status', 'valor_aberto'])->all();
    }

    /** @return array{quantidade: int, primeiro: string} */
    private function pedido(mixed $p, Transaction $venda): array
    {
        $n = is_array($p) ? filter_var($p['quantidade'] ?? null, FILTER_VALIDATE_INT) : false;
        if ($n === false || $n < 1 || $n > PlanoDeParcelasDaVenda::MAX_PARCELAS) {
            throw new LojaException('Refazer as parcelas: escolha de 1 a '.PlanoDeParcelasDaVenda::MAX_PARCELAS.' parcelas.');
        }
        $primeiro = is_string($p['primeiro'] ?? null) ? $p['primeiro'] : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $primeiro, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || $primeiro < substr((string) $venda->transaction_date, 0, 10)) {
            throw new LojaException('Refazer as parcelas: o primeiro vencimento precisa ser uma data depois da venda.');
        }

        return ['quantidade' => $n, 'primeiro' => $primeiro];
    }

    /**
     * A Venda V3 mostra e refaz as parcelas da venda fechada (UC-V467), com ou sem a chave `crediario`: sem isto, mudar a
     * medida de uma venda em 3 vezes trocava as três contas por uma só, sem avisar.
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function daV3(array $input): bool
    {
        return ($input['origem_tela'] ?? null) === IniciarPipelineVendaV3::ORIGEM;
    }

    private static function rs(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}

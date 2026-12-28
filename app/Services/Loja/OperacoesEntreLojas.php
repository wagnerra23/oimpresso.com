<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Cada vez que o dinheiro ou o crédito de uma loja passou por outra (caso M08, UC-VLOJ-670 a 679). Só lê.
 *
 * Quem deve a quem, em todo caso: quem ficou com o dinheiro deve a quem entregou a peça ou devolveu o valor.
 *
 *  - PARCELA: recebida no caixa da B, de venda da A → B deve à A. Vale o turno em que o dinheiro entrou, já com multa e juros.
 *  - TROCA: devolução paga no caixa da B, de venda da A → A deve à B. Virou crédito da cliente na B: A deve à B do mesmo jeito, porque a B
 *    assumiu o crédito e a A ficou com o dinheiro da venda.
 *  - PARCELA DE ACORDO: recebida na B → B deve a cada loja cuja venda entrou no acordo, na proporção de cada uma ({@see OrigemDoAcordo}).
 *  - CRÉDITO e ADIANTAMENTO: a cliente gasta na C o que ganhou ou deixou na B → B deve à C ({@see CreditoEntreLojas}). O sinal de reserva é
 *    um adiantamento. É isto que zera a conta quando ela troca na B e volta a comprar na A.
 *  - VALE-PRESENTE: vendido na A e usado na B → A deve à B; vendido ou devolvido em outro caixa que não o da loja do vale, também conta.
 *  - CONTA: despesa ou compra da A paga com o dinheiro do caixa da B → A deve à B (só com a gaveta completa, que põe a conta no turno).
 *  - ESTORNO: adiantamento ou parcela de acordo que entrou no caixa da B e foi devolvido pelo da C → B deve à C.
 *
 * O que NÃO entra: recebimento fora do caixa (Financeiro, boleto, link, sem turno aberto), que não é de loja nenhuma; o custo da peça que
 * mudou de loja (peça de outra loja, pedido do site retirado em outra, consignação, franquia), que é da transferência; e crédito que venceu
 * sem uso, que ninguém gastou.
 *
 * Tier 0: a empresa é sempre explícita.
 *
 * @phpstan-type Operacao array{chave: string, tipo: string, dia: string, deve: int, recebe: int, valor: int, documento: string}
 */
final class OperacoesEntreLojas
{
    public function __construct(private readonly OrigemDoAcordo $acordos, private readonly CreditoEntreLojas $creditos) {}

    public const TIPOS = ['parcela' => 'Recebimento de venda da outra loja', 'troca' => 'Troca ou devolução', 'credito' => 'Crédito de troca usado', 'vale' => 'Vale-presente',
        'adiantamento' => 'Adiantamento usado', 'conta' => 'Conta da outra loja paga neste caixa', 'estorno' => 'Recebimento devolvido por outro caixa'];

    /** @return array<string, array{chave: string, tipo: string, dia: string, deve: int, recebe: int, valor: int, documento: string}> por chave, valor em centavos */
    public function desde(int $biz, string $de): array
    {
        $saida = [];
        // A chave leva as duas lojas: se a operação mudar de loja, a antiga some e a nova aparece, e o acerto corrige as duas.
        $por = function (string $origem, string $tipo, string $dia, int $deve, int $recebe, float $valor, string $documento) use (&$saida, $de): void {
            $centavos = (int) round($valor * 100);
            if ($centavos === 0 || $deve === $recebe || $deve === 0 || $recebe === 0 || $dia < $de) {
                return;
            }
            if ($centavos < 0) {
                [$deve, $recebe, $centavos] = [$recebe, $deve, -$centavos];
            }
            $chave = "{$origem}:{$deve}:{$recebe}";
            $saida[$chave] = ['chave' => $chave, 'tipo' => $tipo, 'dia' => $dia, 'deve' => $deve, 'recebe' => $recebe, 'valor' => $centavos, 'documento' => mb_substr($documento, 0, 120)];
        };
        $this->peloCaixa($biz, $de, $por);
        $this->acordos($biz, $de, $por);
        $this->desfeitos($biz, $de, $por);
        $this->vales($biz, $de, $por);
        $this->creditos->passar($biz, $por);

        return $saida;
    }

    /** O dinheiro que passou por um turno, de venda, devolução ou conta de outra loja. */
    private function peloCaixa(int $biz, string $de, callable $por): void
    {
        $linhas = DB::table('cash_register_transactions as m')->join('cash_registers as c', 'c.id', '=', 'm.cash_register_id')->join('transactions as t', 't.id', '=', 'm.transaction_id')
            ->leftJoin('transactions as v', 'v.id', '=', 't.return_parent_id')->where('c.business_id', $biz)->where('t.business_id', $biz)
            ->whereIn('t.type', ['sell', 'opening_balance', 'sell_return', 'purchase', 'expense'])->whereIn('m.transaction_type', ['sell', 'refund', 'expense'])->where('m.pay_method', '<>', 'advance')
            ->where('m.created_at', '>=', $de.' 00:00:00')->whereRaw('c.location_id <> COALESCE(v.location_id, t.location_id)')->orderBy('m.id')
            ->get(['m.id', 'm.amount', 'm.type', 'm.created_at', 'c.location_id as caixa', 't.type as documento', 't.invoice_no', 't.ref_no', 'v.invoice_no as da_venda', DB::raw('COALESCE(v.location_id, t.location_id) as dona')]);
        foreach ($linhas as $l) {
            [$tipo, $documento] = match ($l->documento) {
                'sell_return' => ['troca', "Devolução da venda {$l->da_venda}"],
                'opening_balance' => ['parcela', 'Saldo anterior da cliente'],
                'purchase' => ['conta', "Compra {$l->ref_no}"],
                'expense' => ['conta', "Despesa {$l->ref_no}"],
                default => ['parcela', "Venda {$l->invoice_no}"],
            };
            $por("caixa-{$l->id}", $tipo, substr((string) $l->created_at, 0, 10), (int) $l->caixa, (int) $l->dona, ($l->type === 'credit' ? 1 : -1) * (float) $l->amount, $documento);
        }
    }

    /** A parcela de acordo entra no turno sem venda (RecebimentoDaDivida::pagarAcordo): a loja vem das vendas que o acordo juntou. */
    private function acordos(int $biz, string $de, callable $por): void
    {
        foreach ($this->acordos->recebidos($biz, $de) as $r) {
            foreach ($r['partes'] as $venda => $p) {
                $por("acordo-{$r['id']}-{$venda}", 'parcela', $r['dia'], $r['caixa'], $p['loja'], $p['centavos'] / 100, "Acordo da venda {$p['numero']}");
            }
        }
    }

    private function vales(int $biz, string $de, callable $por): void
    {
        $linhas = DB::table('vale_presente_movimentos as m')->join('vales_presente as v', 'v.id', '=', 'm.vale_id')->leftJoin('transactions as t', 't.id', '=', 'm.transaction_id')
            ->leftJoin('transaction_payments as p', 'p.id', '=', 'm.transaction_payment_id')->leftJoin('cash_register_transactions as x', 'x.id', '=', 'p.turno_linha_id')
            ->leftJoin('cash_registers as c', fn ($j) => $j->on('c.id', '=', 'x.cash_register_id')->where('c.business_id', $biz))
            ->where('m.business_id', $biz)->where('v.business_id', $biz)->whereNotNull('v.location_id')->where('m.created_at', '>=', $de.' 00:00:00')->orderBy('m.id')
            ->get(['m.id', 'm.tipo', 'm.valor', 'm.created_at', 'v.codigo', 'v.location_id as dona', 't.location_id as usada', 't.invoice_no', 'c.location_id as caixa']);
        foreach ($linhas as $l) {
            $noBalcao = in_array($l->tipo, ['emissao', 'cancelamento'], true);
            $outra = (int) ($noBalcao ? $l->caixa : $l->usada);
            // Emissão (+): o caixa ficou com o dinheiro e deve à loja do vale. Uso e devolução (−): a loja do vale deve a quem entregou.
            $por("vale-{$l->id}", 'vale', substr((string) $l->created_at, 0, 10), $outra, (int) $l->dona, (float) $l->valor,
                'Vale final '.substr((string) $l->codigo, -4).($noBalcao ? '' : ", venda {$l->invoice_no}"));
        }
    }

    /** O dinheiro que entrou por um caixa e foi devolvido por outro, quando o recebimento foi apagado: quem ficou com ele deve a quem devolveu. */
    private function desfeitos(int $biz, string $de, callable $por): void
    {
        $linhas = DB::table('cash_register_transactions as m')->join('cash_registers as c', 'c.id', '=', 'm.cash_register_id')->join('cash_register_transactions as e', 'e.id', '=', 'm.desfaz_linha_id')
            ->join('cash_registers as o', 'o.id', '=', 'e.cash_register_id')->where('c.business_id', $biz)->where('o.business_id', $biz)->where('m.created_at', '>=', $de.' 00:00:00')->whereColumn('c.location_id', '<>', 'o.location_id')
            ->orderBy('m.id')->get(['m.id', 'm.amount', 'm.created_at', 'c.location_id as devolveu', 'o.location_id as recebeu']);
        foreach ($linhas as $l) {
            $por("desfaz-{$l->id}", 'estorno', substr((string) $l->created_at, 0, 10), (int) $l->recebeu, (int) $l->devolveu, (float) $l->amount, 'Recebimento sem venda, apagado');
        }
    }
}

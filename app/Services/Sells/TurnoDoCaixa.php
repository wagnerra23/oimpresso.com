<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\CashRegister;
use App\CashRegisterTransaction;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O turno do caixa conta o dinheiro que passou por ele (UC-SCAIXA-16..20, regra do Wagner em 2026-12-24).
 *
 * A tela de venda manda `is_direct_sale = 1` até no balcão, e o turno só somava a venda do PDV antigo. O "esperado em
 * dinheiro" ficava só com a abertura e o fechamento nunca batia. Agora, quem vende ou reembolsa com o próprio turno aberto
 * lança o valor nele. Sem turno aberto nada muda: vender não exige caixa.
 *
 * - Venda: entra pela forma de pagamento, já sem o troco.
 * - Reembolso da devolução e estorno no cartão: saem do turno de quem pagou o cliente.
 * - Pagamento editado ou removido: acerta no turno em que entrou, se ele ainda está aberto; senão, no turno aberto de quem
 *   mexeu. Turno fechado não se altera (regra do Luiz, 2026-12-14).
 *
 * Fica de fora o lançamento com data de antes do turno: aquele dinheiro não passou por esta gaveta.
 *
 * Tier 0 (ADR 0093): `cash_registers` não tem escopo global; aqui é sempre pela empresa da venda.
 */
final class TurnoDoCaixa
{
    private const EPS = 0.005;

    /** Venda finalizada agora: lança no turno aberto da pessoa o que ela recebeu. */
    public function registrarVenda(Transaction $venda, int $userId): bool
    {
        $turno = $this->aberto((int) $venda->business_id, $userId);
        if ($turno === null || $this->antesDoTurno($turno, $venda->transaction_date)) {
            return false;
        }
        $jaContado = $this->liquidoPorForma((int) $venda->id);
        foreach ($this->pagoPorForma($venda) as $forma => $valor) {
            $falta = round($valor - ($jaContado[$forma] ?? 0.0), 2);
            if ($falta > self::EPS) {
                $this->lancar($turno, (int) $venda->id, (string) $forma, 'credit', 'sell', $falta);
            }
        }

        return true;
    }

    /**
     * US-FIN-104, só na empresa que ligou `gaveta_completa`: conta antiga recebida, compra ou despesa paga com o caixa
     * aberto também passou pela gaveta. O pagamento pela ficha do contato entra conta por conta, e a sobra (sinal) à parte.
     */
    public function registrarPagamento(TransactionPayment $pagamento, int $userId): void
    {
        $biz = (int) $pagamento->business_id;
        if (! self::gavetaCompleta($biz) || $pagamento->getRawOriginal('method') === 'advance' || ! empty($pagamento->is_return)) {
            return;
        }
        $turno = $this->aberto($biz, $userId);
        if ($turno === null || $this->antesDoTurno($turno, $pagamento->paid_on)) {
            return;
        }
        $partes = empty($pagamento->transaction_id) ? TransactionPayment::where('business_id', $biz)->where('parent_id', $pagamento->id)->get()->all() : [$pagamento];
        // Com a multa e os juros da loja: é o que entrou na gaveta. Com o crediário ligado, a venda recebida e a sobra
        // já foram lançadas por `registrarRecebimento` e `registrarSobra`.
        $jaLancado = $this->contaCrediario($biz);
        $sobra = empty($pagamento->transaction_id) ? $pagamento->valorRecebido() : 0.0;
        $forma = (string) $pagamento->getRawOriginal('method');
        foreach ($partes as $p) {
            $tipo = (string) Transaction::where('business_id', $biz)->whereKey($p->transaction_id)->value('type');
            $sobra -= $p === $pagamento ? 0.0 : $p->valorRecebido();
            if (in_array($tipo, ['sell', 'opening_balance'], true)) {
                if (! $jaLancado) {
                    $this->lancar($turno, (int) $p->transaction_id, $forma, 'credit', 'sell', $p->valorRecebido());
                }
            } elseif (in_array($tipo, self::SAI, true)) {
                $this->lancar($turno, (int) $p->transaction_id, $forma, 'debit', 'expense', (float) $p->amount);
            }
        }
        if ($sobra > self::EPS) {
            $sai = $pagamento->getRawOriginal('payment_type') === 'debit';
            if ($jaLancado && ! $sai) {
                return;
            }
            $this->lancar($turno, null, $forma, $sai ? 'debit' : 'credit', $sai ? 'expense' : 'sell', round($sobra, 2));
        }
    }

    private const SAI = ['purchase', 'expense'];

    private static function gavetaCompleta(int $businessId): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('fin_recursos')
            && DB::table('fin_recursos')->where('business_id', $businessId)->where('recurso', 'gaveta_completa')->where('ligado', true)->exists();
    }

    /** O dinheiro que saiu (compra, despesa) ou entrou como sinal volta, no turno que ainda está aberto. */
    private function desfazerNaGaveta(TransactionPayment $pagamento, ?int $transactionId): void
    {
        $forma = (string) $pagamento->getRawOriginal('method');
        $linha = DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')
            ->where('t.business_id', $pagamento->business_id)->where('t.status', 'open')->where('m.transaction_id', $transactionId)
            ->where('m.pay_method', $forma)->whereIn('m.transaction_type', ['sell', 'expense'])->where('m.amount', round((float) $pagamento->amount, 2))
            ->orderByDesc('m.id')->first(['m.cash_register_id', 'm.type', 'm.transaction_type']);
        $turno = $linha === null ? null : CashRegister::where('business_id', $pagamento->business_id)->find($linha->cash_register_id);
        if ($turno !== null) {
            // Negativo no mesmo tipo: a coluna do turno volta ao que era, em vez de virar outra coisa.
            $this->lancar($turno, $transactionId, $forma, $linha->type, $linha->transaction_type, -1 * (float) $pagamento->amount);
        }
    }

    /** Devolução paga ao cliente: sai do turno aberto de quem pagou. */
    public function registrarReembolso(TransactionPayment $pagamento, int $userId): bool
    {
        $turno = $this->aberto((int) $pagamento->business_id, $userId);
        if ($turno === null || $this->antesDoTurno($turno, $pagamento->paid_on)) {
            return false;
        }
        $this->lancar($turno, (int) $pagamento->transaction_id, (string) $pagamento->getRawOriginal('method'), 'debit', 'refund', (float) $pagamento->amount);

        return true;
    }

    /**
     * Dinheiro sem venda que entrou ou saiu agora (o sinal da reserva, UC-VLOJ-542): vai para o turno aberto de quem recebeu
     * ou devolveu. Devolve a linha do turno; nulo = sem turno aberto. `$semReceita`: o fechamento não lança o valor como
     * receita (vale-presente, dinheiro que virou saldo da cliente).
     */
    public function semVenda(int $businessId, int $userId, string $forma, float $valor, bool $entra, bool $semReceita = false): ?int
    {
        $turno = $this->aberto($businessId, $userId);

        return $turno === null ? null : $this->lancar($turno, null, $forma, $entra ? 'credit' : 'debit', $entra ? 'sell' : 'refund', $valor, $semReceita);
    }

    /**
     * Dívida recebida na ficha ou na venda (chave `crediario`, UC-VLOJ-596): entra no turno aberto de quem recebeu, com a
     * multa e os juros, em qualquer loja que a venda tenha sido feita.
     */
    public function registrarRecebimento(TransactionPayment $pagamento, Transaction $venda): void
    {
        $userId = (int) $pagamento->created_by;
        $turno = ! in_array($venda->getRawOriginal('type'), ['sell', 'opening_balance'], true) || ! $this->contaCrediario((int) $venda->business_id) ? null
            : $this->aberto((int) $venda->business_id, $userId);
        if ($turno !== null && ! $this->antesDoTurno($turno, $pagamento->paid_on)) {
            $this->lancar($turno, (int) $venda->id, (string) $pagamento->getRawOriginal('method'), 'credit', 'sell', $pagamento->valorRecebido());
        }
    }

    /** O que passou da dívida e virou saldo da cliente também está na gaveta, e não é receita. */
    public function registrarSobra(TransactionPayment $pagamento, float $valor): void
    {
        $biz = (int) $pagamento->business_id;
        $userId = (int) $pagamento->created_by;
        $turno = $this->contaCrediario($biz) ? $this->aberto($biz, $userId) : null;
        if ($turno !== null && ! $this->antesDoTurno($turno, $pagamento->paid_on)) {
            DB::table('transaction_payments')->where('id', $pagamento->id)
                ->update(['turno_linha_id' => $this->semVenda($biz, $userId, (string) $pagamento->getRawOriginal('method'), $valor, true, true)]);
        }
    }

    private function contaCrediario(int $businessId): bool
    {
        return app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'crediario');
    }

    /**
     * Pagamentos da venda, por forma, já sem o troco e com a multa e os juros recebidos. Serve de "antes" para o `acertar`.
     *
     * @return array<string, float>
     */
    public function pagoPorForma(Transaction $venda): array
    {
        $valor = once(fn () => Schema::hasColumn('transaction_payments', 'acrescimo_multa'))
            ? 'amount + COALESCE(acrescimo_multa, 0) + COALESCE(acrescimo_juros, 0)' : 'amount';

        return DB::table('transaction_payments')->where('transaction_id', $venda->id)
            ->groupBy('method')->selectRaw("method, SUM(IF(is_return = 1, -1 * amount, {$valor})) AS pago")
            ->pluck('pago', 'method')->map(fn ($v) => round((float) $v, 2))->filter(fn (float $v) => abs($v) > self::EPS)->all();
    }

    /**
     * Os pagamentos de uma venda que está no turno mudaram: o turno não pode contar mais do que a venda recebeu, e o que
     * a edição acrescentou entra. Venda que nunca passou pelo turno segue fora.
     *
     * @param  array<string, float>  $antes  `pagoPorForma` lido antes da mudança
     */
    public function acertar(Transaction $venda, array $antes, int $userId): void
    {
        if (! $this->temMovimento((int) $venda->id)) {
            return;
        }
        $turno = $this->turnoDoAcerto((int) $venda->business_id, (int) $venda->id, $userId);
        if ($turno === null) {
            return;
        }
        $agora = $this->pagoPorForma($venda);
        $noTurno = $this->liquidoPorForma((int) $venda->id);
        foreach (array_keys($antes + $agora + $noTurno) as $forma) {
            $pago = $agora[$forma] ?? 0.0;
            $contado = $noTurno[$forma] ?? 0.0;
            $aMais = round($contado - $pago, 2);
            $entrou = round($pago - ($antes[$forma] ?? 0.0), 2);
            if ($aMais > self::EPS) {
                $this->lancar($turno, (int) $venda->id, (string) $forma, 'debit', 'refund', $aMais);
            } elseif ($entrou > self::EPS && $contado + self::EPS < $pago) {
                $this->lancar($turno, (int) $venda->id, (string) $forma, 'credit', 'sell', min($entrou, round($pago - $contado, 2)));
            }
        }
    }

    /** A venda voltou a rascunho: o que ela tinha posto no turno sai. */
    public function retirarVenda(Transaction $venda, int $userId): void
    {
        $turno = $this->temMovimento((int) $venda->id) ? $this->turnoDoAcerto((int) $venda->business_id, (int) $venda->id, $userId) : null;
        foreach ($turno === null ? [] : $this->liquidoPorForma((int) $venda->id) as $forma => $valor) {
            if ($valor > self::EPS) {
                $this->lancar($turno, (int) $venda->id, (string) $forma, 'debit', 'refund', $valor);
            }
        }
    }

    /** Pagamento apagado (já fora do banco): tira do turno o que ele tinha posto. */
    public function pagamentoRemovido(TransactionPayment $pagamento, int $userId): void
    {
        $linha = empty($pagamento->transaction_id) && ! empty($pagamento->turno_linha_id)
            ? CashRegisterTransaction::find($pagamento->turno_linha_id) : null;
        if ($linha !== null) {
            // O dinheiro da sobra sai do turno em que entrou, ou do aberto de quem mexeu.
            $biz = (int) $pagamento->business_id;
            $turno = CashRegister::where('business_id', $biz)->where('status', 'open')->find($linha->getAttribute('cash_register_id')) ?? $this->aberto($biz, $userId);
            if ($turno !== null) {
                // Entrada desfeita sai; saída desfeita volta (negativo no mesmo tipo, como no reembolso).
                $sinal = $linha->getAttribute('type') === 'credit' ? 1 : -1;
                $this->lancar($turno, null, (string) $linha->getAttribute('pay_method'), 'debit', 'refund', $sinal * (float) $linha->getAttribute('amount'), true);
            }

            return;
        }
        $doPagamento = empty($pagamento->transaction_id) ? null
            : Transaction::where('business_id', $pagamento->business_id)->find($pagamento->transaction_id);
        if ($doPagamento === null) {
            if (empty($pagamento->transaction_id) && self::gavetaCompleta((int) $pagamento->business_id)) {
                $this->desfazerNaGaveta($pagamento, null);
            }

            return;
        }
        match ($doPagamento->getRawOriginal('type')) {
            'sell', 'opening_balance' => $this->acertar($doPagamento, $this->pagoPorForma($doPagamento), $userId),
            'sell_return' => $this->desfazerReembolso($pagamento, $userId),
            'purchase', 'expense' => self::gavetaCompleta((int) $pagamento->business_id) ? $this->desfazerNaGaveta($pagamento, (int) $pagamento->transaction_id) : null,
            default => null,
        };
    }

    /** Reembolso cancelado: o dinheiro volta para a gaveta. */
    public function desfazerReembolso(TransactionPayment $pagamento, int $userId): void
    {
        $forma = (string) $pagamento->getRawOriginal('method');
        $saiu = -1 * ($this->liquidoPorForma((int) $pagamento->transaction_id)[$forma] ?? 0.0);
        $volta = round(min($saiu, (float) $pagamento->amount), 2);
        $turno = $volta > self::EPS ? $this->turnoDoAcerto((int) $pagamento->business_id, (int) $pagamento->transaction_id, $userId) : null;
        if ($turno !== null) {
            // Negativo no mesmo tipo: a coluna "Devoluções" do turno volta a zero, em vez de virar venda.
            $this->lancar($turno, (int) $pagamento->transaction_id, $forma, 'debit', 'refund', -1 * $volta);
        }
    }

    /** Alguma parte desta venda está num turno já fechado? */
    public function emTurnoFechado(int $transactionId): bool
    {
        return DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')
            ->where('m.transaction_id', $transactionId)->where('t.status', 'close')->exists();
    }

    /**
     * Troco: a tela manda "Dinheiro 100" numa venda de 80 e mostra "Troco 20", mas ninguém tirava os 20. Fica na venda só o
     * que ela recebeu, com a conta escrita na observação do pagamento. Só mexe quando sobra e a sobra sai do dinheiro.
     *
     * @param  array<int|string, mixed>  $pagamentos  como a tela mandou (valores no formato da empresa)
     * @param  callable(mixed): float  $numero
     * @return array<int|string, mixed>
     */
    public static function semTroco(array $pagamentos, float $total, callable $numero): array
    {
        $soma = 0.0;
        $dinheiro = [];
        foreach ($pagamentos as $i => $p) {
            if (! is_array($p) || ! isset($p['method'])) {
                continue;
            }
            $valor = round($numero($p['amount'] ?? 0), 2);
            $soma += ! empty($p['is_return']) ? -1 * $valor : $valor;
            if ($p['method'] === 'cash' && empty($p['is_return']) && empty($p['payment_id'])) {
                $dinheiro[$i] = $valor;
            }
        }
        $troco = round($soma - $total, 2);
        if ($total <= 0 || $troco <= self::EPS || round(array_sum($dinheiro), 2) + self::EPS < $troco) {
            return $pagamentos;
        }
        foreach ($dinheiro as $i => $valor) {
            $tira = round(min($valor, $troco), 2);
            if ($tira <= self::EPS) {
                continue;
            }
            $conta = sprintf('Recebido %s, troco %s', number_format($valor, 2, ',', '.'), number_format($tira, 2, ',', '.'));
            $pagamentos[$i]['amount'] = round($valor - $tira, 2);
            $pagamentos[$i]['note'] = trim((string) ($pagamentos[$i]['note'] ?? '')) === '' ? $conta : trim((string) $pagamentos[$i]['note']).' · '.$conta;
            $troco = round($troco - $tira, 2);
        }

        return $pagamentos;
    }

    private function aberto(int $businessId, int $userId): ?CashRegister
    {
        return CashRegister::where('business_id', $businessId)->where('user_id', $userId)->where('status', 'open')->first();
    }

    private function turnoDoAcerto(int $businessId, int $transactionId, int $userId): ?CashRegister
    {
        return CashRegister::where('business_id', $businessId)->where('status', 'open')
            ->whereIn('id', DB::table('cash_register_transactions')->where('transaction_id', $transactionId)->select('cash_register_id'))
            ->orderByDesc('id')->first() ?? $this->aberto($businessId, $userId);
    }

    private function antesDoTurno(CashRegister $turno, mixed $quando): bool
    {
        return ! empty($quando) && Carbon::parse($quando)->lt(Carbon::parse($turno->created_at)->startOfDay());
    }

    private function temMovimento(int $transactionId): bool
    {
        return DB::table('cash_register_transactions')->where('transaction_id', $transactionId)->exists();
    }

    /** @return array<string, float> entradas menos saídas da venda no turno, por forma */
    private function liquidoPorForma(int $transactionId): array
    {
        return DB::table('cash_register_transactions')->where('transaction_id', $transactionId)->groupBy('pay_method')
            ->selectRaw("pay_method, SUM(IF(type = 'credit', amount, -1 * amount)) AS liquido")
            ->pluck('liquido', 'pay_method')->map(fn ($v) => round((float) $v, 2))->all();
    }

    private function lancar(CashRegister $turno, ?int $transactionId, string $forma, string $sentido, string $tipo, float $valor, bool $semReceita = false): int
    {
        $linha = new CashRegisterTransaction([
            'amount' => $valor, 'pay_method' => $forma, 'type' => $sentido, 'transaction_type' => $tipo, 'transaction_id' => $transactionId,
        ] + ($semReceita ? ['sem_receita' => true] : []));
        $turno->cash_register_transactions()->save($linha);

        return (int) $linha->getKey();
    }
}

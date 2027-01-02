<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\BusinessLocation;
use App\CashRegister;
use App\CashRegisterTransaction;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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
 * Loja (UC-VLOJ-730 a 735), só com a chave `caixa_por_loja`; desligada, o turno aberto da pessoa recebe a venda de todas as
 * lojas, como sempre. Ligada: turno que tem loja só recebe a venda da loja dele. A venda da outra loja entra no turno que a
 * pessoa tiver aberto lá; sem ele, grava normalmente e aparece como recebida fora do turno. Turno sem loja recebe de todas.
 * A conta antiga recebida no balcão é outra coisa: o dinheiro está na gaveta de quem recebeu, e entra no turno dela.
 *
 * Tier 0 (ADR 0093): `cash_registers` não tem escopo global; aqui é sempre pela empresa da venda.
 */
final class TurnoDoCaixa
{
    private const EPS = 0.005;

    /** Venda finalizada agora: lança no turno aberto da pessoa o que ela recebeu. */
    public function registrarVenda(Transaction $venda, int $userId): bool
    {
        $turno = $this->daLoja((int) $venda->business_id, $userId, (int) $venda->location_id);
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
     * UC-SCAIXA-31: vendeu em dinheiro com o caixa fechado. A venda vale do mesmo jeito (vender não exige caixa); só avisa, e só quem
     * costuma abrir caixa: sem nenhum turno da pessoa nos últimos 30 dias, a empresa ou ela não trabalha assim, e nada aparece.
     */
    public function avisoSemCaixa(Transaction $venda, int $userId): ?string
    {
        $biz = (int) $venda->business_id;
        if ($venda->status !== 'final' || ($this->pagoPorForma($venda)['cash'] ?? 0.0) <= self::EPS || $this->daLoja($biz, $userId, (int) $venda->location_id) !== null
            || ! CashRegister::where('business_id', $biz)->where('user_id', $userId)->where('created_at', '>=', Carbon::now()->subDays(30))->exists()) {
            return null;
        }

        // Com `caixa_por_loja`, o caixa pode estar aberto, mas em outra loja.
        return $this->aberto($biz, $userId) !== null
            ? 'Seu caixa aberto é de outra loja: o dinheiro desta venda não entrou em nenhum caixa.'
            : 'Seu caixa está fechado: o dinheiro desta venda não entrou em nenhum caixa.';
    }

    /**
     * UC-SCAIXA-32: vendeu em dinheiro com o caixa aberto desde outro dia. Avisa uma vez por dia e por caixa; quem atravessa a
     * meia-noite trabalhando (menos de 16 horas aberto) não vê nada.
     */
    public function avisoCaixaDeOutroDia(Transaction $venda, int $userId): ?string
    {
        $biz = (int) $venda->business_id;
        if ($venda->status !== 'final' || ($this->pagoPorForma($venda)['cash'] ?? 0.0) <= self::EPS) {
            return null;
        }
        $turno = $this->daLoja($biz, $userId, (int) $venda->location_id);
        $abriu = $turno === null ? null : Carbon::parse($turno->getAttribute('created_at'));
        if ($abriu === null || $abriu->isToday() || $abriu->diffInHours(Carbon::now(), true) < 16
            || ! Cache::add("caixa-de-outro-dia.{$turno->getKey()}.".Carbon::today()->toDateString(), 1, Carbon::now()->endOfDay())) {
            return null;
        }

        return 'Seu caixa está aberto desde '.$abriu->format('d/m').'. Confira se ficou sem fechar.';
    }

    /**
     * US-FIN-104, só na empresa que ligou `gaveta_completa`: conta antiga recebida, compra ou despesa paga com o caixa
     * aberto também passou pela gaveta. O pagamento pela ficha do contato entra conta por conta, e a sobra (sinal) à parte.
     *
     * Conta antiga de venda de outra loja: entra no turno de quem recebeu, porque é nessa gaveta que o dinheiro está (UC-VLOJ-735),
     * como já era com o crediário. A venda nova é de `registrarVenda`, e segue só no turno da loja dela.
     *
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
        // Com a multa e os juros da loja: é o que entrou na gaveta. Com o crediário ligado, a dívida do cliente nem chega aqui:
        // `DinheiroNaGaveta` a deixa com `registrarRecebimento` e `registrarSobra`.
        $sobra = empty($pagamento->transaction_id) ? $pagamento->valorRecebido() : 0.0;
        $forma = (string) $pagamento->getRawOriginal('method');
        foreach ($partes as $p) {
            $conta = Transaction::where('business_id', $biz)->whereKey($p->transaction_id)->first(['type', 'location_id']);
            $tipo = (string) $conta?->getRawOriginal('type');
            $sobra -= $p === $pagamento ? 0.0 : $p->valorRecebido();
            if ($tipo === 'sell') {
                $daVenda = $this->daLoja($biz, $userId, (int) $conta->location_id) ?? $turno;
                if (! $this->antesDoTurno($daVenda, $pagamento->paid_on)) {
                    $this->lancar($daVenda, (int) $p->transaction_id, $forma, 'credit', 'sell', $p->valorRecebido());
                }
            } elseif ($p !== $pagamento && empty($p->transaction_id)) {
                // Parcela de acordo: não tem venda, e a receita já é da baixa no título dela.
                $this->guardarLinha((int) $p->id, $this->lancar($turno, null, $forma, 'credit', 'sell', $p->valorRecebido(), true));
            } elseif ($tipo === 'opening_balance') {
                $this->lancar($turno, (int) $p->transaction_id, $forma, 'credit', 'sell', $p->valorRecebido());
            } elseif (in_array($tipo, self::SAI, true)) {
                $this->lancar($turno, (int) $p->transaction_id, $forma, 'debit', 'expense', (float) $p->amount);
            }
        }
        if ($sobra > self::EPS) {
            $sai = $pagamento->getRawOriginal('payment_type') === 'debit';
            $linha = $this->lancar($turno, null, $forma, $sai ? 'debit' : 'credit', $sai ? 'expense' : 'sell', round($sobra, 2));
            $this->guardarLinha((int) $pagamento->id, $linha);
        }
    }

    /**
     * US-FIN-117, com `gaveta_completa`: a conta recebida ou paga em dinheiro no Financeiro também passou pela gaveta de quem
     * recebeu. A linha não leva a venda, porque ela não ganhou pagamento e o `acertar` a tiraria do turno, nem vira receita no
     * fechamento: a receita é da própria conta. Com caixa por loja, vai para o da loja da venda, se a pessoa tiver um aberto lá.
     *
     * @return 'entrou'|'sem_caixa'|'outro_dia'|null nulo = função desligada na empresa, ou esta baixa já entrou
     */
    public function daBaixa(int $businessId, int $userId, int $baixaId, bool $entra, float $valor, string $dia, ?int $loja): ?string
    {
        if (! self::gavetaCompleta($businessId) || $valor <= self::EPS || $this->linhaDaBaixa($baixaId) !== null) {
            return null;
        }
        $turno = ($loja === null ? null : $this->daLoja($businessId, $userId, $loja)) ?? $this->aberto($businessId, $userId);
        // Travado e relido: quem fecha o caixa neste instante não fica com uma linha depois do fechamento.
        $turno = $turno === null ? null : CashRegister::whereKey($turno->id)->where('status', 'open')->lockForUpdate()->first();
        if ($turno === null) {
            return 'sem_caixa';
        }
        if ($this->antesDoTurno($turno, $dia) || $dia > Carbon::today()->toDateString()) {
            return 'outro_dia';
        }
        $linha = $this->lancar($turno, null, 'cash', $entra ? 'credit' : 'debit', $entra ? 'sell' : 'expense', round($valor, 2), true);
        DB::table('cash_register_transactions')->where('id', $linha)->update(['fin_baixa_id' => $baixaId]);

        return 'entrou';
    }

    /** Desfeita no Financeiro: sai do caixa em que entrou; se ele já fechou, do caixa aberto de quem desfez. O que não entrou não sai. */
    public function baixaDesfeita(int $businessId, int $userId, int $baixaId): void
    {
        $linha = $this->linhaDaBaixa($baixaId);
        if ($linha === null || DB::table('cash_register_transactions')->where('desfaz_linha_id', $linha->getKey())->exists()) {
            return;
        }
        $this->desfazerLinha($linha, $businessId, $userId, 'expense');
    }

    /**
     * O sinal que já estava no caixa virou este pagamento da venda. O caixa não muda; o pagamento só guarda a linha, para o
     * dinheiro sair se ele for apagado na venda.
     */
    public function veioDoSinal(TransactionPayment $pagamento, string $origemChave): void
    {
        $linha = ! Schema::hasColumn('cash_register_transactions', 'fin_baixa_id') ? null
            : DB::table('cash_register_transactions as m')->join('fin_titulo_baixas as b', 'b.id', '=', 'm.fin_baixa_id')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
                ->where('t.business_id', $pagamento->business_id)->where('t.origem_chave', $origemChave)->where('m.type', 'credit')->min('m.id');
        if ($linha !== null) {
            $this->guardarLinha((int) $pagamento->id, (int) $linha);
        }
    }

    private function linhaDaBaixa(int $baixaId): ?CashRegisterTransaction
    {
        return CashRegisterTransaction::where('fin_baixa_id', $baixaId)->first();
    }

    /** O dinheiro da linha sai do turno em que entrou, ou do aberto de quem mexeu. Entrada desfeita sai; saída desfeita volta. */
    private function desfazerLinha(CashRegisterTransaction $linha, int $businessId, int $userId, string $saidaVolta = 'refund', ?float $valor = null): void
    {
        $turno = CashRegister::where('business_id', $businessId)->where('status', 'open')->find($linha->getAttribute('cash_register_id')) ?? $this->aberto($businessId, $userId);
        if ($turno === null) {
            return;
        }
        // Negativo quando era saída, como no reembolso; a conta paga no Financeiro volta na coluna de despesas, de onde saiu.
        $sinal = $linha->getAttribute('type') === 'credit' ? 1 : -1;
        $volta = $this->lancar($turno, null, (string) $linha->getAttribute('pay_method'), 'debit', $sinal === 1 ? 'refund' : $saidaVolta, $sinal * ($valor ?? (float) $linha->getAttribute('amount')), ! empty($linha->getAttribute('sem_receita')));
        // Recebido num caixa e devolvido em outro: o acerto entre lojas precisa das duas pontas (UC-VLOJ-774).
        DB::table('cash_register_transactions')->where('id', $volta)->update(['desfaz_linha_id' => $linha->getKey()]);
    }

    /** O pagamento sem venda guarda a linha do turno dele: é por ela que se sabe em que caixa o dinheiro entrou. */
    private function guardarLinha(int $pagamentoId, int $linha): void
    {
        DB::table('transaction_payments')->where('id', $pagamentoId)->update(['turno_linha_id' => $linha]);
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
     * Com a venda recebida em dois caixas, cada pagamento mexe no caixa em que ele entrou (UC-VLOJ-787); só o que não se
     * sabe de quem é vai para o turno aberto mais novo que tenha a venda, como sempre.
     *
     * @param  array<string, float>  $antes  `pagoPorForma` lido antes da mudança
     * @param  iterable<TransactionPayment>  $eram  os pagamentos como eram antes da mudança
     */
    public function acertar(Transaction $venda, array $antes, int $userId, iterable $eram = []): void
    {
        if (! $this->temMovimento((int) $venda->id)) {
            return;
        }
        $aplicado = $this->acertarNoCaixaDeCadaUm($venda, $eram);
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
            $entrou = round($pago - ($antes[$forma] ?? 0.0) - ($aplicado[$forma] ?? 0.0), 2);
            if ($aMais > self::EPS) {
                $this->tirar($venda, (string) $forma, $aMais, $turno);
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
                $this->tirar($venda, (string) $forma, $valor, $turno);
            }
        }
    }

    /** @return \Illuminate\Support\Collection<int, TransactionPayment> os pagamentos da venda, para o `$eram` do `acertar` */
    public function pagamentosDe(Transaction $venda): \Illuminate\Support\Collection
    {
        return TransactionPayment::where('transaction_id', $venda->id)->orderBy('id')->get()->toBase();
    }

    /**
     * O que mudou em cada pagamento, no turno aberto em que ele entrou. Pagamento que não entrou em turno, ou que está em
     * turno fechado, fica para a conta geral.
     *
     * @param  iterable<TransactionPayment>  $eram
     * @return array<string, float> o que foi lançado, por forma (negativo = saiu)
     */
    private function acertarNoCaixaDeCadaUm(Transaction $venda, iterable $eram): array
    {
        $aplicado = [];
        foreach ($eram as $era) {
            $turno = empty($era->getAttribute('is_return')) ? $this->turnoDoPagamento($era, 'sell') : null;
            if ($turno === null) {
                continue;
            }
            $ficou = TransactionPayment::where('transaction_id', $venda->id)->find($era->id);
            $muda = [(string) $era->getRawOriginal('method') => -1 * $era->valorRecebido()];
            if ($ficou !== null) {
                $forma = (string) $ficou->getRawOriginal('method');
                $muda[$forma] = ($muda[$forma] ?? 0.0) + $ficou->valorRecebido();
            }
            foreach ($muda as $forma => $valor) {
                $valor = round($valor < 0 ? -1 * min(-1 * $valor, max(0.0, $this->liquidoNo($turno, (int) $venda->id, $forma))) : $valor, 2);
                if (abs($valor) > self::EPS) {
                    $this->lancar($turno, (int) $venda->id, $forma, $valor < 0 ? 'debit' : 'credit', $valor < 0 ? 'refund' : 'sell', abs($valor));
                    $aplicado[$forma] = round(($aplicado[$forma] ?? 0.0) + $valor, 2);
                }
            }
        }

        return $aplicado;
    }

    /** Tira da venda, caixa por caixa, só o que cada turno aberto tem nesta forma; o que faltar sai do `$padrao`. */
    private function tirar(Transaction $venda, string $forma, float $valor, CashRegister $padrao): void
    {
        $abertos = CashRegister::where('business_id', $venda->business_id)->where('status', 'open')->orderByDesc('id')
            ->whereIn('id', DB::table('cash_register_transactions')->where('transaction_id', $venda->id)->select('cash_register_id'))->get();
        foreach ($abertos as $turno) {
            $sai = round(min($valor, $this->liquidoNo($turno, (int) $venda->id, $forma)), 2);
            if ($sai > self::EPS) {
                $this->lancar($turno, (int) $venda->id, $forma, 'debit', 'refund', $sai);
                $valor = round($valor - $sai, 2);
            }
        }
        if ($valor > self::EPS) {
            $this->lancar($padrao, (int) $venda->id, $forma, 'debit', 'refund', $valor);
        }
    }

    private function liquidoNo(CashRegister $turno, int $transactionId, string $forma): float
    {
        return round((float) DB::table('cash_register_transactions')->where('cash_register_id', $turno->id)->where('transaction_id', $transactionId)
            ->where('pay_method', $forma)->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")), 2);
    }

    /**
     * O turno aberto em que este pagamento entrou: o de quem recebeu, com a linha da mesma venda e forma gravada junto com
     * ele. Nulo = não entrou em turno, ou o turno já fechou.
     */
    private function turnoDoPagamento(TransactionPayment $pagamento, string $tipo): ?CashRegister
    {
        if (empty($pagamento->created_by) || empty($pagamento->created_at)) {
            return null;
        }
        $hora = Carbon::parse($pagamento->created_at);
        $forma = (string) $pagamento->getRawOriginal('method');
        // Dois recebimentos iguais com menos de dois minutos entre eles, um dentro do turno e outro fora (UC-VLOJ-793): a linha é
        // do pagamento mais perto dela na hora.
        $irmaos = DB::table('transaction_payments')->where('transaction_id', $pagamento->transaction_id)->where('id', '<>', $pagamento->id)->where('method', $forma)
            ->where('created_by', $pagamento->created_by)->whereNotNull('created_at')->pluck('created_at')->map(fn ($h) => Carbon::parse($h))->all();
        $longe = fn (Carbon $a, string $b): float => abs($a->diffInSeconds(Carbon::parse($b), true));
        $linha = DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')
            ->where('t.business_id', $pagamento->business_id)->where('t.user_id', $pagamento->created_by)->where('t.status', 'open')
            ->where('m.transaction_id', $pagamento->transaction_id)->where('m.transaction_type', $tipo)->where('m.pay_method', $forma)->where('m.amount', '>', 0)
            ->whereBetween('m.created_at', [$hora->copy()->subMinutes(2)->toDateTimeString(), $hora->copy()->addMinutes(2)->toDateTimeString()])
            ->orderByDesc('t.id')->get(['m.cash_register_id', 'm.created_at'])
            ->first(fn (object $m) => array_filter($irmaos, fn (Carbon $h) => $longe($h, (string) $m->created_at) < $longe($hora, (string) $m->created_at)) === []);

        return $linha === null ? null : CashRegister::where('business_id', $pagamento->business_id)->find($linha->cash_register_id);
    }

    /** Pagamento apagado (já fora do banco): tira do turno o que ele tinha posto. */
    public function pagamentoRemovido(TransactionPayment $pagamento, int $userId): void
    {
        $linha = empty($pagamento->transaction_id) && ! empty($pagamento->turno_linha_id)
            ? CashRegisterTransaction::find($pagamento->turno_linha_id) : null;
        if ($linha !== null) {
            $this->desfazerLinha($linha, (int) $pagamento->business_id, $userId);

            return;
        }
        // O sinal da OS que pagou a venda: sai só a parte dele que estava nesta venda.
        $doSinal = empty($pagamento->turno_linha_id) ? null : CashRegisterTransaction::whereNotNull('fin_baixa_id')->find($pagamento->turno_linha_id);
        if ($doSinal !== null) {
            $this->desfazerLinha($doSinal, (int) $pagamento->business_id, $userId, valor: (float) $pagamento->amount);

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
            'sell', 'opening_balance' => $this->acertar($doPagamento, $this->antesDeApagar($doPagamento, $pagamento), $userId, [$pagamento]),
            'sell_return' => $this->desfazerReembolso($pagamento, $userId),
            'purchase', 'expense' => self::gavetaCompleta((int) $pagamento->business_id) ? $this->desfazerNaGaveta($pagamento, (int) $pagamento->transaction_id) : null,
            default => null,
        };
    }

    /** @return array<string, float> o que a venda tinha recebido, por forma, antes de este pagamento ser apagado */
    private function antesDeApagar(Transaction $venda, TransactionPayment $apagado): array
    {
        $antes = $this->pagoPorForma($venda);
        $forma = (string) $apagado->getRawOriginal('method');
        $antes[$forma] = round(($antes[$forma] ?? 0.0) + (empty($apagado->getAttribute('is_return')) ? $apagado->valorRecebido() : -1 * (float) $apagado->amount), 2);

        return $antes;
    }

    /** Reembolso cancelado: o dinheiro volta para a gaveta. */
    public function desfazerReembolso(TransactionPayment $pagamento, int $userId): void
    {
        $forma = (string) $pagamento->getRawOriginal('method');
        $saiu = -1 * ($this->liquidoPorForma((int) $pagamento->transaction_id)[$forma] ?? 0.0);
        $volta = round(min($saiu, (float) $pagamento->amount), 2);
        $turno = $volta > self::EPS ? $this->turnoDoPagamento($pagamento, 'refund') ?? $this->turnoDoAcerto((int) $pagamento->business_id, (int) $pagamento->transaction_id, $userId) : null;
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

    private static function separa(int $businessId): bool
    {
        return app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, 'caixa_por_loja');
    }

    /**
     * O turno aberto da pessoa que pode receber dinheiro de venda desta loja: o da própria loja, ou o que foi aberto sem
     * loja. Nulo = o turno dela é de outra loja, e a gaveta de lá não viu este dinheiro.
     */
    public function daLoja(int $businessId, int $userId, ?int $loja): ?CashRegister
    {
        if (! self::separa($businessId)) {
            return $this->aberto($businessId, $userId);
        }
        $abertos = CashRegister::where('business_id', $businessId)->where('user_id', $userId)->where('status', 'open')->orderBy('id')->get();
        $doTurno = fn (CashRegister $t): int => (int) $t->getAttribute('location_id');

        return $abertos->first(fn (CashRegister $t) => $doTurno($t) === (int) $loja) ?? $abertos->first(fn (CashRegister $t) => $doTurno($t) === 0 || ! $loja);
    }

    /**
     * O mesmo para o PDV antigo, que acerta a venda no turno de quem mexe: se esse turno é de outra loja, vale o turno
     * aberto em que a venda já está.
     */
    public function doPdv(Transaction $venda, int $userId): ?CashRegister
    {
        $biz = (int) $venda->business_id;

        return $this->aberto($biz, $userId) === null ? null
            : ($this->daLoja($biz, $userId, (int) $venda->location_id) ?? $this->turnoDoAcerto($biz, (int) $venda->id, $userId));
    }

    /**
     * A venda foi recebida antes deste turno e não entrou em turno nenhum, porque o de quem vendeu era de outra loja? Editar
     * não traz o dinheiro daquele dia para a gaveta de hoje. Empresa de uma loja só nunca cai aqui.
     */
    public function ficouFora(Transaction $venda, CashRegister $turno): bool
    {
        return self::separa((int) $venda->business_id) && ! empty($turno->getAttribute('location_id')) && ! $this->temMovimento((int) $venda->id)
            && DB::table('business_locations')->where('business_id', $venda->business_id)->whereNull('deleted_at')->count() > 1
            && DB::table('transaction_payments')->where('transaction_id', $venda->id)->where('created_at', '<', $turno->created_at)->exists();
    }

    /**
     * A loja que o turno grava ao abrir: a escolhida, se é desta empresa; senão, a única que a pessoa pode usar. Com várias
     * e nenhuma escolhida o turno abre sem loja, como sempre abriu.
     */
    public static function lojaAoAbrir(int $businessId, mixed $escolhida): ?int
    {
        if (is_numeric($escolhida) && BusinessLocation::where('business_id', $businessId)->whereKey((int) $escolhida)->exists()) {
            return (int) $escolhida;
        }
        $lojas = collect(BusinessLocation::forDropdown($businessId))->keys();

        return $lojas->count() === 1 ? (int) $lojas->first() : null;
    }

    /**
     * O que a pessoa recebeu em venda de outra loja desde que abriu este turno, e que por isso não está nele. A tela Caixa
     * mostra ao lado do turno: o dinheiro não some, só não é desta gaveta.
     *
     * @return list<array{loja: string, forma: string, valor: float}>
     */
    public function foraDoTurno(CashRegister $turno): array
    {
        $loja = (int) $turno->getAttribute('location_id');
        if ($loja === 0 || ! self::separa((int) $turno->business_id)) {
            return [];
        }

        return DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->join('business_locations as l', 'l.id', '=', 't.location_id')
            ->where('t.business_id', $turno->business_id)->where('t.type', 'sell')->where('t.status', 'final')->where('t.location_id', '<>', $loja)
            ->where('p.created_by', $turno->user_id)->where('p.created_at', '>=', $turno->created_at)->where('p.method', '<>', 'advance')
            ->when($turno->getAttribute('closed_at'), fn ($q, $fim) => $q->where('p.created_at', '<=', $fim))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cash_register_transactions as m')->whereColumn('m.transaction_id', 't.id'))
            ->groupBy('l.name', 'p.method')->orderBy('l.name')->orderBy('p.method')
            ->selectRaw('l.name as loja, p.method as forma, SUM(IF(p.is_return = 1, -1 * p.amount, p.amount)) as valor')->get()
            ->map(fn (object $r) => ['loja' => (string) $r->loja, 'forma' => (string) $r->forma, 'valor' => round((float) $r->valor, 2)])
            ->filter(fn (array $r) => abs($r['valor']) > self::EPS)->values()->all();
    }

    private function aberto(int $businessId, int $userId): ?CashRegister
    {
        return CashRegister::where('business_id', $businessId)->where('user_id', $userId)->where('status', 'open')->first();
    }

    private function turnoDoAcerto(int $businessId, int $transactionId, int $userId): ?CashRegister
    {
        return CashRegister::where('business_id', $businessId)->where('status', 'open')
            ->whereIn('id', DB::table('cash_register_transactions')->where('transaction_id', $transactionId)->select('cash_register_id'))
            ->orderByDesc('id')->first() ?? $this->deOndeEntrou($businessId, $transactionId, $userId);
    }

    /**
     * Sem turno aberto com a venda, o acerto vai para o de quem mexe, desde que seja da loja dela ou da loja em que o
     * dinheiro entrou (parcela recebida em outra loja, UC-VLOJ-670). A devolução sai de quem pagou, em qualquer loja.
     */
    private function deOndeEntrou(int $businessId, int $transactionId, int $userId): ?CashRegister
    {
        $venda = Transaction::where('business_id', $businessId)->whereKey($transactionId)->first(['type', 'location_id']);
        if ($venda?->getRawOriginal('type') !== 'sell' || ! self::separa($businessId)) {
            return $this->aberto($businessId, $userId);
        }
        $entrou = DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')->where('t.business_id', $businessId)
            ->where('m.transaction_id', $transactionId)->whereNotNull('t.location_id')->distinct()->pluck('t.location_id');

        return $this->daLoja($businessId, $userId, (int) $venda->location_id)
            ?? CashRegister::where('business_id', $businessId)->where('user_id', $userId)->where('status', 'open')->whereIn('location_id', $entrou)->first();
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

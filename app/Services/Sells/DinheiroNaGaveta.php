<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use App\TransactionPayment;

/**
 * O dinheiro recebido ou pago entra no turno do caixa UMA vez (UC-VLOJ-761 e 762).
 *
 * Duas funções contam esse dinheiro, cada uma com a sua chave: `crediario` (a dívida do cliente, UC-VLOJ-596) e
 * `gaveta_completa` (tudo o que passa em dinheiro, US-FIN-104). Quem gravava o pagamento chamava as duas, e com ambas ligadas
 * 100,00 viravam 200,00 no esperado. Aqui se decide qual conta: na dívida do cliente vale o crediário, quando ligado; no
 * resto, a gaveta completa. Com multa e juros, vale o que a pessoa entregou, e não só o que abateu da conta.
 */
final class DinheiroNaGaveta
{
    public function __construct(private readonly TurnoDoCaixa $turno, private readonly RegrasDaLoja $regras) {}

    /** Pagamento de uma conta: na venda, em Pagamentos ou numa compra ou despesa. */
    public function daConta(TransactionPayment $pagamento, Transaction $conta, int $userId): void
    {
        if ($this->peloCrediario((int) $conta->business_id, (string) $conta->getRawOriginal('type'))) {
            $this->turno->registrarRecebimento($pagamento, $conta);

            return;
        }
        $this->turno->registrarPagamento(self::inteiro($pagamento), $userId);
    }

    /**
     * Pagamento pela ficha do contato, já repartido pelas contas.
     *
     * @param  bool  $divida  dívida de cliente, que `RecebimentoDaDivida` reparte (e lança no turno, com o crediário ligado)
     */
    public function daFicha(TransactionPayment $pai, bool $divida, int $userId): void
    {
        $biz = (int) $pai->business_id;
        if ($divida && $this->peloCrediario($biz, 'sell')) {
            return;
        }
        if ($pai->valorRecebido() - (float) $pai->amount < 0.005) { // sem multa nem juros, a conta do turno já fecha
            $this->turno->registrarPagamento($pai, $userId);

            return;
        }
        $sobra = $pai->valorRecebido();
        foreach (TransactionPayment::where('business_id', $biz)->where('parent_id', $pai->id)->orderBy('id')->get() as $parte) {
            $this->turno->registrarPagamento(self::inteiro($parte), $userId); // a de um acordo não tem conta: entra como dinheiro sem venda
            $sobra -= $parte->valorRecebido();
        }
        if ($sobra >= 0.005) {
            // Só o que virou saldo do cliente. Sem o número do pai, o turno não soma as partes de novo.
            $this->turno->registrarPagamento((clone $pai)->forceFill(['id' => -1, 'amount' => round($sobra, 2)]), $userId, (int) $pai->id);
        }
    }

    private function peloCrediario(int $businessId, string $tipo): bool
    {
        return in_array($tipo, ['sell', 'opening_balance'], true) && $this->regras->ligada($businessId, 'crediario');
    }

    /** Cópia com o valor que entrou na gaveta: principal, multa e juros. Não é gravada. */
    private static function inteiro(TransactionPayment $p): TransactionPayment
    {
        return (clone $p)->forceFill(['amount' => $p->valorRecebido()]);
    }
}

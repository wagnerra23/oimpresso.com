<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Events\TransactionPaymentAdded;
use App\Services\Sells\TurnoDoCaixa;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vale-presente ao portador: quem tem o código usa o saldo (caso P62, chave `vale_presente`, UC-VLOJ-220 a 226).
 *
 * Vender o vale NÃO é vender mercadoria: a loja recebe agora e passa a dever a peça. Por isso não nasce `transactions`
 * (que entraria em faturamento, comissão, meta, ticket e nota) e sim um pagamento avulso, sem venda e sem cliente
 * (`transaction_payments` com `transaction_no` = VPV-<id>), mais o saldo em `vales_presente`. A soma dos saldos é a
 * obrigação da loja. A receita acontece na venda em que o vale é usado: ali ele entra como "Adiantamento", a forma que os
 * relatórios já sabem que não é dinheiro novo.
 *
 * DECISÃO DO CONTADOR, ainda em aberto: conta de passivo do vale vendido, momento do documento fiscal, e o que fazer com o
 * saldo que vence sem uso. Aqui o vale vencido só para de ser aceito; o saldo dele continua à vista.
 *
 * Saldo: `vales_presente.saldo` é sempre a soma de `vale_presente_movimentos.valor`. Toda mudança trava a linha do vale:
 * dois caixas com o mesmo código entram em fila, e o segundo só leva o que sobrou.
 *
 * Tier 0: a empresa é sempre explícita. O código de uma empresa não existe na outra.
 */
final class ValePresente
{
    /** Marca do pagamento feito com vale, no `transaction_no`. */
    private const USO = 'VP-';

    private const VENDA = 'VPV-';

    /** Forma de pagamento que só existe dentro do pedido, para as conferências contarem o vale como pago. */
    public const FORMA = 'vale_presente';

    /** Sem 0, O, 1, I, L e U: ninguém erra ao digitar. */
    private const LETRAS = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(private readonly RegrasDaLoja $regras, private readonly TransactionUtil $util, private readonly TurnoDoCaixa $turno) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'vale_presente');
    }

    /** O pagamento foi feito com vale-presente? Então não mexe no saldo de Adiantamento da cliente. */
    public static function ehUso(TransactionPayment $pagamento): bool
    {
        return (string) ($pagamento->getAttributes()['method'] ?? '') === 'advance'
            && str_starts_with((string) $pagamento->transaction_no, self::USO);
    }

    /** VP e 12 sinais sorteados (30^12 combinações): não dá para adivinhar a partir de outro. */
    public static function novoCodigo(): string
    {
        $grupos = [];
        for ($g = 0; $g < 3; $g++) {
            $grupo = '';
            for ($i = 0; $i < 4; $i++) {
                $grupo .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
            }
            $grupos[] = $grupo;
        }

        return 'VP-'.implode('-', $grupos);
    }

    /** Aceita minúsculas, espaços e sem os traços. */
    public static function normalizar(string $codigo): string
    {
        $so = (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($codigo));
        $so = str_starts_with($so, 'VP') && strlen($so) === 14 ? substr($so, 2) : $so;

        return strlen($so) === 12 ? 'VP-'.implode('-', str_split($so, 4)) : '';
    }

    /**
     * Vende um vale: entra o dinheiro e nasce o saldo.
     *
     * @param  array{valor: float, metodo: string, location_id: int, validade?: ?string, para?: ?string, contact_id?: ?int, account_id?: ?int}  $dados
     */
    public function vender(int $businessId, array $dados, int $userId): object
    {
        $valor = round($dados['valor'], 2);
        if ($valor <= 0) {
            throw new ValePresenteException('O valor do vale tem de ser maior que zero.');
        }

        return DB::transaction(function () use ($businessId, $dados, $valor, $userId) {
            $id = (int) DB::table('vales_presente')->insertGetId([
                'business_id' => $businessId, 'codigo' => self::novoCodigo(), 'valor' => $valor, 'saldo' => $valor,
                'validade' => $dados['validade'] ?? null, 'para' => $dados['para'] ?? null, 'contact_id' => $dados['contact_id'] ?? null,
                'location_id' => $dados['location_id'], 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $pagamento = $this->dinheiro($businessId, $id, $valor, $dados['metodo'], $dados['account_id'] ?? null, $userId, 'credit', 'Venda de vale-presente');
            DB::table('vales_presente')->where('id', $id)->update(['transaction_payment_id' => $pagamento->id]);
            $this->movimento($businessId, $id, 'emissao', $valor, null, (int) $pagamento->id, $userId);

            return $this->porId($businessId, $id);
        });
    }

    /** Vale que pode ser usado agora, pelo código. Só lê. */
    public function consultar(int $businessId, string $codigo): object
    {
        $vale = DB::table('vales_presente')->where('business_id', $businessId)->where('codigo', self::normalizar($codigo))->first();
        $this->exigirUsavel($vale);

        return $vale;
    }

    /**
     * Os vales que a tela mandou com a venda.
     *
     * @param  array<array-key, mixed>  $input
     * @param  callable(mixed): float  $numero
     * @return list<array{codigo: string, valor: float}>
     */
    public function doPedido(int $businessId, array $input, callable $numero): array
    {
        $vales = [];
        foreach ((array) ($input['vales_presente'] ?? []) as $v) {
            $valor = is_array($v) ? round($numero($v['valor'] ?? 0), 2) : 0.0;
            if ($valor > 0) {
                $vales[] = ['codigo' => (string) $v['codigo'], 'valor' => $valor];
            }
        }
        if ($vales === []) {
            return [];
        }
        if (! $this->ligada($businessId)) {
            throw new ValePresenteException('O vale-presente não está ligado nesta empresa.');
        }
        if (($input['status'] ?? '') !== 'final') {
            throw new ValePresenteException('O vale-presente só paga venda finalizada. Tire o vale para salvar o orçamento.');
        }
        if (count(array_unique(array_map(fn (array $v) => self::normalizar($v['codigo']), $vales))) < count($vales)) {
            throw new ValePresenteException('O mesmo vale-presente foi informado duas vezes.');
        }
        if (round(array_sum(array_column($vales, 'valor')) * 100) > round($numero($input['final_total'] ?? 0) * 100)) {
            throw new ValePresenteException('O vale-presente passa do total da venda. O que sobra fica no saldo do vale.');
        }

        return $vales;
    }

    /**
     * Paga a venda com os vales. Dentro da transação da venda: sem saldo, a venda inteira volta.
     *
     * @param  list<array{codigo: string, valor: float}>  $vales  de `doPedido`
     */
    public function pagarVenda(Transaction $venda, array $vales, int $userId): void
    {
        $biz = (int) $venda->business_id;
        // Sempre na mesma ordem: dois caixas com os mesmos dois vales não se travam um ao outro.
        usort($vales, fn (array $a, array $b) => self::normalizar($a['codigo']) <=> self::normalizar($b['codigo']));
        foreach ($vales as $v) {
            $vale = DB::table('vales_presente')->where('business_id', $biz)->where('codigo', self::normalizar($v['codigo']))->lockForUpdate()->first();
            $this->exigirUsavel($vale);
            if (round((float) $vale->saldo * 100) < round($v['valor'] * 100)) {
                throw new ValePresenteException('O vale-presente final '.substr($vale->codigo, -4).' tem só R$ '.number_format((float) $vale->saldo, 2, ',', '.').' de saldo.');
            }
            $ref = $this->util->setAndGetReferenceCount('sell_payment', $biz);
            $pagamento = TransactionPayment::create([
                'business_id' => $biz, 'transaction_id' => $venda->id, 'amount' => $v['valor'], 'is_return' => 0, 'method' => 'advance',
                'transaction_no' => self::USO.$vale->id, 'paid_on' => now()->format('Y-m-d H:i:s'), 'created_by' => $userId, 'payment_for' => $venda->contact_id,
                'note' => 'Vale-presente final '.substr($vale->codigo, -4), 'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $ref, $biz),
            ]);
            $this->movimento($biz, (int) $vale->id, 'uso', -1 * $v['valor'], (int) $venda->id, (int) $pagamento->id, $userId);
            event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'sell', 'amount' => $v['valor'], 'method' => 'advance']));
        }
    }

    /** O pagamento com vale foi removido da venda (para cancelar, por exemplo): o saldo volta para o vale, uma vez só. */
    public function pagamentoRemovido(TransactionPayment $pagamento): void
    {
        DB::transaction(function () use ($pagamento) {
            $uso = DB::table('vale_presente_movimentos')->where('business_id', $pagamento->business_id)->where('transaction_payment_id', $pagamento->id)
                ->where('tipo', 'uso')->first();
            if ($uso === null) {
                return;
            }
            DB::table('vales_presente')->where('id', $uso->vale_id)->lockForUpdate()->first();
            if (DB::table('vale_presente_movimentos')->where('transaction_payment_id', $pagamento->id)->where('tipo', 'estorno')->exists()) {
                return;
            }
            $this->movimento((int) $uso->business_id, (int) $uso->vale_id, 'estorno', -1 * (float) $uso->valor, (int) $uso->transaction_id, (int) $pagamento->id, (int) auth()->id());
            // Vale cancelado que recebe saldo de volta reabre: a cliente usa ou a loja cancela de novo e devolve o resto.
            DB::table('vales_presente')->where('id', $uso->vale_id)->whereNotNull('cancelado_em')->update(['cancelado_em' => null]);
        });
    }

    /** Cancela o vale e devolve o que sobrou nele a quem comprou, na forma escolhida. */
    public function cancelar(int $businessId, int $valeId, string $metodo, ?int $contaId, int $userId): float
    {
        return DB::transaction(function () use ($businessId, $valeId, $metodo, $contaId, $userId) {
            $vale = DB::table('vales_presente')->where('business_id', $businessId)->where('id', $valeId)->lockForUpdate()->first();
            if ($vale === null || $vale->cancelado_em !== null) {
                throw new ValePresenteException('Este vale-presente já foi cancelado.');
            }
            $resta = round((float) $vale->saldo, 2);
            if ($resta <= 0) {
                throw new ValePresenteException('Este vale-presente já foi todo usado.');
            }
            $pagamento = $this->dinheiro($businessId, $valeId, $resta, $metodo, $contaId, $userId, 'debit', 'Cancelamento de vale-presente');
            $this->movimento($businessId, $valeId, 'cancelamento', -1 * $resta, null, (int) $pagamento->id, $userId);
            DB::table('vales_presente')->where('id', $valeId)->update(['cancelado_em' => now()]);

            return $resta;
        });
    }

    public function porId(int $businessId, int $id): object
    {
        $vale = DB::table('vales_presente')->where('business_id', $businessId)->where('id', $id)->first();
        abort_if($vale === null, 404);

        return $vale;
    }

    /** Dinheiro que entrou (venda do vale) ou saiu (cancelamento): pagamento sem venda. Com conta escolhida, lança nela. */
    private function dinheiro(int $businessId, int $valeId, float $valor, string $metodo, ?int $contaId, int $userId, string $sentido, string $nota): TransactionPayment
    {
        $ref = $this->util->setAndGetReferenceCount('sell_payment', $businessId);
        $pagamento = TransactionPayment::create([
            'business_id' => $businessId, 'amount' => $valor, 'method' => $metodo, 'payment_type' => $sentido, 'is_return' => $sentido === 'debit' ? 1 : 0,
            'transaction_no' => self::VENDA.$valeId, 'paid_on' => now()->format('Y-m-d H:i:s'), 'created_by' => $userId, 'account_id' => $contaId,
            'note' => $nota, 'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $ref, $businessId),
        ]);
        event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'sell', 'amount' => $valor, 'method' => $metodo, 'account_id' => $contaId]));
        // UC-VLOJ-600: a gaveta de quem recebeu ou devolveu conta este dinheiro. Não é receita: a loja deve a peça.
        $linha = $this->turno->semVenda($businessId, $userId, $metodo, $valor, $sentido === 'credit', true);
        if ($linha !== null) {
            DB::table('transaction_payments')->where('id', $pagamento->id)->update(['turno_linha_id' => $linha]);
        }

        return $pagamento;
    }

    private function movimento(int $businessId, int $valeId, string $tipo, float $valor, ?int $vendaId, ?int $pagamentoId, int $userId): void
    {
        DB::table('vale_presente_movimentos')->insert(['business_id' => $businessId, 'vale_id' => $valeId, 'tipo' => $tipo, 'valor' => $valor,
            'transaction_id' => $vendaId, 'transaction_payment_id' => $pagamentoId, 'created_by' => $userId ?: null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vales_presente')->where('id', $valeId)->update([
            'saldo' => DB::raw("(SELECT COALESCE(SUM(m.valor), 0) FROM vale_presente_movimentos m WHERE m.vale_id = {$valeId})"), 'updated_at' => now(),
        ]);
    }

    private function exigirUsavel(?object $vale): void
    {
        if ($vale === null) {
            throw new ValePresenteException('Vale-presente não encontrado. Confira o código.');
        }
        if ($vale->cancelado_em !== null) {
            throw new ValePresenteException('Este vale-presente foi cancelado.');
        }
        if ($vale->validade !== null && $vale->validade < Carbon::today()->toDateString()) {
            throw new ValePresenteException('Este vale-presente venceu em '.Carbon::parse($vale->validade)->format('d/m/Y').'.');
        }
        if ((float) $vale->saldo <= 0) {
            throw new ValePresenteException('Este vale-presente já foi todo usado.');
        }
    }
}

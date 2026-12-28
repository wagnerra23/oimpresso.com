<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Titulo;

/**
 * Alçada (US-FIN-101): conta a pagar a partir do limite nasce esperando aprovação, por qualquer caminho, e quem lançou não
 * aprova a própria conta. Só na empresa que ligou a função e disse o limite; conta que já existe não muda.
 */
final class AlcadaDePagamento
{
    public function __construct(private readonly RecursosDoFinanceiro $recursos)
    {
    }

    /** Marca no título: o favorecido mudou com a conta já paga, e o sim não vale se ela reabrir. */
    private const REVER = 'aprovacao_rever';

    /** O que a aprovação guarda no metadata do título: quem pediu e quem mudou valor ou favorecido não aprova. */
    private const ANOTACOES = [self::REVER, 'aprovacao_pedida_por', 'aprovacao_mudada_por'];

    private static bool $jaSaiu = false;

    /** O dinheiro já saiu do banco (tarifa do extrato, taxa descontada): lança e baixa sem pedir aprovação do que não dá para evitar. */
    public static function jaSaiu(\Closure $fazer): mixed
    {
        $antes = self::$jaSaiu;
        self::$jaSaiu = true;
        try {
            return $fazer();
        } finally {
            self::$jaSaiu = $antes;
        }
    }

    /** Em centavos; null = sem alçada. */
    public function limite(int $biz): ?int
    {
        $limite = $this->recursos->ligado($biz, 'alcada') ? (int) round(((float) ($this->recursos->opcoes($biz, 'alcada')['limite'] ?? 0)) * 100) : 0;

        return $limite > 0 ? $limite : null;
    }

    public function podeAprovar(Titulo $t, int $userId): bool
    {
        // Nem quem lançou, nem quem pediu a aprovação, nem quem mudou o valor ou o favorecido, antes ou depois do pedido.
        $dela = [(int) $t->created_by, (int) ($t->metadata['aprovacao_pedida_por'] ?? 0), ...array_map('intval', (array) ($t->metadata['aprovacao_mudada_por'] ?? []))];

        return ! in_array($userId, $dela, true) || $this->limite((int) $t->business_id) === null;
    }

    public static function vigiar(): void
    {
        $conferir = function (Titulo $t): void {
            // Pedaço de conta já aprovada e conta que já nasce paga não pedem de novo.
            if (self::$jaSaiu || $t->tipo !== 'pagar' || $t->titulo_pai_id !== null || $t->getAttribute('aprovacao_status') !== null || in_array($t->status, ['quitado', 'cancelado'], true)) {
                return;
            }
            $limite = app(self::class)->limite((int) $t->business_id);
            if ($limite !== null && (int) round(((float) $t->valor_total) * 100) >= $limite) {
                $t->setAttribute('aprovacao_status', 'pendente');
            }
        };
        Titulo::creating($conferir);
        Titulo::updating(function (Titulo $t) use ($conferir): void {
            // Quem regrava a conta a partir da origem (despesa, compra, folha) monta o metadata do zero: o que a aprovação anotou volta.
            if ($t->isDirty('metadata')) {
                $anotado = array_intersect_key((array) json_decode((string) $t->getRawOriginal('metadata'), true), array_flip(self::ANOTACOES));
                if (($perdido = array_diff_key($anotado, (array) ($t->metadata ?? []))) !== []) {
                    $t->setAttribute('metadata', $perdido + (array) ($t->metadata ?? []));
                }
            }
            if ($t->isDirty('valor_total') && (float) $t->valor_total > (float) $t->getRawOriginal('valor_total')) {
                $conferir($t);
            }
            // Mudou o nome depois de paga: o sim continua valendo para o que se pagou (marca abaixo). Reaberta a conta, pagar de novo pede outro.
            $encerrada = in_array($t->getRawOriginal('status'), ['quitado', 'cancelado'], true);
            $reabriu = $encerrada && ! in_array($t->status, ['quitado', 'cancelado'], true);
            if ($reabriu && ! empty($t->metadata[self::REVER])) {
                $t->setAttribute('metadata', array_diff_key((array) $t->metadata, [self::REVER => true]));
                if (app(self::class)->limite((int) $t->business_id) !== null) {
                    $t->derrubarAprovacao();
                }
            }
            // Aprovada para uma pessoa não serve para outra.
            $trocou = $t->isDirty('cliente_id') || ($t->cliente_id === null && $t->isDirty('cliente_descricao'));
            if (self::$jaSaiu || MesFechado::estaPagando() || $t->tipo !== 'pagar' || ! ($trocou || $t->isDirty('valor_total')) || app(self::class)->limite((int) $t->business_id) === null) {
                return;
            }
            if ($trocou && $t->getAttribute('aprovacao_status') === 'aprovado') {
                $encerrada && ! $reabriu ? $t->setAttribute('metadata', [self::REVER => true] + (array) ($t->metadata ?? [])) : $t->derrubarAprovacao();
            }
            if (($quem = (int) auth()->id()) > 0) {
                $meta = (array) ($t->metadata ?? []);
                $t->setAttribute('metadata', ['aprovacao_mudada_por' => array_values(array_unique([...array_map('intval', (array) ($meta['aprovacao_mudada_por'] ?? [])), $quem]))] + $meta);
            }
        });

        // Pagar pela tela de compra ou de despesa não é atalho: vale a mesma aprovação.
        $pagando = function (TransactionPayment $p): void {
            if (auth()->guest()) {
                return;
            }
            if (! $p->transaction_id) {
                app(self::class)->conferirAdiantamento($p);

                return;
            }
            $t = Transaction::query()->whereKey($p->transaction_id)->first(['id', 'business_id', 'type', 'final_total']);
            if ($t === null || ! in_array($t->type, ['purchase', 'expense'], true) || ($limite = app(self::class)->limite((int) $t->business_id)) === null
                || (int) round(((float) $t->final_total) * 100) < $limite) {
                return;
            }
            $aprovada = DB::table('fin_titulos')->where('business_id', $t->business_id)->where('tipo', 'pagar')->whereIn('origem', ['compra', 'despesa'])->where('origem_id', $t->id)
                ->whereNull('deleted_at')->where('status', '!=', 'cancelado')->pluck('aprovacao_status');
            if ($aprovada->isEmpty() || $aprovada->contains(fn ($s) => $s === 'pendente' || $s === 'rejeitado')) {
                $recusa = 'Esta conta passa do limite de '.number_format($limite / 100, 2, ',', '.').' e precisa ser aprovada antes de pagar. Salve sem pagamento e peça a aprovação no Financeiro.';
                self::recusar($recusa);
            }
        };
        TransactionPayment::creating($pagando);
        // Subir o valor de um pagamento antigo é pagar mais: vale a mesma aprovação.
        TransactionPayment::updating(fn (TransactionPayment $p) => (float) $p->amount > (float) $p->getRawOriginal('amount') + 0.004 || $p->isDirty('transaction_id') ? $pagando($p) : null);
    }

    /** Dinheiro ao fornecedor além do que ele tem a receber não tem conta para aprovar: a partir do limite, somado ao adiantado que ainda não foi usado, lança-se a conta antes. */
    private function conferirAdiantamento(TransactionPayment $p): void
    {
        $biz = (int) $p->business_id;
        $limite = $p->payment_for === null ? null : $this->limite($biz);
        if ($limite === null || (string) $p->getAttribute('payment_type') !== 'debit') {
            return;
        }
        $deve = (float) DB::table('transactions as t')->where('t.business_id', $biz)->where('t.contact_id', $p->payment_for)->whereIn('t.type', ['purchase', 'opening_balance'])->where('t.payment_status', '!=', 'paid')
            ->selectRaw('SUM(GREATEST(t.final_total - COALESCE((SELECT SUM(IF(x.is_return = 1, -x.amount, x.amount)) FROM transaction_payments x WHERE x.transaction_id = t.id), 0), 0)) AS v')->value('v');
        $adiantado = max(0.0, (float) DB::table('contacts')->where('business_id', $biz)->where('id', $p->payment_for)->value('balance'));
        if ((int) round(((float) $p->amount + $adiantado - $deve) * 100) >= $limite) {
            self::recusar('Este adiantamento passa do limite de '.number_format($limite / 100, 2, ',', '.').'. Lance a conta a pagar e peça a aprovação no Financeiro antes de pagar.');
        }
    }

    private static function recusar(string $recusa): never
    {
        session()->flash('error', $recusa);

        throw ValidationException::withMessages(['alcada' => $recusa]);
    }
}

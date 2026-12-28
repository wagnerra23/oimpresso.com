<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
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

    /** Uma compra em parcelas está sendo refeita: os valores do meio do caminho não são mudança de ninguém. */
    private static bool $refazendoPlano = false;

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

    /**
     * Compra em parcelas: o título da compra passa pelo valor cheio antes de voltar ao da 1ª parcela. Vale o antes e o depois.
     *
     * @template T
     *
     * @param  \Closure(): T  $refazer
     * @return T
     */
    public function refazendoPlano(int $biz, int $compra, \Closure $refazer): mixed
    {
        if (self::$refazendoPlano || self::$jaSaiu || MesFechado::estaPagando() || $this->limite($biz) === null) {
            return $refazer();
        }
        $contas = fn () => Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $biz)->where('origem', 'compra')->where('origem_id', $compra)->get()->keyBy('id');
        $antes = $contas();
        self::$refazendoPlano = true;
        try {
            $fim = $refazer();
        } finally {
            self::$refazendoPlano = false;
        }

        $total = self::totalDaCompra($biz, $compra);
        $vivas = $contas()->where('status', '!=', 'cancelado');
        $passouDoLimite = false;
        foreach ($vivas as $id => $t) {
            $era = $antes->get($id);
            $mudou = $era === null ? 0.0 : round((float) $t->valor_total - (float) $era->valor_total, 2);
            if ($mudou != 0.0) {
                self::anotarQuemMudou($t);
            }
            if ($mudou > 0 || ($era?->status === 'cancelado' && $t->parcela_numero !== null)) {
                self::conferir($t, $total);
            }
            $t->isDirty() && $t->save();
            $passouDoLimite = $passouDoLimite || ($t->getAttribute('aprovacao_status') === 'pendente' && $era?->getAttribute('aprovacao_status') === null);
        }
        if ($passouDoLimite) {
            // Uma compra só: se agora ela pede aprovação, a parcela que não mudou de valor também pede.
            $vivas->each(function (Titulo $t) use ($total): void {
                self::conferir($t, $total);
                $t->isDirty() && $t->save();
            });
        }

        return $fim instanceof Titulo ? ($fim->fresh() ?? $fim) : $fim;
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
        Titulo::creating(function (Titulo $t): void {
            self::conferir($t);
            // Quem refez as parcelas da compra de outra pessoa também não aprova a parcela que nasceu disso.
            if (self::ehParcelaDaCompra($t) && $t->getAttribute('aprovacao_status') === 'pendente' && (int) auth()->id() !== (int) $t->created_by) {
                self::anotarQuemMudou($t);
            }
        });
        Titulo::updating(function (Titulo $t): void {
            // Quem regrava a conta a partir da origem (despesa, compra, folha) monta o metadata do zero: o que a aprovação anotou volta.
            if ($t->isDirty('metadata')) {
                $anotado = array_intersect_key((array) json_decode((string) $t->getRawOriginal('metadata'), true), array_flip(self::ANOTACOES));
                if (($perdido = array_diff_key($anotado, (array) ($t->metadata ?? []))) !== []) {
                    $t->setAttribute('metadata', $perdido + (array) ($t->metadata ?? []));
                }
            }
            $mudouValor = $t->isDirty('valor_total') && ! self::$refazendoPlano;
            if ($mudouValor && (float) $t->valor_total > (float) $t->getRawOriginal('valor_total')) {
                self::conferir($t);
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
            if (self::$jaSaiu || MesFechado::estaPagando() || $t->tipo !== 'pagar' || ! ($trocou || $mudouValor) || app(self::class)->limite((int) $t->business_id) === null) {
                return;
            }
            if ($trocou && $t->getAttribute('aprovacao_status') === 'aprovado') {
                $encerrada && ! $reabriu ? $t->setAttribute('metadata', [self::REVER => true] + (array) ($t->metadata ?? [])) : $t->derrubarAprovacao();
            }
            self::anotarQuemMudou($t);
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

    /** Pede aprovação se passa do limite. `$valor` = o da conta inteira, quando não é o do título. Não grava. */
    private static function conferir(Titulo $t, ?float $valor = null): void
    {
        // Pedaço de conta já aprovada e conta que já nasce paga não pedem de novo.
        if (self::$jaSaiu || $t->tipo !== 'pagar' || ($t->titulo_pai_id !== null && ! self::ehParcelaDaCompra($t)) || $t->getAttribute('aprovacao_status') !== null || in_array($t->status, ['quitado', 'cancelado'], true)) {
            return;
        }
        $limite = app(self::class)->limite((int) $t->business_id);
        if ($limite === null) {
            return;
        }
        $valor ??= self::ehParcelaDaCompra($t) ? self::totalDaCompra((int) $t->business_id, (int) $t->origem_id) : 0.0;
        if ((int) round(max($valor, (float) $t->valor_total) * 100) >= $limite) {
            $t->setAttribute('aprovacao_status', 'pendente');
        }
    }

    /** Parcela do plano da compra; o pedaço que a baixa em partes separa é `manual`. */
    private static function ehParcelaDaCompra(Titulo $t): bool
    {
        return $t->titulo_pai_id !== null && $t->origem === 'compra';
    }

    private static function totalDaCompra(int $biz, int $compra): float
    {
        return (float) DB::table('transactions')->where('business_id', $biz)->where('id', $compra)->value('final_total');
    }

    private static function anotarQuemMudou(Titulo $t): void
    {
        if (($quem = (int) auth()->id()) > 0) {
            $meta = (array) ($t->metadata ?? []);
            $t->setAttribute('metadata', ['aprovacao_mudada_por' => array_values(array_unique([...array_map('intval', (array) ($meta['aprovacao_mudada_por'] ?? [])), $quem]))] + $meta);
        }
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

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
        return (int) $t->created_by !== $userId || $this->limite((int) $t->business_id) === null;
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
        Titulo::updating(fn (Titulo $t) => $t->isDirty('valor_total') && (float) $t->valor_total > (float) $t->getRawOriginal('valor_total') ? $conferir($t) : null);

        // Pagar pela tela de compra ou de despesa não é atalho: vale a mesma aprovação.
        TransactionPayment::creating(function (TransactionPayment $p): void {
            if (! $p->transaction_id || auth()->guest()) {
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
                session()->flash('error', $recusa);

                throw ValidationException::withMessages(['alcada' => $recusa]);
            }
        });
    }
}

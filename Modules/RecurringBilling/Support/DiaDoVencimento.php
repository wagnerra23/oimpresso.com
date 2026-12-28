<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Support;

use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-FIN-097 — o dia do mês em que o cliente paga, quando o mês curto escondeu esse dia.
 *
 * Quem vence no dia 31 vence dia 28 em fevereiro e volta ao 31 em março. A data gravada (28/02) não conta mais
 * o dia 31; a âncora da assinatura (`billing_anchor_date`) conta. Mas a âncora sozinha não basta: há assinatura
 * lançada em lote com a mesma âncora para todos. Por isso ela só vale quando as faturas já geradas não a
 * desmentem:
 *  - o vencimento atual, ou a sequência de faturas no mesmo dia que chega a ele, começou no último dia de um mês
 *    curto (foi ali que o dia se perdeu);
 *  - se havia fatura antes disso, alguma saiu no dia da âncora.
 * O dia que alguém pediu na tela (`metadata.dia_do_vencimento`) vale sem essa conferência, enquanto a data gravada for
 * a dele num mês curto.
 * Fora disso, null: vale o dia da data gravada, como sempre foi. Só lê; não corrige data nenhuma.
 */
final class DiaDoVencimento
{
    /** Anos de faturas mensais olhados para trás: o bastante para achar o mês em que o dia se perdeu. */
    private const FATURAS = 60;

    public static function de(Subscription $sub): ?int
    {
        $vencimento = $sub->getAttribute('next_due_date');
        $pedido = (int) (((array) ($sub->getAttribute('metadata') ?? []))['dia_do_vencimento'] ?? 0);
        if ($vencimento !== null && $pedido >= 29 && $pedido <= 31) {
            $v = Carbon::parse($vencimento);
            if ($pedido > $v->day && $v->isLastOfMonth()) {
                return $pedido;
            }
        }
        $ancora = $sub->getAttribute('billing_anchor_date');
        if ($vencimento === null || $ancora === null) {
            return null;
        }
        $vencimento = Carbon::parse($vencimento);
        $diaDaAncora = Carbon::parse($ancora)->day;
        // Só o fim do mês perde dia, e nunca abaixo do 28: fora daqui não há o que procurar.
        if ($diaDaAncora <= $vencimento->day || $vencimento->day < 28) {
            return null;
        }

        // SUPERADMIN: roda no agendamento, sem sessão; a empresa da assinatura filtra.
        $faturas = Invoice::withoutGlobalScopes()->where('business_id', (int) $sub->getAttribute('business_id'))
            ->where('subscription_id', $sub->getKey())->whereNull('deleted_at')
            ->whereDate('vencimento', '<', $vencimento->toDateString())
            ->orderByDesc('vencimento')->limit(self::FATURAS)
            ->pluck('vencimento')->map(fn ($v) => Carbon::parse($v))->values();

        $noMesmoDia = $faturas->takeUntil(fn (Carbon $v) => $v->day !== $vencimento->day);
        $primeira = $noMesmoDia->last() ?? $vencimento;
        if (! $primeira->isLastOfMonth()) {
            return null;
        }
        $antes = $faturas->slice($noMesmoDia->count());

        return $antes->isEmpty() || $antes->contains(fn (Carbon $v) => $v->day === $diaDaAncora) ? $diaDaAncora : null;
    }
}

<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Presenters;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\RecurringBilling\Models\ChargeAttempt;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Services\CobradorPixAutomatico;
use Modules\RecurringBilling\Services\NotaDaAssinatura;
use Modules\RecurringBilling\Services\ReceitaMensal;

/**
 * Presenter — Subscription → DTO consumido por Pages/RecurringBilling/Index.tsx.
 *
 * Tradução do schema canônico (`rb_subscriptions.status` enum
 * `trialing|active|paused|canceled|past_due`) pro vocabulário visual do
 * prototipo Cowork (`em_dia|retentando|falhou|pausada|cancelada`).
 *
 * Mapeamento canon (Index.charter.md §Goals):
 *   em_dia      ← status IN (active, trialing) + zero invoice overdue
 *   retentando  ← status=past_due + max(charge_attempts.attempt_n) < 3
 *   falhou      ← status=past_due + max(charge_attempts.attempt_n) >= 3
 *   pausada     ← status=paused
 *   cancelada   ← status=canceled
 *
 * Stateless puro (zero IO interno) — consume Subscription com relations
 * eager (`plan`, `contact`, `lastInvoice`, `pinnedNote`) carregadas pelo
 * Repository pra evitar N+1.
 *
 * @see Modules\RecurringBilling\Repositories\SubscriptionRepository::paginatedForIndex
 * @see Pages/RecurringBilling/Index.tsx
 */
class SubscriptionIndexPresenter
{
    /** @return array<string, mixed> */
    public static function toListRow(Subscription $sub): array
    {
        $status = self::deriveVisualStatus($sub);
        $methodMap = ['boleto' => 'boleto', 'pix' => 'pix', 'card' => 'card'];
        $method = $methodMap[$sub->payment_method ?? ''] ?? 'boleto';

        return [
            'id'         => $sub->id,
            'client'     => $sub->contact?->name ?? '—',
            'cnpj'       => $sub->contact?->tax_number ?: ($sub->contact?->getAttribute('cpf_cnpj') ?: null),
            'plan_id'    => $sub->plan_id,
            'plan_name'  => $sub->plan?->name ?? '—',
            'plan_cycle' => self::translateCycle(CicloDaAssinatura::de($sub) ?? 'monthly'),
            'since'      => optional($sub->start_date)->toDateString(),
            'method'     => $method,
            'status'     => $status,
            'retry'      => in_array($status, ['retentando', 'falhou'], true) ? self::lastAttemptCount($sub) : null,
            'retry_max'  => 3,
            'next_at'    => optional($sub->next_due_date)->toDateString(),
            'next_value' => self::nextValueCents($sub),
            'os'         => $sub->last_jobsheet_id ? '#'.$sub->last_jobsheet_id : null,
            'is_pinned'  => $sub->pinnedNote !== null,
            'paid'       => (int) ($sub->total_paid_cached ?? 0),
            'missed'     => (int) ($sub->failed_count_cached ?? 0),
            'ltv'        => (float) ($sub->total_revenue_cached ?? 0),
            // Licenças do Office Impresso contratadas (decisão [W] 2026-12-21). null = não informado.
            'licencas'   => $sub->licencas_contratadas !== null ? (int) $sub->licencas_contratadas : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function toDrawerPayload(Subscription $sub): array
    {
        $row = self::toListRow($sub);

        $row['contact'] = [
            'name'  => $sub->contact?->name ?? '—',
            'phone' => $sub->contact_phone_cached ?? $sub->contact?->mobile ?? $sub->contact?->landline ?? '—',
            'email' => $sub->contact?->email ?? null,
        ];

        $row['note'] = $sub->pinnedNote ? [
            'body' => $sub->pinnedNote->body,
            'by'   => 'sistema',
            'at'   => $sub->pinnedNote->updated_at?->toIso8601String(),
        ] : null;

        // Tipo efetivo: o da própria assinatura (metadata.nota) ou o herdado do plano.
        // `nota` é o que a assinatura gravou (null = herda), para a edição abrir preenchida.
        $efetiva = NotaDaAssinatura::efetiva($sub);
        $propria = (($sub->metadata ?? [])['nota'] ?? null);
        $row['fiscal'] = [
            'type'     => $efetiva['type'],
            'origem'   => $efetiva['origem'],
            'servico'  => $efetiva['servico'],
            'nota'     => is_array($propria) ? $propria : null,
            'plano_type' => $sub->plan?->getAttribute('fiscal_type'),
            'channels' => [],
            'last_nf'  => null,
        ];

        // US-RB-020: mandato do Pix Automático (BCB). null = recurso desligado (a seção some);
        // status null = sem mandato ainda. O QR só vai enquanto aguarda o cliente (CRIADA).
        $mandato = (array) (($sub->metadata ?? [])['pix_automatico'] ?? []);
        $row['pix_automatico'] = CobradorPixAutomatico::ligado((int) $sub->business_id) ? [
            'status'         => $mandato['status'] ?? null,
            'pix_copia_cola' => ($mandato['status'] ?? null) === 'CRIADA' ? ($mandato['pix_copia_cola'] ?? null) : null,
        ] : null;

        // US-RB-011: cartão recorrente. null = recurso desligado (a seção some). Só bandeira e
        // últimos 4, nunca o token. Tier 0: cartão de outro business ou removido não aparece,
        // mesmo que `cartao_salvo_id` aponte para ele.
        $ligado = (bool) config('recurringbilling.salvar_cartao', false);
        $cartao = $ligado ? $sub->cartaoSalvo : null;
        $cartaoValido = $cartao !== null
            && (int) $cartao->business_id === (int) $sub->business_id
            && $cartao->status === 'ativo';
        $row['cartao_recorrente'] = $ligado ? [
            'ultimos_4' => $cartaoValido ? $cartao->ultimos_4 : null,
            'bandeira'  => $cartaoValido ? $cartao->bandeira : null,
        ] : null;

        $row['churn_reason'] = $sub->churn_reason;
        $row['paused_until'] = optional($sub->paused_until)->toDateString();
        $row['canceled_at']  = optional($sub->canceled_at)->toIso8601String();

        return $row;
    }

    /**
     * Histórico de faturas dos últimos 12 meses (UC-RBSUB-17), mês a mês pelo VENCIMENTO.
     *
     * Só conta o que existe em `rb_invoices`; não estima nada e não lê valor. O mês sem
     * fatura sai `sem`. Situação por fatura:
     *   paga      ← status = paid
     *   vencida   ← status = overdue, ou open com vencimento antes de hoje (mesma regra do
     *               escopo Invoice::vencidas)
     *   aberta    ← status = open com vencimento hoje ou depois
     *   cancelada ← status IN (canceled, refunded)
     * A célula do mês mostra a pior situação (vencida > aberta > paga > cancelada) e leva as
     * contagens, para o título dizer exatamente o que houve.
     *
     * @param  iterable<int, object>  $faturas  linhas com `status` e `vencimento`
     * @return list<array{mes: string, estado: string, pagas: int, vencidas: int, abertas: int, canceladas: int}>
     */
    public static function historico12Meses(iterable $faturas, \DateTimeInterface $hoje): array
    {
        $hojeData = Carbon::instance($hoje)->startOfDay();
        $meses = [];
        for ($i = 11; $i >= 0; $i--) {
            $mes = $hojeData->copy()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m');
            $meses[$mes] = ['mes' => $mes, 'estado' => 'sem', 'pagas' => 0, 'vencidas' => 0, 'abertas' => 0, 'canceladas' => 0];
        }

        foreach ($faturas as $f) {
            $venc = $f->vencimento instanceof \DateTimeInterface
                ? Carbon::instance($f->vencimento)
                : Carbon::parse((string) $f->vencimento);
            $mes = $venc->format('Y-m');
            if (! isset($meses[$mes])) {
                continue;
            }
            $chave = match ((string) $f->status) {
                'paid'                  => 'pagas',
                'overdue'               => 'vencidas',
                'open'                  => $venc->copy()->startOfDay()->lt($hojeData) ? 'vencidas' : 'abertas',
                'canceled', 'refunded'  => 'canceladas',
                default                 => null,
            };
            if ($chave !== null) {
                $meses[$mes][$chave]++;
            }
        }

        foreach ($meses as &$m) {
            $m['estado'] = $m['vencidas'] > 0 ? 'vencida'
                : ($m['abertas'] > 0 ? 'aberta'
                : ($m['pagas'] > 0 ? 'paga'
                : ($m['canceladas'] > 0 ? 'cancelada' : 'sem')));
        }
        unset($m);

        return array_values($meses);
    }

    /**
     * Quantos destes contratos saem dentro da fatura de outro da lista (fatura única), para contar faturas e não contratos.
     *
     * @param  Collection<int, \Modules\RecurringBilling\Models\Subscription>  $subs  todos com o mesmo vencimento
     */
    private static function naFaturaDoPrincipal(Collection $subs): int
    {
        $filiais = $subs->filter(fn ($s) => $s->getAttribute('contrato_principal_id') !== null && $s->status === 'active');
        if ($filiais->isEmpty() || ! app(FuncoesDaMensalidade::class)->ligada((int) $filiais->first()->business_id, 'fatura_unica')) {
            return 0;
        }
        $ativos = $subs->where('status', 'active')->keyBy(fn ($s) => (int) $s->getKey());

        return $filiais->filter(fn ($s) => ($p = $ativos->get((int) $s->contrato_principal_id)) !== null
            && CicloDaAssinatura::doPlano(CicloDaAssinatura::de($p)) === CicloDaAssinatura::doPlano(CicloDaAssinatura::de($s)))->count();
    }

    /**
     * @param  Collection<int, Subscription>  $subs
     * @return array<string, mixed>
     */
    public static function computeKpis(Collection $subs): array
    {
        $now = Carbon::now();
        $start = $now->copy()->startOfMonth();

        $active = $subs->filter(fn ($s) => in_array($s->status, ['active', 'trialing', 'past_due'], true));
        // Quem está em teste grátis ainda não paga: não é receita. Cortesia (vale zero) também não.
        $porMes = ReceitaMensal::porMes($active->reject(fn ($s) => $s->status === 'trialing'));
        $mrr = $porMes->sum();

        // Quem desiste no teste grátis nunca foi cliente: não é cancelamento.
        $saiu = fn ($s) => $s->status === 'canceled' && ! $s->desistiuNoTeste() && $s->canceled_at?->gte($start);
        // A taxa é sobre quem podia sair: os que já eram clientes no dia 1º e não estavam cancelados.
        $noInicioDoMes = $subs->filter(fn ($s) => $s->status !== 'trialing' && ($s->status !== 'canceled' || $saiu($s)) && ! self::entrouDepois($s, $start));
        $churnMonth = $subs->filter($saiu)->count();
        $churnRate = $noInicioDoMes->isNotEmpty() ? round(($noInicioDoMes->filter($saiu)->count() / $noInicioDoMes->count()) * 100, 1) : 0.0;

        // A próxima data em que sai fatura, e tudo o que vence nela. Quem está de saída antes disso, ou tem a fatura toda coberta por desconto, não entra.
        $faturas = ReceitaMensal::proximaFatura($active);
        $comFatura = $active->filter(fn ($s, $k) => (int) $faturas[$k] > 0 && $s->next_due_date->toDateString() >= $now->toDateString());
        $proxima = $comFatura->min(fn ($s) => $s->next_due_date->toDateString());
        $nextCharges = $comFatura->filter(fn ($s) => $s->next_due_date->toDateString() === $proxima);

        // Uma passada só por deriveVisualStatus (ela consulta tentativas por assinatura).
        $statusCounts = self::statusCounts($subs);
        $failed = $statusCounts['falhou'];
        $retrying = $statusCounts['retentando'];

        return [
            'mrr'               => round($mrr, 2),
            'mrr_delta'         => 0.0,
            'churn_count'       => $churnMonth,
            'churn_rate'        => $churnRate,
            'next_charge_when'  => match (true) {
                $proxima === null => 'sem cobrança próxima',
                $proxima === $now->toDateString() => 'hoje',
                $proxima === $now->copy()->addDay()->toDateString() => 'amanhã',
                default => Carbon::parse($proxima)->format('d/m/Y'),
            },
            'next_charge_value' => round(array_sum(array_intersect_key($faturas, $nextCharges->all())) / 100, 2),
            'next_charge_count' => $nextCharges->count() - self::naFaturaDoPrincipal($nextCharges),
            'failed_count'      => $failed,
            'retrying_count'    => $retrying,
            'active_count'      => $active->count(),
            'trialing_count'    => $active->where('status', 'trialing')->count(),
            'paying_count'      => $porMes->filter(fn ($v) => $v > 0)->count(),
            'paused_count'      => $subs->where('status', 'paused')->count(),
            'total_ltv'         => round($subs->sum('total_revenue_cached'), 2),
            // Filtro em linha (2026-12-10 [W]): contagem por status visual pros chips —
            // sobre a carteira inteira (igual ao rótulo, não muda ao filtrar).
            'status_counts'     => $statusCounts,
        ];
    }

    /**
     * @param  Collection<int, Subscription>  $subs
     * @return array{em_dia:int, atrasada:int, retentando:int, falhou:int, pausada:int, cancelada:int}
     */
    public static function statusCounts(Collection $subs): array
    {
        $counts = ['em_dia' => 0, 'atrasada' => 0, 'retentando' => 0, 'falhou' => 0, 'pausada' => 0, 'cancelada' => 0];
        foreach ($subs as $s) {
            $counts[self::deriveVisualStatus($s)]++;
        }

        return $counts;
    }

    public static function deriveVisualStatus(Subscription $sub): string
    {
        if ($sub->status === 'canceled') {
            return 'cancelada';
        }
        if ($sub->status === 'paused') {
            return 'pausada';
        }
        if ($sub->status === 'past_due') {
            return self::lastAttemptCount($sub) >= 3 ? 'falhou' : 'retentando';
        }

        return self::faturasVencidas($sub) > 0 ? 'atrasada' : 'em_dia';
    }

    /**
     * US-RB-070 — faturas em aberto com o vencimento passado. A consulta da lista já traz a conta
     * (`faturas_vencidas_count`); fora dela, conta aqui.
     */
    private static function faturasVencidas(Subscription $sub): int
    {
        $contadas = $sub->getAttribute('faturas_vencidas_count');

        if ($contadas === null && ! $sub->exists) {
            return 0; // contrato ainda não gravado não tem fatura
        }

        return $contadas !== null ? (int) $contadas
            : Invoice::query()->where('subscription_id', $sub->getKey())->where('business_id', $sub->getAttribute('business_id'))->emAtraso()->count();
    }

    private static function lastAttemptCount(Subscription $sub): int
    {
        if (! $sub->lastInvoice) {
            return 0;
        }

        return (int) (ChargeAttempt::where('invoice_id', $sub->lastInvoice->id)->max('attempt_n') ?? 0);
    }

    private static function nextValueCents(Subscription $sub): float
    {
        $meta = $sub->metadata ?? [];

        return (float) ($meta['valor'] ?? $sub->plan?->valor ?? 0);
    }

    /** Virou cliente depois desta data: começou depois, ou ainda estava no teste grátis. */
    private static function entrouDepois(Subscription $sub, Carbon $data): bool
    {
        return $sub->start_date?->gt($data) || $sub->trial_ends_at?->gt($data);
    }

    private static function translateCycle(string $cycle): string
    {
        return match ($cycle) {
            'monthly'    => 'mensal',
            'quarterly'  => 'trimestral',
            'semiannual' => 'semestral',
            'yearly'     => 'anual',
            'custom'     => 'customizado',
            default      => $cycle,
        };
    }
}

<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\NFSe\Models\NfseEmissao;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;

/**
 * As mensalidades de um cliente, para a ficha do cliente (aba Assinaturas do drawer).
 *
 * Só leitura. Lista as assinaturas `rb_subscriptions` do contato com plano ou valor negociado,
 * ciclo, próxima cobrança, situação e a nota que vale; e, por assinatura, as últimas faturas
 * `rb_invoices` com a NFS-e de cada uma (`nfse_emissoes.recurring_invoice_id`).
 *
 * Tier 0 (ADR 0093): toda consulta filtra `business_id` explícito, além do escopo global dos
 * Models. Quem pode ver: a empresa com o pacote `recurringbilling_module` e o usuário com
 * `recurringbilling.access` (ou superadmin). Sem isso, {@see self::podeVer()} é falso e a ficha
 * não mostra o bloco.
 */
class AssinaturasDoContato
{
    /** Quantas faturas recentes mostrar por assinatura. */
    public const FATURAS_POR_ASSINATURA = 6;

    /** Teto de assinaturas listadas por contato. */
    public const LIMITE_ASSINATURAS = 50;

    private const SITUACAO_ASSINATURA = [
        'trialing' => 'em teste',
        'active'   => 'ativa',
        'paused'   => 'pausada',
        'past_due' => 'em atraso',
        'canceled' => 'cancelada',
    ];

    private const CICLO = [
        'monthly'    => 'mensal',
        'quarterly'  => 'trimestral',
        'semiannual' => 'semestral',
        'yearly'     => 'anual',
        'mensal'     => 'mensal',
        'trimestral' => 'trimestral',
        'semestral'  => 'semestral',
        'anual'      => 'anual',
    ];

    public static function podeVer(int $businessId): bool
    {
        $user = auth()->user();
        if ($user === null || $businessId <= 0) {
            return false;
        }
        if (! Schema::hasTable('rb_subscriptions')) {
            return false;
        }
        if (! RecurringBillingLiberado::pacoteAtivo($businessId)) {
            return false;
        }

        return $user->can('superadmin') || $user->can('recurringbilling.access');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listar(int $businessId, int $contactId): array
    {
        $assinaturas = Subscription::query()
            ->where('rb_subscriptions.business_id', $businessId)
            ->where('rb_subscriptions.contact_id', $contactId)
            ->with(['plan' => fn ($q) => $q->where('business_id', $businessId)])
            ->orderByRaw("CASE WHEN rb_subscriptions.status = 'canceled' THEN 1 ELSE 0 END")
            ->orderBy('rb_subscriptions.next_due_date')
            ->orderByDesc('rb_subscriptions.id')
            ->limit(self::LIMITE_ASSINATURAS)
            ->get();

        if ($assinaturas->isEmpty()) {
            return [];
        }

        $faturasPorAssinatura = [];
        foreach ($assinaturas as $sub) {
            $faturasPorAssinatura[$sub->id] = Invoice::query()
                ->where('rb_invoices.business_id', $businessId)
                ->where('rb_invoices.subscription_id', $sub->id)
                ->orderByDesc('rb_invoices.vencimento')
                ->orderByDesc('rb_invoices.id')
                ->limit(self::FATURAS_POR_ASSINATURA)
                ->get();
        }

        $faturas = collect($faturasPorAssinatura)->flatten();
        $idsFaturas = $faturas->pluck('id')->map(fn ($id) => (int) $id)->all();
        // A NFS-e da fatura paga sai pelo listener com a chave em `metadata.nfse_idempotency` e sem
        // `recurring_invoice_id` (a emissão é assíncrona): a ficha casa pelos dois.
        $chaves = $faturas->mapWithKeys(fn (Invoice $f) => [(int) $f->id => (string) (((array) ($f->metadata ?? []))['nfse_idempotency'] ?? '')])
            ->filter()->all();
        $notas = self::notasPorFatura($businessId, $idsFaturas, $chaves);
        $hoje = Carbon::today();

        $linhas = [];
        foreach ($assinaturas as $sub) {
            /** @var Subscription $sub */
            /** @var Plan|null $plan */
            $plan = $sub->plan;
            $meta = (array) ($sub->metadata ?? []);
            $valorNegociado = is_numeric($meta['valor'] ?? null) && (float) $meta['valor'] > 0
                ? round((float) $meta['valor'], 2)
                : null;
            $tipoNota = self::tipoNotaEfetivo($sub);

            $linhas[] = [
                'id'             => (int) $sub->id,
                'plano'          => $plan?->getAttribute('name'),
                'valor'          => $valorNegociado ?? ($plan ? round((float) $plan->getAttribute('valor'), 2) : null),
                'valor_origem'   => $valorNegociado !== null ? 'negociado' : ($plan ? 'plano' : null),
                'ciclo'          => self::CICLO[(string) ($meta['ciclo'] ?? $plan?->getAttribute('ciclo') ?? '')] ?? null,
                'proxima_cobranca' => optional($sub->next_due_date)->toDateString(),
                'status'         => (string) $sub->status,
                'situacao'       => self::situacaoDaAssinatura((string) $sub->status),
                'tipo_nota'      => $tipoNota,
                'faturas'        => collect($faturasPorAssinatura[$sub->id] ?? [])
                    ->map(fn (Invoice $f) => self::fatura($f, $notas[$f->id] ?? null, $tipoNota, $hoje))
                    ->values()
                    ->all(),
            ];
        }

        return $linhas;
    }

    private static function venceuAntesDe(mixed $vencimento, Carbon $hoje): bool
    {
        return $vencimento instanceof \Carbon\CarbonInterface && $vencimento->lt($hoje);
    }

    private static function situacaoDaAssinatura(string $status): string
    {
        return self::SITUACAO_ASSINATURA[$status] ?? $status;
    }

    private static function situacaoDaNfse(string $status): string
    {
        return match ($status) {
            'emitida', 'erro', 'cancelada' => $status,
            'rascunho', 'processando'      => 'pendente',
            default                        => $status,
        };
    }

    /**
     * A nota que vale para a assinatura: a da própria assinatura (`metadata.nota.tipo`, o mesmo
     * contrato que o drawer da assinatura grava no PR #12785) e, sem ela, a do plano
     * (`rb_plans.fiscal_type`). Sem plano e sem nota na assinatura, `none`.
     */
    public static function tipoNotaEfetivo(Subscription $sub): string
    {
        $meta = (array) ($sub->metadata ?? []);
        $tipo = $meta['nota']['tipo'] ?? null;
        if (in_array($tipo, ['nfse', 'nfe', 'none'], true)) {
            return $tipo;
        }

        /** @var Plan|null $plan */
        $plan = $sub->plan;
        $doPlano = $plan?->getAttribute('fiscal_type');

        return in_array($doPlano, ['nfse', 'nfe', 'none'], true) ? $doPlano : 'none';
    }

    /**
     * @param  array<string, mixed>|null  $nota
     * @return array<string, mixed>
     */
    private static function fatura(Invoice $f, ?array $nota, string $tipoNota, Carbon $hoje): array
    {
        $status = (string) $f->status;
        $vencida = $status === 'overdue'
            || ($status === 'open' && self::venceuAntesDe($f->getAttribute('vencimento'), $hoje));

        $situacao = match (true) {
            $status === 'paid'     => 'paga',
            $status === 'canceled' => 'cancelada',
            $status === 'refunded' => 'estornada',
            $vencida               => 'vencida',
            default                => 'em aberto',
        };

        // Fatura paga com NFS-e na assinatura e sem emissão ainda: a nota está pendente.
        if ($nota === null && $status === 'paid' && $tipoNota === 'nfse') {
            $nota = ['id' => null, 'situacao' => 'pendente', 'numero' => null, 'url' => null];
        }

        return [
            'id'         => (int) $f->id,
            'numero'     => $f->numero_documento,
            'vencimento' => optional($f->vencimento)->toDateString(),
            'valor'      => round((float) $f->valor, 2),
            'situacao'   => $situacao,
            'nfse'       => $nota,
        ];
    }

    /**
     * A NFS-e mais recente de cada fatura: pela `recurring_invoice_id` ou pela chave de idempotência
     * que o listener da fatura recorrente grava na fatura (`metadata.nfse_idempotency`).
     *
     * @param  list<int>  $idsFaturas
     * @param  array<int, string>  $chavePorFatura  fatura_id => idempotency_key
     * @return array<int, array<string, mixed>>
     */
    private static function notasPorFatura(int $businessId, array $idsFaturas, array $chavePorFatura = []): array
    {
        if ($idsFaturas === [] || ! class_exists(NfseEmissao::class) || ! Schema::hasTable('nfse_emissoes')) {
            return [];
        }

        $temRotaShow = Route::has('nfse.show');

        $faturaPorChave = array_flip($chavePorFatura);
        $daFatura = fn (NfseEmissao $n): int => in_array((int) $n->recurring_invoice_id, $idsFaturas, true)
            ? (int) $n->recurring_invoice_id
            : (int) ($faturaPorChave[(string) $n->idempotency_key] ?? 0);

        return NfseEmissao::query()
            ->where('nfse_emissoes.business_id', $businessId)
            ->where(fn ($q) => $q->whereIn('nfse_emissoes.recurring_invoice_id', $idsFaturas)
                ->when($faturaPorChave !== [], fn ($q) => $q->orWhereIn('nfse_emissoes.idempotency_key', array_keys($faturaPorChave))))
            ->orderByDesc('nfse_emissoes.id')
            ->get(['id', 'business_id', 'recurring_invoice_id', 'idempotency_key', 'numero', 'status', 'pdf_url'])
            ->unique($daFatura)
            ->mapWithKeys(fn (NfseEmissao $n) => [
                $daFatura($n) => [
                    'id'       => (int) $n->id,
                    'situacao' => self::situacaoDaNfse((string) $n->status),
                    'numero'   => $n->numero,
                    'url'      => $temRotaShow ? route('nfse.show', $n->id, false) : null,
                ],
            ])
            ->all();
    }
}

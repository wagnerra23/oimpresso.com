<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * Mensalidade no boleto, em aberto, que ficou sem boleto e precisa de gente. Sinal da fonte
 * `resolver_boleto_mensalidade` da Forja. Vence de 30 dias atrás até `dias` à frente (padrão 10).
 *
 *  - `recusado`: o banco não aceitou (cobrança `erro`), com o motivo dele;
 *  - `sem_resposta`: pedido de antes de hoje que nem a consulta ao banco resolveu (`pending`);
 *  - `sem_boleto`: a rotina passou e nada saiu (cadastro do cliente ou conta do banco), só na empresa com
 *    boleto automático ligado.
 *
 * Cobrança viva, paga ou cancelada tira a fatura daqui: cancelar foi decisão de alguém.
 *
 * Só leitura, só a empresa pedida, tabela ausente = vazio.
 */
final class MensalidadeSemBoletoSinal implements SinaisDoModulo
{
    public const SINAL = 'mensalidade_sem_boleto';

    private const NAO_SAIU = ['erro', 'pending'];

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! $this->temTabelas()) {
            return [];
        }
        $faturas = DB::table('rb_invoices as i')
            ->join('rb_subscriptions as s', fn ($j) => $j->on('s.id', '=', 'i.subscription_id')->where('s.business_id', '=', $businessId))
            ->where('i.business_id', $businessId)->whereNull('i.deleted_at')
            ->whereIn('i.status', ['open', 'overdue'])
            ->whereBetween('i.vencimento', [$hoje->subDays(30)->toDateString(), $hoje->addDays(max(1, (int) ($parametros['dias'] ?? 10)))->toDateString()])
            ->where('s.status', 'active')->whereNull('s.deleted_at')->where('s.payment_method', 'boleto')
            ->orderBy('i.id')
            ->get(['i.id', 'i.subscription_id', 'i.contact_id', 'i.numero_documento', 'i.valor', 'i.vencimento', 'i.created_at']);
        // SUPERADMIN: rotina sem sessão; a empresa pedida filtra as duas leituras de cobrança desta classe.
        $cobrancas = Cobranca::withoutGlobalScopes()->toBase()->where('business_id', $businessId)->where('origem_type', 'invoice')
            ->whereIn('origem_id', $faturas->pluck('id')->all())->orderBy('id')
            ->get(['origem_id', 'tipo', 'status', 'payload_gateway', 'created_at'])->groupBy('origem_id');
        $automatico = (bool) config('recurringbilling.boleto_da_fatura', false)
            && in_array($businessId, array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', [])), true);

        $fatos = [];
        foreach ($faturas as $f) {
            $dela = $cobrancas->get($f->id, collect());
            if ($dela->contains(fn ($c) => $c->tipo !== 'boleto' || ! in_array($c->status, self::NAO_SAIU, true))) {
                continue;
            }
            $ultima = $dela->last();
            $situacao = match (true) {
                $ultima === null => $automatico && (string) $f->created_at < $hoje->startOfDay()->toDateTimeString() ? 'sem_boleto' : null,
                $ultima->status === 'erro' => 'recusado',
                default => (string) $ultima->created_at < $hoje->startOfDay()->toDateTimeString() ? 'sem_resposta' : null,
            };
            if ($situacao === null) {
                continue;
            }
            $recusa = json_decode((string) ($ultima->payload_gateway ?? ''), true)['recusa'] ?? [];
            $fatos[] = [
                'referencia' => 'fatura:'.$f->id,
                'dados' => [
                    'fatura_id' => (int) $f->id, 'subscription_id' => (int) $f->subscription_id, 'contact_id' => (int) $f->contact_id,
                    'numero' => (string) $f->numero_documento, 'valor' => round((float) $f->valor, 2),
                    'vencimento' => substr((string) $f->vencimento, 0, 10), 'situacao' => $situacao,
                    'motivo' => is_string($recusa['motivo'] ?? null) ? $recusa['motivo'] : null,
                    'tentativas' => $dela->count(),
                ],
            ];
        }

        return $fatos;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        if ($businessId <= 0 || ! str_starts_with($referencia, 'fatura:') || ! $this->temTabelas()) {
            return null;
        }
        $id = (int) substr($referencia, 7);
        $status = DB::table('rb_invoices')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->value('status');

        return $status === null ? null : [
            'status' => (string) $status,
            // SUPERADMIN: idem.
            'tem_boleto' => Cobranca::withoutGlobalScopes()->toBase()->where('business_id', $businessId)->where('origem_type', 'invoice')
                ->where('origem_id', $id)->whereIn('status', ['emitida', 'vencida', 'paga'])->exists(),
        ];
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('rb_invoices') && Schema::hasTable('rb_subscriptions') && Schema::hasTable('cobrancas');
    }
}

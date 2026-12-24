<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\RecurringBilling\Events\FaturaVencimentoMudou;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;

/**
 * US-RB-072 — a fatura que já existe: mudar o vencimento, contar multa e juros, criar uma avulsa (multa de fidelidade,
 * parcela de acordo). Tudo em centavos. Tier 0: a fatura é buscada pela empresa recebida.
 */
final class FaturaEmAberto
{
    public function __construct(private readonly FuncoesDaMensalidade $funcoes) {}

    /** Muda só esta fatura; o contrato segue no dia dele. */
    public function mudarVencimento(int $businessId, int $faturaId, string $novo, ?int $usuario = null): Invoice
    {
        if (! $this->funcoes->ligada($businessId, 'adiar_fatura')) {
            throw new DomainException('Função desligada nesta empresa: mudar o vencimento de uma fatura.');
        }
        $data = Carbon::parse($novo)->startOfDay();
        if ($data->lt(Carbon::today())) {
            throw new DomainException('O novo vencimento não pode ser no passado.');
        }
        [$fatura, $mudou] = DB::transaction(function () use ($businessId, $faturaId, $data, $usuario): array {
            $f = Invoice::query()->where('business_id', $businessId)->lockForUpdate()->find($faturaId) ?? throw new DomainException('Fatura não encontrada.');
            if (! in_array($f->status, ['open', 'overdue'], true)) {
                throw new DomainException('Só fatura em aberto muda de vencimento.');
            }
            if ($this->temCobrancaViva($businessId, $f)) {
                throw new DomainException('Esta fatura já tem boleto ou Pix no banco com a data antiga. Cancele a cobrança e gere outra.');
            }
            $de = Carbon::parse($f->vencimento);
            if ($de->isSameDay($data)) {
                return [$f, false];
            }
            // A competência é do mês em que venceu: guardada, para o gerador não criar outra fatura do mesmo mês.
            $f->update(['vencimento' => $data->toDateString(), 'status' => 'open',
                'metadata' => (array) $f->metadata + ['vencimento_original' => $de->toDateString()]]);
            if ($f->subscription_id !== null) {
                SubscriptionEvent::create(['business_id' => $businessId, 'subscription_id' => $f->subscription_id, 'kind' => SubscriptionEvent::KIND_CHARGE,
                    'by_actor' => $usuario === null ? 'sistema' : (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'),
                    'body' => sprintf('Fatura %s: vencimento de %s para %s.', $f->numero_documento, $de->format('d/m/Y'), $data->format('d/m/Y')), 'occurred_at' => now()]);
            }

            return [$f, true];
        });
        if ($mudou) {
            event(new FaturaVencimentoMudou($businessId, (int) $fatura->id, $data->toDateString()));
        }

        return $fatura;
    }

    public function temCobrancaViva(int $businessId, Invoice $f): bool
    {
        return ($f->gateway && $f->gateway_ref)
            // SUPERADMIN: também no agendamento, sem sessão; a empresa recebida filtra.
            || Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->where('origem_type', 'invoice')->where('origem_id', $f->id)
                ->whereIn('status', ['pending', 'emitida', 'vencida'])->exists();
    }

    /**
     * Multa única mais juros por dia corrido, sobre o que falta pagar. Sem atraso, zero.
     *
     * @return array{dias: int, multa: int, juros: int, total: int}
     */
    public function encargos(int $businessId, Invoice $f, ?Carbon $em = null): array
    {
        $dias = max(0, (int) Carbon::parse($f->vencimento)->startOfDay()->diffInDays(($em ?? Carbon::today())->copy()->startOfDay(), false));
        if ($dias === 0 || ! $this->funcoes->ligada($businessId, 'encargos')) {
            return ['dias' => $dias, 'multa' => 0, 'juros' => 0, 'total' => 0];
        }
        $base = self::devido($f);
        $multa = (int) round($base * $this->funcoes->parametro($businessId, 'multa_percentual') / 100);
        $juros = (int) round($base * $this->funcoes->parametro($businessId, 'juros_ao_mes') / 100 * $dias / 30);

        return ['dias' => $dias, 'multa' => $multa, 'juros' => $juros, 'total' => $multa + $juros];
    }

    public static function devido(Invoice $f): int
    {
        return RetencaoDaFatura::aCobrarCentavos((string) $f->getRawOriginal('valor'), $f->getRawOriginal('metadata'));
    }

    /** Fatura fora do ciclo, ligada ao contrato. Vira conta a receber como as outras. */
    public function avulsa(int $businessId, Subscription $sub, string $numero, int $centavos, string $vencimento, string $tipo, string $descricao, array $extra = []): Invoice
    {
        return DB::transaction(function () use ($businessId, $sub, $numero, $centavos, $vencimento, $tipo, $descricao, $extra): Invoice {
            $f = Invoice::create(['business_id' => $businessId, 'subscription_id' => $sub->id, 'contact_id' => $sub->pagador_contact_id ?? $sub->contact_id,
                'numero_documento' => $numero, 'valor' => $centavos / 100, 'status' => 'open', 'vencimento' => $vencimento, 'conta_bancaria_id' => $sub->conta_bancaria_id,
                'metadata' => ['tipo' => $tipo, 'descricao' => $descricao, 'us' => 'US-RB-072'] + $extra]);
            app(TituloDaFatura::class)->lancar($f, $descricao);

            return $f;
        });
    }
}

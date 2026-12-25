<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DiaDoVencimento;

/**
 * US-RB-079 — o contrato que parou de cobrar porque a fatura do mês foi cancelada ou apagada: o número dela segue ocupado
 * e a geração não passa dali. Contrato de antes desta regra continua parado: aparece na lista e só volta quando alguém
 * manda, do próximo vencimento em diante. O que venceu parado é mostrado, e nunca gerado sozinho.
 */
final class ContratosParados
{
    /** Gravado em `metadata` quando alguém escolhe a próxima cobrança: dali em diante a fatura refeita ganha outro número. */
    public const LIBERADO = 'cobranca_liberada_em';

    /** Mais que isto numa empresa é carga errada, não lista para ler. */
    private const LIMITE = 500;

    /** @param  array<string, mixed>|null  $metadata */
    public static function liberar(?array $metadata): array
    {
        return [self::LIBERADO => now()->toDateString()] + (array) $metadata;
    }

    /** A fatura deste vencimento já existiu, foi cancelada ou apagada, e ninguém mandou o contrato voltar? */
    public function parado(Subscription $s, Carbon $vencimento): bool
    {
        if ($s->getAttribute('preco_proprio') || isset(((array) $s->getAttribute('metadata'))[self::LIBERADO]) || CicloDaAssinatura::dias($s) !== null) {
            return false;
        }

        // SUPERADMIN: roda no agendamento, sem sessão; a empresa do contrato filtra. Conta as apagadas: o número delas segue ocupado.
        return Invoice::withoutGlobalScopes()->where('business_id', $s->getAttribute('business_id'))
            ->where('numero_documento', sprintf('RB-%d-%s', $s->getKey(), $vencimento->format('Y-m')))
            ->where(fn ($q) => $q->where('status', 'canceled')->orWhereNotNull('deleted_at'))->exists();
    }

    /**
     * @return list<array{id: int, contact_id: int, desde: string, atrasados: list<string>, volta_em: string}>
     */
    public function lista(int $businessId, Carbon $hoje): array
    {
        // SUPERADMIN: o comando não tem sessão; a empresa pedida filtra a busca e o plano.
        return Subscription::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at')->where('status', 'active')
            ->whereDate('next_due_date', '<=', $hoje->toDateString())->with(['plan' => fn ($q) => $q->withoutGlobalScopes()->where('business_id', $businessId)])
            ->orderBy('id')->limit(self::LIMITE)->get()
            ->filter(fn (Subscription $s) => $this->parado($s, Carbon::parse($s->next_due_date)))
            ->map(fn (Subscription $s) => ['id' => (int) $s->id, 'contact_id' => (int) $s->contact_id, 'desde' => Carbon::parse($s->next_due_date)->toDateString()] + $this->contas($s, $hoje))
            ->values()->all();
    }

    /** Volta a cobrar do próximo vencimento em diante, no dia do cliente. */
    public function voltar(int $businessId, int $subId, ?int $usuario = null, ?Carbon $hoje = null): string
    {
        $hoje ??= Carbon::today();

        return DB::transaction(function () use ($businessId, $subId, $usuario, $hoje): string {
            $s = Subscription::query()->where('business_id', $businessId)->with('plan')->lockForUpdate()->find($subId) ?? throw new DomainException('Contrato não encontrado.');
            if ($s->status !== 'active' || $s->next_due_date === null || $s->next_due_date->gt($hoje) || ! $this->parado($s, Carbon::parse($s->next_due_date))) {
                throw new DomainException('Este contrato não está parado.');
            }
            $c = $this->contas($s, $hoje);
            $s->update(['next_due_date' => $c['volta_em'], 'metadata' => self::liberar((array) $s->metadata)]);
            $texto = 'Voltou a cobrar. Próxima cobrança em '.Carbon::parse($c['volta_em'])->format('d/m/Y').'.'.self::frase($c['atrasados']);
            SubscriptionEvent::create(['business_id' => $businessId, 'subscription_id' => $subId, 'kind' => SubscriptionEvent::KIND_STATUS,
                'by_actor' => $usuario === null ? 'sistema' : (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'), 'body' => $texto, 'occurred_at' => now()]);

            return $texto;
        });
    }

    /** @param  list<string>  $atrasados */
    private static function frase(array $atrasados): string
    {
        return $atrasados === [] ? '' : ' O que venceu parado não foi cobrado: '.implode(', ', array_map(fn (string $d) => Carbon::parse($d)->format('d/m/Y'), $atrasados)).'.';
    }

    /** @return array{atrasados: list<string>, volta_em: string} */
    private function contas(Subscription $s, Carbon $hoje): array
    {
        $venceu = Carbon::parse($s->next_due_date)->startOfDay();
        $meses = CicloDaAssinatura::meses(CicloDaAssinatura::de($s));
        $dia = DiaDoVencimento::de($s);
        for ($atrasados = [], $n = 1, $d = $venceu; $d->lt($hoje->copy()->startOfDay()); $n++) {
            $atrasados[] = $d->toDateString();
            $d = CicloDaAssinatura::avancar($venceu, $meses * $n, $dia);
        }

        return ['atrasados' => $atrasados, 'volta_em' => $d->toDateString()];
    }
}

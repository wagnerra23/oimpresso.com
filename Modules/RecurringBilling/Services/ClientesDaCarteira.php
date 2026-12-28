<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-RB-077 — quem é cliente e desde quando. Conta por cliente, não por contrato. Teste grátis não é cliente: ele entra no
 * dia em que passa a pagar, e quem desiste no teste nunca entrou. Quem sai e volta tem dois períodos: o tempo fora fica
 * no passado como foi.
 */
final class ClientesDaCarteira
{
    /** Tempo fora de um contrato que foi cancelado e reaberto, guardado em `metadata`. */
    public const SAIDAS = 'saidas';

    /** @return list<array{contato: int, entrou: Carbon, saiu: Carbon|null, periodos: list<array{0: Carbon, 1: Carbon|null}>, contratos: list<Subscription>}> */
    public function lista(int $businessId): array
    {
        $lista = [];
        foreach (Subscription::query()->where('business_id', $businessId)->whereNotNull('start_date')->with('plan')->get()->groupBy('contact_id') as $contato => $dele) {
            [$pagos, $periodos] = [[], []];
            foreach ($dele as $s) {
                if (($p = self::periodos($s)) !== []) {
                    $pagos[] = $s;
                    array_push($periodos, ...$p);
                }
            }
            $periodos = self::juntar($periodos);
            if ($periodos !== []) {
                $lista[] = ['contato' => (int) $contato, 'entrou' => $periodos[0][0], 'saiu' => $periodos[count($periodos) - 1][1], 'periodos' => $periodos, 'contratos' => $pagos];
            }
        }

        return $lista;
    }

    /** Era cliente neste instante? */
    public static function estava(array $cliente, Carbon $quando): bool
    {
        foreach ($cliente['periodos'] as [$de, $ate]) {
            if ($de->lte($quando) && ($ate === null || $ate->gt($quando))) {
                return true;
            }
        }

        return false;
    }

    /** Meses em que foi cliente, sem contar o tempo fora. */
    public static function meses(array $cliente, Carbon $hoje): float
    {
        return array_sum(array_map(fn ($p) => max(0, $p[0]->diffInDays($p[1] ?? $hoje)), $cliente['periodos'])) / 30.4375;
    }

    /** O tempo fora que termina hoje, para o contrato que volta. */
    public static function guardarSaida(Subscription $s): array
    {
        $meta = (array) $s->metadata;
        if ($s->canceled_at !== null) {
            $meta[self::SAIDAS] = [...(array) ($meta[self::SAIDAS] ?? []), ['de' => $s->canceled_at->toDateTimeString(), 'ate' => now()->toDateTimeString(), 'motivo' => $s->churn_reason]
                + ($s->desistiuNoTeste() ? ['no_teste' => true] : [])];
        }

        return $meta;
    }

    /** @return list<array{0: Carbon, 1: Carbon|null}> */
    private static function periodos(Subscription $s): array
    {
        if ($s->status === 'trialing') {
            return [];
        }
        $de = collect([$s->start_date, $s->trial_ends_at])->filter()->map(fn ($d) => Carbon::parse($d)->startOfDay())->max();
        $r = [];
        foreach ((array) ($s->metadata[self::SAIDAS] ?? []) as $fora) {
            [$saiu, $voltou] = [Carbon::parse($fora['de']), Carbon::parse($fora['ate'])];
            if ($saiu->gt($de)) {
                $r[] = [$de, $saiu];
            }
            $de = $voltou->gt($de) ? $voltou : $de;
        }
        if ($s->status !== 'canceled') {
            $r[] = [$de, null];
        } elseif (! $s->desistiuNoTeste()) {
            $fim = Carbon::parse($s->canceled_at ?? $s->updated_at);
            $r[] = [$de, $fim->gt($de) ? $fim : $de->copy()];
        }

        return $r;
    }

    /**
     * Dois contratos ao mesmo tempo são um período só.
     *
     * @param  list<array{0: Carbon, 1: Carbon|null}>  $periodos
     * @return list<array{0: Carbon, 1: Carbon|null}>
     */
    private static function juntar(array $periodos): array
    {
        usort($periodos, fn ($a, $b) => $a[0] <=> $b[0]);
        $r = [];
        $atual = null;
        foreach ($periodos as [$de, $ate]) {
            if ($atual !== null && ($atual[1] === null || $de->lte($atual[1]))) {
                $atual[1] = $atual[1] === null || $ate === null ? null : ($ate->gt($atual[1]) ? $ate : $atual[1]);

                continue;
            }
            if ($atual !== null) {
                $r[] = $atual;
            }
            $atual = [$de, $ate];
        }

        return $atual === null ? [] : [...$r, $atual];
    }
}

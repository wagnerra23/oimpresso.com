<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-072 — o que acontece sozinho com os contratos, uma vez por dia e antes de gerar as faturas. Cada passo só roda
 * com a função dele ligada na empresa. Rodar de novo no mesmo dia não repete nada: cada passo olha a situação atual.
 */
final class RotinaDosContratos
{
    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly AcordoDeDivida $acordos,
        private readonly BloqueioPorAtraso $bloqueio,
        private readonly NumerosDosContratos $numeros,
    ) {}

    /** @return array<string, int> */
    public function rodar(int $businessId, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $f = $this->funcoes->todas($businessId);
        $r = ['testes_encerrados' => 0, 'renovados' => 0, 'encerrados' => 0, 'valores_aplicados' => 0, 'acordos_cumpridos' => 0,
            'acordos_quebrados' => 0, 'bloqueados' => 0, 'liberados' => 0, 'foto' => 0, 'erros' => 0];

        if ($f['teste_gratis']) {
            $r['testes_encerrados'] = $this->cada($r, $businessId, fn ($q) => $q->where('status', 'trialing')
                ->whereRaw('COALESCE(trial_ends_at, next_due_date) <= ?', [$hoje->toDateString()]), $this->encerrarTeste(...));
        }
        if ($f['vigencia']) {
            $r['valores_aplicados'] = $this->cada($r, $businessId, fn ($q) => $q->whereIn('status', ['active', 'trialing', 'paused'])
                ->whereNotNull('metadata->valores_futuros'), $this->aplicarValor(...));
            $r['encerrados'] = $this->cada($r, $businessId, fn ($q) => $q->where('status', '!=', 'canceled')->where(fn ($w) => $w
                ->whereDate('cancelar_em', '<=', $hoje->toDateString())
                ->orWhere(fn ($x) => $x->where('renovacao', 'encerra')->whereDate('vigencia_fim', '<=', $hoje->toDateString()))), $this->encerrar(...));
            $r['renovados'] = $this->cada($r, $businessId, fn ($q) => $q->where('status', '!=', 'canceled')->where('renovacao', 'automatica')
                ->whereDate('vigencia_fim', '<=', $hoje->toDateString()), fn (Subscription $s) => $this->renovar($s, $hoje));
        }
        foreach ([['acordo', fn () => $this->acordos->acompanhar($businessId, $hoje), ['cumpridos' => 'acordos_cumpridos', 'quebrados' => 'acordos_quebrados']],
            ['bloqueio', fn () => $this->bloqueio->rodar($businessId, $hoje), ['bloqueados' => 'bloqueados', 'liberados' => 'liberados']]] as [$funcao, $fazer, $nomes]) {
            if (! $f[$funcao]) {
                continue;
            }
            try {
                foreach ($fazer() as $k => $n) {
                    $r[$nomes[$k]] = $n;
                }
            } catch (\Throwable $e) {
                $r['erros']++;
                Log::error("rb.contratos: {$funcao} falhou", ['business_id' => $businessId, 'erro' => $e->getMessage()]);
            }
        }
        if ($f['foto_do_mes']) {
            $r['foto'] = $this->numeros->fotografar($businessId, $hoje->copy()->subMonthNoOverflow()->format('Y-m'));
        }

        return $r;
    }

    /** Cada contrato na sua transação: um com erro não para os outros. */
    private function cada(array &$r, int $businessId, \Closure $filtro, \Closure $fazer): int
    {
        $feitos = 0;
        $consulta = fn () => $filtro(Subscription::query()->where('business_id', $businessId));
        foreach ($consulta()->orderBy('id')->pluck('id') as $id) {
            try {
                $feitos += DB::transaction(fn (): int => ($s = $consulta()->with('plan')->lockForUpdate()->find($id)) !== null && $fazer($s) ? 1 : 0);
            } catch (\Throwable $e) {
                $r['erros']++;
                Log::error('rb.contratos: contrato falhou', ['business_id' => $businessId, 'subscription_id' => $id, 'erro' => $e->getMessage()]);
            }
        }

        return $feitos;
    }

    private function encerrarTeste(Subscription $s): bool
    {
        $fim = $s->trial_ends_at ?? $s->next_due_date;
        $s->update(['status' => 'active', 'next_due_date' => $s->next_due_date === null || $s->next_due_date->lt($fim) ? $fim->toDateString() : $s->next_due_date->toDateString()]);
        $this->registrar($s, 'O teste grátis acabou: o contrato passa a cobrar em '.$s->next_due_date->format('d/m/Y').'.');

        return true;
    }

    private function renovar(Subscription $s, Carbon $hoje): bool
    {
        $meses = max(1, (int) ($s->vigencia_meses ?? 12));
        $fim = $s->vigencia_fim->copy();
        $dia = $fim->day;
        for ($n = 1; $fim->lte($hoje); $n++) {
            $fim = CicloDaAssinatura::avancar($s->vigencia_fim, $meses * $n, $dia);
        }
        $s->update(['vigencia_fim' => $fim->toDateString()]);
        $this->registrar($s, 'Contrato renovado até '.$fim->format('d/m/Y').'.');

        return true;
    }

    private function encerrar(Subscription $s): bool
    {
        $marcado = $s->cancelar_em !== null;
        $s->update(['status' => 'canceled', 'canceled_at' => now(), 'churn_reason' => $s->churn_reason ?? 'outro']);
        $this->registrar($s, $marcado ? 'Cancelado no fim do período já cobrado, como estava marcado.' : 'O contrato chegou ao fim e não renova.');

        return true;
    }

    private function aplicarValor(Subscription $s): bool
    {
        $meta = (array) $s->metadata;
        $vale = array_filter((array) $meta['valores_futuros'], fn ($v) => $v['a_partir_de'] <= (string) $s->next_due_date?->toDateString());
        if ($vale === []) {
            return false;
        }
        $novo = end($vale);
        $meta['valores_futuros'] = array_values(array_filter((array) $meta['valores_futuros'], fn ($v) => $v['a_partir_de'] > $novo['a_partir_de']));
        if ($meta['valores_futuros'] === []) {
            unset($meta['valores_futuros']);
        }
        $antes = (string) ($meta['valor'] ?? $s->plan?->valor ?? '0');
        $meta['valor'] = number_format($novo['valor_centavos'] / 100, 2, '.', '');
        $s->update(['metadata' => $meta]);
        $this->registrar($s, sprintf('Valor combinado: de %s para %s, da próxima fatura.', ContratoDaMensalidade::reais((int) round((float) $antes * 100)),
            ContratoDaMensalidade::reais($novo['valor_centavos'])));

        return true;
    }

    private function registrar(Subscription $s, string $texto): void
    {
        SubscriptionEvent::create(['business_id' => $s->business_id, 'subscription_id' => $s->id, 'kind' => SubscriptionEvent::KIND_STATUS,
            'by_actor' => 'system:rb:contratos-do-dia', 'body' => $texto, 'occurred_at' => now()]);
    }
}

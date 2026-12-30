<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\ValorDaFatura;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/** Reajuste das mensalidades por percentual, com o valor de cada uma antes e depois. As faturas já emitidas não mudam (US-FIN-100). */
final class Reajuste extends Rotina
{
    public function chave(): string
    {
        return 'reajuste';
    }

    public function paraFazer(): array
    {
        return ['recurringbilling.subscriptions.manage'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'percentual', 'rotulo' => 'Percentual', 'tipo' => 'numero', 'obrigatorio' => true, 'dica' => 'O índice combinado no contrato, como o IPCA do período. Negativo reduz.'],
            ['nome' => 'assinaturas', 'rotulo' => 'Assinaturas', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->ativas($biz)
                ->map(fn (Subscription $s) => ['id' => (int) $s->id, 'texto' => $this->pessoa($s).' · '.self::reais($this->valor($s)).' · '.CicloDaAssinatura::de($s)])->values()->all()],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $linhas = $this->conta($biz, $d);
        $antes = array_sum(array_column($linhas, 'antes'));
        // Valor combinado que a fatura ainda não usa: o aumento real é maior (ou menor) que o percentual. Dizer antes do sim.
        $foraDoCombinado = [];
        foreach ($linhas as $l) {
            if (($cobra = app(ContratoDaMensalidade::class)->mensalidade($l['s'])) !== $l['antes']) {
                $foraDoCombinado[] = $this->pessoa($l['s']).': a fatura de hoje sai por '.self::reais($cobra).', o preço do plano.';
            }
            $em = ((array) $l['s']->metadata)['reajustada_em'] ?? null;
            if ($em !== null && Carbon::parse($em)->gt(now()->subYear())) {
                $foraDoCombinado[] = $this->pessoa($l['s']).': já teve reajuste em '.Carbon::parse($em)->format('d/m/Y').'. Este soma por cima.';
            }
        }
        $depois = array_sum(array_column($linhas, 'depois'));

        return $this->quadro(['Cliente', 'Hoje', 'Reajustado', 'Diferença'], array_map(fn (array $l) => [$this->pessoa($l['s']), self::reais($l['antes']), self::reais($l['depois']),
            self::reais($l['depois'] - $l['antes'])], $linhas), [['Soma de hoje', self::reais($antes)], ['Soma reajustada', self::reais($depois)]], ['Vale da próxima fatura em diante. O cliente não é avisado por aqui.', ...$foraDoCombinado]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $linhas = $this->conta($biz, $d);
        foreach ($linhas as $l) {
            $r = app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($biz, (int) $l['s']->id, ['valor' => $l['depois'] / 100]);
            if (! ($r['ok'] ?? false)) {
                throw new \DomainException('Não foi possível reajustar a assinatura de '.$this->pessoa($l['s']).'. Nada foi mudado. '.($r['error'] ?? ''));
            }
            $s = $l['s']->fresh();
            $s->update(['metadata' => ['reajustada_em' => now()->toDateString()] + (array) $s->metadata]);
        }

        return count($linhas).' assinatura(s) reajustada(s) em '.number_format((float) $d['percentual'], 2, ',', '.').'%.';
    }

    /** @return list<array{s: Subscription, antes: int, depois: int}> */
    private function conta(int $biz, array $d): array
    {
        $pct = (float) ($d['percentual'] ?? 0);
        if ($pct == 0.0 || $pct < -50 || $pct > 100) {
            throw new \DomainException('O percentual precisa ficar entre -50 e 100, diferente de zero.');
        }
        $ids = array_values(array_unique(array_map('intval', (array) ($d['assinaturas'] ?? []))));
        $escolhidas = $this->ativas($biz)->whereIn('id', $ids);
        if ($ids === [] || $escolhidas->count() !== count($ids)) {
            throw new \DomainException('Escolha as assinaturas da lista.');
        }

        return $escolhidas->map(fn (Subscription $s) => ['s' => $s, 'antes' => $v = $this->valor($s), 'depois' => (int) round($v * (100 + $pct) / 100)])->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, Subscription> */
    private function ativas(int $biz): \Illuminate\Support\Collection
    {
        return Subscription::query()->where('business_id', $biz)->whereIn('status', ['active', 'trialing', 'past_due', 'paused'])->with('plan')->orderBy('id')->limit(1000)->get()
            ->filter(fn (Subscription $s) => app(ValorDaFatura::class)->porLicenca($s) === null)->values(); // preço por licença se reajusta em Contratos
    }

    private function valor(Subscription $s): int
    {
        return self::centavos(((array) $s->metadata)['valor'] ?? $s->plan?->getAttribute('valor') ?? 0);
    }

    private function pessoa(Subscription $s): string
    {
        return (string) (DB::table('contacts')->where('business_id', $s->business_id)->where('id', $s->contact_id)->value('name') ?: 'Sem nome');
    }
}

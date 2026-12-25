<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\PlanoConta;
use Modules\Financeiro\Models\Titulo;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-RB-077 — quanto vale um cliente, quanto ele fica e quanto custa trazer outro. Conta por cliente, não por contrato.
 * Só lê. Sem dado para a conta, devolve nulo: não se mostra número inventado.
 */
final class CrescimentoDaCarteira
{
    public function __construct(private readonly NumerosDosContratos $numeros, private readonly ClientesDaCarteira $clientes) {}

    /** Mensalidade média de quem paga hoje e o tempo médio, em meses, de quem está e de quem já saiu. */
    public function medias(int $businessId, Carbon $hoje): array
    {
        $pagam = Subscription::query()->where('business_id', $businessId)->whereIn('status', ['active', 'past_due'])->with('plan')->get()
            ->groupBy('contact_id')->map(fn (Collection $g) => (int) $g->sum(fn (Subscription $s) => $this->numeros->porMes($s)))->filter();
        $gente = collect($this->clientes->lista($businessId));
        $meses = fn (Collection $g) => $g->isEmpty() ? null : round((float) $g->avg(fn ($c) => ClientesDaCarteira::meses($c, $hoje)), 1);

        return ['clientes' => $pagam->count(), 'por_cliente' => $pagam->isEmpty() ? null : (int) round($pagam->avg()),
            'meses_de_quem_esta' => $meses($gente->whereNull('saiu')), 'meses_de_quem_saiu' => $meses($gente->whereNotNull('saiu'))];
    }

    /**
     * Clientes por mês de entrada e quantos estavam no fim de cada mês seguinte, só meses fechados. Quem sai e volta conta
     * como fora nos meses em que esteve fora.
     *
     * @return list<array{mes: string, entraram: int, ficaram: list<int>}>
     */
    public function permanencia(int $businessId, Carbon $hoje, int $meses = 12): array
    {
        $ultimo = $hoje->copy()->startOfMonth()->subMonth();
        $saida = [];
        foreach (collect($this->clientes->lista($businessId))->groupBy(fn ($c) => $c['entrou']->format('Y-m'))->sortKeys() as $mes => $g) {
            $ficaram = [];
            for ($m = Carbon::createFromFormat('!Y-m', (string) $mes); $m->lte($ultimo) && count($ficaram) <= $meses; $m->addMonth()) {
                $fim = $m->copy()->endOfMonth();
                $ficaram[] = $g->filter(fn ($c) => ClientesDaCarteira::estava($c, $fim))->count();
            }
            $saida[] = ['mes' => (string) $mes, 'entraram' => $g->count(), 'ficaram' => $ficaram];
        }

        return array_slice($saida, -$meses);
    }

    /**
     * Custo de trazer um cliente: o gasto do período, informado ou somado de uma conta do plano, dividido pelos clientes
     * novos. E em quantos meses a mensalidade deles paga esse custo.
     */
    public function custoPorCliente(int $businessId, Carbon $de, Carbon $ate, ?int $gastoCentavos = null, ?int $contaId = null): array
    {
        if ($gastoCentavos === null && $contaId !== null) {
            if (! Schema::hasTable('fin_titulos') || ! PlanoConta::query()->where('business_id', $businessId)->where('id', $contaId)->exists()) {
                throw new DomainException('Conta não encontrada nesta empresa.');
            }
            $gastoCentavos = (int) round(100 * (float) Titulo::query()->where('business_id', $businessId)->where('tipo', 'pagar')->where('plano_conta_id', $contaId)
                ->where('status', '!=', 'cancelado')->whereBetween('competencia_mes', [$de->format('Y-m'), $ate->format('Y-m')])->sum('valor_total'));
        }
        $novos = collect($this->clientes->lista($businessId))->filter(fn ($c) => $c['entrou']->betweenIncluded($de->copy()->startOfDay(), $ate->copy()->endOfDay()));
        $porMes = $novos->isEmpty() ? 0 : (int) round($novos->avg(fn ($c) => array_sum(array_map(fn (Subscription $s) => $this->numeros->porMes($s), $c['contratos']))));
        $custo = ($gastoCentavos ?? 0) <= 0 || $novos->isEmpty() ? null : (int) round($gastoCentavos / $novos->count());

        return ['novos' => $novos->count(), 'gasto' => $gastoCentavos, 'custo' => $custo, 'por_mes' => $porMes, 'meses_para_pagar' => $custo === null || $porMes <= 0 ? null : round($custo / $porMes, 1)];
    }

    /** As contas de despesa da empresa, para escolher de onde vem o gasto. */
    public function contasDeGasto(int $businessId): array
    {
        return ! Schema::hasTable('fin_planos_conta') ? [] : PlanoConta::query()->where('business_id', $businessId)->where('ativo', true)->where('aceita_lancamento', true)
            ->whereIn('tipo', ['despesa', 'custo'])->orderBy('codigo')->limit(300)->get(['id', 'codigo', 'nome'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => $c->codigo.' '.$c->nome])->all();
    }
}

<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-077 — quanto cada contrato traz por mês. Uma conta só para o cartão da tela Assinaturas e para o painel da
 * plataforma: preço por licença, itens e descontos que valem em toda fatura, e o prazo trazido para um mês.
 */
final class ReceitaMensal
{
    /**
     * O que o contrato cobra a cada período, em centavos, na mesma chave da coleção recebida.
     *
     * @param  Collection<int, Subscription>  $contratos
     * @return Collection<int, int>
     */
    public static function porPeriodo(Collection $contratos): Collection
    {
        $lancados = $contratos->filter(fn (Subscription $s) => $s->getKey() !== null)->groupBy(fn (Subscription $s) => (int) $s->getAttribute('business_id'))
            ->map(fn (Collection $g, $biz) => Lancamento::permanentes((int) $biz, $g->map(fn (Subscription $s) => (int) $s->getKey())->values()->all()));

        return $contratos->map(function (Subscription $s) use ($lancados): int {
            return Lancamento::comPermanentes(self::base($s), $lancados[(int) $s->getAttribute('business_id')][$s->getKey()] ?? collect());
        })->toBase();
    }

    /**
     * O mesmo, trazido para um mês, em reais.
     *
     * @param  Collection<int, Subscription>  $contratos
     * @return Collection<int, float>
     */
    public static function porMes(Collection $contratos): Collection
    {
        $valor = self::porPeriodo($contratos);

        return $contratos->map(fn (Subscription $s, $k) => CicloDaAssinatura::porMes($s, $valor[$k] / 100))->toBase();
    }

    /**
     * Quanto a próxima fatura de cada contrato deve cobrar, em centavos: o valor que vale naquela data, com tudo o que está
     * lançado para ela. Nulo quando não sai fatura: pausado, cancelado, ou que acaba antes.
     *
     * @param  Collection<int, Subscription>  $contratos
     * @return array<int, int|null>
     */
    public static function proximaFatura(Collection $contratos): array
    {
        $ids = $contratos->filter(fn (Subscription $s) => $s->getKey() !== null)->groupBy(fn (Subscription $s) => (int) $s->getAttribute('business_id'));
        $lancados = ! FuncoesDaMensalidade::esquemaPronto() ? collect() : $ids->flatMap(fn (Collection $g, $biz) => Lancamento::withoutGlobalScopes()->where('business_id', (int) $biz) // SUPERADMIN: também no agendamento, sem sessão; a empresa filtra.
            ->whereIn('subscription_id', $g->map(fn (Subscription $s) => (int) $s->getKey())->all())->whereNull('encerrado_em')->where('aguarda_aprovacao', false)->orderBy('id')->get()
            ->filter(ValorDaFatura::sobra(...)))->groupBy('subscription_id');

        $quanto = [];
        foreach ($contratos as $k => $s) {
            $vence = $s->next_due_date;
            if ($vence === null || in_array($s->status, ['paused', 'canceled'], true) || ValorDaFatura::acaba($s, $vence)) {
                $quanto[$k] = null;

                continue;
            }
            $valor = self::valorEm($s, self::base($s), (array) (((array) $s->getAttribute('metadata'))['valores_futuros'] ?? []), $vence);
            $dela = ($lancados[$s->getKey()] ?? collect())->filter(fn (Lancamento $l) => $l->a_partir_de === null || $l->a_partir_de->lte($vence))->values();

            $quanto[$k] = ValorDaFatura::compor([], $valor, $valor, $dela)['total'];
        }

        return $quanto;
    }

    /** O valor já combinado para uma data vale da fatura daquele dia em diante; antes dela, o de hoje. */
    public static function valorEm(Subscription $s, int $hoje, array $futuros, Carbon $vencimento): int
    {
        $vale = array_filter($futuros, fn ($f) => $f['a_partir_de'] <= $vencimento->toDateString());
        $ultimo = end($vale);

        return $ultimo === false ? $hoje : (int) $ultimo['valor_centavos'] * (empty($ultimo['por_licenca']) ? 1 : max(1, (int) $s->getAttribute('licencas_contratadas')));
    }

    private static function base(Subscription $s): int
    {
        return app(ValorDaFatura::class)->porLicenca($s) ?? (int) round(100 * (float) (((array) $s->getAttribute('metadata'))['valor'] ?? $s->plan?->getAttribute('valor') ?? 0));
    }
}

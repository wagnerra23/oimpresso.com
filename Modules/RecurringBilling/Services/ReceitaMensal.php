<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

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
        $valores = app(ValorDaFatura::class);

        return $contratos->map(function (Subscription $s) use ($lancados, $valores): int {
            $base = $valores->porLicenca($s) ?? (int) round(100 * (float) (((array) $s->getAttribute('metadata'))['valor'] ?? $s->plan?->getAttribute('valor') ?? 0));

            return Lancamento::comPermanentes($base, $lancados[(int) $s->getAttribute('business_id')][$s->getKey()] ?? collect());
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
}

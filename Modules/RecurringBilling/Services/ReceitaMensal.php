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

        $regras = self::regras();

        return $contratos->map(function (Subscription $s) use ($lancados, $regras): int {
            return Lancamento::comPermanentes(self::base($s, $regras), $lancados[(int) $s->getAttribute('business_id')][$s->getKey()] ?? collect());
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

        $regras = self::regras();

        // Contrato que sai pelo preço do plano também sai no prazo do plano.
        return $contratos->map(fn (Subscription $s, $k) => self::peloPlano($s, $regras) && CicloDaAssinatura::dias($s) === null
            ? (float) ($valor[$k] / 100 / CicloDaAssinatura::meses(CicloDaAssinatura::daTela((string) $s->plan?->getAttribute('ciclo'))))
            : CicloDaAssinatura::porMes($s, $valor[$k] / 100))->toBase();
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

        $regras = self::regras();
        $quanto = [];
        foreach ($contratos as $k => $s) {
            $vence = $s->next_due_date;
            if ($vence === null || in_array($s->status, ['paused', 'canceled'], true) || ValorDaFatura::acaba($s, $vence)) {
                $quanto[$k] = null;

                continue;
            }
            $futuros = (array) (((array) $s->getAttribute('metadata'))['valores_futuros'] ?? []);
            // Quem troca o valor na data é a rotina diária, que só roda isso com `vigencia` ligada.
            $valor = self::valorEm($s, self::base($s, $regras), $futuros === [] || ! $regras($s, 'vigencia') ? [] : $futuros, $vence);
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

    /** O que o gerador cobra antes dos lançamentos: por licença, pelo contrato, ou pelo preço de hoje do plano. */
    private static function base(Subscription $s, \Closure $regras): int
    {
        $porLicenca = (int) $s->getAttribute('licencas_contratadas') > 0 ? app(ValorDaFatura::class)->porLicenca($s, $regras($s, 'licencas')) : null;

        return $porLicenca ?? (int) round(100 * (self::peloPlano($s, $regras) ? (float) $s->plan?->getAttribute('valor') : InvoiceGeneratorService::efetivo($s)[0]));
    }

    /** Contrato de antes, com valor ou prazo gravado diferente do plano, numa empresa que não ligou `valor_do_contrato`: vale o plano. */
    private static function peloPlano(Subscription $s, \Closure $regras): bool
    {
        if ($s->plan === null || $s->getAttribute('preco_proprio')) {
            return false;
        }
        $meta = (array) $s->getAttribute('metadata');
        $igual = (! is_numeric($meta['valor'] ?? null) || round((float) $meta['valor'], 2) === round((float) $s->plan->getAttribute('valor'), 2))
            && (! is_string($meta['ciclo'] ?? null) || CicloDaAssinatura::doPlano($meta['ciclo']) === CicloDaAssinatura::doPlano((string) $s->plan->getAttribute('ciclo')));

        return ! $igual && ! app(FuncoesDaMensalidade::class)->cobraPeloContrato($s, $regras($s, 'valor_do_contrato'));
    }

    /** Lê as funções de cada empresa uma vez só, e só quando algum contrato precisa. @return \Closure(Subscription, string): bool */
    private static function regras(): \Closure
    {
        $lidas = [];

        return function (Subscription $s, string $funcao) use (&$lidas): bool {
            $biz = (int) $s->getAttribute('business_id');

            return ($lidas[$biz] ??= app(FuncoesDaMensalidade::class)->todas($biz))[$funcao];
        };
    }

    /**
     * Fatura única: o que cada contrato da página tem junto. Principal: quantos vão na fatura dele e o total. Filial: vai na do principal.
     *
     * @param  Collection<int, Subscription>  $contratos
     * @param  array<int, int|null>  $proxima  o que `proximaFatura` devolveu
     * @return array<int, array{contratos: int, total: int}|array{principal: int}>  na chave da coleção; sem nada junto, não aparece
     */
    public static function faturaUnica(Collection $contratos, array $proxima): array
    {
        if (! FuncoesDaMensalidade::esquemaPronto() || $contratos->isEmpty()) {
            return [];
        }
        $comFilial = Subscription::query()->where('business_id', (int) $contratos->first()->getAttribute('business_id'))
            ->whereIn('contrato_principal_id', $contratos->map(fn (Subscription $s) => (int) $s->getKey())->all())->distinct()->pluck('contrato_principal_id')->all();
        $junto = [];
        $valores = app(ValorDaFatura::class);
        foreach ($contratos as $k => $s) {
            $principal = $s->getAttribute('contrato_principal_id');
            if ($proxima[$k] === null || $s->status !== 'active' || ($principal === null && ! in_array((int) $s->getKey(), $comFilial, false))) {
                continue;
            }
            $ciclo = (string) CicloDaAssinatura::doPlano(CicloDaAssinatura::de($s));
            if ($principal !== null) {
                if ($valores->vaiNaDoPrincipal($s, $ciclo)) {
                    $junto[$k] = ['principal' => (int) $principal];
                }
            } elseif (($filiais = $valores->contratosJuntos($s, $ciclo))->isNotEmpty()) {
                $junto[$k] = ['contratos' => $filiais->count() + 1, 'total' => $proxima[$k] + (int) array_sum(self::proximaFatura($filiais))];
            }
        }

        return $junto;
    }
}

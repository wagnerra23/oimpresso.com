<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-072 — de que a fatura é feita: a mensalidade mais o que foi lançado no contrato. Tudo em centavos inteiros.
 *
 * Ordem: mensalidade, o que soma (item, único), o desconto em % (sobre a mensalidade), o desconto em reais e, por
 * último, o crédito, que só abate até zerar e guarda o resto para a próxima. A fatura nunca fica negativa.
 *
 * Só lê. Quem gera a fatura chama `consumir()` na mesma transação; quem cancela, `devolver()`.
 */
final class ValorDaFatura
{
    public function __construct(private readonly FuncoesDaMensalidade $funcoes) {}

    /**
     * Mensalidade por licença: quantidade × preço da faixa. null = a empresa não usa, ou falta número ou preço.
     * `$ligada`: quem confere muitos contratos lê a função uma vez só.
     */
    public function porLicenca(Subscription $sub, ?bool $ligada = null): ?int
    {
        $biz = (int) $sub->getAttribute('business_id');
        $qtd = (int) $sub->getAttribute('licencas_contratadas');
        if ($qtd <= 0 || ! ($ligada ?? $this->funcoes->ligada($biz, 'licencas'))) {
            return null;
        }
        $preco = $sub->getAttribute('preco_por_licenca_centavos') ?? self::precoDaFaixa((array) ($sub->plan?->getAttribute('metadata')['faixas'] ?? []), $qtd);

        return $preco === null ? null : $qtd * (int) $preco;
    }

    /**
     * Faixa por volume: todas as licenças saem pelo preço da faixa em que a quantidade cai.
     * Ex.: até 3 → 100,00; até 10 → 80,00; acima → 60,00. Com 4 licenças, 4 × 80,00.
     *
     * @param  array<int, mixed>  $faixas  [{ate: int|null, preco_centavos: int}]
     */
    public static function precoDaFaixa(array $faixas, int $quantidade): ?int
    {
        usort($faixas, fn ($a, $b) => ($a['ate'] ?? PHP_INT_MAX) <=> ($b['ate'] ?? PHP_INT_MAX));
        foreach ($faixas as $f) {
            if ($quantidade <= (int) ($f['ate'] ?? PHP_INT_MAX) && is_int($f['preco_centavos'] ?? null)) {
                return $f['preco_centavos'];
            }
        }

        return null;
    }

    /**
     * @return array{total: int, linhas: list<array{id: int|null, tipo: string, descricao: string, centavos: int}>}
     */
    public function montar(Subscription $sub, int $mensalidade, string $descricao, Carbon $vencimento): array
    {
        $linhas = [['id' => null, 'tipo' => 'mensalidade', 'descricao' => $descricao, 'centavos' => $mensalidade]];
        $total = $mensalidade;

        return self::compor($linhas, $total, $mensalidade, $this->abertos($sub, $vencimento));
    }

    /**
     * Soma e abate os lançamentos que valem na fatura.
     *
     * @param  list<array{id: int|null, tipo: string, descricao: string, centavos: int}>  $linhas
     * @param  \Illuminate\Support\Collection<int, Lancamento>  $lancamentos
     * @return array{total: int, linhas: list<array{id: int|null, tipo: string, descricao: string, centavos: int}>}
     */
    public static function compor(array $linhas, int $total, int $mensalidade, \Illuminate\Support\Collection $lancamentos): array
    {
        foreach ($lancamentos->whereIn('tipo', ['item', 'unico']) as $l) {
            $total += $l->valor_centavos;
            $linhas[] = ['id' => $l->id, 'tipo' => $l->tipo, 'descricao' => $l->descricao, 'centavos' => $l->valor_centavos];
        }
        // Em % primeiro: a porcentagem é da mensalidade, não do que sobrou de outro desconto.
        foreach ($lancamentos->where('tipo', 'desconto')->sortBy(fn ($l) => $l->percentual === null ? 1 : 0) as $l) {
            $abate = $l->percentual !== null ? (int) round($mensalidade * (float) $l->percentual / 100) : $l->valor_centavos;
            $abate = min($abate, $total);
            $total -= $abate;
            $linhas[] = ['id' => $l->id, 'tipo' => 'desconto', 'descricao' => $l->descricao, 'centavos' => -$abate];
        }
        foreach ($lancamentos->where('tipo', 'credito') as $l) {
            $abate = min($l->valor_centavos - $l->consumido_centavos, $total);
            if ($abate > 0) {
                $total -= $abate;
                $linhas[] = ['id' => $l->id, 'tipo' => 'credito', 'descricao' => $l->descricao, 'centavos' => -$abate];
            }
        }

        return ['total' => $total, 'linhas' => $linhas];
    }

    /**
     * Fatura única: os contratos ligados a este (filiais, outros produtos) que vencem no mesmo dia e no mesmo prazo.
     *
     * @return \Illuminate\Support\Collection<int, Subscription>
     */
    public function contratosJuntos(Subscription $principal, string $ciclo): \Illuminate\Support\Collection
    {
        $biz = (int) $principal->getAttribute('business_id');
        if (! $this->funcoes->ligada($biz, 'fatura_unica') || $principal->getAttribute('contrato_principal_id') !== null) {
            return collect();
        }

        return Subscription::query()->where('business_id', $biz)->where('contrato_principal_id', $principal->getKey())->where('status', 'active')
            ->whereDate('next_due_date', Carbon::parse($principal->getAttribute('next_due_date'))->toDateString())->with('plan')->orderBy('id')->get()
            ->filter(fn (Subscription $s) => CicloDaAssinatura::doPlano(CicloDaAssinatura::de($s)) === $ciclo
                && ! self::acaba($s, Carbon::parse($principal->getAttribute('next_due_date'))))->toBase()->values();
    }

    /** O contrato acaba antes deste vencimento: cancelamento marcado, ou fim sem renovação. */
    public static function acaba(Subscription $s, Carbon $vencimento): bool
    {
        $fim = $s->getAttribute('cancelar_em') ?? ($s->getAttribute('renovacao') === 'encerra' ? $s->getAttribute('vigencia_fim') : null);

        return $fim !== null && $vencimento->toDateString() >= Carbon::parse($fim)->toDateString();
    }

    /** Este contrato vai na fatura do principal? Só se o principal está vivo e vence junto; senão ele fatura sozinho. */
    public function vaiNaDoPrincipal(Subscription $sub, string $ciclo): bool
    {
        $id = $sub->getAttribute('contrato_principal_id');
        if ($id === null || ! $this->funcoes->ligada((int) $sub->getAttribute('business_id'), 'fatura_unica')) {
            return false;
        }
        $p = Subscription::query()->where('business_id', $sub->getAttribute('business_id'))->where('status', 'active')->with('plan')->find($id);

        return $p !== null && CicloDaAssinatura::doPlano(CicloDaAssinatura::de($p)) === $ciclo
            && Carbon::parse($p->getAttribute('next_due_date'))->isSameDay($vence = Carbon::parse($sub->getAttribute('next_due_date'))) && ! self::acaba($p, $vence);
    }

    /** @param  list<array{id: int|null, tipo: string, descricao: string, centavos: int}>  $linhas */
    public function consumir(int $businessId, array $linhas): void
    {
        $this->mover($businessId, $linhas, 1);
    }

    /** A fatura foi cancelada: o que ela usou volta a valer para a próxima. */
    public function devolver(int $businessId, array $linhas): void
    {
        $this->mover($businessId, $linhas, -1);
    }

    private function mover(int $businessId, array $linhas, int $sentido): void
    {
        foreach ($linhas as $linha) {
            if (($linha['id'] ?? null) === null) {
                continue;
            }
            // SUPERADMIN: roda no agendamento, sem sessão; a empresa da fatura filtra.
            $l = Lancamento::withoutGlobalScopes()->where('business_id', $businessId)->whereKey((int) $linha['id'])->lockForUpdate()->first();
            if ($l === null) {
                continue;
            }
            $l->usadas = max(0, $l->usadas + $sentido);
            if ($l->tipo === 'credito') {
                $l->consumido_centavos = max(0, $l->consumido_centavos + $sentido * abs((int) $linha['centavos']));
            }
            $l->save();
        }
    }

    /** @return \Illuminate\Support\Collection<int, Lancamento> */
    public function abertos(Subscription $sub, Carbon $vencimento): \Illuminate\Support\Collection
    {
        if (! FuncoesDaMensalidade::esquemaPronto()) {
            return collect();
        }

        // SUPERADMIN: roda no agendamento, sem sessão; a empresa do contrato filtra.
        return Lancamento::withoutGlobalScopes()->where('business_id', $sub->getAttribute('business_id'))
            ->where('subscription_id', $sub->getKey())->whereNull('encerrado_em')->where('aguarda_aprovacao', false)
            ->where(fn ($q) => $q->whereNull('a_partir_de')->orWhereDate('a_partir_de', '<=', $vencimento->toDateString()))
            ->orderBy('id')->get()
            ->filter(self::sobra(...))->toBase()->values();
    }

    /** O lançamento ainda tem o que somar ou abater? */
    public static function sobra(Lancamento $l): bool
    {
        return $l->tipo === 'credito' ? $l->consumido_centavos < $l->valor_centavos : ($l->vezes === null || $l->usadas < $l->vezes);
    }
}

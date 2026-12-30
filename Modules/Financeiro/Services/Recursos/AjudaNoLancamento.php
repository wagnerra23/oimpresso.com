<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\User;
use Carbon\CarbonImmutable;
use Modules\Financeiro\Models\Titulo;

/** O que a empresa já lançou ajuda a lançar: categoria pelo histórico e aviso de conta repetida (US-FIN-099). */
final class AjudaNoLancamento
{
    private const HISTORICO = 30;

    public function __construct(private readonly ContasDaLoja $contas)
    {
    }

    /**
     * A categoria (e o plano de contas) mais usada com esta pessoa nos últimos lançamentos. Só sugere quando a mesma
     * aparece em mais da metade deles e ao menos duas vezes: com uma só, seria palpite.
     *
     * @return array{categoria_id: ?int, plano_conta_id: ?int, vezes: int, de: int}|null
     */
    public function categoria(int $businessId, string $tipo, string $pessoa, ?User $quem): ?array
    {
        $pessoa = trim($pessoa);
        if (mb_strlen($pessoa) < 3) {
            return null;
        }
        $ultimos = $this->contas->limitar(Titulo::query()->where('business_id', $businessId), $businessId, $quem)->where('tipo', $tipo)->where('status', '!=', 'cancelado')
            ->where('cliente_descricao', $pessoa)->where(fn ($q) => $q->whereNotNull('categoria_id')->orWhereNotNull('plano_conta_id'))
            ->orderByDesc('id')->limit(self::HISTORICO)->get(['categoria_id', 'plano_conta_id']);
        $campeao = $ultimos->groupBy(fn (Titulo $t) => $t->categoria_id.'|'.$t->plano_conta_id)->sortByDesc(fn ($g) => $g->count())->first();
        if ($campeao === null || $campeao->count() < 2 || $campeao->count() * 2 <= $ultimos->count()) {
            return null;
        }
        $t = $campeao->first();

        return ['categoria_id' => $t->categoria_id === null ? null : (int) $t->categoria_id,
            'plano_conta_id' => $t->plano_conta_id === null ? null : (int) $t->plano_conta_id, 'vezes' => $campeao->count(), 'de' => $ultimos->count()];
    }

    /**
     * A conta que parece ser a mesma: mesmo lado, mesma pessoa, mesmo valor e vencimento até 3 dias perto.
     *
     * @return array{id: int, numero: string, vencimento: string, status: string}|null
     */
    public function repetido(int $businessId, string $tipo, string $pessoa, float $valor, string $vencimento, ?User $quem): ?array
    {
        $pessoa = trim($pessoa);
        if ($pessoa === '' || $valor <= 0) {
            return null;
        }
        $dia = CarbonImmutable::parse($vencimento);
        $t = $this->contas->limitar(Titulo::query()->where('business_id', $businessId), $businessId, $quem)->where('tipo', $tipo)->where('status', '!=', 'cancelado')
            ->where('cliente_descricao', $pessoa)->whereRaw('ROUND(valor_total, 2) = ?', [number_format($valor, 2, '.', '')])
            ->whereBetween('vencimento', [$dia->subDays(3)->toDateString(), $dia->addDays(3)->toDateString()])->orderByDesc('id')->first();

        return $t === null ? null : ['id' => (int) $t->id, 'numero' => (string) $t->numero, 'vencimento' => $t->vencimento->toDateString(), 'status' => (string) $t->status];
    }
}

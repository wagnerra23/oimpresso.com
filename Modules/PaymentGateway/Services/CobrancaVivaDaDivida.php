<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * A mesma dívida aparece com até dois nomes: a venda e o título dela, ou a fatura da mensalidade e o
 * título dela. Cada tela só olhava a cobrança do próprio nome, e saíam dois boletos para um valor só.
 *
 * Responde qual cobrança pagável (`emitida`/`vencida`) já existe com o OUTRO nome. A do mesmo nome é
 * regra de cada tela. Parcelas da mesma venda não são a mesma dívida entre si, mas a cobrança da venda
 * inteira conflita com a de qualquer parcela, e vice-versa.
 *
 * Só lê. Tier 0 (ADR 0093): a empresa vem de quem chama e filtra as duas consultas.
 */
final class CobrancaVivaDaDivida
{
    private const PAGAVEL = ['emitida', 'vencida'];

    /** `fin_titulos.origem` => `cobrancas.origem_type` da dívida que gerou o título */
    private const DO_TITULO = ['venda' => 'sale', 'recurring' => 'invoice'];

    public function comOutroNome(int $businessId, ?string $origemType, ?int $origemId): ?Cobranca
    {
        if ($origemType === null || ! $origemId) {
            return null;
        }
        [$tipo, $ids] = $this->outroNome($businessId, $origemType, $origemId);
        if ($ids === []) {
            return null;
        }

        // SUPERADMIN: também roda em rotina sem sessão; o business_id de quem chama filtra.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereIn('status', self::PAGAVEL)
            ->where('origem_type', $tipo)
            ->whereIn('origem_id', $ids)
            ->orderByDesc('id')
            ->first();
    }

    /** @return array{0: string, 1: list<int>} */
    private function outroNome(int $businessId, string $origemType, int $origemId): array
    {
        $nada = ['', []];
        if (! in_array($origemType, ['fin_titulo', ...self::DO_TITULO], true) || ! Schema::hasTable('fin_titulos')) {
            return $nada;
        }
        // SUPERADMIN: idem; o business_id de quem chama filtra.
        $titulos = Titulo::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at');

        if ($origemType === 'fin_titulo') {
            $titulo = $titulos->find($origemId, ['id', 'origem', 'origem_id']);
            $tipo = self::DO_TITULO[(string) $titulo?->getAttribute('origem')] ?? null;
            $id = (int) ($titulo?->getAttribute('origem_id') ?? 0);

            return $tipo === null || $id <= 0 ? $nada : [$tipo, [$id]];
        }

        return ['fin_titulo', $titulos->where('origem', array_search($origemType, self::DO_TITULO, true))
            ->where('origem_id', $origemId)->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }
}

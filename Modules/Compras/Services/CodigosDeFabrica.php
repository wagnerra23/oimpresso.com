<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Contracts\Compras\CodigosDeFabrica as Contrato;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lê o código de fábrica no vínculo produto × fornecedor (`compras_produto_fornecedor`). Só lê.
 *
 * O código com `abre_grade` é da peça inteira, e não de um tamanho (UC-VLOJ-304): vale para todas as
 * variações do produto. Tier 0 (ADR 0093): todo caminho filtra pelo `business_id` do vínculo.
 */
final class CodigosDeFabrica implements Contrato
{
    public function variacoesComCodigo(int $businessId, string $parte): Builder
    {
        return $this->vinculos($businessId)
            ->where('m.codigo_fornecedor', 'like', '%'.addcslashes($parte, '%_\\').'%')
            ->select('v.id');
    }

    public function dasVariacoes(int $businessId, array $variationIds): array
    {
        if ($variationIds === []) {
            return [];
        }
        $codigos = [];
        $linhas = $this->vinculos($businessId)->whereIn('v.id', $variationIds)
            ->orderByDesc('m.updated_at')->orderByDesc('m.id')->get(['v.id', 'm.codigo_fornecedor']);
        foreach ($linhas as $linha) {
            $codigos[(int) $linha->id][] = (string) $linha->codigo_fornecedor;
        }

        // O mesmo código em dois fornecedores aparece uma vez só.
        return array_map(fn (array $lista): array => array_values(array_unique($lista)), $codigos);
    }

    private function vinculos(int $businessId): Builder
    {
        return DB::table('compras_produto_fornecedor as m')
            ->join('variations as dona', 'dona.id', '=', 'm.variation_id')
            ->join('variations as v', fn ($j) => $j->on('v.product_id', '=', 'dona.product_id')
                ->where(fn ($q) => $q->where('m.abre_grade', true)->orWhereColumn('v.id', 'dona.id')))
            ->where('m.business_id', $businessId)
            ->whereNull('v.deleted_at');
    }
}

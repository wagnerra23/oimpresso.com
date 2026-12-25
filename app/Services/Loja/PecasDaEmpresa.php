<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** As peças que uma tela da loja manda ({variation_id, quantidade, custo}), conferidas: existem, são da empresa e têm estoque. */
final class PecasDaEmpresa
{
    public const REGRAS = [
        'pecas' => ['required', 'array', 'min:1', 'max:2000'],
        'pecas.*.variation_id' => ['required', 'integer', 'distinct'],
        'pecas.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'],
        'pecas.*.custo' => ['required', 'numeric', 'between:0,9999999'],
    ];

    public const MENSAGENS = ['pecas.required' => 'Escolha ao menos uma peça.', 'pecas.*.variation_id.distinct' => 'A mesma peça aparece duas vezes: junte as quantidades.', 'pecas.*.quantidade.*' => 'Confira as quantidades.', 'pecas.*.custo.*' => 'Confira o custo das peças.'];

    /**
     * @param  list<array{variation_id: int|string, quantidade: float|int|string, custo: float|int|string}>  $pecas
     * @return list<array{product_id: int, variation_id: int, quantidade: float, custo: float}>
     */
    public function conferir(int $businessId, array $pecas): array
    {
        $produtos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->where('p.enable_stock', 1)->whereNull('v.deleted_at')->whereNull('p.deleted_at')
            ->whereIn('p.type', ['single', 'variable'])->whereIn('v.id', array_column($pecas, 'variation_id'))->pluck('v.product_id', 'v.id');
        if ($produtos->count() !== count($pecas)) {
            throw ValidationException::withMessages(['pecas' => 'Uma das peças não existe mais no cadastro ou não controla estoque.']);
        }

        return array_map(fn (array $p) => ['product_id' => (int) $produtos[(int) $p['variation_id']], 'variation_id' => (int) $p['variation_id'], 'quantidade' => (float) $p['quantidade'], 'custo' => round((float) $p['custo'], 4)], $pecas);
    }
}

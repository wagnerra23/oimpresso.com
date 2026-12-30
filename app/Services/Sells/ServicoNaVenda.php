<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Fiscal\NotaDaVenda;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que na venda é serviço, para a tela não oferecer NF-e de mercadoria nem mostrar "Pc(s)" em mão de obra.
 *
 * Quem separa é a regra das notas (`SeparacaoNotasDaVenda`, a natureza decidida pelo contador). O tipo do item no
 * cadastro (`products.tipo_item = servico`) completa quando o contador ainda não decidiu; se ele disse mercadoria, vale
 * o que ele disse. Só lê, e na dúvida é mercadoria: a tela fica como era.
 */
final class ServicoNaVenda
{
    /** Todos os itens da venda são serviço. */
    public function soServico(int $businessId, int $transactionId): bool
    {
        if (! class_exists(\Modules\NfeBrasil\Services\SeparacaoNotasDaVenda::class)) {
            return false;
        }
        try {
            $notas = app(\Modules\NfeBrasil\Services\SeparacaoNotasDaVenda::class)->separar($businessId, $transactionId);
        } catch (\RuntimeException) {
            return false; // venda sem item de valor ou com desconto maior que a parte: não há o que concluir
        }
        $mercadorias = $notas['mercadoria']['linhas'];
        $servicos = $this->produtos($businessId, array_column($mercadorias, 'product_id'));
        // Peça sem cadastro da OS não tem produto: segue mercadoria.
        $restam = array_filter($mercadorias, fn (array $l): bool => ! isset($servicos[(int) ($l['product_id'] ?? 0)]));

        return $restam === [] && ($mercadorias !== [] || $notas['servico']['linhas'] !== []);
    }

    /** A venda já tem nota emitida (qualquer módulo fiscal): a tela diz isso em vez de oferecer outra. */
    public function temNota(int $businessId, int $transactionId): bool
    {
        foreach (app()->tagged(NotaDaVenda::TAG) as $fonte) {
            if ($fonte instanceof NotaDaVenda && $fonte->temNotaValida($businessId, $transactionId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Dos produtos informados, os que são serviço.
     *
     * @param  array<int|null>  $productIds
     * @return array<int, true>
     */
    public function produtos(int $businessId, array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return [];
        }
        $naturezas = ! Schema::hasTable('nfe_naturezas_produto') ? collect()
            : DB::table('nfe_naturezas_produto')->where('business_id', $businessId)->whereIn('product_id', $ids)->pluck('natureza', 'product_id');
        $noCadastro = ! Schema::hasColumn('products', 'tipo_item') ? []
            : DB::table('products')->where('business_id', $businessId)->whereIn('id', $ids)->where('tipo_item', 'servico')->pluck('id', 'id')->all();
        $servicos = [];
        foreach ($ids as $id) {
            $natureza = $naturezas[$id] ?? null;
            if ($natureza === 'servico' || ($natureza !== 'mercadoria' && isset($noCadastro[$id]))) {
                $servicos[$id] = true;
            }
        }

        return $servicos;
    }
}

<?php

declare(strict_types=1);

namespace App\Contracts\Compras;

use Illuminate\Database\Query\Builder;

/**
 * Código de fábrica do produto (UC-V454): o código do item no fornecedor, que a entrada por XML e a
 * importação do sistema antigo guardam por empresa. Visto pelo núcleo, que não importa de módulo.
 *
 * Quem implementa é `Modules\Compras\Services\CodigosDeFabrica`. Sem o módulo, a interface não está
 * ligada: quem consome confere `app()->bound(CodigosDeFabrica::class)` e segue sem o código.
 */
interface CodigosDeFabrica
{
    /** Subconsulta com o id das variações desta empresa que têm um código com este pedaço. */
    public function variacoesComCodigo(int $businessId, string $parte): Builder;

    /**
     * Os códigos de cada variação, do mais recente para o mais antigo. Variação sem código não aparece.
     *
     * @param  list<int>  $variationIds
     * @return array<int, list<string>>
     */
    public function dasVariacoes(int $businessId, array $variationIds): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

/**
 * As OS de produção que usam um material, vistas pelo Compras (UC-CMP-15: da compra recebida à OS que
 * espera por ela). O caminho inverso já existe: a Ficha da OS diz qual compra está a caminho.
 *
 * O Compras não importa da Produção. Quem implementa é `Modules\Producao\Services\OrdensDoMaterialService`,
 * ligado pelo ProducaoServiceProvider. Sem o módulo a interface não está ligada: quem consome confere
 * `app()->bound(OrdensDoMaterial::class)` e não mostra o bloco. Só leitura; o pacote e a permissão de
 * abrir a OS são conferidos por quem consome.
 */
interface OrdensDoMaterial
{
    /**
     * OS abertas (aguardando material, na fila ou em execução) do local cuja receita pede algum dos
     * materiais e que ainda não baixaram esse material. As que aguardam material vêm primeiro, depois
     * as de prazo mais perto. Tier 0: só da empresa `$businessId`.
     *
     * @param  list<int>  $variationIds
     * @return list<array{id:int, numero:string, produto:?string, cliente:?string, situacao:string, situacao_nome:string}>
     */
    public function abertas(int $businessId, int $locationId, array $variationIds): array;
}

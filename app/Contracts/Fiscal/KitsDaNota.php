<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

/**
 * O kit (`products.type = combo`) na nota: só o kit ou as peças dele (R-NFE-052), visto pelo caixa
 * (`IcmsStDaVenda`) e pelo cadastro do produto (UC-PEDIT-44).
 *
 * O núcleo (`app/`) não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest).
 * Quem implementa é `Modules\NfeBrasil\Services\Venda\KitsDaNotaNfeBrasil`, ligado pelo
 * NfeBrasilServiceProvider. Sem o módulo a interface não está ligada: quem consome confere
 * `app()->bound(KitsDaNota::class)`. Só leitura; Tier 0: só o `$businessId` recebido.
 */
interface KitsDaNota
{
    /** Como os kits da empresa saem, sem escolha no cadastro do kit: 'kit' ou 'pecas'. */
    public function daEmpresa(int $businessId): string;

    /**
     * Destes kits, os que saem em peças pela escolha de hoje (cadastro do kit; sem ela, a empresa).
     *
     * @param  list<int>  $productIds
     * @return list<int>
     */
    public function emPecas(int $businessId, array $productIds): array;

    /**
     * As peças com o valor da linha do kit repartido, soma exata em centavos. Null = o kit sai inteiro.
     *
     * @param  array<string,mixed>  $kit  com `quantidade` e `valor_unitario`
     * @param  list<array<string,mixed>>  $pecas  com `quantidade` e `valor_unitario`
     * @return list<array<string,mixed>>|null
     */
    public function repartir(array $kit, array $pecas): ?array;
}

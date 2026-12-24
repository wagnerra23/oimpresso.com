<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\User;

/**
 * Itens da loja no menu Vendas. Cada um só aparece com a chave da empresa ligada e a permissão que a própria tela pede:
 * item no menu nunca leva a 403 ou 404.
 */
final class MenuDaLoja
{
    /** nome, endereço, chaves (basta uma ligada) e permissões (basta uma) */
    private const ITENS = [
        ['nome' => 'Leve e pague e cupons', 'url' => '/descontos/loja', 'chaves' => ['leve_pague', 'cupom'], 'permissoes' => ['discount.view', 'discount.manage']],
        ['nome' => 'Troca de presente', 'url' => '/vendas/troca-de-presente', 'chaves' => ['cupom_de_presente'], 'permissoes' => ['access_sell_return', 'access_own_sell_return']],
        ['nome' => 'Vale-presente', 'url' => '/loja/vales-presente', 'chaves' => ['vale_presente'], 'permissoes' => ['sell.create']],
        ['nome' => 'Metas do mês', 'url' => '/loja/metas', 'chaves' => ['metas_da_loja'], 'permissoes' => ['sell.create', 'essentials.access_sales_target']],
        ['nome' => 'Lista da vez', 'url' => '/loja/lista-da-vez', 'chaves' => ['lista_da_vez'], 'permissoes' => ['sell.create']],
    ];

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** @return list<array{nome: string, url: string}> */
    public function itens(?User $user): array
    {
        if ($user === null || empty($user->business_id)) {
            return [];
        }
        $ligadas = array_filter($this->regras->todas((int) $user->business_id));
        $saida = [];
        foreach (self::ITENS as $item) {
            if (array_intersect_key(array_flip($item['chaves']), $ligadas) !== [] && $user->canAny($item['permissoes'])) {
                $saida[] = ['nome' => $item['nome'], 'url' => $item['url']];
            }
        }

        return $saida;
    }
}

<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

use App\Exceptions\ProducaoJaComecou;

/**
 * Contrato do núcleo para a edição de uma venda que já tem OS (US-SELL-081 · UC-V467). A OS guarda uma cópia das
 * medidas do item; sem isto, mudar a medida na venda deixava a produção fazendo a peça antiga.
 *
 *  - item mudado, OS não começada: a cópia da OS acompanha;
 *  - item tirado, OS não começada: a OS é cancelada;
 *  - item novo numa venda que já tem OS: nasce a OS dele;
 *  - item mudado ou tirado com a OS já começada: recusa, e a venda não é gravada.
 *
 * Só olha o que ESTA gravação mudou: venda e OS que já não batiam antes não impedem salvar uma observação. Tier 0:
 * `businessId` vem do chamador. Sem a Produção vale {@see Nulo\SemOrdensDaVendaEditada}.
 */
interface OrdensDaVendaEditada
{
    /**
     * Os itens como estão, para comparar depois de gravar. Vazio quando a venda não tem OS.
     *
     * @return array<int, array<string, mixed>> id da linha => o que se fabrica
     */
    public function retrato(int $businessId, int $transactionId): array;

    /**
     * Depois de gravar linhas e medidas, na mesma transação.
     *
     * @param  array<int, array<string, mixed>>  $antes  de `retrato`, lido antes de gravar
     *
     * @throws ProducaoJaComecou
     */
    public function acompanhar(int $businessId, int $transactionId, array $antes, ?int $userId): void;
}

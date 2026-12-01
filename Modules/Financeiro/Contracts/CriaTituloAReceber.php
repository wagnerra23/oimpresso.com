<?php

declare(strict_types=1);

namespace Modules\Financeiro\Contracts;

use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\Titulo;

/**
 * Porta pública do Financeiro para outro módulo lançar conta a receber (US-FIN-085).
 *
 * Quem chama não escreve em `fin_titulos`: pede o título por aqui. Garantias:
 *  - idempotência por origem: a mesma (empresa, origem_tipo, origem_id, parcela) devolve o
 *    título que já existe, nunca um segundo;
 *  - Tier 0: tudo no `business_id` do pedido; contato de outra empresa é recusado;
 *  - `TituloCriado` sai uma vez, depois do commit, só quando o título nasce.
 *
 * Implementação: Modules\Financeiro\Services\LancamentoDeTitulo (bind no FinanceiroServiceProvider).
 */
interface CriaTituloAReceber
{
    /**
     * Cria (ou devolve o já existente da mesma origem) o título a receber.
     * `$titulo->wasRecentlyCreated` diz qual dos dois aconteceu.
     *
     * @throws \DomainException quando o contato não é da empresa ou a empresa não tem usuário
     */
    public function criarAReceber(NovoTituloAReceber $pedido): Titulo;

    /** O título daquela origem na empresa, ou null. Nunca olha outra empresa. */
    public function tituloDaOrigem(int $businessId, string $origemTipo, int $origemId, ?int $parcelaNumero = null): ?Titulo;
}

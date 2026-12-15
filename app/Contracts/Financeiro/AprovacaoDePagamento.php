<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Aprovação de pagamento de título a pagar, pela regra do Financeiro (dono da regra).
 *
 * O que este contrato garante:
 *  - APROVAR NÃO PAGA: só grava `aprovacao_status`/`aprovado_by`/`aprovado_at`/`aprovacao_motivo`.
 *    Nunca baixa título, nunca muda valor, vencimento ou status, nunca fala com banco.
 *  - Só título com `aprovacao_status` = pendente se aprova; o usuário tem de ser da empresa e ter
 *    `financeiro.titulo.aprovar` (ou `superadmin`).
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador e entra em toda consulta (Tier 0, ADR 0093).
 *
 * O núcleo depende deste contrato; o Financeiro implementa e registra no provider dele. Sem o
 * Financeiro, vale {@see Nulo\SemAprovacaoDePagamento}: nada pendente, nada se aprova.
 *
 * @phpstan-type TituloAAprovar array{
 *     titulo_id: int,
 *     numero: string,
 *     contato_id: int|null,
 *     contato_descricao: string,
 *     valor_aberto: float,
 *     vencimento: string,
 *     status: string,
 *     aprovacao_status: string|null
 * }
 */
interface AprovacaoDePagamento
{
    /**
     * Títulos a pagar abertos ou parciais esperando aprovação, do vencimento mais próximo ao mais longe.
     *
     * @return list<TituloAAprovar>
     */
    public function pendentes(int $businessId, int $limite): array;

    /**
     * Um título a pagar da empresa, na situação de agora (pendente ou não). Null = não existe na
     * empresa, foi apagado ou não é a pagar.
     *
     * @return TituloAAprovar|null
     */
    public function titulo(int $businessId, int $tituloId): ?array;

    /**
     * Aprova o título pendente em nome do usuário. `encontrado` = false quando o título não é da empresa.
     *
     * @return array{aprovado: bool, motivo: string|null, encontrado: bool}
     */
    public function aprovar(int $businessId, int $tituloId, int $userId): array;
}

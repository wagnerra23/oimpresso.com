<?php

declare(strict_types=1);

namespace Modules\Financeiro\Contracts;

/**
 * Porta do Financeiro para outro módulo saber em que meses um cliente já tem conta a receber trazida do sistema
 * antigo (Delphi WR Comercial, `metadata.legacy_source = wr-comercial-delphi`, importador
 * `scripts/legacy-migration/import-financeiro.py`).
 *
 * Existe para a Jana nunca propor cobrar duas vezes o mesmo mês (decisão [W] 2026-12-18): o histórico do Delphi entra
 * no Financeiro até dezembro/2026, inclusive os títulos em aberto, e a assinatura nova de quem veio de lá começa
 * depois do último mês já lançado.
 *
 * Garantias: só lê; só a empresa pedida (Tier 0, ADR 0093); título cancelado ou excluído não conta.
 *
 * Implementação: Modules\Financeiro\Services\Legado\MesesDoLegadoDoCliente (bind no FinanceiroServiceProvider).
 */
interface MesesCobradosNoLegado
{
    /**
     * Os meses (`AAAA-MM`, em ordem) de `$desdeMes` em diante em que o cliente tem conta a receber do sistema antigo.
     *
     * @return list<string>
     */
    public function meses(int $businessId, int $clienteId, string $desdeMes): array;
}

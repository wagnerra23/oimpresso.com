<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Quantos dias antes do vencimento a régua de cobrança da empresa manda o primeiro lembrete.
 *
 * Quem gera a fatura recorrente pergunta: o lembrete lê o título a receber, e a fatura do ciclo só
 * vira título quando é gerada. Gerada no próprio vencimento, o aviso de D-3 não teria o que avisar.
 *
 * 0 = régua desligada, ou sem etapa antes do vencimento: a fatura sai no próprio dia, como sempre.
 * Tier 0 (ADR 0093): `businessId` vem do chamador.
 */
interface AntecedenciaDoLembrete
{
    public function antecedencia(int $businessId): int;
}

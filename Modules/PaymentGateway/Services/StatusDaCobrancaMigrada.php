<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

/**
 * Status de uma cobrança que veio de fora do gateway (migração do legado), traduzido para o enum
 * da coluna `cobrancas.status`.
 *
 * Existe porque o backfill WR2 de 2026-06-08 gravava `'aguardando'`, que não existe no enum. O MySQL
 * de produção roda sem modo estrito (`sql_mode = NO_ENGINE_SUBSTITUTION`) e troca valor fora do enum
 * por string vazia sem erro: 2.018 cobranças ficaram com status `''` e sumiram das abas
 * "Em aberto/Pagas/Vencidas" da tela de Cobrança. Toda tradução de status de origem passa por aqui
 * e só devolve valor do enum.
 */
final class StatusDaCobrancaMigrada
{
    /** Valores aceitos pela coluna `cobrancas.status`. */
    public const VALIDOS = ['pending', 'emitida', 'paga', 'vencida', 'cancelada', 'erro'];

    /**
     * Fatura da recorrência (`rb_invoices.status`: open|paid|overdue|canceled|refunded).
     * Boleto de fatura em aberto já foi registrado no banco, então é `emitida`.
     */
    public static function deFaturaRb(?string $statusFatura): string
    {
        return match ($statusFatura) {
            'paid' => 'paga',
            'overdue' => 'vencida',
            'canceled', 'refunded' => 'cancelada',
            default => 'emitida',
        };
    }

    /**
     * Situação do boleto no Firebird do Office Comercial (`situacao_boleto`).
     * Sem situação ou "em aberto" é boleto registrado e não pago, então é `emitida`.
     */
    public static function deBoletoFirebird(?string $situacao): string
    {
        $s = strtoupper(trim((string) $situacao));

        return match ($s) {
            'VENCIDO', 'EXPIRADO' => 'vencida',
            default => 'emitida',
        };
    }
}

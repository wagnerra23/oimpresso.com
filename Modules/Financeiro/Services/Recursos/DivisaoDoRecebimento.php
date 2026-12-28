<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

/** A parte do parceiro em cada cobrança (US-FIN-102). O banco que divide é o Asaas; nos outros o pedido segue sem divisão. */
final class DivisaoDoRecebimento
{
    /** @return array<string, mixed> o que vai junto do pedido ao banco; vazio com a função desligada */
    public static function meta(int $businessId): array
    {
        $recursos = app(RecursosDoFinanceiro::class);
        $r = $recursos->ligado($businessId, 'dividir_recebimento') ? $recursos->opcoes($businessId, 'dividir_recebimento') : [];

        return empty($r['carteira']) || empty($r['percentual']) ? [] : ['split' => [['walletId' => (string) $r['carteira'], 'percentualValue' => (float) $r['percentual']]]];
    }
}

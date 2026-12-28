<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;

/**
 * A forma de pagamento do núcleo (`transaction_payments.method`) no nome que o Financeiro grava em `meio_pagamento`.
 *
 * As formas livres (`custom_pay_N`) valem pelo nome que a empresa deu a elas; sem nome, a primeira é o Pix e a segunda o
 * boleto, o mesmo padrão da venda rápida e da nota fiscal. Antes, o Pix recebido na venda aparecia como "Outro".
 * Só muda o rótulo da baixa nova: valor, data e conta não passam por aqui, e a baixa já gravada fica como está.
 */
final class MeioDaFormaDePagamento
{
    private const DIRETAS = ['cash' => 'dinheiro', 'card' => 'cartao_credito', 'cheque' => 'cheque', 'bank_transfer' => 'transferencia', 'pix' => 'pix',
        RetencaoNfseTituloService::METODO => 'retencao'];

    private const NOME_PADRAO = ['custom_pay_1' => 'Pix', 'custom_pay_2' => 'Boleto'];

    public static function de(int $businessId, ?string $forma): string
    {
        $forma = (string) $forma;
        if (! str_starts_with($forma, 'custom_pay_')) {
            return self::DIRETAS[$forma] ?? 'outro';
        }
        $nomes = json_decode((string) DB::table('business')->where('id', $businessId)->value('custom_labels'), true);
        $nome = trim((string) ($nomes['payments'][$forma] ?? '')) ?: (self::NOME_PADRAO[$forma] ?? '');

        return match (1) {
            preg_match('/\bpix\b/iu', $nome) => 'pix',
            preg_match('/\bboleto/iu', $nome) => 'boleto',
            default => 'outro',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * UC-V471 · o número digitado na Venda V3: só para quem tem a permissão de incluir e editar o número, e nunca repetido na
 * empresa. Vazio, ou igual ao que a venda já tem, segue o de sempre. As outras telas não passam por aqui.
 *
 * Tier 0: procura o repetido só na empresa recebida.
 */
final class NumeroDaVendaV3
{
    public const PERMISSAO = 'edit_invoice_number';

    private const MAXIMO = 50;

    /** @param array<string, mixed> $input o pedido da tela */
    public function recusa(User $usuario, int $businessId, array $input, ?Transaction $antes = null): ?string
    {
        $numero = trim((string) ($input['invoice_no'] ?? ''));
        if (($input['origem_tela'] ?? null) !== IniciarPipelineVendaV3::ORIGEM || $numero === '' || $numero === (string) $antes?->invoice_no) {
            return null;
        }
        if (! $usuario->can(self::PERMISSAO)) {
            return 'Seu usuário não muda o número da venda. Deixe em branco para o sistema numerar.';
        }
        if (mb_strlen($numero) > self::MAXIMO) {
            return 'O número da venda tem no máximo '.self::MAXIMO.' caracteres.';
        }
        $repetido = DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')->where('invoice_no', $numero)
            ->when($antes !== null, fn ($q) => $q->where('id', '<>', $antes->id))->exists();

        return $repetido ? "Já existe uma venda com o número {$numero}." : null;
    }
}

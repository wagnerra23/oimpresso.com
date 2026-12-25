<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * O número do pedido de compra do cliente, digitado na venda e levado a cada item da NF-e (xPed). Grava
 * na coluna que a empresa escolheu na função "pedido"; com a função desligada, a venda não muda.
 */
final class PedidoDoCliente
{
    /** O leiaute da NF-e aceita 15 letras ou números no xPed. */
    public const TAMANHO = 15;

    public static function campo(int $businessId): ?string
    {
        return FuncoesDoFiscal::ligada($businessId, 'pedido') ? FuncoesDoFiscal::ajustes($businessId)['pedido_campo'] : null;
    }

    /** O que a tela da venda mostra; null = a empresa não usa e o campo não aparece. */
    public static function daVenda(object $venda): ?string
    {
        $campo = self::campo((int) $venda->business_id);

        return $campo === null ? null : mb_substr(trim((string) ($venda->{$campo} ?? '')), 0, self::TAMANHO);
    }

    /**
     * @param  array<string,mixed>  $input  o que a tela mandou
     * @return array<string,?string> a coluna e o valor a gravar; vazio quando não há o que mudar
     */
    public static function paraGravar(int $businessId, array $input): array
    {
        $valor = $input['pedido_do_cliente'] ?? null;
        if (! array_key_exists('pedido_do_cliente', $input) || is_array($valor) || ($campo = self::campo($businessId)) === null) {
            return [];
        }
        $texto = mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $valor))), 0, self::TAMANHO);

        return [$campo => $campo === 'ref_no' ? $texto : ($texto !== '' ? $texto : null)];
    }
}

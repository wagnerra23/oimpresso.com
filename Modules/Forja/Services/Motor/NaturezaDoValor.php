<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * O que o `rs_recuperado` de cada ação quer dizer: dinheiro que entrou ou valor estimado.
 *
 * Só é "recebido" o que a fonte confere em baixa de título ou fatura paga. O resto (negócio que andou
 * no funil, orçamento aprovado, venda lançada, prejuízo evitado) é "estimado": serve para ordenar e
 * comparar, nunca para dizer que entrou no caixa. Ação nova cai em estimado até provar o contrário.
 * A leitura é por ação, então vale também para os resultados já gravados, que não se reescrevem.
 */
final class NaturezaDoValor
{
    public const RECEBIDO = 'recebido';

    public const ESTIMADO = 'estimado';

    public const ACOES_RECEBIDO = [
        'cobrar_cliente',              // baixas dos títulos cobrados
        'lembrar_titulo_grande',       // baixas dos títulos lembrados
        'lembrar_antes_vencimento',    // baixas até o vencimento
        'resolver_boleto_mensalidade', // fatura com status pago
    ];

    /** Aceita `acao_tipo` ou `acao_chave` ("cobrar_cliente:31-60"). */
    public static function de(string $acao): string
    {
        return in_array(explode(':', $acao, 2)[0], self::ACOES_RECEBIDO, true) ? self::RECEBIDO : self::ESTIMADO;
    }
}

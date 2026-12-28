<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Inter;

use Modules\PaymentGateway\Models\Cobranca;

/**
 * Onde está o boleto do Inter por arquivo. Na carteira 112 quem dá o nosso número é o banco: a cobrança nasce
 * sem linha digitável e só pode ir ao cliente depois que o arquivo de retorno for lido.
 *
 * Fica em `cobrancas.payload_gateway.arquivo_situacao`.
 */
final class BoletoInterPorArquivo
{
    public const GATEWAY = 'inter_cnab';

    /** Esperando o próximo arquivo de envio. */
    public const A_ENVIAR = 'a_enviar';

    /** Já saiu num arquivo; falta o retorno do banco. */
    public const NO_ARQUIVO = 'no_arquivo';

    /** O banco confirmou: tem nosso número e linha digitável. */
    public const REGISTRADO = 'registrado';

    /** Cancelado antes de ir ao banco: não entra em arquivo nenhum. */
    public const NAO_ENVIAR = 'nao_enviar';

    /** Cancelado aqui; o pedido de baixa vai no próximo arquivo. */
    public const BAIXA_A_ENVIAR = 'baixa_a_enviar';

    public const BAIXA_NO_ARQUIVO = 'baixa_no_arquivo';

    /** O banco não aceitou o pedido de baixa: o boleto ainda pode ser pago lá. */
    public const BAIXA_RECUSADA = 'baixa_recusada';

    public static function situacao(object $cobranca): ?string
    {
        $payload = $cobranca instanceof Cobranca ? $cobranca->getAttribute('payload_gateway') : ($cobranca->payload_gateway ?? null);
        $payload = is_string($payload) ? json_decode($payload, true) : $payload;

        return is_array($payload) && isset($payload['arquivo_situacao']) ? (string) $payload['arquivo_situacao'] : null;
    }

    /** O banco ainda não devolveu a linha digitável: nada disto pode ir ao cliente. */
    public static function esperaOBanco(object $cobranca): bool
    {
        return in_array(self::situacao($cobranca), [self::A_ENVIAR, self::NO_ARQUIVO], true);
    }

    /**
     * Número de controle da empresa (25 posições): volta igual no retorno e acha a cobrança enquanto não há
     * nosso número. Traz a empresa no cálculo para duas empresas na mesma conta não coincidirem.
     */
    public static function controle(int $businessId, string $chave): string
    {
        return 'OI'.strtoupper(substr(sha1($businessId.'|'.$chave), 0, 23));
    }
}

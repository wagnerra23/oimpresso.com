<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Contracts;

use Modules\PaymentGateway\Models\Cobranca;

/**
 * Driver que sabe perguntar ao banco se um boleto pedido saiu, mesmo sem o código dele (a emissão ficou
 * sem resposta). Interface própria: quem não sabe perguntar não implementa, e aí ninguém reemite sozinho.
 */
interface LocalizaBoletoDriver
{
    /**
     * Boletos do banco que batem com a cobrança. Lista vazia só quando o banco listou tudo e ele não está;
     * na dúvida (falha, resposta incompleta) lança.
     *
     * `status` = emitida | vencida | paga | cancelada | erro (o banco não conseguiu emitir) | pending.
     *
     * @return list<array{codigo: string, status: string, valor_centavos: int, dados: array<string, ?string>, payload: array<string, mixed>}>
     */
    public function localizarBoleto(Cobranca $cobranca, object $cred): array;
}

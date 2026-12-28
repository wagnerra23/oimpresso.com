<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Webhook;

use Illuminate\Support\Facades\Route;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * O que a aba Webhook da tela de gateways mostra de cada credencial: o endereço
 * que o banco chama, quem o cadastra no banco e qual segredo a pessoa grava.
 *
 * O endereço sai das rotas `paymentgateway.webhooks.*` (não é montado no navegador)
 * e usa `app.url` como os comandos `paymentgateway:*:register-webhook`.
 *
 * Nunca devolve valor de `config_json`: só o NOME do campo. Na Cora, no Sicredi e
 * no C6 o endereço cadastrado leva ainda um `?token=`, que é segredo e fica fora.
 */
final class EnderecoWebhook
{
    /**
     * Campo do `config_json` conferido em cada aviso e que a pessoa copia do painel do banco.
     * Espelha `WebhookProcessor::validateSignature()` e `PagarmeWebhookController`.
     */
    private const CAMPO_DO_SEGREDO = [
        'inter'      => 'webhook_secret',
        'pagarme'    => 'webhook_secret',
        'sicoob_api' => 'webhook_secret',
        'asaas'      => 'webhook_token',
    ];

    /**
     * Bancos em que a pessoa não conclui o cadastro sozinha: Inter, C6, Cora e Sicredi só
     * aceitam pela API (comandos register-webhook); no BCB Pix falta gravar o certificado do PSP.
     */
    private const ATIVADO_PELO_SUPORTE = ['inter', 'c6', 'cora', 'sicredi_api', 'bcb_pix'];

    /**
     * @return array{url: string, campo_segredo: string|null, ativado_pelo_suporte: bool}|null
     *         null quando o gateway não tem rota de aviso (ex.: CNAB, Banco do Brasil)
     */
    public static function para(PaymentGatewayCredential $credencial): ?array
    {
        $gateway = (string) $credencial->gateway_key;
        $rota = 'paymentgateway.webhooks.' . str_replace('_', '-', $gateway);

        if (! Route::has($rota)) {
            return null;
        }

        $caminho = route($rota, ['businessId' => (int) $credencial->business_id], false);

        return [
            'url'                  => rtrim((string) config('app.url'), '/') . $caminho,
            'campo_segredo'        => self::CAMPO_DO_SEGREDO[$gateway] ?? null,
            'ativado_pelo_suporte' => in_array($gateway, self::ATIVADO_PELO_SUPORTE, true),
        ];
    }
}

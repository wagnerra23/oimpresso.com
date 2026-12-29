<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;

/**
 * Cadastra no Sicredi a URL que recebe os avisos de liquidação (contrato de webhook, evento
 * LIQUIDACAO). Se o beneficiário já tem contrato, troca a URL dele (um contrato por beneficiário).
 *
 * O aviso do Sicredi não é assinado. Para que só o Sicredi conheça a URL, ela leva um token
 * aleatório (`?token=`) guardado em `config_json.webhook_token` da credencial — gravado só depois
 * que o Sicredi aceita o contrato. Sem esse token o WebhookProcessor recusa todo aviso.
 * O manual só publica o contrato em produção.
 *
 * Uso:
 *   php artisan paymentgateway:sicredi:register-webhook --credential=12 --dry-run
 *   php artisan paymentgateway:sicredi:register-webhook --credential=12
 */
class RegisterSicrediApiWebhookCommand extends Command
{
    protected $signature = 'paymentgateway:sicredi:register-webhook
                            {--credential= : ID de payment_gateway_credentials}
                            {--base= : Endereço público do sistema (omitir → config app.url)}
                            {--dry-run : Mostra a URL (sem o token) sem chamar o Sicredi nem gravar}';

    protected $description = 'Cadastra no Sicredi a URL dos avisos de liquidação (contrato de webhook).';

    public function handle(SicrediApiDriver $driver): int
    {
        $credId = (int) $this->option('credential');
        if ($credId <= 0) {
            $this->error('--credential=<id> é obrigatório (id de payment_gateway_credentials).');

            return self::FAILURE;
        }

        $cred = PaymentGatewayCredential::query()->find($credId);
        if (! $cred) {
            $this->error("PaymentGatewayCredential {$credId} não encontrada.");

            return self::FAILURE;
        }
        if ($cred->gateway_key !== 'sicredi_api') {
            $this->error("Credential {$credId} tem gateway_key='{$cred->gateway_key}', esperado 'sicredi_api'.");

            return self::FAILURE;
        }

        $config = (array) ($cred->config_json ?? []);
        $token = (string) ($config['webhook_token'] ?? '') ?: bin2hex(random_bytes(24));
        $base = rtrim((string) ($this->option('base') ?: config('app.url')), '/');
        $url = $base . '/paymentgateway/webhooks/sicredi-api/' . $cred->business_id . '?token=' . $token;

        if (! str_starts_with($url, 'https://')) {
            $this->error('O Sicredi só entrega aviso em URL https com certificado válido. Endereço montado: ' . $this->semToken($url));

            return self::FAILURE;
        }

        $this->line('Credential : ' . ($cred->nome_display ?? "id={$cred->id}") . " (business_id={$cred->business_id}, ambiente={$cred->ambiente})");
        $this->line('URL        : ' . $this->semToken($url));

        if ($this->option('dry-run')) {
            $this->warn('--dry-run: o Sicredi não foi chamado e nada foi gravado.');

            return self::SUCCESS;
        }

        try {
            $ok = $driver->registerWebhook($cred, $url);
        } catch (\Throwable $e) {
            $this->error('Falhou: ' . $e->getMessage());

            return self::FAILURE;
        }

        if (! $ok) {
            $this->error('O Sicredi recusou o contrato. Confira a x-api-key, o código de acesso, a cooperativa, o posto e o código do beneficiário.');

            return self::FAILURE;
        }

        $config['webhook_token'] = $token;
        $cred->config_json = $config;
        $cred->save();

        $this->info('Aviso cadastrado no Sicredi. O token da URL ficou guardado na credencial.');

        return self::SUCCESS;
    }

    /** O token não vai para a tela nem para log. */
    private function semToken(string $url): string
    {
        return (string) preg_replace('/([?&]token=)[^&]+/', '$1***', $url);
    }
}

<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\C6Driver;

/**
 * Cadastra no C6 a URL que recebe os avisos do boleto com Pix (POST /v1/webhooks/).
 *
 * O aviso do C6 não é assinado. Para que só o C6 conheça a URL, ela leva um token aleatório
 * (`?token=`) guardado em `config_json.webhook_token` da credencial — gravado só depois que o
 * C6 aceita o cadastro. O WebhookProcessor confere o token e o client_id do aviso.
 *
 * Uso:
 *   php artisan paymentgateway:c6:register-webhook --credential=12 --dry-run
 *   php artisan paymentgateway:c6:register-webhook --credential=12
 *   php artisan paymentgateway:c6:register-webhook --credential=12 --consultar
 */
class RegisterC6WebhookCommand extends Command
{
    protected $signature = 'paymentgateway:c6:register-webhook
                            {--credential= : ID de payment_gateway_credentials}
                            {--base= : Endereço público do sistema (omitir → config app.url)}
                            {--consultar : Só mostra a URL que o C6 tem cadastrada}
                            {--dry-run : Mostra a URL (sem o token) sem chamar o C6 nem gravar}';

    protected $description = 'Cadastra no C6 a URL dos avisos do boleto com Pix (POST /v1/webhooks/).';

    public function handle(C6Driver $driver): int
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
        if ($cred->gateway_key !== 'c6') {
            $this->error("Credential {$credId} tem gateway_key='{$cred->gateway_key}', esperado 'c6'.");

            return self::FAILURE;
        }

        if ($this->option('consultar')) {
            $atual = $driver->webhookCadastrado($cred);
            $this->line('Cadastrada no C6: ' . ($atual !== null ? $this->semToken($atual) : '(nenhuma)'));

            return self::SUCCESS;
        }

        $config = (array) ($cred->config_json ?? []);
        $token = (string) ($config['webhook_token'] ?? '') ?: bin2hex(random_bytes(24));
        $base = rtrim((string) ($this->option('base') ?: config('app.url')), '/');
        $url = $base . '/paymentgateway/webhooks/c6/' . $cred->business_id . '?token=' . $token;

        if (! str_starts_with($url, 'https://')) {
            $this->error('O C6 só aceita URL https. Endereço montado: ' . $this->semToken($url));

            return self::FAILURE;
        }

        $this->line('Credential : ' . ($cred->nome_display ?? "id={$cred->id}") . " (business_id={$cred->business_id}, ambiente={$cred->ambiente})");
        $this->line('URL        : ' . $this->semToken($url));

        if ($this->option('dry-run')) {
            $this->warn('--dry-run: o C6 não foi chamado e nada foi gravado.');

            return self::SUCCESS;
        }

        try {
            $ok = $driver->registerWebhook($cred, $url);
        } catch (\Throwable $e) {
            $this->error('Falhou: ' . $e->getMessage());

            return self::FAILURE;
        }

        if (! $ok) {
            $this->error('O C6 recusou o cadastro. Confira o escopo webhook.write, o certificado e o client_id/secret.');

            return self::FAILURE;
        }

        $config['webhook_token'] = $token;
        $cred->config_json = $config;
        $cred->save();

        $this->info('Webhook cadastrado no C6. O token da URL ficou guardado na credencial.');

        return self::SUCCESS;
    }

    /** O token não vai para a tela nem para log. */
    private function semToken(string $url): string
    {
        return (string) preg_replace('/([?&]token=)[^&]+/', '$1***', $url);
    }
}

<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;

/**
 * Cadastra na Cora a URL que recebe os avisos das cobranças (POST /endpoints, resource=invoice).
 *
 * O aviso da Cora não é assinado. Para que só a Cora conheça a URL, ela leva um token aleatório
 * (`?token=`) guardado em `config_json.webhook_token` da credencial — gravado só depois que a
 * Cora aceita o cadastro. Sem esse token o WebhookProcessor recusa todo aviso.
 *
 * Uso:
 *   php artisan paymentgateway:cora:register-webhook --credential=12 --dry-run
 *   php artisan paymentgateway:cora:register-webhook --credential=12
 */
class RegisterCoraWebhookCommand extends Command
{
    protected $signature = 'paymentgateway:cora:register-webhook
                            {--credential= : ID de payment_gateway_credentials}
                            {--base= : Endereço público do sistema (omitir → config app.url)}
                            {--dry-run : Mostra a URL (sem o token) sem chamar a Cora nem gravar}';

    protected $description = 'Cadastra na Cora a URL dos avisos das cobranças (POST /endpoints).';

    public function handle(CoraDriver $driver): int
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
        if ($cred->gateway_key !== 'cora') {
            $this->error("Credential {$credId} tem gateway_key='{$cred->gateway_key}', esperado 'cora'.");

            return self::FAILURE;
        }

        $config = (array) ($cred->config_json ?? []);
        $token = (string) ($config['webhook_token'] ?? '') ?: bin2hex(random_bytes(24));
        $base = rtrim((string) ($this->option('base') ?: config('app.url')), '/');
        $url = $base . '/paymentgateway/webhooks/cora/' . $cred->business_id . '?token=' . $token;

        if (! str_starts_with($url, 'https://')) {
            $this->error('A Cora só entrega aviso em URL https pública. Endereço montado: ' . $this->semToken($url));

            return self::FAILURE;
        }

        $this->line('Credential : ' . ($cred->nome_display ?? "id={$cred->id}") . " (business_id={$cred->business_id}, ambiente={$cred->ambiente})");
        $this->line('URL        : ' . $this->semToken($url));

        if ($this->option('dry-run')) {
            $this->warn('--dry-run: a Cora não foi chamada e nada foi gravado.');

            return self::SUCCESS;
        }

        try {
            $ok = $driver->registerWebhook($cred, $url);
        } catch (\Throwable $e) {
            $this->error('Falhou: ' . $e->getMessage());

            return self::FAILURE;
        }

        if (! $ok) {
            $this->error('A Cora recusou o cadastro. Confira o certificado, o client_id e o limite de 10 endpoints ativos.');

            return self::FAILURE;
        }

        $config['webhook_token'] = $token;
        $cred->config_json = $config;
        $cred->save();

        $this->info('Aviso cadastrado na Cora. O token da URL ficou guardado na credencial.');

        return self::SUCCESS;
    }

    /** O token não vai para a tela nem para log. */
    private function semToken(string $url): string
    {
        return (string) preg_replace('/([?&]token=)[^&]+/', '$1***', $url);
    }
}

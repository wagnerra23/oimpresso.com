<?php

namespace Modules\Superadmin\Http\Controllers;

use App\System;
use App\Utils\BusinessUtil;
use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Superadmin\Support\RedactsPiiInLogs;

class SuperadminSettingsController extends Controller
{
    use RedactsPiiInLogs;

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    protected $mailDrivers;

    protected $backupDisk;

    public function __construct(BusinessUtil $businessUtil)
    {
        $this->businessUtil = $businessUtil;

        $this->mailDrivers = [
            'smtp' => 'SMTP',
            'sendmail' => 'Sendmail',
            'mailgun' => 'Mailgun',
            'mandrill' => 'Mandrill',
            'ses' => 'SES',
            'sparkpost' => 'Sparkpost',
        ];

        $this->backupDisk = ['local' => 'Local', 'dropbox' => 'Dropbox'];
    }

    /**
     * Chaves do `.env` que são SEGREDO (senha, chave secreta, token). Nunca saem para a tela nem
     * para as props Inertia — a tela só sabe se estão definidas — e só são regravadas quando o
     * campo chega preenchido. Thread Superadmin/05 (2/2) · RUNBOOK-configuracoes.
     */
    public const SEGREDOS = [
        'MAIL_PASSWORD', 'STRIPE_SECRET_KEY',
        'PAYPAL_SANDBOX_API_PASSWORD', 'PAYPAL_SANDBOX_API_SECRET',
        'PAYPAL_LIVE_API_PASSWORD', 'PAYPAL_LIVE_API_SECRET',
        'DROPBOX_ACCESS_TOKEN', 'RAZORPAY_KEY_SECRET', 'PESAPAL_CONSUMER_SECRET',
        'PUSHER_APP_SECRET', 'PAYSTACK_SECRET_KEY',
        'FLUTTERWAVE_SECRET_KEY', 'FLUTTERWAVE_ENCRYPTION_KEY', 'MAPBOX_ACCESS_TOKEN',
    ];

    /** Chaves do `.env` que a tela mostra em claro (não são segredo). */
    private const ENV_VISIVEIS = [
        'APP_NAME', 'APP_TITLE', 'APP_LOCALE', 'ALLOW_REGISTRATION', 'GOOGLE_MAP_API_KEY',
        'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_ENCRYPTION',
        'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME', 'STRIPE_PUB_KEY', 'PAYPAL_MODE',
        'PAYPAL_SANDBOX_API_USERNAME', 'PAYPAL_LIVE_API_USERNAME', 'BACKUP_DISK',
        'RAZORPAY_KEY_ID', 'PESAPAL_CONSUMER_KEY', 'PESAPAL_LIVE', 'PUSHER_APP_ID',
        'PUSHER_APP_KEY', 'PUSHER_APP_CLUSTER', 'PAYSTACK_PUBLIC_KEY', 'FLUTTERWAVE_PUBLIC_KEY',
    ];

    /** Chaves da tabela `system` que a tela edita — lista fechada: `system` guarda outras coisas. */
    private const SISTEMA = [
        'app_currency_id', 'invoice_business_name', 'email', 'invoice_business_landmark',
        'invoice_business_zip', 'invoice_business_state', 'invoice_business_city',
        'invoice_business_country', 'package_expiry_alert_days', 'superadmin_register_tc',
        'welcome_email_subject', 'welcome_email_body', 'additional_js', 'additional_css',
        'offline_payment_details', 'enable_business_based_username', 'superadmin_enable_register_tc',
        'allow_email_settings_to_businesses', 'enable_new_business_registration_notification',
        'enable_new_subscription_notification', 'enable_welcome_email', 'enable_offline_payment',
    ];

    /**
     * Configurações do superadmin — era `superadmin::superadmin_settings.edit` (Blade + abas
     * AdminLTE + TinyMCE) e passa a Inertia. Vale para a plataforma inteira: não há
     * `business_id` aqui (ADR 0093 §exceções Superadmin); a trava é `can('superadmin')`.
     */
    public function edit(): InertiaResponse
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        return Inertia::render('superadmin/Configuracoes/Index', [
            'config' => Inertia::defer(fn () => $this->montarConfig()),
        ]);
    }

    private function montarConfig(): array
    {
        $is_demo = config('app.env') == 'demo';
        $env = $this->lerEnv($this->conteudoEnv());
        $sistema = System::whereIn('key', self::SISTEMA)->pluck('value', 'key');

        $valores = [];
        foreach (self::SISTEMA as $k) {
            $valores[$k] = (string) ($sistema[$k] ?? '');
        }
        $semDemo = ['APP_NAME', 'APP_TITLE', 'APP_LOCALE', 'PAYPAL_MODE', 'BACKUP_DISK'];
        foreach (self::ENV_VISIVEIS as $k) {
            $valores[$k] = $is_demo && ! in_array($k, $semDemo, true) ? '' : ($env[$k] ?? '');
        }

        // Sem a chave no arquivo, o cadastro fica LIGADO (default de `constants.allow_registration`).
        if (! $is_demo && ! isset($env['ALLOW_REGISTRATION'])) {
            $valores['ALLOW_REGISTRATION'] = 'true';
        }

        // Só o FATO de estar definido. O valor do segredo nunca sai do servidor.
        $segredos = [];
        foreach (self::SEGREDOS as $k) {
            $segredos[$k] = ! $is_demo && ($env[$k] ?? '') !== '';
        }

        $opcao = fn ($lista) => collect($lista)
            ->map(fn ($label, $v) => ['v' => (string) $v, 'label' => (string) $label])
            ->values()->all();

        return [
            'valores' => $valores,
            'segredos' => $segredos,
            'opcoes' => [
                'moedas' => $opcao($this->businessUtil->allCurrencies()),
                'idiomas' => $opcao(collect(config('constants.langs'))->map(fn ($l) => $l['full_name'])),
                'mail' => $opcao($this->mailDrivers),
                'backup' => $opcao($this->backupDisk),
            ],
            'cron' => (string) $this->businessUtil->getCronJobCommand(),
            'versao' => (string) System::getProperty('superadmin_version'),
        ];
    }

    /** O arquivo que a tela lê e o `update()` grava. Isolado para o teste não tocar o `.env` real. */
    protected function envPath(): string
    {
        return base_path('.env');
    }

    /** Falha alto: seguir com conteúdo vazio reescreveria o `.env` só com os campos da tela. */
    private function conteudoEnv(): string
    {
        $conteudo = @file_get_contents($this->envPath());
        if ($conteudo === false || trim($conteudo) === '') {
            throw new \RuntimeException('Arquivo .env ausente, vazio ou sem permissão de leitura.');
        }

        return $conteudo;
    }

    /**
     * Lê do ARQUIVO, nunca de `env()`: com `config:cache` (produção) o Laravel não carrega o
     * `.env`, `env()` volta null, a tela mostrava tudo vazio e um Salvar apagaria SMTP e backup.
     *
     * @return array<string, string>
     */
    private function lerEnv(string $conteudo): array
    {
        try {
            return array_map(fn ($v) => (string) $v, Dotenv::parse($conteudo));
        } catch (DotenvException) {
            // A mensagem original cita a linha do arquivo, que pode conter um segredo.
            throw new \RuntimeException('Arquivo .env com sintaxe inválida.');
        }
    }

    /** Quebra de linha ou aspas num valor abririam uma linha nova no `.env`. */
    private function limparValorEnv(mixed $valor): string
    {
        return str_replace(["\r", "\n", '"'], '', (string) $valor);
    }

    /**
     * Só as chaves cujo valor difere do gravado. O que não mudou não é reescrito.
     *
     * @param  array<string, string>  $atual
     * @return array<string, string>
     */
    private function mudancasDoEnv(Request $request, array $atual): array
    {
        $mudancas = [];
        foreach ($request->only([...self::ENV_VISIVEIS, ...self::SEGREDOS]) as $chave => $valor) {
            $novo = $this->limparValorEnv($valor);
            if ($chave === 'ALLOW_REGISTRATION') {
                $novo = empty($valor) || $valor === 'false' ? 'false' : 'true';
                $gravado = filter_var($atual[$chave] ?? 'true', FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
            } else {
                // Segredo em branco = "manter o atual": a tela nunca recebe o valor.
                if ($novo === '' && in_array($chave, self::SEGREDOS, true)) {
                    continue;
                }
                $gravado = $this->limparValorEnv($atual[$chave] ?? '');
            }
            if ($novo !== $gravado) {
                $mudancas[$chave] = $novo;
            }
        }

        // Preencher credencial do Pusher escolhe o Pusher; salvar outra coisa não troca o driver.
        foreach ($mudancas as $chave => $valor) {
            if (str_starts_with($chave, 'PUSHER_') && $valor !== '') {
                $mudancas['BROADCAST_DRIVER'] = 'pusher';
                break;
            }
        }

        return $mudancas;
    }

    /**
     * Troca só a linha DA chave (âncora no início): `MAIL_FROM_NAME="${APP_NAME}"` e
     * `VITE_PUSHER_APP_KEY=` contêm o nome de outra chave e não podem ser sobrescritas por ela.
     *
     * @param  array<string, string>  $mudancas
     */
    private function aplicarNoEnv(string $conteudo, array $mudancas): string
    {
        foreach ($mudancas as $chave => $valor) {
            // Dentro de aspas duplas o `.env` interpreta barra invertida e `$`.
            $linha = $chave.'="'.addcslashes($valor, '\\$').'"';
            $conteudo = preg_replace_callback(
                '/^[ \t]*(?:export[ \t]+)?'.preg_quote($chave, '/').'[ \t]*=[^\r\n]*/m',
                fn () => $linha,
                $conteudo,
                -1,
                $trocas
            );
            if ($trocas === 0) {
                $conteudo = rtrim($conteudo, "\r\n").PHP_EOL.$linha.PHP_EOL;
            }
        }

        // Prova antes de gravar: `.env` que não relê igual derrubaria a plataforma no próximo cache.
        $relido = $this->lerEnv($conteudo);
        foreach ($mudancas as $chave => $valor) {
            if (($relido[$chave] ?? null) !== $valor) {
                throw new \RuntimeException("Valor de {$chave} não pôde ser gravado com segurança no .env.");
            }
        }

        return $conteudo;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function update(Request $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {

            //Disable .ENV settings in demo
            if (config('app.env') == 'demo') {
                $output = ['success' => 0,
                    'msg' => 'Feature disabled in demo!!',
                ];

                return back()->with('status', $output);
            }

            // Monta e valida o `.env` novo ANTES de gravar qualquer coisa.
            $env_atual = $this->conteudoEnv();
            $mudancas = $this->mudancasDoEnv($request, $this->lerEnv($env_atual));
            $env_novo = $mudancas === [] ? $env_atual : $this->aplicarNoEnv($env_atual, $mudancas);

            $system_settings = $request->only(['app_currency_id', 'invoice_business_name', 'email', 'invoice_business_landmark', 'invoice_business_zip', 'invoice_business_state', 'invoice_business_city', 'invoice_business_country', 'package_expiry_alert_days', 'superadmin_register_tc', 'welcome_email_subject', 'welcome_email_body', 'additional_js', 'additional_css', 'offline_payment_details']);

            //Checkboxes
            $checkboxes = ['enable_business_based_username', 'superadmin_enable_register_tc', 'allow_email_settings_to_businesses', 'enable_new_business_registration_notification', 'enable_new_subscription_notification', 'enable_welcome_email', 'enable_offline_payment'];
            $input = $request->input();
            foreach ($checkboxes as $checkbox) {
                $system_settings[$checkbox] = ! empty($input[$checkbox]) ? 1 : 0;
            }

            foreach ($system_settings as $key => $setting) {
                System::updateOrCreate(
                    ['key' => $key],
                    ['value' => $setting]
                            );
            }

            $env_path = $this->envPath();
            if ($mudancas === [] || (is_writable($env_path) && file_put_contents($env_path, $env_novo, LOCK_EX))) {
                $output = ['success' => 1,
                    'msg' => __('lang_v1.success'),
                ];
            } else {
                $output = ['success' => 0, 'msg' => 'Some setting could not be saved, make sure .env file has 644 permission & owned by www-data user'];
            }
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->logEmergencyRedacted($e, 'SuperadminSettingsController');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Superadmin\Http\Controllers\SuperadminSettingsController::class, 'edit'])
            ->with('status', $output);
    }
}

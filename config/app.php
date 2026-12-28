<?php

use Illuminate\Support\Facades\Facade;

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application. This value is used when the
    | framework needs to place the application's name in a notification or
    | any other location as required by the application or its packages.
    */

    'name' => env('APP_NAME', 'ultimatePOS'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services your application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Segredo das rotas de bypass do gate visual (staging)
    |--------------------------------------------------------------------------
    |
    | `/_visreg-login/{id}` e `/_visreg-state/{tela}/{estado}` chamam
    | `Auth::loginUsingId()` SEM senha. Em `local`/`testing` isso é inócuo (não
    | são públicos). O staging É público na internet, então lá as duas exigem
    | este segredo — sem ele, respondem 404. Vazio = rotas fechadas em staging.
    | Ver o bloco de allowlist em routes/web.php.
    |
    */
    'visreg_login_token' => env('VISREG_LOGIN_TOKEN', ''),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => env('APP_DEBUG', true),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | your application so that it is used when running Artisan tasks.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. We have gone
    | ahead and set this to a sensible default for you out of the box.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'America/Sao_Paulo'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by the translation service provider. You are free to set this value
    | to any of the locales which will be supported by the application.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | Application Fallback Locale
    |--------------------------------------------------------------------------
    |
    | The fallback locale determines the locale to use when the current one
    | is not available. You may change the value to correspond to any of
    | the language folders that are provided through your application.
    |
    */

    'fallback_locale' => 'en',

    /*
    |--------------------------------------------------------------------------
    | Faker Locale
    |--------------------------------------------------------------------------
    |
    | This locale will be used by the Faker PHP library when generating fake
    | data for your database seeds. For example, this will be used to get
    | localized telephone numbers, street address information and more.
    |
    */
    'faker_locale' => 'en_US',

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is used by the Illuminate encrypter service and should be set
    | to a random, 32 character string, otherwise these encrypted strings
    | will not be safe. Please do this before deploying an application!
    |
    */

    'key' => env('APP_KEY', 'base64:W8UqtE9LHZW+gRag78o4BCbN1M0w4HdaIFdLqHJ/9PA='),

    'cipher' => 'AES-256-CBC',

    /*
    | Chaves antigas (APP_PREVIOUS_KEYS, separadas por vírgula, formato base64:...).
    | O Encrypter do Laravel tenta a atual e depois estas ao decifrar, então o que
    | foi cifrado antes de uma rotação de APP_KEY continua legível até ser recifrado
    | (php artisan arquivos:reencrypt-vault). Vazia por padrão: sem efeito.
    */
    'previous_keys' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('APP_PREVIOUS_KEYS', '')))
    )),

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => 'file',
        // 'store'  => 'redis',
    ],

    /*
    |--------------------------------------------------------------------------
    | Autoloaded Service Providers
    |--------------------------------------------------------------------------
    |
    | The service providers listed here will be automatically loaded on the
    | request to your application. Feel free to add your own services to
    | this array to grant expanded functionality to your applications.
    |
    */

    'providers' => [

        /*
         * Laravel Framework Service Providers...
         */
        Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Broadcasting\BroadcastServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class,
        Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Foundation\Providers\ConsoleSupportServiceProvider::class,
        Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class,
        Illuminate\Encryption\EncryptionServiceProvider::class,
        Illuminate\Filesystem\FilesystemServiceProvider::class,
        Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        Illuminate\Hashing\HashServiceProvider::class,
        Illuminate\Mail\MailServiceProvider::class,
        Illuminate\Notifications\NotificationServiceProvider::class,
        Illuminate\Pagination\PaginationServiceProvider::class,
        Illuminate\Pipeline\PipelineServiceProvider::class,
        Illuminate\Queue\QueueServiceProvider::class,
        Illuminate\Redis\RedisServiceProvider::class,
        Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class,
        Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class,
        Illuminate\View\ViewServiceProvider::class,
        /*
         * Package Service Providers...
         */
        Laravel\Tinker\TinkerServiceProvider::class,

        /*
         * Application Service Providers...
         */
        App\Providers\AppServiceProvider::class,
        App\Providers\AuthServiceProvider::class,
        App\Providers\BroadcastServiceProvider::class,
        App\Providers\EventServiceProvider::class,
        App\Providers\RouteServiceProvider::class,

        // Collective\Html\HtmlServiceProvider — removido na migracao pra spatie/laravel-html
        //Yajra\Datatables\DatatablesServiceProvider::class,
        // Spatie\Permission\PermissionServiceProvider::class,
        Milon\Barcode\BarcodeServiceProvider::class,
        ConsoleTVs\Charts\ChartsServiceProvider::class,
        App\Providers\MenuServiceProvider::class,
        App\Vendor\Pesapal\PesapalServiceProvider::class,

        // Horizon UI: registrado SEMPRE, mas o boot/register interno faz early-return
        // se HORIZON_TOOLS_EXPOSED=false (default). Pacote vendor está em dont-discover
        // (composer.json) — vendor provider só sobe via App\Providers\HorizonServiceProvider
        // quando flag true. Garante ADR 0062 (Hostinger nunca expõe Horizon).
        App\Providers\HorizonServiceProvider::class,

        // OTel SDK boot (Wave 26 — ADR 0162 proposta). register() faz early-return
        // se otel.enabled=false (default) OU otel.sdk_disabled=true OU SDK ausente.
        // Hostinger: deixar OTEL_ENABLED=false. CT 100 .env: OTEL_ENABLED=true.
        App\Providers\OtelServiceProvider::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Class Aliases
    |--------------------------------------------------------------------------
    |
    | This array of class aliases will be registered when this application
    | is started. However, feel free to register as many as you wish as
    | the aliases are "lazy" loaded so they don't hinder performance.
    |
    */

    'aliases' => Facade::defaultAliases()->merge([
        'Carbon' => 'Carbon\Carbon',
        'Charts' => ConsoleTVs\Charts\Facades\Charts::class,
        'DNS1D' => Milon\Barcode\Facades\DNS1DFacade::class,
        'DNS2D' => Milon\Barcode\Facades\DNS2DFacade::class,
        'Datatables' => Yajra\DataTables\Facades\DataTables::class,
        'Form' => App\View\Helpers\Form::class,
        // 'Html' => removido — spatie/laravel-html auto-registra via package discovery
        'Redis' => Illuminate\Support\Facades\Redis::class,
        'Menu' => App\Facades\Menu::class,
        'Pesapal' => App\Vendor\Pesapal\Facades\Pesapal::class,
    ])->toArray(),

    /*
    |--------------------------------------------------------------------------
    | SaaS owner business
    |--------------------------------------------------------------------------
    |
    | Id do business "dono da plataforma" (dogfooding oimpresso). Distingue a
    | conta-mãe SaaS dos tenants-cliente em features de dogfooding (ex.: origem
    | subscription_license na Cobrança, listener Onda 5). NÃO confundir com
    | visibilidade de módulo por cliente — isso é subscription package (Tier 0
    | IRREVOGÁVEL, ver tests/Feature/Architecture/NoHardcodeBusinessIdInModulesTest).
    | Fonte única pra não espalhar o literal `=== 1`.
    |
    */
    'saas_owner_business_id' => (int) env('SAAS_OWNER_BUSINESS_ID', 1),

    /*
    |--------------------------------------------------------------------------
    | Test / demo business
    |--------------------------------------------------------------------------
    |
    | Tenant DEDICADO a dados de teste/demo (seeders, smoke, dogfooding de QA).
    | A partir de 2026-06-08 biz=1 (WR2 Sistemas) passou a ter DADOS REAIS — então
    | seeders de demo NÃO podem mais gravar nele. O alvo canônico de demo é o
    | `test_business_id` (99). `protected_business_ids` são tenants REAIS que os
    | seeders de demo devem RECUSAR (fail-safe anti-poluição de dado real).
    | A 247 é a WR2 Cobrança, que recebe os dados reais da 1 no `empresa:migrar`.
    |
    */
    'test_business_id' => (int) env('TEST_BUSINESS_ID', 99),

    'protected_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('PROTECTED_BUSINESS_IDS', '1,4,247'))
    ))),
];

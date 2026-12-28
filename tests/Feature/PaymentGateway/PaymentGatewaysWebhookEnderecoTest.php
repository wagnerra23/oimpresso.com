<?php

declare(strict_types=1);

use App\Business;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * UC-PGSET-16 — a aba Webhook mostra o endereço real de cada banco e grava o segredo.
 *
 * Fonte: `Modules/PaymentGateway/Routes/web.php` (rotas de aviso) e
 * `WebhookProcessor::validateSignature()` (qual segredo cada banco confere).
 *
 * Tenant fictício 98, adversário 99 (ADR 0358). Nenhuma chamada a banco.
 *
 * @see Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.casos.md
 */
uses(DatabaseTransactions::class);

const PGWEBHOOK_TENANT = 98;
const PGWEBHOOK_ADVERSARIO = 99;

beforeEach(function () {
    $this->tenant = Business::find(PGWEBHOOK_TENANT);
    if (! $this->tenant) {
        $this->markTestSkipped('Lane sem tenant 98 semeado (ADR 0358).');
    }
    config(['app.url' => 'https://erp.exemplo.test/']);

    $this->user = $this->usuarioComPermissoes(['business_settings.access'], $this->tenant);
    $this->sessao = ['user.business_id' => PGWEBHOOK_TENANT, 'business.id' => PGWEBHOOK_TENANT];

    $this->credencial = function (string $gateway, int $empresa = PGWEBHOOK_TENANT, array $config = []): PaymentGatewayCredential {
        // SUPERADMIN: fixture criada antes da sessão; business_id explícito. A UNIQUE
        // (empresa, gateway, ambiente) pode já estar ocupada numa base que persiste.
        return PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $empresa, 'gateway_key' => $gateway, 'ambiente' => 'sandbox'],
            ['ativo' => true, 'nome_display' => 'CT WEBHOOK ' . $gateway, 'config_json' => $config, 'health_status' => 'ok'],
        );
    };

    $this->lista = function (): \Illuminate\Testing\TestResponse {
        $manifest = public_path('build-inertia/manifest.json');

        return $this->actingAs($this->user)->withSession($this->sessao)
            ->get('/settings/payment-gateways', [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
                'X-Inertia-Partial-Component' => 'Settings/PaymentGateways/Index',
                'X-Inertia-Partial-Data' => 'gateways',
            ])->assertOk();
    };
});

it('UC-PGSET-16 cada banco recebe o endereco que a rota dele atende, com o numero da empresa', function (string $gateway, string $caminho, ?string $campo, bool $suporte) {
    $cred = ($this->credencial)($gateway);

    $linha = collect(($this->lista)()->json('props.gateways'))->firstWhere('id', $cred->id);

    expect($linha['webhook'])->toBe([
        'url' => 'https://erp.exemplo.test' . $caminho,
        'campo_segredo' => $campo,
        'ativado_pelo_suporte' => $suporte,
    ]);

    // O endereço mostrado chega a um controller de aviso, com a empresa da credencial.
    $rota = Route::getRoutes()->match(\Illuminate\Http\Request::create($caminho, 'POST'));
    expect($rota->getActionName())->toContain('\\Webhooks\\');
    expect((int) $rota->parameter('businessId'))->toBe(PGWEBHOOK_TENANT);
})->with([
    'Inter' => ['inter', '/paymentgateway/webhooks/inter/98', 'webhook_secret', true],
    'C6' => ['c6', '/paymentgateway/webhooks/c6/98', null, true],
    'Cora' => ['cora', '/paymentgateway/webhooks/cora/98', null, true],
    'Sicredi' => ['sicredi_api', '/paymentgateway/webhooks/sicredi-api/98', null, true],
    'Asaas' => ['asaas', '/paymentgateway/webhooks/asaas/98', 'webhook_token', false],
    'BCB Pix' => ['bcb_pix', '/paymentgateway/webhooks/bcb-pix/98', null, true],
    'Pagar.me' => ['pagarme', '/paymentgateway/webhooks/pagarme/98', 'webhook_secret', false],
    'Sicoob' => ['sicoob_api', '/paymentgateway/webhooks/sicoob-api/98', 'webhook_secret', false],
]);

it('UC-PGSET-16 banco sem rota de aviso vem sem endereco', function () {
    $cred = ($this->credencial)('bb_api');

    $linha = collect(($this->lista)()->json('props.gateways'))->firstWhere('id', $cred->id);

    expect($linha['nome'])->toBe($cred->nome_display);
    expect($linha['webhook'])->toBeNull();
});

it('UC-PGSET-16 [T0] o segredo gravado e o token do endereco nunca voltam para a tela', function () {
    $segredo = 'CTWEBHOOK' . bin2hex(random_bytes(6));
    $cred = ($this->credencial)('cora', PGWEBHOOK_TENANT, ['webhook_token' => $segredo, 'webhook_secret' => $segredo]);

    $corpo = (string) ($this->lista)()->getContent();

    $this->assertStringContainsString($cred->nome_display, $corpo, 'Controle positivo caiu: a credencial nem veio.');
    $this->assertStringNotContainsString($segredo, $corpo, 'Segredo do aviso vazou no payload.');
});

it('UC-PGSET-16 salvar o segredo do aviso grava na credencial e preserva os outros campos', function () {
    $cred = ($this->credencial)('pagarme', PGWEBHOOK_TENANT, ['secret_key' => 'chave-ficticia', 'webhook_secret' => 'antigo']);

    $this->actingAs($this->user)->withSession($this->sessao)
        ->put("/settings/payment-gateways/{$cred->id}", ['config_json' => ['webhook_secret' => 'novo-ficticio']], ['X-Inertia' => 'true'])
        ->assertRedirect();

    // SUPERADMIN: leitura de verificação do teste, por id.
    $config = PaymentGatewayCredential::withoutGlobalScopes()->find($cred->id)->config_json;
    expect($config['webhook_secret'])->toBe('novo-ficticio');
    expect($config['secret_key'])->toBe('chave-ficticia');
});

it('UC-PGSET-16 [T0] salvar o segredo na credencial de outra empresa devolve 404 e nao altera', function () {
    $this->seededSupportClientTenant();
    $alheia = ($this->credencial)('pagarme', PGWEBHOOK_ADVERSARIO, ['webhook_secret' => 'da-outra-empresa']);
    $antes = DB::table('payment_gateway_credentials')->where('id', $alheia->id)->value('config_json');

    $this->actingAs($this->user)->withSession($this->sessao)
        ->putJson("/settings/payment-gateways/{$alheia->id}", ['config_json' => ['webhook_secret' => 'invasor']])
        ->assertNotFound();

    expect(DB::table('payment_gateway_credentials')->where('id', $alheia->id)->value('config_json'))->toBe($antes);
});

<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * GET /connector/api/business-details não entrega segredo da empresa.
 *
 * Contrato: saem só os segredos (certificado, CSC, webhooks e credenciais de e-mail/SMS); os demais
 * campos continuam, porque app POS e desktop podem ler. Tenant fictício 98 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    DB::table('business')->where('id', 98)->update([
        'senha_certificado' => 'SEGREDO-1', 'certificado' => 'SEGREDO-2', 'csc' => 'SEGREDO-3', 'csc_id' => 'SEGREDO-4',
        'woocommerce_api_settings' => '{"k":"SEGREDO-5"}',
        'woocommerce_wh_oc_secret' => 'SEGREDO-6', 'woocommerce_wh_ou_secret' => 'SEGREDO-7',
        'woocommerce_wh_od_secret' => 'SEGREDO-8', 'woocommerce_wh_or_secret' => 'SEGREDO-9',
        'email_settings' => json_encode(['mail_host' => 'smtp.example.com', 'mail_password' => 'SEGREDO-10']),
        'sms_settings' => json_encode(['url' => 'https://sms.example.com', 'twilio_token' => 'SEGREDO-11', 'param_val_1' => 'SEGREDO-12']),
    ]);
    Passport::actingAs($this->usuarioComPermissoes([]), [], 'api');
});

it('não devolve nenhum segredo da empresa', function () {
    $r = $this->getJson('/connector/api/business-details')->assertOk();

    preg_match_all('/SEGREDO-\d+/', $r->getContent(), $vazou);
    expect($vazou[0])->toBe([]);
    foreach (['senha_certificado', 'certificado', 'csc', 'csc_id', 'woocommerce_api_settings', 'woocommerce_wh_oc_secret',
        'woocommerce_wh_ou_secret', 'woocommerce_wh_od_secret', 'woocommerce_wh_or_secret'] as $chave) {
        $r->assertJsonMissingPath('data.'.$chave);
    }
});

it('mantém os campos comuns da empresa', function () {
    $this->getJson('/connector/api/business-details')
        ->assertOk()
        ->assertJsonPath('data.id', 98)
        ->assertJsonPath('data.name', DB::table('business')->where('id', 98)->value('name'))
        ->assertJsonPath('data.email_settings.mail_host', 'smtp.example.com')
        ->assertJsonPath('data.sms_settings.url', 'https://sms.example.com')
        ->assertJsonStructure(['data' => ['cnpj', 'locations', 'currency', 'printers', 'pos_settings', 'enabled_modules']]);
});

it('certificado binário não derruba a resposta', function () {
    DB::table('business')->where('id', 98)->update(['certificado' => "\x30\x82\xff\xfe"]);

    $this->getJson('/connector/api/business-details')->assertOk()->assertJsonPath('data.id', 98);
});

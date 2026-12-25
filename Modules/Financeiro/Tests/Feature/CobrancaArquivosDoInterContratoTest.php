<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Tests\Support\WithSeededTenant;

/**
 * UC-COB-24 — a Cobrança diz o passo de hoje na troca de arquivos com o Inter, só para quem pode trocar arquivos.
 * Contrato: resources/js/Pages/Financeiro/Cobranca/Index.casos.md. O cálculo do passo é do UC-PGCNAB-22.
 *
 * Tenant 98 (ADR 0358); adversário 99. Só leitura. Valores fictícios.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['payment_gateway_credentials', 'cobrancas', 'cnab_retorno_uploads'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    // A conta por arquivo é uma por empresa: a que já exista numa base persistente sai do caminho (transação desfeita).
    DB::table('payment_gateway_credentials')->whereIn('business_id', [$this->biz, $this->outro])
        ->where('gateway_key', 'inter_cnab')->update(['ativo' => false, 'ambiente' => 'sandbox']);

    $this->conta = function (int $biz, int $centavos): int {
        // SUPERADMIN: fixture sem sessão; business_id explícito.
        $id = (int) PaymentGatewayCredential::withoutGlobalScopes()->create([
            'business_id' => $biz, 'gateway_key' => 'inter_cnab', 'ambiente' => 'production', 'ativo' => true,
            'nome_display' => 'ZZ Inter por arquivo', 'config_json' => ['conta' => '1234567'], 'health_status' => 'ok',
        ])->id;
        DB::table('cobrancas')->insert([
            'business_id' => $biz, 'payment_gateway_credential_id' => $id, 'gateway_external_id' => 'ext-'.uniqid(),
            'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => $centavos, 'vencimento' => now()->addDays(9)->toDateString(),
            'payer_name' => 'Pagador Fictício', 'origem_type' => 'avulsa', 'idempotency_key' => 'idem-'.uniqid(),
            'payload_gateway' => json_encode(['arquivo_situacao' => 'a_enviar']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    };
    $this->pedir = function (array $permissoes): array {
        $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $comum = ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao];
        $user = $this->usuarioComPermissoes($permissoes, $this->seededTenant());
        $sessao = ['user.business_id' => $this->biz, 'business.id' => $this->biz];
        $inteira = $this->actingAs($user)->withSession($sessao)->get('/financeiro/cobranca', $comum)->assertOk()->json('props');
        $parcial = $this->actingAs($user)->withSession($sessao)->get('/financeiro/cobranca', $comum + [
            'X-Inertia-Partial-Component' => 'Financeiro/Cobranca/Index', 'X-Inertia-Partial-Data' => 'arquivosInter',
        ])->assertOk()->json('props');

        return [$inteira['podeTrocarArquivos'], $parcial['arquivosInter']];
    };
});

it('UC-COB-24 [T0] quem pode trocar arquivos recebe o passo da conta da própria empresa', function () {
    $id = ($this->conta)($this->biz, 31245);
    ($this->conta)($this->outro, 99900);

    [$pode, $contas] = ($this->pedir)(['financeiro.dashboard.view', 'paymentgateway.arquivos.trocar']);

    expect($pode)->toBeTrue()->and($contas)->toHaveCount(1);
    expect($contas[0])->toMatchArray(['conta_id' => $id, 'passo' => 'enviar', 'falta_retorno' => false])
        ->and($contas[0]['enviar'])->toMatchArray(['boletos' => 1, 'total_centavos' => 31245]);
});

it('UC-COB-24 sem a permissão a Cobrança abre igual, sem o passo do Inter', function () {
    ($this->conta)($this->biz, 31245);

    expect(($this->pedir)(['financeiro.dashboard.view']))->toBe([false, []]);
});

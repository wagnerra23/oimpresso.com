<?php

namespace Modules\Financeiro\Tests\Feature;


/**
 * Regressao: /financeiro/contas-bancarias dava 500 em prod com user logado
 * porque o controller selecionava `accounts.account_type` — coluna removida
 * pela migration core 2019_10_18_155633_create_account_types_table.php
 * (DROP COLUMN). O FK novo é `accounts.account_type_id`.
 *
 * Esse teste hits a rota com user real e garante 200 (sem SQL exception).
 * Roda contra DB dev real (mesmo pattern do CategoriaCrudTest).
 */

uses(FinanceiroTestCase::class);

beforeEach(function () {
    $this->actAsAdmin();

});

it('UC-CTB-01 · index responde 200 e nao quebra em accounts account type', function () {
    $response = $this->inertiaGet('/financeiro/contas-bancarias');

    $response->assertStatus(200);

    $payload = json_decode($response->getContent(), true);
    $this->assertIsArray($payload);
    $this->assertArrayHasKey('props', $payload);
    $this->assertArrayHasKey('bancos_suportados', $payload['props']);
    // A lista é adiada (Inertia::defer): no 1º render ela é anunciada em deferredProps, não vem nos props.
    $adiadas = collect($payload['deferredProps'] ?? [])->flatten()->all();
    $this->assertContains('accounts', $adiadas);

    // O 2º pedido (o que o navegador faz para buscar a prop adiada) responde 200 e traz a lista.
    $parcial = $this->inertiaDeferredGet('/financeiro/contas-bancarias', 'Financeiro/ContasBancarias/Index', ['accounts', 'tipos_conta']);
    $parcial->assertStatus(200);
    $props = json_decode($parcial->getContent(), true)['props'] ?? [];
    $this->assertArrayHasKey('accounts', $props);
    $this->assertArrayHasKey('tipos_conta', $props);

});

it('resposta nao inclui coluna removida account type', function () {
    // Conta própria do caso: no seed do CI a empresa não tem account e o caso pulava sempre.
    $accountId = \Illuminate\Support\Facades\DB::table('accounts')->insertGetId([
        'business_id' => $this->business->id, 'name' => 'CTB index teste', 'account_number' => 'CTB-IDX-'.uniqid(),
        'created_by' => $this->admin->id, 'is_closed' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // A lista é adiada (Inertia::defer): lida pelo partial reload, como o navegador faz.
    $response = $this->inertiaDeferredGet('/financeiro/contas-bancarias', 'Financeiro/ContasBancarias/Index', ['accounts']);
    \Illuminate\Support\Facades\DB::table('accounts')->where('id', $accountId)->delete();
    $response->assertStatus(200);

    $payload = json_decode($response->getContent(), true);
    $accounts = $payload['props']['accounts'] ?? [];

    if (empty($accounts)) {
        $this->markTestSkipped('Nenhuma account no business pra inspecionar shape.');
    }

    $first = $accounts[0];
    $this->assertArrayNotHasKey('account_type', $first, 'account_type foi removida — não deve voltar do controller.');
    $this->assertArrayHasKey('id', $first);
    $this->assertArrayHasKey('name', $first);

});

it('UC-CTB-01 · gateway_configurado diz se a conta tem credencial ativa em Gateways — e nunca a de outra empresa', function () {
    // Tudo numa transação revertida: a requisição Inertia roda no mesmo processo e na mesma conexão.
    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        $accountId = \Illuminate\Support\Facades\DB::table('accounts')->insertGetId([
            'business_id' => $this->business->id, 'name' => 'CTB gateway teste', 'account_number' => 'CTB-GW-'.uniqid(),
            'created_by' => $this->admin->id, 'is_closed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cifrado = \Illuminate\Support\Facades\Crypt::encryptString(json_encode([]));

        $lerConta = function () use ($accountId) {
            $resp = $this->inertiaDeferredGet('/financeiro/contas-bancarias', 'Financeiro/ContasBancarias/Index', ['accounts']);
            $resp->assertStatus(200);

            return collect(json_decode($resp->getContent(), true)['props']['accounts'] ?? [])->firstWhere('id', $accountId);
        };

        $conta = $lerConta();
        if ($conta === null) {
            $this->markTestSkipped('A conta criada não apareceu na lista (permissão de local do usuário).');
        }
        expect($conta['gateway_configurado'])->toBeFalse();

        // Credencial ativa de OUTRA empresa apontando para o mesmo account_id: não conta (Tier 0).
        $outro = \App\Business::where('id', '!=', $this->business->id)->value('id');
        if ($outro !== null) {
            \Illuminate\Support\Facades\DB::table('payment_gateway_credentials')
                ->where('business_id', $outro)->where('gateway_key', 'pesapal')->where('ambiente', 'sandbox')->delete();
            \Illuminate\Support\Facades\DB::table('payment_gateway_credentials')->insert([
                'business_id' => $outro, 'gateway_key' => 'pesapal', 'ambiente' => 'sandbox', 'ativo' => 1,
                'nome_display' => 'Outra empresa', 'config_json' => $cifrado, 'conta_bancaria_id' => $accountId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            expect($lerConta()['gateway_configurado'])->toBeFalse();
        }

        // Credencial ativa desta empresa ligada à conta: agora a emissão tem de onde ler.
        \Illuminate\Support\Facades\DB::table('payment_gateway_credentials')
            ->where('business_id', $this->business->id)->where('gateway_key', 'pesapal')->where('ambiente', 'sandbox')->delete();
        \Illuminate\Support\Facades\DB::table('payment_gateway_credentials')->insert([
            'business_id' => $this->business->id, 'gateway_key' => 'pesapal', 'ambiente' => 'sandbox', 'ativo' => 1,
            'nome_display' => 'Desta empresa', 'config_json' => $cifrado, 'conta_bancaria_id' => $accountId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        expect($lerConta()['gateway_configurado'])->toBeTrue();
    } finally {
        \Illuminate\Support\Facades\DB::rollBack();
    }
});

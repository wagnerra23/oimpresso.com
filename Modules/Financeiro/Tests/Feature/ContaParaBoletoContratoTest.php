<?php
// @covers-us US-FIN-087

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\CobrancaController;
use Modules\Financeiro\Models\ContaBancaria;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-087 — o boleto do título sai da conta ativa para boleto de qualquer banco.
 *
 * Tenant 98 (ADR 0358); o adversário cross-tenant é o 99. Nunca biz=4, nunca biz=1.
 * As contas do próprio seed são desligadas para boleto dentro da transação, para que só as
 * contas criadas aqui concorram.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_contas_bancarias', 'payment_gateway_credentials', 'accounts'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outro = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    DB::table('fin_contas_bancarias')->whereIn('business_id', [$this->biz, $this->outro])->update(['ativo_para_boleto' => false]);

    // Conta ativa para boleto; com $gateway, liga uma credencial ativa pelo vínculo do wizard.
    $this->conta = function (int $biz, string $banco, ?string $gateway) {
        $account = (int) DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => "Conta {$banco} " . uniqid(), 'account_number' => $banco,
            'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = (int) DB::table('fin_contas_bancarias')->insertGetId([
            'business_id' => $biz, 'account_id' => $account, 'banco_codigo' => $banco, 'agencia' => '0001',
            'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
            'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($gateway !== null) {
            DB::table('payment_gateway_credentials')->insert([
                'business_id' => $biz, 'gateway_key' => $gateway, 'ambiente' => 'sandbox', 'ativo' => true,
                'nome_display' => "Cred {$gateway}", 'config_json' => '{}', 'conta_bancaria_id' => $account,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    };
});

it('UC-FBT-01 · US-FIN-087 · empresa só com Banco do Brasil: o boleto sai da conta BB, sem exigir Inter', function () {
    $caixa = ($this->conta)($this->biz, '000', null);        // menor id, sem credencial
    $bb = ($this->conta)($this->biz, '001', 'bb_api');

    $escolhida = ContaBancaria::paraBoleto($this->biz);

    expect($escolhida?->id)->toBe($bb)->not->toBe($caixa)
        ->and($escolhida->credencialGateway()?->gateway_key)->toBe('bb_api');
});

it('UC-FBT-01 · US-FIN-087 · com duas contas com credencial, sai a de menor id (regra estável)', function () {
    $inter = ($this->conta)($this->biz, '077', 'inter');
    ($this->conta)($this->biz, '001', 'bb_cnab');

    expect(ContaBancaria::paraBoleto($this->biz)?->id)->toBe($inter);
});

it('UC-FBT-02 · US-FIN-087 · sem credencial ligada, devolve a 1ª conta ativa e a emissão avisa a credencial ausente', function () {
    $primeira = ($this->conta)($this->biz, '001', null);
    ($this->conta)($this->biz, '237', null);

    expect(ContaBancaria::paraBoleto($this->biz)?->id)->toBe($primeira);
});

it('UC-FBT-03 [T0] US-FIN-087 · a conta com credencial de outra empresa nunca é escolhida', function () {
    ($this->conta)($this->outro, '001', 'bb_api');

    expect(ContaBancaria::paraBoleto($this->biz))->toBeNull();

    $propria = ($this->conta)($this->biz, '001', null);
    expect(ContaBancaria::paraBoleto($this->biz)?->id)->toBe($propria);
});

it('UC-COB-25 · a "Nova cobrança" mostra o banco na conta em que a credencial foi ligada', function () {
    // Os ids de `accounts` e `fin_contas_bancarias` precisam divergir para o teste valer.
    do {
        // A credencial é uma por empresa, banco e ambiente: na segunda volta, a da primeira sai antes.
        DB::table('payment_gateway_credentials')->where('business_id', $this->biz)->where('gateway_key', 'c6')->delete();
        $c6 = ($this->conta)($this->biz, '336', 'c6');
        $account = (int) DB::table('fin_contas_bancarias')->where('id', $c6)->value('account_id');
        if ($account === $c6) {
            DB::table('accounts')->insert(['business_id' => $this->biz, 'name' => 'Desloca o id', 'account_number' => '0', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    } while ($account === $c6);
    $semBanco = ($this->conta)($this->biz, '000', null);
    $this->actingAs($this->user);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);

    $contas = collect((new ReflectionMethod(CobrancaController::class, 'listarContasDestino'))
        ->invoke(app(CobrancaController::class), $this->biz))->keyBy('id');

    expect($contas->get($c6)['driver'])->toBe('c6')
        ->and($contas->get($semBanco)['driver'])->toBeNull();
});

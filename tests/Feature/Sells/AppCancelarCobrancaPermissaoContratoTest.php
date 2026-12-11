<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Spatie\Permission\Models\Permission;

/**
 * UC-COB-15 · cancelar cobrança no banco pelo app exige permissão própria e motivo, e registra quem.
 *
 * Âncora: resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COB-15). Decisão [W] 2026-12-11.
 * Antes bastava ver o Financeiro (`podeVerPagamentos`) para cancelar boleto de cliente no banco, sem
 * motivo e sem registro de quem cancelou.
 *
 * O banco é dublado no contrato (PaymentGatewayContract). Tenant 98 × 99 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    foreach (['financeiro.access', 'financeiro.cobranca.cancelar'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $perm) => $perm === 'financeiro_module');
    app()->instance(ModuleUtil::class, $mu);

    $this->usuario = function (array $perms): User {
        $id = DB::table('users')->insertGetId(['first_name' => 'Cancela', 'username' => 'app_canc_'.uniqid(),
            'password' => 'x', 'business_id' => $this->b98, 'created_at' => now(), 'updated_at' => now()]);
        $u = User::findOrFail($id);
        foreach ($perms as $p) {
            $u->givePermissionTo($p);
        }

        return $u;
    };
    $this->cobranca = fn (int $biz, string $status = 'emitida') => DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => 1000,
        'vencimento' => now()->addDays(3)->toDateString(), 'descricao' => 'APP cancelar', 'idempotency_key' => (string) Str::uuid(),
        'gateway_external_id' => 'ext-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $this->status = fn (int $id) => DB::table('cobrancas')->where('id', $id)->value('status');
    $this->registros = fn (int $id) => DB::table('activity_log')->where('subject_type', \Modules\PaymentGateway\Models\Cobranca::class)
        ->where('subject_id', $id)->where('description', 'cancelada')->get();

    // Banco dublado: guarda o motivo recebido e grava `cancelada` como o serviço real.
    $this->chamadas = new ArrayObject();
    $gw = Mockery::mock(PaymentGatewayContract::class);
    $gw->shouldReceive('cancelar')->andReturnUsing(function ($c, string $motivo) {
        $this->chamadas[] = [(int) $c->id, $motivo];
        DB::table('cobrancas')->where('id', $c->id)->update(['status' => 'cancelada']);
    });
    app()->instance(PaymentGatewayContract::class, $gw);
});

it('UC-COB-15 quem só vê o Financeiro não cancela: 403 e o banco não é chamado', function () {
    $id = ($this->cobranca)($this->b98);
    Passport::actingAs(($this->usuario)(['financeiro.access']), [], 'api');

    $this->postJson("/api/app/pagamentos/{$id}/cancelar", ['motivo' => 'cliente desistiu'])
        ->assertStatus(403)->assertJsonPath('erro', 'sem_permissao');

    expect(($this->status)($id))->toBe('emitida')
        ->and($this->chamadas->count())->toBe(0);
});

it('UC-COB-15 sem motivo, ou motivo curto: 422 e o banco não é chamado', function (array $corpo) {
    $id = ($this->cobranca)($this->b98);
    Passport::actingAs(($this->usuario)(['financeiro.access', 'financeiro.cobranca.cancelar']), [], 'api');

    $this->postJson("/api/app/pagamentos/{$id}/cancelar", $corpo)
        ->assertStatus(422)->assertJsonPath('erro', 'motivo_obrigatorio');

    expect(($this->status)($id))->toBe('emitida')
        ->and($this->chamadas->count())->toBe(0);
})->with([
    'sem motivo' => [[]],
    'motivo curto' => [['motivo' => ' ok  ']],
]);

it('UC-COB-15 com permissão e motivo: cancela no banco com o motivo e registra quem cancelou', function () {
    $id = ($this->cobranca)($this->b98);
    $u = ($this->usuario)(['financeiro.access', 'financeiro.cobranca.cancelar']);
    Passport::actingAs($u, [], 'api');

    $this->postJson("/api/app/pagamentos/{$id}/cancelar", ['motivo' => '  cliente desistiu da compra '])
        ->assertOk()->assertJsonPath('status', 'cancelado');

    expect(($this->status)($id))->toBe('cancelada')
        ->and($this->chamadas->getArrayCopy())->toBe([[$id, 'cliente desistiu da compra']]);
    $reg = ($this->registros)($id);
    expect($reg)->toHaveCount(1)
        ->and((int) $reg[0]->causer_id)->toBe((int) $u->id)
        ->and((int) $reg[0]->business_id)->toBe($this->b98)
        ->and(json_decode($reg[0]->properties, true)['motivo'])->toBe('cliente desistiu da compra');

    // De novo: já cancelada não chama o banco nem grava outro registro.
    $this->postJson("/api/app/pagamentos/{$id}/cancelar", ['motivo' => 'cliente desistiu da compra'])->assertOk();
    expect($this->chamadas->count())->toBe(1)
        ->and(($this->registros)($id))->toHaveCount(1);
});

it('UC-COB-15 cobrança paga continua recusada (409), sem chamar o banco', function () {
    $id = ($this->cobranca)($this->b98, 'paga');
    Passport::actingAs(($this->usuario)(['financeiro.access', 'financeiro.cobranca.cancelar']), [], 'api');

    $this->postJson("/api/app/pagamentos/{$id}/cancelar", ['motivo' => 'cliente desistiu'])
        ->assertStatus(409)->assertJsonPath('erro', 'nao_cancelavel');

    expect(($this->status)($id))->toBe('paga')
        ->and($this->chamadas->count())->toBe(0);
});

it('UC-COB-15 [T0] cobrança da 99: 404, nada muda e nada é registrado', function () {
    $alheia = ($this->cobranca)($this->b99);
    Passport::actingAs(($this->usuario)(['financeiro.access', 'financeiro.cobranca.cancelar']), [], 'api');

    $this->postJson("/api/app/pagamentos/{$alheia}/cancelar", ['motivo' => 'cliente desistiu'])->assertStatus(404);

    expect(($this->status)($alheia))->toBe('emitida')
        ->and($this->chamadas->count())->toBe(0)
        ->and(($this->registros)($alheia))->toHaveCount(0);
});

it('UC-COB-15 fora de requisição (sem ninguém logado) o registro guarda quem pediu o cancelamento', function () {
    $id = ($this->cobranca)($this->b98);
    $u = ($this->usuario)(['financeiro.access', 'financeiro.cobranca.cancelar']);

    app(\App\Contracts\Cobranca\CobrancaDoApp::class)->cancelar($this->b98, $id, 'cliente desistiu', (int) $u->id);

    $reg = ($this->registros)($id);
    expect($reg)->toHaveCount(1)
        ->and((int) $reg[0]->causer_id)->toBe((int) $u->id)
        ->and((int) $reg[0]->business_id)->toBe($this->b98);
});

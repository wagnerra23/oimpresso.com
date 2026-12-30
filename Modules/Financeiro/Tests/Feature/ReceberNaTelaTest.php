<?php

declare(strict_types=1);

use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Spatie\Permission\Models\Permission;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;
use Tests\Support\PessoaLimitada;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-102 · conserto do filtro por loja: um teste por lugar de recebimento. A pessoa recebe a conta que abriu na tela de
 * trabalho e a visão do Financeiro continua só com as dela. Clínica, associações, jurídico, oficina e comunicação visual têm o
 * teste no arquivo delas.
 */
beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->tudo = Permission::query()->where('guard_name', 'web')->where('name', 'not like', 'location.%')->whereNotIn('name', ['superadmin', 'access_all_locations'])->pluck('name')
        ->merge(['direct_sell.view', 'sell.view', 'sell.payments', 'purchase.payments', 'financeiro.access', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'])->unique()->values()->all();
    $this->eu = $this->usuarioComPermissoes([...$this->tudo, 'access_all_locations'], $this->seededTenant());
    $this->outraLoja = EstoqueFixture::locationId($this->biz, '-RT-'.uniqid());
    /** A pessoa, a venda de um colega na loja dela e a venda da outra loja. @return array{User, Transaction, Transaction} */
    $this->cena = function (string $tipo, string $transacao = 'sell'): array {
        $u = PessoaLimitada::limitar($this->usuarioComPermissoes($this->tudo, $this->seededTenant()), $tipo);
        $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;

        return [$u, $this->transacao($transacao, 100, ['location_id' => $loja]), $this->transacao($transacao, 777, ['location_id' => $this->outraLoja])];
    };
    /** O que ainda falta da conta. */
    $this->falta = fn (Transaction $x): float => round((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_id', $x->id)->whereIn('origem', ['venda', 'compra'])->whereNull('deleted_at')
        ->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'), 2);
});
afterEach(fn () => $this->travelBack());

it('US-FIN-102 · conserto do filtro por loja · pagamento na venda e na compra', function (string $tipo, string $transacao) {
    [$u, $daTela, $outra] = ($this->cena)($tipo, $transacao);
    $pagar = fn (Transaction $x, User $quem) => $this->como($quem)->post('/payments', ['transaction_id' => $x->id, 'amount' => '40,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);

    $pagar($daTela, $u)->assertSessionHasNoErrors()->assertSessionMissing('status.success', 0);
    expect([$this->pago($daTela), ($this->falta)($daTela)])->toBe([40.0, 60.0]);
    $r = $pagar($outra, $u);
    expect([$r->status(), $this->pago($outra)])->toBe($tipo === 'loja' ? [403, 0.0] : [302, 40.0]);
    $pagar($outra, $this->eu)->assertSessionHasNoErrors();
    expect($this->pago($outra))->toBe($tipo === 'loja' ? 40.0 : 80.0);
})->with(PessoaLimitada::TIPOS)->with(['sell', 'purchase']);

it('US-FIN-102 · conserto do filtro por loja · receber pela lista de vendas', function (string $tipo) {
    [$u, $daTela, $outra] = ($this->cena)($tipo);
    $receber = fn (Transaction $x) => $this->como($u)->postJson("/sells/{$x->id}/quick-payment", ['amount' => 100, 'method' => 'cash']);

    $receber($daTela)->assertOk();
    expect([$this->pago($daTela), ($this->falta)($daTela)])->toBe([100.0, 0.0]);
    $r = $receber($outra);
    expect([$r->status(), $this->pago($outra)])->toBe($tipo === 'loja' ? [403, 0.0] : [200, 100.0]);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · botão Receber da venda', function (string $tipo) {
    [$u, $daTela, $outra] = ($this->cena)($tipo);
    $abrir = fn (Transaction $x, User $quem) => $this->como($quem)->getJson("/sells/{$x->id}/faturar-receber")->assertOk()->json('data');
    $baixar = fn (Transaction $x, User $quem) => $this->como($quem)->postJson('/financeiro/unificado/'.$this->tituloDe($x)->id.'/baixar', ['meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid()]);

    $v = $abrir($daTela, $u);
    expect([(int) $v['recebivel']['titulo_id'], $v['pode']['receber']])->toBe([(int) $this->tituloDe($daTela)->id, true]);
    expect($baixar($daTela, $u)->status())->toBeLessThan(400);
    expect(($this->falta)($daTela))->toBe(0.0);

    expect($abrir($outra, $u)['recebivel'] === null)->toBe($tipo === 'loja')->and($abrir($outra, $this->eu)['recebivel'])->not->toBeNull();
    if ($tipo === 'loja') {
        $baixar($outra, $u)->assertNotFound();
        expect(($this->falta)($outra))->toBe(777.0);
    }
    // A conta a pagar e a conta sem venda continuam fora do alcance dela.
    $manual = DB::table('fin_titulos')->insertGetId(['business_id' => $this->biz, 'numero' => 'RT-'.uniqid(), 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 55, 'valor_aberto' => 55, 'emissao' => '2031-04-01',
        'vencimento' => '2031-04-20', 'competencia_mes' => '2031-04', 'origem' => 'manual', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $compra = $this->transacao('purchase', 60, ['location_id' => $this->outraLoja]);
    foreach ([$manual, $this->tituloDe($compra)->id] as $id) {
        $this->como($u)->postJson("/financeiro/unificado/{$id}/baixar", ['meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
    }
    // Quem não abre venda nenhuma não ganha nada com isso.
    $semVendas = PessoaLimitada::limitar($this->usuarioComPermissoes(['financeiro.access', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->seededTenant()), 'centro');
    $nova = $this->transacao('sell', 30);
    $baixar($nova, $semVendas)->assertNotFound();
    expect($baixar($nova, $this->eu)->status())->toBeLessThan(400);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · receber pelo aplicativo', function (string $tipo) {
    [$u, $daTela, $outra] = ($this->cena)($tipo);
    $pedir = function (string $acao, Transaction $x, array $corpo = []) use ($u) {
        Passport::actingAs($u, [], 'api');

        return $this->postJson('/api/app/financeiro/lancamentos/'.$this->tituloDe($x)->id.'/'.$acao, $corpo, ['Idempotency-Key' => (string) Str::uuid()]);
    };
    $corpo = fn (float $v) => ['pago_em' => '2031-04-15', 'conta_id' => null, 'forma_pagamento' => 'pix', 'valor_pago' => $v, 'vencimento_restante' => null];

    if ($tipo === 'centro') {
        $pedir('excluir', $daTela)->assertNotFound(); // só receber segue a tela da venda
    }
    expect($pedir('baixar', $daTela, $corpo(100))->status())->toBe(200)->and(($this->falta)($daTela))->toBe(0.0);
    if ($tipo === 'loja') {
        $pedir('baixar', $outra, $corpo(777))->assertNotFound();
        expect(($this->falta)($outra))->toBe(777.0);
    }
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · link de pagamento da venda', function (string $tipo) {
    [$u, $daTela, $outra] = ($this->cena)($tipo);
    $cred = DB::table('payment_gateway_credentials')->insertGetId(['business_id' => $this->biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox', 'ativo' => true, 'nome_display' => 'Teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta teste', 'account_number' => '777', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $banco = DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '', // sem documento: teste
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred, 'created_at' => now(), 'updated_at' => now()]);
    $cobradas = [];
    $this->mock(PaymentGatewayContract::class, function ($m) use (&$cobradas) {
        $m->shouldReceive('for')->andReturnSelf();
        $m->shouldReceive('emitirPix')->andReturnUsing(function (EmitirCobrancaInput $i) use (&$cobradas) {
            $cobradas[] = [$i->origemId, $i->valorCentavos];

            return new CobrancaEmitidaResult(cobrancaId: 1, gatewayExternalId: 'ext', tipo: 'pix_cob', emitidaEm: new DateTimeImmutable, pixEmv: 'teste');
        });
    });
    $emitir = fn (Transaction $x) => $this->como($u)->postJson("/sells/{$x->id}/emitir-cobranca", ['tipo' => 'pix_cob', 'vencimento' => now()->toDateString(), 'account_id' => $banco])->status();

    expect([$emitir($daTela), $emitir($outra)])->toBe([200, $tipo === 'loja' ? 403 : 200])
        ->and($cobradas)->toBe($tipo === 'loja' ? [[$daTela->id, 10000]] : [[$daTela->id, 10000], [$outra->id, 77700]]);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · PDV', function (string $tipo) {
    CaixaDaLoja::semRede();
    $u = PessoaLimitada::limitar($this->usuarioComPermissoes(array_values(array_diff(CaixaDaLoja::VENDEDORA, ['access_all_locations'])), $this->seededTenant()), $tipo);
    $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;
    $peca = CaixaDaLoja::peca($this->biz, ['U'], 80, [$loja => 5]);
    $cliente = CaixaDaLoja::cliente($this->biz);
    CaixaDaLoja::entrar($this, $u);
    $venda = CaixaDaLoja::vender($this, $loja, $cliente, [CaixaDaLoja::linha($peca, 0, 1, 80)], 80, ['cash' => 50]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $tx = Transaction::findOrFail($venda);
    expect([$this->pago($tx), $this->situacao($tx), ($this->falta)($tx)])->toBe([50.0, 'partial', 30.0]);
    // O que ficou a prazo é recebido depois, por outra pessoa da mesma loja.
    $colega = $tipo === 'loja' ? $u : PessoaLimitada::limitar($this->usuarioComPermissoes($this->tudo, $this->seededTenant()), $tipo);
    $this->como($colega)->postJson("/sells/{$venda}/quick-payment", ['amount' => 30, 'method' => 'cash'])->assertOk();
    expect([$this->pago($tx), $this->situacao($tx), ($this->falta)($tx)])->toBe([80.0, 'paid', 0.0]);
})->with(PessoaLimitada::TIPOS);

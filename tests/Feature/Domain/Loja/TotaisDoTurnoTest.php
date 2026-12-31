<?php

declare(strict_types=1);
// Cobre UC-VLOJ-800 (x16, x19 e x50 do percurso: a soma das linhas do turno é o total, e o vale tem linha própria).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo(now()->setTime(14, 0));
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])->update(['common_settings' => null, 'time_zone' => 'America/Sao_Paulo']);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    DB::table('business_locations')->where('id', $this->loja)->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => null]])]);
    foreach (['vale_presente', 'devolver_na_hora'] as $regra) {
        app(RegrasDaLoja::class)->definir($this->biz, $regra, true);
    }
    $papel = [...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'view_cash_register', 'close_cash_register'];
    $this->pessoa = $this->usuarioComPermissoes($papel, $this->empresa);
    CaixaDaLoja::entrar($this, $this->pessoa);
    $this->turno = fn (): ?array => $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Data' => 'turno', 'X-Inertia-Partial-Component' => 'Sells/Caixa/Index',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/vendas/caixa')->assertOk()->json('props.turno');
});

it('UC-VLOJ-800 · turno com troco, vendas, devolução na hora e vale: as linhas somam o total, e o esperado em dinheiro não muda', function () {
    // CONTA À MÃO (a da x19): troco 100; vendas 2 × 50 + 2 × 50 + 1 × 50 = 250,00 em dinheiro; volta 1 peça na hora, 50,00; vale-presente 30,00.
    //   Linha Dinheiro: vendas 250, devoluções 50. Fora das vendas: 30. Gaveta: 100 + 250 + 30 − 50 = 330,00.
    // Antes: Dinheiro 280 (com o vale) e Total 200 (sem o vale e já sem a devolução), com Devoluções 50 ao lado.
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 50.0, [$this->loja => 20.0]);
    $cliente = CaixaDaLoja::cliente($this->biz);
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loja])->assertRedirect();
    $vender = fn (int $q) => CaixaDaLoja::vender($this, $this->loja, $cliente, [CaixaDaLoja::linha($peca, 0, $q, 50)], $q * 50, ['cash' => $q * 50]);
    $venda = $vender(2);
    expect([$venda, $vender(2), $vender(1)])->each->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'devolver', 'metodo' => 'cash'],
        'itens' => [['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id'), 'quantidade' => 1, 'motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->loja]]])->assertOk();
    $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/vales-presente', ['valor' => 30, 'metodo' => 'cash', 'location_id' => $this->loja])->assertOk();

    $t = ($this->turno)();
    $soma = fn (string $coluna): float => round(array_sum(array_column($t['porForma'], $coluna)), 2);
    expect(array_map('floatval', array_intersect_key(collect($t['porForma'])->firstWhere('key', 'cash'), ['vendas' => 1, 'devolucoes' => 1])))->toBe(['vendas' => 250.0, 'devolucoes' => 50.0])
        ->and([(float) $t['somaVendas'], (float) $t['somaDevolucoes'], (float) $t['semVenda']])->toBe([250.0, 50.0, 30.0])
        ->and([$soma('vendas'), $soma('devolucoes')])->toBe([250.0, 50.0])
        ->and((float) $t['esperadoDinheiro'])->toBe(330.0)
        // Segundo caminho: troco + linhas da tabela = o que está gravado na gaveta.
        ->and(round($t['trocoInicial'] + $soma('vendas') - $soma('devolucoes') - $soma('despesas') + $t['semVenda'], 2))->toBe(330.0)
        ->and((float) DB::table('cash_register_transactions')->where('cash_register_id', $t['id'])->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")))->toBe(330.0)
        ->and(collect($t['movimentos'])->where('valor', 30)->pluck('tipoLabel')->all())->toBe(['Vale, sinal ou crédito'])
        ->and(collect($t['movimentos'])->where('tipo', 'refund')->pluck('tipoLabel')->all())->toBe(['Devolução']);

    // A empresa vizinha não tem turno e não vê este.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.view', 'direct_sell.view', 'view_cash_register'], $this->vizinha));
    expect(($this->turno)())->toBeNull();
});

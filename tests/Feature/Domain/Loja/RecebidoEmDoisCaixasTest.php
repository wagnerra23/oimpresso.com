<?php

declare(strict_types=1);
// Cobre UC-VLOJ-787 a UC-VLOJ-789 (a venda recebida em dois caixas: apagar ou mudar um pagamento mexe no caixa em que ele entrou).

use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\TurnoDoCaixa;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDaLojaFixture as Fiscal;

/**
 * CONTA À MÃO: venda de 100,00 da loja A. O caixa da A recebe 40,00 e o da B recebe 60,00. Apagar os 40,00 deixa a gaveta da A em 0
 * e a da B em 60,00, e a B deve 60,00 à A. Antes: A 40,00, B 20,00 e a B devendo 20,00.
 * Segundo caminho: a soma das linhas de cada turno, lida de `cash_register_transactions`.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
    $this->a = $this->loja->loc;
    $this->b = EstoqueFixture::locationId($this->biz, '-DOIS-B');
    foreach (['a' => '0002', 'b' => '0003'] as $l => $ordem) {
        DB::table('business_locations')->where('id', $this->{$l})->update(['name' => 'Loja '.strtoupper($l), 'cnpj' => Fiscal::cnpj('11222333', $ordem)]);
    }
    $this->regra = fn (string $r, bool $v = true) => app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    $papel = ['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'edit_sell_payment', 'delete_sell_payment', 'view_cash_register', 'close_cash_register',
        'access_default_selling_price', 'access_all_locations'];
    [$this->daA, $this->daB] = [$this->usuarioComPermissoes($papel, $this->loja->empresa), $this->usuarioComPermissoes($papel, $this->loja->empresa)];
    $this->dona = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->a => 20.0, $this->b => 20.0]);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Dois Caixas');
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->abrir = function (string $l, ?int $loja = null): int {
        $this->loja->como($this->{'da'.$l});
        $this->post('/cash-register', ['amount' => '0,00', 'location_id' => $loja ?? $this->{strtolower($l)}])->assertRedirect();

        return (int) DB::table('cash_registers')->where('user_id', $this->{'da'.$l}->id)->where('status', 'open')->value('id');
    };
    $this->vender = function (string $quem, int $loja, array $pago): int {
        $this->loja->como($this->{'da'.$quem});
        $id = CaixaDaLoja::vender($this, $loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 100)], 100, $pago, ['pay_term_number' => 30]);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());
        $this->travel(5)->minutes();

        return $id;
    };
    $this->receber = function (string $quem, int $venda, float $valor, string $forma = 'cash'): int {
        $this->loja->como($this->{'da'.$quem});
        $this->postJson("/sells/{$venda}/quick-payment", ['amount' => $valor, 'method' => $forma])->assertOk();
        $this->travel(5)->minutes();

        return (int) DB::table('transaction_payments')->where('transaction_id', $venda)->max('id');
    };
    $this->primeiro = fn (int $venda): int => (int) DB::table('transaction_payments')->where('transaction_id', $venda)->min('id');
    $this->apagar = function (string $quem, int $pagamento): void {
        $this->loja->como($this->{'da'.$quem});
        $this->delete("/payments/{$pagamento}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    };
    $this->mudar = function (string $quem, int $pagamento, string $valor, string $forma): void {
        $this->loja->como($this->{'da'.$quem});
        $this->put("/payments/{$pagamento}", ['amount' => $valor, 'method' => $forma, 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect()->assertSessionHas('status.success', true);
    };
    /** O que cada gaveta tem, por forma. */
    $this->gaveta = fn (int $turno): array => DB::table('cash_register_transactions')->where('cash_register_id', $turno)->whereNotNull('transaction_id')->groupBy('pay_method')->orderBy('pay_method')
        ->selectRaw("pay_method, SUM(IF(type = 'credit', amount, -1 * amount)) as v")->pluck('v', 'pay_method')->map(fn ($v) => round((float) $v, 2))->filter()->all();
    $this->pares = function (): array {
        $this->loja->como($this->dona);
        $manifesto = public_path('build-inertia/manifest.json');
        $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1'])
            ->get('/loja/acerto-entre-lojas')->assertOk()->json('props');
        $this->flushHeaders();

        // Par zerado segue na tela, com as linhas que se anularam; aqui interessa só quem deve.
        return array_values(array_filter(array_map(fn ($p) => [$p['deve'], $p['recebe'], (float) $p['valor']], $props['resumo']['pares']), fn ($p) => $p[2] > 0));
    };
});

it('UC-VLOJ-787 · venda da A recebida nos dois caixas: apagar os 40 da A não tira nada da gaveta da B, e a B deve os 60', function (bool $porLoja, string $quemApaga) {
    foreach (['crediario', 'acerto_entre_lojas'] as $r) {
        ($this->regra)($r);
    }
    ($this->regra)('caixa_por_loja', $porLoja);
    [$a, $b] = [($this->abrir)('A'), ($this->abrir)('B')];
    $venda = ($this->vender)('A', $this->a, ['cash' => 40]);
    $daB = ($this->receber)('B', $venda, 60);
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['cash' => 40.0], ['cash' => 60.0]])->and(($this->pares)())->toBe([['Loja B', 'Loja A', 60.0]]);

    ($this->apagar)($quemApaga, ($this->primeiro)($venda));
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([[], ['cash' => 60.0]])->and(($this->pares)())->toBe([['Loja B', 'Loja A', 60.0]]);

    ($this->apagar)('B', $daB);
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([[], []])->and(($this->pares)())->toBe([]);
})->with(['caixa por loja' => [true, 'A'], 'sem caixa por loja' => [false, 'A'], 'quem apaga é a pessoa da B' => [true, 'B']]);

it('UC-VLOJ-788 · mudar o valor ou a forma mexe só no caixa em que aquele pagamento entrou', function () {
    ($this->regra)('crediario');
    [$a, $b] = [($this->abrir)('A'), ($this->abrir)('B')];
    $venda = ($this->vender)('A', $this->a, ['card' => 40]);
    $daB = ($this->receber)('B', $venda, 50);
    $p = ($this->primeiro)($venda);

    ($this->mudar)('A', $p, '10,00', 'card');
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['card' => 10.0], ['cash' => 50.0]]);
    ($this->mudar)('B', $p, '30,00', 'cash'); // a B corrige o que a A recebeu: aumenta e troca a forma, na gaveta da A
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['cash' => 30.0], ['cash' => 50.0]]);
    ($this->mudar)('A', $daB, '20,00', 'cash');
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['cash' => 30.0], ['cash' => 20.0]]);

    // A venda volta a rascunho: cada gaveta perde só o que tinha.
    app(TurnoDoCaixa::class)->retirarVenda(Transaction::findOrFail($venda), (int) $this->daA->id);
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([[], []]);
});

it('UC-VLOJ-788 · dois pagamentos iguais no mesmo caixa: apagar um tira um só', function () {
    ($this->regra)('crediario');
    $a = ($this->abrir)('A');
    $venda = ($this->vender)('A', $this->a, ['cash' => 30]);
    ($this->receber)('A', $venda, 30);
    ($this->apagar)('A', ($this->primeiro)($venda));
    expect(($this->gaveta)($a))->toBe(['cash' => 30.0]);
    ($this->apagar)('A', ($this->primeiro)($venda));
    expect(($this->gaveta)($a))->toBe([]);
});

it('UC-VLOJ-789 · com tudo desligado, apagar o recebido no caixa zera o caixa, mesmo com outra parte recebida fora dele', function () {
    [$a, $b] = [($this->abrir)('A'), ($this->abrir)('B', $this->a)];
    $venda = ($this->vender)('A', $this->a, ['cash' => 40]);
    ($this->receber)('B', $venda, 60); // sem a chave, este não entra em caixa nenhum
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['cash' => 40.0], []]);
    ($this->apagar)('A', ($this->primeiro)($venda));
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([[], []]);
});

it('UC-VLOJ-789 · entrada recebida fora do turno e parcela recebida no caixa: apagar a parcela zera a gaveta, e ninguém deve', function () {
    foreach (['crediario', 'acerto_entre_lojas', 'caixa_por_loja'] as $r) {
        ($this->regra)($r);
    }
    $a = ($this->abrir)('A');
    $venda = ($this->vender)('A', $this->b, ['cash' => 50]); // venda da B por quem está no caixa da A: fica fora do turno
    expect(($this->gaveta)($a))->toBe([]);
    $parcela = ($this->receber)('A', $venda, 50);
    expect(($this->gaveta)($a))->toBe(['cash' => 50.0])->and(($this->pares)())->toBe([['Loja A', 'Loja B', 50.0]]);

    ($this->apagar)('A', ($this->primeiro)($venda)); // a que ficou de fora não mexe na gaveta
    expect(($this->gaveta)($a))->toBe(['cash' => 50.0]);
    ($this->apagar)('A', $parcela);
    expect(($this->gaveta)($a))->toBe([])->and(($this->pares)())->toBe([]);
});

it('UC-VLOJ-789 · com o caixa que recebeu já fechado, o acerto segue saindo do turno aberto que tem a venda', function () {
    ($this->regra)('crediario');
    [$a, $b] = [($this->abrir)('A'), ($this->abrir)('B')];
    $venda = ($this->vender)('A', $this->a, ['cash' => 40]);
    ($this->receber)('B', $venda, 60);
    $this->loja->como($this->daA);
    $this->post('/cash-register/close-register', ['user_id' => $this->daA->id, 'closing_amount' => '40,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    ($this->apagar)('B', ($this->primeiro)($venda));
    expect([($this->gaveta)($a), ($this->gaveta)($b)])->toBe([['cash' => 40.0], ['cash' => 20.0]]); // quem devolveu os 40,00 foi a gaveta aberta
});

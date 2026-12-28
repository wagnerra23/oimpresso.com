<?php

declare(strict_types=1);
// Cobre UC-VLOJ-770 a UC-VLOJ-775 (dinheiro que passa por uma loja sem ter venda na linha do turno, e mesmo assim é da outra).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDaLojaFixture as Fiscal;

/**
 * Tudo pelas rotas das telas. Três lojas de CNPJ diferente. Segundo caminho em toda leitura: a soma dos saldos é zero, e o saldo de cada
 * loja refeito pelos pares é o que a tela mostra.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulo_renegociacoes') || ! Schema::hasTable('loja_acertos_entre_lojas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0)); // dia 10: o mês corrente não vira no meio do caso
    $this->lojas = ['A' => $this->loja->loc, 'B' => EstoqueFixture::locationId($this->biz, '-ACD-B'), 'C' => EstoqueFixture::locationId($this->biz, '-ACD-C')];
    foreach (['A' => '11222333', 'B' => '22333444', 'C' => '33444555'] as $l => $raiz) {
        DB::table('business_locations')->where('id', $this->lojas[$l])->update(['name' => "Loja {$l}", 'cnpj' => Fiscal::cnpj($raiz, '0001')]);
    }
    $this->regra = fn (string $r, mixed $v = true) => app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    ($this->regra)('crediario');
    ($this->regra)('acerto_entre_lojas');
    $papel = ['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'delete_sell_payment', 'access_sell_return', 'view_cash_register',
        'close_cash_register', 'access_default_selling_price', 'access_all_locations', 'sell.delete', 'direct_sell.delete', 'financeiro.dashboard.view', 'financeiro.contas_receber.view',
        'financeiro.contas_receber.baixar', 'expense.add', 'expense.edit', 'all_expense.access', 'expense.delete', 'purchase.payments'];
    $this->pessoa = [];
    foreach (array_keys($this->lojas) as $l) {
        $this->pessoa[$l] = $this->usuarioComPermissoes($papel, $this->loja->empresa);
    }
    $this->dona = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, array_fill_keys($this->lojas, 20.0));
    $this->cliente = $this->loja->cliente('Cliente Fictícia Acordo e Sinal');
    $this->abrir = function (string ...$lojas): void {
        foreach ($lojas as $l) {
            $this->loja->como($this->pessoa[$l]);
            $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->lojas[$l]])->assertRedirect();
        }
    };
    $this->vender = function (string $l, float $valor, array $pago = []): int {
        $this->loja->como($this->pessoa[$l]);
        $id = CaixaDaLoja::vender($this, $this->lojas[$l], $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, $valor)], $valor, $pago ?: ['cash' => 0], $pago ? [] : ['pay_term_number' => 30]);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $this->receber = function (string $l, string $valor): int {
        $this->loja->como($this->pessoa[$l]);
        $this->loja->receberDivida($this->cliente, $valor)->assertSessionHas('status.success', true);

        return (int) DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('parent_id')->whereNull('transaction_id')->max('id');
    };
    $this->apagar = function (string $l, int $pagamento): void {
        $this->loja->como($this->pessoa[$l]);
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pagamento}")->assertJson(['success' => true]);
        $this->flushHeaders();
    };
    /** @param list<int> $vendas */
    $this->acordar = function (array $vendas, int $parcelas = 2, array $extra = []): void {
        $this->loja->como($this->pessoa['A']);
        $this->post('/financeiro/unificado/renegociar', $extra + ['ids' => array_map(fn (int $v) => (int) $this->loja->titulo($v)->id, $vendas), 'parcelas' => $parcelas,
            'primeiro' => now()->addDays(5)->toDateString(), 'conta_bancaria_id' => $this->loja->contaBancaria(), 'meio_pagamento' => 'dinheiro'])->assertSessionHasNoErrors();
    };
    $this->tela = function (): array {
        $this->loja->como($this->dona);
        $manifesto = public_path('build-inertia/manifest.json');
        $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1'])
            ->get('/loja/acerto-entre-lojas')->assertOk()->json('props');
        $this->flushHeaders();
        $cent = fn (float|int $v): int => (int) round($v * 100);
        $saldos = array_map(fn ($l) => $cent($l['saldo']), array_column($props['resumo']['lojas'], null, 'nome'));
        $dosPares = [];
        foreach ($props['resumo']['pares'] as $p) {
            $dosPares[$p['recebe']] = ($dosPares[$p['recebe']] ?? 0) + $cent($p['valor']);
            $dosPares[$p['deve']] = ($dosPares[$p['deve']] ?? 0) - $cent($p['valor']);
        }
        ksort($saldos);
        ksort($dosPares);
        expect(array_sum($saldos))->toBe(0)->and($dosPares)->toBe($saldos);

        return $props;
    };
    /** @return array<string, float|int> "B>A" => valor: a B deve à A */
    $this->pares = function (?array $props = null): array {
        $pares = [];
        foreach (($props ?? ($this->tela)())['resumo']['pares'] as $p) {
            $pares[substr($p['deve'], -1).'>'.substr($p['recebe'], -1)] = $p['valor'];
        }
        ksort($pares);

        return $pares;
    };
    $this->acertar = function (): int {
        $props = ($this->tela)();

        return (int) $this->postJson('/loja/acerto-entre-lojas', ['de' => $props['filtros']['de'], 'ate' => $props['filtros']['ate'], 'operacoes' => $props['fechar']['operacoes'],
            'movimentado' => $props['fechar']['movimentado']])->assertOk()->json('id');
    };
});

it('UC-VLOJ-770 · parcela de acordo da venda da A recebida na B: a B deve à A; fechada não repete, e apagada volta ao contrário', function () {
    // CONTA À MÃO: venda de 100,00 na A vira 2 × 50,00. A B recebe a 1ª → B deve à A 50,00. A 2ª entra na própria A → nada muda.
    ($this->abrir)('A', 'B');
    ($this->acordar)([($this->vender)('A', 100)]);
    $pai = ($this->receber)('B', '50,00');
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual(['B>A' => 50])->and($props['resumo']['pares'][0]['linhas'])->toHaveCount(1)
        ->and($props['resumo']['pares'][0]['linhas'][0]['tipo'])->toBe('parcela')->and($props['resumo']['pares'][0]['linhas'][0]['documento'])->toContain('cordo');
    ($this->acertar)();
    $this->travel(1)->days();
    ($this->receber)('A', '50,00');
    expect(($this->pares)())->toBe([]); // acertada, não aparece de novo
    ($this->apagar)('B', $pai);
    expect(($this->pares)())->toEqual(['A>B' => 50]);
    ($this->acertar)();
    expect(($this->pares)())->toBe([]);
});

it('UC-VLOJ-771 · acordo que junta vendas de lojas diferentes: cada uma recebe a sua parte, e os centavos fecham', function () {
    // CONTA À MÃO: 33,33 da A + 66,67 da C + 50,00 da própria B = 150,00 em 2 × 75,00. A B recebe as duas → deve 33,33 à A e 66,67 à C.
    ($this->abrir)('B');
    ($this->acordar)([($this->vender)('A', 33.33), ($this->vender)('C', 66.67), ($this->vender)('B', 50)]);
    ($this->receber)('B', '75,00');
    $meio = ($this->pares)();
    // Metade: 16,665 e 33,335. Cada parte é o centavo de baixo ou o de cima, e as três somam os 75,00 que entraram.
    expect(round($meio['B>A'], 2))->toBeIn([16.66, 16.67])->and(round($meio['B>C'], 2))->toBeIn([33.33, 33.34]);
    ($this->receber)('B', '75,00');
    expect(($this->pares)())->toEqual(['B>A' => 33.33, 'B>C' => 66.67]);
});

it('UC-VLOJ-771 · acordo do acordo e multa: a origem continua a venda, e a multa vai com ela', function () {
    // CONTA À MÃO: 100,00 da A → 2 × 50,00 → a 1ª renegociada em 1 × 50,00. Atrasa 30 dias: 2% = 1,00 e 3% ao mês = 1,50 → a B recebe 52,50.
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 3] as $r => $v) {
        ($this->regra)($r, $v);
    }
    ($this->acordar)([($this->vender)('A', 100)]);
    $primeira = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_id', $this->cliente)->where('origem_chave', 'like', 'agrupamento:%:p1')->value('id');
    $this->post('/financeiro/unificado/renegociar', ['ids' => [$primeira], 'parcelas' => 1, 'primeiro' => now()->addDays(2)->toDateString(), 'conta_bancaria_id' => $this->loja->contaBancaria(),
        'meio_pagamento' => 'dinheiro'])->assertSessionHasNoErrors();
    $this->travel(32)->days();
    ($this->abrir)('B');
    ($this->receber)('B', '52,50');
    expect((float) DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNotNull('parent_id')->sum(DB::raw('amount + acrescimo_multa + acrescimo_juros')))->toBe(52.5)
        ->and(($this->pares)())->toEqual(['B>A' => 52.5]);
});

it('UC-VLOJ-772 · adiantamento deixado na B e gasto na A: a B deve à A, sem a cliente nunca ter trocado nada', function () {
    // CONTA À MÃO: deixa 30,00 na B (sem dívida, tudo vira saldo). Compra 30,00 na A com o saldo → B deve à A 30,00.
    ($this->abrir)('B');
    ($this->receber)('B', '30,00');
    expect((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(30.0)->and(($this->pares)())->toBe([]); // parado, ninguém deve
    $venda = ($this->vender)('A', 30, ['advance' => 30]);
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual(['B>A' => 30])->and($props['resumo']['pares'][0]['linhas'][0]['tipo'])->toBe('adiantamento')
        ->and($props['resumo']['tipos'])->toHaveKey('adiantamento');
    ($this->acertar)();
    $this->travel(1)->days();
    expect(($this->pares)())->toBe([]);
    // O pagamento é apagado: o saldo volta à cliente, e a B não deve mais. No próximo período volta ao contrário.
    ($this->apagar)('A', (int) DB::table('transaction_payments')->where('transaction_id', $venda)->value('id'));
    expect((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(30.0)->and(($this->pares)())->toEqual(['A>B' => 30]);
});

it('UC-VLOJ-772 · a sobra da ficha com multa conta inteira, e o adiantamento gasto na mesma loja não conta', function () {
    // CONTA À MÃO: 100,00 da A vencida: 2% = 2,00 de multa. A B recebe 112,00 = 102,00 da A + 10,00 de saldo. Gasta 10,00 na C → B deve 102,00 à A e 10,00 à C.
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2] as $r => $v) {
        ($this->regra)($r, $v);
    }
    ($this->vender)('A', 100);
    $this->travel(31)->days();
    ($this->abrir)('B');
    ($this->receber)('B', '112,00');
    ($this->vender)('C', 10, ['advance' => 10]);
    expect(($this->pares)())->toEqual(['B>A' => 102, 'B>C' => 10]);
    ($this->receber)('B', '20,00');
    ($this->vender)('B', 20, ['advance' => 20]);
    expect(($this->pares)())->toEqual(['B>A' => 102, 'B>C' => 10]);
});

it('UC-VLOJ-773 · sinal de reserva: gasto, devolvido ou retido em outra loja, a loja do caixa que recebeu deve à outra', function () {
    // CONTA À MÃO, tudo com o sinal recebido no caixa da B e a reserva da A:
    //   20,00 vira venda na A → B deve 20,00 à A. 15,00 devolvido pelo caixa da C → B deve 15,00 à C. 10,00 retido → receita da A → B deve 10,00 à A.
    ($this->regra)('reserva_com_sinal', 7);
    ($this->abrir)('B', 'C');
    $reservar = function (string $sinal): int {
        $this->loja->como($this->pessoa['B']);
        $this->flushHeaders();
        $r = $this->postJson('/loja/pedidos', ['chave' => uniqid('res-'), 'contact_id' => $this->cliente, 'location_id' => $this->lojas['A'], 'devolver_ate' => now()->addDays(3)->toDateString(),
            'origem' => 'balcao', 'entrega' => 'retirada', 'sinal' => $sinal, 'sinal_forma' => 'dinheiro', 'itens' => [['variation_id' => $this->peca->variations[0]['variation_id'], 'quantidade' => 1, 'preco_unitario' => 80]]]);
        expect($r->status())->toBeIn([200, 201], (string) $r->getContent());

        return (int) DB::table('loja_pedidos')->where('business_id', $this->biz)->max('remessa_id');
    };
    $fazer = function (string $l, int $id, string $acao, array $dados): void {
        $this->loja->como($this->pessoa[$l]);
        $r = $this->postJson("/loja/pedidos/{$id}/{$acao}", $dados);
        expect($r->status())->toBe(200, (string) $r->getContent());
    };
    $vira = $reservar('20.00');
    expect(($this->pares)())->toBe([]);
    $fazer('A', $vira, 'concluir', ['forma' => 'prazo', 'vencimento' => now()->addDays(10)->toDateString()]);
    expect(($this->pares)())->toEqual(['B>A' => 20]);
    $volta = $reservar('15.00');
    $fazer('C', $volta, 'cancelar', ['destino' => 'devolvido', 'forma' => 'dinheiro']);
    expect(($this->pares)())->toEqual(['B>A' => 20, 'B>C' => 15]);
    $fica = $reservar('10.00');
    $fazer('A', $fica, 'cancelar', ['destino' => 'retido']);
    expect(($this->pares)())->toEqual(['B>A' => 30, 'B>C' => 15])->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);
});

it('UC-VLOJ-774 · recebido num caixa e devolvido por outro: quem ficou com o dinheiro deve a quem devolveu', function () {
    // CONTA À MÃO: a B recebe 50,00 do acordo da A e 10,00 de sobra, e fecha o turno. A C apaga tudo e devolve os 60,00 do caixa dela → a B não deve à A; deve 60,00 à C.
    ($this->abrir)('B', 'C');
    ($this->acordar)([($this->vender)('A', 50)], 1);
    $pai = ($this->receber)('B', '60,00');
    expect(($this->pares)())->toEqual(['B>A' => 50]);
    $this->loja->como($this->pessoa['B']);
    $this->post('/cash-register/close-register', ['user_id' => $this->pessoa['B']->id, 'closing_amount' => '160,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    ($this->apagar)('C', $pai);
    expect(($this->pares)())->toEqual(['B>C' => 60])->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);
});

it('UC-VLOJ-775 · sem o crediário, só com a gaveta completa: adiantamento, parcela de acordo e despesa de outra loja também contam', function () {
    // CONTA À MÃO: a B recebe 40,00 do acordo da A e 25,00 de sobra → deve 40,00 à A. A cliente gasta 25,00 na C → B deve 25,00 à C. O caixa da B paga 30,00 de luz da A → 40 − 30 = 10,00.
    DB::table('fin_recursos')->updateOrInsert(['business_id' => $this->biz, 'recurso' => 'gaveta_completa'], ['ligado' => true, 'created_at' => now(), 'updated_at' => now()]);
    ($this->acordar)([($this->vender)('A', 40)], 1);
    ($this->regra)('crediario', false);
    ($this->regra)('juros_no_crediario');
    ($this->abrir)('B');
    ($this->receber)('B', '65,00');
    // A gaveta da B conta os 65,00 uma vez, e nenhum centavo do acordo vira receita de novo no fechamento.
    expect((float) DB::table('cash_register_transactions as m')->join('cash_registers as c', 'c.id', '=', 'm.cash_register_id')->where('c.user_id', $this->pessoa['B']->id)->where('m.transaction_type', '<>', 'initial')
        ->sum(DB::raw("IF(m.type = 'credit', m.amount, -m.amount)")))->toBe(65.0);
    ($this->vender)('C', 25, ['advance' => 25]);
    expect(($this->pares)())->toEqual(['B>A' => 40, 'B>C' => 25]);
    $luz = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->lojas['A'], 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due', 'ref_no' => 'LUZ-1',
        'transaction_date' => now()->subDay(), 'final_total' => 30, 'total_before_tax' => 30, 'created_by' => $this->pessoa['A']->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->loja->como($this->pessoa['B']);
    $this->post('/payments', ['transaction_id' => $luz, 'amount' => '30,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHas('status.success', true);
    expect(($this->pares)())->toEqual(['B>A' => 10, 'B>C' => 25]);
    ($this->apagar)('B', (int) DB::table('transaction_payments')->where('transaction_id', $luz)->value('id'));
    expect(($this->pares)())->toEqual(['B>A' => 40, 'B>C' => 25]);
});

it('UC-VLOJ-786 · [T0] sem nenhuma chave a parcela do acordo recebida em outra loja não entra em turno nenhum, como antes, e a vizinha não vê acerto da outra', function () {
    ($this->acordar)([($this->vender)('A', 40)], 1);
    // A vizinha liga a chave dela: o acordo, o adiantamento e o caixa da outra empresa não aparecem lá.
    ($this->abrir)('B');
    ($this->receber)('B', '65,00');
    expect(($this->pares)())->toEqual(['B>A' => 40]);
    $viz = (int) $this->loja->vizinha->id;
    app(RegrasDaLoja::class)->definir($viz, 'acerto_entre_lojas', true);
    expect(app(\App\Services\Loja\OperacoesEntreLojas::class)->desde($viz, now()->startOfMonth()->toDateString()))->toBe([]);

    ($this->regra)('crediario', false);
    ($this->regra)('acerto_entre_lojas', false);
    DB::table('cash_register_transactions')->delete();
    $this->loja->como($this->pessoa['B']);
    $venda = CaixaDaLoja::vender($this, $this->lojas['A'], $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 30)], 30, ['cash' => 0], ['pay_term_number' => 30]);
    ($this->receber)('B', '30,00');
    expect($this->loja->situacao($venda))->toBe('paid')->and(DB::table('cash_register_transactions')->where('transaction_type', '<>', 'initial')->where('type', 'credit')->where('amount', '>', 0)->count())->toBe(0);
});

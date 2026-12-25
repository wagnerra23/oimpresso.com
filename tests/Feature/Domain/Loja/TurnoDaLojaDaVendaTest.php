<?php

declare(strict_types=1);
// Cobre UC-VLOJ-730 a UC-VLOJ-735 (o dinheiro da venda entra no turno da loja dela; a loja do turno).

use App\CashRegister;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * O percurso de 25/12/2026 (v2), com números menores, pelas rotas das telas.
 *
 * CONTA À MÃO: a pessoa abre o turno na loja 1 com 100,00. Vende 300,00 lá e 200,00 na loja 2, tudo em dinheiro. Na gaveta da loja 1
 * há 100 + 300 = 400,00. Antes o sistema esperava 600,00 e acusaria falta de 200,00.
 * Segundo caminho: a soma das linhas do turno por venda, lida de `cash_register_transactions`.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo(now()->setTime(14, 0)); // turno e "hoje" não podem cair na virada da meia-noite
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null, 'time_zone' => 'America/Sao_Paulo']);
    $this->l1 = EstoqueFixture::locationId($this->biz, '-TUR-1-'.uniqid());
    $this->l2 = EstoqueFixture::locationId($this->biz, '-TUR-2-'.uniqid());
    DB::table('business_locations')->where('id', $this->l2)->update(['name' => 'Loja Fictícia Dois']);
    $this->papel = [...CaixaDaLoja::VENDEDORA, 'sell.update', 'sell.delete', 'direct_sell.access', 'direct_sell.update', 'direct_sell.delete', 'edit_sell_payment', 'delete_sell_payment', 'view_cash_register', 'close_cash_register'];
    $this->pessoa = $this->usuarioComPermissoes($this->papel, $this->empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->l1 => 50.0, $this->l2 => 50.0]);
    CaixaDaLoja::entrar($this, $this->pessoa);
    $this->porLoja = fn (bool $liga) => app(\App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'caixa_por_loja', $liga);
    ($this->porLoja)(true);
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    /** Abre pela rota da tela e devolve o id do turno. */
    $this->abrir = function (?int $loja, string $fundo = '100,00'): int {
        $this->post('/cash-register', ['amount' => $fundo] + ($loja === null ? [] : ['location_id' => $loja]))->assertRedirect();

        return (int) CashRegister::where('user_id', auth()->id())->where('status', 'open')->value('id');
    };
    $this->vender = function (int $loja, int $qtd, array $pago = [], array $mais = []): int {
        $id = CaixaDaLoja::vender($this, $loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, $qtd, 100)], $qtd * 100, $pago ?: ['cash' => $qtd * 100], $mais);
        expect($id)->toBeGreaterThan(0, 'a venda não gravou: '.CaixaDaLoja::recusa());

        return $id;
    };
    /** O "esperado em dinheiro" da tela, conferido com a soma das linhas gravadas no turno. */
    $this->esperado = function (int $turno): float {
        $d = app(CashRegisterUtil::class)->getRegisterDetails($turno);
        $tela = round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
        $linhas = round((float) DB::table('cash_register_transactions')->where('cash_register_id', $turno)->where('pay_method', 'cash')->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")), 2);
        expect($tela)->toBe($linhas);

        return $tela;
    };
    $this->turnosDa = fn (int $venda): array => DB::table('cash_register_transactions')->where('transaction_id', $venda)->distinct()->pluck('cash_register_id')->map(fn ($v) => (int) $v)->all();
    $this->tela = function (string $url, string $so): array {
        $p = $this->get($url)->assertOk()->viewData('page');
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => $so])->assertOk()->json('props');
        $this->flushHeaders();

        return $r;
    };
});

it('UC-VLOJ-730 · venda da loja 2 não entra no turno da loja 1: não é barrada, e a tela Caixa mostra o que ficou fora', function () {
    $turno = ($this->abrir)($this->l1);
    ($this->vender)($this->l1, 3);
    expect(($this->esperado)($turno))->toBe(400.0);
    $outra = ($this->vender)($this->l2, 2);

    expect(($this->esperado)($turno))->toBe(400.0)->and(($this->turnosDa)($outra))->toBe([])
        ->and(DB::table('transactions')->where('id', $outra)->value('payment_status'))->toBe('paid')
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $outra)->sum('amount'))->toBe(200.0);
    $t = ($this->tela)('/vendas/caixa', 'turno,totalDia')['turno'];
    expect((float) $t['esperadoDinheiro'])->toBe(400.0)
        ->and(array_map(fn ($f) => [$f['loja'], $f['forma'], (float) $f['valor']], $t['foraDoTurno']))->toBe([['Loja Fictícia Dois', 'Dinheiro', 200.0]]);

    // Fecha contando a gaveta: bate. A venda da loja 2 segue contada na loja dela.
    $this->post('/cash-register/close-register', ['user_id' => $this->pessoa->id, 'closing_amount' => '400,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    $r = DB::table('cash_registers')->where('id', $turno)->first();
    expect($r->status)->toBe('close')->and((float) $r->closing_amount)->toBe(($this->esperado)($turno));
    $porLoja = array_column(($this->tela)('/vendas/caixa', 'porLoja')['porLoja'], null, 'location_id');
    expect([(float) $porLoja[$this->l1]['total'], (float) $porLoja[$this->l2]['total']])->toBe([300.0, 200.0]);
});

it('UC-VLOJ-730 · com a chave desligada, o turno aberto recebe a venda das duas lojas, como sempre foi', function () {
    ($this->porLoja)(false);
    $turno = ($this->abrir)($this->l1);
    ($this->vender)($this->l1, 3);
    $outra = ($this->vender)($this->l2, 2);
    expect(($this->esperado)($turno))->toBe(600.0)->and(($this->turnosDa)($outra))->toBe([$turno])
        ->and(($this->tela)('/vendas/caixa', 'turno')['turno']['foraDoTurno'])->toBe([]);
    $this->delete('/payments/'.(int) DB::table('transaction_payments')->where('transaction_id', $outra)->value('id'), [], $this->ajax)->assertOk();
    expect(($this->esperado)($turno))->toBe(400.0);
});

it('UC-VLOJ-731 · com turno aberto na loja da venda, o dinheiro entra nele; editar, apagar e excluir acham o mesmo turno', function () {
    $um = ($this->abrir)($this->l1);
    // Turno antigo da mesma pessoa, na loja 2: hoje a tela não abre dois, mas o banco pode ter.
    $dois = (int) CashRegister::create(['business_id' => $this->biz, 'user_id' => $this->pessoa->id, 'location_id' => $this->l2, 'status' => 'open'])->id;
    $venda = ($this->vender)($this->l2, 2);
    expect(($this->turnosDa)($venda))->toBe([$dois])->and(($this->esperado)($dois))->toBe(200.0)->and(($this->esperado)($um))->toBe(100.0);

    // 200,00 em dinheiro viram 150,00: saem 50,00 do turno da loja 2. Quem corrige é a gerente, com o turno dela na loja 1.
    $gerente = $this->usuarioComPermissoes($this->papel, $this->empresa);
    CaixaDaLoja::entrar($this, $gerente);
    $dela = ($this->abrir)($this->l1);
    $pagamento = (int) DB::table('transaction_payments')->where('transaction_id', $venda)->value('id');
    $this->put("/payments/{$pagamento}", ['amount' => '150,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect();
    expect([($this->esperado)($dois), ($this->esperado)($um), ($this->esperado)($dela)])->toBe([150.0, 100.0, 100.0]);
    $this->delete("/payments/{$pagamento}", [], $this->ajax)->assertOk();
    expect([($this->esperado)($dois), ($this->esperado)($um), ($this->esperado)($dela)])->toBe([0.0, 100.0, 100.0]);
    $this->delete("/pos/{$venda}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    expect(DB::table('cash_register_transactions')->where('transaction_id', $venda)->exists())->toBeFalse()->and(($this->esperado)($dela))->toBe(100.0);

    // Venda que ficou fora do turno segue fora ao trocar a forma ou apagar o pagamento.
    CashRegister::whereKey($dois)->delete();
    CaixaDaLoja::entrar($this, $this->pessoa);
    $fora = ($this->vender)($this->l2, 1);
    $p = (int) DB::table('transaction_payments')->where('transaction_id', $fora)->value('id');
    $this->put("/payments/{$p}", ['amount' => '80,00', 'method' => 'card', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect();
    $this->delete("/payments/{$p}", [], $this->ajax)->assertOk();
    expect(($this->turnosDa)($fora))->toBe([])->and(($this->esperado)($um))->toBe(100.0);
});

it('UC-VLOJ-731 · turno da loja da venda já fechado: o acerto não cai na gaveta de outra loja, e na mesma loja segue como era', function () {
    $um = ($this->abrir)($this->l1);
    $venda = ($this->vender)($this->l1, 1);
    $this->post('/cash-register/close-register', ['user_id' => $this->pessoa->id, 'closing_amount' => '200,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    $pagamento = (int) DB::table('transaction_payments')->where('transaction_id', $venda)->value('id');
    $mudar = fn (string $valor) => $this->put("/payments/{$pagamento}", ['amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect();

    $naDois = ($this->abrir)($this->l2);
    $mudar('90,00');
    expect(($this->esperado)($um))->toBe(200.0)->and(($this->esperado)($naDois))->toBe(100.0);

    $this->post('/cash-register/close-register', ['user_id' => $this->pessoa->id, 'closing_amount' => '100,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    $naUm = ($this->abrir)($this->l1);
    $mudar('70,00'); // a venda tem 100 no turno fechado e recebeu 70: saem 30 da gaveta da loja dela
    expect(($this->esperado)($naUm))->toBe(70.0)->and(($this->esperado)($um))->toBe(200.0);
});

it('UC-VLOJ-732 · PDV antigo: a mesma regra ao vender, editar e voltar a rascunho', function () {
    $pdv = ['is_direct_sale' => 0];
    $um = ($this->abrir)($this->l1);
    $daUm = ($this->vender)($this->l1, 1, [], $pdv);
    $daDois = ($this->vender)($this->l2, 2, [], $pdv);
    expect(($this->esperado)($um))->toBe(200.0)->and(($this->turnosDa)($daDois))->toBe([]);

    $util = app(CashRegisterUtil::class);
    $venda = fn (int $id) => App\Transaction::where('business_id', $this->biz)->findOrFail($id);
    // Editar a da loja 2 com o turno da loja 1 não traz nada; a da loja 1 acerta: de 100 para 60, saem 40.
    $util->updateSellPayments('final', $venda($daDois), [['method' => 'cash', 'amount' => 150]]);
    $util->updateSellPayments('final', $venda($daUm), [['method' => 'cash', 'amount' => 60]]);
    expect(($this->esperado)($um))->toBe(160.0)->and(($this->turnosDa)($daDois))->toBe([]);

    // Outro dia, com o turno aberto na loja 2: editar a venda de ontem não põe os 200,00 na gaveta de hoje.
    $this->post('/cash-register/close-register', ['user_id' => $this->pessoa->id, 'closing_amount' => '160,00', 'total_card_slips' => 0, 'total_cheques' => 0])->assertRedirect();
    $this->travel(1)->days();
    $dois = ($this->abrir)($this->l2);
    $util->updateSellPayments('final', $venda($daDois), [['method' => 'cash', 'amount' => 200]]);
    expect(($this->esperado)($dois))->toBe(100.0);
    // A que foi vendida nela entra e, ao voltar a rascunho, sai.
    $nova = ($this->vender)($this->l2, 1, [], $pdv);
    expect(($this->esperado)($dois))->toBe(200.0);
    $util->refundSell($venda($nova));
    expect(($this->esperado)($dois))->toBe(100.0);
});

it('UC-VLOJ-733 · ao abrir, o turno grava a loja: a escolhida ou a única da pessoa; com várias e nenhuma escolhida fica sem loja, e recebe de todas', function () {
    $loja = fn (int $turno) => DB::table('cash_registers')->where('id', $turno)->value('location_id');
    $semEscolher = ($this->abrir)(null);
    expect($loja($semEscolher))->toBeNull();
    ($this->vender)($this->l1, 1);
    ($this->vender)($this->l2, 2);
    expect(($this->esperado)($semEscolher))->toBe(400.0); // 100 + 100 + 200, como antes

    $escolheu = $this->usuarioComPermissoes($this->papel, $this->empresa);
    CaixaDaLoja::entrar($this, $escolheu);
    expect($loja(($this->abrir)($this->l2)))->toBe($this->l2);
    // A loja do último turno vem primeiro na lista da próxima abertura.
    expect(($this->tela)('/vendas/caixa', 'locais')['locais'][0]['id'])->toBe($this->l2);

    $soDaDois = Lojas::daLoja($this->usuarioComPermissoes(array_values(array_diff($this->papel, ['access_all_locations'])), $this->empresa), [$this->l2]);
    CaixaDaLoja::entrar($this, $soDaDois);
    expect($loja(($this->abrir)(null)))->toBe($this->l2);

    // [T0] loja de outra empresa não é gravada.
    $daVizinha = EstoqueFixture::locationId((int) $this->seededSupportClientTenant()->id, '-TUR-V');
    $outra = $this->usuarioComPermissoes($this->papel, $this->empresa);
    CaixaDaLoja::entrar($this, $outra);
    expect($loja(($this->abrir)($daVizinha)))->toBeNull();

    // /financeiro/caixa mostra a loja do turno, e o traço só no que abriu sem loja.
    CaixaDaLoja::entrar($this, $this->pessoa);
    $caixas = array_column($this->get('/financeiro/caixa?limit=200')->assertOk()->viewData('page')['props']['caixas'], null, 'id');
    $nome = (string) DB::table('business_locations')->where('id', $this->l2)->value('name');
    $daDois = (int) DB::table('cash_registers')->where('user_id', $escolheu->id)->value('id');
    expect([$caixas[$daDois]['location_name'], $caixas[$daDois]['location_id'], $caixas[$semEscolher]['location_name']])->toBe([$nome, $this->l2, '—']);
});

it('UC-VLOJ-734 · empresa de uma loja só: com ou sem a loja gravada no turno, os números são idênticos', function () {
    $roteiro = function (bool $semLoja): array {
        $quem = $this->usuarioComPermissoes($this->papel, $this->empresa);
        CaixaDaLoja::entrar($this, $quem);
        $turno = ($this->abrir)($this->l1);
        if ($semLoja) { // como era gravado antes
            DB::table('cash_registers')->where('id', $turno)->update(['location_id' => null]);
        }
        $n = [];
        $foto = function () use (&$n, $turno) {
            $n[] = ($this->esperado)($turno);
            $n[] = collect((array) app(CashRegisterUtil::class)->getRegisterDetails($turno)->getAttributes())->only(['total_sale', 'total_refund', 'total_card', 'total_cash', 'total_expense'])->map(fn ($v) => (float) $v)->all();
        };
        $a = ($this->vender)($this->l1, 2, ['cash' => 150, 'card' => 50]);
        $foto();
        $b = ($this->vender)($this->l1, 1, [], ['is_direct_sale' => 0]);
        $foto();
        $p = (int) DB::table('transaction_payments')->where('transaction_id', $a)->where('method', 'cash')->value('id');
        $this->put("/payments/{$p}", ['amount' => '120,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect();
        $foto();
        app(CashRegisterUtil::class)->updateSellPayments('final', App\Transaction::findOrFail($b), [['method' => 'card', 'amount' => 100]]);
        $foto();
        $this->delete("/payments/{$p}", [], $this->ajax)->assertOk();
        $foto();
        ($this->vender)($this->l1, 1, ['cash' => 0], ['pay_term_number' => 30]);
        $foto();

        return $n;
    };
    $antes = $roteiro(true);
    // 100 + 150 = 250; + 100 = 350; 150 → 120 = 320; dinheiro vira cartão = 220; apagados os 120 = 100; a prazo não entra.
    expect(array_values(array_filter($antes, 'is_float')))->toBe([250.0, 350.0, 320.0, 220.0, 100.0, 100.0])->and($roteiro(false))->toBe($antes);
});

it('UC-VLOJ-735 · gaveta completa: conta antiga da loja 2 recebida no balcão da loja 1 entra no turno de quem recebeu; a venda nova da loja 2 segue fora', function () {
    app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($this->biz, 'gaveta_completa', true, (int) $this->pessoa->id);
    [$daUm, $daDois] = [($this->vender)($this->l1, 1, ['cash' => 0], ['pay_term_number' => 30]), ($this->vender)($this->l2, 2, ['cash' => 0], ['pay_term_number' => 30])];
    $turno = ($this->abrir)($this->l1);
    $receber = fn (int $venda, string $valor) => $this->post('/payments', ['transaction_id' => $venda, 'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']);
    $receber($daUm, '40,00');
    $receber($daDois, '50,00');
    // CONTA À MÃO: 100 de fundo + 40 da loja 1 + 50 da loja 2, tudo na gaveta da loja 1 = 190,00.
    expect((float) DB::table('transaction_payments')->where('transaction_id', $daDois)->sum('amount'))->toBe(50.0)->and(($this->esperado)($turno))->toBe(190.0)
        ->and(($this->turnosDa)($daDois))->toBe([$turno]);

    // Pela ficha, 210,00 pagam os 60,00 da loja 1 e os 150,00 da loja 2: 190 + 210 = 400,00.
    $this->post('/payments/pay-contact-due', ['contact_id' => $this->cliente, 'due_payment_type' => 'sell', 'amount' => '210,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    expect(DB::table('transactions')->whereIn('id', [$daUm, $daDois])->pluck('payment_status')->unique()->all())->toBe(['paid'])->and(($this->esperado)($turno))->toBe(400.0);
    expect(($this->tela)('/vendas/caixa', 'turno')['turno']['foraDoTurno'])->toBe([]);

    // Venda nova, feita e paga na loja 2: o dinheiro ficou lá.
    ($this->vender)($this->l2, 1);
    expect(($this->esperado)($turno))->toBe(400.0)
        ->and(array_map(fn ($f) => [$f['forma'], (float) $f['valor']], ($this->tela)('/vendas/caixa', 'turno')['turno']['foraDoTurno']))->toBe([['Dinheiro', 100.0]]);

    // Apagar o recebimento de 50,00 da loja 2 tira da gaveta em que ele entrou.
    $p = (int) DB::table('transaction_payments')->where('transaction_id', $daDois)->where('amount', 50)->value('id');
    $this->delete("/payments/{$p}", [], $this->ajax)->assertOk();
    expect(($this->esperado)($turno))->toBe(350.0);
});

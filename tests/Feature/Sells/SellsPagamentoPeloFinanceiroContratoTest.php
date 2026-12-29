<?php
// @covers-us US-SELL-084
// @covers-us US-SELL-035

declare(strict_types=1);

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * UC-SH-19 — a baixa feita no Financeiro marca a venda paga (ou paga em parte) no núcleo, sem inventar
 * dinheiro. Contrato: resources/js/Pages/Sells/Index.casos.md UC-SH-19.
 *
 * Antes: POST /financeiro/unificado/{id}/baixar gravava `fin_titulo_baixas` e a venda seguia
 * `payment_status = due` (o núcleo só olha `transaction_payments`); a lista de vendas e o Financeiro
 * discordavam (GraficaVirtualJornadaTest, passo 8). Agora `PagamentoDaVendaPeloFinanceiro` grava só a
 * situação, pela mais avançada entre Financeiro e núcleo, e o recálculo do núcleo não a desfaz.
 *
 * ⚠️ Eixo VALOR — números à mão, venda de 60,00 com título de 60,00:
 *   baixa de 60,00 → paid · Σ baixas 60,00 · Σ pagamentos da venda 0,00 (nenhum pagamento inventado)
 *   baixa de 25,00 → partial · o título cai para 60,00 − 25,00 = 35,00 e o filho quitado leva 25,00;
 *     recalcular no núcleo não devolve o título a 60,00 (o recebível não conta duas vezes)
 *   estorno da baixa de 25,00 (−25,00) → Σ baixas 0,00 → due
 *   20,00 pagos no núcleo (já viraram baixa) + baixa de 40,00 → paid · Σ baixas 60,00 (não 80,00) ·
 *     Σ pagamentos 20,00
 * UC-SH-32 (o Histórico da venda) usa a mesma venda; só lê.
 * Tenants: 98 (canônico, ADR 0358) × outro business semeado. Nunca biz=4 nem biz=1.
 * Não roda local (proibicoes.md): lane sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class, WithSeededTenant::class);

function ppfUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'PPF', 'username' => 'ppf_'.uniqid(), 'password' => bcrypt('ci'),
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($id);
}

/** Venda final a prazo, gravada direto (sem observer: o título é posto à mão, como o Financeiro o deixaria). */
function ppfVenda(int $bizId, int $userId, float $total = 60.0): int
{
    return (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'PPF-'.substr(uniqid(), -8), 'transaction_date' => now(), 'total_before_tax' => $total,
        'final_total' => $total, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ppfTitulo(int $bizId, int $vendaId, int $userId, float $total = 60.0, float $aberto = 60.0, string $status = 'aberto'): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $bizId, 'numero' => 'PPF-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => $status,
        'valor_total' => $total, 'valor_aberto' => $aberto, 'moeda' => 'BRL', 'emissao' => now()->toDateString(),
        'vencimento' => now()->addDays(10)->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'venda', 'origem_id' => $vendaId, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ppfBaixa(int $bizId, int $tituloId, int $userId, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(array_merge([
        'business_id' => $bizId, 'titulo_id' => $tituloId, 'valor_baixa' => $valor, 'data_baixa' => now()->toDateString(),
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => $userId,
    ], $extra));
}

/** A baixa pela rota real, com a sessão montada pelo SetSessionData como em produção. */
function ppfBaixar($t, User $user, int $tituloId, string $valor)
{
    session()->forget(['user', 'business']);

    return $t->actingAs($user)->post("/financeiro/unificado/{$tituloId}/baixar", ['valor_baixa' => $valor, 'meio_pagamento' => 'pix']);
}

function ppfSituacao(int $bizId, int $vendaId): string
{
    return (string) DB::table('transactions')->where('business_id', $bizId)->where('id', $vendaId)->value('payment_status');
}

function ppfSomaBaixasDaVenda(int $bizId, int $tituloId): float
{
    $ids = DB::table('fin_titulos')->where('business_id', $bizId)->where('titulo_pai_id', $tituloId)->pluck('id')->push($tituloId)->all();

    return round((float) DB::table('fin_titulo_baixas')->where('business_id', $bizId)->whereIn('titulo_id', $ids)->sum('valor_baixa'), 2);
}

function ppfPagamentosDaVenda(int $bizId, int $vendaId): array
{
    $q = DB::table('transaction_payments')->where('business_id', $bizId)->where('transaction_id', $vendaId);

    return ['linhas' => (clone $q)->count(), 'soma' => round((float) $q->sum('amount'), 2)];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente — roda na lane sells-pest.yml.');
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_contas_bancarias', 'transaction_payments'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Schema do Financeiro ausente ({$tabela}) — roda na lane sells-pest.yml.");
        }
    }
    if (! Route::has('financeiro.unificado.baixar')) {
        $this->markTestSkipped('Rota da baixa do Financeiro ausente nesta lane.');
    }
    $this->biz = EstoqueFixture::businessId();
    expect($this->biz)->toBe(98);
    // A "outra empresa" é o cliente fictício biz=99 (ADR 0101), criado se faltar. O 2º business semeado
    // da lane é o biz=1, que não entra em fixture.
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    expect($this->outra)->toBe(99);

    $this->dono = EstoqueFixture::userId($this->biz);
    if (! DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->whereNull('deleted_at')->exists()) {
        $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'PPF-'.uniqid(), 'account_number' => '998',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
            'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '9'.str_pad((string) random_int(0, 10 ** 12), 13, '0'),
            'beneficiario_razao_social' => 'Teste PPF', 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->financeiro = ppfUsuario($this->biz, ['direct_sell.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
    $this->venda = ppfVenda($this->biz, $this->dono);
    $this->titulo = ppfTitulo($this->biz, $this->venda, $this->dono);
    $this->situacao = app(PagamentoDaVendaPeloFinanceiro::class);
});

it('UC-SH-19 · baixa cheia no Financeiro deixa a venda paga no núcleo, sem pagamento inventado', function () {
    expect(ppfSituacao($this->biz, $this->venda))->toBe('due');

    ppfBaixar($this, $this->financeiro, $this->titulo, '60.00')->assertSessionHasNoErrors()->assertRedirect();
    expect(session('error'))->toBeNull();

    expect(ppfSituacao($this->biz, $this->venda))->toBe('paid')
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(60.0)            // 1º caminho: o Financeiro
        ->and(ppfPagamentosDaVenda($this->biz, $this->venda))->toBe(['linhas' => 0, 'soma' => 0.0]); // nada lançado na venda
    // O título recebido segue quitado (a gravação da situação não dispara a re-sincronização que o cancelaria).
    $t = DB::table('fin_titulos')->where('id', $this->titulo)->first(['status', 'valor_aberto', 'valor_total']);
    expect($t->status)->toBe('quitado')->and((float) $t->valor_aberto)->toBe(0.0)->and((float) $t->valor_total)->toBe(60.0);

    // Idempotente, e o recálculo do núcleo (editar a venda, mexer num pagamento) não a devolve a `due`.
    expect($this->situacao->sincronizarDoTitulo($this->biz, $this->titulo))->toBe('paid');
    expect(app(TransactionUtil::class)->updatePaymentStatus($this->venda, 60.0))->toBe('paid');
    expect(ppfSituacao($this->biz, $this->venda))->toBe('paid');
});

it('UC-SH-19 · baixa parcial deixa a venda paga em parte, e recalcular no núcleo não infla o título', function () {
    ppfBaixar($this, $this->financeiro, $this->titulo, '25.00')->assertSessionHasNoErrors()->assertRedirect();

    expect(ppfSituacao($this->biz, $this->venda))->toBe('partial')
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(25.0)
        ->and(ppfPagamentosDaVenda($this->biz, $this->venda)['linhas'])->toBe(0);
    $t = DB::table('fin_titulos')->where('id', $this->titulo)->first(['valor_total', 'valor_aberto']);
    expect((float) $t->valor_total)->toBe(35.0)->and((float) $t->valor_aberto)->toBe(35.0); // 60,00 − 25,00 à mão

    // O núcleo recalcula pelos pagamentos (nenhum) e daria `due`; a situação do Financeiro fica, nada
    // muda na venda e a re-sincronização do título não roda — o original segue com 35,00, não volta a 60,00.
    expect(app(TransactionUtil::class)->updatePaymentStatus($this->venda, 60.0))->toBe('partial');
    $t = DB::table('fin_titulos')->where('id', $this->titulo)->first(['valor_total', 'valor_aberto']);
    expect((float) $t->valor_total)->toBe(35.0)->and((float) $t->valor_aberto)->toBe(35.0);

    // O restante pela mesma rota: paga.
    ppfBaixar($this, $this->financeiro, $this->titulo, '35.00')->assertSessionHasNoErrors()->assertRedirect();
    expect(ppfSituacao($this->biz, $this->venda))->toBe('paid')
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(60.0);
});

it('UC-SH-19 · estorno da baixa devolve a venda a "a receber"', function () {
    // O Financeiro não tem rota de estorno da baixa manual; o estorno é append-only (linha negativa com
    // estorno_de_id, como o TituloAutoService grava). Depois dele, recalcular a venda volta a situação.
    ppfBaixar($this, $this->financeiro, $this->titulo, '25.00')->assertRedirect();
    expect(ppfSituacao($this->biz, $this->venda))->toBe('partial');

    $filho = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('titulo_pai_id', $this->titulo)->value('id');
    $baixa = DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->where('titulo_id', $filho)->first(['id', 'valor_baixa']);
    ppfBaixa($this->biz, $filho, $this->dono, -1 * (float) $baixa->valor_baixa, ['estorno_de_id' => $baixa->id]);

    expect($this->situacao->sincronizarDoTitulo($this->biz, $filho))->toBe('due')   // sobe do filho até a venda
        ->and(ppfSituacao($this->biz, $this->venda))->toBe('due')
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(0.0);
    // E sem baixa que a sustente, o núcleo decide como sempre.
    expect(app(TransactionUtil::class)->updatePaymentStatus($this->venda, 60.0))->toBe('due');
});

it('UC-SH-19 [T0] · título e venda de outra empresa nunca são tocados', function () {
    $donoOutra = EstoqueFixture::userId($this->outra);
    $alheia = ppfVenda($this->outra, $donoOutra);
    $tituloAlheio = ppfTitulo($this->outra, $alheia, $donoOutra, 60.0, 0.0, 'quitado');
    ppfBaixa($this->outra, $tituloAlheio, $donoOutra, 60.0);

    // Com o business desta empresa, o título e a venda da outra não existem.
    expect($this->situacao->sincronizarDoTitulo($this->biz, $tituloAlheio))->toBeNull()
        ->and($this->situacao->sincronizar($this->biz, $alheia))->toBeNull()
        ->and(ppfSituacao($this->outra, $alheia))->toBe('due');

    // Um título gravado à força na outra empresa com o id DESTA venda, quitado, não a marca paga.
    $forcado = ppfTitulo($this->outra, $this->venda, $donoOutra, 60.0, 0.0, 'quitado');
    ppfBaixa($this->outra, $forcado, $donoOutra, 60.0);
    expect($this->situacao->sincronizar($this->biz, $this->venda))->toBe('due')
        ->and(ppfSituacao($this->biz, $this->venda))->toBe('due');

    // A baixa pela rota, de quem é desta empresa, no título da outra: 404 e nada muda lá.
    ppfBaixar($this, $this->financeiro, $tituloAlheio, '60.00')->assertNotFound();
    expect(ppfSituacao($this->outra, $alheia))->toBe('due');

    // Controle positivo: a baixa no título desta empresa marca a venda daqui.
    ppfBaixar($this, $this->financeiro, $this->titulo, '60.00')->assertRedirect();
    expect(ppfSituacao($this->biz, $this->venda))->toBe('paid')
        ->and(ppfSituacao($this->outra, $alheia))->toBe('due');
});

it('UC-SH-19 · o que foi pago no núcleo não conta duas vezes', function () {
    // 20,00 pagos no caixa, como o TransactionPaymentObserver deixa: o pagamento na venda e a baixa
    // dele no título (transaction_payment_id), título em 40,00, venda `partial`.
    $tp = (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $this->venda, 'amount' => 20.0, 'is_return' => 0, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->dono, 'payment_ref_no' => 'PPF-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    ppfBaixa($this->biz, $this->titulo, $this->dono, 20.0, ['transaction_payment_id' => $tp, 'idempotency_key' => 'tp_'.$tp]);
    DB::table('fin_titulos')->where('id', $this->titulo)->update(['valor_aberto' => 40.0, 'status' => 'parcial']);
    DB::table('transactions')->where('id', $this->venda)->update(['payment_status' => 'partial']);

    // O restante no Financeiro.
    ppfBaixar($this, $this->financeiro, $this->titulo, '40.00')->assertSessionHasNoErrors()->assertRedirect();

    expect(ppfSituacao($this->biz, $this->venda))->toBe('paid')
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(60.0)                  // 20 + 40, não 80
        ->and(ppfPagamentosDaVenda($this->biz, $this->venda))->toBe(['linhas' => 1, 'soma' => 20.0]); // só o do caixa

    // Venda paga só no núcleo (sem baixa no Financeiro além da do pagamento): a situação é a do núcleo.
    $paga = ppfVenda($this->biz, $this->dono);
    $tpPaga = (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $paga, 'amount' => 60.0, 'is_return' => 0, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->dono, 'payment_ref_no' => 'PPF-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tituloPaga = ppfTitulo($this->biz, $paga, $this->dono, 60.0, 0.0, 'cancelado');
    ppfBaixa($this->biz, $tituloPaga, $this->dono, 60.0, ['transaction_payment_id' => $tpPaga, 'idempotency_key' => 'tp_'.$tpPaga]);
    DB::table('transactions')->where('id', $paga)->update(['payment_status' => 'paid']);
    expect($this->situacao->sincronizar($this->biz, $paga))->toBe('paid')
        ->and(ppfPagamentosDaVenda($this->biz, $paga))->toBe(['linhas' => 1, 'soma' => 60.0]);
});

/** O que cada tela da venda diz de pago e de falta, pelas rotas reais. */
function ppfNasTelas($t, User $user, int $vendaId): array
{
    $abrir = function (string $url) use ($t, $user) {
        session()->forget(['user', 'business']);

        return $t->actingAs($user)->get($url)->assertOk();
    };
    $linha = collect($abrir('/sells-list-json?per_page=100')->json('data'))->firstWhere('id', $vendaId);
    $pagina = null;
    $abrir("/sells/{$vendaId}")->assertInertia(function ($p) use (&$pagina) {
        $pagina = $p->toArray()['props']['headline']['total_paid'];

        return $p->component('Sells/Show');
    });

    return ['lista' => (float) $linha['total_paid'], 'gaveta' => (float) $abrir("/sells/{$vendaId}/sheet-data")->json('total_paid'), 'pagina' => (float) $pagina];
}

it('UC-SH-21 · a venda recebida no Financeiro mostra o valor pago em toda tela e sai do "a receber"', function () {
    $quem = ppfUsuario($this->biz, ['direct_sell.view', 'direct_sell.access', 'sell.view', 'view_own_sell_only', 'access_all_locations', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
    DB::table('transactions')->where('id', $this->venda)->update(['created_by' => $quem->id]);
    $aReceber = fn (): float => round((float) app(TransactionUtil::class)->getSellTotals($this->biz, null, null, null, $quem->id)['invoice_due'], 2);

    expect(ppfNasTelas($this, $quem, $this->venda))->toBe(['lista' => 0.0, 'gaveta' => 0.0, 'pagina' => 0.0])
        ->and($aReceber())->toBe(60.0);

    // 25,00 de 60,00: falta 35,00.
    ppfBaixar($this, $quem, $this->titulo, '25.00')->assertSessionHasNoErrors()->assertRedirect();
    expect(ppfNasTelas($this, $quem, $this->venda))->toBe(['lista' => 25.0, 'gaveta' => 25.0, 'pagina' => 25.0])
        ->and($aReceber())->toBe(35.0);

    // O resto: nada falta, e nenhum pagamento foi inventado na venda.
    ppfBaixar($this, $quem, $this->titulo, '35.00')->assertSessionHasNoErrors()->assertRedirect();
    expect(ppfNasTelas($this, $quem, $this->venda))->toBe(['lista' => 60.0, 'gaveta' => 60.0, 'pagina' => 60.0])
        ->and($aReceber())->toBe(0.0)
        ->and(ppfPagamentosDaVenda($this->biz, $this->venda)['linhas'])->toBe(0);
});

it('UC-SH-21 · o pago no caixa não conta duas vezes, e baixa sem dinheiro não vira pago', function () {
    // 20,00 no caixa, que o observer espelha como baixa do título: pago 20,00, não 40,00.
    $tp = (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $this->venda, 'amount' => 20.0, 'is_return' => 0, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->dono, 'payment_ref_no' => 'PPF-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    ppfBaixa($this->biz, $this->titulo, $this->dono, 20.0, ['transaction_payment_id' => $tp, 'idempotency_key' => 'tp_'.$tp]);
    DB::table('transactions')->where('id', $this->venda)->update(['payment_status' => 'partial']);
    expect($this->situacao->pago($this->biz, $this->venda, 20.0))->toBe(20.0);

    // Perda de 40,00: quita o título, mas o cliente não pagou.
    ppfBaixa($this->biz, $this->titulo, $this->dono, 40.0, ['meio_pagamento' => 'perda']);
    expect($this->situacao->pago($this->biz, $this->venda, 20.0))->toBe(20.0);

    $vendas = fn (int $biz) => \App\Transaction::where('transactions.business_id', $biz)->where('transactions.id', $this->venda);
    expect($this->situacao->recebidoSoNoFinanceiro($this->biz, $vendas($this->biz)))->toBe(0.0);

    // 15,00 em Pix no Financeiro: esses, sim, entram. E a outra empresa não os vê [T0].
    ppfBaixa($this->biz, $this->titulo, $this->dono, 15.0);
    expect($this->situacao->pago($this->biz, $this->venda, 20.0))->toBe(35.0)
        ->and($this->situacao->recebidoSoNoFinanceiro($this->biz, $vendas($this->biz)))->toBe(15.0)
        ->and($this->situacao->pago($this->outra, $this->venda, 20.0))->toBe(20.0)
        ->and($this->situacao->recebidoSoNoFinanceiro($this->outra, $vendas($this->biz)))->toBe(0.0);
});

it('UC-SH-21 · a lista, a Caixa do dia, a Visão geral e o relatório somam o mesmo "a receber" dos títulos do Financeiro', function () {
    // Devolução que abate a parcela da venda (a outra forma cria conta a pagar e não mexe no que a venda deve).
    config(['financeiro.devolucao_a_pagar_desde' => '2999-01-01']);
    $dia = '2031-05-10';
    $quem = ppfUsuario($this->biz, ['direct_sell.view', 'direct_sell.access', 'sell.view', 'access_all_locations', 'dashboard.data',
        'purchase_n_sell_report.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
    $loja = DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    $vender = fn (float $total) => \App\Transaction::create(['business_id' => $this->biz, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'invoice_no' => 'PPF-'.uniqid(), 'transaction_date' => $dia.' 10:00:00', 'total_before_tax' => $total,
        'final_total' => $total, 'created_by' => $quem->id]);
    $titulo = fn ($venda) => (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda->id)
        ->where('status', '!=', 'cancelado')->orderBy('id')->value('id');
    $noCaixa = function ($venda, float $valor) use ($quem): void {
        \App\TransactionPayment::create(['business_id' => $this->biz, 'transaction_id' => $venda->id, 'amount' => $valor, 'method' => 'cash', 'is_return' => 0,
            'paid_on' => now(), 'created_by' => $quem->id, 'payment_ref_no' => 'PPF-'.uniqid()]);
        app(TransactionUtil::class)->updatePaymentStatus($venda->id, (float) $venda->final_total);
    };
    $noFinanceiro = function ($venda, string $valor) use ($quem, $titulo): void {
        ppfBaixar($this, $quem, $titulo($venda), $valor)->assertSessionHasNoErrors()->assertRedirect();
        expect(session('error'))->toBeNull();
    };

    $noCaixa($vender(100.0), 100.0);                                    // à vista:        falta  0,00
    $noFinanceiro($vender(60.0), '25.00');                              // parcial:        falta 35,00
    $noFinanceiro($vender(40.0), '40.00');                              // recebida:       falta  0,00
    $estornada = $vender(80.0);
    $noFinanceiro($estornada, '80.00');
    app(\Modules\Financeiro\Services\Recursos\DesfazerBaixa::class)->desfazer($this->biz, $titulo($estornada), 'teste', $quem->id); // falta 80,00
    $mista = $vender(90.0);
    $noCaixa($mista, 30.0);
    $noFinanceiro($mista, '40.00');                                     // caixa e Pix:    falta 20,00
    $devolvida = $vender(50.0);                                         // devolvida em 20: a venda diz 50,00 e o título, 30,00
    \App\Transaction::create(['business_id' => $this->biz, 'location_id' => $loja, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'PPFR-'.uniqid(), 'transaction_date' => $dia.' 11:00:00', 'total_before_tax' => 20.0, 'final_total' => 20.0,
        'return_parent_id' => $devolvida->id, 'created_by' => $quem->id]);

    $falta = 0.0 + 35.0 + 0.0 + 80.0 + 20.0 + 50.0; // 185,00, à mão
    $abrir = function (string $url, array $cabecalho = []) use ($quem) {
        session()->forget(['user', 'business']);

        return $this->actingAs($quem)->get($url, $cabecalho)->assertOk();
    };
    $props = function (string $url) use ($abrir): array {
        $lidas = [];
        $abrir($url)->assertInertia(function ($p) use (&$lidas) {
            $lidas = $p->toArray()['props'];

            return $p;
        });

        return $lidas;
    };

    $lista = $abrir("/sells-list-json?per_page=100&date_from={$dia}&date_to={$dia}")->json();
    expect(count($lista['data']))->toBe(6)
        ->and(round((float) $lista['totals']['sum_due'], 2))->toBe($falta)
        ->and(round(collect($lista['data'])->sum(fn ($v) => max(0, $v['final_total'] - $v['total_paid'])), 2))->toBe($falta);
    expect(round((float) $props("/home?from={$dia}&to={$dia}")['totals']['invoice_due'], 2))->toBe($falta);
    $relatorio = $abrir("/reports/purchase-sell?start_date={$dia}&end_date={$dia}", ['X-Requested-With' => 'XMLHttpRequest'])->json();
    expect(round((float) $relatorio['sell']['invoice_due'], 2))->toBe($falta);
    $pagina = $this->actingAs($quem)->get("/vendas/caixa?date={$dia}")->assertOk();
    $pagina->assertInertia(fn ($p) => $p->loadDeferredProps('dia', fn ($d) => $d->where('aReceberDia', fn ($v) => round((float) $v, 2) === $falta)));

    // O outro caminho: os títulos em aberto dessas vendas. Só a devolução separa os dois, no valor dela.
    $vendas = \App\Transaction::where('business_id', $this->biz)->where('type', 'sell')->whereDate('transaction_date', $dia)->pluck('id');
    $aberto = round((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->whereIn('origem_id', $vendas)
        ->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'), 2);
    expect($aberto)->toBe(165.0)->and($aberto + (float) $relatorio['total_sell_return'])->toBe($falta);
});

it('UC-SH-21 · o recibo, a fatura, a mensagem e a ficha do cliente descontam o que entrou pelo Financeiro', function () {
    $quem = ppfUsuario($this->biz, ['direct_sell.view', 'direct_sell.access', 'sell.view', 'print_invoice', 'access_all_locations',
        'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Exemplo',
        'mobile' => '0', 'contact_id' => 'PPF'.uniqid(), 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $loja = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    $vender = function (float $total) use ($quem, $cliente, $loja): \App\Transaction {
        $id = ppfVenda($this->biz, (int) $quem->id, $total);
        DB::table('transactions')->where('id', $id)->update(['contact_id' => $cliente, 'location_id' => $loja, 'invoice_token' => 'ppf'.uniqid()]);

        return \App\Transaction::findOrFail($id);
    };
    $parcial = $vender(60.0);
    ppfBaixar($this, $quem, ppfTitulo($this->biz, (int) $parcial->id, (int) $quem->id), '25.00')->assertSessionHasNoErrors(); // falta 35,00
    $cheia = $vender(80.0);
    ppfBaixar($this, $quem, ppfTitulo($this->biz, (int) $cheia->id, (int) $quem->id, 80.0, 80.0), '80.00')->assertSessionHasNoErrors(); // falta 0,00

    // Recibo impresso: pago 25,00, falta 35,00, e a linha do recebimento.
    $util = app(TransactionUtil::class);
    $layout = \App\InvoiceLayout::where('business_id', $this->biz)->first() ?? \App\InvoiceLayout::findOrFail(DB::table('invoice_layouts')->insertGetId(
        ['business_id' => $this->biz, 'name' => 'PPF', 'paid_label' => 'Pago', 'total_due_label' => 'Falta', 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]));
    $layout->show_payments = 1;
    $recibo = function (\App\Transaction $v) use ($util, $layout, $loja): array {
        $negocio = app(\App\Utils\BusinessUtil::class)->getDetails($this->biz);

        return (array) $util->getReceiptDetails($v->id, $loja, $layout, $negocio, \App\BusinessLocation::findOrFail($loja), 'browser');
    };
    session()->forget(['user', 'business']);
    $this->actingAs($quem)->get('/sells');
    $numero = fn ($texto) => $util->num_uf(preg_replace('/[^\d.,-]/', '', (string) $texto));
    $r = $recibo($parcial);
    expect($numero($r['total_paid']))->toBe(25.0)->and($numero($r['total_due']))->toBe(35.0)
        ->and(collect($r['payments'])->pluck('method')->all())->toBe(['Recebido'])
        ->and($numero($r['payments'][0]['amount']))->toBe(25.0);
    $r = $recibo($cheia);
    expect($numero($r['total_paid']))->toBe(80.0)->and((float) $r['total_due'])->toBe(0.0);

    // Mensagem ao cliente, dívida total e lista de pessoas: só os 35,00.
    $texto = $util->replaceTags($this->biz, ['sms_body' => 'Pago {paid_amount} falta {due_amount}'], $parcial->refresh())['sms_body'];
    expect(preg_match_all('/[\d.,]*\d/', $texto, $n))->toBe(2)
        ->and($util->num_uf($n[0][0]))->toBe(25.0)->and($util->num_uf($n[0][1]))->toBe(35.0);
    expect(round((float) $util->getContactDue($cliente, $this->biz), 2))->toBe(35.0)
        ->and(\App\Services\Pessoas\PessoaVendas::saldosAbertos($this->biz, [$cliente]))->toBe([$cliente => 35.0]);

    // Link de pagamento: a venda já recebida não é cobrada de novo, e nada é lançado.
    $antes = DB::table('transaction_payments')->where('transaction_id', $cheia->id)->count();
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1])]);
    $this->post("/confirm-payment/{$cheia->invoice_token}", ['gateway' => 'stripe', 'stripeToken' => 'x'])->assertRedirect()
        ->assertSessionHas('status', fn ($s) => $s['success'] === 0 && str_contains($s['msg'], 'já está paga'));
    expect(DB::table('transaction_payments')->where('transaction_id', $cheia->id)->count())->toBe($antes);
});

// ── UC-SH-32 · o Histórico da venda ──────────────────────────────────────────

/** Quem abre a venda e vê o histórico dela. */
function ppfQuemVeOHistorico(int $bizId): User
{
    return ppfUsuario($bizId, ['direct_sell.view', 'sell.view', 'sale.history.view', 'access_all_locations']);
}

/** O dinheiro no Histórico, pela rota que a gaveta e a página da venda usam: [título, linha de baixo, cor, quem], do mais novo ao mais antigo. */
function ppfHistorico($t, User $quem, int $vendaId): \Illuminate\Support\Collection
{
    session()->forget(['user', 'business']);

    return collect($t->actingAs($quem)->getJson("/api/sells/{$vendaId}/timeline-unified")->assertOk()->json('events'))
        ->where('type', 'payment')->values();
}

function ppfLinhas(\Illuminate\Support\Collection $eventos): array
{
    $semCifrao = fn (?string $s): string => str_replace('R$ ', '', (string) $s);

    return $eventos->map(fn (array $e) => [$semCifrao($e['title']), $semCifrao($e['description']), $e['tone'], $e['user']['name']])->all();
}

it('UC-SH-32 · o recebimento pela rota do "Receber" aparece no Histórico, e desfeito aparecem os dois', function () {
    $ve = ppfQuemVeOHistorico($this->biz);
    DB::table('users')->where('id', $this->financeiro->id)->update(['first_name' => 'Rita', 'last_name' => 'do Caixa']);
    DB::table('users')->where('id', $ve->id)->update(['first_name' => 'Gil', 'last_name' => 'Gerente']);
    expect(ppfHistorico($this, $ve, $this->venda))->toHaveCount(0);

    // O relógio do banco de produção é UTC, três horas à frente da empresa: a hora da tela é a da empresa.
    $fusoDaSessao = DB::selectOne('SELECT @@session.time_zone AS f')->f;
    DB::statement("SET time_zone = '+00:00'");
    try {
        ppfBaixar($this, $this->financeiro, $this->titulo, '25.00')->assertSessionHasNoErrors()->assertRedirect(); // separa um título filho
        $eventos = ppfHistorico($this, $ve, $this->venda);
    } finally {
        DB::statement('SET time_zone = ?', [$fusoDaSessao]);
    }
    expect(ppfLinhas($eventos))->toBe([['Recebimento 25,00', 'PIX · Pelo Financeiro', 'green', 'Rita do Caixa']]);
    $hora = \Illuminate\Support\Carbon::parse($eventos[0]['occurred_at'], config('app.timezone'));
    expect(abs($hora->getTimestamp() - now()->getTimestamp()))->toBeLessThan(120);

    ppfBaixar($this, $this->financeiro, $this->titulo, '35.00')->assertSessionHasNoErrors()->assertRedirect();
    $eventos = ppfHistorico($this, $ve, $this->venda);
    // 25,00 + 35,00 = 60,00 à mão; o segundo caminho é a soma das baixas gravadas.
    expect(array_column(ppfLinhas($eventos), 0))->toBe(['Recebimento 35,00', 'Recebimento 25,00'])
        ->and(round($eventos->sum('payload.amount'), 2))->toBe(60.0)
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(60.0);

    $ultima = (int) $eventos[0]['payload']['baixa_id'];
    expect(DB::transaction(fn () => app(\Modules\Financeiro\Services\BaixaManual::class)->estornar($this->biz, $ultima, (int) $ve->id, 'Estorno de teste')))->toBeTrue();
    $eventos = ppfHistorico($this, $ve, $this->venda);
    expect(ppfLinhas($eventos))->toBe([
        ['Recebimento desfeito 35,00', 'PIX · Pelo Financeiro', 'red', 'Gil Gerente'],
        ['Recebimento 35,00', 'PIX · Pelo Financeiro', 'green', 'Rita do Caixa'],
        ['Recebimento 25,00', 'PIX · Pelo Financeiro', 'green', 'Rita do Caixa'],
    ])
        ->and(round($eventos->sum('payload.amount'), 2))->toBe(25.0) // 25,00 + 35,00 − 35,00
        ->and(ppfSomaBaixasDaVenda($this->biz, $this->titulo))->toBe(25.0);
});

it('UC-SH-32 · o que já está entre os pagamentos da venda não se repete, nem o estorno dele', function () {
    $ve = ppfQuemVeOHistorico($this->biz);
    $pagar = fn (float $valor, ?string $numero = null): int => (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $this->venda, 'amount' => $valor, 'method' => 'cash', 'is_return' => 0,
        'transaction_no' => $numero, 'paid_on' => now(), 'created_by' => $this->dono, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $baixa = fn (float $valor, array $mais = []): int => ppfBaixa($this->biz, $this->titulo, $this->dono, $valor, $mais);

    // Pago no caixa: o Financeiro espelha numa baixa com o id do pagamento.
    $doCaixa = $pagar(20);
    $espelho = $baixa(20, ['transaction_payment_id' => $doCaixa]);
    // Pagamento corrigido de 9,00 para 10,00: o espelho antigo é estornado e nasce outro.
    $corrigido = $pagar(10);
    $antigo = $baixa(9, ['transaction_payment_id' => $corrigido]);
    $baixa(-9, ['transaction_payment_id' => $corrigido, 'estorno_de_id' => $antigo]);
    $baixa(10, ['transaction_payment_id' => $corrigido]);
    // Boleto do título: lança o pagamento na venda e a baixa no título, sem o id um do outro.
    $pagar(12, 'PG-TIT-987655');
    $baixa(12, ['cobranca_id' => 987655]);
    // Quitam sem dinheiro: não são recebimento.
    $baixa(5, ['meio_pagamento' => 'perda']);
    $baixa(5, ['meio_pagamento' => 'compensacao']);
    // Só no Financeiro.
    $baixa(8);

    $titulos = array_column(ppfLinhas(ppfHistorico($this, $ve, $this->venda)), 0);
    expect($titulos)->toEqualCanonicalizing(['Pagamento 20,00', 'Pagamento 10,00', 'Pagamento 12,00', 'Recebimento 8,00']);

    // O espelho desfeito pelo Financeiro nasce sem o id do pagamento: ainda assim não vira um estorno solto.
    $baixa(-20, ['estorno_de_id' => $espelho]);
    expect(array_column(ppfLinhas(ppfHistorico($this, $ve, $this->venda)), 0))->toEqualCanonicalizing($titulos);
});

it('UC-SH-32 · multa, juros, desconto e a data de outro dia vão na linha de baixo', function () {
    $ve = ppfQuemVeOHistorico($this->biz);
    $dia = now()->subDays(9);
    $filho = ppfTitulo($this->biz, $this->venda, $this->dono, 26.67, 0, 'quitado');
    DB::table('fin_titulos')->where('id', $filho)->update(['origem' => 'manual', 'origem_id' => null, 'titulo_pai_id' => $this->titulo]);
    ppfBaixa($this->biz, $filho, $this->dono, 26.67, ['multa' => 0.53, 'juros' => 2.13, 'data_baixa' => $dia->toDateString()]);
    ppfBaixa($this->biz, $this->titulo, $this->dono, 10, ['desconto' => 1, 'meio_pagamento' => 'dinheiro']);
    ppfBaixa($this->biz, $this->titulo, $this->dono, 2, ['meio_pagamento' => 'desconto']);

    $linhas = array_map(fn (array $l) => [$l[0], $l[1]], ppfLinhas(ppfHistorico($this, $ve, $this->venda)));
    expect($linhas)->toBe([
        ['Desconto 2,00', 'Pelo Financeiro'],
        ['Recebimento 10,00', 'Dinheiro · Pelo Financeiro · menos 1,00 de desconto'],
        // À mão: 0,53 + 2,13 = 2,66.
        ['Recebimento 26,67', 'PIX · Pelo Financeiro · mais 2,66 de multa e juros · recebido em '.$dia->format('d/m/Y')],
    ]);
});

it('UC-SH-32 [T0] · baixa, título e venda de outra empresa não aparecem, e sem a permissão a rota recusa', function () {
    $ve = ppfQuemVeOHistorico($this->biz);
    // Título e filho da vizinha que apontam para a venda e o título daqui, e uma baixa dela no título daqui.
    ppfBaixa($this->outra, ppfTitulo($this->outra, $this->venda, $this->dono), $this->dono, 11);
    $filhoDeLa = ppfTitulo($this->outra, $this->venda + 1, $this->dono);
    DB::table('fin_titulos')->where('id', $filhoDeLa)->update(['origem' => 'manual', 'origem_id' => null, 'titulo_pai_id' => $this->titulo]);
    ppfBaixa($this->outra, $filhoDeLa, $this->dono, 12);
    ppfBaixa($this->outra, $this->titulo, $this->dono, 13);
    // E um estorno dela que aponta para a baixa daqui.
    $daqui = ppfBaixa($this->biz, $this->titulo, $this->dono, 14);
    ppfBaixa($this->outra, $this->titulo, $this->dono, -14, ['estorno_de_id' => $daqui]);
    expect(array_column(ppfLinhas(ppfHistorico($this, $ve, $this->venda)), 0))->toBe(['Recebimento 14,00']);

    $vendaDeLa = ppfVenda($this->outra, $this->dono);
    ppfBaixa($this->outra, ppfTitulo($this->outra, $vendaDeLa, $this->dono), $this->dono, 60);
    expect($this->situacao->historicoForaDaVenda($this->biz, $vendaDeLa))->toBe([]);
    session()->forget(['user', 'business']);
    $this->actingAs($ve)->getJson("/api/sells/{$vendaDeLa}/timeline-unified")->assertNotFound();

    session()->forget(['user', 'business']);
    $this->actingAs(ppfUsuario($this->biz, ['direct_sell.view', 'sell.view', 'access_all_locations']))
        ->getJson("/api/sells/{$this->venda}/timeline-unified")->assertForbidden();
});

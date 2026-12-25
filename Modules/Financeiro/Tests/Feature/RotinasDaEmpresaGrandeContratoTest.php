<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Contracts\PagadorBanco;
use Modules\Financeiro\Jobs\EmitirBoletoDoTituloJob;
use Modules\Financeiro\Jobs\PagarTituloNoBancoJob;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\PagamentoBanco;
use Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-101 — rotinas da empresa grande, desligadas por empresa. Empresa 98, fictícia; a vizinha é a 99. O banco é
 * simulado: nenhum boleto, Pix ou mensagem sai daqui. Valores esperados calculados à mão.
 *
 * @covers-us US-FIN-101
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->eu = rgOutro($this, ['access_all_locations', 'financeiro.contas_pagar.pagar', 'financeiro.lancamentos.create', 'expense.add']);
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

function rgOutro(object $t, array $permissoes = []): User
{
    return $t->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'financeiro.titulo.aprovar', ...$permissoes], $t->seededTenant());
}

function rgContato(object $t, string $tipo, string $nome, array $extra = []): int
{
    return (int) DB::table('contacts')->insertGetId($extra + ['business_id' => $t->biz, 'type' => $tipo, 'name' => $nome, 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function rgBaixa(object $t, int $titulo, float $valor, string $dia, array $extra = []): void
{
    DB::table('fin_titulo_baixas')->insert($extra + ['business_id' => $t->biz, 'titulo_id' => $titulo, 'conta_bancaria_id' => $t->conta, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => $dia,
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'created_by' => $t->eu->id, 'created_at' => now()]);
}

/** @return array<string, string> o resumo da prévia, por nome */
function rgResumo(object $t, string $rotina, array $dados = [], $quem = null): array
{
    return array_column(rfPrevia($t, $rotina, $dados, $quem)->assertOk()->json('resumo'), 1, 0);
}

function rgLinhas(object $t, string $rotina, array $dados = [], $quem = null): array
{
    return rfPrevia($t, $rotina, $dados, $quem)->assertOk()->json('linhas');
}

it('UC-FROT-04 · US-FIN-101 · a consulta mostra e não confirma; desligada, 404', function () {
    rfPrevia($this, 'devedores', ['por' => 'pessoa'])->assertNotFound();
    rfLigar($this, 'devedores');
    expect($this->como()->get('/financeiro/rotinas?r=devedores')->assertOk()->viewData('page')['props']['aberta']['consulta'])->toBeTrue();
    $this->como()->post('/financeiro/rotinas/devedores', ['dados' => ['por' => 'pessoa'], 'marca' => str_repeat('a', 64), 'idempotency_key' => (string) Illuminate\Support\Str::uuid()])->assertNotFound();
});

it('US-FIN-101 · quem deve: por pessoa e por cobrador, com índice de atraso e meta', function () {
    rfLigar($this, 'devedores', 'cobradores');
    DB::table('fin_titulos')->where('business_id', $this->biz)->update(['status' => 'cancelado']);
    [$ana, $bia] = [rgContato($this, 'customer', 'Ana RG'), rgContato($this, 'customer', 'Bia RG')];
    rfTitulo($this, 'receber', 300, ['cliente_id' => $ana, 'cliente_descricao' => 'Ana RG', 'vencimento' => '2031-04-05']);
    rfTitulo($this, 'receber', 100, ['cliente_id' => $ana, 'cliente_descricao' => 'Ana RG', 'vencimento' => '2031-04-30']);
    $daBia = rfTitulo($this, 'receber', 200, ['cliente_id' => $bia, 'cliente_descricao' => 'Bia RG', 'vencimento' => '2031-04-14']);
    rfTitulo($this, 'receber', 999, ['business_id' => $this->viz, 'cliente_descricao' => 'Vizinho']);
    $l = rgLinhas($this, 'devedores', ['por' => 'pessoa']);
    expect($l)->toBe([['Ana RG', 'R$ 300,00', '1', '10 dias', 'R$ 400,00', '75,0%'], ['Bia RG', 'R$ 200,00', '1', '1 dia', 'R$ 200,00', '100,0%']])
        ->and(rgResumo($this, 'devedores', ['por' => 'pessoa']))->toMatchArray(['Total vencido' => 'R$ 500,00', 'Total em aberto' => 'R$ 600,00', 'Índice de atraso' => '83,3%']);

    $cobrador = rgOutro($this);
    DB::table('users')->where('id', $cobrador->id)->update(['first_name' => 'Cobra RG', 'last_name' => null]);
    rfFazer($this, 'definir-cobrador', ['cobrador' => $cobrador->id, 'meta' => 400, 'clientes' => [$bia]])->assertSessionHas('success');
    DB::table('fin_titulos')->where('id', $daBia)->update(['valor_aberto' => 100, 'status' => 'parcial']);
    rgBaixa($this, $daBia, 100, '2031-04-15');
    $porCobrador = collect(rgLinhas($this, 'devedores', ['por' => 'cobrador']))->keyBy(0);
    expect($porCobrador['Cobra RG'])->toBe(['Cobra RG', 'R$ 100,00', '1', '1 dia', 'R$ 100,00', '100,0%', 'R$ 100,00', 'R$ 400,00 (25%)'])
        ->and($porCobrador['Sem cobrador'][1])->toBe('R$ 300,00');
    rfPrevia($this, 'definir-cobrador', ['cobrador' => $cobrador->id, 'clientes' => [rgContato($this, 'customer', 'De fora', ['business_id' => $this->viz])]])->assertStatus(422);
    foreach (['loja', 'vendedor'] as $por) {
        expect(rgResumo($this, 'devedores', ['por' => $por])['Total vencido'])->toBe('R$ 400,00');
    }
});

it('US-FIN-101 · saldo por dia passa de um dia para o outro', function () {
    rfLigar($this, 'saldo_diario');
    $a = (int) DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    DB::table('account_transactions')->where('account_id', $a)->delete();
    foreach ([['credit', 1000, '2031-03-31'], ['debit', 200, '2031-04-02'], ['credit', 50.5, '2031-04-02'], ['debit', 0.5, '2031-04-10']] as [$tipo, $valor, $dia]) {
        DB::table('account_transactions')->insert(['account_id' => $a, 'type' => $tipo, 'amount' => $valor, 'operation_date' => "{$dia} 09:00:00", 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    expect(rgLinhas($this, 'saldo-por-dia', ['conta' => $this->conta, 'mes' => '2031-04']))->toBe([
        ['02/04/2031', 'R$ 1.000,00', 'R$ 50,50', 'R$ 200,00', 'R$ 850,50'], ['10/04/2031', 'R$ 850,50', 'R$ 0,00', 'R$ 0,50', 'R$ 850,00'],
    ]);
});

it('US-FIN-101 · resultado pelo vendido e pelo recebido; por centro e por loja; provisão por faixa', function () {
    rfLigar($this, 'resultado_recebido', 'resultado_por_centro', 'provisao');
    DB::table('fin_titulos')->where('business_id', $this->biz)->update(['status' => 'cancelado', 'competencia_mes' => '2030-01']);
    DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->delete();
    [$receita, $despesa, $passivo] = [rfPlano($this, 'receita', 'Vendas RG'), rfPlano($this, 'despesa', 'Aluguel RG'), rfPlano($this, 'passivo', 'Banco RG')];
    $r = rfTitulo($this, 'receber', 1000, ['plano_conta_id' => $receita, 'valor_aberto' => 600, 'status' => 'parcial', 'vencimento' => '2031-02-20']);
    rgBaixa($this, $r, 400, '2031-04-12', ['juros' => 10]);
    $p = rfTitulo($this, 'pagar', 300, ['plano_conta_id' => $despesa]);
    rfTitulo($this, 'receber', 5000, ['plano_conta_id' => $passivo]); // empréstimo não é resultado
    $antiga = rfTitulo($this, 'receber', 70, ['plano_conta_id' => $receita, 'competencia_mes' => '2031-01', 'status' => 'quitado', 'valor_aberto' => 0]);
    rgBaixa($this, $antiga, 70, '2031-04-01');
    expect(rgResumo($this, 'resultado-recebido', ['mes' => '2031-04']))->toBe(['Resultado pelo vendido' => 'R$ 700,00', 'Resultado pelo recebido' => 'R$ 480,00']);

    $centro = (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'nome' => 'Loja A RG', 'codigo' => 'RG1', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_titulo_rateios')->insert(['business_id' => $this->biz, 'titulo_id' => $p, 'centro_custo_id' => $centro, 'valor' => 300, 'percentual' => 100, 'created_at' => now(), 'updated_at' => now()]);
    expect(rgLinhas($this, 'resultado-por-centro', ['mes' => '2031-04', 'por' => 'centro']))->toBe([['Loja A RG', 'R$ 0,00', 'R$ 300,00', 'R$ -300,00'], ['Sem centro', 'R$ 1.000,00', 'R$ 0,00', 'R$ 1.000,00']])
        ->and(rgResumo($this, 'resultado-por-centro', ['mes' => '2031-04', 'por' => 'loja'])['Resultado'])->toBe('R$ 700,00');

    // Vencida em 20/02: 54 dias, faixa de 31 a 60, 10% de R$ 600,00. A do empréstimo venceu em 10/04: 5 dias, 1% de R$ 5.000,00.
    $s = rgResumo($this, 'provisao-para-perda', ['ate30' => 1, 'ate60' => 10, 'ate90' => 0, 'ate180' => 0, 'mais' => 0]);
    expect($s)->toBe(['Vencido no total' => 'R$ 5.600,00', 'Provisão' => 'R$ 110,00']);
});

it('US-FIN-101 · cenário de caixa: atraso, perda e gasto mudam o saldo, e a explicação diz o pior dia', function () {
    rfLigar($this, 'cenarios');
    DB::table('fin_titulos')->where('business_id', $this->biz)->update(['status' => 'cancelado']);
    rfTitulo($this, 'receber', 1000, ['vencimento' => '2031-04-18']);
    rfTitulo($this, 'pagar', 400, ['vencimento' => '2031-04-20']);
    $base = ['dias' => 30, 'atraso' => 0, 'nao_pagam' => 0, 'gasto' => 0, 'minimo' => 0];
    $n = fn (string $v) => (float) str_replace(['R$ ', '.', ','], ['', '', '.'], $v);
    $s = rgResumo($this, 'cenario-de-caixa', $base);
    expect($n($s['Saldo no fim, no cenário']) - $n($s['Saldo de hoje']))->toBe(600.0)->and($s['Saldo no fim, sem mudança'])->toBe($s['Saldo no fim, no cenário']);
    // 10% não pagam (900 entram), só em 28/04, e um gasto de 250 em 22/04: 900 - 400 - 250 = 250; o pior dia é 22/04, com 650 a menos.
    $dados = ['atraso' => 10, 'nao_pagam' => 10, 'gasto' => 250, 'gasto_em' => '2031-04-22'] + $base;
    $s = rgResumo($this, 'cenario-de-caixa', $dados);
    expect($n($s['Saldo no fim, no cenário']) - $n($s['Saldo de hoje']))->toBe(250.0)->and($s['Pior dia'])->toStartWith('22/04/2031')
        ->and(rfPrevia($this, 'cenario-de-caixa', ['minimo' => 9999999] + $dados)->json('avisos.0'))->toContain('abaixo do mínimo')->toContain('22/04/2031');
});

it('US-FIN-101 · gasto fora do normal e sinais para conferir antes de pagar', function () {
    rfLigar($this, 'gasto_fora', 'indicios', 'alcada');
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    foreach (['2031-01-10' => 100, '2031-02-10' => 110, '2031-03-10' => 105] as $dia => $v) {
        rfTitulo($this, 'pagar', $v, ['cliente_descricao' => 'Energia RG', 'emissao' => $dia, 'status' => 'quitado', 'valor_aberto' => 0]);
    }
    rfTitulo($this, 'pagar', 210, ['cliente_descricao' => 'Energia RG', 'emissao' => '2031-04-10', 'vencimento' => '2031-04-20']);
    $l = collect(rgLinhas($this, 'gasto-fora-do-normal', ['acima' => 50, 'dias' => 60]))->where(0, 'Energia RG')->values();
    expect($l)->toHaveCount(1)->and($l[0][4])->toBe('R$ 105,00')->and($l[0][5])->toBe('100% acima');

    rfTitulo($this, 'pagar', 980, ['cliente_descricao' => 'Novo RG', 'vencimento' => '2031-04-18', 'created_at' => '2031-04-14 23:30:00']);
    $s = collect(rgLinhas($this, 'indicios-de-fraude', ['dias' => 15]))->firstWhere(0, 'Novo RG');
    expect($s[4])->toBe('Primeiro pagamento a esta pessoa; lançada fora de hora; logo abaixo do limite de aprovação')->and($s[5])->toBe('3');
});

it('US-FIN-101 · dados de uma pessoa: só dela, e só desta empresa', function () {
    rfLigar($this, 'dados_da_pessoa');
    $ana = rgContato($this, 'customer', 'Ana RG');
    $t = rfTitulo($this, 'receber', 80, ['cliente_id' => $ana, 'numero' => 'RG-ANA']);
    rgBaixa($this, $t, 30, '2031-04-12');
    rfTitulo($this, 'receber', 55, ['cliente_id' => rgContato($this, 'customer', 'Outra RG'), 'numero' => 'RG-OUTRA']);
    $l = collect(rgLinhas($this, 'dados-da-pessoa', ['pessoa' => $ana]));
    expect($l->pluck(0)->all())->toBe(['Conta', 'Pagamento'])->and($l->pluck(2)->implode(' '))->toContain('RG-ANA')->not->toContain('RG-OUTRA');
    rfPrevia($this, 'dados-da-pessoa', ['pessoa' => rgContato($this, 'customer', 'V', ['business_id' => $this->viz])])->assertStatus(422);
});

it('UC-FROT-06 · US-FIN-101 · alçada: acima do limite nasce pendente, quem lançou não aprova, outra pessoa aprova', function () {
    $lancar = fn (float $v) => app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => $v, 'cliente_descricao' => 'RG', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id]);
    expect($lancar(5000)->getAttribute('aprovacao_status'))->toBeNull(); // função desligada
    rfLigar($this, 'alcada');
    rfFazer($this, 'alcada', ['limite' => 1000])->assertSessionHas('success');
    expect($lancar(999.99)->getAttribute('aprovacao_status'))->toBeNull();
    $t = $lancar(1000);
    expect($t->fresh()->getAttribute('aprovacao_status'))->toBe('pendente')->and($t->fresh()->bloqueioDePagamento())->toContain('espera aprovação');
    $aprovar = app(AprovacaoDePagamentoDoTitulo::class);
    expect($aprovar->aprovarComo($this->biz, (int) $t->id, $this->eu)['motivo'])->toBe(AprovacaoDePagamentoDoTitulo::PROPRIA_CONTA)
        ->and($aprovar->aprovarComo($this->biz, (int) $t->id, rgOutro($this))['aprovado'])->toBeTrue()->and($t->fresh()->bloqueioDePagamento())->toBeNull();
    $menor = $lancar(500);
    $menor->fill(['valor_total' => 1500, 'valor_aberto' => 1500])->save();
    expect($menor->fresh()->getAttribute('aprovacao_status'))->toBe('pendente');
});

it('US-FIN-101 · alçada: pagar pela tela da despesa não é atalho', function () {
    $despesa = $this->transacao('expense', 1500);
    rfLigar($this, 'alcada');
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    DB::table('fin_titulos')->where('origem', 'despesa')->where('origem_id', $despesa->id)->update(['aprovacao_status' => 'pendente']);
    $this->actingAs($this->eu);
    expect(fn () => App\TransactionPayment::create(['transaction_id' => $despesa->id, 'business_id' => $this->biz, 'amount' => 1500, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->eu->id]))->toThrow(ValidationException::class);
    DB::table('fin_titulos')->where('origem', 'despesa')->where('origem_id', $despesa->id)->update(['aprovacao_status' => 'aprovado']);
    expect(App\TransactionPayment::create(['transaction_id' => $despesa->id, 'business_id' => $this->biz, 'amount' => 1500, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->eu->id])->exists)->toBeTrue();
});

it('US-FIN-101 · lote de pagamentos: chave conferida por duas pessoas, um pedido por conta, banco simulado', function () {
    config(['financeiro.pagamento_banco.enabled' => true]);
    $banco = new class implements PagadorBanco {
        public array $destinos = [];
        public function enviar(PagamentoBanco $p, ContaBancaria $c): array { $this->destinos[] = $p->destino; return ['status' => 'pago', 'codigo_transacao' => 'SIM', 'raw' => []]; }
        public function consultar(PagamentoBanco $p, ContaBancaria $c): array { return ['status' => 'pago']; }
    };
    app()->instance(PagadorBanco::class, $banco);
    rfLigar($this, 'dados_bancarios', 'lote_pagamentos');
    $f = rgContato($this, 'supplier', 'Fornecedor RG');
    [$a, $b] = [rfTitulo($this, 'pagar', 120.5, ['cliente_id' => $f]), rfTitulo($this, 'pagar', 79.5, ['cliente_id' => $f])];
    $lote = ['titulos' => [$a, $b], 'conta' => $this->conta];
    rfPrevia($this, 'lote-de-pagamentos', $lote)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não tem chave conferida'));

    rfFazer($this, 'dados-bancarios', ['pessoa' => $f, 'chave_pix' => 'chave-ficticia-rg'])->assertSessionHas('success');
    $troca = (int) DB::table('fin_dados_bancarios')->where('contato_id', $f)->value('id');
    rfPrevia($this, 'confirmar-dados-bancarios', ['troca' => $troca, 'decisao' => 'confirmada'])->assertStatus(422); // a mesma pessoa
    rfFazer($this, 'confirmar-dados-bancarios', ['troca' => $troca, 'decisao' => 'confirmada'], rgOutro($this))->assertSessionHas('success');

    Queue::fake();
    expect(rgResumo($this, 'lote-de-pagamentos', $lote)['Total'])->toBe('R$ 200,00');
    rfFazer($this, 'lote-de-pagamentos', $lote)->assertSessionHas('success');
    Queue::assertPushed(PagarTituloNoBancoJob::class, 2);
    foreach (Queue::pushed(PagarTituloNoBancoJob::class) as $job) {
        app()->call([$job, 'handle']);
    }
    expect($banco->destinos)->toBe(['chave-ficticia-rg', 'chave-ficticia-rg'])->and(rfT($a)->status)->toBe('quitado')->and(rfT($b)->aberto)->toBe(0.0);
    // O mesmo pedido de novo não paga outra vez: fica escrito na conta.
    app()->call([Queue::pushed(PagarTituloNoBancoJob::class)->first(), 'handle']);
    expect($banco->destinos)->toHaveCount(2)->and(DB::table('fin_titulo_comments')->where('titulo_id', $a)->value('body'))->toStartWith('Não foi paga no lote');
});

it('US-FIN-101 · boletos em lote: só fila, só conta ativa, e quem já tem cobrança fica fora', function () {
    Queue::fake();
    rfLigar($this, 'boletos_em_lote');
    [$a, $b] = [rfTitulo($this, 'receber', 100), rfTitulo($this, 'receber', 50)];
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['ativo_para_boleto' => false]);
    rfPrevia($this, 'boletos-em-lote', ['titulos' => [$a], 'conta' => $this->conta])->assertStatus(422);
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['ativo_para_boleto' => true]);
    DB::table('cobrancas')->insert(['business_id' => $this->biz, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 5000, 'vencimento' => '2031-04-10', 'origem_type' => 'fin_titulo', 'origem_id' => $b,
        'idempotency_key' => 'rg-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $dados = ['titulos' => [$a, $b], 'conta' => $this->conta];
    expect(rgResumo($this, 'boletos-em-lote', $dados))->toBe(['Boletos a emitir' => '1', 'Total' => 'R$ 100,00']);
    rfFazer($this, 'boletos-em-lote', $dados)->assertSessionHas('success');
    Queue::assertPushed(EmitirBoletoDoTituloJob::class, fn ($j) => $j->tituloId === $a && $j->contaId === $this->conta);
    Queue::assertPushed(EmitirBoletoDoTituloJob::class, 1);
});

it('US-FIN-101 · cartão: taxa, dia do depósito e conferência com o extrato', function () {
    rfLigar($this, 'cartao');
    rfPrevia($this, 'conferir-cartao', ['mes' => '2031-04', 'conta' => $this->conta, 'texto' => 'OPERADORA RG'])->assertStatus(422);
    rfFazer($this, 'taxas-do-cartao', ['taxa_debito' => 1.5, 'dias_debito' => 1, 'taxa_credito' => 3, 'dias_credito' => 30])->assertSessionHas('success');
    $v = $this->transacao('sell', 300);
    foreach ([[100, 'debit', '2031-04-09 15:00:00'], [200, 'credit', '2031-03-20 11:00:00']] as [$valor, $tipo, $dia]) {
        DB::table('transaction_payments')->insert(['transaction_id' => $v->id, 'business_id' => $this->biz, 'amount' => $valor, 'method' => 'card', 'card_type' => $tipo, 'paid_on' => $dia, 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('fin_bank_statement_lines')->insert(['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => 'RG1', 'data_movimento' => '2031-04-10', 'descricao' => 'DEP OPERADORA RG 123', 'valor' => 98.5, 'tipo' => 'credit', 'status' => 'pendente',
        'source_file' => 'rg.ofx', 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    // Débito: 100 - 1,5% = 98,50 em 10/04. Crédito: 200 - 3% = 194,00 em 19/04, que ainda não chegou.
    expect(rgLinhas($this, 'conferir-cartao', ['mes' => '2031-04', 'conta' => $this->conta, 'texto' => 'OPERADORA RG']))->toBe([
        ['10/04/2031', 'R$ 100,00', 'R$ 98,50', 'R$ 98,50', 'Confere'], ['19/04/2031', 'R$ 200,00', 'R$ 194,00', 'R$ 0,00', 'Ainda vai cair']]);
});

it('US-FIN-101 · regra do extrato lança o que espera e, de hora em hora, o que chegar', function () {
    rfLigar($this, 'regras_extrato');
    $plano = rfPlano($this, 'despesa', 'Tarifa RG');
    $linha = fn (string $id, float $v, int $biz = 0) => DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $biz ?: $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => $id, 'data_movimento' => '2031-04-10', 'descricao' => 'TARIFA PACOTE RG', 'valor' => $v,
        'tipo' => 'fee', 'status' => 'pendente', 'source_file' => 'rg.ofx', 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $linha('RGA', -39.9);
    $linha('RGB', 39.9); // entrada com o mesmo texto não é tarifa
    $linha('RGV', -10, $this->viz);
    $dados = ['texto' => 'tarifa pacote', 'lado' => 'pagar', 'descricao' => 'Tarifa do banco RG', 'plano' => $plano];
    expect(rgResumo($this, 'regra-do-extrato', $dados)['Linhas esperando agora'])->toBe('1');
    rfFazer($this, 'regra-do-extrato', $dados)->assertSessionHas('success');
    $lancados = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Tarifa do banco RG')->where('plano_conta_id', $plano)->where('status', 'quitado')->count();
    expect($lancados())->toBe(1);
    $linha('RGC', -41);
    $this->artisan('financeiro:conciliar-sozinho')->assertSuccessful();
    $this->artisan('financeiro:conciliar-sozinho')->assertSuccessful();
    expect($lancados())->toBe(2)->and(DB::table('fin_titulos')->where('business_id', $this->viz)->where('cliente_descricao', 'Tarifa do banco RG')->count())->toBe(0);
});

it('US-FIN-101 · conta em moeda: a variação vira conta à parte ou desconto, e o lançado não muda', function () {
    rfLigar($this, 'moeda');
    $f = rgContato($this, 'supplier', 'Exterior RG');
    rfFazer($this, 'conta-em-moeda', ['tipo' => 'pagar', 'pessoa' => $f, 'moeda' => 'USD', 'valor' => 100, 'cotacao' => 5, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    $t = (int) DB::table('fin_titulos')->where('cliente_id', $f)->value('id');
    rfFazer($this, 'atualizar-cambio', ['moeda' => 'USD', 'cotacao' => 5.5])->assertSessionHas('success'); // 550: mais 50
    $var = DB::table('fin_titulos')->where('cliente_id', $f)->where('id', '!=', $t)->first();
    expect(rfT($t)->total)->toBe(500.0)->and((float) $var->valor_total)->toBe(50.0)->and($var->vencimento)->toBe('2031-05-10');
    rfFazer($this, 'atualizar-cambio', ['moeda' => 'USD', 'cotacao' => 4.8])->assertSessionHas('success'); // 480: menos 70, 50 da variação e 20 da conta
    expect((float) DB::table('fin_titulos')->where('id', $var->id)->value('valor_aberto'))->toBe(0.0)->and(rfT($t)->total)->toBe(500.0)->and(rfT($t)->aberto)->toBe(480.0)
        ->and(rgResumo($this, 'atualizar-cambio', ['moeda' => 'USD', 'cotacao' => 4.8])['Variação total'])->toBe('R$ 0,00');
});

it('US-FIN-101 · contrato: cada medição lança a sua conta e a garantia, e não passa do saldo', function () {
    rfLigar($this, 'contratos');
    $f = rgContato($this, 'supplier', 'Obra RG');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RG', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Reforma', 'valor' => 1000, 'retencao' => 5, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RG')->value('id');
    rfFazer($this, 'medicao', ['contrato' => $c, 'valor' => 600, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    expect(DB::table('fin_titulos')->where('cliente_id', $f)->orderBy('id')->get(['valor_total', 'vencimento'])->map(fn ($t) => [(float) $t->valor_total, $t->vencimento])->all())->toBe([[570.0, '2031-05-10'], [30.0, '2031-12-31']]);
    rfPrevia($this, 'medicao', ['contrato' => $c, 'valor' => 400.01, 'vencimento' => '2031-06-10'])->assertStatus(422);
    expect(rgResumo($this, 'medicao', ['contrato' => $c, 'valor' => 400, 'vencimento' => '2031-06-10'])['Falta depois'])->toBe('R$ 0,00');
});

it('US-FIN-101 · protesto: separa a vencida, outra pessoa aprova, e nada sai para o cartório', function () {
    rfLigar($this, 'protesto');
    $t = rfTitulo($this, 'receber', 90, ['vencimento' => '2031-03-01']);
    $nova = rfTitulo($this, 'receber', 90, ['vencimento' => '2031-04-10']);
    rfPrevia($this, 'protesto', ['acao' => 'separar', 'dias' => 30, 'titulos' => [$nova]])->assertStatus(422);
    rfFazer($this, 'protesto', ['acao' => 'separar', 'dias' => 30, 'titulos' => [$t]])->assertSessionHas('success');
    rfPrevia($this, 'protesto', ['acao' => 'aprovar', 'titulos' => [$t]])->assertStatus(422);
    rfFazer($this, 'protesto', ['acao' => 'aprovar', 'titulos' => [$t]], rgOutro($this))->assertSessionHas('success');
    expect(DB::table('fin_protestos')->where('titulo_id', $t)->value('situacao'))->toBe('aprovada')->and(rfT($t)->aberto)->toBe(90.0);
});

it('US-FIN-101 · trilha: registra o que muda e acusa linha alterada ou apagada', function () {
    $criar = fn () => app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 10, 'cliente_descricao' => 'RG', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id]);
    $criar();
    expect(DB::table('fin_trilha')->where('business_id', $this->biz)->count())->toBe(0);
    rfLigar($this, 'trilha');
    $t = $criar();
    $t->fill(['vencimento' => '2031-05-05'])->save();
    $criar();
    $dados = ['de' => '2031-04-15', 'ate' => '2031-04-15'];
    expect(rgResumo($this, 'trilha-financeira', $dados))->toBe(['Registros guardados' => '3', 'Situação' => 'Inteira']);
    DB::table('fin_trilha')->where('business_id', $this->biz)->where('ordem', 2)->update(['dados' => '{}']);
    expect(rgResumo($this, 'trilha-financeira', $dados)['Situação'])->toBe('Alterada a partir do nº 2');
    DB::table('fin_trilha')->where('business_id', $this->biz)->where('ordem', 2)->delete();
    expect(rgResumo($this, 'trilha-financeira', $dados)['Situação'])->toBe('Alterada a partir do nº 2');
});

it('US-FIN-101 · grupo: só soma quem aceitou, e tira o que uma cobra da outra', function () {
    rfLigar($this, 'grupo');
    app(RecursosDoFinanceiro::class)->definir($this->viz, 'grupo', true, $this->eu->id);
    foreach ([$this->biz, $this->viz] as $b) {
        DB::table('fin_titulos')->where('business_id', $b)->update(['competencia_mes' => '2030-01']);
    }
    DB::table('business')->where('id', $this->viz)->update(['cnpj' => '00000000000272']); // pii-allowlist — fictício
    $naOutra = rgContato($this, 'customer', 'Irmã RG', ['cpf_cnpj' => '00.000.000/0002-72']); // pii-allowlist — fictício
    rfTitulo($this, 'receber', 1000, ['plano_conta_id' => rfPlano($this, 'receita')]);
    rfTitulo($this, 'receber', 200, ['plano_conta_id' => rfPlano($this, 'receita'), 'cliente_id' => $naOutra]);
    rfTitulo($this, 'pagar', 350, ['business_id' => $this->viz, 'plano_conta_id' => rfPlano($this, 'despesa', 'P', $this->viz)]);
    rfPrevia($this, 'resultado-do-grupo', ['mes' => '2031-04'])->assertStatus(422);

    rfFazer($this, 'convidar-empresa', ['nome' => 'Grupo RG'])->assertSessionHas('success');
    $m = [1 => (string) session('segredo')];
    expect($m[1])->toMatch('/^\w{12}$/')->and(DB::table('fin_rotinas_feitas')->where('resumo', 'like', "%{$m[1]}%")->exists())->toBeFalse();
    expect(rgResumo($this, 'resultado-do-grupo', ['mes' => '2031-04'])['Resultado'])->toBe('R$ 1.200,00'); // a vizinha ainda não aceitou
    rfPrevia($this, 'aceitar-convite', ['codigo' => $m[1]])->assertStatus(422); // já está no grupo
    // O aceite, como a outra empresa o faz.
    $dono = User::query()->where('business_id', $this->viz)->orderBy('id')->first();
    $r = app(Modules\Financeiro\Services\Rotinas\AceitarConvite::class);
    expect(fn () => $r->previa($this->viz, ['codigo' => 'ERRADO'], $dono))->toThrow(DomainException::class);
    $r->fazer($this->viz, ['codigo' => $m[1]], $dono);
    expect(fn () => $r->previa((int) DB::table('business')->whereNotIn('id', [$this->biz, $this->viz])->value('id') ?: 999999, ['codigo' => $m[1]], $dono))->toThrow(DomainException::class); // o código vale uma vez

    // 1.000 + 200 - 350, tirados os 200 que a 98 cobra da irmã; ela não lançou, e o aviso diz.
    $p = rfPrevia($this, 'resultado-do-grupo', ['mes' => '2031-04'])->assertOk();
    expect(array_column($p->json('resumo'), 1, 0)['Resultado'])->toBe('R$ 650,00')->and($p->json('avisos.0'))->toContain('não bate');
    app(RecursosDoFinanceiro::class)->definir($this->viz, 'grupo', false, $this->eu->id);
    expect(rgResumo($this, 'resultado-do-grupo', ['mes' => '2031-04'])['Resultado'])->toBe('R$ 1.200,00');
});

it('US-FIN-101 · cliente atrasado só compra à vista, e a venda paga na hora passa: a regra única é a `bloqueio_por_atraso`', function () {
    $c = rgContato($this, 'customer', 'Atrasado RG');
    rfTitulo($this, 'receber', 40, ['cliente_id' => $c, 'vencimento' => '2031-03-31']); // 15 dias
    $regra = fn (?int $dias) => app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'bloqueio_por_atraso', $dias);
    $recusa = fn (array $x = [], ?int $biz = null) => app(App\Services\Loja\BloqueioPorAtraso::class)->recusa($biz ?? $this->biz, $x + ['status' => 'final', 'contact_id' => $c, 'final_total' => '100', 'payment' => [['amount' => '0', 'method' => 'cash']]]);
    $this->como();
    expect($recusa())->toBeNull();
    $regra(14);
    expect($recusa())->toContain('15 dias')->and($recusa(['payment' => [['amount' => '100', 'method' => 'cash']]]))->toBeNull()->and($recusa(['status' => 'draft']))->toBeNull()
        ->and($recusa([], $this->viz))->toBeNull();
    $regra(15);
    expect($recusa())->toBeNull();
    expect(RecursosDoFinanceiro::CATALOGO)->not->toHaveKey('bloqueio_atraso'); // uma regra só para a mesma coisa
});


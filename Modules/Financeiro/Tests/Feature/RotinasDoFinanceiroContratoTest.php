<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\Emprestimo;
use Modules\Financeiro\Services\Rotinas\ImportarPlanilha;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-100 — rotinas do Financeiro com prévia, desligadas por empresa: renegociar, planilha, retenção, reembolso, centros,
 * cheque, promessa, reajuste, comissão do mês, orçamento, mês fechado, empréstimo, aplicação e antecipação.
 * Empresa 98, fictícia; a vizinha é a 99. Os valores esperados foram calculados à mão e lidos das linhas gravadas.
 *
 * @covers-us US-FIN-100
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

function rfLigar(object $t, string ...$r): void
{
    foreach ($r as $x) {
        app(RecursosDoFinanceiro::class)->definir($t->biz, $x, true, $t->eu->id);
    }
}

function rfPrevia(object $t, string $rotina, array $dados, $quem = null): TestResponse
{
    return $t->como($quem)->postJson("/financeiro/rotinas/{$rotina}/previa", ['dados' => $dados]);
}

/** Vê a prévia e confirma, como a tela. */
function rfFazer(object $t, string $rotina, array $dados, $quem = null, ?string $chave = null): TestResponse
{
    $marca = rfPrevia($t, $rotina, $dados, $quem)->assertOk()->json('marca');

    return $t->como($quem)->post("/financeiro/rotinas/{$rotina}", ['dados' => $dados, 'marca' => $marca, 'idempotency_key' => $chave ?? (string) Str::uuid()]);
}

function rfTitulo(object $t, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'RF-'.substr(uniqid(), -8), 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_descricao' => 'Pessoa RF', 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => '2031-04-01', 'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04',
        'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function rfPlano(object $t, string $tipo, string $nome = 'Plano RF', ?int $biz = null): int
{
    return (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $biz ?? $t->biz, 'codigo' => '9.8.'.random_int(1000, 99999), 'nome' => $nome, 'tipo' => $tipo, 'nivel' => 3,
        'natureza' => $tipo === 'receita' ? 'credito' : 'debito', 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
}

function rfSaldo(object $t): float
{
    $a = DB::table('fin_contas_bancarias')->where('id', $t->conta)->value('account_id');

    return round((float) DB::table('account_transactions')->where('account_id', $a)->whereNull('deleted_at')->selectRaw("SUM(IF(type = 'credit', amount, -amount)) s")->value('s'), 2);
}

function rfT(int $id): object
{
    $c = DB::table('fin_titulos')->find($id);

    return (object) ['status' => $c->status, 'aberto' => round((float) $c->valor_aberto, 2), 'total' => round((float) $c->valor_total, 2), 'venc' => $c->vencimento];
}

it('US-FIN-100 · nasce desligada: a tela e cada rotina respondem 404, e só aparece a que foi ligada', function () {
    $this->como()->get('/financeiro/rotinas')->assertNotFound();
    rfPrevia($this, 'renegociar', [])->assertNotFound();
    $this->como()->post('/financeiro/rotinas/renegociar', ['dados' => []])->assertNotFound();
    rfLigar($this, 'promessas');
    $props = $this->como()->get('/financeiro/rotinas?r=promessa')->assertOk()->viewData('page')['props'];
    expect(array_column($props['rotinas'], 'nome'))->toBe(['promessa'])->and($props['aberta']['campos'][0]['nome'])->toBe('titulos');
    rfPrevia($this, 'renegociar', [])->assertNotFound();
    $sem = $this->usuarioComPermissoes(['sell.create'], $this->seededTenant());
    rfPrevia($this, 'promessa', [], $sem)->assertNotFound();
});

it('US-FIN-100 · a prévia não grava, o envio repetido grava uma vez, e o que mudou depois da prévia para', function () {
    rfLigar($this, 'promessas');
    $t = rfTitulo($this, 'receber', 50);
    $dados = ['titulos' => [$t], 'para' => '2031-04-20', 'conversa' => 'Paga na sexta'];
    rfPrevia($this, 'promessa', $dados)->assertOk()->assertJsonPath('resumo.0.1', 'R$ 50,00');
    expect(DB::table('fin_promessas')->count())->toBe(0);
    $chave = (string) Str::uuid();
    rfFazer($this, 'promessa', $dados, null, $chave)->assertSessionHas('success');
    $marca = rfPrevia($this, 'promessa', $dados)->json('marca');
    $this->como()->post('/financeiro/rotinas/promessa', ['dados' => $dados, 'marca' => $marca, 'idempotency_key' => $chave]);
    expect(DB::table('fin_promessas')->where('titulo_id', $t)->count())->toBe(1)
        ->and(DB::table('fin_titulo_comments')->where('titulo_id', $t)->value('body'))->toContain('20/04/2031');
    DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 40]);
    $this->como()->post('/financeiro/rotinas/promessa', ['dados' => $dados, 'marca' => $marca, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('rotina');
    expect(DB::table('fin_promessas')->where('titulo_id', $t)->count())->toBe(1);

    // Passada a data sem pagamento, a próxima promessa avisa.
    $this->travelTo('2031-04-25 10:00:00');
    expect(rfPrevia($this, 'promessa', ['para' => '2031-04-30'] + $dados)->json('avisos.0'))->toContain('1 promessa');
    $doVizinho = rfTitulo($this, 'receber', 10, ['business_id' => $this->viz]);
    rfPrevia($this, 'promessa', ['titulos' => [$doVizinho], 'para' => '2031-04-30'] + $dados)->assertStatus(422);
});

it('US-FIN-100 · renegociar troca duas vendas por três parcelas, e receber as parcelas paga as vendas', function () {
    rfLigar($this, 'renegociar');
    [$v1, $v2] = [$this->transacao('sell', 100), $this->transacao('sell', 50)];
    $ids = [(int) $this->tituloDe($v1)->id, (int) $this->tituloDe($v2)->id];
    $juros = rfPlano($this, 'receita', 'Juros recebidos');
    // À mão: 100 + 50 + 10,01 de juros = 160,01, em três: 53,34 + 53,34 + 53,33.
    rfFazer($this, 'renegociar', ['titulos' => $ids, 'acrescimo' => 10.01, 'parcelas' => 3, 'primeiro' => '2031-05-31', 'plano' => $juros])->assertSessionHas('success');
    $grupo = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->biz)->orderByDesc('id')->first();
    $parcelas = DB::table('fin_titulos')->where('id', $grupo->titulo_id)->orWhere('titulo_pai_id', $grupo->titulo_id)->orderBy('id')->get();
    expect($parcelas->map(fn ($p) => [round((float) $p->valor_aberto, 2), $p->vencimento])->all())->toBe([[53.34, '2031-05-31'], [53.34, '2031-06-30'], [53.33, '2031-07-31']])
        ->and(rfT($ids[0])->aberto)->toBe(0.0)->and($v1->fresh()->payment_status)->toBe('due') // renegociar não é receber
        ->and((float) DB::table('fin_titulos')->where('plano_conta_id', $juros)->where('origem_chave', 'like', 'renegociacao:%')->value('valor_total'))->toBe(10.01);

    $this->baixarTitulo((int) $parcelas[1]->id, ['valor_baixa' => 53.34]);
    expect($v1->fresh()->payment_status)->toBe('partial');
    foreach ([0, 2] as $i) {
        $this->baixarTitulo((int) $parcelas[$i]->id, ['valor_baixa' => (float) $parcelas[$i]->valor_aberto]);
    }
    expect($v1->fresh()->payment_status)->toBe('paid')->and($v2->fresh()->payment_status)->toBe('paid');
});

it('US-FIN-100 · desfazer a renegociação devolve as contas e some com as parcelas e o acréscimo', function () {
    rfLigar($this, 'renegociar');
    $t = rfTitulo($this, 'receber', 90, ['cliente_id' => $this->contato]);
    rfFazer($this, 'renegociar', ['titulos' => [$t], 'acrescimo' => 9, 'parcelas' => 2, 'primeiro' => '2031-05-10'])->assertSessionHas('success');
    $grupo = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->biz)->orderByDesc('id')->first();
    app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->desfazer($this->biz, (int) $grupo->id, $this->eu->id, 'teste');
    expect(rfT($t))->toEqual((object) ['status' => 'aberto', 'aberto' => 90.0, 'total' => 90.0, 'venc' => '2031-04-10'])
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('id', '!=', $t)->where('status', '!=', 'cancelado')->where(fn ($q) => $q->where('origem_chave', 'like', 'agrupamento:%')->orWhere('origem_chave', 'like', 'renegociacao:%'))->count())->toBe(0);
    foreach ([['parcelas' => 0], ['primeiro' => '2031-04-01'], ['acrescimo' => -1], ['titulos' => []]] as $ruim) {
        rfPrevia($this, 'renegociar', $ruim + ['titulos' => [$t], 'acrescimo' => 0, 'parcelas' => 2, 'primeiro' => '2031-05-10'])->assertStatus(422);
    }
});

it('US-FIN-100 · a planilha mostra o erro de cada linha e só grava o que está certo', function () {
    rfLigar($this, 'importar_planilha');
    DB::table('fin_categorias')->insert(['business_id' => $this->biz, 'nome' => 'Aluguel RF', 'tipo' => 'ambos', 'ativo' => true, 'created_at' => now()]);
    DB::table('fin_categorias')->insert(['business_id' => $this->viz, 'nome' => 'Da vizinha RF', 'tipo' => 'ambos', 'ativo' => true, 'created_at' => now()]);
    $csv = "tipo;pessoa;valor;vencimento;categoria;obs\npagar;Imobiliária RF;1.234,56;10/05/2031;aluguel rf;Maio\nreceber;Cliente RF;R$ 80;2031-05-02;;\npagar;;12;31/02/2031;;\npagar;X RF;1,2,3;10/05/2031;Da vizinha RF;\nreceber;Cliente RF;80,00;02/05/2031;;";
    $p = rfPrevia($this, 'importar-planilha', ['linhas' => $csv, 'com_erro' => 'parar'])->assertOk();
    expect(collect($p->json('linhas'))->pluck(5)->all())->toBe(['Certa', 'Certa', 'Falta a pessoa. Vencimento inválido.', 'Valor inválido. Categoria não encontrada.', 'Certa, mas já existe uma igual'])
        ->and($p->json('resumo.0.1'))->toBe('R$ 160,00')->and($p->json('resumo.1.1'))->toBe('R$ 1.234,56');
    rfFazer($this, 'importar-planilha', ['linhas' => $csv, 'com_erro' => 'parar'])->assertSessionHasErrors('rotina');
    expect(DB::table('fin_titulos')->where('cliente_descricao', 'Imobiliária RF')->count())->toBe(0);
    rfFazer($this, 'importar-planilha', ['linhas' => $csv, 'com_erro' => 'pular'])->assertSessionHas('success');
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Imobiliária RF')->first();
    expect([(float) $t->valor_total, $t->vencimento, $t->tipo, $t->observacoes])->toBe([1234.56, '2031-05-10', 'pagar', 'Maio'])->and($t->categoria_id)->not->toBeNull()
        ->and(DB::table('fin_titulos')->where('cliente_descricao', 'Cliente RF')->count())->toBe(2);
    expect(array_map(ImportarPlanilha::valorEscrito(...), ['1.234', '1234.5', '1.234.567,8', '-5', 'dez', '0,01']))->toBe([123400, 123450, 123456780, 0, 0, 1]);
});

it('US-FIN-100 · imposto retido sai do fornecedor e vira guia, sem mudar o resultado', function () {
    rfLigar($this, 'reter_imposto');
    $t = rfTitulo($this, 'pagar', 1000, ['plano_conta_id' => rfPlano($this, 'despesa')]);
    $antes = app(\Modules\Financeiro\Services\DreService::class)->montar($this->biz, 'mes', '2031-04')['linhas'];
    $dados = ['titulo' => $t, 'imposto' => 'INSS', 'percentual' => 11, 'vencimento' => '2031-05-20'];
    rfFazer($this, 'reter-imposto', $dados)->assertSessionHas('success');
    $guia = DB::table('fin_titulos')->where('origem_chave', 'like', "retido:{$t}:%")->first();
    // À mão: 11% de 1.000,00 = 110,00 na guia; o fornecedor recebe 890,00.
    expect(rfT($t)->aberto)->toBe(890.0)->and(rfT($t)->total)->toBe(1000.0)->and([(float) $guia->valor_aberto, $guia->vencimento, $guia->tipo])->toBe([110.0, '2031-05-20', 'pagar'])
        ->and(app(\Modules\Financeiro\Services\DreService::class)->montar($this->biz, 'mes', '2031-04')['linhas'])->toEqual($antes);
    rfPrevia($this, 'reter-imposto', $dados)->assertStatus(422); // a mesma retenção não se repete
    rfPrevia($this, 'reter-imposto', ['imposto' => 'ISS', 'percentual' => 41] + $dados)->assertStatus(422);
});

it('US-FIN-100 · reembolso espera aprovação antes de ser pago', function () {
    rfLigar($this, 'reembolso');
    $dados = ['funcionario' => $this->eu->id, 'motivo' => 'Pedágio', 'valor' => 35.4, 'gasto_em' => '2031-03-30', 'vencimento' => '2031-04-30'];
    rfFazer($this, 'reembolso', $dados)->assertSessionHas('success');
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('observacoes', 'Reembolso: Pedágio')->first();
    expect([(float) $t->valor_aberto, $t->aprovacao_status, $t->competencia_mes])->toBe([35.4, 'pendente', '2031-03']);
    $this->baixarTitulo((int) $t->id)->assertSessionHas('error');
    expect(rfT((int) $t->id)->aberto)->toBe(35.4);
    $deFora = \App\User::where('business_id', $this->viz)->value('id') ?? 0;
    rfPrevia($this, 'reembolso', ['funcionario' => $deFora] + $dados)->assertStatus(422);
    rfPrevia($this, 'reembolso', ['gasto_em' => '2031-04-16'] + $dados)->assertStatus(422);
});

it('US-FIN-100 · dividir entre centros fecha no centavo e recusa centro de outra empresa', function () {
    rfLigar($this, 'centros_de_custo');
    $centro = fn (?int $biz = null) => (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $biz ?? $this->biz, 'nome' => 'C'.uniqid(), 'ativo' => true, 'created_at' => now()]);
    [$a, $b, $c] = [$centro(), $centro(), $centro()];
    $t = rfTitulo($this, 'pagar', 100.01);
    rfFazer($this, 'dividir-entre-centros', ['titulo' => $t, 'centros' => [$a => 33.33, $b => 33.33, $c => 33.34]])->assertSessionHas('success');
    $partes = DB::table('fin_titulo_rateios')->where('titulo_id', $t)->pluck('valor')->map(fn ($v) => (float) $v);
    expect($partes->count())->toBe(3)->and(round($partes->sum(), 2))->toBe(100.01);
    rfPrevia($this, 'dividir-entre-centros', ['titulo' => $t, 'centros' => [$a => 50, $b => 49]])->assertStatus(422);
    rfPrevia($this, 'dividir-entre-centros', ['titulo' => $t, 'centros' => [$a => 50, $centro($this->viz) => 50]])->assertStatus(422);
});

it('US-FIN-100 · cheque pré-datado baixa no depósito, e devolvido volta a ser dívida', function () {
    rfLigar($this, 'cheques');
    $v = $this->transacao('sell', 200);
    $t = (int) $this->tituloDe($v)->id;
    $dados = ['titulo' => $t, 'banco' => 'Banco RF', 'numero' => '000123', 'emitente' => 'Quem assina', 'bom_para' => '2031-05-20'];
    rfFazer($this, 'cheque-recebido', $dados)->assertSessionHas('success');
    expect(rfT($t))->toEqual((object) ['status' => 'aberto', 'aberto' => 200.0, 'total' => 200.0, 'venc' => '2031-05-20']);
    $id = (int) DB::table('fin_cheques')->where('titulo_id', $t)->value('id');
    $destino = ['cheque' => $id, 'acao' => 'depositar', 'data' => '2031-05-20', 'conta' => $this->conta];
    rfPrevia($this, 'cheque-destino', ['data' => '2031-05-19'] + $destino)->assertStatus(422); // antes do combinado
    rfPrevia($this, 'cheque-destino', ['acao' => 'devolver', 'motivo' => 'x'] + $destino)->assertStatus(422); // ainda não depositado
    rfFazer($this, 'cheque-destino', $destino)->assertSessionHas('success');
    expect(rfT($t)->status)->toBe('quitado')->and($v->fresh()->payment_status)->toBe('paid');
    rfFazer($this, 'cheque-destino', ['acao' => 'devolver', 'data' => '2031-05-22', 'motivo' => 'Sem fundos'] + $destino)->assertSessionHas('success');
    $c = DB::table('fin_cheques')->find($id);
    expect(rfT($t)->aberto)->toBe(200.0)->and($v->fresh()->payment_status)->toBe('due')->and([$c->situacao, (int) $c->devolucoes, $c->motivo_devolucao])->toBe(['devolvido', 1, 'Sem fundos']);
    rfFazer($this, 'cheque-destino', ['data' => '2031-05-25'] + $destino)->assertSessionHas('success'); // reapresentado
    expect(rfT($t)->status)->toBe('quitado');
});

it('US-FIN-100 · reajuste mostra antes e depois, e a próxima fatura sai pelo valor novo', function () {
    rfLigar($this, 'reajuste');
    $plano = \Modules\RecurringBilling\Models\Plan::create(['business_id' => $this->biz, 'name' => 'Plano RF', 'slug' => 'rf-'.uniqid(), 'valor' => 99.9, 'ciclo' => 'monthly', 'ativo' => true]);
    $sub = fn (array $extra = []) => \Modules\RecurringBilling\Models\Subscription::create($extra + ['business_id' => $this->biz, 'plan_id' => $plano->id, 'contact_id' => $this->contato, 'status' => 'active',
        'start_date' => '2031-01-15', 'next_due_date' => '2031-04-15', 'billing_anchor_date' => '2031-01-15']);
    [$a, $b] = [$sub(), $sub(['metadata' => ['valor' => 150, 'ciclo' => 'mensal']])];
    // À mão, 4,62%: 99,90 -> 104,52 (104,51538); 150,00 -> 156,93.
    $dados = ['percentual' => 4.62, 'assinaturas' => [$a->id, $b->id]];
    $p = rfPrevia($this, 'reajuste', $dados)->assertOk();
    expect(array_column($p->json('linhas'), 2))->toBe(['R$ 104,52', 'R$ 156,93']);
    rfFazer($this, 'reajuste', $dados)->assertSessionHas('success');
    app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->biz, '2031-04-15');
    expect(DB::table('rb_invoices')->whereIn('subscription_id', [$a->id, $b->id])->orderBy('subscription_id')->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([104.52, 156.93]);
    rfPrevia($this, 'reajuste', ['percentual' => 0] + $dados)->assertStatus(422);
});

it('US-FIN-100 · a comissão do mês vira uma conta a pagar por vendedor, uma vez', function () {
    rfLigar($this, 'comissao_do_mes');
    DB::table('users')->where('business_id', $this->biz)->update(['cmmsn_percent' => 0]);
    DB::table('users')->where('id', $this->eu->id)->update(['cmmsn_percent' => 5]);
    $v = $this->transacao('sell', 1000, ['commission_agent' => $this->eu->id, 'transaction_date' => '2031-03-05 10:00:00']);
    $this->travelTo('2031-03-20 10:00:00');
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => 400]);
    $this->travelTo('2031-04-15 10:00:00');
    $dados = ['mes' => '2031-03', 'vencimento' => '2031-04-20'];
    rfFazer($this, 'comissao-do-mes', $dados)->assertSessionHas('success');
    $t = DB::table('fin_titulos')->where('origem_chave', "comissao:{$this->eu->id}:2031-03")->get();
    expect($t->count())->toBe(1)->and((float) $t[0]->valor_total)->toBe(20.0)->and($t[0]->competencia_mes)->toBe('2031-03'); // 5% dos 400,00 recebidos
    rfFazer($this, 'comissao-do-mes', $dados)->assertSessionHasErrors('rotina');
    rfPrevia($this, 'comissao-do-mes', ['mes' => '2031-04'] + $dados)->assertStatus(422); // o mês ainda não terminou
});

it('US-FIN-100 · orçamento compara o previsto com o realizado e avisa o que passou', function () {
    rfLigar($this, 'orcamento');
    [$luz, $venda] = [rfPlano($this, 'despesa', 'Luz RF'), rfPlano($this, 'receita', 'Venda RF')];
    rfTitulo($this, 'pagar', 130, ['plano_conta_id' => $luz]);
    rfTitulo($this, 'pagar', 999, ['plano_conta_id' => $luz, 'status' => 'cancelado']);
    rfTitulo($this, 'receber', 500, ['plano_conta_id' => $venda]);
    rfFazer($this, 'orcamento', ['mes' => '2031-04', 'repetir' => 3, 'previsto' => [$luz => 100, $venda => 800]])->assertSessionHas('success');
    expect(DB::table('fin_orcamentos')->where('business_id', $this->biz)->where('plano_conta_id', $luz)->orderBy('mes')->pluck('mes')->all())->toBe(['2031-04', '2031-05', '2031-06']);
    $linhas = collect(rfPrevia($this, 'orcamento', ['mes' => '2031-04', 'previsto' => []])->json('linhas'))->keyBy(fn ($l) => substr($l[0], strpos($l[0], ' ') + 1));
    expect(array_slice($linhas['Luz RF'], 1))->toBe(['R$ 100,00', 'R$ 130,00', 'R$ 30,00 (passou)'])->and(array_slice($linhas['Venda RF'], 1))->toBe(['R$ 800,00', 'R$ 500,00', 'R$ -300,00']);
    rfPrevia($this, 'orcamento', ['mes' => '2031-04', 'previsto' => [rfPlano($this, 'despesa', 'V', $this->viz) => 5]])->assertStatus(422);
});

it('US-FIN-100 · mês fechado não aceita lançamento antigo, mas conta antiga se recebe hoje', function () {
    rfLigar($this, 'fechar_mes');
    $velha = $this->transacao('sell', 100, ['transaction_date' => '2031-03-10 10:00:00']);
    $t = (int) $this->tituloDe($velha)->id;
    $lancar = fn (string $venc) => $this->como()->post('/financeiro/unificado', ['tipo' => 'pagar', 'cliente_descricao' => 'Antiga RF', 'valor_total' => 10, 'vencimento' => $venc, 'idempotency_key' => (string) Str::uuid()]);
    rfPrevia($this, 'fechar-mes', ['mes' => '2031-04'])->assertStatus(422); // o mês corrente não fecha
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');

    $this->baixarTitulo($t, ['valor_baixa' => 40, 'data_baixa' => '2031-03-31'])->assertSessionHasErrors('mes_fechado');
    expect(rfT($t)->aberto)->toBe(100.0);
    $this->baixarTitulo($t, ['valor_baixa' => 40, 'data_baixa' => '2031-04-15'])->assertSessionHas('success');
    expect(rfT($t)->aberto)->toBe(60.0)->and($velha->fresh()->payment_status)->toBe('partial');
    expect(fn () => $velha->fresh()->update(['final_total' => 90]))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $this->transacao('expense', 5, ['transaction_date' => '2031-02-01 10:00:00']))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and(fn () => $velha->fresh()->delete())->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->transacao('expense', 5); // a de hoje entra
    $lancar('2031-05-02')->assertSessionHasNoErrors();

    // A vizinha não é travada.
    $outro = \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->create(['business_id' => $this->viz, 'numero' => 'VZ-'.uniqid(), 'tipo' => 'pagar', 'status' => 'aberto', 'valor_total' => 1, 'valor_aberto' => 1,
        'moeda' => 'BRL', 'emissao' => '2031-03-01', 'vencimento' => '2031-03-01', 'competencia_mes' => '2031-03', 'origem' => 'manual', 'created_by' => $this->eu->id]);
    expect($outro->exists)->toBeTrue();

    rfPrevia($this, 'reabrir-mes', ['mes' => '2031-03', 'motivo' => ''])->assertStatus(422);
    rfFazer($this, 'reabrir-mes', ['mes' => '2031-03', 'motivo' => 'Nota esquecida'])->assertSessionHas('success');
    $this->baixarTitulo($t, ['valor_baixa' => 10, 'data_baixa' => '2031-03-31'])->assertSessionHas('success');
    expect(DB::table('fin_meses_fechados')->where('business_id', $this->biz)->where('mes', '2031-03')->value('motivo'))->toBe('Nota esquecida')
        ->and(fn () => $this->transacao('expense', 5, ['transaction_date' => '2031-02-01 10:00:00']))->toThrow(\Illuminate\Validation\ValidationException::class); // fevereiro segue fechado
});

it('US-FIN-100 · empréstimo separa principal e juros, e o principal fecha no valor recebido', function () {
    // Price, 1.000,00 a 2% em 3: parcela 346,75. Juros 20,00 / 13,47 (de 13,465) / 6,80; principal 326,75 / 333,28 / 339,97.
    expect(Emprestimo::parcelar(100000, 0.02, 3, false))->toBe([[32675, 2000], [33328, 1347], [33997, 680]])
        ->and(Emprestimo::parcelar(100000, 0.02, 4, true))->toBe([[25000, 2000], [25000, 1500], [25000, 1000], [25000, 500]])
        ->and(Emprestimo::parcelar(10000, 0.0, 3, false))->toBe([[3333, 0], [3333, 0], [3334, 0]]);
    rfLigar($this, 'emprestimos');
    $antes = rfSaldo($this);
    rfFazer($this, 'emprestimo', ['nome' => 'Banco RF', 'valor' => 1000, 'taxa' => 2, 'parcelas' => 3, 'sistema' => 'price', 'entrou_em' => '2031-04-15', 'conta' => $this->conta, 'primeiro' => '2031-05-31'])->assertSessionHas('success');
    $t = DB::table('fin_titulos as t')->join('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')->where('t.business_id', $this->biz)->where('t.origem_chave', 'like', 'emprestimo:%')->get(['t.valor_total', 't.vencimento', 'p.tipo']);
    expect(rfSaldo($this) - $antes)->toBe(1000.0)->and($t->count())->toBe(6)->and(round((float) $t->where('tipo', 'passivo')->sum('valor_total'), 2))->toBe(1000.0)
        ->and(round((float) $t->where('tipo', 'despesa')->sum('valor_total'), 2))->toBe(40.27)->and($t->pluck('vencimento')->unique()->values()->all())->toBe(['2031-05-31', '2031-06-30', '2031-07-31'])
        ->and(rfPrevia($this, 'emprestimo', ['nome' => 'Outro', 'valor' => 10, 'taxa' => 0, 'parcelas' => 1, 'entrou_em' => '2031-04-15', 'conta' => $this->conta, 'primeiro' => '2031-05-31'])->json('resumo.3.1'))->toBe('R$ 1.000,00');
});

it('US-FIN-100 · aplicar e resgatar só mudam o dinheiro de lugar, e o rendimento é receita', function () {
    rfLigar($this, 'aplicacoes');
    $antes = rfSaldo($this);
    $base = ['conta' => $this->conta, 'data' => '2031-04-15', 'rendimento' => 0];
    rfFazer($this, 'aplicacao', $base + ['acao' => 'aplicar', 'nome' => 'CDB RF', 'valor' => 500])->assertSessionHas('success');
    $a = (int) DB::table('fin_aplicacoes')->where('nome', 'CDB RF')->value('id');
    expect(rfSaldo($this) - $antes)->toBe(-500.0)->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'CDB RF')->count())->toBe(0);
    rfPrevia($this, 'aplicacao', $base + ['acao' => 'resgatar', 'aplicacao' => $a, 'valor' => 501])->assertStatus(422);
    rfFazer($this, 'aplicacao', ['rendimento' => 12.34] + $base + ['acao' => 'resgatar', 'aplicacao' => $a, 'valor' => 300])->assertSessionHas('success');
    $r = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'CDB RF')->first();
    expect((float) DB::table('fin_aplicacoes')->where('id', $a)->value('saldo'))->toBe(200.0)->and(rfSaldo($this) - $antes)->toBe(-200.0)
        ->and([$r->tipo, $r->status, (float) $r->valor_total])->toBe(['receber', 'quitado', 12.34]);
});

it('US-FIN-100 · antecipar baixa as contas inteiras e lança a taxa como despesa paga', function () {
    rfLigar($this, 'antecipar');
    $v = $this->transacao('sell', 300);
    $ids = [(int) $this->tituloDe($v)->id, rfTitulo($this, 'receber', 200)];
    $dados = ['titulos' => $ids, 'taxa' => 17.5, 'quem' => 'Banco RF', 'conta' => $this->conta, 'data' => '2031-04-15'];
    $p = rfPrevia($this, 'antecipacao', $dados)->assertOk();
    expect($p->json('resumo.2.1'))->toBe('R$ 482,50')->and($p->json('resumo.1.1'))->toBe('R$ 17,50 (3,50%)');
    rfFazer($this, 'antecipacao', $dados)->assertSessionHas('success');
    $taxa = DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('cliente_descricao', 'Banco RF')->first();
    $entrou = (float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('valor_baixa') - (float) DB::table('fin_titulo_baixas')->where('titulo_id', $taxa->id)->sum('valor_baixa');
    expect($entrou)->toBe(482.5)->and($taxa->status)->toBe('quitado')->and($v->fresh()->payment_status)->toBe('paid')->and(rfT($ids[1])->status)->toBe('quitado');
    rfPrevia($this, 'antecipacao', ['taxa' => 500] + $dados)->assertStatus(422);
});

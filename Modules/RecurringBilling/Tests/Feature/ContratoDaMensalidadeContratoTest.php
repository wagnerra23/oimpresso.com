<?php

declare(strict_types=1);

// @covers-us US-RB-072

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\RotinaDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-01..14 — o que se combina num contrato e o que sai na fatura. Valores fictícios, conferidos à mão. */
beforeEach(fn () => $this->prepararCarteira());
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-01 · tudo nasce desligado: a ação recusa e a fatura sai como sempre', function () {
    $s = $this->contrato(['metadata' => json_encode(['valor' => '80.00', 'ciclo' => 'mensal']), 'licencas_contratadas' => 3, 'preco_por_licenca_centavos' => 5000]);
    expect(array_filter(app(FuncoesDaMensalidade::class)->todas($this->biz)))->toBe([])
        ->and(fn () => $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'unico', 'descricao' => 'x', 'valor_centavos' => 100]))->toThrow(DomainException::class, 'Função desligada')
        ->and(fn () => $this->contratos()->trocar($this->biz, $s->id, ['licencas' => 5]))->toThrow(DomainException::class, 'Função desligada')
        ->and(fn () => $this->contratos()->cancelarNoFim($this->biz, $s->id, 'outro'))->toThrow(DomainException::class, 'Função desligada')
        ->and(app(RotinaDosContratos::class)->rodar($this->biz))->each->toBe(0);
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '100.00']]);
});

it('UC-RBCTR-01 · ligar numa empresa não liga na vizinha nem apaga o resto das configurações dela', function () {
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['outra' => ['a' => 1]])]);
    $this->ligar(['itens'], ['multa_percentual' => 3]);
    $this->ligar(['proporcional']);
    $f = app(FuncoesDaMensalidade::class);
    expect($f->ligada($this->biz, 'itens'))->toBeTrue()->and($f->ligada($this->biz, 'proporcional'))->toBeTrue()->and($f->ligada($this->vizinho, 'itens'))->toBeFalse()
        ->and($f->parametro($this->biz, 'multa_percentual'))->toBe(3.0)->and($f->parametro($this->vizinho, 'multa_percentual'))->toBe(2.0)
        ->and($f->empresasComFuncao())->toBe([$this->biz])
        ->and(json_decode((string) DB::table('business')->where('id', $this->biz)->value('common_settings'), true)['outra'])->toBe(['a' => 1]);
    $this->artisan('rb:funcoes', ['--business' => $this->biz, '--desligar' => 'itens'])->assertSuccessful();
    expect($f->ligada($this->biz, 'itens'))->toBeFalse()->and($f->ligada($this->biz, 'proporcional'))->toBeTrue();
});

it('UC-RBCTR-02 · implantação uma vez, módulo todo mês, desconto por dois meses e crédito até acabar', function () {
    $this->ligar(['itens']);
    $s = $this->contrato();
    $l = fn (array $d) => $this->contratos()->lancar($this->biz, $s->id, $d, $this->usuario);
    $l(['tipo' => 'unico', 'descricao' => 'Implantação', 'valor_centavos' => 25000]);
    $l(['tipo' => 'item', 'descricao' => 'Módulo extra', 'valor_centavos' => 3050]);
    $l(['tipo' => 'desconto', 'descricao' => 'Boas-vindas', 'percentual' => 10.0, 'vezes' => 2]);
    $l(['tipo' => 'credito', 'descricao' => 'Crédito', 'valor_centavos' => 40000]);
    foreach (['2031-01-20', '2031-02-20', '2031-03-20', '2031-04-20'] as $d) { $this->gerar($d); }
    // jan: 100 + 250 + 30,50 - 10 = 370,50, coberto pelo crédito de 400 (sobram 29,50): sem fatura.
    // fev: 100 + 30,50 - 10 = 120,50 - 29,50 = 91,00. mar e abr: 130,50, sem desconto.
    expect($this->faturas($s))->toBe([['2031-02-20', '91.00'], ['2031-03-20', '130.50'], ['2031-04-20', '130.50']])
        ->and($s->fresh()->next_due_date->toDateString())->toBe('2031-05-20');
});

it('UC-RBCTR-03 · cancelar a fatura devolve o que ela usou, uma vez só', function () {
    $this->ligar(['itens']);
    $s = $this->contrato();
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'unico', 'descricao' => 'Implantação', 'valor_centavos' => 25000]);
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'credito', 'descricao' => 'Crédito', 'valor_centavos' => 5000]);
    $this->gerar('2031-01-20');
    $f = DB::table('rb_invoices')->where('subscription_id', $s->id)->first();
    expect($f->valor)->toBe('300.00');
    app(AssinaturaCobrancaService::class)->cancelInvoice($this->biz, (int) $f->id, 'ACERTOS');
    app(AssinaturaCobrancaService::class)->cancelInvoice($this->biz, (int) $f->id, 'ACERTOS');
    expect(Lancamento::query()->where('subscription_id', $s->id)->orderBy('id')->get()->map(fn ($l) => [$l->tipo, $l->usadas, $l->consumido_centavos])->all())
        ->toBe([['unico', 0, 0], ['credito', 0, 0]]);
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-02-20', '300.00']]);
});

it('UC-RBCTR-04 · troca de plano no meio do mês cobra só os dias que faltam, e a prévia é o que se cobra', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato(['next_due_date' => '2031-01-31']);
    $this->fatura($s, '2030-12-31', ['status' => 'paid']);
    $novo = $this->plano(['valor' => '193.00']);
    // 21 de 31 dias (10/01 a 31/01): 93,00 × 21 ÷ 31 = 63,00.
    $previa = $this->contratos()->simularTroca($this->biz, $s->id, ['plan_id' => $novo]);
    expect($previa)->toMatchArray(['antes' => 10000, 'depois' => 19300, 'dias_restantes' => 21, 'dias_do_ciclo' => 31, 'acerto' => 6300])
        ->and($this->contratos()->trocar($this->biz, $s->id, ['plan_id' => $novo], $this->usuario))->toBe($previa);
    $this->gerar('2031-01-31');
    $this->gerar('2031-02-28');
    expect($this->faturas($s))->toBe([['2030-12-31', '100.00'], ['2031-01-31', '256.00'], ['2031-02-28', '193.00']]);
});

it('UC-RBCTR-04 · trocar para um plano menor vira crédito; contrato que ainda não faturou não tem acerto', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato(['next_due_date' => '2031-01-31']);
    $menor = $this->plano(['valor' => '38.00']);
    expect($this->contratos()->simularTroca($this->biz, $s->id, ['plan_id' => $menor])['acerto'])->toBe(0);
    $this->fatura($s, '2030-12-31', ['status' => 'paid']);
    $this->contratos()->trocar($this->biz, $s->id, ['plan_id' => $menor]);
    $this->gerar('2031-01-31');
    // -62,00 × 21 ÷ 31 = -42,00: não sobra nada a pagar em janeiro, e 4,00 abatem em fevereiro.
    $this->gerar('2031-02-28');
    expect($this->faturas($s))->toBe([['2030-12-31', '100.00'], ['2031-02-28', '34.00']]);
});

it('UC-RBCTR-04 · plano de outra empresa, desativado ou de outro prazo é recusado', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato();
    foreach ([$this->plano([], $this->vizinho), $this->plano(['ativo' => 0]), $this->plano(['ciclo' => 'yearly'])] as $p) {
        expect(fn () => $this->contratos()->trocar($this->biz, $s->id, ['plan_id' => $p]))->toThrow(DomainException::class);
    }
    expect(fn () => $this->contratos()->trocar($this->vizinho, $s->id, ['plan_id' => $this->plano()]))->toThrow(DomainException::class);
});

it('UC-RBCTR-05 · mensalidade por licença com faixa: mudar o número muda o valor e cobra os dias', function () {
    $this->ligar(['licencas', 'proporcional']);
    $p = $this->plano(['metadata' => json_encode(['faixas' => [['ate' => 3, 'preco_centavos' => 10000], ['ate' => 10, 'preco_centavos' => 8000], ['ate' => null, 'preco_centavos' => 6000]]])]);
    $s = $this->contrato(['plan_id' => $p, 'licencas_contratadas' => 3, 'next_due_date' => '2031-01-31']);
    $this->fatura($s, '2030-12-31', ['status' => 'paid']);
    expect($this->contratos()->mensalidade($s))->toBe(30000);
    // 3 × 100 = 300 → 6 × 80 = 480. 180 × 21 ÷ 31 = 121,94.
    expect($this->contratos()->trocar($this->biz, $s->id, ['licencas' => 6])['acerto'])->toBe(12194);
    $this->gerar('2031-01-31');
    expect($this->faturas($s)[1])->toBe(['2031-01-31', '601.94']);
    // Preço combinado no contrato vence a faixa.
    $s->fresh()->update(['preco_por_licenca_centavos' => 7000]);
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(42000);
});

it('UC-RBCTR-06 · trocar o dia de vencimento não pula mês, cobra a diferença e guarda o dia 31', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato(['next_due_date' => '2031-01-20', 'plan_id' => $this->plano(['valor' => '90.00'])]);
    // 20/01 → 31/01: 11 dias a mais × 3,00 = 33,00.
    expect($this->contratos()->mudarDia($this->biz, $s->id, 31))->toBe(['de' => '2031-01-20', 'para' => '2031-01-31', 'dias' => 11, 'acerto' => 3300]);
    foreach (['2031-01-31', '2031-02-28', '2031-03-31'] as $d) { $this->gerar($d); }
    expect($this->faturas($s))->toBe([['2031-01-31', '123.00'], ['2031-02-28', '90.00'], ['2031-03-31', '90.00']]);

    // Dia que já passou no mês vai para o seguinte, e um dia antes credita.
    $t = $this->contrato(['next_due_date' => '2031-01-20', 'plan_id' => $this->plano(['valor' => '90.00'])]);
    expect($this->contratos()->simularDia($this->biz, $t->id, 5))->toBe(['de' => '2031-01-20', 'para' => '2031-02-05', 'dias' => 16, 'acerto' => 4800])
        ->and($this->contratos()->simularDia($this->biz, $t->id, 15))->toBe(['de' => '2031-01-20', 'para' => '2031-01-15', 'dias' => -5, 'acerto' => -1500]);
});

it('UC-RBCTR-07 · adiar uma fatura muda só ela, leva a conta a receber junto e não deixa mês sem cobrança', function () {
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
    foreach ([$this->biz, $this->vizinho] as $b) { $this->ligar(['adiar_fatura'], [], $b); }
    $s = $this->contrato();
    $this->gerar('2031-01-20');
    $f = (int) DB::table('rb_invoices')->where('subscription_id', $s->id)->value('id');
    $titulo = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'recurring')->where('origem_id', $f)->first();
    expect($titulo())->not->toBeNull();
    app(FaturaEmAberto::class)->mudarVencimento($this->biz, $f, '2031-02-05', $this->usuario);
    expect(substr((string) $titulo()->vencimento, 0, 10))->toBe('2031-02-05')->and($s->fresh()->next_due_date->toDateString())->toBe('2031-02-20');
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-02-05', '100.00'], ['2031-02-20', '100.00']]);

    // Com cobrança no banco, paga ou de outra empresa: recusa.
    DB::table('rb_invoices')->where('id', $f)->update(['gateway' => 'inter', 'gateway_ref' => 'x']);
    expect(fn () => app(FaturaEmAberto::class)->mudarVencimento($this->biz, $f, '2031-02-10'))->toThrow(DomainException::class, 'já tem boleto')
        ->and(fn () => app(FaturaEmAberto::class)->mudarVencimento($this->vizinho, $f, '2031-02-10'))->toThrow(DomainException::class, 'não encontrada')
        ->and(fn () => app(FaturaEmAberto::class)->mudarVencimento($this->biz, $f, '2031-01-01'))->toThrow(DomainException::class, 'passado');
});

it('UC-RBCTR-08 · com o valor do contrato ligado, subir o preço do plano não muda quem já é cliente', function () {
    $s = $this->contrato(['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    DB::table('rb_plans')->where('id', $s->plan_id)->update(['valor' => '150.00']);
    $this->ligar(['valor_do_contrato']);
    $this->gerar('2031-01-20');
    app(FuncoesDaMensalidade::class)->definir($this->biz, ['valor_do_contrato' => false]);
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '100.00'], ['2031-02-20', '150.00']]);
});

it('UC-RBCTR-09 · o teste grátis não cobra e vira cobrança sozinho quando acaba', function () {
    $this->ligar(['teste_gratis']);
    $s = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-25', 'next_due_date' => '2031-01-25', 'billing_anchor_date' => '2031-01-25']);
    $rotina = app(RotinaDosContratos::class);
    expect($rotina->rodar($this->biz, Carbon::parse('2031-01-24'))['testes_encerrados'])->toBe(0);
    $this->gerar('2031-01-24');
    expect($this->faturas($s))->toBe([])
        ->and($rotina->rodar($this->biz, Carbon::parse('2031-01-25'))['testes_encerrados'])->toBe(1)
        ->and($rotina->rodar($this->biz, Carbon::parse('2031-01-25'))['testes_encerrados'])->toBe(0);
    $this->gerar('2031-01-25');
    expect($this->faturas($s))->toBe([['2031-01-25', '100.00']]);
});

it('UC-RBCTR-10 · no fim da vigência o contrato renova, ou para de cobrar, conforme o combinado', function () {
    $this->ligar(['vigencia']);
    $renova = $this->contrato();
    $para = $this->contrato();
    $this->contratos()->combinar($this->biz, $renova->id, ['vigencia_fim' => '2031-01-20', 'renovacao' => 'automatica', 'vigencia_meses' => 6], $this->usuario);
    $this->contratos()->combinar($this->biz, $para->id, ['vigencia_fim' => '2031-02-20', 'renovacao' => 'encerra'], $this->usuario);
    $rotina = app(RotinaDosContratos::class);
    foreach (['2031-01-20', '2031-02-20'] as $d) { $rotina->rodar($this->biz, Carbon::parse($d)); $this->gerar($d); }
    expect($renova->fresh()->vigencia_fim->toDateString())->toBe('2031-07-20')->and(count($this->faturas($renova)))->toBe(2)
        ->and($para->fresh()->status)->toBe('canceled')->and($this->faturas($para))->toBe([['2031-01-20', '100.00']]);
});

it('UC-RBCTR-10 · fatura gerada com antecedência também respeita o fim do contrato', function () {
    $s = $this->contrato(['vigencia_fim' => '2031-01-20', 'renovacao' => 'encerra']);
    app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->biz, '2031-01-10', false, 15);
    expect($this->faturas($s))->toBe([]);
});

it('UC-RBCTR-11 · cancelar no fim do período: usa até a data, não gera fatura nova e dá para desistir', function () {
    $this->ligar(['vigencia']);
    $s = $this->contrato();
    expect($this->contratos()->cancelarNoFim($this->biz, $s->id, 'preço', $this->usuario))->toBe('2031-01-20')->and($s->fresh()->status)->toBe('active');
    $this->contratos()->desistirDoCancelamento($this->biz, $s->id, $this->usuario);
    expect($s->fresh()->cancelar_em)->toBeNull();
    $this->contratos()->cancelarNoFim($this->biz, $s->id, 'preço', $this->usuario);
    app(RotinaDosContratos::class)->rodar($this->biz, Carbon::parse('2031-01-20'));
    $this->gerar('2031-01-20');
    expect($s->fresh()->status)->toBe('canceled')->and($s->fresh()->churn_reason)->toBe('preço')->and($this->faturas($s))->toBe([]);
});

it('UC-RBCTR-12 · cliente que voltou: o mesmo contrato volta a cobrar da data dita, sem os meses fora', function () {
    $this->ligar(['vigencia']);
    $s = $this->contrato(['status' => 'canceled', 'canceled_at' => '2030-08-01', 'churn_reason' => 'outro', 'next_due_date' => '2030-08-20']);
    $this->contratos()->reabrir($this->biz, $s->id, '2031-02-10', $this->usuario);
    $this->gerar('2031-02-10');
    expect($this->faturas($s))->toBe([['2031-02-10', '100.00']])->and($s->fresh()->canceled_at)->toBeNull()
        ->and(fn () => $this->contratos()->reabrir($this->biz, $s->id, '2031-03-10'))->toThrow(DomainException::class);
});

it('UC-RBCTR-13 · multa por sair antes da fidelidade: percentual das mensalidades que faltam', function () {
    $s = $this->contrato(['fidelidade_ate' => '2031-07-10', 'multa_fidelidade_percentual' => '20.00']);
    // 6 meses × 100,00 × 20% = 120,00.
    expect($this->contratos()->multaDeFidelidade($this->biz, $s->id, Carbon::parse('2031-01-10')))->toBe(12000)
        ->and($this->contratos()->multaDeFidelidade($this->biz, $s->id, Carbon::parse('2031-07-10')))->toBe(0);
});

it('UC-RBCTR-14 · valor que muda em datas combinadas', function () {
    $this->ligar(['vigencia', 'valor_do_contrato']);
    $s = $this->contrato(['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $this->contratos()->agendarValor($this->biz, $s->id, '2031-02-01', 12000, $this->usuario);
    $this->contratos()->agendarValor($this->biz, $s->id, '2031-04-01', 15000, $this->usuario);
    foreach (['2031-01-20', '2031-02-20', '2031-03-20', '2031-04-20'] as $d) {
        app(RotinaDosContratos::class)->rodar($this->biz, Carbon::parse($d));
        $this->gerar($d);
    }
    expect(array_column($this->faturas($s), 1))->toBe(['100.00', '120.00', '120.00', '150.00']);
});

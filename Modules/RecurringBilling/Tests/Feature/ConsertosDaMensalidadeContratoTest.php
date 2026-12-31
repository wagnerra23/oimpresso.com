<?php

declare(strict_types=1);

// @covers-us US-RB-079

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Services\AcordoDeDivida;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\AssinaturaService;
use Modules\RecurringBilling\Services\BloqueioPorAtraso;
use Modules\RecurringBilling\Services\CobradorPixAutomatico;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\PlanilhaDeContratos;
use Modules\RecurringBilling\Services\ReajusteDosContratos;
use Modules\RecurringBilling\Services\RotinaDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-52..76 — o que a avaliação independente reprovou. Cada caso falha sem o conserto. Valores fictícios, contados à mão. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->entrar = function (array $permissoes): void {
        $u = $this->usuarioComPermissoes(array_merge(['recurringbilling.access'], $permissoes), $this->seededTenant());
        $this->actingAs($u)->withSession(['user.business_id' => $this->biz, 'user.id' => $u->id, 'business.id' => $this->biz]);
    };
    $this->tudo = ['recurringbilling.subscriptions.manage', 'recurringbilling.subscriptions.cancel', 'recurringbilling.plans.manage', 'recurringbilling.invoices.view',
        'recurringbilling.invoices.charge', 'recurringbilling.invoices.cancel', 'recurringbilling.configuracoes.manage'];
    $this->cnpj = '11222333000181'; // pii-allowlist — CNPJ fictício de documentação
    $this->rodar = fn () => app(RotinaDosContratos::class)->rodar($this->biz);
    $this->bloqueada = fn (): bool => (bool) DB::table('business')->where('id', $this->vizinho)->value('officeimpresso_bloqueado');
    $this->donaDasLicencas = function (): void {
        config(['officeimpresso.mensalidade_business_id' => $this->biz]);
        DB::table('business')->where('id', $this->vizinho)->update(['cnpj' => $this->cnpj, 'officeimpresso_bloqueado' => 0]);
    };
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-52 · plano a cada 15 dias: quem já era cliente segue cobrado por mês até a empresa ligar; contrato novo cobra em dias', function () {
    $p = $this->plano(['ciclo' => 'custom', 'ciclo_dias' => 15]);
    $antigo = $this->contrato(['plan_id' => $p]);
    $novo = $this->contrato(['plan_id' => $p, 'preco_proprio' => 1]);
    $this->artisan('rb:regras-novas', ['--business' => $this->biz])->expectsOutputToContain('a cada tantos dias')->assertSuccessful();
    $this->artisan('rb:conferir-assinaturas', ['--business' => $this->biz])->expectsOutputToContain('1 em plano "a cada tantos dias"')->assertSuccessful();
    foreach (['2031-01-20', '2031-02-04', '2031-02-20'] as $d) { $this->gerar($d); }
    expect(array_column($this->faturas($antigo), 0))->toBe(['2031-01-20', '2031-02-20'])->and(array_column($this->faturas($novo), 0))->toBe(['2031-01-20', '2031-02-04', '2031-02-19']);
    $this->ligar(['ciclo_em_dias']);
    $this->gerar('2031-03-20');
    $this->gerar('2031-04-04');
    expect(array_column($this->faturas($antigo), 0))->toBe(['2031-01-20', '2031-02-20', '2031-03-20', '2031-04-04']);
});

it('UC-RBCTR-53 · ligar o teste grátis não cobra os meses que passaram; o que acaba hoje cobra no dia', function () {
    $parado = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2030-06-15', 'next_due_date' => '2030-06-15']);
    $hoje = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-10', 'next_due_date' => '2031-01-10']);
    $depois = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-08', 'next_due_date' => '2031-01-25']);
    $this->ligar(['teste_gratis']);
    ($this->rodar)();
    foreach (range(0, 7) as $n) { $this->gerar(now()->addDays($n)->toDateString()); }
    expect($this->faturas($parado))->toBe([['2031-01-10', '100.00']])->and($this->faturas($hoje))->toBe([['2031-01-10', '100.00']])
        ->and($depois->fresh()->next_due_date->toDateString())->toBe('2031-01-25')->and($this->faturas($depois))->toBe([]);
});

it('UC-RBCTR-54 · acordo com o banco fora do ar: a fatura antiga não conta de novo, não bloqueia quem está em dia e é cancelada quando o banco volta', function () {
    ($this->donaDasLicencas)();
    $this->ligar(['acordo', 'bloqueio']);
    $s = $this->contrato(['contact_id' => $this->cliente(['tax_number' => $this->cnpj]), 'next_due_date' => '2031-06-20']);
    $velha = $this->fatura($s, '2030-11-01');
    $banco = Mockery::mock(AssinaturaCobrancaService::class);
    $banco->shouldReceive('cancelInvoice')->andReturn(['ok' => false, 'error' => 'fora do ar']);
    $this->app->instance(AssinaturaCobrancaService::class, $banco);
    $r = app(AcordoDeDivida::class)->fechar($this->biz, [$velha], 2, '2031-01-20', 0.0, $this->usuario);
    expect($r['nao_canceladas'])->toHaveCount(1);
    ($this->rodar)();
    expect(DB::table('rb_invoices')->where('id', $velha)->value('status'))->toBe('open')->and(($this->bloqueada)())->toBeFalse()
        ->and(app(NumerosDosContratos::class)->atrasados($this->biz, Carbon::today())['clientes'])->toBe([])
        ->and(app(NumerosDosContratos::class)->conferencia($this->biz, Carbon::today())['fatura_do_acordo_viva'][0]['id'])->toBe($velha)
        ->and(fn () => app(AcordoDeDivida::class)->simular($this->biz, [$velha], 1, '2031-01-20'))->toThrow(DomainException::class, 'outro acordo');
    $this->app->forgetInstance(AssinaturaCobrancaService::class);
    ($this->rodar)();
    expect(DB::table('rb_invoices')->where('id', $velha)->value('status'))->toBe('canceled')->and(DB::table('rb_acordos')->where('business_id', $this->biz)->value('status'))->toBe('ativo');
});

it('UC-RBCTR-55 · o mesmo envio repetido lança uma vez: implantação, oferta aceita, e também sem a chave', function () {
    $this->ligar(['itens']);
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    $l = ['tipo' => 'unico', 'descricao' => 'Implantação', 'valor_centavos' => 25000];
    foreach (range(1, 3) as $_) { $this->postJson("/recurring-billing/{$s->id}/contrato/lancar", $l + ['envio' => 'aaa'])->assertOk(); }
    expect(Lancamento::query()->where('subscription_id', $s->id)->count())->toBe(1);
    $this->postJson("/recurring-billing/{$s->id}/contrato/lancar", $l + ['envio' => 'bbb'])->assertOk();
    expect(Lancamento::query()->where('subscription_id', $s->id)->count())->toBe(2);

    $t = $this->contrato();
    foreach (range(1, 3) as $_) { $this->postJson("/recurring-billing/{$t->id}/contrato/lancar", $l)->assertOk(); }
    foreach (range(1, 3) as $_) { $this->postJson("/recurring-billing/{$t->id}/contrato/oferta", ['oferta' => 'Três meses', 'aceita' => true, 'percentual' => 20, 'vezes' => 3])->assertOk(); }
    expect(Lancamento::query()->where('subscription_id', $t->id)->orderBy('id')->pluck('tipo')->all())->toBe(['unico', 'desconto'])->and($t->fresh()->metadata['ofertas'])->toHaveCount(1);
    // Passado o instante, lançar igual outra vez é outra cobrança mesmo.
    Carbon::setTestNow('2031-01-10 09:05:00');
    $this->postJson("/recurring-billing/{$t->id}/contrato/lancar", $l)->assertOk();
    expect(Lancamento::query()->where('subscription_id', $t->id)->where('tipo', 'unico')->count())->toBe(2);
});

it('UC-RBCTR-57 · pausar com data: volta sozinha só na empresa que ligou, e a resposta diz qual dos dois', function () {
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    $r = $this->postJson("/recurring-billing/{$s->id}/pausar", ['paused_until' => '2031-03-05'])->assertOk();
    expect($r->json('msg'))->toContain('não volta sozinha')->and($s->fresh()->paused_until->toDateString())->toBe('2031-03-05');
    Carbon::setTestNow('2031-03-05 09:00:00');
    expect(app(AssinaturaService::class)->retomarVencidas($this->biz)['retomadas'])->toBe(0);
    $this->ligar(['volta_da_pausa']);
    expect(app(AssinaturaService::class)->retomarVencidas($this->biz)['retomadas'])->toBe(1)->and($s->fresh()->status)->toBe('active')->and($s->fresh()->next_due_date->toDateString())->toBe('2031-03-20');
    $this->postJson("/recurring-billing/{$s->id}/pausar", ['paused_until' => '2031-04-05'])->assertOk()->assertJsonPath('msg', "Assinatura #{$s->id} pausada até 05/04/2031. Volta sozinha nesse dia.");
});

it('UC-RBCTR-58 · CNPJ que está só no cadastro em página inteira vale no bloqueio, na licença a mais, no protesto e na planilha', function () {
    ($this->donaDasLicencas)();
    $this->ligar(['bloqueio']);
    $c = $this->cliente(['cpf_cnpj' => '11.222.333/0001-81', 'tax_number' => null]); // pii-allowlist — CNPJ fictício
    $s = $this->contrato(['contact_id' => $c, 'licencas_contratadas' => 1]);
    $this->fatura($s, '2030-10-01');
    DB::table('licenca_computador')->where('business_id', $this->vizinho)->delete();
    foreach ([1, 2] as $n) { DB::table('licenca_computador')->insert(['business_id' => $this->vizinho, 'bloqueado' => 0, 'hd' => "HD-F-{$n}"]); }
    $n = app(NumerosDosContratos::class);
    expect(app(BloqueioPorAtraso::class)->lista($this->biz)[0]['situacao'])->toBe('vai_bloquear')
        ->and($n->licencasAcima($this->biz)[0])->toMatchArray(['contato' => $c, 'contratadas' => 1, 'em_uso' => 2])
        ->and($n->paraProtesto($this->biz, Carbon::today())[0]['falta'])->not->toContain('CPF ou CNPJ');
    ($this->rodar)();
    expect(($this->bloqueada)())->toBeTrue();
    $r = app(PlanilhaDeContratos::class)->importar($this->biz, "cliente;valor;ciclo;vencimento\n11222333000181;100,00;mensal;20/02/2031\n", false);
    expect($r['validas'])->toBe(1);
    // Procurar pelo documento acha o contrato e a fatura.
    foreach ([\Modules\RecurringBilling\Repositories\SubscriptionRepository::class, \Modules\RecurringBilling\Repositories\InvoiceRepository::class] as $lista) {
        $achados = app($lista)->paginatedForIndex($this->biz, ['busca' => '11.222.333/0001-81']); // pii-allowlist — CNPJ fictício
        expect($achados->total())->toBe(1)->and(\Modules\RecurringBilling\Support\DocumentoDoCliente::de($achados->first()->contact))->toBe('11.222.333/0001-81'); // pii-allowlist — CNPJ fictício
    }
});

it('UC-RBCTR-59 · dividir o desconto, dar crédito ou baixar o valor não escapa da segunda aprovação', function () {
    $this->ligar(['itens', 'segunda_aprovacao', 'proporcional', 'vigencia', 'valor_do_contrato', 'licencas'], ['desconto_sem_aprovacao' => 10]);
    $s = $this->contrato(['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $d = fn (array $x) => $this->contratos()->lancar($this->biz, $s->id, $x + ['tipo' => 'desconto', 'descricao' => 'D'.uniqid()], $this->usuario)->aguarda_aprovacao;
    expect($d(['percentual' => 6.0]))->toBeFalse()->and($d(['valor_centavos' => 400]))->toBeFalse()->and($d(['percentual' => 1.0]))->toBeTrue()
        ->and($d(['tipo' => 'credito', 'valor_centavos' => 90000]))->toBeTrue();
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '90.00']]);

    $t = $this->contrato(['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $baixa = fn (int $c) => $this->contratos()->trocar($this->biz, $t->id, ['valor_centavos' => $c]);
    expect(fn () => $baixa(4000))->toThrow(DomainException::class, 'passa do limite')->and($baixa(9500)['depois'])->toBe(9500)
        ->and(fn () => $baixa(8800))->toThrow(DomainException::class, 'passa do limite')
        ->and(fn () => $this->contratos()->agendarValor($this->biz, $t->id, '2031-03-01', 5000))->toThrow(DomainException::class, 'passa do limite')
        ->and(app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->biz, $t->id, ['valor' => 50.0])['ok'])->toBeFalse()
        ->and($this->contratos()->lancar($this->biz, $t->id, ['tipo' => 'desconto', 'descricao' => 'Mais um', 'percentual' => 6.0], $this->usuario)->aguarda_aprovacao)->toBeTrue()
        ->and($baixa(20000)['depois'])->toBe(20000);
    $u = $this->contrato(['licencas_contratadas' => 2, 'preco_por_licenca_centavos' => 5000]);
    expect(fn () => $this->contratos()->combinar($this->biz, $u->id, ['preco_por_licenca_centavos' => 1000]))->toThrow(DomainException::class, 'passa do limite');
});

it('UC-RBCTR-60 · prazo apagado na tela volta ao padrão, e nunca bloqueia com um dia de atraso', function () {
    ($this->entrar)($this->tudo);
    $f = app(FuncoesDaMensalidade::class);
    $this->ligar([], ['dias_para_bloquear' => 40]);
    $this->postJson('/recurring-billing/contratos/funcoes', ['parametros' => ['dias_para_bloquear' => null, 'multa_percentual' => 0]])->assertOk();
    expect($f->parametro($this->biz, 'dias_para_bloquear'))->toBe(15.0)->and($f->parametro($this->biz, 'multa_percentual'))->toBe(0.0);
    $this->postJson('/recurring-billing/contratos/funcoes', ['parametros' => ['dias_para_bloquear' => 0]])->assertStatus(422);
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['rb_funcoes' => ['parametros' => ['dias_para_bloquear' => 0]]])]);
    expect($f->parametro($this->biz, 'dias_para_bloquear'))->toBe(15.0);
});

it('UC-RBCTR-61 · um reajuste por ano: antes da data não entra, e data atrasada não reajusta duas vezes no mesmo dia', function () {
    $this->ligar(['reajuste', 'valor_do_contrato']);
    $c = fn (string $em) => $this->contrato(['reajuste_indice' => 'fixo', 'reajuste_percentual' => 10, 'reajuste_em' => $em, 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $r = app(ReajusteDosContratos::class);
    [$cedo, $atrasado, $aHora] = [$c('2031-04-01'), $c('2028-01-05'), $c('2031-01-20')];
    expect($r->previa($this->biz, [$cedo->id])[0]['motivo'])->toBe('só a partir de 01/04/2031')->and($r->previa($this->biz, [$aHora->id])[0]['motivo'])->toBeNull();
    $r->aplicar($this->biz, [$atrasado->id], 11000);
    expect($atrasado->fresh()->reajuste_em->toDateString())->toBe('2032-01-05')->and($this->contratos()->mensalidade($atrasado->fresh()))->toBe(11000)
        ->and(fn () => $r->aplicar($this->biz, [$atrasado->id], 12100))->toThrow(DomainException::class);
    $r->desfazer($this->biz, $r->lotes($this->biz)[0]['lote']);
    expect($atrasado->fresh()->reajuste_em->toDateString())->toBe('2028-01-05');
});

it('UC-RBCTR-62 · quem vence no 31: a troca conta o ciclo certo em fevereiro, e pedir o dia 31 em fevereiro volta ao 31 em março', function () {
    $this->ligar(['proporcional']);
    Carbon::setTestNow('2031-01-31 09:00:00');
    $s = $this->contrato(['next_due_date' => '2031-02-28', 'billing_anchor_date' => '2030-12-31']);
    foreach (['2030-12-31', '2031-01-31'] as $v) { $this->fatura($s, $v, ['status' => 'paid']); }
    $novo = $this->plano(['valor' => '193.00']);
    expect($this->contratos()->simularTroca($this->biz, $s->id, ['plan_id' => $novo]))->toMatchArray(['dias_do_ciclo' => 28, 'dias_restantes' => 28, 'acerto' => 9300]);
    Carbon::setTestNow('2031-02-14 09:00:00');
    expect($this->contratos()->simularTroca($this->biz, $s->id, ['plan_id' => $novo])['acerto'])->toBe(4650);

    Carbon::setTestNow('2031-02-05 09:00:00');
    $t = $this->contrato(['next_due_date' => '2031-02-20', 'billing_anchor_date' => '2030-06-20']);
    foreach (['2030-12-20', '2031-01-20'] as $v) { $this->fatura($t, $v, ['status' => 'paid']); }
    $this->contratos()->mudarDia($this->biz, $t->id, 31);
    foreach (['2031-02-28', '2031-03-31', '2031-04-30', '2031-05-31'] as $d) { $this->gerar($d); }
    expect(array_column($this->faturas($t), 0))->toBe(['2030-12-20', '2031-01-20', '2031-02-28', '2031-03-31', '2031-04-30', '2031-05-31']);
});

it('UC-RBCTR-63 · sair antes da fidelidade: quem cancela decide, e a multa vira fatura uma vez', function () {
    $this->ligar(['vigencia']);
    ($this->entrar)($this->tudo);
    // Faltam 5 meses de 100,00; 20% dá 100,00.
    $x = ['fidelidade_ate' => '2031-06-10', 'multa_fidelidade_percentual' => 20];
    $multas = fn ($s) => Invoice::query()->where('subscription_id', $s->id)->where('metadata->tipo', 'multa')->get()->map(fn ($f) => [(string) $f->valor, $f->vencimento->toDateString()])->all();
    $s = $this->contrato($x);
    $this->postJson("/recurring-billing/{$s->id}/cancelar", ['churn_reason' => 'outro'])->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, '100,00'));
    expect($s->fresh()->status)->toBe('active');
    $this->postJson("/recurring-billing/{$s->id}/cancelar", ['churn_reason' => 'outro', 'faturas_a_vencer' => 'cancelar', 'multa' => 'cobrar'])->assertOk();
    expect($s->fresh()->status)->toBe('canceled')->and($multas($s))->toBe([['100.00', '2031-01-20']]);

    $t = $this->contrato($x);
    $this->postJson("/recurring-billing/{$t->id}/cancelar", ['churn_reason' => 'outro', 'multa' => 'dispensar'])->assertOk();
    expect($multas($t))->toBe([]);

    // No fim do período (20/01 a 10/06 são 5 meses): a multa sai no dia em que encerra, e desistir não deixa rastro.
    $u = $this->contrato($x);
    $this->postJson("/recurring-billing/{$u->id}/contrato/cancelar_no_fim", ['churn_reason' => 'outro'])->assertStatus(422);
    $this->postJson("/recurring-billing/{$u->id}/contrato/cancelar_no_fim", ['churn_reason' => 'outro', 'multa' => 'cobrar'])->assertOk();
    $this->postJson("/recurring-billing/{$u->id}/contrato/desistir_do_cancelamento")->assertOk();
    expect($u->fresh()->metadata)->not->toHaveKey('multa_na_saida');
    $this->postJson("/recurring-billing/{$u->id}/contrato/cancelar_no_fim", ['churn_reason' => 'outro', 'multa' => 'cobrar'])->assertOk();
    expect($multas($u))->toBe([]);
    Carbon::setTestNow('2031-01-20 03:00:00');
    ($this->rodar)();
    ($this->rodar)();
    expect($u->fresh()->status)->toBe('canceled')->and($multas($u))->toBe([['100.00', '2031-01-30']]);
});

it('UC-RBCTR-64 · fatura única: filial que está saindo não entra, matriz que está saindo não leva ninguém, e cada vendedor recebe do seu contrato', function () {
    $this->ligar(['fatura_unica', 'vigencia']);
    $m = $this->contrato(['vendedor_id' => $this->usuario, 'comissao_percentual' => 10]);
    $outro = (int) DB::table('users')->insertGetId(['business_id' => $this->biz, 'first_name' => 'Vendedor F', 'username' => 'vf-'.uniqid(), 'password' => 'x', 'user_type' => 'user', 'language' => 'pt', 'created_at' => now(), 'updated_at' => now()]);
    $f = $this->contrato(['contrato_principal_id' => $m->id, 'plan_id' => $this->plano(['valor' => '40.00']), 'vendedor_id' => $outro, 'comissao_percentual' => 10]);
    $sai = $this->contrato(['contrato_principal_id' => $m->id, 'plan_id' => $this->plano(['valor' => '7.00']), 'cancelar_em' => '2031-01-20']);
    $this->gerar('2031-01-20');
    expect($this->faturas($m))->toBe([['2031-01-20', '140.00']])->and($this->faturas($sai))->toBe([]);
    DB::table('rb_invoices')->where('subscription_id', $m->id)->update(['status' => 'paid', 'pago_em' => '2031-01-20']);
    expect(collect(app(NumerosDosContratos::class)->comissoes($this->biz, '2031-01')['vendedores'])->pluck('centavos', 'id')->all())->toEqual([$this->usuario => 1000, $outro => 400]);

    $m->fresh()->update(['cancelar_em' => '2031-02-20']);
    $this->gerar('2031-02-20');
    expect($this->faturas($m))->toHaveCount(1)->and($this->faturas($f))->toBe([['2031-02-20', '40.00']]);
});

it('UC-RBCTR-65 · desconto e item combinados entram na previsão e na receita mensal', function () {
    $this->ligar(['itens']);
    $s = $this->contrato();
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'desconto', 'descricao' => 'Sempre', 'percentual' => 50.0]);
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'desconto', 'descricao' => 'Duas vezes', 'valor_centavos' => 1000, 'vezes' => 2]);
    $p = app(NumerosDosContratos::class)->previsao($this->biz, Carbon::today());
    expect([$p['2031-01'], $p['2031-02'], $p['2031-03']])->toBe([4000, 4000, 5000])->and(app(NumerosDosContratos::class)->porMes($s->fresh()))->toBe(5000)
        ->and(app(\Modules\RecurringBilling\Repositories\SubscriptionRepository::class)->mrrBaselineCached($this->biz))->toBe(50.0);
});

it('UC-RBCTR-66 · valor combinado para uma data, em contrato por licença, é o preço de cada licença', function () {
    $this->ligar(['licencas', 'vigencia']);
    $s = $this->contrato(['licencas_contratadas' => 3, 'preco_por_licenca_centavos' => 5000]);
    expect($this->contratos()->agendarValor($this->biz, $s->id, '2031-02-01', 6000))->toContain('por licença');
    ($this->rodar)();
    $this->gerar('2031-01-20');
    ($this->rodar)();
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '150.00'], ['2031-02-20', '180.00']]);
});

it('UC-RBCTR-67 · com a saída marcada não troca de dia nem de plano; e a função não desliga deixando contrato sem cobrança', function () {
    $this->ligar(['vigencia', 'proporcional', 'teste_gratis']);
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    $this->contratos()->cancelarNoFim($this->biz, $s->id, 'outro');
    expect(fn () => $this->contratos()->mudarDia($this->biz, $s->id, 10))->toThrow(DomainException::class, 'cancelamento marcado')
        ->and(fn () => $this->contratos()->trocar($this->biz, $s->id, ['plan_id' => $this->plano()]))->toThrow(DomainException::class, 'cancelamento marcado');
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'vigencia', 'ligar' => false])->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, '1 contrato'));
    $this->artisan('rb:funcoes', ['--business' => $this->biz, '--desligar' => 'vigencia'])->assertFailed();
    $this->contratos()->desistirDoCancelamento($this->biz, $s->id);
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'vigencia', 'ligar' => false])->assertOk();
    $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-02-01']);
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'teste_gratis', 'ligar' => false])->assertStatus(422);
});

it('UC-RBCTR-68 · bloqueado por engano volta na hora, com aviso pronto, e não bloqueia de novo na mesma noite; pagamento estornado bloqueia', function () {
    ($this->donaDasLicencas)();
    $this->ligar(['bloqueio']);
    ($this->entrar)($this->tudo);
    $c = $this->cliente(['tax_number' => $this->cnpj]);
    $id = $this->fatura($this->contrato(['contact_id' => $c]), '2030-10-01');
    ($this->rodar)();
    expect(($this->bloqueada)())->toBeTrue();
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'bloqueio', 'ligar' => false])->assertStatus(422);
    $this->postJson("/recurring-billing/contratos/desbloquear/{$c}")->assertOk()->assertJsonPath('texto', fn ($t) => str_contains($t, 'por engano'));
    ($this->rodar)();
    expect(($this->bloqueada)())->toBeFalse()->and((string) DB::table('rb_bloqueios')->where('business_id', $this->biz)->value('liberado_por'))->toStartWith('engano');
    $this->postJson("/recurring-billing/contratos/desbloquear/{$c}")->assertStatus(422);

    // Pagou, e o dinheiro voltou: a fatura abre de novo e a rotina bloqueia.
    DB::table('rb_bloqueios')->where('business_id', $this->biz)->delete();
    DB::table('rb_invoices')->where('id', $id)->update(['status' => 'paid']);
    ($this->rodar)();
    expect(($this->bloqueada)())->toBeFalse();
    DB::table('rb_invoices')->where('id', $id)->update(['status' => 'overdue']);
    ($this->rodar)();
    expect(($this->bloqueada)())->toBeTrue();
});

it('UC-RBCTR-69 · mudar o valor na edição: a resposta diz por quanto a próxima fatura sai, e é por isso que ela sai', function () {
    ($this->entrar)($this->tudo);
    $p = $this->plano();
    [$s, $t, $u] = [$this->contrato(['plan_id' => $p]), $this->contrato(['plan_id' => $p]), $this->contrato(['plan_id' => $p, 'metadata' => json_encode(['valor' => '80.00', 'ciclo' => 'mensal'])])];
    $novo = $this->contrato(['plan_id' => $p, 'preco_proprio' => 1]);
    $salvar = fn (int $id) => $this->putJson("/recurring-billing/{$id}", ['valor' => 130, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto'])->assertOk()->json('msg');
    expect($salvar($s->id))->toContain('100,00', 'segue o preço do plano')->and($salvar($novo->id))->toContain('130,00')->not->toContain('segue o preço');
    app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->biz, $u->id, ['forma_pagamento' => 'pix']);
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '100.00']])->and($this->faturas($novo))->toBe([['2031-01-20', '130.00']])->and($this->faturas($t))->toBe([['2031-01-20', '100.00']])->and($this->faturas($u))->toBe([['2031-01-20', '100.00']]);
    $this->ligar(['valor_do_contrato']);
    expect($salvar($s->id))->toContain('130,00')->not->toContain('segue o preço');
});

it('UC-RBCTR-70 · nota, Pix Automático e volta da pausa ligam por empresa, sem variável do servidor, e não ligam na vizinha', function () {
    config(['fiscal.nfse_fatura_recorrente_business_ids' => [], 'recurringbilling.cobrar_pix_automatico' => false]);
    $nota = \Modules\NFSe\Listeners\EmitirNfseDaFaturaRecorrente::class;
    expect($nota::ligadaPara($this->biz))->toBeFalse()->and(CobradorPixAutomatico::ligado($this->biz))->toBeFalse()->and(CobradorPixAutomatico::ligadoEmAlguma())->toBeFalse();
    $this->ligar(['nota_automatica', 'pix_automatico']);
    expect($nota::ligadaPara($this->biz))->toBeTrue()->and($nota::empresas())->toBe([$this->biz])->and($nota::ligadaPara($this->vizinho))->toBeFalse()
        ->and(CobradorPixAutomatico::ligado($this->biz))->toBeTrue()->and(CobradorPixAutomatico::ligado($this->vizinho))->toBeFalse()->and(CobradorPixAutomatico::ligadoEmAlguma())->toBeTrue();
    Http::fake();
    $dela = $this->contrato(['metadata' => json_encode(['pix_automatico' => ['status' => 'APROVADA', 'id_rec' => 'RF']])], $this->vizinho);
    $this->artisan('rb:cobrar-pix-automatico')->assertSuccessful();
    expect($this->faturas($dela))->toBe([]);
    Http::assertNothingSent();
});

it('UC-RBCTR-71 · a revenda vê quem são os clientes dela; o atendimento combinado fica no contrato; a lista filtra pela próxima cobrança', function () {
    $this->ligar(['vigencia']);
    ($this->entrar)($this->tudo);
    $rev = $this->cliente(['name' => 'Revenda ficticia', 'supplier_business_name' => null]);
    $c = $this->cliente(['name' => 'Cliente da revenda', 'supplier_business_name' => null]);
    $s = $this->contrato(['contact_id' => $c, 'revenda_contact_id' => $rev, 'repasse_percentual' => 15]);
    $this->contrato(['revenda_contact_id' => $rev, 'status' => 'canceled', 'next_due_date' => '2031-06-20']);
    $r = app(NumerosDosContratos::class)->comissoes($this->biz, '2031-01')['revendas'][0];
    expect($r)->toMatchArray(['id' => $rev, 'contratos' => 1, 'por_mes' => 10000])
        ->and($r['lista'])->toBe([['id' => (int) $s->id, 'cliente' => 'Cliente da revenda', 'situacao' => 'active', 'por_mes' => 10000, 'repasse' => 15.0]]);

    $this->postJson("/recurring-billing/{$s->id}/contrato/combinar", ['nivel_atendimento' => 'Resposta em 4 horas úteis'])->assertOk();
    $this->getJson("/recurring-billing/{$s->id}/contrato")->assertJsonPath('nivel_atendimento', 'Resposta em 4 horas úteis');
    $this->postJson("/recurring-billing/{$s->id}/contrato/combinar", ['nivel_atendimento' => null])->assertOk();
    expect($s->fresh()->nivel_atendimento)->toBeNull();

    $longe = $this->contrato(['next_due_date' => '2031-03-15']);
    $ids = fn (array $f) => collect(app(\Modules\RecurringBilling\Repositories\SubscriptionRepository::class)->paginatedForIndex($this->biz, $f, 50)->items())->pluck('id')->map(fn ($v) => (int) $v)->all();
    expect($ids(['when' => 'custom', 'from' => '2031-03-01', 'to' => '2031-03-31']))->toBe([(int) $longe->id])->and($ids(['when' => 'custom', 'from' => '2031-01-01', 'to' => '2031-01-31']))->toBe([(int) $s->id]);
});

it('UC-RBCTR-72 · sem permissão a resposta é 403 antes de conferir os campos; filtro em lista não derruba a tela', function () {
    ($this->entrar)([]);
    $s = $this->contrato();
    foreach ([['post', '/recurring-billing'], ['put', "/recurring-billing/{$s->id}"], ['post', "/recurring-billing/{$s->id}/cancelar"], ['post', "/recurring-billing/{$s->id}/pausar"],
        ['post', '/recurring-billing/planos'], ['put', "/recurring-billing/planos/{$s->plan_id}"]] as [$m, $rota]) {
        expect([$rota, $this->{$m.'Json'}($rota, ['paused_until' => 'x', 'valor' => 'x'])->getStatusCode()])->toBe([$rota, 403]);
    }
    ($this->entrar)($this->tudo);
    $this->ligar(['cupom']);
    $this->postJson('/recurring-billing/contratos/cupons', ['codigo' => ['a'], 'percentual' => 5])->assertStatus(422);
    foreach (['/recurring-billing?q[]=x&status[]=y&when[]=z', '/recurring-billing/faturas?q[]=x&status[]=y&periodo[]=z', '/recurring-billing/planos?q[]=x'] as $u) { $this->get($u)->assertOk(); }
    $this->postJson('/recurring-billing/planos', ['name' => ['a'], 'slug' => ['b']])->assertStatus(422);
});

it('UC-RBCTR-73 · outro sistema lê contratos e faturas pelo token: só a empresa dele, só com a permissão', function () {
    $s = $this->contrato();
    $f = $this->fatura($s, '2031-01-20', ['metadata' => json_encode(['linhas' => [['descricao' => 'Mensalidade', 'centavos' => 10000]]])]);
    $dela = $this->contrato([], $this->vizinho);
    $fDela = $this->fatura($dela, '2031-01-20');
    Passport::actingAs($this->usuarioComPermissoes([], $this->seededTenant()), [], 'api');
    $this->getJson('/connector/api/mensalidade/contratos')->assertForbidden();
    Passport::actingAs($this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.invoices.view'], $this->seededTenant()), [], 'api');
    $r = $this->getJson('/connector/api/mensalidade/contratos?por_pagina=100')->assertOk();
    expect(collect($r->json('data'))->pluck('id'))->toContain($s->id)->not->toContain($dela->id)
        ->and(collect($r->json('data'))->firstWhere('id', $s->id))->toMatchArray(['mensalidade' => '100.00', 'situacao' => 'active', 'proxima_cobranca' => '2031-01-20', 'cancela_em' => null]);
    $this->getJson("/connector/api/mensalidade/faturas/{$f}")->assertOk()->assertJsonPath('data.a_pagar', '100.00')->assertJsonPath('data.linhas.0.total', '100.00');
    $this->getJson("/connector/api/mensalidade/faturas?contrato_id={$s->id}&situacao=open")->assertOk()->assertJsonCount(1, 'data');
    foreach (["contratos/{$dela->id}", "faturas/{$fDela}"] as $rota) { expect($this->getJson("/connector/api/mensalidade/{$rota}")->getStatusCode())->toBe(404); }
});

it('UC-RBCTR-74 · os índices entram pelo botão e pela rotina do mês, e o Banco Central fora do ar vira recado', function () {
    ($this->entrar)($this->tudo);
    Http::fake(['api.bcb.gov.br/*' => Http::sequence()->push([['data' => '01/12/2030', 'valor' => '0.50']])->push([['data' => '01/11/2030', 'valor' => '0.40']])->push('', 503)]);
    $this->postJson('/recurring-billing/contratos/indices')->assertStatus(422);
    Http::assertNothingSent();
    $this->ligar(['reajuste']);
    DB::table('rb_indices')->delete();
    $this->postJson('/recurring-billing/contratos/indices')->assertOk()->assertJsonPath('msg', 'IPCA e IGP-M atualizados até 11/2030.');
    $this->postJson('/recurring-billing/contratos/indices')->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, 'Banco Central não respondeu'));
    $agenda = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'rb:indices'));
    expect($agenda)->not->toBeNull()->and($agenda->filtersPass($this->app))->toBeTrue();
    app(FuncoesDaMensalidade::class)->definir($this->biz, ['reajuste' => false]);
    expect($agenda->filtersPass($this->app))->toBeFalse();
});

it('UC-RBCTR-75 · foto do mês só na virada: ligada no dia 20, espera o mês fechar', function () {
    $this->contrato();
    $this->ligar(['foto_do_mes']);
    Carbon::setTestNow('2031-01-20 02:30:00');
    expect(($this->rodar)()['foto'])->toBe(0);
    Carbon::setTestNow('2031-02-01 02:30:00');
    expect(($this->rodar)()['foto'])->toBeGreaterThan(0)->and(DB::table('rb_carteira_mensal')->where('business_id', $this->biz)->distinct()->pluck('mes')->all())->toBe(['2031-01']);
});

it('UC-RBCTR-76 · plano a cada 15 dias: adiar uma fatura para o dia da seguinte não perde cobrança', function () {
    $this->ligar(['adiar_fatura']);
    $s = $this->contrato(['preco_proprio' => 1, 'plan_id' => $this->plano(['ciclo' => 'custom', 'ciclo_dias' => 15])]);
    $this->gerar('2031-01-20');
    app(FaturaEmAberto::class)->mudarVencimento($this->biz, (int) DB::table('rb_invoices')->where('subscription_id', $s->id)->value('id'), '2031-02-04');
    $this->gerar('2031-02-04');
    expect($this->faturas($s))->toBe([['2031-02-04', '100.00'], ['2031-02-04', '100.00']]);
});

it('UC-RBPOR-05 · a segunda via do boleto já emitido aparece na página do cliente, sem depender de variável do servidor', function () {
    config(['recurringbilling.boleto_da_fatura' => false]);
    $this->ligar(['portal']);
    $s = $this->contrato();
    $f = $this->fatura($s, '2031-01-20');
    DB::table('cobrancas')->insert(['business_id' => $this->biz, 'tipo' => 'boleto', 'status' => 'emitida', 'origem_type' => 'invoice', 'origem_id' => $f, 'valor_centavos' => 10000, 'vencimento' => '2031-01-20',
        'idempotency_key' => 'f-'.uniqid(), 'linha_digitavel' => '0000 LINHA FICTICIA', 'boleto_pdf_url' => 'https://exemplo.invalid/b.pdf', 'created_at' => now(), 'updated_at' => now()]);
    $link = \Illuminate\Support\Facades\URL::temporarySignedRoute('mensalidade.portal.show', now()->addDay(), ['empresa' => $this->biz, 'cliente' => $s->contact_id]);
    $this->get($link)->assertOk()->assertInertia(fn ($p) => $p->where('faturas.0.boleto.linha', '0000 LINHA FICTICIA'));
});

it('UC-RBFAT-40 · fatura dada como perda: sai do que há a receber sem virar dinheiro, uma vez, e não vale se o banco não cancelar', function () {
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
    ($this->entrar)($this->tudo);
    $s = $this->contrato(['next_due_date' => '2030-11-20']);
    $this->gerar('2030-11-20');
    $f = Invoice::query()->where('subscription_id', $s->id)->firstOrFail();
    $titulo = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'recurring')->where('origem_id', $f->id)->first();
    $rota = "/recurring-billing/contratos/faturas/{$f->id}/perda";
    $this->postJson($rota, ['motivo' => 'Empresa fechou'])->assertStatus(422);
    $this->ligar(['perda']);
    $f->update(['gateway' => 'c6', 'gateway_ref' => 'X1']);
    $this->postJson($rota, ['motivo' => 'Empresa fechou'])->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, 'O banco não cancelou'));
    expect($titulo()->status)->toBe('aberto')->and($f->fresh()->metadata)->not->toHaveKey('perda');
    // US-FIN-116: o cliente já pagou no banco, e o aviso não chegou: não é perda, e não há o que cancelar lá.
    $this->mock(\Modules\RecurringBilling\Services\CobrancaNoGateway::class)->shouldReceive('cancelar')->once()->andThrow(new \Modules\PaymentGateway\Exceptions\CobrancaJaPagaException());
    app()->forgetInstance(\Modules\RecurringBilling\Services\AssinaturaCobrancaService::class);
    $f->update(['gateway' => 'inter', 'gateway_ref' => 'X1']);
    $this->postJson($rota, ['motivo' => 'Empresa fechou'])->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, 'O cliente já pagou') && ! str_contains($m, 'Cancele'));
    expect($titulo()->status)->toBe('aberto')->and($f->fresh()->metadata)->not->toHaveKey('perda');
    app()->forgetInstance(\Modules\RecurringBilling\Services\CobrancaNoGateway::class);
    $f->update(['gateway' => null, 'gateway_ref' => null]);
    $r = $this->postJson($rota, ['motivo' => 'Empresa fechou']); expect($r->json('msg'))->toBe('Fatura '.$f->numero_documento.' dada como perda. Ela não conta como recebida.');
    $this->postJson($rota, ['motivo' => 'Empresa fechou'])->assertStatus(422);
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $titulo()->id)->get();
    expect($f->fresh()->status)->toBe('canceled')->and($f->fresh()->metadata['perda']['centavos'])->toBe(10000)->and($titulo()->status)->toBe('quitado')
        ->and($baixas)->toHaveCount(1)->and($baixas[0]->meio_pagamento)->toBe('perda')->and((string) $baixas[0]->valor_baixa)->toStartWith('100.00');
    // Dada como perda pelo lado do financeiro: também não vira paga, e estornar reabre.
    $t = $this->contrato(['next_due_date' => '2030-11-20']);
    $this->gerar('2030-11-20');
    $g = Invoice::query()->where('subscription_id', $t->id)->firstOrFail();
    DB::transaction(fn () => app(\Modules\Financeiro\Services\TituloDaMensalidade::class)->perder($this->biz, (int) $g->id, 'Sumiu', $this->usuario));
    expect($g->fresh()->status)->toBe('canceled')->and($g->fresh()->metadata['perda']['centavos'])->toBe(10000);
    \Modules\Financeiro\Models\Titulo::query()->where('origem', 'recurring')->where('origem_id', $g->id)->firstOrFail()->fill(['status' => 'aberto', 'valor_aberto' => 100])->save();
    expect($g->fresh()->status)->toBe('open')->and($g->fresh()->metadata)->not->toHaveKey('perda');
    $dela = $this->fatura($this->contrato([], $this->vizinho), '2030-10-01');
    $this->postJson("/recurring-billing/contratos/faturas/{$dela}/perda", ['motivo' => 'x'])->assertStatus(422);
    expect(DB::table('rb_invoices')->where('id', $dela)->value('status'))->toBe('open');
});

it('UC-RBFAT-41 · devolver o valor de uma fatura paga: crédito na próxima ou conta a pagar, nunca mais do que foi pago, e o reenvio vale uma vez', function () {
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    $f = $this->fatura($s, '2031-01-05', ['status' => 'paid', 'pago_em' => '2031-01-05']);
    $devolver = fn (array $d) => $this->postJson("/recurring-billing/contratos/faturas/{$f}/devolver", $d + ['motivo' => 'Cobrado a mais']);
    $devolver(['valor_centavos' => 3000, 'modo' => 'credito'])->assertStatus(422);
    $this->ligar(['devolucao']);
    foreach ([1, 2] as $_) { $devolver(['valor_centavos' => 3000, 'modo' => 'credito', 'envio' => 'a'])->assertOk(); }
    $devolver(['valor_centavos' => 8000, 'modo' => 'dinheiro', 'envio' => 'b'])->assertStatus(422)->assertJsonPath('msg', fn ($m) => str_contains($m, '70,00'));
    $devolver(['valor_centavos' => 7000, 'modo' => 'dinheiro', 'envio' => 'c'])->assertOk();
    $devolver(['valor_centavos' => 1, 'modo' => 'credito', 'envio' => 'd'])->assertStatus(422);
    $conta = DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('metadata->devolucao_da_fatura', $f)->get();
    expect($conta)->toHaveCount(1)->and((string) $conta[0]->valor_total)->toStartWith('70.00')->and($conta[0]->status)->toBe('aberto')->and((int) $conta[0]->cliente_id)->toBe((int) $s->contact_id);
    $this->gerar('2031-01-20');
    // A fatura paga em 05/01 já é a do mês: a próxima, com o crédito, é a de fevereiro.
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-01-05', '100.00'], ['2031-02-20', '70.00']]);
    $this->ligar(['segunda_aprovacao']);
    $g = $this->fatura($s, '2031-01-06', ['status' => 'paid']);
    $this->postJson("/recurring-billing/contratos/faturas/{$g}/devolver", ['valor_centavos' => 500, 'modo' => 'credito', 'motivo' => 'x'])->assertOk()->assertJsonPath('msg', fn ($m) => str_contains($m, 'outra pessoa'));
    ($this->entrar)([]);
    $this->postJson("/recurring-billing/contratos/faturas/{$g}/devolver", ['valor_centavos' => 500, 'modo' => 'credito', 'motivo' => 'x'])->assertForbidden();
});

it('UC-RBCTR-77 · contrato de antes que parou por fatura cancelada segue parado ao publicar, entra na lista e só volta quando alguém manda', function () {
    // Como o main deixa: a fatura de setembro foi cancelada, a de outubro de outro foi apagada, e a data não andou.
    $setembro = $this->contrato(['next_due_date' => '2030-09-20']);
    $this->fatura($setembro, '2030-09-20', ['numero_documento' => "RB-{$setembro->id}-2030-09", 'status' => 'canceled']);
    $outubro = $this->contrato(['next_due_date' => '2030-10-31', 'billing_anchor_date' => '2030-10-31']);
    $this->fatura($outubro, '2030-10-31', ['numero_documento' => "RB-{$outubro->id}-2030-10", 'deleted_at' => now()]);
    $emDia = $this->contrato(['next_due_date' => '2031-01-10']);
    $dela = $this->contrato(['next_due_date' => '2030-09-20'], $this->vizinho);
    $this->fatura($dela, '2030-09-20', ['numero_documento' => "RB-{$dela->id}-2030-09", 'status' => 'canceled']);
    $foto = fn () => DB::table('rb_subscriptions')->whereIn('id', [$setembro->id, $outubro->id])->orderBy('id')->get(['next_due_date', 'status', 'metadata'])->toArray();
    $antes = $foto();
    foreach (range(0, 6) as $n) { $this->gerar(now()->addDays($n)->toDateString()); }
    $apagada = [['2030-10-31', '100.00']]; // só ela, a que já existia
    expect($this->faturas($setembro))->toBe([])->and($this->faturas($outubro))->toBe($apagada)->and($foto())->toEqual($antes)->and($this->faturas($emDia))->toBe([['2031-01-10', '100.00']]);

    // A lista, no comando e na tela, mostra o que venceu e não muda nada.
    $this->artisan('rb:regras-novas', ['--business' => $this->biz])->expectsOutputToContain("{$setembro->id} (4 desde 20/09/2030)")->assertSuccessful();
    $lista = app(NumerosDosContratos::class)->conferencia($this->biz, Carbon::today());
    expect(array_column($lista['contrato_parado'], 'id'))->toBe([$setembro->id, $outubro->id])->and($lista['contrato_sem_fatura'])->toBe([])
        ->and($lista['contrato_parado'][0])->toMatchArray(['atrasados' => ['2030-09-20', '2030-10-20', '2030-11-20', '2030-12-20'], 'volta_em' => '2031-01-20'])
        ->and($lista['contrato_parado'][1])->toMatchArray(['atrasados' => ['2030-10-31', '2030-11-30', '2030-12-31'], 'volta_em' => '2031-01-31'])->and($foto())->toEqual($antes);

    $voltar = fn (int $id) => $this->postJson("/recurring-billing/{$id}/contrato/voltar_a_cobrar");
    ($this->entrar)([]);
    $voltar($setembro->id)->assertForbidden();
    ($this->entrar)($this->tudo);
    $voltar($dela->id)->assertNotFound();
    $voltar($emDia->id)->assertStatus(422);
    $voltar($setembro->id)->assertOk()->assertJsonPath('msg', fn ($m) => str_contains($m, '20/01/2031') && str_contains($m, 'não foi cobrado: 20/09/2030'));
    $voltar($setembro->id)->assertStatus(422);
    foreach (['2031-01-20', '2031-01-21', '2031-02-20'] as $d) { $this->gerar($d); }
    expect($this->faturas($setembro))->toBe([['2031-01-20', '100.00'], ['2031-02-20', '100.00']])->and($this->faturas($outubro))->toBe($apagada)
        ->and(DB::table('rb_subscription_events')->where('subscription_id', $setembro->id)->where('body', 'like', 'Voltou a cobrar%')->count())->toBe(1);
});

it('UC-RBCTR-77 · quem escolhe a próxima cobrança libera o contrato: reativar da pausa num mês de fatura cancelada volta a cobrar', function () {
    $s = $this->contrato(['status' => 'paused', 'paused_at' => now()]);
    $this->fatura($s, '2031-01-20', ['numero_documento' => "RB-{$s->id}-2031-01", 'status' => 'canceled']);
    app(AssinaturaService::class)->retomar($this->biz, (int) $s->id);
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '100.00']])->and(DB::table('rb_invoices')->where('subscription_id', $s->id)->where('status', 'open')->value('numero_documento'))->toBe("RB-{$s->id}-2031-01-2");
});

it('UC-RBCTR-77 · fatura do mês em aberto com a data mudada também ocupa o número: o contrato de antes segue parado e entra na lista', function () {
    $s = $this->contrato(['next_due_date' => '2030-12-20']);
    $this->fatura($s, '2031-01-05', ['numero_documento' => "RB-{$s->id}-2030-12"]);
    $this->gerar('2031-01-01');
    expect(DB::table('rb_invoices')->where('subscription_id', $s->id)->count())->toBe(1)
        ->and(array_column(app(NumerosDosContratos::class)->conferencia($this->biz, Carbon::today())['contrato_parado'], 'id'))->toContain((int) $s->id);
});

it('UC-RBCTR-78 · troca no meio do mês com desconto: o acerto é do que o cliente paga, e não do preço cheio', function () {
    $this->ligar(['proporcional', 'itens', 'valor_do_contrato']);
    $monta = function (string $valor, float $percentual, string $novo): array {
        $s = $this->contrato(['plan_id' => $this->plano(['valor' => $valor]), 'next_due_date' => '2031-01-10']);
        $this->contratos()->lancar($this->biz, (int) $s->id, ['tipo' => 'desconto', 'descricao' => 'Combinado', 'percentual' => $percentual], $this->usuario);
        $this->gerar('2031-01-10');

        return [$s, $this->contratos()->trocar($this->biz, (int) $s->id, ['plan_id' => $this->plano(['valor' => $novo])], $this->usuario)['acerto']];
    };
    // Primeiro dia do ciclo: de 50,00 para 100,00, e de 30,00 para 10,00.
    [$sobe, $a] = $monta('100.00', 50, '200.00');
    [$desce, $b] = $monta('300.00', 90, '100.00');
    expect([$a, $b])->toBe([5000, -2000]);
    // A parcela de um acordo não é a mensalidade do ciclo: sem fatura do ciclo, não há acerto.
    $semFatura = $this->contrato(['next_due_date' => '2031-02-10']);
    $this->fatura($semFatura, '2031-01-15', ['metadata' => json_encode(['tipo' => 'acordo'])]);
    expect($this->contratos()->simularTroca($this->biz, (int) $semFatura->id, ['plan_id' => $this->plano(['valor' => '200.00'])])['acerto'])->toBe(0);
    // Trocar o dia, 10 dias a mais, com 50% de desconto: 100,00 por mês cheio, 50,00 pagos, 10 de 30 dias.
    $s = $this->contrato(['next_due_date' => '2031-01-10']);
    $this->contratos()->lancar($this->biz, (int) $s->id, ['tipo' => 'desconto', 'descricao' => 'Combinado', 'percentual' => 50.0], $this->usuario);
    $this->gerar('2031-01-10');
    expect($this->contratos()->simularDia($this->biz, (int) $s->id, 20)['acerto'])->toBe(1667);
});

it('UC-RBCTR-80 · mensal para anual pelo mesmo valor é desconto: passa do limite e pede aprovação; doze vezes o valor não é', function () {
    $this->ligar(['valor_do_contrato', 'segunda_aprovacao'], ['desconto_sem_aprovacao' => 10]);
    ($this->entrar)($this->tudo);
    $s = $this->contrato(['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $edita = fn (array $d) => app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->biz, (int) $s->id, $d);
    $r = $edita(['ciclo' => 'anual']);
    expect($r['ok'])->toBeFalse()->and($r['http_status'])->toBe(422)->and($r['error'])->toContain('1.200,00')->and($s->fresh()->metadata['ciclo'])->toBe('mensal');
    expect($edita(['ciclo' => 'anual', 'valor' => 1100])['ok'])->toBeTrue()->and($s->fresh()->metadata)->toMatchArray(['ciclo' => 'anual', 'valor' => 1100, 'valor_cheio' => 120000]);
    // Voltar para mensal pelo mesmo tanto por mês passa; baixar mais um pouco conta do valor cheio, agora por mês.
    expect($edita(['ciclo' => 'mensal', 'valor' => 91.67])['ok'])->toBeTrue()->and($s->fresh()->metadata['valor_cheio'])->toBe(10000)->and($edita(['valor' => 85])['ok'])->toBeFalse();
});

it('UC-RBCTR-81 · saída marcada não promete crédito; previsão conta o desconto que começa depois; ISENTO não é documento', function () {
    $this->ligar(['devolucao', 'itens', 'vigencia']);
    $s = $this->contrato(['cancelar_em' => '2031-01-20']);
    $f = $this->fatura($s, '2030-12-20', ['status' => 'paid', 'pago_em' => '2030-12-20']);
    $devolve = fn (string $modo) => app(\Modules\RecurringBilling\Services\FaturaEncerrada::class)->devolver($this->biz, $f, 5000, $modo, 'x', $this->usuario);
    expect(fn () => $devolve('credito'))->toThrow(DomainException::class, 'Devolva em dinheiro')->and($devolve('dinheiro')['centavos'])->toBe(5000)
        ->and(fn () => $this->contratos()->lancar($this->biz, (int) $s->id, ['tipo' => 'unico', 'descricao' => 'Visita', 'valor_centavos' => 100]))->toThrow(DomainException::class, 'cancelamento marcado');

    $previsto = fn () => array_map(fn ($m) => $m['contratado'] + $m['suposto'], app(NumerosDosContratos::class)->previsaoSeparada($this->biz, Carbon::today()));
    $c = $this->contrato();
    $antes = $previsto();
    $this->contratos()->lancar($this->biz, (int) $c->id, ['tipo' => 'desconto', 'descricao' => 'Três meses', 'valor_centavos' => 1000, 'vezes' => 3, 'a_partir_de' => '2031-04-01'], $this->usuario);
    $depois = $previsto();
    expect(array_filter(array_map(fn ($a, $b) => $a - $b, $antes, $depois)))->toBe([3 => 1000, 4 => 1000, 5 => 1000]);

    $comCnpj = $this->cliente(['tax_number' => 'ISENTO', 'cpf_cnpj' => $this->cnpj]);
    $sem = $this->cliente(['tax_number' => 'ISENTA', 'cpf_cnpj' => null]);
    foreach ([$comCnpj, $sem] as $x) { $this->fatura($this->contrato(['contact_id' => $x]), '2030-10-01'); }
    $lista = collect(app(NumerosDosContratos::class)->paraProtesto($this->biz, Carbon::today()))->keyBy('contato');
    expect($lista[$comCnpj]['documento'])->toBe($this->cnpj)->and($lista[$sem]['documento'])->toBe('')->and($lista[$sem]['falta'])->toContain('CPF ou CNPJ');
});

it('UC-RBCTR-82 · reajuste do Financeiro e reajuste do contrato: um por ano, e desfazer não devolve ao preço do plano', function () {
    $this->ligar(['reajuste']);
    // Contrato de antes, reajustado de 100,00 para 110,00 na rotina do Financeiro: a marca faz a fatura sair pelo valor novo.
    $combinado = ['reajuste_indice' => 'fixo', 'reajuste_percentual' => 5, 'next_due_date' => '2031-01-20'];
    $pelo = fn (string $em) => ['metadata' => json_encode(['valor' => '110.00', 'ciclo' => 'mensal', 'reajustada_em' => $em])];
    $agora = $this->contrato($pelo('2030-12-20') + $combinado + ['reajuste_em' => '2031-01-10']);
    $anoPassado = $this->contrato($pelo('2030-01-10') + $combinado + ['reajuste_em' => '2031-01-10']);
    $r = app(\Modules\RecurringBilling\Services\ReajusteDosContratos::class);
    expect($r->conta($agora->fresh())['motivo'])->toContain('já reajustado em 20/12/2030')->and($r->conta($anoPassado->fresh()))->toMatchArray(['motivo' => null, 'antes' => 11000, 'depois' => 11550]);
    $lote = $r->aplicar($this->biz, [(int) $anoPassado->id], 11550, false, $this->usuario)['lote'];
    expect($this->contratos()->mensalidade($anoPassado->fresh()))->toBe(11550);
    $r->desfazer($this->biz, $lote, $this->usuario);
    $this->gerar('2031-01-20');
    expect($this->faturas($anoPassado))->toBe([['2031-01-20', '110.00']]);
});

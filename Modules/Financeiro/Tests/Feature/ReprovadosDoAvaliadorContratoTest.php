<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-106 — o que a avaliação de 24/12/2026 reprovou: dinheiro que saía errado, controle que dava para contornar e
 * função que parava na metade. Empresa 98, fictícia; a vizinha é a 99. Banco simulado.
 *
 * @covers-us US-FIN-106
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

function raPessoa(object $t, array $permissoes = []): User
{
    return $t->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'financeiro.titulo.aprovar', 'access_all_locations', ...$permissoes], $t->seededTenant());
}

/** @return array<string, string> */
function raResumo(object $t, string $rotina, array $dados = [], $quem = null): array
{
    return array_column(rfPrevia($t, $rotina, $dados, $quem)->assertOk()->json('resumo'), 1, 0);
}

function raEmAberto(object $t, $venda): float
{
    $raiz = (int) $t->tituloDe($venda)->id;

    return round((float) DB::table('fin_titulos')->where('business_id', $t->biz)->whereIn('status', ['aberto', 'parcial'])->where(fn ($q) => $q->where('id', $raiz)->orWhere('titulo_pai_id', $raiz))->sum('valor_aberto'), 2);
}

it('US-FIN-106 · P11 · recebi 40 de 100, desfiz e recebi 100 na venda: não sobra nada a cobrar', function (bool $d2) {
    \Modules\Financeiro\Services\RegrasDreDaEmpresa::definir($this->biz, 'd2', $d2);
    rfLigar($this, 'estornar_na_tela');
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    $this->baixarTitulo($id, ['valor_baixa' => 40, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    expect(rfT($id)->aberto)->toBe(60.0)->and($this->situacao($venda))->toBe('partial');

    $this->como()->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'Conta errada'])->assertSessionHas('success');
    expect(rfT($id)->total)->toBe(100.0)->and(rfT($id)->aberto)->toBe(100.0)->and(rfT($id)->status)->toBe('aberto')
        ->and(rfT($pedaco)->status)->toBe('cancelado')->and(raEmAberto($this, $venda))->toBe(100.0)->and($this->situacao($venda))->toBe('due')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $pedaco)->count())->toBe(2); // nada se apaga

    $this->pagarNaOrigem($venda, '100,00')->assertRedirect();
    expect($this->situacao($venda))->toBe('paid')->and(raEmAberto($this, $venda))->toBe(0.0);
})->with([false, true]);

it('US-FIN-106 · P11 · desfazer a parte depois que o resto entrou deixa em aberto só ela, e a venda recebe', function () {
    \Modules\Financeiro\Services\RegrasDreDaEmpresa::definir($this->biz, 'd2', true);
    rfLigar($this, 'estornar_na_tela', 'centros_de_custo');
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    [$a, $b] = array_map(fn (string $n) => (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'codigo' => $n.uniqid(), 'nome' => $n, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]), ['A', 'B']);
    app(\Modules\Financeiro\Services\RateioService::class)->salvar(Titulo::findOrFail($id), $this->biz, 'percentual', [['centro_custo_id' => $a, 'percentual' => '70'], ['centro_custo_id' => $b, 'percentual' => '30']]);
    $this->baixarTitulo($id, ['valor_baixa' => 40, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    $this->pagarNaOrigem($venda, '60,00')->assertRedirect();
    expect($this->situacao($venda))->toBe('paid');

    $this->como()->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'Conta errada'])->assertSessionHas('success');
    expect(raEmAberto($this, $venda))->toBe(40.0)->and($this->situacao($venda))->toBe('partial')
        ->and(DB::table('fin_titulo_rateios')->where('titulo_id', $id)->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([70.0, 30.0]);
    $this->pagarNaOrigem($venda, '40,00')->assertRedirect();
    expect(raEmAberto($this, $venda))->toBe(0.0)->and($this->situacao($venda))->toBe('paid');
});

it('US-FIN-106 · M01 · G19 · a conta dividida muda de 90 para 120 e os centros acompanham', function () {
    rfLigar($this, 'centros_de_custo', 'resultado_por_centro');
    $plano = rfPlano($this, 'despesa');
    $id = rfTitulo($this, 'pagar', 90, ['plano_conta_id' => $plano]);
    [$a, $b] = array_map(fn (string $n) => (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'codigo' => $n.uniqid(), 'nome' => 'RA '.$n, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]), ['A', 'B']);
    app(\Modules\Financeiro\Services\RateioService::class)->salvar(Titulo::findOrFail($id), $this->biz, 'percentual', [['centro_custo_id' => $a, 'percentual' => '66.6667'], ['centro_custo_id' => $b, 'percentual' => '33.3333']]);
    $this->eu->assignRole(Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'], ['business_id' => $this->biz])); // de quem não é dono, o valor espera confirmação
    $this->como()->put("/financeiro/unificado/{$id}", ['cliente_descricao' => 'Pessoa RF', 'vencimento' => '2031-04-10', 'plano_conta_id' => $plano, 'valor_total' => 120])->assertSessionHasNoErrors();
    expect(rfT($id)->total)->toBe(120.0)->and(DB::table('fin_titulo_rateios')->where('titulo_id', $id)->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([80.0, 40.0]);
    $gasto = collect(rfPrevia($this, 'resultado-por-centro', ['mes' => '2031-04', 'por' => 'centro'])->json('linhas'))->whereIn('0', ['RA A', 'RA B'])->pluck('2')->all();
    expect($gasto)->toBe(['R$ 80,00', 'R$ 40,00']);
});

it('US-FIN-106 · M53 · a despesa paga em Despesas entra no resultado pelo recebido', function () {
    rfLigar($this, 'resultado_recebido');
    $antes = raResumo($this, 'resultado-recebido', ['mes' => '2031-04'])['Resultado pelo recebido'];
    $n = fn (string $v) => (float) strtr($v, ['R$ ' => '', '.' => '', ',' => '.']);
    $this->pagarNaOrigem($this->transacao('sell', 1000), '1000,00')->assertRedirect();
    $this->pagarNaOrigem($this->transacao('purchase', 200), '200,00')->assertRedirect();
    $this->pagarNaOrigem($this->transacao('expense', 300), '300,00')->assertRedirect();
    expect(round($n(raResumo($this, 'resultado-recebido', ['mes' => '2031-04'])['Resultado pelo recebido']) - $n($antes), 2))->toBe(500.0);
});

it('US-FIN-106 · G12 · só a cobrança que foi ao banco dividida gera a parte do parceiro, pela divisão dela', function () {
    rfLigar($this, 'dividir_recebimento');
    rfFazer($this, 'dividir-recebimento', ['parceiro' => 'Parceiro RA', 'carteira' => '11111111-2222-3333-4444-555555555555', 'percentual' => 12.5], raPessoa($this))->assertSessionHas('success');
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    $cred = Modules\PaymentGateway\Models\PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => 'asaas', 'ambiente' => 'sandbox', 'config_json' => ['api_key' => 'x'], 'conta_bancaria_id' => $core, 'ativo' => true]);
    $cobrar = fn (?array $payload) => (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 20000, 'vencimento' => '2031-04-10',
        'idempotency_key' => 'ra-'.uniqid(), 'payload_gateway' => $payload === null ? null : json_encode($payload), 'created_at' => now(), 'updated_at' => now()]);
    $parte = function (int $cob): array {
        $aviso = new CobrancaPaga($cob, $this->biz, 20000, new DateTimeImmutable('2031-04-14'), 'boleto', new DateTimeImmutable('2031-04-14'));
        app(Modules\Financeiro\Listeners\LancarParteDoParceiro::class)->handle($aviso);

        return DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', "divisao:{$cob}")->pluck('valor_total')->map(fn ($v) => (float) $v)->all();
    };
    expect($parte($cobrar(null)))->toBe([])->and($parte($cobrar(['id' => 'pay_1'])))->toBe([])
        ->and($parte($cobrar(['split' => [['walletId' => 'w', 'percentualValue' => 10]]])))->toBe([20.0]); // a regra de hoje é 12,5: vale a da emissão
});

it('US-FIN-106 · G06 · medição cancelada volta a faltar medir, e a garantia dela sai junto', function () {
    rfLigar($this, 'contratos');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RA', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 5, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RA')->value('id');
    $medir = fn (float $v) => rfFazer($this, 'medicao', ['contrato' => $c, 'valor' => $v, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    $medir(600);
    $t = (int) DB::table('fin_medicoes')->where('contrato_id', $c)->value('titulo_id');
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$t]])->assertSessionHas('success');
    expect(DB::table('fin_titulos')->where('cliente_id', $f)->pluck('status')->all())->toBe(['cancelado', 'cancelado'])
        ->and(raResumo($this, 'medicao', ['contrato' => $c, 'valor' => 1000, 'vencimento' => '2031-06-10'])['Falta depois'])->toBe('R$ 0,00');
    $medir(600);
    expect(DB::table('fin_medicoes')->where('contrato_id', $c)->orderBy('id')->pluck('numero')->map(fn ($n) => (int) $n)->all())->toBe([1, 2]);
});

it('US-FIN-106 · M59 · mês fechado: cancelar e trocar o plano em lote, e mexer direto na conta, são recusados', function () {
    rfLigar($this, 'fechar_mes');
    [$receita, $outra] = [rfPlano($this, 'receita'), rfPlano($this, 'receita', 'Outro RA')];
    $t = rfTitulo($this, 'receber', 1500, ['competencia_mes' => '2031-03', 'emissao' => '2031-03-10', 'plano_conta_id' => $receita]);
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');
    $lote = fn (string $acao, array $p = []) => $this->como()->post('/financeiro/unificado/bulk', ['action' => $acao, 'ids' => [$t], 'payload' => $p]);
    $lote('cancelar')->assertSessionHasErrors('mes_fechado');
    $lote('plano_conta', ['plano_conta_id' => $outra])->assertSessionHasErrors('mes_fechado');
    expect(rfT($t)->status)->toBe('aberto')->and((int) DB::table('fin_titulos')->where('id', $t)->value('plano_conta_id'))->toBe($receita);
    $conta = (int) DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    $depositar = fn (string $dia) => App\AccountTransaction::createAccountTransaction(['amount' => 50, 'account_id' => $conta, 'type' => 'credit', 'sub_type' => 'deposit', 'operation_date' => $dia, 'created_by' => $this->eu->id]);
    $this->como();
    expect(fn () => $depositar('2031-03-20 10:00:00'))->toThrow(ValidationException::class)->and($depositar('2031-04-14 10:00:00')->exists)->toBeTrue();
    $abril = rfTitulo($this, 'receber', 10);
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$abril]])->assertSessionHas('success');
    expect(rfT($abril)->status)->toBe('cancelado');
});

it('US-FIN-106 · G01 · alçada: subir um pagamento antigo e adiantar sem conta também pedem aprovação', function () {
    $compra = $this->transacao('purchase', 900);
    $pg = App\TransactionPayment::create(['transaction_id' => $compra->id, 'business_id' => $this->biz, 'amount' => 1, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->eu->id]);
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    $compra->fresh()->update(['final_total' => 5000]);
    $this->como();
    expect(DB::table('fin_titulos')->where('origem', 'compra')->where('origem_id', $compra->id)->value('aprovacao_status'))->toBe('pendente')
        ->and(fn () => $pg->fresh()->update(['amount' => 5000]))->toThrow(ValidationException::class);
    $pg->fresh()->update(['note' => 'só o texto']); // o resto do pagamento segue editável
    $f = $this->novoContato('supplier');
    $adiantar = fn (string $v) => $this->como()->post('/payments/pay-contact-due', ['contact_id' => $f, 'due_payment_type' => 'purchase', 'amount' => $v, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    $adiantar('7000,00');
    expect(DB::table('transaction_payments')->where('payment_for', $f)->count())->toBe(0);
    $adiantar('100,00');
    expect(DB::table('transaction_payments')->where('payment_for', $f)->count())->toBe(1);
});

it('US-FIN-106 · G02 · alçada: quem pediu a aprovação não aprova, nem quem trocou o favorecido depois', function () {
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    [$a, $c] = [raPessoa($this, ['financeiro.contas_pagar.view', 'financeiro.lancamentos.create']), raPessoa($this)];
    $f = $this->novoContato('supplier');
    $t = (int) app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 500, 'cliente_descricao' => 'RA', 'cliente_id' => $f, 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id])->id;
    $this->como($a)->post("/financeiro/unificado/{$t}/solicitar-aprovacao")->assertSessionHas('success');
    $aprovar = app(AprovacaoDePagamentoDoTitulo::class);
    expect($aprovar->aprovarComo($this->biz, $t, $a)['motivo'])->toBe(AprovacaoDePagamentoDoTitulo::PROPRIA_CONTA)->and($aprovar->aprovarComo($this->biz, $t, $c)['aprovado'])->toBeTrue();
    $this->actingAs($c);
    Titulo::findOrFail($t)->fill(['cliente_id' => $this->novoContato('supplier')])->save();
    expect(DB::table('fin_titulos')->where('id', $t)->value('aprovacao_status'))->toBe('pendente')
        ->and($aprovar->aprovarComo($this->biz, $t, $c)['aprovado'])->toBeFalse()->and($aprovar->aprovarComo($this->biz, $t, raPessoa($this))['aprovado'])->toBeTrue();
});

it('US-FIN-106 · G24 · quem só tem uma loja não vê nem mexe em conta da outra pelas rotinas', function () {
    $la = Tests\Support\EstoqueFixture::locationId($this->biz, '-RA-'.uniqid());
    [$daqui, $deLa] = [(int) $this->tituloDe($this->transacao('sell', 100))->id, (int) $this->tituloDe($this->transacao('sell', 7777.77, ['location_id' => $la]))->id];
    Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $da = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->seededTenant());
    $da->givePermissionTo("location.{$this->local}");
    rfLigar($this, 'por_loja', 'promessas', 'antecipar', 'devedores', 'saldo_diario');
    $opcoes = function (User $quem, string $rotina): array {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $p = $this->como($quem)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v])->get('/financeiro/rotinas?r='.$rotina)->assertOk()->json('props');
        $this->flushHeaders();

        return ['ids' => collect($p['aberta']['campos'] ?? [])->flatMap(fn ($c) => array_column($c['opcoes'] ?? [], 'id'))->all(), 'rotinas' => array_column($p['rotinas'], 'nome')];
    };
    expect($opcoes($da, 'promessa')['ids'])->toContain($daqui)->not->toContain($deLa)->and($opcoes($this->eu, 'promessa')['ids'])->toContain($deLa)
        ->and($opcoes($da, 'promessa')['rotinas'])->not->toContain('devedores')->not->toContain('saldo-por-dia')->and($opcoes($this->eu, 'promessa')['rotinas'])->toContain('devedores');
    rfPrevia($this, 'promessa', ['titulos' => [$deLa], 'para' => '2031-04-20'], $da)->assertStatus(422);
    rfPrevia($this, 'devedores', ['por' => 'pessoa'], $da)->assertNotFound();
    rfPrevia($this, 'devedores', ['por' => 'pessoa'])->assertOk();
});

it('US-FIN-106 · G25 · trilha: apagar as últimas linhas, ou todas, é acusado, e o lote fica registrado', function () {
    $dono = raPessoa($this);
    rfLigar($this, 'trilha');
    [$a, $b] = [rfTitulo($this, 'receber', 10), rfTitulo($this, 'receber', 20)];
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$a, $b]])->assertSessionHas('success');
    $dados = ['de' => '2031-04-15', 'ate' => '2031-04-15'];
    expect(raResumo($this, 'trilha-financeira', $dados, $dono))->toBe(['Registros guardados' => '2', 'Situação' => 'Inteira']);
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'trilha', false);
    rfLigar($this, 'trilha'); // desligar e ligar não perde o fim guardado
    expect(raResumo($this, 'trilha-financeira', $dados, $dono)['Situação'])->toBe('Inteira');
    DB::table('fin_trilha')->where('business_id', $this->biz)->where('ordem', 2)->delete();
    expect(raResumo($this, 'trilha-financeira', $dados, $dono)['Situação'])->toBe('Alterada a partir do nº 2');
    DB::table('fin_trilha')->where('business_id', $this->biz)->delete();
    expect(raResumo($this, 'trilha-financeira', $dados, $dono)['Situação'])->toBe('Alterada a partir do nº 1');
});

it('US-FIN-106 · M12 · orçamento de cliente atrasado não vira venda a prazo; pago, vira', function () {
    app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'bloqueio_por_atraso', 15);
    rfTitulo($this, 'receber', 40, ['cliente_id' => $this->contato, 'vencimento' => '2031-03-01']);
    $orcamento = $this->transacao('sell', 100, ['status' => 'draft', 'sub_status' => 'quotation', 'is_direct_sale' => 1]);
    $converter = fn () => $this->como()->get("/sells/convert-to-draft/{$orcamento->id}");
    $converter()->assertSessionHas('status', fn ($s) => str_contains((string) $s['msg'], 'vencido, a parcela mais antiga há 45 dias'));
    expect(DB::table('transactions')->where('id', $orcamento->id)->value('status'))->toBe('draft');
    DB::table('transaction_payments')->insert(['transaction_id' => $orcamento->id, 'business_id' => $this->biz, 'amount' => 100, 'method' => 'cash', 'is_return' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $converter();
    expect(DB::table('transactions')->where('id', $orcamento->id)->value('status'))->toBe('final');
});

it('US-FIN-106 · G13 · boletos em lote: quem já tem cobrança sai da lista e a próxima aparece', function () {
    rfLigar($this, 'boletos_em_lote');
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['ativo_para_boleto' => true]);
    $venda = $this->transacao('sell', 30);
    [$com, $sem, $daVenda] = [rfTitulo($this, 'receber', 10, ['vencimento' => '2001-01-01']), rfTitulo($this, 'receber', 20, ['vencimento' => '2001-01-02']), (int) $this->tituloDe($venda)->id];
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    $cred = Modules\PaymentGateway\Models\PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => 'asaas', 'ambiente' => 'sandbox', 'config_json' => ['api_key' => 'x'], 'conta_bancaria_id' => $core, 'ativo' => true]);
    foreach ([['fin_titulo', $com], ['sale', $venda->id]] as [$tipo, $id]) {
        DB::table('cobrancas')->insert(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 1000, 'vencimento' => '2031-04-20', 'origem_type' => $tipo, 'origem_id' => $id,
            'idempotency_key' => 'ra-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }
    $lista = array_column(app(\Modules\Financeiro\Services\Rotinas\BoletosEmLote::class)->campos($this->biz)[0]['opcoes'], 'id');
    expect($lista)->toContain($sem)->not->toContain($com)->not->toContain($daVenda);
});

it('US-FIN-106 · G15 · dois cobradores com o mesmo primeiro nome são duas linhas, cada um com a sua meta', function () {
    rfLigar($this, 'devedores');
    foreach ([['Silva', 100, 500], ['Souza', 40, 900]] as [$sobrenome, $deve, $meta]) {
        $u = raPessoa($this);
        DB::table('users')->where('id', $u->id)->update(['first_name' => 'Maria', 'last_name' => $sobrenome]);
        $c = $this->novoContato('customer');
        DB::table('fin_cobradores')->insert(['business_id' => $this->biz, 'cliente_id' => $c, 'user_id' => $u->id, 'meta' => $meta, 'created_at' => now(), 'updated_at' => now()]);
        rfTitulo($this, 'receber', $deve, ['cliente_id' => $c, 'vencimento' => '2031-03-01']);
    }
    $linhas = collect(rfPrevia($this, 'devedores', ['por' => 'cobrador'])->assertOk()->json('linhas'))->filter(fn ($l) => str_starts_with($l[0], 'Maria S'))->values();
    expect($linhas->map(fn ($l) => [$l[0], $l[1], $l[7]])->all())->toBe([['Maria Silva', 'R$ 100,00', 'R$ 500,00 (0%)'], ['Maria Souza', 'R$ 40,00', 'R$ 900,00 (0%)']]);
});

it('US-FIN-106 · M19 · o depósito do cartão que fecha fica conciliado e a taxa vira despesa, uma vez; reabrir desfaz', function () {
    rfLigar($this, 'cartao', 'conciliar_baixando');
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'cartao', true, $this->eu->id, ['taxa_debito' => 1.5, 'dias_debito' => 1, 'taxa_credito' => 3, 'dias_credito' => 30]);
    // Débito de 100,00 na venda e 40,00 pelo Financeiro no dia 9: 98,50 + 39,40 = 137,90 no dia 10. Sexta e sábado caem juntos na segunda.
    $v = $this->transacao('sell', 300);
    foreach ([[100, '2031-04-09 15:00:00'], [50, '2031-04-11 15:00:00'], [30, '2031-04-12 15:00:00']] as [$valor, $dia]) {
        DB::table('transaction_payments')->insert(['transaction_id' => $v->id, 'business_id' => $this->biz, 'amount' => $valor, 'method' => 'card', 'card_type' => 'debit', 'paid_on' => $dia, 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $t = rfTitulo($this, 'receber', 40);
    $this->baixarTitulo($t, ['meio_pagamento' => 'cartao_debito', 'data_baixa' => '2031-04-09', 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $linha = fn (string $id, string $dia, float $valor) => (int) DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => $id, 'data_movimento' => $dia, 'descricao' => 'DEP OPERADORA RA', 'valor' => $valor, 'tipo' => 'credit', 'status' => 'pendente',
        'source_file' => 'ra.ofx', 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    [$a, $b] = [$linha('RA1', '2031-04-10', 137.90), $linha('RA2', '2031-04-14', 78.80)];
    $dados = ['mes' => '2031-04', 'conta' => $this->conta, 'texto' => 'OPERADORA RA'];
    expect(raResumo($this, 'conciliar-cartao', $dados))->toBe(['Depósitos que fecham' => '2', 'Taxa a lançar' => 'R$ 3,30']);
    rfFazer($this, 'conciliar-cartao', $dados)->assertSessionHas('success');
    $taxas = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Taxa do cartão: OPERADORA RA')->where('status', 'quitado')->orderBy('id')->pluck('valor_total')->map(fn ($v) => (float) $v)->all();
    expect($taxas())->toBe([2.1, 1.2])->and(DB::table('fin_bank_statement_lines')->whereIn('id', [$a, $b])->pluck('status')->unique()->all())->toBe(['conciliado'])
        ->and(raResumo($this, 'conciliar-cartao', $dados)['Depósitos que fecham'])->toBe('0');
    app(\Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa::class)->desfazer($this->biz, 'ofx', $a, (int) $this->eu->id);
    expect($taxas())->toBe([1.2]);
});

it('US-FIN-106 · G18 · o parceiro ganha sobre o recebido dos clientes que indicou, uma vez no mês', function () {
    rfLigar($this, 'comissao_do_mes', 'comissao_por_faixa');
    [$parceiro, $indicado] = [$this->novoContato('supplier'), $this->novoContato('customer')];
    DB::table('contacts')->where('id', $parceiro)->update(['name' => 'Parceiro RA']);
    $regra = ['ate1' => 1000, 'pct1' => 2, 'ate2' => 5000, 'pct2' => 3, 'pct3' => 4, 'parceiro' => $parceiro, 'pct_parceiro' => 5];
    $dono = raPessoa($this, ['financeiro.lancamentos.create']);
    rfPrevia($this, 'comissao-por-faixa', $regra, $dono)->assertStatus(422); // sem dizer os clientes
    rfFazer($this, 'comissao-por-faixa', $regra + ['clientes' => [$indicado]], $dono)->assertSessionHas('success');
    foreach ([[$indicado, 800], [$this->contato, 5000]] as [$cliente, $valor]) {
        $t = rfTitulo($this, 'receber', $valor, ['cliente_id' => $cliente, 'status' => 'quitado', 'valor_aberto' => 0]);
        DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t, 'conta_bancaria_id' => $this->conta, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => '2031-03-20',
            'meio_pagamento' => 'pix', 'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'created_by' => $this->eu->id, 'created_at' => now()]);
    }
    $dados = ['mes' => '2031-03', 'vencimento' => '2031-04-20'];
    $l = collect(rfPrevia($this, 'comissao-do-mes', $dados, $dono)->assertOk()->json('linhas'))->firstWhere('0', 'Parceiro RA (parceiro)');
    expect($l)->toBe(['Parceiro RA (parceiro)', 'R$ 800,00', '5,00%', 'R$ 40,00', 'A lançar']);
    rfFazer($this, 'comissao-do-mes', $dados, $dono)->assertSessionHas('success');
    expect(collect(rfPrevia($this, 'comissao-do-mes', $dados, $dono)->json('linhas'))->firstWhere('0', 'Parceiro RA (parceiro)')[4])->toBe('Já lançada');
});

it('US-FIN-106 · data com ano errado e lista no lugar de valor são recusadas com aviso, sem gravar', function () {
    rfLigar($this, 'promessas');
    $t = rfTitulo($this, 'receber', 50);
    foreach (['1900-01-01', '2099-12-31'] as $dia) {
        $this->baixarTitulo($t, ['data_baixa' => $dia])->assertSessionHasErrors('data_baixa');
    }
    foreach (['valor_baixa', 'meio_pagamento', 'conta_bancaria_id', 'data_baixa'] as $campo) {
        $this->baixarTitulo($t, [$campo => ['x']])->assertSessionHasErrors($campo);
    }
    expect(rfT($t)->aberto)->toBe(50.0);
    $this->como()->getJson('/financeiro/unificado/sugerir-valor?contraparte[]=a&tipo[]=b')->assertOk();
    $this->como()->getJson('/financeiro/unificado/buscar-cliente?q[]=a')->assertOk();
    $this->como()->get('/financeiro/unificado?lifecycle[][x]=ar')->assertOk();
    rfPrevia($this, 'promessa', ['titulos' => [$t], 'para' => ['2031-04-20']])->assertStatus(422);
    rfPrevia($this, 'promessa', ['titulos' => [[$t]], 'para' => '2031-04-20'])->assertStatus(422);
});

it('US-FIN-106 · compra com imposto retido fica paga quando o fornecedor recebe o resto', function () {
    rfLigar($this, 'reter_imposto');
    $compra = $this->transacao('purchase', 1000);
    $id = (int) $this->tituloDe($compra)->id;
    $campos = collect(app(\Modules\Financeiro\Services\Rotinas\ReterImposto::class)->campos($this->biz))->keyBy('nome');
    rfFazer($this, 'reter-imposto', ['titulo' => $id, 'imposto' => $campos['imposto']['opcoes'][0]['id'] ?? 'ISS', 'percentual' => 5, 'vencimento' => '2031-05-20'])->assertSessionHas('success');
    expect(rfT($id)->aberto)->toBe(950.0);
    $this->pagarNaOrigem($compra, '950,00')->assertRedirect();
    expect($this->situacao($compra))->toBe('paid')->and(rfT($id)->aberto)->toBe(0.0);
});

it('US-FIN-106 · cheque maior que o que falta avisa a sobra; tarifa que veio por arquivo e pelo banco entra uma vez', function () {
    rfLigar($this, 'cheques', 'regras_extrato');
    $t = rfTitulo($this, 'receber', 200, ['valor_aberto' => 50, 'status' => 'parcial']);
    $cheque = DB::table('fin_cheques')->insertGetId(['business_id' => $this->biz, 'titulo_id' => $t, 'banco' => '001', 'numero' => 'RA1', 'emitente' => 'RA', 'valor' => 200, 'bom_para' => '2031-04-10', 'situacao' => 'em_maos', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $dados = ['cheque' => $cheque, 'acao' => 'depositar', 'data' => '2031-04-15', 'conta' => $this->conta];
    expect(rfPrevia($this, 'cheque-destino', $dados)->assertOk()->json('avisos.0'))->toContain('R$ 150,00 a mais');

    $plano = rfPlano($this, 'despesa');
    $base = ['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'descricao' => 'TARIFA RA MENSAL', 'created_at' => now(), 'updated_at' => now()];
    $arquivo = fn (string $id) => DB::table('fin_bank_statement_lines')->insert($base + ['fitid' => $id, 'data_movimento' => '2031-04-10', 'valor' => -39.9, 'tipo' => 'fee', 'status' => 'pendente', 'source_file' => 'ra.ofx', 'uploaded_by' => $this->eu->id]);
    $arquivo('T1');
    $banco = fn (string $id) => DB::table('fin_extrato_lancamentos')->insert($base + ['data' => '2031-04-10', 'valor' => 39.9, 'tipo' => 'D', 'origem' => 'api', 'raw_payload' => '{}', 'idempotency_key' => $id]);
    $banco('ra-b1-'.uniqid());
    rfFazer($this, 'regra-do-extrato', ['texto' => 'tarifa ra', 'lado' => 'pagar', 'descricao' => 'Tarifa RA', 'plano' => $plano])->assertSessionHas('success');
    $lancadas = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Tarifa RA')->count();
    expect($lancadas())->toBe(1);
    \Modules\Financeiro\Services\Rotinas\RegraDoExtrato::aplicar($this->biz);
    expect($lancadas())->toBe(1);
    $banco('ra-b2-'.uniqid()); // a segunda de verdade no banco entra
    \Modules\Financeiro\Services\Rotinas\RegraDoExtrato::aplicar($this->biz);
    expect($lancadas())->toBe(2);
});

// ── A segunda volta do avaliador (25/12/2026): o que ainda dava para contornar pelo app, pela conciliação e pelas telas que somam tudo.

/** O app das lojas, com a permissão de quem mexe no Financeiro. */
function raApp(object $t, string $metodo, string $rota, array $corpo = [], $quem = null)
{
    $mu = Mockery::mock(App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(App\Utils\ModuleUtil::class, $mu);
    Tests\Support\TokenPassport::chaves(); // sem as chaves, o resultado dependia de outro teste ter rodado antes
    Laravel\Passport\Passport::actingAs($quem ?? raPessoa($t, ['financeiro.access', 'financeiro.lancamentos.create', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar']), [], 'api');

    return $t->json($metodo, '/api/app/financeiro'.$rota, $corpo, ['Idempotency-Key' => (string) Illuminate\Support\Str::uuid()]);
}

it('US-FIN-106 · P11 · desfazer pelo app o pedaço recebido no computador: nada fica a cobrar de novo', function () {
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    $this->baixarTitulo($id, ['valor_baixa' => 40, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    raApp($this, 'POST', "/lancamentos/{$pedaco}/estornar")->assertOk();
    expect(rfT($id)->aberto)->toBe(100.0)->and(rfT($pedaco)->status)->toBe('cancelado')->and($this->situacao($venda))->toBe('due');
    $this->pagarNaOrigem($venda, '100,00')->assertRedirect();
    expect($this->situacao($venda))->toBe('paid')->and(raEmAberto($this, $venda))->toBe(0.0);
});

it('US-FIN-106 · M59 · mês fechado: reativar pelo app e mexer no pedaço de uma baixa são recusados; receber e desfazer, não', function () {
    rfLigar($this, 'fechar_mes', 'estornar_na_tela');
    [$receita, $outra] = [rfPlano($this, 'receita'), rfPlano($this, 'receita', 'Outro RA')];
    $marco = ['competencia_mes' => '2031-03', 'emissao' => '2031-03-10', 'plano_conta_id' => $receita];
    [$fora, $t] = [rfTitulo($this, 'receber', 1500, $marco), rfTitulo($this, 'receber', 1000, $marco)];
    raApp($this, 'POST', "/lancamentos/{$fora}/excluir")->assertOk();
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');

    raApp($this, 'POST', "/lancamentos/{$fora}/reativar")->assertStatus(409)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'está fechado'));
    expect(rfT($fora)->status)->toBe('cancelado');

    // Receber hoje uma parte da conta antiga pode, e desfazer também; trocar o plano do pedaço, não.
    $this->baixarTitulo($t, ['valor_baixa' => 400, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $t)->value('id');
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'plano_conta', 'ids' => [$pedaco], 'payload' => ['plano_conta_id' => $outra]])->assertSessionHasErrors('mes_fechado');
    expect((int) DB::table('fin_titulos')->where('id', $pedaco)->value('plano_conta_id'))->toBe($receita);
    raApp($this, 'POST', "/lancamentos/{$pedaco}/estornar")->assertOk();
    expect(rfT($t)->total)->toBe(1000.0)->and(rfT($t)->aberto)->toBe(1000.0);

    // Pelo app: parte recebida, e desfeita, com o mês da conta fechado.
    raApp($this, 'POST', "/lancamentos/{$t}/baixar", ['pago_em' => '2031-04-15', 'valor_pago' => 300, 'vencimento_restante' => '2031-05-10'])->assertOk();
    $resto = (int) DB::table('fin_titulos')->where('titulo_pai_id', $t)->where('status', 'aberto')->value('id');
    raApp($this, 'PATCH', "/lancamentos/{$resto}", ['descricao' => 'X', 'valor' => 700, 'vencimento' => '2031-05-10', 'emissao' => '2031-03-10', 'competencia' => '2031-03',
        'plano_codigo' => DB::table('fin_planos_conta')->where('id', $outra)->value('codigo')])->assertStatus(409);
    expect(rfT($resto)->total)->toBe(700.0);
    raApp($this, 'POST', "/lancamentos/{$t}/estornar")->assertOk();
    expect(rfT($t)->aberto)->toBe(1000.0)->and(rfT($resto)->status)->toBe('cancelado');
});

it('US-FIN-106 · G02 · alçada: quem muda o favorecido ou o valor enquanto espera a aprovação também não aprova', function () {
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    $aprovar = app(AprovacaoDePagamentoDoTitulo::class);
    [$a, $b, $c] = [raPessoa($this), raPessoa($this), raPessoa($this)];
    $t = (int) app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 1500, 'cliente_descricao' => 'Fornecedor RA', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id])->id;
    $this->actingAs($a);
    Titulo::findOrFail($t)->fill(['cliente_descricao' => 'Eu mesmo'])->save();
    $this->actingAs($b);
    Titulo::findOrFail($t)->fill(['valor_total' => 9000, 'valor_aberto' => 9000])->save();
    expect($aprovar->aprovarComo($this->biz, $t, $a)['motivo'])->toBe(AprovacaoDePagamentoDoTitulo::PROPRIA_CONTA)->and($aprovar->aprovarComo($this->biz, $t, $b)['aprovado'])->toBeFalse()
        ->and($aprovar->aprovarComo($this->biz, $t, $c)['aprovado'])->toBeTrue();
});

it('US-FIN-106 · G01 · alçada: vários adiantamentos pequenos ao mesmo fornecedor somam', function () {
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    $f = $this->novoContato('supplier');
    foreach ([1, 2, 3] as $_) {
        $this->como()->post('/payments/pay-contact-due', ['contact_id' => $f, 'due_payment_type' => 'purchase', 'amount' => '600,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    }
    expect((float) DB::table('transaction_payments')->where('payment_for', $f)->sum('amount'))->toBe(600.0);
});

it('US-FIN-106 · G06 · contrato: reativar a medição traz a garantia e respeita o que falta medir; o valor da conta não muda', function () {
    rfLigar($this, 'contratos');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RB', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 5, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RB')->value('id');
    $medir = fn (float $v) => rfFazer($this, 'medicao', ['contrato' => $c, 'valor' => $v, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    $medir(600);
    $t = (int) DB::table('fin_medicoes')->where('contrato_id', $c)->value('titulo_id');
    $garantia = (int) DB::table('fin_titulos')->where('cliente_id', $f)->where('id', '!=', $t)->value('id');

    raApp($this, 'POST', "/lancamentos/{$t}/excluir")->assertOk();
    expect(rfT($garantia)->status)->toBe('cancelado');
    raApp($this, 'POST', "/lancamentos/{$t}/reativar")->assertOk();
    expect(rfT($t)->status)->toBe('aberto')->and(rfT($garantia)->status)->toBe('aberto')->and(rfT($garantia)->total)->toBe(30.0);

    $this->como();
    expect(fn () => Titulo::findOrFail($t)->fill(['valor_total' => 5000, 'valor_aberto' => 5000])->save())->toThrow(ValidationException::class)->and(rfT($t)->total)->toBe(570.0);

    raApp($this, 'POST', "/lancamentos/{$t}/excluir")->assertOk();
    $medir(1000);
    raApp($this, 'POST', "/lancamentos/{$t}/reativar")->assertStatus(409)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'não cabe mais'));
    expect(rfT($t)->status)->toBe('cancelado')->and(rfT($garantia)->status)->toBe('cancelado');
});

it('US-FIN-106 · G24 · por loja: o app, a conciliação e as telas que somam a empresa respeitam a loja da pessoa', function () {
    $la = Tests\Support\EstoqueFixture::locationId($this->biz, '-RB-'.uniqid());
    [$daqui, $deLa] = [(int) $this->tituloDe($this->transacao('sell', 100))->id, (int) $this->tituloDe($this->transacao('sell', 7777.77, ['location_id' => $la]))->id];
    Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $da = $this->usuarioComPermissoes(['financeiro.access', 'financeiro.relatorios.view', 'financeiro.conciliacao.manage', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->seededTenant());
    $da->givePermissionTo("location.{$this->local}");
    $linha = fn () => (int) DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => uniqid('RB'), 'data_movimento' => '2031-04-14', 'valor' => 7777.77,
        'descricao' => 'Pix RB', 'tipo' => 'credit', 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    $baixa = ['pago_em' => '2031-04-15', 'valor_pago' => 7777.77];

    raApp($this, 'GET', "/lancamentos/{$deLa}", [], $da)->assertOk(); // desligada, segue como sempre
    $this->como($da)->get('/financeiro/relatorios')->assertOk();
    rfLigar($this, 'por_loja', 'conciliar_baixando');

    raApp($this, 'GET', "/lancamentos/{$deLa}", [], $da)->assertNotFound();
    raApp($this, 'POST', "/lancamentos/{$deLa}/baixar", $baixa, $da)->assertNotFound();
    $lista = raApp($this, 'GET', '?situacao=a_receber', [], $da)->assertOk();
    expect(array_column($lista->json('itens'), 'id'))->toContain($daqui)->not->toContain($deLa)->and((float) $lista->json('resumo.a_receber'))->toBeLessThan(7777.0);
    expect(raApp($this, 'GET', '/hoje', [], $da)->assertOk()->getContent())->not->toContain('7777.77');
    raApp($this, 'GET', "/lancamentos/{$daqui}", [], $da)->assertOk();

    $this->como($da)->post('/financeiro/conciliacao/'.$linha().'/match', ['titulo_id' => $deLa])->assertNotFound();
    foreach (['relatorios', 'relatorios/export-csv', 'dre', 'dre/export-csv', 'fluxo'] as $tela) {
        $this->como($da)->get("/financeiro/{$tela}")->assertForbidden();
    }
    $this->como($da)->get('/financeiro/unificado')->assertOk();
    expect(rfT($deLa)->aberto)->toBe(7777.77);
    $toda = raPessoa($this, ['financeiro.access', 'financeiro.relatorios.view']);
    $this->como($toda)->get('/financeiro/relatorios')->assertOk(); // quem vê todas as lojas segue vendo tudo
    raApp($this, 'GET', "/lancamentos/{$deLa}", [], $toda)->assertOk();
});

it('US-FIN-102 · G24 · conserto do filtro por loja', function (string $limite) {
    $la = Tests\Support\EstoqueFixture::locationId($this->biz, '-RL-'.uniqid());
    Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $da = $this->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', ...($limite === 'centro' ? ['access_all_locations'] : [])], $this->seededTenant());
    $limite === 'loja' && $da->givePermissionTo("location.{$this->local}");
    $toda = raPessoa($this, ['financeiro.access', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view']);
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['saldo_cached' => 5000]);
    rfLigar($this, 'so_dinheiro');

    /** [recebido, pago, saldo previsto] na tela, nos dois filtros, e [recebido, pago] no aplicativo. */
    $ver = function (User $quem): array {
        $tela = function (string $campo) use ($quem): array {
            $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
            $k = $this->como($quem)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v])->get("/financeiro/unificado?data_campo={$campo}&data_inicio=2031-04-01&data_fim=2031-05-31")->assertOk()->json('props.kpis');
            $this->flushHeaders();

            return array_map(fn ($x) => round((float) $x, 2), [$k['recebido']['valor'], $k['pago']['valor'], $k['saldo_previsto']]);
        };
        $app = raApp($this, 'GET', '?situacao=a_receber', [], $quem)->assertOk()->json('resumo');

        return ['pagamento' => $tela('pagamento'), 'vencimento' => $tela('vencimento'), 'app' => [round((float) $app['recebido'], 2), round((float) $app['pago'], 2)]];
    };
    $menos = fn (array $a, array $b) => array_map(fn ($x, $y) => array_map(fn ($i, $j) => round($i - $j, 2), $x, $y), array_values($a), array_values($b));
    [$antesDela, $antesDeTodos] = [$ver($da), $ver($toda)];

    $lancar = function (array $extra): array {
        [$venda, $compra, $despesa] = [$this->transacao('sell', 100, $extra), $this->transacao('purchase', 60, $extra), $this->transacao('expense', 30, $extra)];
        $this->pagarNaOrigem($venda, '10,00');
        $this->pagarNaOrigem($compra, '20,00');
        $this->pagarNaOrigem($despesa, '5,00');

        return array_map(fn ($t) => (int) $this->tituloDe($t)->id, [$venda, $compra, $despesa]);
    };
    $daqui = $lancar([]);
    $deLa = $lancar(['location_id' => $la]);
    if ($limite === 'loja') {
        expect($menos($ver($da), $antesDela)[0][0])->toBe(20.0); // função desligada: como sempre foi
        rfLigar($this, 'por_loja');
    } else {
        $centro = (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'codigo' => 'RL', 'nome' => 'Centro RL', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($daqui as $id) {
            DB::table('fin_titulo_rateios')->insert(['business_id' => $this->biz, 'titulo_id' => $id, 'centro_custo_id' => $centro, 'valor' => 1, 'percentual' => 100, 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\App\Services\Acesso\Alcance::class)->salvar($da, [], [$centro]);
    }

    // Só o que é dela: 10 da venda, 20 da compra e 5 da despesa; falta receber 90 e pagar 40 + 25, sem o saldo do banco.
    // No filtro por pagamento a despesa em aberto não entra no que falta, para ninguém: ela não tem baixa.
    expect($ver($da))->toBe(['pagamento' => [10.0, 25.0, 50.0], 'vencimento' => [10.0, 25.0, 25.0], 'app' => [10.0, 25.0]]);
    $deTodos = $menos($ver($toda), $antesDeTodos); // quem vê tudo segue vendo tudo
    expect($deTodos)->toBe([[20.0, 50.0, 100.0], [20.0, 50.0, 50.0], [20.0, 50.0]]);

    foreach ([$daqui[0], $deLa[0]] as $id) {
        DB::table('fin_titulo_lembretes')->insert(['business_id' => $this->biz, 'titulo_id' => $id, 'etapa_dias' => 3, 'canal' => 'email', 'status' => 'enviado', 'created_at' => now(), 'updated_at' => now()]);
    }
    // O saldo das contas e o caixa somam a empresa: no aplicativo e na conversa da Jana, só para quem vê tudo.
    $saldos = fn (User $quem) => array_filter(array_column(raApp($this, 'GET', '?situacao=a_receber', [], $quem)->assertOk()->json('contas'), 'saldo'), fn ($s) => $s !== null);
    expect($saldos($da))->toBe([])->and($saldos($toda))->not->toBe([]);
    $abrir = fn (User $quem, string $ficha, int $id) => app("Modules\\Financeiro\\Services\\Jana\\{$ficha}")->ficha($quem->fresh(), $this->biz, $id) !== null;
    expect([$abrir($da, 'CaixaAoLado', 7), $abrir($toda, 'CaixaAoLado', 7)])->toBe([false, true])
        ->and([$abrir($da, 'TituloAoLado', $daqui[0]), $abrir($da, 'TituloAoLado', $deLa[0]), $abrir($toda, 'TituloAoLado', $deLa[0])])->toBe([true, false, true]);
    $achar = fn (User $quem, int $id) => app(\Modules\Financeiro\Services\Jana\TituloEncontradoAoLado::class)->encontrar($quem->fresh(), $this->biz, (string) DB::table('fin_titulos')->where('id', $id)->value('numero'), 5);
    expect([$achar($da, $daqui[0]), $achar($da, $deLa[0]), $achar($toda, $deLa[0])])->toBe([[$daqui[0]], [], [$deLa[0]]]);

    $lembrados = fn (User $quem) => array_column(app(\Modules\Financeiro\Services\LembretesCobrancaService::class)->doBusiness($this->biz, $quem)['itens'], 'titulo_id');
    expect($lembrados($da->fresh()))->toContain($daqui[0])->not->toContain($deLa[0])->and($lembrados($toda))->toContain($daqui[0], $deLa[0]);
})->with(['loja', 'centro']);

it('US-FIN-106 · G25 · trilha: um lançamento novo não apaga a falta de um registro', function (string $como) {
    $dono = raPessoa($this);
    rfLigar($this, 'trilha');
    $lancar = fn () => app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 5, 'cliente_descricao' => 'RA', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id]);
    $this->como();
    $lancar();
    $lancar();
    $dados = ['de' => '2031-04-15', 'ate' => '2031-04-15'];
    expect(raResumo($this, 'trilha-financeira', $dados, $dono)['Situação'])->toBe('Inteira');
    $q = DB::table('fin_trilha')->where('business_id', $this->biz);
    $como === 'todas' ? $q->delete() : $q->orderByDesc('ordem')->limit(1)->delete();
    if ($como === 'a última e o fecho') {
        DB::table('fin_recursos')->where('business_id', $this->biz)->where('recurso', 'trilha')->update(['opcoes' => null]);
    }
    $this->como();
    $lancar();
    expect(raResumo($this, 'trilha-financeira', $dados, $dono)['Situação'])->toStartWith('Alterada a partir do nº');
})->with(['a última', 'todas', 'a última e o fecho']);

it('US-FIN-106 · aviso do banco: a venda trava primeiro e a leitura dos pagamentos não segura a fila das outras vendas', function () {
    config(['paymentgateway.lancar_pagamento_na_venda' => true]);
    $venda = $this->transacao('sell', 100);
    $cob = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'gateway_external_id' => uniqid('ra'), 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 10000,
        'vencimento' => '2031-04-20', 'origem_type' => 'sale', 'origem_id' => $venda->id, 'idempotency_key' => uniqid('ra', true), 'created_at' => now(), 'updated_at' => now()]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    app(\Modules\PaymentGateway\Services\ReconciliarCobrancaService::class)
        ->marcarPaga(\Modules\PaymentGateway\Models\Cobranca::withoutGlobalScopes()->findOrFail($cob), $this->biz, 10000, new DateTimeImmutable('2031-04-15'), 'boleto'); // SUPERADMIN: teste, cobrança da própria empresa 98
    $sql = array_map(fn ($q) => strtolower($q['query']), DB::getQueryLog());
    DB::disableQueryLog();

    // Dois avisos juntos se travavam em cruz quando esta leitura segurava a tabela (LOCK IN SHARE MODE), e um não gravava.
    $travaVenda = array_key_first(array_filter($sql, fn ($s) => str_contains($s, '`transactions`') && str_contains($s, 'for update')));
    $lePagamento = array_key_first(array_filter($sql, fn ($s) => str_contains($s, 'transaction_payments')));
    expect($travaVenda)->not->toBeNull()->and($lePagamento)->toBeGreaterThan($travaVenda)
        ->and(array_filter($sql, fn ($s) => str_contains($s, 'transaction_payments') && (str_contains($s, 'share mode') || str_contains($s, 'for share'))))->toBe([])
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda->id)->sum('amount'))->toBe(100.0)
        ->and($this->situacao($venda))->toBe('paid');
});

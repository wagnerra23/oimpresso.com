<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Contracts\Financeiro\ClientesSemCobranca;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Financeiro\Jobs\ConvidarContadorJob;
use Modules\Financeiro\Jobs\DevolverPixJob;
use Modules\Financeiro\Jobs\ExportarContasJob;
use Modules\Financeiro\Mail\ConviteDoContadorMail;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\EmissaoDeBoletoDoTitulo;
use Modules\Financeiro\Services\Recursos\DivisaoDoRecebimento;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\ComissaoPorFaixa;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-102 — pausa da régua, comissão por faixa, devolução de Pix, banco de reserva, divisão com parceiro, arquivo em
 * segundo plano, chave de integração, contas por loja e portal do contador. Desligadas por empresa. Empresa 98, fictícia;
 * a vizinha é a 99. O banco e o e-mail são simulados: nada sai daqui.
 *
 * @covers-us US-FIN-102
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'financeiro.titulo.aprovar', 'access_all_locations', 'financeiro.contas_pagar.pagar', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.conciliacao.manage'], $this->seededTenant());
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

function riContato(object $t, string $nome, ?int $biz = null): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz ?? $t->biz, 'type' => 'customer', 'name' => $nome, 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function riResultado(): CobrancaEmitidaResult
{
    return new CobrancaEmitidaResult(cobrancaId: 0, gatewayExternalId: 'SIM-1', tipo: 'boleto', emitidaEm: new DateTimeImmutable, linhaDigitavel: '00000000000000000000000000000000000000000000000');
}

it('US-FIN-102 · pausar lembretes: até a data, e a promessa também pausa; depois volta sozinho', function () {
    $c = riContato($this, 'Negociou RI');
    $regra = fn () => app(ClientesSemCobranca::class)->naoCobrar($this->biz, $c);
    expect($regra())->toBeFalse();
    rfLigar($this, 'pausar_lembretes', 'promessas');
    rfFazer($this, 'pausar-lembretes', ['clientes' => [$c], 'ate' => '2031-04-20', 'motivo' => 'Combinou'])->assertSessionHas('success');
    expect($regra())->toBeTrue()->and(app(ClientesSemCobranca::class)->naoCobrar($this->viz, $c))->toBeFalse();
    $this->travelTo('2031-04-21 10:00:00');
    expect($regra())->toBeFalse();
    rfFazer($this, 'promessa', ['titulos' => [rfTitulo($this, 'receber', 10, ['cliente_id' => $c])], 'para' => '2031-04-25', 'conversa' => 'Paga sexta'])->assertSessionHas('success');
    expect($regra())->toBeTrue();
    $this->travelTo('2031-04-26 10:00:00');
    expect($regra())->toBeFalse();
    rfPrevia($this, 'pausar-lembretes', ['clientes' => [riContato($this, 'V', $this->viz)], 'ate' => '2031-05-20', 'motivo' => 'x'])->assertStatus(422);
});

it('US-FIN-102 · comissão por faixa e do gerente entra na comissão do mês', function () {
    rfLigar($this, 'comissao_por_faixa', 'comissao_do_mes');
    $faixas = ['ate1' => 1000, 'pct1' => 2, 'ate2' => 5000, 'pct2' => 3, 'pct3' => 4];
    expect([ComissaoPorFaixa::percentual($faixas, 100000), ComissaoPorFaixa::percentual($faixas, 100001), ComissaoPorFaixa::percentual($faixas, 500001)])->toBe([2.0, 3.0, 4.0]);
    rfPrevia($this, 'comissao-por-faixa', ['ate2' => 900] + $faixas)->assertStatus(422);
    $vendedor = $this->usuarioComPermissoes(['sell.create'], $this->seededTenant());
    $gerente = $this->usuarioComPermissoes(['sell.create'], $this->seededTenant());
    DB::table('users')->where('id', $vendedor->id)->update(['cmmsn_percent' => 1, 'first_name' => 'Vende RI', 'last_name' => null]);
    DB::table('users')->where('id', $gerente->id)->update(['first_name' => 'Gere RI', 'last_name' => null]);
    rfFazer($this, 'comissao-por-faixa', ['gerente' => $gerente->id, 'pct_gerente' => 1] + $faixas)->assertSessionHas('success');
    $this->travelTo('2031-03-10 10:00:00');
    $v = $this->transacao('sell', 2000, ['commission_agent' => $vendedor->id]);
    DB::table('transaction_payments')->insert(['transaction_id' => $v->id, 'business_id' => $this->biz, 'amount' => 2000, 'method' => 'cash', 'paid_on' => '2031-03-10 10:00:00', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2031-04-15 10:00:00');
    $l = collect(rfPrevia($this, 'comissao-do-mes', ['mes' => '2031-03', 'vencimento' => '2031-04-20'])->assertOk()->json('linhas'))->keyBy(0);
    // Recebeu 2.000: segunda faixa, 3% = 60,00. O gerente, 1% de 2.000 = 20,00.
    expect($l['Vende RI'][3])->toBe('R$ 60,00')->and($l['Gere RI (gerente)'][3])->toBe('R$ 20,00');
});

it('US-FIN-102 · devolver Pix: em parte, pelo banco, e a conta reabre; recusado, nada muda; repetir não devolve de novo', function () {
    rfLigar($this, 'devolver_pix');
    $t = rfTitulo($this, 'receber', 100, ['valor_aberto' => 0, 'status' => 'quitado']);
    $cob = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'tipo' => 'pix_cob', 'status' => 'paga', 'valor_centavos' => 10000, 'valor_pago_centavos' => 10000, 'vencimento' => '2031-04-10', 'paga_em' => '2031-04-10 09:00:00',
        'payer_name' => 'Pagou RI', 'origem_type' => 'fin_titulo', 'origem_id' => $t, 'idempotency_key' => 'ri-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t, 'conta_bancaria_id' => $this->conta, 'valor_baixa' => 100, 'data_baixa' => '2031-04-10', 'meio_pagamento' => 'pix', 'cobranca_id' => $cob,
        'idempotency_key' => (string) Illuminate\Support\Str::uuid(), 'created_by' => $this->eu->id, 'created_at' => now()]);
    Queue::fake();
    rfFazer($this, 'devolver-pix', ['cobranca' => $cob, 'valor' => 30, 'motivo' => 'Veio a mais'])->assertSessionHas('success');
    rfPrevia($this, 'devolver-pix', ['cobranca' => $cob, 'valor' => 70.01, 'motivo' => 'x'])->assertStatus(422);
    $gw = Mockery::mock(PaymentGatewayContract::class);
    $gw->shouldReceive('refund')->once()->withArgs(fn ($c, $v) => (int) $c->id === $cob && $v === 3000);
    app()->instance(PaymentGatewayContract::class, $gw);
    $job = Queue::pushed(DevolverPixJob::class)->first();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
    expect(rfT($t)->aberto)->toBe(30.0)->and(rfT($t)->status)->toBe('parcial')->and(DB::table('fin_devolucoes_pix')->where('cobranca_id', $cob)->value('situacao'))->toBe('devolvida');

    rfFazer($this, 'devolver-pix', ['cobranca' => $cob, 'valor' => 70, 'motivo' => 'Resto'])->assertSessionHas('success');
    $nao = Mockery::mock(PaymentGatewayContract::class);
    $nao->shouldReceive('refund')->once()->andThrow(new GatewayUnavailableException('não', 422));
    app()->instance(PaymentGatewayContract::class, $nao);
    app()->call([Queue::pushed(DevolverPixJob::class)->last(), 'handle']);
    expect(rfT($t)->aberto)->toBe(30.0);
    rfPrevia($this, 'devolver-pix', ['cobranca' => $cob, 'valor' => 70, 'motivo' => 'De novo'])->assertOk(); // a recusada não conta
});

it('US-FIN-102 · banco de reserva: assume quando o da vez recusa, e não assume quando ele não responde', function () {
    $core = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Reserva RI', 'account_number' => '777', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $modelo = (array) DB::table('fin_contas_bancarias')->find($this->conta);
    unset($modelo['id']);
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['ativo_para_boleto' => true]);
    $reserva = (int) DB::table('fin_contas_bancarias')->insertGetId(['account_id' => $core, 'ativo_para_boleto' => true] + $modelo);
    $emitir = function (int $codigo) use ($core): array {
        $gw = Mockery::mock(PaymentGatewayContract::class);
        $atual = null;
        $gw->shouldReceive('for')->andReturnUsing(function ($a) use ($gw, &$atual) { $atual = (int) $a->id; return $gw; });
        $gw->shouldReceive('emitirBoleto')->andReturnUsing(function () use (&$atual, $core, $codigo) { return $atual === $core ? riResultado() : throw new GatewayUnavailableException('fora', $codigo); });

        return app(EmissaoDeBoletoDoTitulo::class)->emitir(Titulo::query()->findOrFail(rfTitulo($this, 'receber', 50, ['vencimento' => '2031-05-10'])), $gw, $this->conta);
    };
    expect($emitir(422)['ok'])->toBeFalse(); // desligada
    rfLigar($this, 'banco_reserva');
    rfFazer($this, 'banco-de-reserva', ['conta' => $reserva])->assertSessionHas('success');
    expect($emitir(422)['mensagem'])->toStartWith('Boleto gerado')->and($emitir(0)['ok'])->toBeFalse();
});

it('US-FIN-102 · dividir com parceiro: vai no pedido ao banco, e a parte dele vira despesa paga uma vez', function () {
    expect(DivisaoDoRecebimento::meta($this->biz))->toBe([]);
    rfLigar($this, 'dividir_recebimento');
    $carteira = '11111111-2222-3333-4444-555555555555';
    rfPrevia($this, 'dividir-recebimento', ['parceiro' => 'P', 'carteira' => 'abc', 'percentual' => 10])->assertStatus(422);
    rfFazer($this, 'dividir-recebimento', ['parceiro' => 'Parceiro RI', 'carteira' => $carteira, 'percentual' => 12.5])->assertSessionHas('success');
    expect(DivisaoDoRecebimento::meta($this->biz))->toBe(['split' => [['walletId' => $carteira, 'percentualValue' => 12.5]]]);
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    $cred = Modules\PaymentGateway\Models\PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => 'asaas', 'ambiente' => 'sandbox', 'config_json' => ['api_key' => 'x'], 'conta_bancaria_id' => $core, 'ativo' => true]);
    $cob = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 20000, 'vencimento' => '2031-04-10',
        'idempotency_key' => 'ri-'.uniqid(), 'payload_gateway' => json_encode(DivisaoDoRecebimento::meta($this->biz)), 'created_at' => now(), 'updated_at' => now()]);
    $aviso = new CobrancaPaga($cob, $this->biz, 20000, new DateTimeImmutable('2031-04-14'), 'boleto', new DateTimeImmutable('2031-04-14'));
    app(Modules\Financeiro\Listeners\LancarParteDoParceiro::class)->handle($aviso);
    app(Modules\Financeiro\Listeners\LancarParteDoParceiro::class)->handle($aviso);
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', "divisao:{$cob}")->get();
    expect($t)->toHaveCount(1)->and((float) $t[0]->valor_total)->toBe(25.0)->and($t[0]->status)->toBe('quitado')->and($t[0]->tipo)->toBe('pagar');
});

it('US-FIN-102 · boleto contra a empresa: lança a pagar, avisa a conta parecida e descarta o que não é dela', function () {
    rfLigar($this, 'boletos_recebidos');
    $b = fn (float $v, string $nome, ?int $biz = null) => (int) DB::table('fin_dda_boletos')->insertGetId(['business_id' => $biz ?? $this->biz, 'fonte' => 'teste', 'codigo_barras' => str_pad((string) random_int(1, PHP_INT_MAX), 44, '0', STR_PAD_LEFT), 'beneficiario_documento' => '00000000000191', // pii-allowlist — fictício
        'beneficiario_nome' => $nome, 'valor' => $v, 'vencimento' => '2031-04-28', 'status' => 'sugerido', 'created_at' => now(), 'updated_at' => now()]);
    [$luz, $outro, $viz] = [$b(150, 'Luz RI'), $b(80, 'Estranho RI'), $b(10, 'V', $this->viz)];
    $ja = rfTitulo($this, 'pagar', 150, ['vencimento' => '2031-04-28']);
    expect(rfPrevia($this, 'boletos-recebidos', ['acao' => 'lancar', 'boletos' => [$luz]])->json('linhas.0.3'))->toBe(DB::table('fin_titulos')->where('id', $ja)->value('numero'));
    rfFazer($this, 'boletos-recebidos', ['acao' => 'lancar', 'boletos' => [$luz]])->assertSessionHas('success');
    rfFazer($this, 'boletos-recebidos', ['acao' => 'descartar', 'boletos' => [$outro]])->assertSessionHas('success');
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Luz RI')->where('tipo', 'pagar')->count())->toBe(1)->and(DB::table('fin_dda_boletos')->where('id', $outro)->value('status'))->toBe('descartado');
    rfPrevia($this, 'boletos-recebidos', ['acao' => 'lancar', 'boletos' => [$viz]])->assertStatus(422);
});

it('US-FIN-102 · arquivo grande: monta em fila, baixa só na própria empresa, e o que parece fórmula vai como texto', function () {
    Storage::fake('local');
    Queue::fake();
    rfLigar($this, 'exportar_arquivo');
    rfTitulo($this, 'receber', 1234.5, ['cliente_descricao' => '=1+1', 'numero' => 'RI-ARQ', 'vencimento' => '2031-04-11']);
    rfFazer($this, 'exportar-contas', ['de' => '2031-04-11', 'ate' => '2031-04-11'])->assertSessionHas('success');
    $a = (int) DB::table('fin_arquivos')->where('business_id', $this->biz)->max('id');
    $this->como()->get("/financeiro/rotinas/arquivo/{$a}")->assertNotFound(); // ainda montando
    Queue::pushed(ExportarContasJob::class)->first()->handle();
    $csv = $this->como()->get("/financeiro/rotinas/arquivo/{$a}")->assertOk()->streamedContent();
    expect($csv)->toContain('RI-ARQ')->toContain("'=1+1")->toContain('1234,50')->and(DB::table('fin_arquivos')->where('id', $a)->value('situacao'))->toBe('pronto');
    DB::table('fin_arquivos')->where('id', $a)->update(['business_id' => $this->viz]);
    $this->como()->get("/financeiro/rotinas/arquivo/{$a}")->assertNotFound();
});

it('US-FIN-102 · chave de integração: aparece uma vez, cria cobrança sem repetir, só enxerga as dela, e revogada para', function () {
    rfLigar($this, 'chave_de_integracao');
    rfFazer($this, 'chave-de-integracao', ['acao' => 'criar', 'nome' => 'Loja virtual RI'])->assertSessionHas('segredo');
    $chave = (string) session('segredo');
    expect(DB::table('fin_chaves_integracao')->where('nome', 'Loja virtual RI')->value('chave'))->toBe(hash('sha256', $chave))->not->toBe($chave);
    session()->flush();
    auth()->logout();
    $pedido = ['referencia' => 'PED-1', 'valor' => 99.9, 'vencimento' => '2031-05-01', 'nome' => 'Comprador RI'];
    $como = fn (string $k) => $this->withHeaders(['Authorization' => "Bearer {$k}", 'Accept' => 'application/json']);
    $como('x')->postJson('/api/financeiro/v1/cobrancas', $pedido)->assertStatus(401);
    $numero = $como($chave)->postJson('/api/financeiro/v1/cobrancas', $pedido)->assertCreated()->json('numero');
    $como($chave)->postJson('/api/financeiro/v1/cobrancas', $pedido)->assertOk()->assertJsonPath('numero', $numero);
    $como($chave)->postJson('/api/financeiro/v1/cobrancas', ['valor' => 1] + $pedido)->assertStatus(409);
    $como($chave)->getJson("/api/financeiro/v1/cobrancas/{$numero}")->assertOk()->assertJsonPath('em_aberto', 99.9)->assertJsonPath('situacao', 'aberto');
    rfTitulo($this, 'receber', 5, ['numero' => 'R-DE-DENTRO']);
    $como($chave)->getJson('/api/financeiro/v1/cobrancas/R-DE-DENTRO')->assertNotFound();
    expect(DB::table('fin_titulos')->where('origem_chave', 'integracao:PED-1')->pluck('business_id')->all())->toBe([$this->biz]);

    rfFazer($this, 'chave-de-integracao', ['acao' => 'revogar', 'antiga' => DB::table('fin_chaves_integracao')->where('nome', 'Loja virtual RI')->value('id')])->assertSessionHas('success');
    $como($chave)->getJson("/api/financeiro/v1/cobrancas/{$numero}")->assertStatus(401);
});

it('US-FIN-102 · contas só da própria loja: na lista e na ficha', function () {
    $outra = Tests\Support\EstoqueFixture::locationId($this->biz, '-RI-'.uniqid());
    $daqui = $this->transacao('sell', 100);
    $deLa = $this->transacao('sell', 200, ['location_id' => $outra]);
    $titulo = fn ($tx) => (int) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $tx->id)->value('id');
    Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $da = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view'], $this->seededTenant());
    $da->givePermissionTo("location.{$this->local}"); // como a tela de usuários grava: direto na pessoa
    $ver = fn (int $id, User $quem) => $this->como($quem)->get("/financeiro/unificado/{$id}/comments")->status();
    expect($ver($titulo($deLa), $da))->not->toBe(404); // desligada: como hoje
    rfLigar($this, 'por_loja');
    expect($ver($titulo($deLa), $da))->toBeIn([403, 404])->and($ver($titulo($daqui), $da))->toBe(200)->and($ver($titulo($deLa), $this->eu))->toBe(200);
    $ids = app(Modules\Financeiro\Services\Recursos\ContasDaLoja::class)->limitar(Titulo::query()->where('business_id', $this->biz), $this->biz, $da->fresh())->pluck('id');
    expect($ids)->toContain($titulo($daqui))->not->toContain($titulo($deLa));
});

it('US-FIN-102 · UC-ADVS-01 · UC-ADVC-01 · contador: o convite vai só para o e-mail dele, cria a senha uma vez e vê só quem deu acesso', function () {
    Mail::fake();
    Queue::fake();
    rfLigar($this, 'portal_do_contador');
    $c = (int) DB::table('advisors')->insertGetId(['cnpj_contador' => '00000000000353', 'nome' => 'Contador RI', 'email' => 'contador-ri@example.test', 'referral_code' => 'RI'.random_int(1000, 9999), 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist — fictício
    DB::table('advisor_business_access')->insert(['advisor_id' => $c, 'business_id' => $this->biz, 'granted_by' => $this->eu->id, 'granted_at' => now(), 'scope_json' => json_encode(['consented_at' => '2031-04-01', 'can_view_reports' => true]), 'created_at' => now(), 'updated_at' => now()]);
    rfFazer($this, 'acesso-do-contador', ['contador' => $c])->assertSessionHas('success')->assertSessionMissing('segredo');
    Queue::pushed(ConvidarContadorJob::class)->first()->handle();
    $link = null;
    Mail::assertSent(ConviteDoContadorMail::class, function ($m) use (&$link) { $link = $m->link; return $m->hasTo('contador-ri@example.test'); });
    auth()->logout();
    $this->get("/advisor/senha/{$c}")->assertForbidden(); // sem a assinatura
    $this->get($link)->assertOk();
    $this->post($link, ['password' => 'curta', 'password_confirmation' => 'curta'])->assertSessionHasErrors('password');
    $this->post($link, ['password' => 'senha-ficticia-1', 'password_confirmation' => 'senha-ficticia-1'])->assertRedirect('/advisor/login');
    $this->post($link, ['password' => 'senha-ficticia-2', 'password_confirmation' => 'senha-ficticia-2'])->assertNotFound();
    $this->post('/advisor/login', ['email' => 'contador-ri@example.test', 'password' => 'senha-ficticia-1']);
    $this->assertAuthenticated('web-advisor');
    $this->get("/advisor/cliente/{$this->biz}?mes=2031-04")->assertOk();
    $this->get("/advisor/cliente/{$this->biz}/contas?mes=2031-04")->assertOk();
    $this->get("/advisor/cliente/{$this->viz}")->assertNotFound();
    DB::table('advisor_business_access')->where('advisor_id', $c)->update(['revoked_at' => now()]);
    $this->get("/advisor/cliente/{$this->biz}")->assertNotFound();
});

it('US-FIN-102 · a retirada do caixa com destino entra na conta do banco e sai da conta do dinheiro', function () {
    rfLigar($this, 'caixa_movimentos');
    $antes = rfSaldo($this);
    $dinheiro = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Gaveta RI', 'account_number' => '1', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('business_locations')->where('id', $this->local)->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => $dinheiro]])]);
    $turno = (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->local, 'user_id' => $this->eu->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('cash_register_transactions')->insert(['cash_register_id' => $turno, 'amount' => 500, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial', 'created_at' => now(), 'updated_at' => now()]);
    app(Modules\Financeiro\Services\Recursos\MovimentoDoCaixa::class)->registrar($this->biz, $turno, 'sangria', 300, 'Depósito', $this->conta, $this->eu->id, null);
    expect(rfSaldo($this) - $antes)->toBe(300.0)->and((float) DB::table('account_transactions')->where('account_id', $dinheiro)->selectRaw("SUM(IF(type = 'credit', amount, -amount)) s")->value('s'))->toBe(-300.0);
});

it('US-FIN-102 · UC-FCC-27 · extrato com mais de 200 linhas: páginas sem repetir nem pular, e a busca acha a mais antiga', function () {
    DB::table('fin_bank_statement_lines')->where('business_id', $this->biz)->delete();
    DB::table('fin_extrato_lancamentos')->where('business_id', $this->biz)->delete();
    $linhas = [];
    for ($i = 0; $i < 450; $i++) {
        $linhas[] = ['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => "RI{$i}", 'data_movimento' => Carbon\Carbon::parse('2031-04-10')->subDays(intdiv($i, 5))->toDateString(), 'descricao' => $i === 449 ? 'AGULHA RI' : "LINHA RI {$i}", 'valor' => 10 + $i, 'tipo' => 'credit',
            'status' => 'pendente', 'source_file' => 'ri.ofx', 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('fin_bank_statement_lines')->insert($linhas);
    $p = fn (string $q) => $this->como()->get("/financeiro/conciliacao?{$q}")->assertOk()->viewData('page')['props'];
    [$a, $b, $c] = [$p('pagina=1'), $p('pagina=2'), $p('pagina=3')];
    $ids = collect([$a, $b, $c])->flatMap(fn ($x) => array_column(json_decode(json_encode($x['linhas']), true), 'id'));
    expect($ids)->toHaveCount(450)->and($ids->unique())->toHaveCount(450)->and($a['filters']['tem_mais'])->toBeTrue()->and($c['filters']['tem_mais'])->toBeFalse();
    expect(json_decode(json_encode($p('busca=agulha')['linhas']), true))->toHaveCount(1);
});

it('US-FIN-105 · conta reservada: quem não está na lista não vê, não recebe, não concilia nem abre o extrato', function () {
    $reservada = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $reservada)->value('account_id');
    $outra = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Aberta RI', 'account_number' => '1', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $aberta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $outra, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'RI', 'created_at' => now(), 'updated_at' => now()]);
    $perms = ['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.extrato.view', 'financeiro.conciliacao.manage', 'access_all_locations'];
    [$dela, $fora] = [$this->usuarioComPermissoes($perms, $this->seededTenant()), $this->usuarioComPermissoes($perms, $this->seededTenant())];
    $linha = (int) DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $this->biz, 'conta_bancaria_id' => $reservada, 'fitid' => 'RI'.uniqid(), 'descricao' => 'Pix RI', 'valor' => 10, 'data_movimento' => '2031-04-10', 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    $extrato = fn (User $q, int $c) => $this->como($q)->get("/financeiro/extrato/{$c}")->status();
    $ignorar = fn (User $q) => $this->como($q)->post("/financeiro/conciliacao/{$linha}/ignorar", ['origem' => 'ofx'])->status();
    $receber = function (User $q) use ($reservada): float {
        $t = rfTitulo($this, 'receber', 50);
        $this->como($q)->post("/financeiro/unificado/{$t}/baixar", ['conta_bancaria_id' => $reservada, 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid()]);

        return rfT($t)->aberto;
    };
    $nomes = fn (User $q) => app(App\Services\Contas\ContasDoNucleo::class)->consulta($this->biz, $q->fresh())->groupBy('accounts.id')->pluck('id')->map(fn ($i) => (int) $i)->all();

    expect($extrato($fora, $reservada))->toBe(200)->and($receber($fora))->toBe(0.0); // desligada: como hoje
    rfLigar($this, 'por_conta');
    expect($extrato($fora, $reservada))->toBe(200); // ligada e sem regra: aberta
    rfFazer($this, 'reservar-conta', ['conta' => $core, 'pessoas' => [$dela->id]])->assertSessionHas('success');

    expect([$extrato($fora, $reservada), $extrato($fora, $aberta), $ignorar($fora), $receber($fora)])->toBe([404, 200, 404, 50.0])
        ->and($nomes($fora))->not->toContain($core)->toContain($outra)
        ->and([$extrato($dela, $reservada), $receber($dela)])->toBe([200, 0.0])->and($ignorar($dela))->toBe(302)
        ->and($nomes($dela))->toContain($core);
    // Conta de outra empresa não entra na regra; sem ninguém marcado, a conta volta a ficar aberta.
    $alheia = (int) DB::table('accounts')->insertGetId(['business_id' => $this->viz, 'name' => 'V', 'account_number' => '1', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    rfPrevia($this, 'reservar-conta', ['conta' => $alheia, 'pessoas' => [$dela->id]])->assertStatus(422);
    rfFazer($this, 'reservar-conta', ['conta' => $core, 'pessoas' => []])->assertSessionHas('success');
    expect($extrato($fora, $reservada))->toBe(200);
});

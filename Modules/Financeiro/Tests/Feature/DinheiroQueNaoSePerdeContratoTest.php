<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as PedidoHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabRetornoLeitura;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

/**
 * US-FIN-103 — três caminhos em que o dinheiro entrava e o sistema seguia cobrando ou perdia o dono dele: baixa que falha no
 * meio do retorno do banco, lembrete a quem já pagou, e fatura cancelada com boleto vivo.
 * Empresa 98 e vizinha 99, fictícias. Nenhum banco é chamado: o HTTP é simulado e o retorno é um arquivo de teste.
 *
 * @covers-us US-FIN-103
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    $this->travelTo('2031-06-15 09:00:00');
    Sleep::fake();
    Mail::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['app.saas_owner_business_id' => 1, 'recurringbilling.titulo_no_financeiro' => true, 'recurringbilling.marcar_fatura_paga_por_cobranca' => true]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->autor = (int) DB::table('users')->where('business_id', $this->biz)->orderBy('id')->value('id');
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    DB::table('payment_gateway_credentials')->where('business_id', $this->biz)->update(['ativo' => false]);
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente DNP', 'mobile' => '',
        'email' => 'dnp'.uniqid().'@example.test', 'contact_id' => 'DNP-'.uniqid(), 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
});
afterEach(fn () => $this->travelBack());

function dnpCredencial(object $t, string $gateway, bool $comConta = true): PaymentGatewayCredential
{
    $cred = PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(['business_id' => $t->biz, 'gateway_key' => $gateway, 'ambiente' => 'sandbox'],
        ['ativo' => true, 'nome_display' => 'DNP '.$gateway, 'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake', 'webhook_secret' => 'fake',
            'conta' => '1234567', 'conta_dv' => '8', 'cedente_nome' => 'Empresa Fictícia', 'cedente_documento' => '00000000000191']]); // pii-allowlist — fixture
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $t->biz, 'name' => 'Conta '.uniqid(), 'account_number' => 'DNP', 'created_by' => $t->autor, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('payment_gateway_credentials')->where('id', $cred->id)->update(['conta_bancaria_id' => $comConta ? $conta : null]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $t->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
        'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true, 'payment_gateway_credential_id' => $cred->id, 'created_at' => now(), 'updated_at' => now()]);

    return $cred->refresh();
}

function dnpTitulo(object $t, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'DNP'.substr(uniqid(), -9), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $t->contato, 'cliente_descricao' => 'Cliente DNP', 'valor_total' => 100, 'valor_aberto' => 100, 'emissao' => '2031-06-01', 'vencimento' => '2031-06-10',
        'competencia_mes' => '2031-06', 'origem' => 'manual', 'created_by' => $t->autor, 'created_at' => now(), 'updated_at' => now()]);
}

function dnpCobranca(object $t, int $cred, string $origem, int $id, array $extra = []): Cobranca
{
    return Cobranca::withoutGlobalScopes()->findOrFail(DB::table('cobrancas')->insertGetId($extra + ['business_id' => $t->biz, 'payment_gateway_credential_id' => $cred,
        'gateway_external_id' => 'ext-'.uniqid(), 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 10000, 'vencimento' => '2031-06-10', 'contact_id' => $t->contato,
        'descricao' => 'DNP', 'origem_type' => $origem, 'origem_id' => $id, 'idempotency_key' => uniqid('dnp-', true), 'created_at' => now(), 'updated_at' => now()]));
}

/** Fatura e conta a receber da mensalidade de 100,00, pelo gerador de verdade. @return array{0: int, 1: int} */
function dnpFatura(object $t): array
{
    $s = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $t->biz, 'plan_id' => null, 'contact_id' => $t->contato, 'status' => 'active', 'start_date' => '2031-05-15',
        'next_due_date' => '2031-06-15', 'billing_anchor_date' => '2031-06-15', 'payment_method' => 'boleto', 'metadata' => json_encode(['valor' => 100.0, 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);
    app(InvoiceGeneratorService::class)->run($t->biz, '2031-06-15', false, 0, [$s]);
    $f = (int) DB::table('rb_invoices')->where('subscription_id', $s)->value('id');

    return [$f, (int) DB::table('fin_titulos')->where('business_id', $t->biz)->where('origem', 'recurring')->where('origem_id', $f)->value('id')];
}

/** Retorno do Bradesco de exemplo da biblioteca, com o nosso número, a ocorrência e o valor trocados. */
function dnpBradesco(string $nosso, string $ocorrencia, int $centavos): string
{
    $l = (array) preg_split('/\r\n|\r|\n/', (string) file_get_contents(base_path('lib-custom/laravel-boleto/exemplos/arquivos/bradesco.ret')));
    foreach ([[70, str_pad($nosso, 12, '0', STR_PAD_LEFT)], [108, $ocorrencia], [253, str_pad((string) $centavos, 13, '0', STR_PAD_LEFT)]] as [$em, $v]) {
        $l[1] = substr_replace($l[1], $v, $em, strlen($v));
    }

    return implode("\n", array_filter($l, fn ($x) => $x !== ''));
}

/** Retorno do Inter (CNAB 400) com um boleto pago, nas posições do manual do banco. */
function dnpInter(string $controle, int $centavos): string
{
    $monta = function (array $campos): string {
        $l = str_repeat(' ', 400);
        foreach ($campos as $de => $v) {
            $l = substr_replace($l, $v, $de - 1, strlen($v));
        }

        return $l;
    };
    $valor = str_pad((string) $centavos, 13, '0', STR_PAD_LEFT);

    return implode("\r\n", [
        $monta([1 => '02RETORNO01COBRANCA', 47 => 'EMPRESA FICTICIA', 77 => '077INTER', 95 => '150631', 395 => '000001']),
        $monta([1 => '1', 2 => '02', 4 => '00000000000191', 18 => '000', 21 => '1120001', 38 => str_pad($controle, 25), 63 => '00000000', 71 => '00000000077', 87 => '112', // pii-allowlist — fixture
            90 => '06', 92 => '150631', 108 => '00000000077', 119 => '100631', 125 => $valor, 138 => '077', 141 => '0001', 145 => '01', 160 => $valor, 173 => '150631', 381 => '0000001234567']),
        $monta([1 => '9201077', 18 => '00000001', 58 => str_repeat('0', 17), 87 => '00000', 116 => str_repeat('0', 17), 395 => '000099']),
    ])."\r\n";
}

function dnpImportar(PaymentGatewayCredential $cred, string $conteudo): CnabRetornoUpload
{
    $path = 'cnab/'.uniqid().'.ret';
    Storage::disk('local')->put($path, $conteudo);
    $up = CnabRetornoUpload::withoutGlobalScopes()->create(['business_id' => $cred->business_id, 'payment_gateway_credential_id' => $cred->id, 'arquivo_path' => $path,
        'arquivo_nome_original' => 'r.ret', 'arquivo_tamanho_bytes' => 1]);
    (new CnabRetornoProcessor((int) $cred->id, $path, (int) $up->id))->handle();

    return $up->fresh();
}

function dnpPagar(object $t, Cobranca $c, int $centavos): void
{
    app(ReconciliarCobrancaService::class)->marcarPaga($c, $t->biz, $centavos, new DateTimeImmutable('2031-06-15'), 'boleto');
}

function dnpRegua(object $t, string $dia): void
{
    app(ReguaCobrancaConfig::class)->definir($t->biz, true);
    (new ReguaCobrancaJob($t->biz, $dia))->handle(app(ReguaCobrancaConfig::class));
}

function dnpLembretes(int $titulo, string $status): int
{
    return DB::table('fin_titulo_lembretes')->where('titulo_id', $titulo)->where('status', $status)->count();
}

function dnpPendencias(int $cobranca): array
{
    return DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cobranca)->pluck('motivo')->all();
}

/** O banco responde às chamadas de cancelamento; devolve quantas chegaram. */
function dnpBanco(int $status = 202): ArrayObject
{
    $pedidos = new ArrayObject;
    Http::fake(function (PedidoHttp $r) use ($pedidos, $status) {
        if (str_contains($r->url(), '/oauth/')) {
            return Http::response(['access_token' => 'f', 'expires_in' => 3600], 200);
        }
        $pedidos->append($r->url());

        return Http::response([], $status);
    });

    return $pedidos;
}

it('US-FIN-103 · a baixa falha no meio do retorno: nada fica pela metade, o envio mostra o erro e importar de novo completa', function (string $gateway) {
    $cred = dnpCredencial($this, $gateway);
    $t = dnpTitulo($this);
    $c = dnpCobranca($this, (int) $cred->id, 'fin_titulo', $t, $gateway === 'inter_cnab'
        ? ['gateway_external_id' => 'DNPCONTROLE1', 'payload_gateway' => json_encode(['arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO])]
        : ['gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011']);
    $arquivo = $gateway === 'inter_cnab' ? dnpInter('DNPCONTROLE1', 10000) : dnpBradesco('11', '06', 10000);

    $falhar = true;
    TituloBaixa::creating(function () use (&$falhar): void {
        throw_if($falhar, new RuntimeException('Falha simulada na baixa'));
    });
    $primeiro = dnpImportar($cred, $arquivo);
    expect($c->fresh()->status)->toBe('emitida')
        ->and(json_encode($primeiro->getAttributes()))->toContain('Falha simulada na baixa');

    $falhar = false;
    dnpImportar($cred, $arquivo);
    dnpImportar($cred, $arquivo);
    expect($c->fresh()->status)->toBe('paga')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $t)->sum('valor_baixa'))->toBe(100.0)
        ->and(DB::table('fin_titulos')->where('id', $t)->value('status'))->toBe('quitado');
})->with(['bradesco_cnab', 'inter_cnab']);

it('US-FIN-103 · a régua não lembra quem já pagou: pagamento sem destino e mensalidade paga a menos', function () {
    // Pago, mas sem conta bancária para a baixa: o dinheiro espera destino.
    $cred = dnpCredencial($this, 'inter', false);
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->delete();
    $pago = dnpTitulo($this);
    $c = dnpCobranca($this, (int) $cred->id, 'fin_titulo', $pago);
    dnpPagar($this, $c, 10000);
    expect(dnpPendencias((int) $c->id))->toBe(['sem_conta']);

    // Mensalidade de 100,00 paga por 90,00.
    [$f, $mensalidade] = dnpFatura($this);
    $m = dnpCobranca($this, (int) $cred->id, 'invoice', $f);
    dnpPagar($this, $m, 9000);
    expect(dnpPendencias((int) $m->id))->toBe(['pago_a_menos']);
    DB::table('fin_titulos')->where('id', $mensalidade)->update(['vencimento' => '2031-06-10']);

    // Mensalidade paga no banco cuja conta ainda não caiu, sem pendência.
    [$g, $naoCaiu] = dnpFatura($this);
    dnpCobranca($this, (int) $cred->id, 'invoice', $g, ['status' => 'paga']);
    DB::table('fin_titulos')->where('id', $naoCaiu)->update(['vencimento' => '2031-06-10']);

    // Controle: mesma data, ninguém pagou.
    $deve = dnpTitulo($this);

    dnpRegua($this, '2031-06-15');
    expect(dnpLembretes($deve, 'enviado'))->toBe(1)
        ->and(dnpLembretes($pago, 'enviado'))->toBe(0)
        ->and(dnpLembretes($mensalidade, 'enviado'))->toBe(0)
        ->and(dnpLembretes($naoCaiu, 'enviado'))->toBe(0)
        ->and(DB::table('fin_titulo_lembretes')->whereIn('titulo_id', [$pago, $mensalidade, $naoCaiu])->pluck('motivo')->unique()->all())->toBe(['pagamento_sem_destino']);
});

it('US-FIN-103 · resolvido o destino, a conta que continua devendo volta a ser lembrada', function () {
    $cred = dnpCredencial($this, 'inter');
    [$f, $t] = dnpFatura($this);
    DB::table('fin_titulos')->where('id', $t)->update(['vencimento' => '2031-06-10']);
    $c = dnpCobranca($this, (int) $cred->id, 'invoice', $f, ['status' => 'cancelada']);
    DB::table('fin_pagamentos_sem_destino')->insert(['business_id' => $this->biz, 'cobranca_id' => $c->id, 'titulo_id' => $t, 'motivo' => 'pago_a_menos', 'valor_pago' => 10,
        'paga_em' => '2031-06-12', 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    dnpRegua($this, '2031-06-15');
    expect(dnpLembretes($t, 'enviado'))->toBe(0);

    DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $c->id)->update(['status' => 'resolvido']);
    dnpRegua($this, '2031-06-15');
    expect(dnpLembretes($t, 'enviado'))->toBe(1);
});

it('US-FIN-103 · cancelar a fatura cancela no banco todo boleto dela, também o que saiu pelo Financeiro, e o painel acompanha', function () {
    $cred = dnpCredencial($this, 'inter');
    [$f, $t] = dnpFatura($this);
    $daFatura = dnpCobranca($this, (int) $cred->id, 'invoice', $f, ['gateway_external_id' => 'cod-fatura']);
    $doTitulo = dnpCobranca($this, (int) $cred->id, 'fin_titulo', $t, ['gateway_external_id' => 'cod-titulo']);
    $outra = dnpCobranca($this, (int) $cred->id, 'fin_titulo', dnpTitulo($this), ['gateway_external_id' => 'cod-outra']);
    DB::table('rb_invoices')->where('id', $f)->update(['gateway' => 'inter', 'gateway_ref' => 'cod-fatura']);
    $pedidos = dnpBanco();

    $r = app(AssinaturaCobrancaService::class)->cancelInvoice($this->biz, $f);

    expect($r['ok'])->toBeTrue()->and($r['gateway_call'])->toBeTrue()
        ->and(collect($pedidos)->filter(fn (string $url) => str_ends_with($url, '/cancelar')))->toHaveCount(2) // cada um pergunta ao banco antes
        ->and([$daFatura->fresh()->status, $doTitulo->fresh()->status, $outra->fresh()->status])->toBe(['cancelada', 'cancelada', 'emitida'])
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('canceled')
        ->and(DB::table('fin_titulos')->where('id', $t)->value('status'))->toBe('cancelado');
});

it('US-FIN-103 · o banco não cancela o boleto: a fatura e a conta seguem abertas, com o motivo', function () {
    $cred = dnpCredencial($this, 'inter');
    [$f, $t] = dnpFatura($this);
    $c = dnpCobranca($this, (int) $cred->id, 'fin_titulo', $t);
    dnpBanco(500);

    $r = app(AssinaturaCobrancaService::class)->cancelInvoice($this->biz, $f);

    expect($r['ok'])->toBeFalse()->and($r['http_status'])->toBe(502)->and($r['error'])->not->toBe('')
        ->and($c->fresh()->status)->toBe('emitida')
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('open')
        ->and(DB::table('fin_titulos')->where('id', $t)->value('status'))->toBe('aberto');
});

it('US-FIN-103 · Inter por arquivo: cancelar a fatura pede a baixa no próximo arquivo; pago antes disso, o dinheiro vira pendência', function () {
    $cred = dnpCredencial($this, 'inter_cnab');
    [$f, $t] = dnpFatura($this);
    $c = dnpCobranca($this, (int) $cred->id, 'invoice', $f, ['gateway_external_id' => 'DNPCONTROLE2', 'payload_gateway' => json_encode(['arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO])]);
    DB::table('rb_invoices')->where('id', $f)->update(['gateway' => 'inter_cnab', 'gateway_ref' => 'DNPCONTROLE2']);

    expect(app(AssinaturaCobrancaService::class)->cancelInvoice($this->biz, $f)['ok'])->toBeTrue()
        ->and(BoletoInterPorArquivo::situacao($c->fresh()))->toBe(BoletoInterPorArquivo::BAIXA_A_ENVIAR);

    dnpImportar($cred, dnpInter('DNPCONTROLE2', 10000));
    dnpImportar($cred, dnpInter('DNPCONTROLE2', 10000));
    expect(dnpPendencias((int) $c->id))->toHaveCount(1)
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('canceled')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $t)->sum('valor_baixa'))->toBe(0.0);
});

it('US-FIN-103 · boleto de fatura cancelada pago: uma pendência, a fatura não volta como paga, e a vizinha não muda', function () {
    $cred = dnpCredencial($this, 'inter');
    [$f, $t] = dnpFatura($this);
    DB::table('rb_invoices')->where('id', $f)->update(['status' => 'canceled']);
    DB::table('fin_titulos')->where('id', $t)->update(['status' => 'cancelado']);
    $c = dnpCobranca($this, (int) $cred->id, 'invoice', $f);
    $antes = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->viz)->count();

    dnpPagar($this, $c, 10000);
    dnpPagar($this, $c->fresh(), 10000);

    expect(dnpPendencias((int) $c->id))->toBe(['titulo_cancelado'])
        ->and((float) DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $c->id)->value('valor_pago'))->toBe(100.0)
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('canceled')
        ->and(DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->viz)->count())->toBe($antes);
});

it('US-FIN-103 · quem pagou no prazo leva o desconto mesmo com o crédito no dia seguinte; quem pagou depois, não', function (string $pagou, float $aberto) {
    $brad = dnpCredencial($this, 'bradesco_cnab');
    $t = dnpTitulo($this);
    $c = dnpCobranca($this, (int) $brad->id, 'fin_titulo', $t, ['gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011',
        'payload_gateway' => json_encode(['desconto_pontualidade' => ['tipo' => 'valor_fixo_ate_data', 'percentual' => 5, 'valor_centavos' => 500, 'data_limite' => '2031-06-10']])]);
    $l = explode("\n", dnpBradesco('11', '06', 9500));
    $l[1] = substr_replace($l[1], $pagou, 110, 6);
    $l[1] = substr_replace($l[1], '120631', 295, 6); // creditado em 12/06
    dnpImportar($brad, implode("\n", $l));

    expect($c->fresh()->status)->toBe('paga')->and($c->fresh()->paga_em->toDateString())->toBe('2031-06-12')
        ->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_aberto'))->toBe($aberto);
})->with(['pagou no dia 10' => ['100631', 0.0], 'pagou no dia 11' => ['110631', 5.0]]);

it('US-FIN-103 · retorno de um banco não baixa a cobrança de outro banco com o mesmo número', function () {
    $brad = dnpCredencial($this, 'bradesco_cnab');
    $itau = dnpCredencial($this, 'itau_cnab');
    $t = dnpTitulo($this, ['valor_total' => 500, 'valor_aberto' => 500]);
    $c = dnpCobranca($this, (int) $itau->id, 'fin_titulo', $t, ['valor_centavos' => 50000, 'gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011']);

    $previa = dnpPrevia($brad, dnpBradesco('11', '06', 10000));
    $up = dnpImportar($brad, dnpBradesco('11', '06', 10000));
    expect($c->fresh()->status)->toBe('emitida')->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_aberto'))->toBe(500.0)
        ->and((string) $up->getAttribute('erros_json'))->toContain('outra conta')
        // A prévia da tela diz a mesma coisa.
        ->and($previa['totais']['erro'])->toBe(1)->and($previa['totais']['paga'])->toBe(0);

    // Do banco certo, baixa. E cobrança antiga, sem a conta gravada, segue baixando.
    $doBrad = dnpTitulo($this);
    $d = dnpCobranca($this, (int) $brad->id, 'fin_titulo', $doBrad, ['gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011']);
    dnpImportar($brad, dnpBradesco('11', '06', 10000));
    expect($d->fresh()->status)->toBe('paga')->and($c->fresh()->status)->toBe('emitida')
        ->and((float) DB::table('fin_titulos')->where('id', $doBrad)->value('valor_aberto'))->toBe(0.0);
});

it('US-FIN-103 · confirmação de entrada que chega atrasada não faz voltar a cobrança cancelada', function () {
    $brad = dnpCredencial($this, 'bradesco_cnab');
    $c = dnpCobranca($this, (int) $brad->id, 'fin_titulo', dnpTitulo($this), ['status' => 'cancelada', 'gateway_external_id' => '000000000011', 'nosso_numero' => '000000000011']);
    $previa = dnpPrevia($brad, dnpBradesco('11', '02', 10000));
    dnpImportar($brad, dnpBradesco('11', '02', 10000));
    expect($c->fresh()->status)->toBe('cancelada')->and($previa['totais']['registrada'])->toBe(0)->and($previa['totais']['sem_mudanca'])->toBe(1);
});

/** @return array<string, mixed> */
function dnpPrevia(PaymentGatewayCredential $cred, string $conteudo): array
{
    Storage::disk('local')->put('cnab/previa.ret', $conteudo);

    return (new CnabRetornoLeitura())->previa($cred, 'cnab/previa.ret');
}

it('US-FIN-103 · lembrete respeita a pausa do cliente e os dias do grupo dele', function () {
    $recursos = app(RecursosDoFinanceiro::class);
    $grupo = fn (string $nome) => (int) DB::table('customer_groups')->insertGetId(['business_id' => $this->biz, 'name' => $nome, 'amount' => 0, 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
    $cliente = fn (?int $g) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente DNP', 'mobile' => '', 'customer_group_id' => $g,
        'email' => 'dnp'.uniqid().'@example.test', 'contact_id' => 'DNP-'.uniqid(), 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
    [$revenda, $orgao] = [$grupo('Revenda'), $grupo('Órgão público')];
    // Vencidas há 5 dias (10/06) e há 3 dias (12/06). A régua da empresa é 1, 5 e 15.
    $conta = fn (?int $c, string $venc) => dnpTitulo($this, ['cliente_id' => $c, 'vencimento' => $venc]);
    $comum = $conta($cliente(null), '2031-06-10');
    $pausado = $conta($quem = $cliente(null), '2031-06-10');
    [$revenda5, $revenda3] = [$conta($r = $cliente($revenda), '2031-06-10'), $conta($r, '2031-06-12')];
    $doOrgao = $conta($cliente($orgao), '2031-06-10');
    $recursos->definir($this->biz, 'pausar_lembretes', true, $this->autor);
    DB::table('fin_pausas_regua')->insert(['business_id' => $this->biz, 'cliente_id' => $quem, 'ate' => '2031-06-20', 'motivo' => 'Combinou', 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
    $recursos->definir($this->biz, 'regua_por_grupo', true, $this->autor, ['grupos' => [$revenda => [3, 10], $orgao => []]]);

    dnpRegua($this, '2031-06-15');
    expect([dnpLembretes($comum, 'enviado'), dnpLembretes($pausado, 'enviado'), dnpLembretes($revenda5, 'enviado'), dnpLembretes($revenda3, 'enviado'), dnpLembretes($doOrgao, 'enviado')])
        ->toBe([1, 0, 0, 1, 0])
        ->and(DB::table('fin_titulo_lembretes')->where('titulo_id', $pausado)->value('motivo'))->toBe('nao_cobrar');

    // Desligada, todos voltam à régua da empresa.
    $recursos->definir($this->biz, 'regua_por_grupo', false, $this->autor);
    dnpRegua($this, '2031-06-15');
    expect([dnpLembretes($revenda5, 'enviado'), dnpLembretes($doOrgao, 'enviado')])->toBe([1, 1]);
});

/** O banco avisa algo sobre a cobrança, e o sistema pergunta a situação dela. */
function dnpAviso(object $t, Cobranca $c, string $situacao): string
{
    $t->noBanco = $situacao;
    Http::fake(['*asaas.com/*' => fn () => Http::response(['id' => $c->gateway_external_id, 'status' => $t->noBanco, 'value' => 100])]);
    $id = (int) DB::table('gateway_webhook_events')->insertGetId(['business_id' => $t->biz, 'gateway_key' => 'asaas', 'evento' => 'QUALQUER', 'gateway_event_id' => uniqid('evt-'),
        'cobranca_id' => $c->id, 'payload' => '{}', 'signature_valid' => true, 'created_at' => now(), 'updated_at' => now()]);
    app()->call([new \Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob($t->biz, $id), 'handle']);

    return (string) DB::table('gateway_webhook_events')->where('id', $id)->value('error_message');
}

/** Conta de 100,00 paga por cobrança do Asaas. @return array{0: int, 1: Cobranca} */
function dnpPagaNoAsaas(object $t): array
{
    $cred = dnpCredencial($t, 'asaas');
    $cred->update(['config_json' => ['api_key' => 'fake']]);
    $titulo = dnpTitulo($t);
    $c = dnpCobranca($t, (int) $cred->id, 'fin_titulo', $titulo);
    dnpPagar($t, $c, 10000);

    return [$titulo, $c->refresh()];
}

it('US-FIN-103 · UC-COB-23 · o banco devolve um pagamento já baixado: uma pendência, e quem decide registra a saída e cobra de novo', function () {
    [$titulo, $c] = dnpPagaNoAsaas($this);
    $pend = fn () => DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('cobranca_id', $c->id)->get();
    expect(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado');

    // Segue paga, ou o estorno ainda está em análise: nada acontece.
    expect(dnpAviso($this, $c, 'RECEIVED'))->toBe('cobranca_ja_paga')->and(dnpAviso($this, $c, 'REFUND_REQUESTED'))->toBe('cobranca_ja_paga')->and($pend())->toHaveCount(0);
    // Contestada, e o aviso repetido.
    expect(dnpAviso($this, $c, 'CHARGEBACK_REQUESTED'))->toBe('banco_devolveu_ao_cliente');
    dnpAviso($this, $c, 'REFUNDED');
    $p = $pend();
    expect($p)->toHaveCount(1)->and($p[0]->motivo)->toBe('devolvido_pelo_banco')->and((float) $p[0]->valor_pago)->toBe(100.0)
        ->and((int) $p[0]->titulo_id)->toBe($titulo)->and($p[0]->paga_em)->toBe('2031-06-15')
        ->and(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->count())->toBe(1);

    // As saídas do dinheiro que chegou não valem para o que já foi embora.
    $eu = $this->usuarioComPermissoes(['financeiro.contas_receber.baixar'], $this->seededTenant());
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $url = "/financeiro/cobranca/sem-destino/{$p[0]->id}";
    $this->actingAs($eu)->post("{$url}/devolver")->assertSessionHas('error');
    $this->actingAs($this->usuarioComPermissoes([], $this->seededTenant()))->post("{$url}/devolvido-pelo-banco", ['decisao' => 'cobrar_de_novo'])->assertForbidden();
    $this->actingAs($eu)->post("{$url}/devolvido-pelo-banco", ['decisao' => 'cobrar_de_novo'])->assertSessionHas('success');
    $this->actingAs($eu)->post("{$url}/devolvido-pelo-banco", ['decisao' => 'cobrar_de_novo'])->assertSessionHas('error');

    $novas = DB::table('fin_titulos')->where('business_id', $this->biz)->where('metadata->pagamento_sem_destino_id', $p[0]->id)->orderBy('id')->get();
    expect($novas->map(fn ($t) => [$t->tipo, $t->status, (float) $t->valor_aberto, (int) $t->cliente_id])->all())
        ->toBe([['pagar', 'quitado', 0.0, $this->contato], ['receber', 'aberto', 100.0, $this->contato]])
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $novas[0]->id)->value('valor_baixa'))->toBe(100.0)
        ->and(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado')
        ->and($pend()[0]->status)->toBe('resolvido')->and($pend()[0]->resolucao)->toBe('cobrar_de_novo');
    // Outro aviso depois da decisão não reabre.
    dnpAviso($this, $c, 'REFUNDED');
    expect($pend()[0]->status)->toBe('resolvido');
});

it('US-FIN-103 · UC-COB-23 · devolvido só com a saída, contestação vencida, e dinheiro que nem tinha destino', function () {
    $resolver = app(\Modules\Financeiro\Services\ResolverPagamentoSemDestino::class);
    $contas = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->count();
    $pend = fn (Cobranca $c) => DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $c->id)->first();

    [, $a] = dnpPagaNoAsaas($this);
    dnpAviso($this, $a, 'REFUNDED');
    $antes = $contas();
    expect(fn () => $resolver->dinheiroFicou($this->viz, (int) $pend($a)->id, $this->autor))->toThrow(\Modules\Financeiro\Services\PagamentoSemDestinoRecusado::class);
    expect($resolver->registrarDevolvidoPeloBanco($this->biz, (int) $pend($a)->id, false, null, $this->autor)['receber_titulo_id'])->toBeNull()
        ->and($contas())->toBe($antes + 1);

    [, $b] = dnpPagaNoAsaas($this);
    dnpAviso($this, $b, 'CHARGEBACK_DISPUTE');
    $antes = $contas();
    $resolver->dinheiroFicou($this->biz, (int) $pend($b)->id, $this->autor);
    expect($contas())->toBe($antes)->and($pend($b)->resolucao)->toBe('dinheiro_ficou');

    // Pago depois de cancelado, esperando destino: o banco levou o dinheiro de volta, e a pendência se fecha.
    $c = dnpCobranca($this, (int) $b->payment_gateway_credential_id, 'fin_titulo', dnpTitulo($this), ['status' => 'cancelada']);
    dnpPagar($this, $c, 10000);
    expect($pend($c)->status)->toBe('pendente');
    dnpAviso($this, $c->refresh(), 'REFUNDED');
    expect($pend($c)->status)->toBe('resolvido')->and($pend($c)->motivo)->toBe('cobranca_cancelada');
});

it('US-FIN-103 · Pix da mensalidade avisado pelo Inter: a fatura fica paga e o crédito entra na conta, no banco de verdade', function () {
    [$fatura] = dnpFatura($this);
    dnpCredencial($this, 'inter');
    DB::table('rb_invoices')->where('id', $fatura)->update(['gateway_ref' => 'txid-dnp']);
    $conta = DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->where('banco_codigo', '077')->whereNull('deleted_at')->value('account_id');
    $r = (new \Modules\RecurringBilling\Jobs\ProcessInterWebhookJob($this->biz, 'E2E-DNP', ['txid' => 'txid-dnp', 'valor' => '100.00', 'horario' => '2031-06-15T10:00:00-03:00']))->quitar();
    expect($r)->toBe('paga')->and(DB::table('rb_invoices')->where('id', $fatura)->value('status'))->toBe('paid')
        ->and((float) DB::table('account_transactions')->where('account_id', $conta)->where('note', 'like', '%E2E-DNP%')->sum('amount'))->toBe(100.0);
});

/** Boleto registrado no Inter por arquivo de uma mensalidade de 100,00. @return array{0: PaymentGatewayCredential, 1: int, 2: int, 3: Cobranca} */
function dnpMensalidadeComBoleto(object $t, string $controle, string $situacao = BoletoInterPorArquivo::REGISTRADO, string $status = 'emitida'): array
{
    $cred = dnpCredencial($t, 'inter_cnab');
    [$f, $titulo] = dnpFatura($t);

    return [$cred, $f, $titulo, dnpCobranca($t, (int) $cred->id, 'invoice', $f, ['gateway_external_id' => $controle, 'status' => $status,
        'payload_gateway' => json_encode(['arquivo_situacao' => $situacao])])];
}

/** "Recebi" na Visão Unificada: a conta inteira, em dinheiro. */
function dnpReceber(object $t, int $titulo): int
{
    $conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $t->biz)->orderByDesc('id')->value('id');

    return (int) DB::transaction(fn () => app(\Modules\Financeiro\Services\BaixaManual::class)->gravar(
        \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->lockForUpdate()->findOrFail($titulo), $conta, null, 'dinheiro', '2031-06-14', $t->autor)['baixa']->id);
}

it('US-FIN-103 · mensalidade recebida em dinheiro e boleto pago também: o segundo dinheiro vira uma pendência, e o primeiro fica como está', function (bool $boletoVivo) {
    [$cred, $f, $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPDOBRO1');
    dnpReceber($this, $titulo);
    if ($boletoVivo) { // recebida antes deste conserto: o boleto seguiu valendo
        DB::table('cobrancas')->where('id', $c->id)->update(['status' => 'emitida', 'payload_gateway' => json_encode(['arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO])]);
    }
    $vizinha = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->viz)->count();

    $up = dnpImportar($cred, dnpInter('DNPDOBRO1', 10000));
    dnpImportar($cred, dnpInter('DNPDOBRO1', 10000));

    $p = DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $c->id)->get();
    expect($p)->toHaveCount(1)
        ->and([$p[0]->motivo, $p[0]->status, (float) $p[0]->valor_pago, (int) $p[0]->business_id])
        ->toBe([$boletoVivo ? 'titulo_quitado' : 'cobranca_cancelada', 'pendente', 100.0, $this->biz])
        ->and($up->errosArray())->toBe([])
        // Dois caminhos: o que entrou no banco (100 + 100) é a baixa em dinheiro mais a pendência.
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa') + (float) $p[0]->valor_pago)->toBe(200.0)
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('paid')
        ->and(DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->viz)->count())->toBe($vizinha);
})->with(['boleto ainda valendo' => [true], 'boleto já cancelado aqui' => [false]]);

it('US-FIN-103 · pago uma vez só pelo boleto, o aviso repetido não vira pendência', function () {
    [$cred, , $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPUMAVEZ');
    dnpImportar($cred, dnpInter('DNPUMAVEZ', 10000));
    $evento = new \Modules\PaymentGateway\Events\CobrancaPaga((int) $c->id, $this->biz, 10000, new DateTimeImmutable('2031-06-15'), 'boleto', new DateTimeImmutable(), null, 'invoice', null);

    expect(app(\Modules\RecurringBilling\Listeners\MarcarFaturaPagaDaCobranca::class)->marcar($evento))->toBe('ja_paga')
        ->and(dnpPendencias((int) $c->id))->toBe([])
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa'))->toBe(100.0);
});

it('US-FIN-103 · recebida em dinheiro, o boleto da mensalidade cai: vai para o arquivo de baixa, ou nem chega a ser enviado', function (string $situacao, string $status, string $depois) {
    [, , $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPCAI', $situacao, $status);
    $outra = dnpCobranca($this, (int) $c->payment_gateway_credential_id, 'fin_titulo', dnpTitulo($this), ['payload_gateway' => json_encode(['arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO])]);

    dnpReceber($this, $titulo);

    expect($c->fresh()->status)->toBe('cancelada')
        ->and(BoletoInterPorArquivo::situacao($c->fresh()))->toBe($depois)
        ->and($outra->fresh()->status)->toBe('emitida');
})->with([
    'registrado no banco' => [BoletoInterPorArquivo::REGISTRADO, 'emitida', BoletoInterPorArquivo::BAIXA_A_ENVIAR],
    'esperando o envio' => [BoletoInterPorArquivo::A_ENVIAR, 'pending', BoletoInterPorArquivo::NAO_ENVIAR],
]);

it('US-FIN-103 · o boleto que já foi no arquivo cai quando o banco o registra; com a baixa estornada, segue valendo', function (bool $estorna) {
    [, $f, $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPTRANSITO', BoletoInterPorArquivo::NO_ARQUIVO);
    $baixa = dnpReceber($this, $titulo);
    expect($c->fresh()->status)->toBe('emitida');
    if ($estorna) {
        DB::transaction(fn () => app(\Modules\Financeiro\Services\BaixaManual::class)->estornar($this->biz, $baixa, $this->autor, 'engano'));
    }

    $c->fresh()->update(['status' => 'emitida', 'payload_gateway' => ['arquivo_situacao' => BoletoInterPorArquivo::REGISTRADO]]);
    event(new \Modules\PaymentGateway\Events\CobrancaEmitida((int) $c->id, $this->biz, 'boleto', 10000, new DateTimeImmutable('2031-06-15'), new DateTimeImmutable(), 'invoice', $f));

    expect($c->fresh()->status)->toBe($estorna ? 'emitida' : 'cancelada');
})->with(['recebida' => [false], 'recebimento desfeito' => [true]]);

it('US-FIN-103 · mensalidade: a baixa falha por um instante, nada fica pela metade, ninguém é lembrado, e ler de novo completa', function (string $modelo, string $momento) {
    [$cred, $f, $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPFALHA');
    DB::table('fin_titulos')->where('id', $titulo)->update(['vencimento' => '2031-06-10']);
    $falhar = true;
    $modelo::{$momento}(function () use (&$falhar): void {
        throw_if($falhar, new RuntimeException('Falha simulada na mensalidade'));
    });

    $up = dnpImportar($cred, dnpInter('DNPFALHA', 10000));
    dnpRegua($this, '2031-06-15');
    expect($c->fresh()->status)->toBe('emitida')
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('open')
        ->and((float) DB::table('fin_titulos')->where('id', $titulo)->value('valor_aberto'))->toBe(100.0)
        ->and($up->errosArray()[0] ?? '')->toContain('pagamento não aplicado')->toContain('Falha simulada na mensalidade')
        ->and(dnpLembretes($titulo, 'enviado'))->toBe(0);

    $falhar = false;
    dnpImportar($cred, dnpInter('DNPFALHA', 10000));
    dnpImportar($cred, dnpInter('DNPFALHA', 10000));
    dnpRegua($this, '2031-06-15');
    expect($c->fresh()->status)->toBe('paga')
        ->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('paid')
        ->and(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa'))->toBe(100.0)
        ->and(dnpPendencias((int) $c->id))->toBe([])
        ->and(dnpLembretes($titulo, 'enviado'))->toBe(0);
})->with([
    'ao marcar a fatura' => [\Modules\RecurringBilling\Models\Invoice::class, 'updating'],
    'ao gravar a baixa' => [TituloBaixa::class, 'creating'],
]);

it('US-FIN-103 · o mesmo boleto pago de novo, em outro dia, aparece nos avisos do arquivo', function () {
    [$cred, , $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPOUTRODIA');
    dnpImportar($cred, dnpInter('DNPOUTRODIA', 10000));
    DB::table('cobrancas')->where('id', $c->id)->update(['paga_em' => '2031-06-12']);

    $up = dnpImportar($cred, dnpInter('DNPOUTRODIA', 10000));
    expect($up->errosArray())->toHaveCount(1)->and($up->errosArray()[0])->toContain('outro pagamento')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa'))->toBe(100.0);
});

it('US-FIN-103 · a conferência do dinheiro acusa a mensalidade paga no banco que não baixou nem virou pendência', function () {
    [, , , $c] = dnpMensalidadeComBoleto($this, 'DNPCONFERE');
    $acusa = fn (int $biz) => collect(app(\Modules\Financeiro\Services\ConferenciaDoDinheiro::class)->divergencias($biz, null, 500)['cobranca_paga_sem_baixa']['exemplos'] ?? [])->pluck('id')->contains((int) $c->id);
    expect($acusa($this->biz))->toBeFalse();

    DB::table('cobrancas')->where('id', $c->id)->update(['status' => 'paga', 'valor_pago_centavos' => 10000, 'paga_em' => '2031-06-15']);
    expect($acusa($this->biz))->toBeTrue()->and($acusa($this->viz))->toBeFalse();

    DB::table('fin_pagamentos_sem_destino')->insert(['business_id' => $this->biz, 'cobranca_id' => $c->id, 'motivo' => 'titulo_quitado', 'valor_pago' => 100,
        'paga_em' => '2031-06-15', 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    expect($acusa($this->biz))->toBeFalse();
});

it('US-FIN-103 · boleto lido com a baixa automática desligada e recebido à mão depois: é o mesmo dinheiro, não um segundo', function () {
    [$cred, $f, $titulo, $c] = dnpMensalidadeComBoleto($this, 'DNPDESLIGADA');
    $divergencias = fn () => collect(app(\Modules\Financeiro\Services\ConferenciaDoDinheiro::class)->divergencias($this->biz, null, 500)['cobranca_paga_sem_baixa']['exemplos'] ?? [])->pluck('id')->contains((int) $c->id);
    config(['recurringbilling.marcar_fatura_paga_por_cobranca' => false]);
    dnpImportar($cred, dnpInter('DNPDESLIGADA', 10000));
    expect($c->fresh()->status)->toBe('paga')->and(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('open')->and($divergencias())->toBeTrue();

    dnpReceber($this, $titulo);
    config(['recurringbilling.marcar_fatura_paga_por_cobranca' => true]);
    dnpImportar($cred, dnpInter('DNPDESLIGADA', 10000));

    expect(DB::table('rb_invoices')->where('id', $f)->value('status'))->toBe('paid')
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->sum('valor_baixa'))->toBe(100.0)
        ->and(dnpPendencias((int) $c->id))->toBe([])
        ->and($divergencias())->toBeFalse();
});

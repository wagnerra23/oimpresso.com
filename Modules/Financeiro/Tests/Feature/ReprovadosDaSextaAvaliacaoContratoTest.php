<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';
require_once __DIR__.'/../Support/asaas.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\NegativarNoAsaasJob;
use Modules\Financeiro\Services\ResolverPagamentoSemDestino;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\DividaJaCobradaException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-108 — o que a sexta avaliação reprovou, de 25/12/2026. Empresa 98, fictícia; a vizinha é a 99. Banco simulado.
 *
 * @covers-us US-FIN-108
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());

/** Conta de um cliente com o cartão já ligado. @return array{0: int, 1: Closure(int, ?int=): mixed} a conta e o pedido em N vezes */
function rsCartao(object $t, float $valor = 90): array
{
    rfLigar($t, 'cartao_parcelado');
    isset($t->asaas) || rqAsaas($t);
    $titulo = rfTitulo($t, 'receber', $valor, ['cliente_id' => $t->novoContato('customer')]);

    return [$titulo, fn (int $vezes) => rfFazer($t, 'cobrar-no-cartao', ['titulo' => $titulo, 'parcelas' => $vezes, 'conta' => $t->conta])->assertSessionHas('success')];
}

/** As cobranças que o cliente ainda pode pagar no Asaas: uma por página, com a quantidade de parcelas. */
function rsVivas(object $t): array
{
    return collect($t->asaas->pagamentos)->filter(fn ($p) => empty($p['deleted']) && $p['status'] !== 'REFUNDED')->groupBy(fn ($p) => $p['installment'] ?? $p['id'])->map->count()->values()->all();
}

function rsAprova(object $t): array
{
    foreach ($t->asaas->pagamentos as $id => $p) {
        if (empty($p['deleted'])) {
            $t->asaas->pagamentos[$id] = ['status' => 'CONFIRMED', 'confirmedDate' => '2031-04-15'] + $p;
        }
    }

    return array_keys(array_filter($t->asaas->pagamentos, fn ($p) => empty($p['deleted'])));
}

function rsPendencia(object $t): ?object
{
    return DB::table('fin_pagamentos_sem_destino')->where('business_id', $t->biz)->orderByDesc('id')->first(['id', 'status', 'motivo', 'valor_pago']);
}

it('US-FIN-108 · M26 · cada parcela devolvida abre a pendência no valor dela, em qualquer ordem, e as outras seguem recebidas', function () {
    [$t, $pedir] = rsCartao($this);
    $pedir(3);
    [$p1, $p2, $p3] = rsAprova($this);
    rqAvisoDoAsaas($this, $p1);
    expect(rfT($t)->status)->toBe('quitado');
    $devolver = function (string $p, string $como = 'REFUNDED'): void {
        $this->asaas->pagamentos[$p]['status'] = $como;
        rqAvisoDoAsaas($this, $p, 'PAYMENT_REFUNDED');
    };

    $devolver($p2);
    expect((float) rsPendencia($this)->valor_pago)->toBe(30.0)->and(rsPendencia($this)->motivo)->toBe('devolvido_pelo_banco');
    rqAvisoDoAsaas($this, $p2, 'PAYMENT_REFUNDED'); // repetido
    rqAvisoDoAsaas($this, $p3); // o aviso de outra, ainda boa, não muda nada
    expect((float) rsPendencia($this)->valor_pago)->toBe(30.0);
    $devolver($p3, 'CHARGEBACK_REQUESTED'); // antes de alguém decidir: a mesma pendência, com a soma
    expect((float) rsPendencia($this)->valor_pago)->toBe(60.0);

    $r = app(ResolverPagamentoSemDestino::class)->registrarDevolvidoPeloBanco($this->biz, (int) rsPendencia($this)->id, true, $this->conta, $this->eu->id);
    expect($r['valor'])->toEqual(60.0)->and(rsPendencia($this)->status)->toBe('resolvido');
    $this->asaas->pagamentos[$p3]['status'] = 'REFUNDED'; // a contestação virou estorno: é o mesmo dinheiro
    rqAvisoDoAsaas($this, $p3, 'PAYMENT_REFUNDED');
    expect(rsPendencia($this)->status)->toBe('resolvido');
    $devolver($p1); // a última, depois de decidido: abre de novo, só com ela
    expect(rsPendencia($this)->status)->toBe('pendente')->and((float) rsPendencia($this)->valor_pago)->toBe(30.0);
    app(ResolverPagamentoSemDestino::class)->registrarDevolvidoPeloBanco($this->biz, (int) rsPendencia($this)->id, false, $this->conta, $this->eu->id);
    $saiu = DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('metadata->source', 'pagamento_sem_destino')->sum('valor_total');
    expect((float) $saiu)->toBe(90.0)->and(Cobranca::query()->where('origem_id', $t)->where('origem_type', 'fin_titulo')->sole()->status)->toBe('paga');
});

it('US-FIN-108 · M26 · duas parcelas iguais devolvidas e decididas uma a uma saem as duas; e a devolvida em parte conta só a parte', function () {
    [, $pedir] = rsCartao($this);
    $pedir(3);
    [$p1, $p2, $p3] = rsAprova($this);
    rqAvisoDoAsaas($this, $p1);
    foreach ([$p2, $p3] as $p) {
        $this->asaas->pagamentos[$p]['status'] = 'REFUNDED';
        rqAvisoDoAsaas($this, $p, 'PAYMENT_REFUNDED');
        expect(app(ResolverPagamentoSemDestino::class)->registrarDevolvidoPeloBanco($this->biz, (int) rsPendencia($this)->id, false, $this->conta, $this->eu->id)['valor'])->toEqual(30.0);
    }
    $this->asaas->pagamentos[$p1]['refunds'] = [['status' => 'DONE', 'value' => 12.5], ['status' => 'PENDING', 'value' => 5]];
    rqAvisoDoAsaas($this, $p1, 'PAYMENT_PARTIALLY_REFUNDED');
    expect((float) rsPendencia($this)->valor_pago)->toBe(12.5);
});

it('US-FIN-108 · M26 · aprovada e já com uma parcela devolvida quando o primeiro aviso é lido: recebe 90 e avisa os 30', function () {
    [$t, $pedir] = rsCartao($this);
    $pedir(3);
    [$p1] = rsAprova($this);
    $this->asaas->pagamentos[$p1]['status'] = 'REFUNDED';
    rqAvisoDoAsaas($this, $p1, 'PAYMENT_REFUNDED');
    expect(rfT($t)->status)->toBe('quitado')->and((float) rsPendencia($this)->valor_pago)->toBe(30.0);
});

it('US-FIN-108 · M26 · sem resposta em 2 vezes e pedida de novo em 3: fica uma página só no Asaas, a de 3', function () {
    [$t, $pedir] = rsCartao($this);
    $this->asaas->some = true;
    $pedir(2);
    $this->asaas->some = false;
    $pedir(3);
    $c = Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->sole();
    expect(rsVivas($this))->toBe([3])->and($c->status)->toBe('emitida')->and($c->payload_gateway['parcelas'])->toBe(3);

    // Já aprovada pelo cliente, a de antes não se troca: é ela que vale, e a pessoa fica sabendo.
    [$t2, $pedir2] = rsCartao($this, 60);
    $this->asaas->some = true;
    $pedir2(2);
    $this->asaas->some = false;
    rsAprova($this);
    $pedir2(3);
    $c2 = Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t2)->sole();
    expect(rqComentario($t2))->toContain('já tinha uma cobrança')->toContain('2x')->and([$c2->payload_gateway['parcelas'], $c2->valor_centavos])->toBe([2, 6000]);
});

it('US-FIN-108 · M26 · com o cartão sem resposta, boleto da mesma conta não sai: a página que existe é achada', function () {
    [$t, $pedir] = rsCartao($this);
    $cred = PaymentGatewayCredential::query()->where('business_id', $this->biz)->where('gateway_key', 'asaas')->sole();
    $boleto = fn (string $chave, int $t) => app(PaymentGatewayService::class)->comCredencial($cred)->emitirBoleto(new EmitirCobrancaInput(businessId: $this->biz, contactId: 0, valorCentavos: 9000,
        vencimento: new DateTimeImmutable('2031-04-30'), descricao: 'RS', idempotencyKey: $chave, origemType: 'fin_titulo', origemId: $t, meta: ['payer_name' => 'RS', 'payer_cpf_cnpj' => '52998224725'])); // pii-allowlist — fictício
    $this->asaas->some = true;
    $pedir(2);
    $this->asaas->some = 'tudo'; // nem dá para perguntar: na dúvida, nada sai
    expect(fn () => $boleto('rs-0', $t))->toThrow(Modules\PaymentGateway\Exceptions\GatewayUnavailableException::class);
    $this->asaas->some = false;
    expect(fn () => $boleto('rs-1', $t))->toThrow(DividaJaCobradaException::class);
    $c = Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->where('tipo', 'card')->sole();
    expect(rsVivas($this))->toBe([2])->and([$c->status, $c->valor_centavos])->toBe(['emitida', 9000])->and($c->boleto_pdf_url)->toStartWith('https://');

    // Recusado de verdade não prende nada: o boleto sai.
    [$t, $pedir] = rsCartao($this, 90);
    $this->asaas->recusa = 'CPF inválido.';
    $pedir(2);
    $this->asaas->recusa = null;
    expect($boleto('rs-2', $t)->gatewayExternalId)->toStartWith('pay_');
});

it('US-FIN-108 · M26 · sem resposta e o cliente paga assim mesmo: o aviso acha a cobrança e a conta é recebida', function (int $vezes) {
    [$t, $pedir] = rsCartao($this);
    $this->asaas->some = true;
    $pedir($vezes);
    $this->asaas->some = false;
    foreach (rsAprova($this) as $p) {
        rqAvisoDoAsaas($this, $p);
    }
    expect(rfT($t))->status->toBe('quitado')->aberto->toBe(0.0)->and(DB::table('fin_titulo_baixas')->where('titulo_id', $t)->count())->toBe(1);
})->with([1, 2]);

it('US-FIN-108 · M26 · aviso com a nossa referência, mas que o Asaas não confirma, não muda nada', function () {
    [$t, $pedir] = rsCartao($this);
    $this->asaas->some = true;
    $pedir(1);
    $this->asaas->some = false;
    $id = array_key_first($this->asaas->pagamentos);
    $this->asaas->pagamentos[$id]['deleted'] = true;
    rqAvisoDoAsaas($this, $id);
    expect(rfT($t)->status)->toBe('aberto')->and(Cobranca::query()->where('origem_id', $t)->where('origem_type', 'fin_titulo')->sole()->status)->toBe('erro');
});

it('US-FIN-108 · M26 · dois pedidos no mesmo instante: o segundo vê o primeiro e não cria outra', function () {
    [$t, $pedir] = rsCartao($this);
    $cred = PaymentGatewayCredential::query()->where('business_id', $this->biz)->where('gateway_key', 'asaas')->sole();
    // A outra pessoa já gravou o pedido dela e ainda espera o Asaas.
    $outra = Cobranca::query()->create(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'tipo' => 'card', 'status' => 'pending', 'valor_centavos' => 9000, 'vencimento' => '2031-04-30', 'descricao' => 'RS',
        'idempotency_key' => "fintitulo-{$t}-cartao", 'origem_type' => 'fin_titulo', 'origem_id' => $t]);
    app()->call([new Modules\Financeiro\Jobs\CobrarNoCartaoJob($this->biz, $t, $this->eu->id, $this->conta, 3), 'handle']);
    expect($this->asaas->pagamentos)->toBe([]);
    // Morreu no meio: passados os minutos do pedido, a conta volta à lista e pedir de novo funciona.
    $this->travel(6)->minutes();
    $pedir(3);
    expect(rsVivas($this))->toBe([3])->and($outra->refresh()->status)->toBe('emitida');
});

/** Conta vencida, aprovada para negativar, com boleto no Asaas. */
function rsDevedor(object $t, string $situacao = 'aprovada'): int
{
    $cliente = $t->novoContato('customer');
    DB::table('contacts')->where('id', $cliente)->update(['cpf_cnpj' => '52998224725', 'mobile' => '48999990000', 'zip_code' => '88700000', 'address_line_1' => 'Rua Um', 'numero' => '10', 'neighborhood' => 'Centro']); // pii-allowlist — fictício
    $cred = (int) PaymentGatewayCredential::query()->where('business_id', $t->biz)->where('gateway_key', 'asaas')->value('id');
    $titulo = rfTitulo($t, 'receber', 50, ['cliente_id' => $cliente, 'vencimento' => '2031-03-01']);
    $c = DB::table('cobrancas')->insertGetId(['business_id' => $t->biz, 'payment_gateway_credential_id' => $cred, 'tipo' => 'boleto', 'status' => 'vencida', 'valor_centavos' => 5000, 'vencimento' => '2031-03-01', 'descricao' => 'RS',
        'idempotency_key' => uniqid('rs-'), 'origem_type' => 'fin_titulo', 'origem_id' => $titulo, 'gateway_external_id' => 'pay_'.$titulo, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_protestos')->insert(['business_id' => $t->biz, 'titulo_id' => $titulo, 'situacao' => $situacao, 'separada_por' => $t->eu->id, 'negativar_em' => '2031-04-01', 'cobranca_id' => $c, 'created_at' => now(), 'updated_at' => now()]);

    return $titulo;
}

function rsSituacao(int $titulo): string
{
    return (string) DB::table('fin_protestos')->where('titulo_id', $titulo)->value('situacao');
}

it('US-FIN-108 · M28 · sem resposta, mas registrada: paga por fora, a retirada sai sozinha; se falhar, dá para retirar à mão', function () {
    rqAsaas($this);
    rfLigar($this, 'negativacao');
    $outra = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar'], $this->seededTenant());
    $pedir = function (int $t) use ($outra): void {
        $this->asaas->some = true;
        rfFazer($this, 'negativar', ['acao' => 'pedir', 'titulos' => [$t]], $outra)->assertSessionHas('success');
        $this->asaas->some = false;
        expect(rsSituacao($t))->toBe('sem_resposta')->and(end($this->asaas->negativas)['status'])->toBe('PENDING');
    };
    $pedir($a = rsDevedor($this));
    $this->como()->baixarTitulo($a, ['valor_baixa' => 50])->assertSessionHasNoErrors();
    expect(rsSituacao($a))->toBe('retirada')->and(end($this->asaas->negativas)['status'])->toBe('CANCELLED');

    $pedir($b = rsDevedor($this));
    $this->asaas->some = 'tudo';
    $this->como()->baixarTitulo($b, ['valor_baixa' => 50])->assertSessionHasNoErrors();
    expect(rsSituacao($b))->toBe('sem_resposta')->and(rfT($b)->status)->toBe('quitado');
    $this->asaas->some = false;
    rfFazer($this, 'negativar', ['acao' => 'retirar', 'titulos' => [$b]], $outra)->assertSessionHas('success');
    expect(rsSituacao($b))->toBe('retirada')->and(end($this->asaas->negativas)['status'])->toBe('CANCELLED');

    // Nem chegou lá: não há o que retirar, e a conta sai da lista.
    $c = rsDevedor($this, 'sem_resposta');
    $this->como()->baixarTitulo($c, ['valor_baixa' => 50])->assertSessionHasNoErrors();
    expect(rsSituacao($c))->toBe('retirada')->and(rqComentario($c))->toContain('Nada a retirar');
});

it('US-FIN-108 · M28 · paga enquanto o pedido fica sem resposta, ou com a função já desligada: a retirada sai do mesmo jeito', function () {
    rqAsaas($this);
    rfLigar($this, 'negativacao');
    $a = rsDevedor($this, 'pedindo');
    $this->asaas->negativas['dun_a'] = ['id' => 'dun_a', 'status' => 'PENDING', 'pedido' => ['payment' => 'pay_'.$a]];
    $b = rsDevedor($this, 'pedindo');
    app()->call([$job = new NegativarNoAsaasJob($this->biz, $b, 'pedir', $this->eu->id), 'handle']);
    expect(rsSituacao($b))->toBe('negativada');
    app(Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($this->biz, 'negativacao', false);
    $this->como()->baixarTitulo($b, ['valor_baixa' => 50])->assertSessionHasNoErrors();
    expect(rsSituacao($b))->toBe('retirada');

    (new NegativarNoAsaasJob($this->biz, $a, 'pedir', $this->eu->id))->failed(null); // o trabalho morreu no meio
    expect(rsSituacao($a))->toBe('sem_resposta');
    $this->como()->baixarTitulo($a, ['valor_baixa' => 50])->assertSessionHasNoErrors();
    expect(rsSituacao($a))->toBe('retirada')->and($this->asaas->negativas['dun_a']['status'])->toBe('CANCELLED');
});

it('US-FIN-108 · M28 · conta prorrogada não é negativada: a aprovada sai da lista, a da fila não vai, e a já negativada é retirada', function () {
    rqAsaas($this);
    rfLigar($this, 'negativacao', 'protesto');
    $outra = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar'], $this->seededTenant());
    $prorrogar = fn (int $t) => Modules\Financeiro\Models\Titulo::query()->findOrFail($t)->update(['vencimento' => '2031-06-30']);

    $prorrogar($a = rsDevedor($this));
    expect(rsSituacao($a))->toBe('retirada')->and(rqComentario($a))->toContain('prorrogada');
    rfPrevia($this, 'negativar', ['acao' => 'pedir', 'titulos' => [$a]], $outra)->assertStatus(422);

    // Mudada por fora das telas, a data vale do mesmo jeito.
    $b = rsDevedor($this);
    DB::table('fin_titulos')->where('id', $b)->update(['vencimento' => '2031-06-30']);
    expect(rfPrevia($this, 'negativar', ['acao' => 'pedir', 'titulos' => [$b]], $outra)->assertStatus(422)->json('message'))->toContain('30/06/2031');
    $c = rsDevedor($this, 'pedindo');
    DB::table('fin_titulos')->where('id', $c)->update(['vencimento' => '2031-06-30']);
    app()->call([new NegativarNoAsaasJob($this->biz, $c, 'pedir', $this->eu->id), 'handle']);
    expect(rsSituacao($c))->toBe('retirada')->and($this->asaas->negativas)->toBe([]);

    $d = rsDevedor($this, 'pedindo');
    app()->call([new NegativarNoAsaasJob($this->biz, $d, 'pedir', $this->eu->id), 'handle']);
    $prorrogar($d);
    expect(rsSituacao($d))->toBe('retirada')->and(end($this->asaas->negativas)['status'])->toBe('CANCELLED');
});

it('US-FIN-108 · M28 · aprovar em Protesto pede a permissão de aprovar, e prazo que não é número é recusado', function () {
    rfLigar($this, 'protesto');
    $t = rfTitulo($this, 'receber', 50, ['vencimento' => '2031-03-01']);
    rfFazer($this, 'protesto', ['acao' => 'separar', 'dias' => 30, 'titulos' => [$t]])->assertSessionHas('success');
    $so = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.baixar'], $this->seededTenant());
    $aprova = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar'], $this->seededTenant());
    rfPrevia($this, 'protesto', ['acao' => 'aprovar', 'titulos' => [$t]], $so)->assertStatus(422);
    rfPrevia($this, 'protesto', ['acao' => 'aprovar', 'prazo' => 'dez', 'titulos' => [$t]], $aprova)->assertStatus(422);
    rfPrevia($this, 'protesto', ['acao' => 'aprovar', 'prazo' => '10', 'titulos' => [$t]], $aprova)->assertOk();
});

it('US-FIN-108 · G06 · medir 600, pagar 500, excluir o resto e desfazer os 500: o contrato de 1.000 continua em 1.000', function () {
    rfLigar($this, 'contratos', 'estornar_na_tela');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RS', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 0, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RS')->value('id');
    $dados = fn (float $v) => ['contrato' => $c, 'valor' => $v, 'vencimento' => '2031-05-10'];
    rfFazer($this, 'medicao', $dados(600))->assertSessionHas('success');
    $t = (int) DB::table('fin_medicoes')->where('contrato_id', $c)->value('titulo_id');
    $this->baixarTitulo($t, ['valor_baixa' => 500, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pago = (int) DB::table('fin_titulos')->where('titulo_pai_id', $t)->where('status', 'quitado')->value('id');
    $bulk = fn (int $id) => $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$id]])->assertSessionHas('success');
    $bulk($t);
    $this->como()->post("/financeiro/unificado/{$pago}/estornar", ['motivo' => 'conta errada'])->assertSessionHasNoErrors();
    expect(rfT($pago)->status)->toBe('aberto');

    rfPrevia($this, 'medicao', $dados(1000))->assertStatus(422);
    rfPrevia($this, 'medicao', $dados(500.01))->assertStatus(422);
    // Excluído também o pedaço, ele libera o valor; medido de novo, não volta mais.
    $bulk($pago);
    rfFazer($this, 'medicao', $dados(1000))->assertSessionHas('success');
    expect(fn () => Modules\Financeiro\Models\Titulo::query()->findOrFail($pago)->update(['status' => 'aberto']))->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => Modules\Financeiro\Models\Titulo::query()->findOrFail($t)->update(['status' => 'aberto']))->toThrow(Illuminate\Validation\ValidationException::class);
    expect((float) DB::table('fin_titulos')->where('cliente_id', $f)->where('status', '!=', 'cancelado')->sum('valor_total'))->toBe(1000.0);
});

it('US-FIN-108 · G06 · o valor do pedaço de uma medição não se muda à mão', function () {
    rfLigar($this, 'contratos', 'estornar_na_tela');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RV', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 0, 'fim' => '2031-12-31'])->assertSessionHas('success');
    rfFazer($this, 'medicao', ['contrato' => (int) DB::table('fin_contratos')->where('numero', 'CT-RV')->value('id'), 'valor' => 600, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    $t = (int) DB::table('fin_titulos')->where('cliente_id', $f)->value('id');
    $this->baixarTitulo($t, ['valor_baixa' => 500, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pago = (int) DB::table('fin_titulos')->where('titulo_pai_id', $t)->value('id');
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$t]]);
    $this->como()->post("/financeiro/unificado/{$pago}/estornar", ['motivo' => 'x'])->assertSessionHasNoErrors();
    expect(fn () => Modules\Financeiro\Models\Titulo::query()->findOrFail($pago)->update(['valor_total' => 900, 'valor_aberto' => 900]))->toThrow(Illuminate\Validation\ValidationException::class);
    // Pagar o pedaço em partes continua valendo.
    $this->baixarTitulo($pago, ['valor_baixa' => 200, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    expect(rfT($pago)->aberto)->toBe(300.0);
});

it('US-FIN-108 · G24 · no app, os pedidos recentes da pessoa são só os das lojas de quem olha', function () {
    $daqui = (int) $this->transacao('sell', 100)->id;
    $outra = (int) DB::table('business_locations')->insertGetId(['business_id' => $this->biz, 'location_id' => 'RS2', 'name' => 'Loja RS', 'country' => 'Brasil', 'state' => 'SC', 'city' => 'X', 'zip_code' => '88000000',
        'invoice_scheme_id' => (int) DB::table('business_locations')->where('id', $this->local)->value('invoice_scheme_id'), 'invoice_layout_id' => (int) DB::table('business_locations')->where('id', $this->local)->value('invoice_layout_id'), 'created_at' => now(), 'updated_at' => now()]);
    $dela = (int) $this->transacao('sell', 7777.77, ['location_id' => $outra])->id;
    Spatie\Permission\Models\Permission::findOrCreate("location.{$this->local}", 'web');
    $so = $this->usuarioComPermissoes(['customer.view', 'financeiro.dashboard.view'], $this->seededTenant());
    $so->givePermissionTo("location.{$this->local}");
    $recentes = function () use ($so): array {
        Tests\Support\TokenPassport::chaves(); // sem as chaves, o resultado dependia de outro teste ter rodado antes
        Laravel\Passport\Passport::actingAs($so, [], 'api');

        return collect($this->getJson("/api/app/pessoas/{$this->contato}")->assertOk()->json('pedidos_recentes'))->pluck('id')->sort()->values()->all();
    };
    expect($recentes())->toBe([$daqui, $dela]); // desligada, segue como sempre
    rfLigar($this, 'por_loja');
    expect($recentes())->toBe([$daqui]);
});

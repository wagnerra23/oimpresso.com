<?php

// @covers-us US-FIN-087

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as PedidoHttp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Repositories\CobrancaQuery;
use Modules\PaymentGateway\Tests\Support\CobrancaFicticia;

/**
 * UC-COB-32..36 (resources/js/Pages/Financeiro/Cobranca/Index.casos.md) — o boleto do C6 no detalhe da Cobrança:
 * 2ª via, consultar, cancelar, conferência automática e conta certa.
 *
 * O banco é falso e responde no formato medido no sandbox do C6 em 29 e 30/12/2026: situação na consulta
 * unitária, pagamentos só na listagem, cancelamento 204 e 422 quando recusa.
 *
 * VALOR (regra mestre), dois caminhos: conta de 100,00 paga com juros por 103,50. (a) a cobrança grava 10.350
 * centavos; (b) a soma das baixas do título (principal + juros) dá os mesmos 103,50.
 *
 * Empresas 98 e 99, fictícias (ADR 0358).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer schema MySQL (ADR 0358).');
    }
    $this->f = new CobrancaFicticia($this);
    $this->banco = (object) ['situacao' => 'CREATED', 'pagamentos' => [], 'consulta' => 200, 'cancelamento' => 204, 'pdf' => '%PDF-1.4 boleto do C6'];
    $this->pedidos = new ArrayObject();
    Http::fake(function (PedidoHttp $r) {
        $url = $r->url();
        if (str_contains($url, '/v1/auth/')) {
            return Http::response(['access_token' => 'tk', 'expires_in' => 600], 200);
        }
        if (str_ends_with($url, '/cancel')) {
            $this->pedidos[] = 'cancelar';
            if ($r->body() !== '') {
                return Http::response(['detail' => 'No request body is expected but one was found.'], 400);
            }

            return Http::response($this->banco->cancelamento === 204 ? null : ['message' => 'Título com pendência(s)'], $this->banco->cancelamento);
        }
        if (str_ends_with($url, '/pdf')) {
            $this->pedidos[] = 'pdf';

            return Http::response($this->banco->pdf, $this->banco->consulta, ['Content-Type' => 'application/pdf']);
        }
        if (str_contains($url, '/v2/bank_slips?')) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

            return Http::response(['content' => [['external_reference_id' => $q['external_reference_id'], 'payments' => $this->banco->pagamentos]]], 200);
        }
        $this->pedidos[] = 'consultar';

        return Http::response(['external_reference_id' => basename($url), 'status' => $this->banco->situacao, 'amount' => 100.0, 'due_date' => '2031-06-10'], $this->banco->consulta);
    });

    $this->cred = $this->f->credencial('c6');
    $this->conta = $this->f->titulo('100.00');
    $this->boleto = $this->f->cobranca($this->cred, 'fin_titulo', $this->conta, 10000, ['nosso_numero' => '10669074', 'gateway_external_id' => 'REFC6A']);
    $this->pagoComJuros = function (): void {
        $this->banco->situacao = 'PAID';
        $this->banco->pagamentos = [['amount' => '103.50', 'payment_date' => '2031-06-14', 'payment_type' => 'BANK_SLIP']];
    };
    $this->quemCancela = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.cobranca.cancelar'], $this->seededTenant());
    $this->pedir = fn (string $acao, array $corpo = [], $quem = null, ?int $id = null) => $this->actingAs($quem ?? $this->f->pessoa)
        ->withSession($this->f->sessao())->postJson('/financeiro/cobranca/'.($id ?? $this->boleto->id)."/{$acao}-no-banco", $corpo);
    $this->segundaVia = fn (Cobranca $c) => $this->actingAs($this->f->pessoa)->withSession($this->f->sessao())->get("/financeiro/cobranca/{$c->id}/boleto");
    $this->linha = fn (Cobranca $c, array $filtros = []) => collect(app(CobrancaQuery::class)->listar($this->f->biz, $filtros, CarbonImmutable::parse('2031-06-15')))->firstWhere('id', $c->id);
    $this->daVizinha = fn (): Cobranca => $this->f->cobranca($this->f->credencial('c6', $this->f->vizinha), null, null, 10000,
        ['business_id' => $this->f->vizinha, 'contact_id' => null, 'gateway_external_id' => 'REFC6V']);
});

it('UC-COB-32 a 2ª via do C6 é pedida ao banco na hora e abre como PDF', function () {
    expect(($this->linha)($this->boleto)['tem_boleto_pdf'])->toBeTrue();

    $r = ($this->segundaVia)($this->boleto)->assertOk();

    expect($r->headers->get('content-type'))->toContain('application/pdf')
        ->and($r->getContent())->toBe('%PDF-1.4 boleto do C6')
        ->and((string) $r->headers->get('content-disposition'))->toContain('boleto-10669074.pdf');
});

it('UC-COB-32 boleto cancelado não tem 2ª via, e o banco não é chamado', function () {
    $this->boleto->update(['status' => 'cancelada']);

    expect(($this->linha)($this->boleto)['tem_boleto_pdf'])->toBeFalse();
    ($this->segundaVia)($this->boleto)->assertNotFound();
    expect($this->pedidos->getArrayCopy())->toBe([]);
});

it('UC-COB-32 banco fora do ar ou sem PDF: a aba diz para tentar de novo, sem página de manutenção', function (int $http, string $corpo) {
    $this->banco->consulta = $http;
    $this->banco->pdf = $corpo;

    ($this->segundaVia)($this->boleto)->assertStatus(502)->assertSee('O banco não entregou o PDF agora');
})->with(['fora do ar' => [503, ''], 'respondeu outra coisa' => [200, '{"message":"x"}']]);

it('UC-COB-33 [V0] com a chave desligada, consultar diz que foi pago e não baixa nada', function () {
    ($this->pagoComJuros)();

    ($this->pedir)('consultar')->assertOk()->assertJsonPath('resultado', 'paga_sem_baixa')->assertJsonPath('mudou', false);

    expect($this->boleto->fresh()->status)->toBe('emitida')
        ->and($this->f->conta($this->conta)->status)->toBe('aberto')
        ->and($this->f->recebido([$this->conta]))->toBe(0.0);
});

it('UC-COB-33 [V0] com a chave ligada, consultar baixa uma vez, com o valor e a data do banco', function () {
    config(['fiscal.c6_conferir_boletos' => true]);
    ($this->pagoComJuros)();

    ($this->pedir)('consultar')->assertOk()->assertJsonPath('resultado', 'paga')->assertJsonPath('mudou', true);
    ($this->pedir)('consultar')->assertStatus(422); // já saiu do aberto

    $c = $this->boleto->fresh();
    expect($c->status)->toBe('paga')
        ->and((int) $c->valor_pago_centavos)->toBe(10350)
        ->and($c->paga_em->format('Y-m-d'))->toBe('2031-06-14')
        ->and($this->f->conta($this->conta)->status)->toBe('quitado')
        ->and($this->f->recebido([$this->conta]))->toBe(103.5)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $this->conta)->count())->toBe(1);
});

it('UC-COB-33 [V0] pago no banco sem o valor: nada é baixado, e a tela avisa', function () {
    $this->banco->situacao = 'PAID';

    ($this->pedir)('consultar')->assertOk()->assertJsonPath('resultado', 'sem_valor')->assertJsonPath('mudou', false);

    expect($this->boleto->fresh()->status)->toBe('emitida')
        ->and($this->f->conta($this->conta)->status)->toBe('aberto')
        ->and($this->f->recebido([$this->conta]))->toBe(0.0);
});

it('UC-COB-33 em aberto não muda nada; cancelado no banco fica cancelado aqui e a conta segue aberta', function () {
    ($this->pedir)('consultar')->assertOk()->assertJsonPath('resultado', 'aberta')->assertJsonPath('mudou', false);
    expect($this->boleto->fresh()->status)->toBe('emitida');

    $this->banco->situacao = 'CANCELED';
    ($this->pedir)('consultar')->assertOk()->assertJsonPath('resultado', 'cancelada');
    expect($this->boleto->fresh()->status)->toBe('cancelada')->and($this->f->conta($this->conta)->status)->toBe('aberto');
});

it('UC-COB-33 banco fora do ar: 503 com texto claro e nada muda', function () {
    $this->banco->consulta = 503;

    ($this->pedir)('consultar')->assertStatus(503)->assertJsonPath('message', 'O banco não respondeu. Tente de novo em instantes.');
    expect($this->boleto->fresh()->status)->toBe('emitida');
});

it('UC-COB-34 sem a permissão ou sem motivo, o banco não é chamado', function () {
    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'])->assertForbidden();
    ($this->pedir)('cancelar', ['motivo' => 'ok'], $this->quemCancela)->assertStatus(422);

    expect($this->pedidos->getArrayCopy())->toBe([])->and($this->boleto->fresh()->status)->toBe('emitida');
});

it('UC-COB-34 com permissão e motivo: cancela no banco, a conta segue aberta e fica registrado quem cancelou', function () {
    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela)->assertOk();

    $log = DB::table('activity_log')->where('subject_type', Cobranca::class)->where('subject_id', $this->boleto->id)->where('description', 'cancelada')->first();
    expect($this->pedidos->getArrayCopy())->toBe(['consultar', 'cancelar'])
        ->and($this->boleto->fresh()->status)->toBe('cancelada')
        ->and($this->f->conta($this->conta)->status)->toBe('aberto')
        ->and((int) $log->causer_id)->toBe((int) $this->quemCancela->id)
        ->and(json_decode((string) $log->properties, true))->toMatchArray(['motivo' => 'cliente desistiu', 'canal' => 'tela']);
});

it('UC-COB-34 recusado pelo banco: continua valendo, e só no dia da emissão sugere tentar amanhã', function (int $dias, bool $sugere) {
    DB::table('cobrancas')->where('id', $this->boleto->id)->update(['created_at' => now()->subDays($dias)]);
    $this->banco->cancelamento = 422;

    $texto = (string) ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela)->assertStatus(422)->json('message');

    expect($texto)->toContain('O banco recusou o cancelamento. A cobrança continua valendo.')
        ->and(str_contains($texto, 'tente de novo amanhã'))->toBe($sugere)
        ->and($this->boleto->fresh()->status)->toBe('emitida');
})->with(['emitido hoje' => [0, true], 'emitido há 3 dias' => [3, false]]);

it('UC-COB-34 o cliente já pagou no banco: 409 e nenhum pedido de cancelar', function () {
    ($this->pagoComJuros)();

    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela)->assertStatus(409);
    expect($this->pedidos->getArrayCopy())->toBe(['consultar']);
});

it('UC-COB-32..34 [T0] boleto de outra empresa responde 404, sem chamar o banco', function () {
    $alheio = ($this->daVizinha)();

    ($this->segundaVia)($alheio)->assertNotFound();
    ($this->pedir)('consultar', [], null, (int) $alheio->id)->assertNotFound();
    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela, (int) $alheio->id)->assertNotFound();
    expect($this->pedidos->getArrayCopy())->toBe([]);
});

it('UC-COB-33 só o banco medido ganha os botões: o boleto do Inter não', function () {
    $inter = $this->f->cobranca($this->f->credencial('inter'), null, null, 10000);

    expect(($this->linha)($this->boleto)['no_banco'])->toBeTrue()
        ->and(($this->linha)($inter)['no_banco'])->toBeFalse()
        ->and(($this->linha)($inter)['tem_boleto_pdf'])->toBeFalse();
    ($this->pedir)('consultar', [], null, (int) $inter->id)->assertStatus(422);
});

it('UC-COB-26 um botão de cancelar só: a lista o oferece no C6 enquanto o boleto está em aberto lá, e no Inter também', function () {
    $inter = $this->f->cobranca($this->f->credencial('inter'), null, null, 10000);
    $semNumero = $this->f->cobranca($this->cred, null, null, 10000, ['gateway_external_id' => null]);

    expect(($this->linha)($this->boleto)['pode_cancelar'])->toBeTrue()
        ->and(($this->linha)($inter)['pode_cancelar'])->toBeTrue()
        ->and(($this->linha)($semNumero)['pode_cancelar'])->toBeFalse();

    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela)->assertOk()->assertJsonPath('message', 'Boleto cancelado no banco.');
    expect(($this->linha)($this->boleto)['pode_cancelar'])->toBeFalse();
    ($this->pedir)('cancelar', ['motivo' => 'cliente desistiu'], $this->quemCancela)->assertStatus(422);
    expect($this->pedidos->getArrayCopy())->toBe(['consultar', 'cancelar']);
});

it('UC-COB-35 a conferência automática nasce desligada', function () {
    expect(config('fiscal.c6_conferir_boletos'))->toBeFalse();
});

it('UC-COB-35 [V0] a rotina simula sem gravar, baixa uma vez com o valor do banco e não toca a vizinha', function () {
    $vizinha = ($this->daVizinha)();
    ($this->pagoComJuros)();
    $rodar = fn (array $mais = []) => Artisan::call('paymentgateway:c6-conferir-boletos', ['--business' => (string) $this->f->biz] + $mais);

    expect($rodar(['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('1 pago(s)')
        ->and($this->boleto->fresh()->status)->toBe('emitida');

    $rodar();
    $rodar();

    expect($this->boleto->fresh()->status)->toBe('paga')
        ->and((int) $this->boleto->fresh()->valor_pago_centavos)->toBe(10350)
        ->and($this->f->recebido([$this->conta]))->toBe(103.5)
        ->and($vizinha->fresh()->status)->toBe('emitida');
});

it('UC-COB-35 pago sem valor não é baixado e sai no resumo; banco fora do ar falha a rotina sem mudar nada', function () {
    $this->banco->situacao = 'PAID';
    expect(Artisan::call('paymentgateway:c6-conferir-boletos', ['--business' => (string) $this->f->biz]))->toBe(0)
        ->and(Artisan::output())->toContain('1 pago(s) sem valor informado');

    $this->banco->consulta = 503;
    expect(Artisan::call('paymentgateway:c6-conferir-boletos', ['--business' => (string) $this->f->biz]))->toBe(1)
        ->and($this->boleto->fresh()->status)->toBe('emitida');
});

it('UC-COB-35 sem empresa indicada, a credencial de testes do banco fica de fora', function () {
    Artisan::call('paymentgateway:c6-conferir-boletos');
    expect($this->pedidos->getArrayCopy())->toBe([]);

    $this->cred->update(['ambiente' => 'production']);
    Artisan::call('paymentgateway:c6-conferir-boletos');
    expect($this->pedidos->getArrayCopy())->toBe(['consultar']);
});

it('UC-COB-36 a lista e o filtro usam a conta em que o banco foi ligado, não outra de mesmo número', function () {
    // Os dois ids precisam divergir para o teste valer: a tela trabalha com o de `fin_contas_bancarias`.
    $daTela = $this->f->contaBancaria($this->cred);
    $novaConta = fn () => (int) DB::table('accounts')->insertGetId(['business_id' => $this->f->biz, 'name' => 'Conta do C6', 'account_number' => '1',
        'created_by' => $this->f->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
    $core = $novaConta();
    $core = $core === $daTela ? $novaConta() : $core;
    DB::table('payment_gateway_credentials')->where('id', $this->cred->id)->update(['conta_bancaria_id' => $core]);
    DB::table('fin_contas_bancarias')->where('id', $daTela)->update(['account_id' => $core]);

    expect($core)->not->toBe($daTela)
        ->and(($this->linha)($this->boleto)['account_id'])->toBe($daTela)
        ->and(($this->linha)($this->boleto, ['account_id' => $daTela]))->not->toBeNull()
        ->and(($this->linha)($this->boleto, ['account_id' => $core]))->toBeNull();
});

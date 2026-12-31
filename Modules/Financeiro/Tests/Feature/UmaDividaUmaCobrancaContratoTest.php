<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';
require_once __DIR__.'/../Support/asaas.php';

use App\Contracts\Cobranca\CobrancaDoApp;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\DividaJaCobradaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\TokenPassport;

/**
 * US-FIN-114 — a dívida recebida em parte, juntada em outra ou pedida em outro banco não ganha uma segunda cobrança, e a que
 * segura tem saída no computador. Empresa 98, fictícia; a vizinha é a 99. Banco simulado.
 *
 * @covers-us US-FIN-114
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());


/** Conta de 90 com o cartão pedido em 2 vezes e a resposta do Asaas perdida: a página existe lá, e aqui não se sabe. */
function udCartaoPerdido(object $t, bool $some = true): int
{
    rfLigar($t, 'cartao_parcelado');
    rqAsaas($t);
    $titulo = rfTitulo($t, 'receber', 90, ['cliente_id' => $t->cliente = $t->novoContato('customer')]);
    $t->asaas->some = $some;
    rfFazer($t, 'cobrar-no-cartao', ['titulo' => $titulo, 'parcelas' => 2, 'conta' => $t->conta])->assertSessionHas('success');
    $t->asaas->some = false;

    return $titulo;
}

function udBoleto(object $t, int $titulo, int $centavos, ?PaymentGatewayCredential $cred = null): object
{
    $cred ??= PaymentGatewayCredential::query()->where('business_id', $t->biz)->where('gateway_key', 'asaas')->sole();

    return app(PaymentGatewayService::class)->comCredencial($cred)->emitirBoleto(new EmitirCobrancaInput(businessId: $t->biz, contactId: 0, valorCentavos: $centavos, vencimento: new DateTimeImmutable('2031-04-30'), descricao: 'DU',
        idempotencyKey: uniqid('du-'), origemType: 'fin_titulo', origemId: $titulo, meta: ['payer_name' => 'DU', 'payer_cpf_cnpj' => '52998224725', 'payer_address' => 'Rua Um, 10', 'payer_district' => 'Centro', 'payer_cep' => '88700000', 'payer_city' => 'Tubarão', 'payer_uf' => 'SC'])); // pii-allowlist — fictício
}

/** Boletos e páginas de cartão que o cliente ainda pode pagar no Asaas. */
function udVivas(object $t): int
{
    return collect($t->asaas->pagamentos)->filter(fn ($p) => empty($p['deleted']))->groupBy(fn ($p) => $p['installment'] ?? $p['id'])->count();
}

/** Recebe 40 dos 90 pelo aplicativo. @return int a conta do restante */
function udReceberParte(object $t, int $titulo): int
{
    $mu = Mockery::mock(App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(App\Utils\ModuleUtil::class, $mu);
    TokenPassport::chaves();
    Passport::actingAs($t->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'access_all_locations', 'financeiro.lancamentos.create', 'financeiro.contas_receber.baixar'], $t->seededTenant()));
    $t->json('POST', "/api/app/financeiro/lancamentos/{$titulo}/baixar", ['pago_em' => '2031-04-15', 'valor_pago' => 40, 'vencimento_restante' => '2031-05-10'], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();

    return (int) DB::table('fin_titulos')->where('titulo_pai_id', $titulo)->where('status', 'aberto')->value('id');
}

it('UC-FROT-24 · US-FIN-114 · cartão sem resposta e parte recebida: o boleto do restante não sai com a página viva', function () {
    $t = udCartaoPerdido($this);
    $resto = udReceberParte($this, $t);
    expect(rfT($resto)->aberto)->toBe(50.0);

    expect(fn () => udBoleto($this, $resto, 5000))->toThrow(DividaJaCobradaException::class);
    expect(udVivas($this))->toBe(1);
});

it('UC-FROT-24 · US-FIN-114 · cartão vivo de uma conta que foi juntada em outra: o boleto do grupo não sai antes de cancelar', function (bool $some) {
    $t = udCartaoPerdido($this, $some);
    $outra = rfTitulo($this, 'receber', 10, ['cliente_id' => $this->cliente]);
    $grupo = (int) app(AgrupamentoDeTitulos::class)->agrupar($this->biz, [$t, $outra], $this->eu->id, '2031-05-10')['titulo_id'];
    expect(rfT($grupo)->aberto)->toBe(100.0)->and(fn () => udBoleto($this, $grupo, 10000))->toThrow(DividaJaCobradaException::class);
    expect(udVivas($this))->toBe(1);

    // Um grupo dentro de outro também.
    $mais = rfTitulo($this, 'receber', 5, ['cliente_id' => $this->cliente]);
    $maior = (int) app(AgrupamentoDeTitulos::class)->agrupar($this->biz, [$grupo, $mais], $this->eu->id, '2031-05-10')['titulo_id'];
    expect(fn () => udBoleto($this, $maior, 10500))->toThrow(DividaJaCobradaException::class);
    rfPrevia($this, 'cobrar-no-cartao', ['titulo' => $maior, 'parcelas' => 2, 'conta' => $this->conta])->assertStatus(422);
    expect(udVivas($this))->toBe(1);

    // Cancelado o cartão, o boleto do grupo sai.
    app(CobrancaDoApp::class)->cancelar($this->biz, (int) DB::table('cobrancas')->where('business_id', $this->biz)->where('origem_id', $t)->where('tipo', 'card')->value('id'));
    expect(udBoleto($this, $maior, 10500)->gatewayExternalId)->toStartWith('pay_')->and(udVivas($this))->toBe(1);
})->with(['sem resposta' => true, 'com a página na mão do cliente' => false]);

it('UC-FROT-24 · US-FIN-114 · conta sem cartão nenhum: o boleto do restante e o do grupo saem como sempre', function () {
    rqAsaas($this);
    $cliente = $this->novoContato('customer');
    [$a, $b] = [rfTitulo($this, 'receber', 30, ['cliente_id' => $cliente]), rfTitulo($this, 'receber', 20, ['cliente_id' => $cliente])];
    $grupo = (int) app(AgrupamentoDeTitulos::class)->agrupar($this->biz, [$a, $b], $this->eu->id, '2031-05-10')['titulo_id'];
    expect(udBoleto($this, $grupo, 5000)->gatewayExternalId)->toStartWith('pay_');
});

it('UC-FROT-24 · US-FIN-114 · cartão sem resposta no Asaas segura também o boleto de outro banco, na conta e no grupo', function (string $banco, bool $noGrupo) {
    $t = udCartaoPerdido($this);
    $alvo = $t;
    if ($noGrupo) {
        $alvo = (int) app(AgrupamentoDeTitulos::class)->agrupar($this->biz, [$t, rfTitulo($this, 'receber', 10, ['cliente_id' => $this->cliente])], $this->eu->id, '2031-05-10')['titulo_id'];
    }
    $outro = PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => $banco, 'ambiente' => $banco === 'asaas' ? 'production' : 'sandbox', 'config_json' => ['api_key' => 'y', 'client_id' => 'y', 'client_secret' => 'y'], 'ativo' => true]);
    $cartao = fn () => Cobranca::query()->where('business_id', $this->biz)->where('origem_id', $t)->where('tipo', 'card')->sole();

    $this->asaas->some = 'tudo'; // o Asaas não responde: na dúvida nada sai, e o pedido continua marcado
    expect(fn () => udBoleto($this, $alvo, 9000, $outro))->toThrow(GatewayUnavailableException::class);
    expect($cartao()->payload_gateway['sem_resposta'] ?? null)->toBeTruthy();
    $this->asaas->some = false;
    expect(fn () => udBoleto($this, $alvo, 9000, $outro))->toThrow(DividaJaCobradaException::class);
    expect($cartao()->status)->toBe('emitida')->and(udVivas($this))->toBe(1)
        ->and(Cobranca::query()->where('business_id', $this->biz)->where('tipo', 'boleto')->count())->toBe(0);
})->with(['inter', 'cora', 'asaas'])->with(['na própria conta' => false, 'no grupo' => true]);

// ── A saída, no computador.

function udCancelar(object $t, int $cobranca, ?User $quem = null, string $motivo = 'cliente vai pagar em dinheiro'): TestResponse
{
    return $t->como($quem ?? $t->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.cobranca.cancelar'], $t->seededTenant()))->postJson("/financeiro/cobranca/{$cobranca}/cancelar-no-banco", ['motivo' => $motivo]);
}

function udCartao(object $t, int $titulo): Cobranca
{
    return Cobranca::query()->where('business_id', $t->biz)->where('origem_id', $titulo)->where('tipo', 'card')->sole();
}

it('UC-COB-26 · US-FIN-114 · cancela pelo computador com a permissão própria e o motivo; sem um deles, ou de outra empresa, o banco não é chamado', function () {
    $id = (int) udCartao($this, udCartaoPerdido($this, false))->id;
    $apagou = fn () => count(array_filter($this->asaas->pedidos, fn (string $p) => str_starts_with($p, 'DELETE')));
    udCancelar($this, $id, $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant()))->assertForbidden();
    udCancelar($this, $id, null, 'oi')->assertStatus(422);
    $daOutra = (int) DB::table('cobrancas')->insertGetId(['business_id' => (int) $this->seededSupportClientTenant()->id, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 100, 'vencimento' => '2031-04-30', 'descricao' => 'UD', 'idempotency_key' => uniqid('ud-'), 'created_at' => now(), 'updated_at' => now()]);
    udCancelar($this, $daOutra)->assertNotFound();
    expect($apagou())->toBe(0)->and(DB::table('cobrancas')->where('id', $daOutra)->value('status'))->toBe('emitida');

    udCancelar($this, $id)->assertOk();
    $log = DB::table('activity_log')->where('subject_id', $id)->where('log_name', 'paymentgateway.cobranca')->latest('id')->first();
    expect($apagou())->toBe(1)->and(udVivas($this))->toBe(0)->and(Cobranca::query()->find($id)->status)->toBe('cancelada')
        ->and((string) $log->properties)->toContain('tela')->toContain('dinheiro');
    udCancelar($this, $id)->assertOk();
    expect($apagou())->toBe(1);
});

it('UC-COB-26 · US-FIN-114 · recebida em parte: cancelado o cartão no computador, o boleto do restante sai', function (bool $some) {
    $t = udCartaoPerdido($this, $some);
    $resto = udReceberParte($this, $t);
    expect(fn () => udBoleto($this, $resto, 5000))->toThrow(DividaJaCobradaException::class);
    udCancelar($this, (int) udCartao($this, $t)->id)->assertOk();
    expect(udBoleto($this, $resto, 5000)->gatewayExternalId)->toStartWith('pay_')->and(udVivas($this))->toBe(1);
})->with(['sem resposta' => true, 'com a página na mão do cliente' => false]);

it('UC-COB-26 · US-FIN-114 · cobrança que já foi apagada no Asaas não prende: ele confirma, e ela é solta', function (string $como) {
    $t = udCartaoPerdido($this, false);
    if ($como === 'apagada no painel') {
        foreach ($this->asaas->pagamentos as $id => $p) {
            $this->asaas->pagamentos[$id]['deleted'] = true;
        }
    } else {
        $this->asaas->fora = 'cobranca';
    }
    udCancelar($this, (int) udCartao($this, $t)->id)->assertOk();
    $this->asaas->fora = false;
    expect(udCartao($this, $t)->status)->toBe('cancelada');
})->with(['apagada no painel', 'não encontrada, com o cliente dela na mesma conta']);

it('UC-COB-26 · US-FIN-114 · sem o Asaas confirmar que ela não existe, nada é solto, e a tela diz por quê', function (string $como, string $diz, int $codigo = 503) {
    $t = udCartaoPerdido($this, false);
    match ($como) {
        'chave de outra conta' => $this->asaas->fora = 'conta',
        'fora do ar' => $this->asaas->some = 'tudo',
        'já paga lá' => $this->asaas->pagamentos = array_map(fn ($p) => ['status' => 'CONFIRMED'] + $p, $this->asaas->pagamentos),
        'uma parcela paga' => $this->asaas->pagamentos = array_map(fn ($p) => ($p['installmentNumber'] === 1 ? ['status' => 'CONFIRMED'] : []) + $p, $this->asaas->pagamentos),
        'uma parcela ainda viva' => $this->asaas->pagamentos = array_map(fn ($p) => ($p['installmentNumber'] === 1 ? ['deleted' => true] : ['status' => 'OVERDUE']) + $p, $this->asaas->pagamentos),
    };
    udCancelar($this, (int) udCartao($this, $t)->id)->assertStatus($codigo)->assertJsonPath('message', fn (string $m) => str_contains($m, $diz) && ! str_contains($m, 'C6'));
    $this->asaas->some = $this->asaas->fora = false;
    expect(udCartao($this, $t)->status)->toBe('emitida')->and(fn () => udBoleto($this, $t, 9000))->toThrow(DividaJaCobradaException::class);
})->with([['chave de outra conta', 'A chave do banco pode ter mudado'], ['fora do ar', 'não respondeu'], ['já paga lá', 'Cobrança já paga', 409], ['uma parcela paga', 'Cobrança já paga', 409], ['uma parcela ainda viva', 'recusou', 422]]);

it('UC-COB-26 · US-FIN-114 · cartão sem resposta também se cancela: o que existe lá é cancelado, o que não existe solta a conta', function (bool $existe) {
    $t = udCartaoPerdido($this);
    $existe || $this->asaas->pagamentos = [];
    udCancelar($this, (int) udCartao($this, $t)->id)->assertOk();
    expect(udCartao($this, $t)->status)->toBe($existe ? 'cancelada' : 'erro')->and(udVivas($this))->toBe(0)
        ->and(udBoleto($this, $t, 9000)->gatewayExternalId)->toStartWith('pay_');
})->with(['existe lá' => true, 'nunca chegou' => false]);

it('UC-COB-26 · US-FIN-114 · a tela oferece cancelar no que está em aberto e no cartão sem resposta, e não no resto', function () {
    $t = udCartaoPerdido($this);
    $cred = PaymentGatewayCredential::query()->where('business_id', $this->biz)->where('gateway_key', 'asaas')->sole();
    $arquivo = PaymentGatewayCredential::query()->create(['business_id' => $this->biz, 'gateway_key' => 'sicoob_cnab', 'ambiente' => 'sandbox', 'config_json' => ['x' => 'y'], 'ativo' => true]);
    $nova = fn (string $status, ?int $credencial, string $tipo = 'boleto') => (int) Cobranca::query()->create(['business_id' => $this->biz, 'payment_gateway_credential_id' => $credencial, 'tipo' => $tipo, 'status' => $status, 'valor_centavos' => 100,
        'vencimento' => '2031-04-30', 'descricao' => 'UD', 'idempotency_key' => uniqid('ud-'), 'gateway_external_id' => uniqid('ud')])->id;
    $espera = [(int) udCartao($this, $t)->id => true, $nova('emitida', (int) $cred->id) => true, $nova('vencida', (int) $cred->id, 'pix_cobv') => true, $nova('paga', (int) $cred->id) => false,
        $nova('cancelada', (int) $cred->id) => false, $nova('erro', (int) $cred->id) => false, $nova('emitida', null) => false, $nova('emitida', (int) $arquivo->id) => false];
    $lista = collect(app(Modules\PaymentGateway\Repositories\CobrancaQuery::class)->listar($this->biz, [], Carbon\CarbonImmutable::parse('2031-04-15')))->pluck('pode_cancelar', 'id');
    foreach ($espera as $id => $pode) {
        expect($lista[$id])->toBe($pode, "cobrança {$id}");
    }
});

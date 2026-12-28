<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Financeiro\Listeners\EnviarCobrancaEmitidaAoCliente;
use Modules\Financeiro\Mail\CobrancaAoClienteMail;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\PaymentGatewayService;

uses(Tests\TestCase::class);

// @covers-us US-RB-060

/**
 * US-RB-060/061 — a cobrança emitida (boleto ou Pix) vai ao cliente por e-mail e WhatsApp.
 * Contrato: resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COBENV-01..06).
 *
 * Emissão real pelo `PaymentGatewayService` com BB por CNAB (sem chamar banco). O listener roda em
 * fila com `afterCommit`; como o teste fica numa transação desfeita, o despacho é provado com
 * `Event::fake` e o envio chamando o listener com o evento. Tenant 98 e vizinho 99 (ADR 0358).
 * WhatsApp é um dublê do contrato do núcleo. Nenhum valor muda: só comunica e registra.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Usa o schema MySQL semeado (cobrancas).');
    }
    if (! Schema::hasTable('fin_cobranca_envios') || ! Schema::hasColumn('contacts', 'canal_cobranca')) {
        $this->markTestSkipped('fin_cobranca_envios/contacts.canal_cobranca ausentes — rode migrate.');
    }

    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    $this->ownerA = (int) DB::table('business')->where('id', $this->bizA)->value('owner_id');

    DB::beginTransaction();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow('2031-03-01 10:00:00');
    session(['business.id' => $this->bizA, 'user.business_id' => $this->bizA]);

    $this->chamadasWa = new ArrayObject();
    $this->respostaWa = new ArrayObject(['enviado' => true, 'motivo' => null]);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, new class($this->chamadasWa, $this->respostaWa) implements AvisaClienteCobrancaWhatsapp
    {
        public function __construct(private ArrayObject $chamadas, private ArrayObject $resposta) {}

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas->append(['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto]);

            return $this->resposta->getArrayCopy();
        }
    });

    $this->cred = PaymentGatewayCredential::query()->create([
        'business_id' => $this->bizA, 'gateway_key' => 'bb_cnab', 'ambiente' => 'production', 'ativo' => true,
        'nome_display' => 'ZZ envio ao emitir',
        'config_json' => [
            'agencia' => '1234', 'conta' => '12345678', 'convenio' => '1234567', 'carteira' => '17',
            'variacao_carteira' => '019', 'cedente_nome' => 'Empresa Ficticia',
            'cedente_documento' => '00000000000191', // pii-allowlist — fixture
            'cedente_endereco' => 'Rua Ficticia, 1', 'cedente_cep' => '88000000', 'cedente_uf' => 'SC', 'cedente_cidade' => 'Cidade',
        ],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function envioContato(int $biz, int $owner, ?string $canal = null): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente envio '.uniqid(),
        'mobile' => '47999990000', 'email' => 'envio'.uniqid().'@example.test',
        'contact_id' => 'EV-'.uniqid(), 'created_by' => $owner, 'canal_cobranca' => $canal,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Emite um boleto BB CNAB fictício de 123456 centavos e devolve o id da cobrança. */
function envioEmitir(object $t, int $contato, string $chave = ''): int
{
    return (new PaymentGatewayService())->comCredencial($t->cred)->emitirBoleto(new EmitirCobrancaInput(
        businessId: $t->bizA, contactId: $contato, valorCentavos: 123456,
        vencimento: new DateTimeImmutable('2031-03-10'), descricao: 'Mensalidade março',
        idempotencyKey: $chave !== '' ? $chave : 'zz-envio-'.uniqid(), origemType: 'avulsa', origemId: null,
        meta: [
            'payer_name' => 'Pagador Ficticio', 'payer_cpf_cnpj' => '00000000191', // pii-allowlist — fixture
            'payer_address' => 'Rua Ficticia, 2', 'payer_cep' => '88000000', 'payer_uf' => 'SC', 'payer_city' => 'Cidade',
        ],
    ))->cobrancaId;
}

function envioRodar(int $cobrancaId, int $biz, string $tipo = 'boleto'): void
{
    (new EnviarCobrancaEmitidaAoCliente())->handle(new CobrancaEmitida(
        cobrancaId: $cobrancaId, businessId: $biz, tipo: $tipo, valorCentavos: 123456,
        vencimento: new DateTimeImmutable('2031-03-10'), occurredAt: new DateTimeImmutable(),
    ));
}

/** @return array<string, object> */
function envioPorCanal(int $cobrancaId): array
{
    return DB::table('fin_cobranca_envios')->where('cobranca_id', $cobrancaId)->get()->keyBy('canal')->all();
}

it('UC-COBENV-01 · emitir boleto dispara CobrancaEmitida uma vez; repetir a mesma chave não dispara de novo', function () {
    Event::fake([CobrancaEmitida::class]);
    $contato = envioContato($this->bizA, $this->ownerA);

    $id = envioEmitir($this, $contato, 'zz-envio-fixa-'.uniqid());
    Event::assertDispatchedTimes(CobrancaEmitida::class, 1);
    Event::assertDispatched(CobrancaEmitida::class, fn (CobrancaEmitida $e) => $e->cobrancaId === $id
        && $e->businessId === $this->bizA && $e->tipo === 'boleto' && $e->valorCentavos === 123456);

    $chave = DB::table('cobrancas')->where('id', $id)->value('idempotency_key');
    envioEmitir($this, $contato, (string) $chave);
    Event::assertDispatchedTimes(CobrancaEmitida::class, 1);

    expect(Event::hasListeners(CobrancaEmitida::class))->toBeTrue();
});

it('UC-COBENV-02 · com "Enviar a cobrança ao emitir" desligado (padrão) nada sai nem é registrado', function () {
    Event::fake([CobrancaEmitida::class]);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA));

    envioRodar($id, $this->bizA);

    Mail::assertNothingSent();
    expect($this->chamadasWa)->toHaveCount(0)
        ->and(envioPorCanal($id))->toBe([]);
});

it('UC-COBENV-03 · ligado: sai por e-mail e WhatsApp com valor, vencimento e linha digitável; repetir não duplica', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);
    $contato = envioContato($this->bizA, $this->ownerA);
    $id = envioEmitir($this, $contato);
    $linha = (string) DB::table('cobrancas')->where('id', $id)->value('linha_digitavel');

    envioRodar($id, $this->bizA);
    envioRodar($id, $this->bizA);

    Mail::assertSent(CobrancaAoClienteMail::class, 1);
    expect($this->chamadasWa)->toHaveCount(1);
    $texto = $this->chamadasWa[0]['texto'];
    expect($this->chamadasWa[0]['contact_id'])->toBe($contato)
        ->and($texto)->toContain('R$ 1.234,56')
        ->and($texto)->toContain('10/03/2031')
        ->and($texto)->toContain('Mensalidade março');
    if ($linha !== '') {
        expect($texto)->toContain($linha);
    }
    $envios = envioPorCanal($id);
    expect(array_keys($envios))->toEqualCanonicalizing(['email', 'whatsapp'])
        ->and($envios['email']->status)->toBe('enviado')
        ->and($envios['whatsapp']->status)->toBe('enviado');
});

it('UC-COBENV-04 · Pix Automático e cartão não mandam "pague": débito automático fica de fora', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA));

    envioRodar($id, $this->bizA, 'pix_recv');
    envioRodar($id, $this->bizA, 'card');

    Mail::assertNothingSent();
    expect($this->chamadasWa)->toHaveCount(0)->and(envioPorCanal($id))->toBe([]);
});

it('UC-COBENV-05 · Tier 0: evento com a empresa vizinha não envia a cobrança de outra', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);
    app(ReguaCobrancaConfig::class)->definir($this->bizB, false, whatsapp: true, aoEmitir: true);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA));

    envioRodar($id, $this->bizB);

    Mail::assertNothingSent();
    expect($this->chamadasWa)->toHaveCount(0)->and(envioPorCanal($id))->toBe([]);
});

it('UC-COBENV-06 · quem prefere WhatsApp recebe só por ele; se não sair, vai o e-mail marcado como reserva', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);

    $ok = envioEmitir($this, envioContato($this->bizA, $this->ownerA, 'whatsapp'));
    envioRodar($ok, $this->bizA);
    Mail::assertNothingSent();
    expect(array_keys(envioPorCanal($ok)))->toBe(['whatsapp']);

    $this->respostaWa->exchangeArray(['enviado' => false, 'motivo' => 'sem_canal']);
    $falha = envioEmitir($this, envioContato($this->bizA, $this->ownerA, 'whatsapp'));
    envioRodar($falha, $this->bizA);

    Mail::assertSent(CobrancaAoClienteMail::class, 1);
    $envios = envioPorCanal($falha);
    expect($envios['whatsapp']->status)->toBe('nao_enviado')
        ->and($envios['whatsapp']->motivo)->toBe('sem_canal')
        ->and($envios['email']->status)->toBe('enviado')
        ->and($envios['email']->motivo)->toBe('fallback_whatsapp');
});

// ─── US-RB-062 — "Enviar ao cliente" no drawer (2ª via) ─────────────────────────────────────────

// @covers-us US-RB-062

/** POST /financeiro/cobranca/{id}/enviar como usuário da empresa A com a permissão da tela. */
function envioManual(object $t, int $cobrancaId, string $canal, ?array $permissoes = null, ?int $biz = null)
{
    $biz ??= $t->bizA;
    $user = $t->usuarioComPermissoes($permissoes ?? ['financeiro.dashboard.view'], \App\Business::findOrFail($biz));

    return $t->actingAs($user)
        ->withSession(['business.id' => $biz, 'user.business_id' => $biz])
        ->postJson("/financeiro/cobranca/{$cobrancaId}/enviar", ['canal' => $canal]);
}

it('UC-COBENV-07 · "Enviar ao cliente" manda a 2ª via pelo canal escolhido, mesmo com o envio ao emitir desligado, e registra quem mandou', function () {
    Event::fake([CobrancaEmitida::class]);
    $contato = envioContato($this->bizA, $this->ownerA, 'email'); // a preferência não manda aqui: o atendente escolhe
    $id = envioEmitir($this, $contato);

    envioManual($this, $id, 'whatsapp')->assertOk()->assertJson(['enviado' => true, 'canal' => 'whatsapp']);
    envioManual($this, $id, 'whatsapp')->assertOk(); // 2ª vez: o cliente pediu de novo, sai de novo
    envioManual($this, $id, 'email')->assertOk()->assertJson(['enviado' => true, 'canal' => 'email']);

    expect($this->chamadasWa)->toHaveCount(2)
        ->and($this->chamadasWa[0]['texto'])->toContain('1.234,56')
        ->and($this->chamadasWa[0]['texto'])->toContain('10/03/2031');
    Mail::assertSent(CobrancaAoClienteMail::class, 1);

    $linhas = DB::table('fin_cobranca_envios')->where('cobranca_id', $id)->get();
    expect($linhas)->toHaveCount(3)
        ->and($linhas->pluck('origem')->unique()->all())->toBe(['manual'])
        ->and($linhas->pluck('chave_auto')->filter()->all())->toBe([])
        ->and($linhas->pluck('user_id')->filter()->count())->toBe(3)
        ->and($linhas->pluck('business_id')->unique()->all())->toBe([$this->bizA]);
});

it('UC-COBENV-08 · a 2ª via não apaga a trava do envio automático: o evento repetido segue sem duplicar', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA));

    envioRodar($id, $this->bizA);
    envioManual($this, $id, 'email')->assertOk();
    envioRodar($id, $this->bizA);

    Mail::assertSent(CobrancaAoClienteMail::class, 2); // 1 ao emitir + 1 manual
    expect($this->chamadasWa)->toHaveCount(1);
    $porOrigem = DB::table('fin_cobranca_envios')->where('cobranca_id', $id)->get()->groupBy('origem');
    expect($porOrigem['ao_emitir'])->toHaveCount(2)->and($porOrigem['manual'])->toHaveCount(1);
});

it('UC-COBENV-09 · cobrança paga ou cancelada não é enviada (422), e o motivo de não envio volta para a tela', function () {
    Event::fake([CobrancaEmitida::class]);
    $contato = envioContato($this->bizA, $this->ownerA);
    DB::table('contacts')->where('id', $contato)->update(['email' => null]);
    $id = envioEmitir($this, $contato);

    envioManual($this, $id, 'email')->assertOk()->assertJson(['enviado' => false, 'motivo' => 'sem_email']);

    DB::table('cobrancas')->where('id', $id)->update(['status' => 'paga']);
    envioManual($this, $id, 'whatsapp')->assertStatus(422);
    DB::table('cobrancas')->where('id', $id)->update(['status' => 'cancelada']);
    envioManual($this, $id, 'whatsapp')->assertStatus(422);
    envioManual($this, $id, 'sms')->assertStatus(422);

    Mail::assertNothingSent();
    expect($this->chamadasWa)->toHaveCount(0);
});

it('UC-COBENV-10 · Tier 0: usuário da empresa vizinha recebe 404; sem a permissão da tela, 403 — e nada sai', function () {
    Event::fake([CobrancaEmitida::class]);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA));

    envioManual($this, $id, 'email', biz: $this->bizB)->assertNotFound();
    envioManual($this, $id, 'email', permissoes: [])->assertForbidden();

    Mail::assertNothingSent();
    expect($this->chamadasWa)->toHaveCount(0)
        ->and(DB::table('fin_cobranca_envios')->where('cobranca_id', $id)->count())->toBe(0);
});

// Trava do envio automático a cliente (config/envio_cliente.php · [W] 2026-12-23).
it('trava ligada · a cobrança emitida não vai por e-mail, fica registrada e não sai depois; a 2ª via pedida na tela sai', function () {
    Event::fake([CobrancaEmitida::class]);
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, aoEmitir: true);
    $id = envioEmitir($this, envioContato($this->bizA, $this->ownerA, 'email'));

    envioRodar($id, $this->bizA);

    Mail::assertNothingSent();
    expect(envioPorCanal($id)['email']->status)->toBe('nao_enviado')
        ->and(envioPorCanal($id)['email']->motivo)->toBe('trava_de_envio')
        ->and(DB::table('cobrancas')->where('id', $id)->value('status'))->toBe('emitida'); // a cobrança não cai

    // Trava desligada: o evento repetido não solta o barrado.
    config(['envio_cliente.trava_ligada' => false]);
    envioRodar($id, $this->bizA);
    Mail::assertNothingSent();

    config(['envio_cliente.trava_ligada' => true]);
    envioManual($this, $id, 'email')->assertOk()->assertJson(['enviado' => true]);
    Mail::assertSent(CobrancaAoClienteMail::class, 1);
});

it('UC-COBENV-11 · boleto por arquivo sem linha digitável não vai ao cliente; quando o banco a devolve, vai uma vez', function () {
    Event::fake([CobrancaEmitida::class]);
    app(ReguaCobrancaConfig::class)->definir($this->bizA, false, whatsapp: true, aoEmitir: true);
    $contato = envioContato($this->bizA, $this->ownerA);
    $id = envioEmitir($this, $contato);
    DB::table('cobrancas')->where('id', $id)->update(['linha_digitavel' => null, 'payload_gateway' => json_encode(['arquivo_situacao' => 'no_arquivo'])]);

    envioRodar($id, $this->bizA);
    expect($this->chamadasWa)->toHaveCount(0)->and(envioPorCanal($id))->toBe([]);
    Mail::assertNothingSent();

    // 2ª via pedida por uma pessoa: também não sai, e diz por quê.
    $cobranca = \Modules\PaymentGateway\Models\Cobranca::withoutGlobalScopes()->findOrFail($id);
    $r = app(\Modules\Financeiro\Services\EnvioDeCobrancaAoCliente::class)->enviar($cobranca, \App\Contact::findOrFail($contato), ['email'], 'manual', $this->ownerA);
    expect($r['email'])->toBe(['status' => 'nao_enviado', 'motivo' => 'sem_linha_digitavel']);

    DB::table('cobrancas')->where('id', $id)->update(['linha_digitavel' => '07790001 CHEGOU', 'payload_gateway' => json_encode(['arquivo_situacao' => 'registrado'])]);
    envioRodar($id, $this->bizA);
    envioRodar($id, $this->bizA);
    expect($this->chamadasWa)->toHaveCount(1)->and($this->chamadasWa[0]['texto'])->toContain('07790001 CHEGOU');
});

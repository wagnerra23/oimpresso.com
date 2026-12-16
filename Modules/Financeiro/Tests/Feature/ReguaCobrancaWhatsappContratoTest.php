<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Mail\LembreteCobrancaMail;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

uses(Tests\TestCase::class);

/**
 * US-FIN-033 · US-RB-059/061/065 — régua de cobrança também por WhatsApp, pela preferência do cliente.
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md (UC-CRREG-12..16).
 *
 * Tenant 98 (ADR 0358) e, como vizinho, o 99 (nunca o 4). Hoje fixo em 2031-03-20; tudo em transação
 * desfeita no fim. O WhatsApp é um dublê do contrato do núcleo: o teste prova QUEM a régua chama e o
 * que registra, não o daemon. Nenhum valor muda: a régua só comunica e registra.
 */

const REGUA_WA_HOJE = '2031-03-20';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Régua usa schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulo_lembretes') || ! Schema::hasColumn('contacts', 'canal_cobranca')) {
        $this->markTestSkipped('fin_titulo_lembretes/contacts.canal_cobranca ausentes — rode migrate.');
    }

    DB::beginTransaction();
    Mail::fake();

    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    $this->ownerA = (int) DB::table('business')->where('id', $this->bizA)->value('owner_id');
    $this->ownerB = (int) DB::table('business')->where('id', $this->bizB)->value('owner_id');

    // Dublê do WhatsApp: guarda cada chamada; responde conforme `$this->respostaWa`.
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
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function reguaWaContato(int $biz, int $owner, ?string $canal = null): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente régua WA '.uniqid(),
        'mobile' => '47999990000', 'email' => 'reguawa'.uniqid().'@example.test',
        'contact_id' => 'RW-'.uniqid(), 'created_by' => $owner, 'canal_cobranca' => $canal,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function reguaWaTitulo(int $biz, int $owner, int $diasVencido, int $clienteId): int
{
    $venc = \Illuminate\Support\Carbon::parse(REGUA_WA_HOJE)->subDays($diasVencido)->toDateString();

    return DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => 'RW'.substr(uniqid(), -10), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_id' => $clienteId, 'valor_total' => 100, 'valor_aberto' => 100,
        'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc, 'competencia_mes' => substr($venc, 0, 7),
        'origem' => 'manual', 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return array<string, object> lembretes do título por canal */
function reguaWaPorCanal(int $tituloId): array
{
    return DB::table('fin_titulo_lembretes')->where('titulo_id', $tituloId)->get()->keyBy('canal')->all();
}

function reguaWaRodar(int $biz): void
{
    (new ReguaCobrancaJob($biz, REGUA_WA_HOJE))->handle(app(ReguaCobrancaConfig::class));
}

it('UC-CRREG-12 · com o WhatsApp da régua desligado (padrão) só sai o e-mail, mesmo para quem prefere WhatsApp', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true);
    expect(app(ReguaCobrancaConfig::class)->de($this->bizA)['whatsapp'])->toBeFalse();
    $id = reguaWaTitulo($this->bizA, $this->ownerA, 1, reguaWaContato($this->bizA, $this->ownerA, 'whatsapp'));

    reguaWaRodar($this->bizA);

    $l = reguaWaPorCanal($id);
    expect(array_keys($l))->toBe(['email']);
    expect($l['email']->status)->toBe('enviado');
    expect($this->chamadasWa)->toHaveCount(0);
    Mail::assertSent(LembreteCobrancaMail::class, 1);
});

it('UC-CRREG-13 · ligado e cliente sem preferência: sai por e-mail e WhatsApp, e rodar de novo não duplica', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true, null, null, true);
    $contato = reguaWaContato($this->bizA, $this->ownerA);
    $id = reguaWaTitulo($this->bizA, $this->ownerA, 5, $contato);

    reguaWaRodar($this->bizA);
    reguaWaRodar($this->bizA);

    $l = reguaWaPorCanal($id);
    expect(array_keys($l))->toEqualCanonicalizing(['email', 'whatsapp']);
    expect($l['email']->status)->toBe('enviado');
    expect($l['whatsapp']->status)->toBe('enviado');
    expect($this->chamadasWa)->toHaveCount(1);
    expect($this->chamadasWa[0]['contact_id'])->toBe($contato);
    expect($this->chamadasWa[0]['texto'])->toContain('segue em aberto');
    Mail::assertSent(LembreteCobrancaMail::class, 1);
});

it('UC-CRREG-14 · cliente que prefere e-mail não recebe WhatsApp', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true, null, null, true);
    $id = reguaWaTitulo($this->bizA, $this->ownerA, 1, reguaWaContato($this->bizA, $this->ownerA, 'email'));

    reguaWaRodar($this->bizA);

    expect(array_keys(reguaWaPorCanal($id)))->toBe(['email']);
    expect($this->chamadasWa)->toHaveCount(0);
});

it('UC-CRREG-15 · quem prefere WhatsApp recebe só por ele; se não sair, recebe o e-mail com motivo fallback_whatsapp', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true, null, null, true);

    $ok = reguaWaTitulo($this->bizA, $this->ownerA, 1, reguaWaContato($this->bizA, $this->ownerA, 'whatsapp'));
    reguaWaRodar($this->bizA);
    $l = reguaWaPorCanal($ok);
    expect(array_keys($l))->toBe(['whatsapp']);
    expect($l['whatsapp']->status)->toBe('enviado');
    Mail::assertNothingSent();

    $this->respostaWa->exchangeArray(['enviado' => false, 'motivo' => 'sem_celular']);
    $falha = reguaWaTitulo($this->bizA, $this->ownerA, 5, reguaWaContato($this->bizA, $this->ownerA, 'whatsapp'));
    reguaWaRodar($this->bizA);
    $l = reguaWaPorCanal($falha);
    expect($l['whatsapp']->status)->toBe('nao_enviado');
    expect($l['whatsapp']->motivo)->toBe('sem_celular');
    expect($l['email']->status)->toBe('enviado');
    expect($l['email']->motivo)->toBe('fallback_whatsapp');
    Mail::assertSent(LembreteCobrancaMail::class, 1);
});

it('UC-CRREG-16 · Tier 0: o WhatsApp de A só avisa clientes de A, e a última etapa gera uma tarefa só com dois canais', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true, null, null, true);
    app(ReguaCobrancaConfig::class)->definir($this->bizB, true); // B sem WhatsApp na régua
    $contatoA = reguaWaContato($this->bizA, $this->ownerA);
    $idA = reguaWaTitulo($this->bizA, $this->ownerA, 15, $contatoA);
    $idB = reguaWaTitulo($this->bizB, $this->ownerB, 15, reguaWaContato($this->bizB, $this->ownerB, 'whatsapp'));

    reguaWaRodar($this->bizA);
    reguaWaRodar($this->bizB);

    expect(collect($this->chamadasWa)->pluck('business_id')->unique()->values()->all())->toBe([$this->bizA]);
    expect(collect($this->chamadasWa)->pluck('contact_id')->all())->toBe([$contatoA]);
    expect(array_keys(reguaWaPorCanal($idB)))->toBe(['email']);

    $comTarefa = collect(reguaWaPorCanal($idA))->filter(fn ($l) => $l->tarefa_id !== null);
    if (app()->bound(\App\Contracts\Crm\AgendaDeTarefas::class)) {
        expect($comTarefa)->toHaveCount(1);
    } else {
        expect($comTarefa)->toHaveCount(0);
    }
});

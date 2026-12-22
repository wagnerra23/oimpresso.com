<?php

declare(strict_types=1);

// @covers-us US-FIN-071

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Financeiro\AntecedenciaDoLembrete;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Mail\LembreteCobrancaMail;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

uses(Tests\TestCase::class);

/**
 * A régua sobre a mensalidade da Recorrência, do gerador de faturas à mensagem (UC-CRREG-22..24).
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * Vencimento 2031-06-10. Tenant 98, vizinho 99 (ADR 0358). WhatsApp é dublê do contrato do núcleo;
 * e-mail pelo Mail::fake. Nenhum banco é chamado: a cobrança é uma linha de `cobrancas`.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulo_lembretes', 'fase') || ! Schema::hasColumn('contacts', 'canal_cobranca')
        || ! Schema::hasTable('cobrancas') || ! Schema::hasTable('rb_subscriptions')) {
        $this->markTestSkipped('fin_titulo_lembretes.fase/canal_cobranca/cobrancas/rb_subscriptions ausentes — rode migrate.');
    }

    DB::beginTransaction();
    Mail::fake();
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);

    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    $this->textos = new ArrayObject();
    app()->instance(AvisaClienteCobrancaWhatsapp::class, new class($this->textos) implements AvisaClienteCobrancaWhatsapp
    {
        public function __construct(private ArrayObject $textos) {}

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->textos->append($texto);

            return ['enviado' => true, 'motivo' => null];
        }
    });
});

afterEach(function () {
    Carbon::setTestNow();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** Assinatura mensal de valor negociado vencendo em 2031-06-10. */
function rgmAssinatura(int $biz): int
{
    $autor = (int) DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id');
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Mensalista '.uniqid(), 'mobile' => '47999990000', 'email' => 'mensalista'.uniqid().'@example.test',
        'contact_id' => 'RGM-'.uniqid(), 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10', 'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']),
        'created_at' => now(), 'updated_at' => now()]);
}

function rgmLigar(int $biz): void
{
    $cfg = app(ReguaCobrancaConfig::class);
    $cfg->definir($biz, true);
    $cfg->definirEtapas($biz, [
        ['fase' => 'antes', 'dias' => 3, 'canais' => ['whatsapp', 'email'], 'modelo' => 'lembrete', 'acao' => 'aviso'],
        ['fase' => 'apos', 'dias' => 1, 'canais' => ['whatsapp'], 'modelo' => 'atraso', 'acao' => 'aviso'],
    ]);
}

/** Um dia de produção: o gerador das 03:00 e a régua das 09:00. */
function rgmDia(int $biz, string $dia, ?callable $entre = null): void
{
    Carbon::setTestNow(Carbon::parse($dia)->setTime(9, 0));
    Artisan::call('rb:generate-invoices', ['--business' => (string) $biz, '--date' => $dia]);
    if ($entre) {
        $entre();
    }
    (new ReguaCobrancaJob($biz, $dia))->handle(app(ReguaCobrancaConfig::class));
}

function rgmFatura(int $sub): ?object
{
    return DB::table('rb_invoices')->where('subscription_id', $sub)->orderBy('id')->first();
}

function rgmCobranca(int $biz, int $faturaId, string $status, string $pix): void
{
    DB::table('cobrancas')->insert(['business_id' => $biz, 'tipo' => 'pix_cobv', 'status' => $status,
        'valor_centavos' => 31245, 'vencimento' => '2031-06-10', 'contact_id' => 1, 'descricao' => 'Mensalidade de teste',
        'idempotency_key' => uniqid('rgm', true), 'origem_type' => 'invoice', 'origem_id' => $faturaId,
        'pix_emv' => $pix, 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-CRREG-22 · com lembrete de D-3, a fatura da mensalidade nasce 3 dias antes e o lembrete sai nesse dia, uma fatura só', function () {
    rgmLigar($this->bizA);
    $sub = rgmAssinatura($this->bizA);

    rgmDia($this->bizA, '2031-06-06');
    expect(rgmFatura($sub))->toBeNull();
    expect($this->textos)->toHaveCount(0);

    rgmDia($this->bizA, '2031-06-07');
    $fatura = rgmFatura($sub);
    expect($fatura)->not->toBeNull();
    expect(substr((string) $fatura->vencimento, 0, 10))->toBe('2031-06-10');
    expect((string) $fatura->valor)->toBe('312.45');
    expect($this->textos)->toHaveCount(1);
    expect($this->textos[0])->toContain('vence em 10/06/2031');
    Mail::assertSent(LembreteCobrancaMail::class, 1);

    foreach (['2031-06-08', '2031-06-09', '2031-06-10', '2031-06-11'] as $dia) {
        rgmDia($this->bizA, $dia);
    }
    expect(DB::table('rb_invoices')->where('subscription_id', $sub)->count())->toBe(1);
    expect($this->textos)->toHaveCount(2); // D-3 e D+1
    expect($this->textos[1])->toContain('segue em aberto');
});

it('UC-CRREG-23 · régua desligada: a fatura sai no próprio vencimento, como sempre; a régua ligada na 98 não adianta a 99', function () {
    rgmLigar($this->bizA);
    app(ReguaCobrancaConfig::class)->definir($this->bizB, false);
    $daB = rgmAssinatura($this->bizB);

    expect(app(AntecedenciaDoLembrete::class)->antecedencia($this->bizA))->toBe(3);
    expect(app(AntecedenciaDoLembrete::class)->antecedencia($this->bizB))->toBe(0);

    rgmDia($this->bizB, '2031-06-07');
    expect(rgmFatura($daB))->toBeNull();
    rgmDia($this->bizB, '2031-06-10');
    expect(rgmFatura($daB))->not->toBeNull();
    expect($this->textos)->toHaveCount(0);

    // Só depois do vencimento: nada a adiantar. Número absurdo: vale o teto.
    $cfg = app(ReguaCobrancaConfig::class);
    $cfg->definirEtapas($this->bizA, [['fase' => 'apos', 'dias' => 1, 'canais' => ['email'], 'acao' => 'aviso']]);
    expect($cfg->antecedencia($this->bizA))->toBe(0);
    $cfg->definirEtapas($this->bizA, null);
    $cfg->definir($this->bizA, true, null, [2, 300]);
    expect($cfg->antecedencia($this->bizA))->toBe(ReguaCobrancaConfig::ANTECEDENCIA_MAXIMA);
});

it('UC-CRREG-24 · o lembrete da mensalidade leva o Pix da cobrança aberta da fatura, nunca o de cobrança paga nem o de outra empresa', function () {
    rgmLigar($this->bizA);
    $sub = rgmAssinatura($this->bizA);

    rgmDia($this->bizA, '2031-06-07', function () use ($sub) {
        $fatura = (int) rgmFatura($sub)->id;
        rgmCobranca($this->bizA, $fatura, 'emitida', 'PIX-DA-FATURA');
        rgmCobranca($this->bizA, $fatura, 'paga', 'PIX-JA-PAGO');
        rgmCobranca($this->bizB, $fatura, 'emitida', 'PIX-DO-VIZINHO');
    });

    expect($this->textos)->toHaveCount(1);
    expect($this->textos[0])->toContain('Pix copia e cola: PIX-DA-FATURA')
        ->not->toContain('PIX-JA-PAGO')->not->toContain('PIX-DO-VIZINHO');
});

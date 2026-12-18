<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NFSe\Jobs\EnviarNfseAoTomadorJob;
use Modules\NFSe\Mail\NfseAutorizadaMail;
use Modules\NFSe\Models\NfseEmissao;
use Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo;
use Tests\Support\WithSeededTenant;

/**
 * UC-FNFSE-20 · US-FIN-091 CU-BJ-04 — NFS-e autorizada vai ao tomador com PDF + XML e,
 * quando há boleto em aberto, o PDF do boleto, tudo anexado (decisões [W] 2026-12-11 D1/D2/D3/D5).
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('cobrancas') || ! Schema::hasTable('nfse_emissoes')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane nfse-pest.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = (int) DB::table('users')->where('business_id', $this->biz)->value('id');
    $this->local = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    if (! $this->user || ! $this->local) {
        $this->markTestSkipped('Empresa de teste sem usuário ou local no seed.');
    }

    config(['nfse.email_ao_tomador' => true]);
    Storage::fake('local');
    Mail::fake();
    Http::fake([
        'https://nfse.exemplo/*' => Http::response('%PDF-1.4 nfse', 200),
        'https://banco.exemplo/*' => Http::response('%PDF-1.4 boleto', 200),
    ]);

    $this->contato = function (int $biz, string $email, array $extra = []): int {
        $uid = (int) (DB::table('users')->where('business_id', $biz)->value('id') ?: $this->user);

        return (int) DB::table('contacts')->insertGetId(array_merge([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'Tomador NFS-e',
            'email' => $email, 'created_by' => $uid, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    };

    $this->venda = fn (int $contactId): int => (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => $this->local, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $contactId, 'transaction_date' => now(),
        'final_total' => 300.00, 'invoice_no' => 'NFSENV-' . uniqid(), 'created_by' => $this->user,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->cobranca = fn (int $biz, string $tipoOrigem, int $origemId, array $extra = []): int => (int) DB::table('cobrancas')->insertGetId(array_merge([
        'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'emitida',
        'valor_centavos' => 10000, 'vencimento' => '2027-01-10', 'payer_name' => 'Pagador NFS-e',
        'origem_type' => $tipoOrigem, 'origem_id' => $origemId, 'idempotency_key' => 'nfsenv-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    // Sem eventos: o teste chama o job direto; o observer tem teste próprio.
    $this->nota = fn (int $biz, array $extra = []): NfseEmissao => NfseEmissao::withoutEvents(fn () => NfseEmissao::create(array_merge([
        'business_id' => $biz, 'numero' => (string) random_int(1000, 999999), 'competencia' => '2026-12-01',
        'tomador_nome' => 'Tomador NFS-e', 'descricao' => 'Mensalidade', 'valor_servicos' => 300.00,
        'status' => 'emitida', 'pdf_url' => 'https://nfse.exemplo/danfse.pdf', 'xml_retorno' => '<NFSe>ok</NFSe>',
        'idempotency_key' => hash('sha256', uniqid('nfsenv', true)),
    ], $extra)));

    $this->enviar = fn (NfseEmissao $n, ?int $biz = null) => (new EnviarNfseAoTomadorJob($biz ?? (int) $n->business_id, (int) $n->id))
        ->handle(app(BoletosDaVendaParaAnexo::class));

    $this->nomes = fn (NfseAutorizadaMail $m): array => array_map(fn ($a) => $a->as, $m->attachments());
});

it('UC-FNFSE-20 · nota da venda no boleto vai ao e-mail de NF-e com PDF, XML e o boleto em aberto anexados', function () {
    if (! Schema::hasColumn('contacts', 'email_nfe')) {
        $this->markTestSkipped('contacts.email_nfe ausente.');
    }
    $venda = ($this->venda)(($this->contato)($this->biz, 'pessoal@example.test', ['email_nfe' => 'fiscal@example.test']));
    ($this->cobranca)($this->biz, 'sale', $venda, ['nosso_numero' => '111', 'boleto_pdf_url' => 'https://banco.exemplo/111.pdf']);
    ($this->cobranca)($this->biz, 'sale', $venda, ['nosso_numero' => '999', 'status' => 'paga', 'boleto_pdf_url' => 'https://banco.exemplo/999.pdf']);
    $nota = ($this->nota)($this->biz, ['transaction_id' => $venda]);

    ($this->enviar)($nota);

    Mail::assertSent(NfseAutorizadaMail::class, 1);
    Mail::assertSent(NfseAutorizadaMail::class, function (NfseAutorizadaMail $m) use ($nota) {
        return $m->hasTo('fiscal@example.test') && ! $m->hasTo('pessoal@example.test')
            && ($this->nomes)($m) === ["nfse-{$nota->numero}.pdf", "nfse-{$nota->numero}.xml", 'boleto-111.pdf'];
    });
    expect(DB::table('activity_log')->where('log_name', 'nfse.envio')->where('subject_id', $nota->id)
        ->where('event', 'enviada')->exists())->toBeTrue();
});

it('UC-FNFSE-20 · nota da fatura recorrente (achada por metadata.nfse_idempotency) vai só com PDF e XML', function () {
    if (! Schema::hasTable('rb_invoices') || ! Schema::hasColumn('rb_invoices', 'metadata')) {
        $this->markTestSkipped('rb_invoices.metadata ausente.');
    }
    $cliente = ($this->contato)($this->biz, 'assinante@example.test');
    $chave = hash('sha256', uniqid('fatura', true));
    $fatura = (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $this->biz, 'contact_id' => $cliente, 'numero_documento' => 'INV-NFSENV-' . uniqid(),
        'valor' => 300.00, 'status' => 'paid', 'vencimento' => '2026-12-10', 'pago_em' => now(),
        'metadata' => json_encode(['nfse_idempotency' => $chave]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    // Boleto já pago da fatura não vai: o cliente não paga de novo.
    ($this->cobranca)($this->biz, 'invoice', $fatura, ['status' => 'paga', 'boleto_pdf_url' => 'https://banco.exemplo/pago.pdf']);
    $nota = ($this->nota)($this->biz, ['idempotency_key' => $chave]);

    ($this->enviar)($nota);

    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('assinante@example.test')
        && ($this->nomes)($m) === ["nfse-{$nota->numero}.pdf", "nfse-{$nota->numero}.xml"]
        && $m->boletos === []);
});

it('UC-FNFSE-20 · sem e-mail de NF-e vai ao e-mail geral do contato; sem nenhum dos dois não vai e fica registrado', function () {
    $extraVazio = Schema::hasColumn('contacts', 'email_nfe') ? ['email_nfe' => null] : [];
    $venda = ($this->venda)(($this->contato)($this->biz, 'geral@example.test', $extraVazio));
    ($this->enviar)(($this->nota)($this->biz, ['transaction_id' => $venda]));
    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('geral@example.test'));

    // Sem e-mail de NF-e e sem e-mail geral: nada vai, nem para o tomador_email digitado, e o motivo fica no histórico.
    $semEmail = ($this->venda)(($this->contato)($this->biz, '', $extraVazio));
    $nota = ($this->nota)($this->biz, ['transaction_id' => $semEmail, 'tomador_email' => 'digitado@example.test']);
    ($this->enviar)($nota);

    Mail::assertSent(NfseAutorizadaMail::class, 1);
    expect(DB::table('activity_log')->where('log_name', 'nfse.envio')->where('subject_id', $nota->id)
        ->where('event', 'nao_enviada')->where('properties', 'like', '%tomador sem e-mail%')->exists())->toBeTrue();
});

it('UC-FNFSE-20 · o e-mail da nota vai mesmo para quem recusou avisos (D5)', function () {
    if (! Schema::hasColumn('contacts', 'email_consent')) {
        $this->markTestSkipped('contacts.email_consent ausente.');
    }
    $venda = ($this->venda)(($this->contato)($this->biz, 'recusou@example.test', ['email_consent' => 0]));
    ($this->enviar)(($this->nota)($this->biz, ['transaction_id' => $venda]));

    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('recusou@example.test'));
});

it('UC-FNFSE-20 · [T0] boleto, contato e nota de outra empresa nunca entram no e-mail (98 × 99)', function () {
    $venda = ($this->venda)(($this->contato)($this->biz, 'tier0@example.test'));
    // Cobrança da empresa 99 apontando para o mesmo id de venda: não pode ir anexada.
    ($this->cobranca)($this->outra, 'sale', $venda, ['nosso_numero' => '990', 'boleto_pdf_url' => 'https://banco.exemplo/990.pdf']);
    $nota = ($this->nota)($this->biz, ['transaction_id' => $venda]);

    ($this->enviar)($nota);
    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('tier0@example.test') && $m->boletos === []);

    // Job da empresa 98 com o id de uma nota da 99: não acha, não envia.
    $nota99 = ($this->nota)($this->outra, ['tomador_email' => 'outra@example.test']);
    ($this->enviar)($nota99, $this->biz);
    Mail::assertNotSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('outra@example.test'));

    // Venda da 98 cujo contato é da 99: o contato não é lido, nada vai.
    $vendaCruzada = ($this->venda)(($this->contato)($this->outra, 'contato99@example.test'));
    ($this->enviar)(($this->nota)($this->biz, ['transaction_id' => $vendaCruzada]));
    Mail::assertNotSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('contato99@example.test'));
});

it('UC-FNFSE-20 · falha no e-mail não desfaz a nota e fica registrada', function () {
    $venda = ($this->venda)(($this->contato)($this->biz, 'falha@example.test'));
    $nota = ($this->nota)($this->biz, ['transaction_id' => $venda]);
    Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp fora do ar'));

    expect(fn () => ($this->enviar)($nota))->toThrow(\RuntimeException::class, 'smtp fora do ar');

    expect(DB::table('nfse_emissoes')->where('id', $nota->id)->value('status'))->toBe('emitida');
    expect(DB::table('activity_log')->where('log_name', 'nfse.envio')->where('subject_id', $nota->id)
        ->where('event', 'falhou')->exists())->toBeTrue();
});

it('UC-FNFSE-20 · o envio dispara uma vez, na transição para emitida, e só com a chave ligada', function () {
    Bus::fake([EnviarNfseAoTomadorJob::class]);
    $nota = ($this->nota)($this->biz, ['status' => 'processando']);

    $nota->update(['status' => 'emitida']);
    $nota->update(['descricao' => 'Mensalidade ajustada']); // sem transição: não reenvia

    Bus::assertDispatchedTimes(EnviarNfseAoTomadorJob::class, 1);
    Bus::assertDispatched(EnviarNfseAoTomadorJob::class, fn ($j) => $j->businessId === $this->biz && $j->emissaoId === $nota->id);

    config(['nfse.email_ao_tomador' => false]);
    $desligada = ($this->nota)($this->biz, ['status' => 'processando']);
    $desligada->update(['status' => 'emitida']);
    Bus::assertDispatchedTimes(EnviarNfseAoTomadorJob::class, 1);
});

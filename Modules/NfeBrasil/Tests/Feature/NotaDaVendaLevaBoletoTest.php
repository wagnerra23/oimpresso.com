<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Events\NFeAutorizada;
use Modules\NfeBrasil\Listeners\EnviarDanfePorEmail;
use Modules\NfeBrasil\Mail\DanfeNotaFiscalMail;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\DanfeService;
use Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo;
use Tests\Support\WithSeededTenant;

/**
 * UC-FNFE-83 · US-FIN-091 — a NF-e da VENDA vai ao cliente da venda com DANFE + XML + boletos anexados.
 *
 * Decisões [W] 2026-12-11: "sempre que envia a nota e for boleto vai junto" · anexo · nada que expire ·
 * o e-mail da nota vai sempre (D5). Cobre CU-BJ-02 (anexos), CU-BJ-05 (CNAB lido do arquivo da empresa),
 * CU-BJ-11 (boleto sem PDF vai pela linha digitável) e CU-BJ-12 (Tier 0).
 *
 * Antes: o listener achava o cliente em rb_invoices pelo transaction_id — na nota de venda isso é o id
 * da venda, então o e-mail ia para ninguém (ou para o cliente da fatura de mesmo número).
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('cobrancas') || ! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane nfebrasil-pest.');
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

    config(['nfebrasil.email_danfe_on_autorizada' => true]);
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    Mail::fake();
    Http::fake(['https://banco.exemplo/*' => Http::response('%PDF-1.4 boleto-gateway', 200)]);

    $this->contato = function (int $biz, string $email, array $extra = []): int {
        $uid = (int) (DB::table('users')->where('business_id', $biz)->value('id') ?: $this->user);

        return (int) DB::table('contacts')->insertGetId(array_merge([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente nota+boleto',
            'email' => $email, 'created_by' => $uid, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    };

    $this->venda = fn (int $contactId): int => (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => $this->local, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $contactId, 'transaction_date' => now(),
        'final_total' => 300.00, 'invoice_no' => 'NFBOL-' . uniqid(), 'created_by' => $this->user,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->cobranca = fn (int $biz, int $vendaId, array $extra = []): int => (int) DB::table('cobrancas')->insertGetId(array_merge([
        'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'emitida',
        'valor_centavos' => 10000, 'vencimento' => '2027-01-10', 'payer_name' => 'Pagador nota+boleto',
        'origem_type' => 'sale', 'origem_id' => $vendaId, 'idempotency_key' => 'nfbol-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    $this->emissao = fn (int $vendaId, ?string $origem = 'venda'): NfeEmissao => NfeEmissao::create([
        'business_id' => $this->biz, 'transaction_id' => $vendaId, 'modelo' => '55', 'serie' => '1',
        'numero' => random_int(100000, 999999), 'chave_44' => '4227' . str_pad((string) random_int(1, 99999999), 40, '0', STR_PAD_LEFT),
        'status' => 'autorizada', 'cstat' => '100', 'xml_path' => null, 'valor_total' => 300.00, 'emitido_em' => now(),
        'metadata' => $origem === null ? null : ['origem' => $origem],
    ]);

    $this->enviar = function (NfeEmissao $e): void {
        $danfe = \Mockery::mock(DanfeService::class);
        $danfe->shouldReceive('lerOuGerar')->andReturn('%PDF-1.4 danfe');
        (new EnviarDanfePorEmail($danfe))->handle(new NFeAutorizada($e));
    };

    $this->nomesDosAnexos = fn (DanfeNotaFiscalMail $m): array => array_map(fn ($a) => $a->as, $m->attachments());
});

afterEach(fn () => \Mockery::close());

it('UC-FNFE-83 · nota da venda vai ao cliente da venda com DANFE, XML e os boletos em aberto anexados', function () {
    $cliente = ($this->contato)($this->biz, 'cliente-venda@example.test');
    $venda = ($this->venda)($cliente);
    $path = "cnab-boletos/biz-{$this->biz}/parcela-1.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 boleto-cnab');
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '111', 'vencimento' => '2027-01-10',
        'payload_gateway' => json_encode(['boleto_pdf_path' => $path]), 'linha_digitavel' => '00190.00009 11111']);
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '222', 'vencimento' => '2027-02-10',
        'boleto_pdf_url' => 'https://banco.exemplo/b/222.pdf', 'linha_digitavel' => '00190.00009 22222']);
    // Já paga e cancelada não vão: o cliente não deve pagar de novo.
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '333', 'status' => 'paga', 'boleto_pdf_url' => 'https://banco.exemplo/b/333.pdf']);
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '444', 'status' => 'cancelada', 'boleto_pdf_url' => 'https://banco.exemplo/b/444.pdf']);

    $emissao = ($this->emissao)($venda);
    ($this->enviar)($emissao);

    Mail::assertSent(DanfeNotaFiscalMail::class, function (DanfeNotaFiscalMail $m) use ($emissao) {
        $nomes = ($this->nomesDosAnexos)($m);
        $pdfs = array_column($m->boletos, 'pdf', 'nome');

        return $m->hasTo('cliente-venda@example.test')
            && $nomes === ["{$emissao->chave_44}.pdf", "{$emissao->chave_44}.xml", 'boleto-111.pdf', 'boleto-222.pdf']
            && $pdfs === ['boleto-111.pdf' => '%PDF-1.4 boleto-cnab', 'boleto-222.pdf' => '%PDF-1.4 boleto-gateway'];
    });
});

it('UC-FNFE-83 · boleto sem PDF vai pela linha digitável no corpo, e a nota vai mesmo assim', function () {
    $venda = ($this->venda)(($this->contato)($this->biz, 'sem-pdf@example.test'));
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '555', 'linha_digitavel' => '23790.12345 55555']);

    ($this->enviar)(($this->emissao)($venda));

    Mail::assertSent(DanfeNotaFiscalMail::class, function (DanfeNotaFiscalMail $m) {
        $corpo = implode("\n", $m->content()->with['linhas']);

        return count($m->attachments()) === 2
            && str_contains($corpo, 'Linha digitável: 23790.12345 55555')
            && str_contains($corpo, 'PDF indisponível');
    });
});

it('UC-FNFE-83 · o e-mail da nota vai mesmo para quem recusou avisos por e-mail (D5)', function () {
    if (! Schema::hasColumn('contacts', 'email_consent')) {
        $this->markTestSkipped('contacts.email_consent ausente.');
    }
    $venda = ($this->venda)(($this->contato)($this->biz, 'recusou@example.test', ['email_consent' => 0]));
    ($this->cobranca)($this->biz, $venda, ['boleto_pdf_url' => 'https://banco.exemplo/b/666.pdf', 'nosso_numero' => '666']);

    ($this->enviar)(($this->emissao)($venda));

    Mail::assertSent(DanfeNotaFiscalMail::class, fn (DanfeNotaFiscalMail $m) => $m->hasTo('recusou@example.test') && count($m->boletos) === 1);
});

it('UC-FNFE-83 · [T0] boleto de outra empresa, ou arquivo CNAB fora da pasta da empresa, nunca vai anexado', function () {
    $venda = ($this->venda)(($this->contato)($this->biz, 'tier0@example.test'));
    // Cobrança da empresa 99 apontando para o mesmo id de venda.
    ($this->cobranca)($this->outra, $venda, ['nosso_numero' => '990', 'boleto_pdf_url' => 'https://banco.exemplo/b/990.pdf']);
    // Cobrança da 98 cujo caminho aponta para a pasta da 99.
    $alheio = "cnab-boletos/biz-{$this->outra}/alheio.pdf";
    Storage::disk('local')->put($alheio, '%PDF-1.4 da-outra-empresa');
    ($this->cobranca)($this->biz, $venda, ['nosso_numero' => '777', 'payload_gateway' => json_encode(['boleto_pdf_path' => $alheio])]);

    ($this->enviar)(($this->emissao)($venda));

    Mail::assertSent(DanfeNotaFiscalMail::class, function (DanfeNotaFiscalMail $m) {
        return array_column($m->boletos, 'nome') === ['boleto-777.pdf']
            && $m->boletos[0]['pdf'] === null
            && count($m->attachments()) === 2;
    });
});

it('UC-FNFE-83 · nota de fatura recorrente (ou anterior, sem marca) não procura boleto de venda', function () {
    $cliente = ($this->contato)($this->biz, 'fatura@example.test');

    $boletos = \Mockery::mock(BoletosDaVendaParaAnexo::class);
    $boletos->shouldNotReceive('daVenda');
    $danfe = \Mockery::mock(DanfeService::class);
    $danfe->shouldReceive('lerOuGerar')->andReturn('%PDF-1.4 danfe');

    foreach (['fatura', null] as $origem) {
        $venda = ($this->venda)($cliente); // uma nota por venda (nfe_emissoes_biz_tx_unique)
        ($this->cobranca)($this->biz, $venda, ['boleto_pdf_url' => 'https://banco.exemplo/b/888.pdf']);
        (new EnviarDanfePorEmail($danfe, $boletos))->handle(new NFeAutorizada(($this->emissao)($venda, $origem)));
    }

    // O cliente da venda não recebe a nota pelo caminho da fatura.
    Mail::assertNotSent(DanfeNotaFiscalMail::class, fn (DanfeNotaFiscalMail $m) => $m->hasTo('fatura@example.test'));
});

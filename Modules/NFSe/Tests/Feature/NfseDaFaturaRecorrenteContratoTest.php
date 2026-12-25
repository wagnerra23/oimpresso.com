<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Listeners\EmitirNfseDaMensalidadeVivaFibro;
use Modules\NfeBrasil\Listeners\EmitirNFeAoReceberPagamento;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Listeners\EmitirNfseDaFaturaRecorrente;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\NotaDaFatura;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-RECURRINGBILLING-004 — fatura recorrente paga emite a nota que a assinatura (ou o plano) manda.
 *
 * Contrato: `rb_subscriptions.metadata.nota` sobrepõe o plano; sem plano e sem nota = nada.
 * O resolvedor único (NotaDaFatura) serve a NFS-e (este listener) e a NF-e ao receber.
 * NFS-e só DESPACHADA (Bus::fake): nunca chega à prefeitura. Tenant 98 (ADR 0358), adversário 99,
 * tudo em transação revertida.
 */
beforeEach(function () {
    foreach (['rb_plans', 'rb_subscriptions', 'rb_invoices', 'contacts', 'nfse_provider_configs', 'nfse_emissoes'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode as migrations (ADR 0358).");
        }
    }
    $this->biz = (int) $this->seededTenant()->id;
    config(['fiscal.nfse_fatura_recorrente_business_ids' => [$this->biz], 'nfebrasil.auto_emission_on_invoice_paid' => false]);
    Bus::fake([EmitirNfseJob::class]);
    nfrConfig($this->biz);
});

afterEach(function () {
    config(['fiscal.nfse_fatura_recorrente_business_ids' => [], 'nfebrasil.auto_emission_on_invoice_paid' => false]);
    \Mockery::close();
});

function nfrConfig(int $biz, ?float $aliquota = 0.02): void
{
    DB::table('nfse_provider_configs')->where('business_id', $biz)->delete();
    DB::table('nfse_provider_configs')->insert([
        'business_id' => $biz, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707',
        'serie_default' => '1', 'lc116_codigo_default' => '1.05', 'aliquota_iss' => $aliquota,
        'ambiente' => 'homologacao', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** CPF fictício válido, gerado na hora (nenhum documento real no repositório). */
function nfrCpf(): string
{
    $d = array_map('intval', str_split((string) random_int(100_000_000, 999_999_999)));
    foreach ([10, 11] as $peso) {
        $soma = 0;
        foreach ($d as $i => $n) {
            $soma += $n * ($peso - $i);
        }
        $d[] = ($soma * 10) % 11 % 10;
    }

    return implode('', $d);
}

/**
 * Plano (opcional) → assinatura (com metadata opcional) → fatura paga. Devolve [numero, faturaId].
 *
 * @param  array<string, mixed>  $metadata
 * @return array{0: string, 1: int}
 */
function nfrFatura(int $biz, ?string $fiscalType, array $metadata = [], ?string $servicoPlano = '17.01'): array
{
    $user = DB::table('users')->where('business_id', $biz)->value('id');
    if (! $user) {
        test()->markTestSkipped("Empresa {$biz} sem usuário no seed.");
    }
    $cpf = nfrCpf();
    $contato = DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'created_by' => $user, 'type' => 'customer', 'name' => 'Cliente Honorários',
        'tax_number' => substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9), 'email' => 'honorarios@example.test', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $plano = $fiscalType === null ? null : Plan::create([
        'business_id' => $biz, 'name' => 'Plano NFR '.$fiscalType, 'slug' => 'plano-nfr-'.uniqid(), 'valor' => 300.00,
        'ciclo' => 'monthly', 'ativo' => true, 'fiscal_type' => $fiscalType, 'fiscal_servico' => $servicoPlano,
        'descricao_curta' => 'Assessoria de {mes} de {ano}',
    ]);
    $sub = Subscription::create([
        'business_id' => $biz, 'plan_id' => $plano?->id, 'contact_id' => $contato, 'status' => 'active',
        'start_date' => now()->toDateString(), 'next_due_date' => now()->addMonth()->toDateString(),
        'metadata' => $metadata + ($plano === null ? ['valor' => 300.00, 'ciclo' => 'monthly'] : []),
    ]);
    $numero = 'RB-NFR-'.uniqid();
    $fatura = Invoice::create([
        'business_id' => $biz, 'subscription_id' => $sub->id, 'contact_id' => $contato, 'numero_documento' => $numero,
        'valor' => 300.00, 'status' => 'paid', 'vencimento' => '2026-12-10', 'pago_em' => '2026-12-12 10:00:00',
    ]);

    test()->cpf = $cpf;

    return [$numero, (int) $fatura->id];
}

function nfrPagar(int $biz, string $numero): void
{
    app(EmitirNfseDaFaturaRecorrente::class)->handle(new InvoicePaid($biz, $numero, 300.00, '2026-12-12'));
}

function nfrMeta(int $faturaId): array
{
    return json_decode((string) DB::table('rb_invoices')->where('id', $faturaId)->value('metadata'), true) ?: [];
}

it('UC-RB-NFSE-01 · plano nfse: a fatura paga despacha UMA NFS-e com o serviço e a descrição do plano', function () {
    [$numero, $id] = nfrFatura($this->biz, 'nfse');
    nfrPagar($this->biz, $numero);

    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    $p = Bus::dispatched(EmitirNfseJob::class)->first()->payload;
    expect($p->businessId)->toBe($this->biz)
        ->and($p->lc116Codigo)->toBe('17.01')
        ->and($p->descricao)->toBe('Assessoria de dezembro de 2026 — fatura '.$numero)
        ->and($p->tomadorCpf)->toBe($this->cpf)
        ->and($p->aliquotaIss)->toBe(0.02)
        ->and(nfrMeta($id)['nfse_idempotency'] ?? null)->toBe($p->idempotencyKey())
        ->and(nfrMeta($id)['nfse_despachada_em'] ?? null)->not->toBeNull();
});

it('UC-RB-NFSE-02 · a nota da assinatura sobrepõe o plano (plano nfe → assinatura nfse 17.14) e a NF-e 55 não sai', function () {
    [$numero] = nfrFatura($this->biz, 'nfe', ['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Honorários {mes}/{ano} — {cliente}']]);

    $r = app(NotaDaFatura::class)->daFatura($this->biz, $numero);
    expect($r['tipo'])->toBe('nfse')->and($r['origem'])->toBe('assinatura')->and($r['servico'])->toBe('17.14');

    nfrPagar($this->biz, $numero);
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    $p = Bus::dispatched(EmitirNfseJob::class)->first()->payload;
    expect($p->lc116Codigo)->toBe('17.14')
        ->and($p->descricao)->toBe('Honorários dezembro/2026 — Cliente Honorários — fatura '.$numero);

    // A NF-e de produto, ligada nas duas camadas, NÃO emite: o resolvedor diz nfse.
    config(['nfebrasil.auto_emission_on_invoice_paid' => true]);
    NfeBusinessConfig::updateOrCreate(['business_id' => $this->biz], ['auto_emission_enabled' => true, 'tributacao_default' => ['ncm_default' => '49111090']]);
    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');
    (new EmitirNFeAoReceberPagamento($svc))->handle(new InvoicePaid($this->biz, $numero, 300.00, '2026-12-12'));
});

it('UC-RB-NFSE-02b · assinatura marcada "none" sobre plano nfse não emite nada', function () {
    [$numero, $id] = nfrFatura($this->biz, 'nfse', ['nota' => ['tipo' => 'none']]);
    nfrPagar($this->biz, $numero);

    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(nfrMeta($id))->not->toHaveKey('nfse_despachada_em');
});

it('UC-RB-NFSE-03 · sem plano e sem nota: nem NFS-e nem NF-e 55 (antes saía NF-e como avulsa)', function () {
    [$numero, $id] = nfrFatura($this->biz, null);
    expect(app(NotaDaFatura::class)->daFatura($this->biz, $numero)['tipo'])->toBe('none');

    nfrPagar($this->biz, $numero);
    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(nfrMeta($id))->not->toHaveKey('nfse_pendente_desde');

    config(['nfebrasil.auto_emission_on_invoice_paid' => true]);
    NfeBusinessConfig::updateOrCreate(['business_id' => $this->biz], ['auto_emission_enabled' => true, 'tributacao_default' => ['ncm_default' => '49111090']]);
    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');
    (new EmitirNFeAoReceberPagamento($svc))->handle(new InvoicePaid($this->biz, $numero, 300.00, '2026-12-12'));
});

it('UC-RB-NFSE-03b · sem plano, com nota nfse na assinatura: emite com o serviço da assinatura', function () {
    [$numero] = nfrFatura($this->biz, null, ['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Honorários de {mes}']]);
    nfrPagar($this->biz, $numero);

    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    expect(Bus::dispatched(EmitirNfseJob::class)->first()->payload->lc116Codigo)->toBe('17.14');
});

it('UC-RB-NFSE-04 · webhook repetido não emite a segunda NFS-e da mesma fatura', function () {
    [$numero] = nfrFatura($this->biz, 'nfse');
    nfrPagar($this->biz, $numero);
    nfrPagar($this->biz, $numero);
    nfrPagar($this->biz, $numero);

    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
});

it('UC-RB-NFSE-05 · sem alíquota na config não emite nem marca despachada; o reprocessamento emite depois de configurar', function () {
    nfrConfig($this->biz, null);
    [$numero, $id] = nfrFatura($this->biz, 'nfse');
    nfrPagar($this->biz, $numero);

    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(nfrMeta($id))->not->toHaveKey('nfse_despachada_em')->and(nfrMeta($id))->toHaveKey('nfse_pendente_desde');

    nfrConfig($this->biz, 0.03);
    expect(app(EmitirNfseDaFaturaRecorrente::class)->reprocessarPendentes($this->biz))->toBe(1);
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    expect(nfrMeta($id))->not->toHaveKey('nfse_pendente_desde')
        ->and(app(EmitirNfseDaFaturaRecorrente::class)->reprocessarPendentes($this->biz))->toBe(0);
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
});

it('UC-RB-NFSE-06 · flag desligada para a empresa: nada sai', function () {
    config(['fiscal.nfse_fatura_recorrente_business_ids' => []]);
    [$numero, $id] = nfrFatura($this->biz, 'nfse');
    nfrPagar($this->biz, $numero);

    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(nfrMeta($id))->toBe([]);
});

it('UC-RB-NFSE-07 · [T0] isolamento 98×99: fatura da 99 não é achada pelo evento da 98, e a 99 sem flag não emite', function () {
    nfrConfig(99);
    [$numero99, $id99] = nfrFatura(99, 'nfse');

    nfrPagar($this->biz, $numero99);          // evento da 98 com documento da 99
    app(EmitirNfseDaFaturaRecorrente::class)->handle(new InvoicePaid(99, $numero99, 300.00, '2026-12-12')); // 99 fora da flag
    expect(app(NotaDaFatura::class)->daFatura($this->biz, $numero99))->toBeNull();

    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(nfrMeta($id99))->toBe([]);
});

it('UC-RB-NFSE-08 · VivaFibro intacta: assinatura de origem vivafibro sai UMA vez, pelo listener da VivaFibro', function () {
    if (! Schema::hasTable('assoc_associacoes')) {
        $this->markTestSkipped('Exige as migrations do Modules/Associacoes.');
    }
    config(['vivafibro.empresa_vendedora' => $this->biz]);
    [$numero, $id] = nfrFatura($this->biz, 'nfse', ['origem' => 'vivafibro', 'associacao_id' => 0]);

    nfrPagar($this->biz, $numero);
    Bus::assertNotDispatched(EmitirNfseJob::class); // o genérico ignora vivafibro

    app(EmitirNfseDaMensalidadeVivaFibro::class)->handle(new InvoicePaid($this->biz, $numero, 300.00, '2026-12-12'));
    nfrPagar($this->biz, $numero);
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    expect(Bus::dispatched(EmitirNfseJob::class)->first()->payload->descricao)->toContain((string) config('vivafibro.nfse.descricao'))
        ->and(nfrMeta($id)['nfse_despachada_em'] ?? null)->not->toBeNull();
});

it('UC-RBCTR-40 · o número do pedido do cliente sai na descrição da nota; sem pedido, a descrição é a de sempre', function () {
    [$a, $fa] = nfrFatura($this->biz, 'nfse');
    [$b] = nfrFatura($this->biz, 'nfse');
    DB::table('rb_invoices')->where('id', $fa)->update(['metadata' => json_encode(['pedido_do_cliente' => 'PC-778'])]);
    nfrPagar($this->biz, $a);
    nfrPagar($this->biz, $b);
    $descricoes = Bus::dispatched(EmitirNfseJob::class)->map(fn ($job) => $job->payload->descricao)->all();
    expect($descricoes)->toBe(["Assessoria de dezembro de 2026 — fatura {$a} — pedido PC-778", "Assessoria de dezembro de 2026 — fatura {$b}"]);
});

it('UC-RBCTR-58 · cliente com o documento só no cadastro em página inteira: a nota e o boleto saem com ele', function () {
    [$numero, $id] = nfrFatura($this->biz, 'nfse');
    $contato = (int) DB::table('rb_invoices')->where('id', $id)->value('contact_id');
    DB::table('contacts')->where('id', $contato)->update(['tax_number' => null, 'cpf_cnpj' => $this->cpf]);
    nfrPagar($this->biz, $numero);
    expect(Bus::dispatched(EmitirNfseJob::class)->first()->payload->tomadorCpf)->toBe($this->cpf);
    $boleto = \Modules\PaymentGateway\Services\PagadorDoBoleto::completar(new \Modules\PaymentGateway\Dto\EmitirCobrancaInput(businessId: $this->biz, contactId: $contato, valorCentavos: 100, vencimento: new \DateTimeImmutable('2031-01-10'), descricao: 'x', idempotencyKey: 'x'));
    expect($boleto->meta['payer_cpf_cnpj'])->toBe($this->cpf);
});

<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-83 UC-RBFAT-08 UC-RBFAT-18 UC-RBFAT-19 UC-FNFSE-20 UC-CIDX-51 UC-RBSUB-13

use App\Contracts\Jana\MensalidadeParaCriar;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\DTO\NfseResultado;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Jobs\EnviarNfseAoTomadorJob;
use Modules\NFSe\Mail\NfseAutorizadaMail;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\Jana\AssinaturaNovaDaJana;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Services\NotaDaFatura;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A mensalidade com NFS-e de ponta a ponta, numa história só (pedido [W] 2026-12-18).
 *
 * Um cliente que o Delphi já cobrou em dezembro/2026 passa para a Recorrência:
 *   1. a Jana monta o rascunho (UC-JUNICA-83) e pula dezembro, que o legado já cobrou;
 *   2. a pessoa salva pelo drawer e o drawer mostra o bloco "Nota fiscal" (UC-RBSUB-13);
 *   3. o gerador faz a fatura de janeiro/2027, uma por competência (UC-RBFAT-08);
 *   4. o boleto é pago (CobrancaPaga → fatura paga → InvoicePaid) e sai UMA NFS-e, pelo provedor
 *      falso deste teste, nunca pela prefeitura (UC-RBFAT-18);
 *   5. a nota autorizada vai ao e-mail de NF-e do tomador; sem ele, ao e-mail geral (UC-FNFSE-20);
 *   6. pagamento repetido, InvoicePaid reemitido e o job rodado de novo não fazem segunda nota (UC-RBFAT-19);
 *   7. a ficha do cliente mostra a mensalidade e a NFS-e emitida da fatura (UC-CIDX-51);
 *   8. a empresa 99 não vê nada da 98 em nenhum desses pontos [T0].
 *
 * Números à mão: hoje 15/12/2026, "todo dia 20" daria 20/12/2026; o Delphi tem título do cliente em
 * 12/2026, então a primeira cobrança vai a 20/01/2027. Valor 150,00 → fatura 150,00, NFS-e 150,00,
 * cobrança de 15.000 centavos. Serviço LC 116 1.05, Tubarão/SC (IBGE 4218707), homologação.
 *
 * Flags ligadas SÓ neste teste (em produção seguem desligadas): marcar fatura paga pela cobrança,
 * NFS-e da fatura recorrente para a empresa 98, e-mail da nota ao tomador.
 * Tenant 98 contra o 99 (ADR 0358), tudo em transação desfeita. ⚠️ SKIP fora do MySQL (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real da Recorrência, da NFS-e e da Jana (MySQL).');
    }
    foreach (['jana_rascunhos', 'rb_subscriptions', 'rb_invoices', 'cobrancas', 'nfse_emissoes', 'nfse_provider_configs', 'fin_titulos'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode as migrations (ADR 0358).");
        }
    }
    $this->travelTo('2026-12-15 09:00:00');
    $this->b98 = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();
    $this->biz = (int) $this->b98->id;
    $this->vizinho = (int) $this->b99->id;

    // Pacote liberado para as duas: o isolamento provado aqui é de DADO, não de pacote.
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    $perms = ['customer.view', 'recurringbilling.access', 'recurringbilling.subscriptions.manage'];
    $this->u98 = $this->usuarioComPermissoes($perms, $this->b98);
    $this->u99 = $this->usuarioComPermissoes($perms, $this->b99);

    config([
        'recurringbilling.marcar_fatura_paga_por_cobranca' => true,
        'fiscal.nfse_fatura_recorrente_business_ids' => [$this->biz],
        'nfse.email_ao_tomador' => true,
        'nfebrasil.auto_emission_on_invoice_paid' => false,
    ]);
    Bus::fake([EmitirNfseJob::class, EnviarNfseAoTomadorJob::class]);
    Mail::fake();
    Storage::fake('local');
    Http::fake(['https://nfse.exemplo/*' => Http::response('%PDF-1.4 nfse', 200)]);

    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfse_provider_configs')->insert([
        'business_id' => $this->biz, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707',
        'serie_default' => '1', 'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.02,
        'ambiente' => 'homologacao', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Certificado A1 "ativo" sem arquivo: a validação passa e o provedor falso não precisa dele.
    $cert = (new NfeCertificado())->forceFill(['business_id' => $this->biz, 'valido_ate' => now()->addYear(), 'ativo' => true]);
    $this->partialMock(CertificadoService::class, function ($m) use ($cert) {
        $m->shouldReceive('certificadoAtivo')->andReturnUsing(fn (int $biz) => $biz === $this->biz ? $cert : null);
        $m->shouldReceive('carregarCertificado')->andThrow(new \RuntimeException('sem arquivo no teste'));
    });

    // Provedor falso: conta as chamadas; a prefeitura nunca é chamada.
    $this->provedor = new class implements NfseProviderInterface {
        public int $chamadas = 0;

        public function emitir(NfseEmissaoPayload $payload): NfseResultado
        {
            $this->chamadas++;

            return NfseResultado::sucesso('2027000123', 'PROT-E2E', 'COD-E2E', 'https://nfse.exemplo/danfse.pdf', '<NFSe>homologacao</NFSe>');
        }

        public function consultar(string $protocolo): NfseResultado
        {
            return NfseResultado::erro('não usado');
        }

        public function cancelar(string $numero, string $motivo): bool
        {
            return false;
        }
    };
});

function ppaComoEmpresa($user): void
{
    test()->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user.id' => $user->id, 'business.id' => (int) $user->business_id]);
}

/** CPF fictício válido, gerado na hora (nenhum documento real no repositório). */
function ppaCpf(): string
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

it('UC-RBFAT-18 · mensalidade com NFS-e de ponta a ponta: UC-JUNICA-83 → UC-RBSUB-13 → UC-RBFAT-08 → UC-RBFAT-18 → UC-FNFSE-20 → UC-RBFAT-19 → UC-CIDX-51 [T0]', function () {
    $nome = 'Mensalista E2E '.uniqid();
    $owner = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');
    $cpf = ppaCpf();
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => $nome,
        'mobile' => '', 'contact_id' => 'PPA-'.uniqid(), 'tax_number' => $cpf, 'email' => 'geral@example.test',
        'email_nfe' => 'fiscal@example.test', 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
    // O Delphi já cobrou dezembro/2026 deste cliente (o importador grava metadata.legacy_source).
    DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => 'PPA-'.substr(uniqid(), -8), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_id' => $cliente, 'valor_total' => 150, 'valor_aberto' => 150, 'emissao' => '2026-12-01',
        'vencimento' => '2026-12-20', 'competencia_mes' => '2026-12', 'origem' => 'manual',
        'metadata' => json_encode(['legacy_source' => 'wr-comercial-delphi', 'legacy_id' => 'PPA']),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);

    // ── 1. UC-JUNICA-83 · a Jana monta o rascunho e pula o mês que o Delphi já cobrou ───────────
    $pedido = ['cliente' => $nome, 'valor' => '150,00', 'dia' => 20,
        'nota' => ['tipo' => 'nfse', 'servico' => '1.05', 'descricao' => 'Licença de uso {mes}/{ano} — {cliente}']];
    $r = app(MensalidadeParaCriar::class)->guardar($this->u98, $this->biz, $pedido);
    expect($r['ok'])->toBeTrue()
        ->and($r['aviso'])->toContain('12/2026')->and($r['aviso'])->toContain('20/01/2027');
    $rascunho = app(AssinaturaNovaDaJana::class)->paraTela($this->biz, (int) $this->u98->id, $r['id']);
    expect($rascunho['data_proxima_cobranca'])->toBe('2027-01-20')
        ->and($rascunho['valor'])->toBe(150.0)
        ->and($rascunho['nota'])->toBe(['tipo' => 'nfse', 'servico' => '1.05', 'descricao' => 'Licença de uso {mes}/{ano} — {cliente}']);
    // [T0] a 99 não acha o cliente da 98.
    expect(app(MensalidadeParaCriar::class)->guardar($this->u99, $this->vizinho, $pedido)['ok'])->toBeFalse();

    // ── 2. o usuário confirma pelo drawer (store de sempre) e o rascunho fecha ───────────────────
    ppaComoEmpresa($this->u98);
    $dados = collect($rascunho)->except(['id', 'contact_name'])->all();
    $req = StoreAssinaturaRequest::create('/recurring-billing', 'POST', $dados + ['rascunho_id' => $r['id']]);
    $req->setUserResolver(fn () => $this->u98);
    $req->setRedirector(app('redirect'));
    $req->setContainer(app())->validateResolved();
    (new RecurringBillingController(new SubscriptionRepository()))->store($req);

    expect(DB::table('jana_rascunhos')->where('id', $r['id'])->value('estado'))->toBe('salvo');
    // SUPERADMIN: o teste lê a assinatura do tenant dado.
    $sub = Subscription::withoutGlobalScopes()->where('business_id', $this->biz)->where('contact_id', $cliente)->sole();
    // UC-RBSUB-13 · o bloco "Nota fiscal" do drawer mostra a nota da própria assinatura.
    expect(SubscriptionIndexPresenter::toDrawerPayload($sub)['fiscal'])->toMatchArray([
        'type' => 'nfse', 'origem' => 'assinatura', 'servico' => '1.05',
        'nota' => ['tipo' => 'nfse', 'servico' => '1.05', 'descricao' => 'Licença de uso {mes}/{ano} — {cliente}'],
    ]);

    // ── 3. UC-RBFAT-08 · o gerador faz a fatura de janeiro, uma por competência ──────────────────
    $this->travelTo('2027-01-20 06:00:00');
    expect(app(InvoiceGeneratorService::class)->run($this->biz, '2027-01-20')['generated'])->toBe(1);
    app(InvoiceGeneratorService::class)->run($this->biz, '2027-01-20');
    $faturas = DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub->id)->get();
    expect($faturas)->toHaveCount(1);
    $fatura = $faturas->first();
    expect((float) $fatura->valor)->toBe(150.0)
        ->and(substr((string) $fatura->vencimento, 0, 10))->toBe('2027-01-20')
        ->and($fatura->status)->toBe('open');
    // Nenhuma cobrança dupla no mesmo mês: dezembro é do Delphi, a Recorrência começa em janeiro.
    expect(DB::table('rb_invoices')->where('business_id', $this->biz)->where('contact_id', $cliente)
        ->where('vencimento', '<', '2027-01-01')->count())->toBe(0);

    // ── 4. UC-RBFAT-18 · o boleto é pago e sai UMA NFS-e, pelo provedor falso ───────────────────
    $cobranca = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->biz, 'tipo' => 'boleto', 'status' => 'paga',
        'valor_centavos' => 15000, 'valor_pago_centavos' => 15000, 'vencimento' => '2027-01-20', 'paga_em' => '2027-01-20 10:00:00',
        'contact_id' => $cliente, 'descricao' => 'Mensalidade E2E', 'nosso_numero' => '555', 'boleto_pdf_url' => 'https://banco.exemplo/555.pdf',
        'idempotency_key' => uniqid('ppa', true), 'origem_type' => 'invoice', 'origem_id' => $fatura->id, 'forma_pagamento' => 'boleto',
        'created_at' => now(), 'updated_at' => now()]);
    $paga = fn () => event(new CobrancaPaga($cobranca, $this->biz, 15000, new DateTimeImmutable('2027-01-20 10:00:00'),
        'boleto', new DateTimeImmutable(), null, 'invoice', (int) $fatura->id));
    $paga();

    expect(DB::table('rb_invoices')->where('id', $fatura->id)->value('status'))->toBe('paid');
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    $job = Bus::dispatched(EmitirNfseJob::class)->first();
    $p = $job->payload;
    expect($p->businessId)->toBe($this->biz)
        ->and($p->lc116Codigo)->toBe('1.05')
        ->and($p->valorServicos)->toBe(150.0)
        ->and($p->ambiente)->toBe('homologacao')
        ->and($p->tomadorCpf)->toBe($cpf)
        ->and($p->descricao)->toBe("Licença de uso janeiro/2027 — {$nome} — fatura {$fatura->numero_documento}");
    expect(app(NotaDaFatura::class)->daFatura($this->vizinho, (string) $fatura->numero_documento))->toBeNull(); // [T0]

    $job->handle($this->provedor);
    $nota = DB::table('nfse_emissoes')->where('business_id', $this->biz)->where('idempotency_key', $p->idempotencyKey())->sole();
    expect($nota->status)->toBe('emitida')->and($nota->numero)->toBe('2027000123')->and($this->provedor->chamadas)->toBe(1);

    // ── 5. UC-FNFSE-20 · a nota autorizada vai ao e-mail de NF-e do tomador ─────────────────────
    Bus::assertDispatchedTimes(EnviarNfseAoTomadorJob::class, 1);
    $enviar = fn () => (new EnviarNfseAoTomadorJob($this->biz, (int) $nota->id))->handle(app(BoletosDaVendaParaAnexo::class));
    $enviar();
    // O boleto da fatura já está pago: não vai anexo (o cliente não paga de novo).
    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('fiscal@example.test')
        && ! $m->hasTo('geral@example.test')
        && array_map(fn ($a) => $a->as, $m->attachments()) === ['nfse-2027000123.pdf', 'nfse-2027000123.xml']);
    // Sem e-mail de NF-e, vai ao e-mail geral.
    DB::table('contacts')->where('id', $cliente)->update(['email_nfe' => null]);
    $enviar();
    Mail::assertSent(NfseAutorizadaMail::class, fn (NfseAutorizadaMail $m) => $m->hasTo('geral@example.test'));

    // ── 6. UC-RBFAT-19 · pagamento repetido e evento reemitido não fazem segunda nota ───────────
    $paga();
    event(new InvoicePaid($this->biz, (string) $fatura->numero_documento, 150.0, '2027-01-20'));
    event(new InvoicePaid($this->vizinho, (string) $fatura->numero_documento, 150.0, '2027-01-20')); // [T0]
    $job->handle($this->provedor);
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    expect($this->provedor->chamadas)->toBe(1)
        ->and(DB::table('nfse_emissoes')->where('business_id', $this->biz)->where('idempotency_key', $p->idempotencyKey())->count())->toBe(1)
        ->and(DB::table('nfse_emissoes')->where('business_id', $this->vizinho)->where('idempotency_key', $p->idempotencyKey())->count())->toBe(0);

    // ── 7. UC-CIDX-51 · a ficha do cliente mostra a mensalidade com a NFS-e emitida ─────────────
    $ficha = $this->actingAs($this->u98)
        ->withSession(['user.business_id' => $this->biz, 'user.id' => $this->u98->id, 'business.id' => $this->biz])
        ->getJson("/cliente/{$cliente}/mensalidades-json")->assertOk()->json();
    expect($ficha['disponivel'])->toBeTrue()->and($ficha['assinaturas'])->toHaveCount(1);
    $linha = $ficha['assinaturas'][0];
    expect($linha['id'])->toBe((int) $sub->id)
        ->and($linha['tipo_nota'])->toBe('nfse')
        ->and($linha['faturas'])->toHaveCount(1)
        ->and($linha['faturas'][0]['situacao'])->toBe('paga')
        ->and($linha['faturas'][0]['nfse']['situacao'])->toBe('emitida')
        ->and($linha['faturas'][0]['nfse']['numero'])->toBe('2027000123');

    // [T0] a 99 não abre a ficha do cliente da 98.
    $this->actingAs($this->u99)
        ->withSession(['user.business_id' => $this->vizinho, 'user.id' => $this->u99->id, 'business.id' => $this->vizinho])
        ->getJson("/cliente/{$cliente}/mensalidades-json")->assertNotFound();
});

<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Events\CobrancaCancelada;
use Modules\PaymentGateway\Events\CobrancaCanceladaPaga;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Events\CobrancaVencida;
use Modules\PaymentGateway\Events\RetornoCnabAplicado;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabRetornoLeitura;

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Schema in-memory per test (pattern canon WebhookEndpointsTest — não usa
 * RefreshDatabase pois migrations canônicas têm ALTER TABLE MODIFY ENUM
 * MySQL-only).
 */
function setupCnabRetornoSchema(): void
{
    if (! Schema::hasTable('payment_gateway_credentials')) {
        Schema::create('payment_gateway_credentials', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id')->index();
            $table->string('gateway_key', 30)->index();
            $table->string('ambiente', 20)->default('production');
            $table->boolean('ativo')->default(true);
            $table->string('nome_display')->nullable();
            $table->json('config_json');
            $table->unsignedInteger('conta_bancaria_id')->nullable();
            $table->string('health_status', 20)->default('unknown');
            $table->timestamp('health_checked_at')->nullable();
            $table->timestamps();
        });
    }
    if (! Schema::hasTable('cobrancas')) {
        Schema::create('cobrancas', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id')->index();
            $table->unsignedBigInteger('payment_gateway_credential_id')->nullable();
            $table->string('gateway_external_id')->nullable()->index();
            $table->string('tipo', 20)->index();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('valor_centavos');
            $table->unsignedInteger('valor_pago_centavos')->nullable();
            $table->date('vencimento');
            $table->timestamp('paga_em')->nullable();
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('payer_cpf_cnpj', 14)->nullable();
            $table->string('payer_name')->nullable();
            $table->string('payer_email')->nullable();
            $table->text('descricao');
            $table->string('idempotency_key', 191);
            $table->string('origem_type', 30)->nullable();
            $table->unsignedBigInteger('origem_id')->nullable();
            $table->string('linha_digitavel', 60)->nullable();
            $table->string('codigo_barras', 60)->nullable();
            $table->text('pix_emv')->nullable();
            $table->string('pix_qr_code_path')->nullable();
            $table->string('boleto_pdf_url')->nullable();
            $table->string('nosso_numero', 30)->nullable();
            $table->string('forma_pagamento', 20)->nullable();
            $table->json('payload_gateway')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'idempotency_key'], 'cob_biz_idem_uq');
        });
    }
    if (! Schema::hasTable('gateway_webhook_events')) {
        Schema::create('gateway_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id')->index();
            $table->unsignedBigInteger('payment_gateway_credential_id')->nullable();
            $table->string('gateway_key', 30)->index();
            $table->string('evento', 60)->index();
            $table->string('gateway_event_id', 191);
            $table->unsignedBigInteger('cobranca_id')->nullable();
            $table->json('payload');
            $table->boolean('signature_valid')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'gateway_key', 'gateway_event_id'], 'gw_wh_uq_cnab_test');
        });
    }
    if (! Schema::hasTable('cnab_retorno_uploads')) {
        Schema::create('cnab_retorno_uploads', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id')->index();
            $table->unsignedBigInteger('payment_gateway_credential_id')->index();
            $table->string('arquivo_path');
            $table->string('arquivo_nome_original');
            $table->unsignedInteger('arquivo_tamanho_bytes')->default(0);
            $table->timestamp('processado_em')->nullable();
            $table->unsignedInteger('qtd_paga')->default(0);
            $table->unsignedInteger('qtd_cancelada')->default(0);
            $table->unsignedInteger('qtd_vencida')->default(0);
            $table->unsignedInteger('qtd_registrada')->default(0);
            $table->text('erros_json')->nullable();
            $table->unsignedBigInteger('processado_por_user_id')->nullable();
            $table->timestamps();
        });
    }
    if (! Schema::hasTable('activity_log')) {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->nullableMorphs('causer', 'causer');
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->string('event')->nullable();
            $table->timestamps();
        });
    }
}

/**
 * Onda 4f.0 — ADR 0170 (fundação CNAB compartilhada).
 *
 * Job CnabRetornoProcessor: parse arquivo retorno → match Cobranca →
 * dispatch CobrancaPaga/Cancelada/Vencida + grava audit log + upload row.
 *
 * Strategy de fixtures:
 *   - Usa fixtures reais da lib eduardokum em lib-custom/laravel-boleto/exemplos/arquivos/
 *   - bradesco.ret tem 1 detalhe NN=000000000011 ocorrencia=02 (ENTRADA)
 *   - Gera fixture sintética em runtime modificando bytes 109-110 pra '06' (LIQUIDAÇÃO)
 *     ou '09' (BAIXA sem pagamento) — pattern documentado em lib readme.
 *
 * Multi-tenant Tier 0 (ADR 0093): testa isolamento por business_id.
 */

/** Caminho absoluto do fixture original Bradesco CNAB400. */
function bradescoRetFixturePath(): string
{
    return realpath(__DIR__ . '/../../../../lib-custom/laravel-boleto/exemplos/arquivos/bradesco.ret');
}

/**
 * Lê fixture e substitui o código de ocorrência (bytes 109-110 do detalhe, 1-indexed)
 * pra simular liquidação/baixa.
 */
function fakeCnabRetorno(string $codigoOcorrencia): string
{
    $fixture = file_get_contents(bradescoRetFixturePath());
    $linhas = preg_split('/\r\n|\r|\n/', $fixture);

    // linha 0 = header, linha 1 = detalhe, linha 2 = trailer
    if (! isset($linhas[1])) {
        throw new RuntimeException('fixture inesperado');
    }

    $detalhe = $linhas[1];
    // Substitui posições 109-110 (1-indexed) = índice 108-109
    $detalhe = substr_replace($detalhe, $codigoOcorrencia, 108, 2);
    $linhas[1] = $detalhe;

    return implode("\n", array_filter($linhas, fn ($l) => $l !== ''));
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->markTestSkipped('era-sqlite: schema sintético manual incompatível com MySQL persistente — quarentena Onda 2 SDD floor; burn-down converte depois.');
    }
    setupCnabRetornoSchema();
    session(['business.id' => 1]);
    Storage::fake('local');
    // O aviso de retorno lido também fica de fora: em horário comercial a régua o ouve e lê a empresa.
    Event::fake([CobrancaPaga::class, CobrancaCancelada::class, CobrancaVencida::class, RetornoCnabAplicado::class]);

    $this->cred = PaymentGatewayCredential::query()->create([
        'business_id'  => 1,
        'gateway_key'  => 'bradesco_cnab',
        'ambiente'     => 'production',
        'ativo'        => true,
        'nome_display' => 'Bradesco CNAB Test',
        'config_json'  => [
            'agencia'           => '1234',
            'conta'             => '567890',
            'carteira'          => '09',
            'cedente_nome'      => 'Empresa Teste',
            'cedente_documento' => '12345678000199',
        ],
    ]);

    // Pré-cria cobranca matching nosso_numero do fixture (=000000000011)
    $this->cobranca = Cobranca::query()->create([
        'business_id'                    => 1,
        'payment_gateway_credential_id'  => $this->cred->id,
        'gateway_external_id'            => '000000000011',
        'nosso_numero'                   => '000000000011',
        'tipo'                           => 'boleto',
        'status'                         => 'emitida',
        'valor_centavos'                 => 10000, // R$ [redacted Tier 0]
        'vencimento'                     => now()->subDays(5)->toDateString(), // vencida há 5d
        'descricao'                      => 'Cobrança teste CNAB',
        'idempotency_key'                => 'cnab-retorno-test-001',
        'origem_type'                    => 'sale',
        'origem_id'                      => 99001,
        'payer_cpf_cnpj'                 => '12345678900',
        'payer_name'                     => 'João Pagador',
    ]);
});

// ─── liquidação ──────────────────────────────────────────────────────────

it('UC-PGCNAB-01 · dispatcha CobrancaPaga para títulos liquidados (ocorrência 06)', function () {
    $arquivo = fakeCnabRetorno('06'); // LIQUIDAÇÃO
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/file.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/file.ret',
        'arquivo_nome_original'         => 'bradesco_retorno.ret',
        'arquivo_tamanho_bytes'         => strlen($arquivo),
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
        disk: 'local',
    ))->handle();

    Event::assertDispatched(CobrancaPaga::class, function (CobrancaPaga $e) {
        return $e->cobrancaId === $this->cobranca->id
            && $e->businessId === 1
            && $e->valorPagoCentavos === 10000
            && $e->formaPagamento === 'boleto';
    });

    $this->cobranca->refresh();
    expect($this->cobranca->status)->toBe('paga');
    expect($this->cobranca->paga_em)->not->toBeNull();
    expect($this->cobranca->valor_pago_centavos)->toBe(10000);
});

// ─── baixa sem pagamento → cancelamento ──────────────────────────────────

it('UC-PGCNAB-02 · dispatcha CobrancaCancelada para baixa sem pagamento (ocorrência 09)', function () {
    $arquivo = fakeCnabRetorno('09'); // BAIXA AUTOM
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/baixa.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/baixa.ret',
        'arquivo_nome_original'         => 'baixa.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    Event::assertDispatched(CobrancaCancelada::class, function (CobrancaCancelada $e) {
        return $e->cobrancaId === $this->cobranca->id
            && $e->motivo === 'cnab_retorno_baixa';
    });

    $this->cobranca->refresh();
    expect($this->cobranca->status)->toBe('cancelada');
});

// ─── entrada confirmada vencida → CobrancaVencida ────────────────────────

it('UC-PGCNAB-03 · dispatcha CobrancaVencida quando entrada (02) tem vencimento passado', function () {
    $arquivo = fakeCnabRetorno('02'); // ENTRADA — vencimento da cobranca foi há 5d
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/entrada.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/entrada.ret',
        'arquivo_nome_original'         => 'entrada.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    Event::assertDispatched(CobrancaVencida::class, function (CobrancaVencida $e) {
        return $e->cobrancaId === $this->cobranca->id
            && $e->diasVencido >= 4;
    });
});

// ─── idempotência ────────────────────────────────────────────────────────

it('UC-PGCNAB-04 · é idempotente: quando paga_em já setado, não dispatcha CobrancaPaga novamente', function () {
    // Pré-marca cobranca como já paga
    $this->cobranca->update([
        'status'              => 'paga',
        'paga_em'             => now()->subDay(),
        'valor_pago_centavos' => 10000,
    ]);

    $arquivo = fakeCnabRetorno('06');
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/rerun.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/rerun.ret',
        'arquivo_nome_original'         => 'rerun.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    // Job ainda incrementa contador 'paga' (achou um detalhe LIQUIDADA),
    // mas NÃO dispatcha o evento (aplicarLiquidacao early-return).
    Event::assertNotDispatched(CobrancaPaga::class);
});

// ─── métricas no CnabRetornoUpload ───────────────────────────────────────

it('UC-PGCNAB-06 · grava CnabRetornoUpload com métricas após processar', function () {
    $arquivo = fakeCnabRetorno('06');
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/metrics.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/metrics.ret',
        'arquivo_nome_original'         => 'metrics.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    $upload->refresh();
    expect($upload->processado_em)->not->toBeNull();
    expect($upload->qtd_paga)->toBe(1);
    expect($upload->qtd_cancelada)->toBe(0);
    expect($upload->qtd_registrada)->toBe(0);
    expect($upload->errosArray())->toBeArray();

    // GatewayWebhookEvent audit row criada
    $audit = GatewayWebhookEvent::query()
        ->where('business_id', 1)
        ->where('payment_gateway_credential_id', $this->cred->id)
        ->where('evento', 'cnab_retorno_upload')
        ->first();
    expect($audit)->not->toBeNull();
    expect($audit->signature_valid)->toBeTrue();
});

// ─── multi-tenant Tier 0 ─────────────────────────────────────────────────

it('[T0] UC-PGCNAB-05 · respeita business_id global scope — não atualiza cobranca de outro business', function () {
    // Outra business com mesma nossoNumero — NUNCA pode ser tocada
    $cobrancaBiz2 = Cobranca::query()->create([
        'business_id'                    => 2,
        'payment_gateway_credential_id'  => null,
        'gateway_external_id'            => '000000000011',
        'nosso_numero'                   => '000000000011',
        'tipo'                           => 'boleto',
        'status'                         => 'emitida',
        'valor_centavos'                 => 99999,
        'vencimento'                     => now()->addDay()->toDateString(),
        'descricao'                      => 'Outra biz — não tocar',
        'idempotency_key'                => 'biz2-cnab-001',
    ]);

    $arquivo = fakeCnabRetorno('06');
    Storage::disk('local')->put('cnab-retornos/biz-1/cred-' . $this->cred->id . '/tier0.ret', $arquivo);

    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/tier0.ret',
        'arquivo_nome_original'         => 'tier0.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id, // credential da biz 1
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    // Cobranca biz 1 atualizada
    $this->cobranca->refresh();
    expect($this->cobranca->status)->toBe('paga');

    // Cobranca biz 2 INTOCADA — Tier 0 honrado
    $cobrancaBiz2->refresh();
    expect($cobrancaBiz2->status)->toBe('emitida');
    expect($cobrancaBiz2->paga_em)->toBeNull();
});

// ─── arquivo inexistente ─────────────────────────────────────────────────

it('UC-PGCNAB-07 · não quebra quando arquivo de retorno não existe', function () {
    $upload = CnabRetornoUpload::query()->create([
        'business_id'                   => 1,
        'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path'                  => 'cnab-retornos/biz-1/cred-' . $this->cred->id . '/nao-existe.ret',
        'arquivo_nome_original'         => 'nao-existe.ret',
    ]);

    (new CnabRetornoProcessor(
        credentialId: $this->cred->id,
        arquivoRetornoPath: $upload->arquivo_path,
        uploadId: $upload->id,
    ))->handle();

    $upload->refresh();
    expect($upload->processado_em)->not->toBeNull();
    expect($upload->errosArray())->toContain('arquivo_inexistente:' . $upload->arquivo_path);
});

// ─── Auditoria PG lote 2.2 — tenant fictício 98 (ADR 0358), centavos sintéticos ───

/** Credencial + cobrança no tenant 98 com o nosso número do fixture Bradesco. */
function cnabTenant98(array $cobrancaAttrs = []): array
{
    $cred = PaymentGatewayCredential::query()->withoutGlobalScopes()->create([
        'business_id'  => 98,
        'gateway_key'  => 'bradesco_cnab',
        'ambiente'     => 'production',
        'ativo'        => true,
        'nome_display' => 'Bradesco CNAB 98',
        'config_json'  => ['agencia' => '1', 'conta' => '2', 'carteira' => '09'],
    ]);
    $cobranca = Cobranca::query()->withoutGlobalScopes()->create(array_merge([
        'business_id'                   => 98,
        'payment_gateway_credential_id' => $cred->id,
        'gateway_external_id'           => '000000000011',
        'nosso_numero'                  => '000000000011',
        'tipo'                          => 'boleto',
        'status'                        => 'emitida',
        'valor_centavos'                => 4321,
        'vencimento'                    => now()->subDays(5)->toDateString(),
        'descricao'                     => 'Cobrança 98',
        'idempotency_key'               => 'cnab-98-' . random_int(1000, 999999),
    ], $cobrancaAttrs));

    return [$cred, $cobranca];
}

function rodarCnab98(PaymentGatewayCredential $cred, string $ocorrencia, string $nome): void
{
    $path = 'cnab-retornos/biz-98/cred-' . $cred->id . '/' . $nome;
    Storage::disk('local')->put($path, fakeCnabRetorno($ocorrencia));
    (new CnabRetornoProcessor(credentialId: $cred->id, arquivoRetornoPath: $path))->handle();
}

it('2.2 ENTRADA depois da liquidação não devolve a cobrança paga para emitida', function () {
    [$cred, $cobranca] = cnabTenant98();

    rodarCnab98($cred, '06', 'liquida.ret');
    expect($cobranca->fresh()->status)->toBe('paga');

    rodarCnab98($cred, '02', 'entrada-atrasada.ret');

    $depois = $cobranca->fresh();
    expect($depois->status)->toBe('paga');
    expect($depois->paga_em)->not->toBeNull();
    // A cobrança estava "vencida há 5d", mas paga não gera CobrancaVencida.
    Event::assertNotDispatched(CobrancaVencida::class);
    Event::assertDispatchedTimes(CobrancaPaga::class, 1);
});

it('2.2 liquidação em cobrança já paga por outro caminho (status paga, paga_em nulo) não redispara', function () {
    // Antes da correção só paga_em era conferido: esta cobrança era marcada de novo
    // (forma_pagamento trocada para boleto) e CobrancaPaga saía outra vez.
    [$cred, $cobranca] = cnabTenant98(['status' => 'paga', 'valor_pago_centavos' => 4321, 'forma_pagamento' => 'pix']);

    rodarCnab98($cred, '06', 'liquida-de-novo.ret');

    Event::assertNotDispatched(CobrancaPaga::class);
    expect($cobranca->fresh()->forma_pagamento)->toBe('pix');
});

it('2.2 o mesmo arquivo de liquidação processado duas vezes gera um único CobrancaPaga', function () {
    [$cred, $cobranca] = cnabTenant98();

    rodarCnab98($cred, '06', 'a.ret');
    rodarCnab98($cred, '06', 'b.ret');

    Event::assertDispatchedTimes(CobrancaPaga::class, 1);
    Event::assertDispatched(CobrancaPaga::class, fn (CobrancaPaga $e) => $e->cobrancaId === (int) $cobranca->id && $e->businessId === 98);
    // A cobrança do tenant 1 (beforeEach), com o mesmo nosso número, segue intocada.
    expect($this->cobranca->fresh()->status)->toBe('emitida');
});

// ─── Auditoria PG 4.3 — prévia antes→depois, tenant 98 ───

/** Grava um arquivo com um detalhe por ocorrência (mesmo nosso número) e devolve o caminho. */
function arquivoCnab98(PaymentGatewayCredential $cred, array $ocorrencias, string $nome): string
{
    $linhas = array_map(fn (string $o) => explode("\n", fakeCnabRetorno($o)), $ocorrencias);
    $path = 'cnab-retornos/biz-98/cred-' . $cred->id . '/' . $nome;
    Storage::disk('local')->put($path, implode("\n", [
        $linhas[0][0],
        ...array_map(fn (array $l) => $l[1], $linhas),
        $linhas[0][2],
    ]));

    return $path;
}

it('UC-PGCNAB-11 · a prévia mostra antes→depois e valores sem gravar nem disparar nada', function () {
    [$cred, $cobranca] = cnabTenant98(['payer_name' => 'Pagador Ficticio']);
    $path = arquivoCnab98($cred, ['06'], 'previa.ret');
    $antes = DB::table('cobrancas')->orderBy('id')->get()->toJson();

    $previa = (new CnabRetornoLeitura())->previa($cred, $path);

    // Conferido à mão no fixture: posições 153-165 = 0000000010000 → 10000 centavos; a cobrança tem 4321.
    expect(substr(explode("\n", fakeCnabRetorno('06'))[1], 152, 13))->toBe('0000000010000');
    expect($previa['erro_leitura'])->toBeNull();
    expect($previa['linhas_total'])->toBe(1);
    expect($previa['linhas'][0])->toMatchArray([
        'cobranca_id' => $cobranca->id, 'pagador' => 'Pagador Ficticio', 'acao' => 'paga',
        'status_antes' => 'emitida', 'status_depois' => 'paga',
        'valor_cobranca_centavos' => 4321, 'valor_arquivo_centavos' => 10000, 'valor_divergente' => true,
    ]);
    expect($previa['totais'])->toMatchArray([
        'paga' => 1, 'valor_divergente' => 1, 'valor_cobranca_centavos' => 4321, 'valor_arquivo_centavos' => 10000,
    ]);

    expect(DB::table('cobrancas')->orderBy('id')->get()->toJson())->toBe($antes);
    expect(DB::table('gateway_webhook_events')->count())->toBe(0);
    Event::assertNothingDispatched();
});

it('UC-PGCNAB-11 · a prévia diz o mesmo que o processador grava', function (array $ocorrencias, array $attrs, string $acaoFinal) {
    [$cred, $cobranca] = cnabTenant98($attrs);
    $path = arquivoCnab98($cred, $ocorrencias, 'par.ret');

    $previa = (new CnabRetornoLeitura())->previa($cred, $path);
    (new CnabRetornoProcessor(credentialId: $cred->id, arquivoRetornoPath: $path))->handle();

    $depois = $cobranca->fresh();
    $ultima = $previa['linhas'][count($ocorrencias) - 1];
    expect($ultima['acao'])->toBe($acaoFinal);
    expect($depois->status)->toBe($ultima['status_depois']);
    Event::assertDispatchedTimes(CobrancaPaga::class, $previa['totais']['paga']);
    Event::assertDispatchedTimes(CobrancaCancelada::class, $previa['totais']['cancelada']);
    Event::assertDispatchedTimes(CobrancaVencida::class, $previa['totais']['vencida']);
    if ($previa['totais']['paga'] > 0) {
        expect((int) $depois->valor_pago_centavos)->toBe($previa['totais']['valor_arquivo_centavos']);
    }
})->with([
    'liquidação'                      => [['06'], [], 'paga'],
    'liquidação repetida no arquivo'  => [['06', '06'], [], 'sem_mudanca'],
    'entrada depois da liquidação'    => [['06', '02'], [], 'sem_mudanca'],
    'liquidação de cobrança já paga'  => [['06'], ['status' => 'paga', 'valor_pago_centavos' => 4321], 'sem_mudanca'],
    'baixa sem pagamento'             => [['09'], [], 'cancelada'],
    'entrada com vencimento passado'  => [['02'], [], 'registrada'],
]);

it('UC-COB-22 · retorno liquida boleto já cancelado: sai o aviso de pendência, nunca o de paga', function () {
    Event::fake([CobrancaPaga::class, CobrancaCanceladaPaga::class, RetornoCnabAplicado::class]);
    [$cred, $cobranca] = cnabTenant98(['status' => 'cancelada']);
    $path = arquivoCnab98($cred, ['06', '06'], 'cancelado-pago.ret'); // a linha repetida não avisa de novo

    (new CnabRetornoProcessor(credentialId: $cred->id, arquivoRetornoPath: $path))->handle();

    $depois = $cobranca->fresh();
    expect($depois->status)->toBe('paga');
    Event::assertNotDispatched(CobrancaPaga::class);
    Event::assertDispatchedTimes(CobrancaCanceladaPaga::class, 1);
    Event::assertDispatched(CobrancaCanceladaPaga::class, fn (CobrancaCanceladaPaga $e) => $e->businessId === 98
        && $e->cobrancaId === (int) $cobranca->id
        && $e->valorPagoCentavos === (int) $depois->valor_pago_centavos
        && $e->valorPagoCentavos > 0);
});

it('[T0] UC-PGCNAB-11 · a prévia não enxerga cobrança de outra empresa', function () {
    // O nosso número existe na 98 e na empresa do beforeEach; a credencial 99 não tem cobrança com ele.
    cnabTenant98();
    $cred99 = PaymentGatewayCredential::query()->withoutGlobalScopes()->create([
        'business_id' => 99, 'gateway_key' => 'bradesco_cnab', 'ambiente' => 'production', 'ativo' => true,
        'nome_display' => 'Bradesco CNAB 99', 'config_json' => ['agencia' => '1', 'conta' => '2', 'carteira' => '09'],
    ]);

    $previa = (new CnabRetornoLeitura())->previa($cred99, arquivoCnab98($cred99, ['06'], 'alheio.ret'));

    expect($previa['totais']['sem_match'])->toBe(1);
    expect($previa['totais']['paga'])->toBe(0);
    expect($previa['linhas'][0]['cobranca_id'])->toBeNull();
});

it('UC-PGCNAB-11 · arquivo ausente ou ilegível vira erro de leitura na prévia', function () {
    [$cred] = cnabTenant98();
    Storage::disk('local')->put('cnab-retornos/biz-98/lixo.ret', "conteudo inerte\n");
    $leitura = new CnabRetornoLeitura();

    foreach (['cnab-retornos/biz-98/nao-existe.ret', 'cnab-retornos/biz-98/lixo.ret'] as $path) {
        $previa = $leitura->previa($cred, $path);
        expect($previa['erro_leitura'])->not->toBeNull();
        expect($previa['linhas'])->toBe([]);
    }
});

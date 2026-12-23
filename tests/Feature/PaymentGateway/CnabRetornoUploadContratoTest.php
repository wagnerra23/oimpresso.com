<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Contrato do envio de arquivo na tela `/settings/payment-gateways/{id}/cnab-retorno`.
 *
 * UC-PGCNAB-10  extensão fora da lista é recusada sem gravar upload
 *               (controle: `.ret` é aceito e grava o upload).
 * UC-PGCNAB-12  enviar não aplica nada: abre a prévia; confirmar enfileira o Job uma vez só, e
 *               só para upload da própria empresa.
 *
 * Fonte: charter `CnabRetorno.charter.md` G2 (validação de formato/limite espelhando o
 * `validate()` do Controller) + ADR 0170 (bancos nativos) Onda 4f.0 (upload manual → Job).
 *
 * POR QUE AQUI E NÃO NO E2E: o servidor HTTP do Pest Browser não repassa arquivos ao Laravel
 * (`vendor/pestphp/pest-plugin-browser/src/Drivers/LaravelHttpServer.php`, `Request::create`
 * com `[], // @TODO files...`). Medido no run 44542116020: o formulário mostrou o arquivo
 * anexado e o servidor respondeu "O campo arquivo é obrigatório". Upload pela tela só se prova
 * por requisição HTTP com `UploadedFile`.
 *
 * Tenant fictício 98 (ADR 0358). Nada vai ao disco real (`Storage::fake`) nem à fila
 * (`Queue::fake`). Nenhum arquivo CNAB real, nenhum valor.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->tenant = \App\Business::find(98);
    if (! $this->tenant) {
        $this->markTestSkipped('Lane sem tenant 98 semeado (ADR 0358) — contrato não exercitável.');
    }

    // `business_settings.access`: exigida no grupo de rotas desde a auditoria L0 (#11200).
    $this->user = $this->usuarioComPermissoes(['business_settings.access'], $this->tenant);
    $this->sessao = ['user.business_id' => 98, 'business.id' => 98];

    $par = null;
    foreach (['inter', 'c6', 'asaas', 'bcb_pix', 'pesapal'] as $key) {
        foreach (['sandbox', 'production'] as $amb) {
            if ($par === null && ! DB::table('payment_gateway_credentials')
                ->where('business_id', 98)->where('gateway_key', $key)->where('ambiente', $amb)->exists()) {
                $par = [$key, $amb];
            }
        }
    }
    if ($par === null) {
        throw new RuntimeException('Sem par (gateway_key, ambiente) livre no business 98.');
    }

    // Sem auth ainda: o business vai explícito.
    $this->cred = PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => 98,
        'gateway_key' => $par[0],
        'ambiente' => $par[1],
        'ativo' => true,
        'nome_display' => 'CT PGCNAB ' . uniqid(),
        'config_json' => [],
        'health_status' => 'ok',
    ]);

    Storage::fake('local');
    Queue::fake();

    $this->enviar = fn (string $nome) => $this->actingAs($this->user)
        ->withSession($this->sessao)
        ->from("/settings/payment-gateways/{$this->cred->id}/cnab-retorno")
        ->post("/settings/payment-gateways/{$this->cred->id}/cnab-retorno", [
            'arquivo' => UploadedFile::fake()->createWithContent($nome, "conteudo inerte de teste\n"),
        ]);

    $this->uploads = fn () => DB::table('cnab_retorno_uploads')
        ->where('payment_gateway_credential_id', $this->cred->id)->count();
});

it('UC-PGCNAB-10 arquivo com extensao fora da lista e recusado sem gravar upload; .ret e aceito', function () {
    // Controle positivo: a mesma rota, com extensão da lista, grava.
    ($this->enviar)('retorno-controle.ret')->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->uploads)())->toBe(1);

    // O caso: .pdf.
    ($this->enviar)('retorno.pdf')->assertRedirect()->assertSessionHasErrors('arquivo');
    $erro = (string) (session('errors')?->first('arquivo') ?? '');
    $this->assertStringContainsString('Extensão não aceita', $erro, 'A recusa nao veio pela regra de extensao.');
    expect(($this->uploads)())->toBe(1);
});

it('UC-PGCNAB-12 enviar abre a previa sem enfileirar; confirmar enfileira uma vez so', function () {
    $base = "/settings/payment-gateways/{$this->cred->id}/cnab-retorno";
    $resposta = ($this->enviar)('retorno.ret');
    $upload = DB::table('cnab_retorno_uploads')->where('payment_gateway_credential_id', $this->cred->id)->first();

    $resposta->assertRedirect("{$base}?previa={$upload->id}");
    expect($upload->confirmado_em)->toBeNull();
    Queue::assertNothingPushed();

    // A previa e adiada (Inertia::defer): so vem no pedido parcial, como o navegador faz.
    $pedir = fn (array $headers = []) => $this->actingAs($this->user)->withSession($this->sessao)
        ->withHeaders($headers)->get("{$base}?previa={$upload->id}");
    $versao = null;
    $pedir()->assertOk()->assertInertia(function ($page) use ($upload, &$versao) {
        $versao = $page->toArray()['version'];
        $page->where('previa_upload.id', $upload->id)->missing('previa');
    });
    $previa = $pedir([
        'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Component' => 'Settings/PaymentGateways/CnabRetorno', 'X-Inertia-Partial-Data' => 'previa',
    ])->assertOk()->json('props.previa');
    // O conteudo do arquivo e inerte: a previa existe e diz que nao conseguiu ler.
    expect($previa['erro_leitura'])->not->toBeNull();
    Queue::assertNothingPushed();
    $this->flushHeaders();

    foreach ([1, 2] as $clique) {
        $this->actingAs($this->user)->withSession($this->sessao)
            ->post("{$base}/{$upload->id}/confirmar")->assertRedirect($base);
        Queue::assertPushed(CnabRetornoProcessor::class, 1);
    }
    Queue::assertPushed(CnabRetornoProcessor::class, fn ($job) => $job->uploadId === (int) $upload->id
        && $job->credentialId === (int) $this->cred->id && $job->arquivoRetornoPath === $upload->arquivo_path);
    $depois = DB::table('cnab_retorno_uploads')->where('id', $upload->id)->first();
    expect($depois->confirmado_em)->not->toBeNull();
    expect((int) $depois->confirmado_por_user_id)->toBe((int) $this->user->id);
});

it('[T0] UC-PGCNAB-12 nao confirma nem mostra previa de upload da empresa 99', function () {
    $alheio = (int) DB::table('cnab_retorno_uploads')->insertGetId([
        'business_id' => 99, 'payment_gateway_credential_id' => $this->cred->id,
        'arquivo_path' => 'cnab-retornos/biz-99/alheio.ret', 'arquivo_nome_original' => 'alheio.ret',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $base = "/settings/payment-gateways/{$this->cred->id}/cnab-retorno";

    $this->actingAs($this->user)->withSession($this->sessao)->get("{$base}?previa={$alheio}")->assertNotFound();
    $this->actingAs($this->user)->withSession($this->sessao)->post("{$base}/{$alheio}/confirmar")->assertNotFound();

    expect(DB::table('cnab_retorno_uploads')->where('id', $alheio)->value('confirmado_em'))->toBeNull();
    Queue::assertNothingPushed();
});

it('UC-PGCNAB-12 sem a permissao, confirmar devolve 403 e nao enfileira', function () {
    ($this->enviar)('retorno.ret');
    $id = (int) DB::table('cnab_retorno_uploads')->where('payment_gateway_credential_id', $this->cred->id)->value('id');

    $this->actingAs($this->usuarioComPermissoes([], $this->tenant))->withSession($this->sessao)
        ->post("/settings/payment-gateways/{$this->cred->id}/cnab-retorno/{$id}/confirmar")->assertForbidden();

    expect(DB::table('cnab_retorno_uploads')->where('id', $id)->value('confirmado_em'))->toBeNull();
    Queue::assertNothingPushed();
});
